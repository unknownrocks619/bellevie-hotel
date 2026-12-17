<?php

namespace App\Services\Sheet;

use App\Models\Sheet\Door;
use App\Models\Sheet\DoorCard;
use App\Models\Sheet\DoorCardEvent;
use App\Models\Sheet\DoorDevice;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Compares the key cards BTLock says are live with the Daily Sheet, and says where they disagree. Read only: it looks at the data the
 * reader sent and at the stays, and writes nothing. The findings, in plain words:
 *   past_departure  a guest's card runs longer than their planned departure (check-out time + the grace in Settings)
 *   ends_early      the longest card a guest has ends on an earlier day than their planned departure (the key stops working too soon)
 *   after_checkout  a card still opens a room whose guest checked out
 *   no_guest        a live card for a room with no guest, no one arriving and no one who recently left
 *   guest_no_card   a guest in the house whose room has no live card
 *   extra_cards     a guest in the house has live cards made on different days: a new card was made instead of extending the old one
 *   shared_issuer   cards issued under a login that several people share
 *   unmapped_door   a door with live cards that is not matched to a room yet
 */
class DoorCardCheck
{
    /** Findings that need a person to look (warn) and ones that are only worth knowing (note). */
    public const CODES = [
        'past_departure' => ['level' => 'warn', 'label' => 'Card valid past departure'],
        'ends_early'     => ['level' => 'warn', 'label' => 'Card ends before the guest leaves'],
        'after_checkout' => ['level' => 'warn', 'label' => 'Card still valid after check-out'],
        'no_guest'       => ['level' => 'warn', 'label' => 'Live card, no guest in the room'],
        'guest_no_card'  => ['level' => 'warn', 'label' => 'Guest in the house, no live card'],
        'extra_cards'    => ['level' => 'note', 'label' => 'Several cards for one stay'],
        'shared_issuer'  => ['level' => 'note', 'label' => 'Issued under a shared login'],
        'unmapped_door'  => ['level' => 'note', 'label' => 'Door not matched to a room'],
    ];

    /** Days after check-out in which a card that still works is reported as "after check-out" rather than "no guest". */
    private const RECENT_DAYS = 7;

    /** A card made up to this many days before the guest arrives still counts as theirs (the same "made ahead" window as the card history). */
    private const AHEAD_DAYS = 3;

    /**
     * @param  bool  $preview  the super admin's Mockup: treat every door matched by name as if it were confirmed, to show what Door cards
     *                         would say once the matches are confirmed. Normally only doors a person has confirmed are bound to a room.
     */
    public function run(?Carbon $at = null, bool $preview = false): array
    {
        $now = DoorCards::now($at);
        $nowSql = $now->format('Y-m-d H:i:s');
        $today = $now->copy()->startOfDay();
        $zone = DoorCards::timezone();
        $grace = DoorCards::graceMinutes();
        $coTime = DoorCards::checkOutTime();
        $shared = DoorCards::sharedIssuers();

        $allDoors = Door::with('room.building')->get();
        $doorsById = $allDoors->keyBy('door_id');
        $bound = fn (Door $d) => $d->room_id !== null && ($preview || $d->confirmed_at !== null);
        $doors = $allDoors->filter($bound)->values();              // doors that count as belonging to their room
        $unbound = $allDoors->reject($bound)->values();            // no room, or a room nobody has confirmed yet
        $doorsByRoom = $doors->groupBy('room_id');

        // Master cards (not tied to one room) have their own tab and take no part in any room comparison.
        $live = DoorCard::notMaster()->whereNull('disabled_at')->whereNotNull('end_at')->where('end_at', '>', $nowSql)->orderBy('end_at')->get();
        $liveByRoom = $live->groupBy(fn (DoorCard $c) => ($d = $doorsById->get($c->door_id)) && $bound($d) ? $d->room_id : 0);

        $stays = $doorsByRoom->isEmpty() ? collect() : Stay::with('room.building', 'moves')
            ->whereIn('room_id', $doorsByRoom->keys())
            ->where(function ($q) use ($today) {
                $q->where('status', 'in_house')
                    ->orWhere(fn ($x) => $x->where('status', 'reserved')->whereDate('arrival_date', '<=', $today->copy()->addDay()->toDateString()))
                    ->orWhere(fn ($x) => $x->where('status', 'checked_out')->whereDate('checked_out_on', '>=', $today->copy()->subDays(self::RECENT_DAYS)->toDateString()));
            })->get()->groupBy('room_id');

        $findings = collect();
        $flags = []; // card id => codes, for the cards table
        // One finding per reason, however many cards it covers: `card` is the first of them, `cards` all of them (each one is flagged in the cards table).
        $add = function (string $code, ?Room $room, string $title, string $detail, ?Stay $stay = null, ?DoorCard $card = null, ?string $level = null, ?Collection $cards = null) use (&$findings, &$flags) {
            $cards ??= $card ? collect([$card]) : collect();
            $findings->push([
                'code' => $code, 'level' => $level ?? self::CODES[$code]['level'], 'label' => self::CODES[$code]['label'],
                'room' => $room, 'room_label' => $room ? self::roomLabel($room) : null,
                'stay' => $stay, 'guest' => $stay?->displayName(), 'card' => $card ?? $cards->first(), 'cards' => $cards, 'title' => $title, 'detail' => $detail,
            ]);
            foreach ($cards as $c) {
                $flags[$c->id][] = $code;
            }
        };

        foreach ($doorsByRoom as $roomId => $roomDoors) {
            $room = $roomDoors->first()->room;
            if (!$room) {
                continue;
            }
            $roomStays = $stays->get($roomId, collect());
            $inHouse = $roomStays->where('status', 'in_house');
            $coming = $roomStays->where('status', 'reserved');
            $left = $roomStays->where('status', 'checked_out')->sortByDesc('checked_out_on')->first();
            $cards = $liveByRoom->get($roomId, collect());
            $usable = $cards->filter(fn (DoorCard $c) => $c->begin_at === null || $c->begin_at <= $nowSql);
            $noGuest = fn (DoorCard $c, string $madeAt) => ['code' => 'no_guest', 'stay' => null, 'card' => $c, 'title' => 'Live card, nobody in the room', 'detail' => sprintf(
                'Card %s (issued %s by %s) ends %s, but the room has no guest.', $c->card_no, $madeAt, $c->issuer_id ?: 'unknown', self::fmt($c->endsAt())
            ), 'many_title' => '%d live cards, nobody in the room', 'many_head' => 'The room has no guest.',
                'part' => sprintf('card %s (issued %s by %s, ends %s)', $c->card_no, $madeAt, $c->issuer_id ?: 'unknown', self::fmt($c->endsAt()))];

            // guest in the house, nothing opens the door
            foreach ($inHouse as $stay) {
                if ($usable->isNotEmpty()) {
                    continue;
                }
                $last = DoorCard::notMaster()->whereIn('door_id', $roomDoors->pluck('door_id'))->whereNull('disabled_at')->whereNotNull('end_at')->orderByDesc('end_at')->first();
                $detail = $last
                    ? sprintf('The last card for this room ended %s but %s is still in the house.', self::fmt($last->endsAt()), $stay->displayName())
                    : sprintf('BTLock has no card for this room and %s is in the house.', $stay->displayName());
                // someone who arrived today may simply not have been given the key yet: a note, not a warning
                $arrivedToday = $stay->arrival_date && $stay->arrival_date->toDateString() === $today->toDateString();
                $add('guest_no_card', $room, 'No live card', $detail, $stay, null, $arrivedToday ? 'note' : null);
            }

            // the guest's best card stops on an earlier day than they are due to leave: the key will stop working too soon
            if ($inHouse->isNotEmpty() && $usable->isNotEmpty() && !in_array(null, $inHouse->map(fn (Stay $s) => $s->planned_departure)->all(), true)) {
                $stay = $inHouse->sortByDesc('planned_departure')->first();
                $best = $usable->sortByDesc('end_at')->first();
                if ($best->endsAt()->toDateString() < $stay->planned_departure->toDateString()) {
                    $due = Carbon::parse($stay->planned_departure->format('Y-m-d') . ' ' . $coTime, $zone);
                    $add('ends_early', $room, 'Card ends before the guest leaves', sprintf(
                        'Card %s ends %s but %s is due to stay until %s, so the key stops working %s too early.',
                        $best->card_no, self::fmt($best->endsAt()), $stay->displayName(), $stay->planned_departure->format('D d/m'), self::span($due, $best->endsAt())
                    ), $stay, $best);
                }
            }

            // Cards that break the same rule for the same person are ONE finding ("3 cards end after the guest leaves"), not one row each.
            $hits = [];
            $made = fn (DoorCard $c) => $c->issuedAt() ? 'made ' . $c->issuedAt()->format('D d/m') . ', ' : '';
            foreach ($cards as $card) {
                $ends = $card->endsAt();
                if ($inHouse->isNotEmpty()) {
                    $departures = $inHouse->map(fn (Stay $s) => $s->planned_departure)->all();
                    if (in_array(null, $departures, true)) {
                        continue; // someone has no planned departure: nothing to compare with
                    }
                    $stay = $inHouse->sortByDesc('planned_departure')->first();
                    $limit = Carbon::parse($stay->planned_departure->format('Y-m-d') . ' ' . $coTime, $zone)->addMinutes($grace);
                    if ($ends->gt($limit)) {
                        $hits[] = ['code' => 'past_departure', 'stay' => $stay, 'card' => $card, 'title' => 'Card ends after the guest leaves', 'detail' => sprintf(
                            'Card %s ends %s. %s is due to leave %s (check-out %s, %d min allowed), so it works %s longer than the stay.',
                            $card->card_no, self::fmt($ends), $stay->displayName(), $stay->planned_departure->format('D d/m'), $coTime, $grace, self::span($ends, $limit)
                        ), 'many_title' => '%d cards end after the guest leaves', 'many_head' => sprintf(
                            '%s is due to leave %s (check-out %s, %d min allowed), so no card should work after %s.',
                            $stay->displayName(), $stay->planned_departure->format('D d/m'), $coTime, $grace, self::fmt($limit)
                        ), 'part' => sprintf('card %s (%sends %s, %s too long)', $card->card_no, $made($card), self::fmt($ends), self::span($ends, $limit))];
                    }
                } elseif ($coming->isNotEmpty()) {
                    continue; // made ahead for someone arriving
                } elseif ($left) {
                    $out = Carbon::parse($left->checked_out_on->format('Y-m-d') . ' ' . $coTime, $zone)->addMinutes($grace);
                    if ($left->checked_out_at) {
                        $actual = $left->checked_out_at->copy()->setTimezone($zone)->addMinutes($grace);
                        $out = $actual->gt($out) ? $actual : $out;
                    }
                    $madeAfter = $card->issuedAt() && $card->issuedAt()->gt($out);
                    if ($madeAfter) {
                        $hits[] = $noGuest($card, self::fmt($card->issuedAt()));
                    } elseif ($ends->gt($out)) {
                        $hits[] = ['code' => 'after_checkout', 'stay' => $left, 'card' => $card, 'title' => 'Card still opens the room after check-out', 'detail' => sprintf(
                            'Card %s ends %s. %s checked out on %s, so it works %s after they left.',
                            $card->card_no, self::fmt($ends), $left->displayName(), $left->checked_out_on->format('D d/m'), self::span($ends, $out)
                        ), 'many_title' => '%d cards still open the room after check-out', 'many_head' => sprintf(
                            '%s checked out on %s, so no card should work after %s.', $left->displayName(), $left->checked_out_on->format('D d/m'), self::fmt($out)
                        ), 'part' => sprintf('card %s (%sends %s, %s after they left)', $card->card_no, $made($card), self::fmt($ends), self::span($ends, $out))];
                    }
                } else {
                    $hits[] = $noGuest($card, $card->issuedAt() ? self::fmt($card->issuedAt()) : 'at an unknown time');
                }
            }
            foreach (collect($hits)->groupBy(fn ($h) => $h['code'] . '|' . ($h['stay']?->id ?? 0)) as $group) {
                $first = $group->first();
                if ($group->count() === 1) {
                    $add($first['code'], $room, $first['title'], $first['detail'], $first['stay'], $first['card']);
                } else {
                    $add($first['code'], $room, sprintf($first['many_title'], $group->count()), trim($first['many_head'] . ' ' . ucfirst($group->pluck('part')->implode('; ')) . '.'), $first['stay'], null, null, $group->pluck('card'));
                }
            }

            // A guest has live cards made on DIFFERENT days (cards made together, such as two keys for a couple, count as one occasion): BTLock can extend a card
            // or give it to another room, so a new card instead of that leaves the older one running. A note, not a warning: a lost key is a good reason.
            if ($inHouse->isNotEmpty()) {
                $since = $inHouse->map(fn (Stay $s) => Carbon::parse($s->arrival_date->format('Y-m-d'), $zone))->min()->subDays(self::AHEAD_DAYS);
                $roomIds = $inHouse->flatMap(fn (Stay $s) => $s->moves->pluck('from_room_id'))->push($roomId)->unique();
                $mine = $roomIds->flatMap(fn ($rid) => $liveByRoom->get($rid, collect()))->unique('id')
                    ->filter(fn (DoorCard $c) => ($c->begin_at === null || $c->begin_at <= $nowSql) && $c->issuedAt() && $c->issuedAt()->gte($since))
                    ->sortBy('issued_at')->values();
                $days = $mine->groupBy(fn (DoorCard $c) => $c->issuedAt()->toDateString());
                if ($days->count() > 1) {
                    $stay = $inHouse->sortByDesc('planned_departure')->first();
                    $add('extra_cards', $room, sprintf('%d cards made on %d different days', $mine->count(), $days->count()), sprintf(
                        '%s: %s. BTLock can extend a card or give it to another room, so a new card is only needed for a lost one. Make sure the older cards are not still in someone\'s hands.',
                        $stay->displayName(),
                        $mine->map(fn (DoorCard $c) => sprintf('card %s made %s by %s, ends %s', $c->card_no, self::fmt($c->issuedAt()), $c->issuer_id ?: 'unknown', self::fmt($c->endsAt())))->implode('; ')
                    ), $stay, null, null, $mine);
                }
            }
        }

        // doors that are not bound to a room (no room, or matched by name but not confirmed yet), with live cards on them
        foreach ($unbound as $door) {
            $n = $live->where('door_id', $door->door_id)->count();
            if ($n) {
                $suggest = $door->room ? self::roomLabel($door->room) : null;
                $add('unmapped_door', null, $suggest ? 'Door ' . $door->label() . ' looks like room ' . $suggest . ' but is not confirmed' : 'Door ' . $door->label() . ' is not matched to a room',
                    sprintf('%d live card%s on this door cannot be compared with a guest until %s.', $n, $n === 1 ? '' : 's', $suggest ? 'someone checks the match and confirms it (Set up, step 2)' : 'the door is matched to a Daily Sheet room (Set up, step 2)'));
            }
        }

        // cards issued under a login that several people share
        if ($shared) {
            $sharedCards = $live->filter(fn (DoorCard $c) => $c->issuer_id && in_array(mb_strtolower($c->issuer_id), $shared, true));
            foreach ($sharedCards as $c) {
                $flags[$c->id][] = 'shared_issuer';
            }
            if ($sharedCards->isNotEmpty()) {
                $names = $sharedCards->pluck('issuer_id')->unique()->map(fn ($n) => '“' . $n . '”')->implode(', ');
                $add('shared_issuer', null, sprintf('%d live card%s issued under %s', $sharedCards->count(), $sharedCards->count() === 1 ? '' : 's', $names), 'BTLock cannot say which person made these cards. Give each person their own BTLock login to be able to tell.');
            }
        }

        // the live cards for the table
        $rows = $live->map(function (DoorCard $c) use ($doorsById, $stays, $flags, $bound) {
            $door = $doorsById->get($c->door_id);
            $room = $door && $bound($door) ? $door->room : null;
            $stay = $room ? $stays->get($room->id, collect())->firstWhere('status', 'in_house') : null;

            return ['card' => $c, 'door' => $door, 'room' => $room, 'room_label' => $room ? self::roomLabel($room) : null, 'stay' => $stay, 'flags' => $flags[$c->id] ?? []];
        })->sort(fn ($a, $b) => [$a['room_label'] === null ? 1 : 0, strnatcasecmp((string) $a['room_label'], (string) $b['room_label']), $a['card']->end_at] <=> [$b['room_label'] === null ? 1 : 0, 0, $b['card']->end_at])->values();

        $order = array_keys(self::CODES);
        $findings = $findings->sort(fn ($a, $b) => [$a['level'] === 'warn' ? 0 : 1, array_search($a['code'], $order), strnatcasecmp((string) $a['room_label'], (string) $b['room_label'])] <=> [$b['level'] === 'warn' ? 0 : 1, array_search($b['code'], $order), 0])->values();

        return [
            'now'      => $now,
            'reader'   => $this->reader($now),
            'findings' => $findings,
            'cards'    => $rows,
            'counts'   => [
                'warn'     => $findings->where('level', 'warn')->count(),
                'note'     => $findings->where('level', 'note')->count(),
                'live'     => $live->count(),
                'doors'    => $allDoors->count(),
                'unmapped' => $unbound->count(),
                'suggested' => $allDoors->filter(fn (Door $d) => $d->isSuggested())->count(),
            ],
        ];
    }

    /** Hours ahead in which a live card counts as "about to expire" on the Mockup page. */
    public const SOON_HOURS = 24;

    /** The Mockup page's one-word results for a room. */
    public const VERDICTS = [
        'check'    => ['label' => 'Check',              'tone' => 'amber'],
        'ok'       => ['label' => 'Matches',            'tone' => 'green'],
        'ready'    => ['label' => 'Card made ahead',    'tone' => 'blue'],
        'waiting'  => ['label' => 'No card yet',        'tone' => 'blue'],
        'idle'     => ['label' => 'Empty',              'tone' => 'grey'],
        'no_door'  => ['label' => 'No door matched',    'tone' => 'grey'],
        'blocked'  => ['label' => 'Blocked room',       'tone' => 'grey'],
        'pending'  => ['label' => 'Not started',        'tone' => 'grey'],
    ];

    /**
     * Room by room, for the super admin's Mockup page: what the Daily Sheet says is in the room, which BTLock door and cards belong to it,
     * what happened to those cards, and whether it all agrees. Nothing is changed by looking at it. It is the same comparison as run(), in
     * "preview" (a door matched by name counts even before a person confirmed it, and is marked as such), laid out per room so the matching of
     * doors to rooms and of cards to check-ins can be checked by eye before Door cards goes live.
     * Before "Start integration" is pressed no reader may send anything, so every room simply shows its guest and empty card columns.
     */
    public function mockup(?Carbon $at = null): array
    {
        return $this->build($at, null);
    }

    /**
     * One room in full, for the Mockup's detail drawer (fetched when the room is clicked): its doors, every card of those doors, and the history.
     * The grid itself never carries this, so the page stays light however many rooms and cards there are.
     *
     * @return array{row: array, now: Carbon, started: bool}
     */
    public function mockupRoom(Room $room, ?Carbon $at = null): array
    {
        $m = $this->build($at, $room);

        return ['row' => $m['rows']->first(), 'now' => $m['now'], 'started' => $m['started']];
    }

    /** $only null: the light grid for every room (live cards only). $only a room: that room with all its cards and its history. */
    private function build(?Carbon $at, ?Room $only): array
    {
        $detail = $only !== null;
        $run = $this->run($at, true);
        $now = $run['now'];
        $nowSql = $now->format('Y-m-d H:i:s');
        $soonSql = $now->copy()->addHours(self::SOON_HOURS)->format('Y-m-d H:i:s');
        $today = $now->copy()->startOfDay();
        $started = DoorDevice::active()->whereNotNull('started_at')->exists();
        $tomorrow = $today->copy()->addDay()->toDateString();

        $rooms = Room::with('building')->whereHas('building', fn ($q) => $q->where('is_active', true))->when($only, fn ($q) => $q->where('id', $only->id))->get();
        // Before "Start integration" nothing from BTLock is accepted, so nothing is shown from it either: rooms and guests only, empty card columns.
        $doors = $started ? Door::with('room')->when($only, fn ($q) => $q->where('room_id', $only->id))->get() : collect();
        $doorsById = $doors->keyBy('door_id');
        $doorsByRoom = $doors->whereNotNull('room_id')->groupBy('room_id');
        // The grid needs only the live cards (one small query); a room's detail loads that room's own cards and events and no more than it can show.
        $cardsByDoor = !$started ? collect() : ($detail
            ? DoorCard::notMaster()->whereIn('door_id', $doors->pluck('door_id'))->orderByDesc('end_at')->limit(300)->get()->groupBy('door_id')
            : DoorCard::notMaster()->whereNull('disabled_at')->where('end_at', '>', $nowSql)->orderByDesc('end_at')->get()->groupBy('door_id'));
        $lastEnds = $started && !$detail ? DoorCard::notMaster()->selectRaw('door_id, max(end_at) as last_end')->groupBy('door_id')->pluck('last_end', 'door_id') : collect();
        $stays = Stay::with('company')->whereIn('room_id', $rooms->pluck('id'))->where('status', '!=', 'cancelled')
            ->when(!$detail, fn ($q) => $q->where(fn ($w) => $w->whereNull('checked_out_on')->orWhereDate('checked_out_on', '>=', $today->copy()->subDays(70)->toDateString())))
            ->when($detail, fn ($q) => $q->orderByDesc('arrival_date')->limit(120))->get()->groupBy('room_id');
        $findings = $started ? $run['findings']->filter(fn ($f) => $f['room'])->groupBy(fn ($f) => $f['room']->id) : collect();
        $events = $started && $detail
            ? DoorCardEvent::where(fn ($q) => $q->whereIn('door_id', $doors->pluck('door_id'))->orWhereIn('from_door_id', $doors->pluck('door_id')))
                ->whereNotIn('card_no', DoorCard::master()->select('card_no'))->orderByDesc('id')->limit(400)->get()
            : collect();
        if ($events->isNotEmpty()) {
            $missing = $events->pluck('from_door_id')->filter()->unique()->diff($doorsById->keys());
            if ($missing->isNotEmpty()) {
                $doorsById = $doorsById->union(Door::whereIn('door_id', $missing)->get()->keyBy('door_id'));
            }
        }
        $history = app(DoorCardHistory::class);

        $rows = $rooms->map(function (Room $room) use ($doorsByRoom, $doorsById, $cardsByDoor, $lastEnds, $stays, $findings, $events, $history, $nowSql, $soonSql, $started, $tomorrow, $detail) {
            $roomDoors = $doorsByRoom->get($room->id, collect())->values();
            $doorIds = $roomDoors->pluck('door_id');
            $allCards = $roomDoors->flatMap(fn (Door $d) => $cardsByDoor->get($d->door_id, collect()))->sortByDesc('end_at')->values();
            $live = $allCards->filter(fn (DoorCard $c) => $c->disabled_at === null && $c->end_at !== null && $c->end_at > $nowSql)->values();
            $roomStays = $stays->get($room->id, collect());
            $inHouse = $roomStays->where('status', 'in_house');
            $in = $inHouse->first();
            $coming = $roomStays->where('status', 'reserved')->filter(fn (Stay $s) => $s->arrival_date->toDateString() <= $tomorrow)->sortBy('arrival_date')->first();
            $left = $roomStays->where('status', 'checked_out')->sortByDesc('checked_out_on')->first();
            [$stay, $state] = $in ? [$in, 'in_house'] : ($coming ? [$coming, 'arriving'] : ($left ? [$left, 'left'] : [null, 'empty']));
            $f = $findings->get($room->id, collect());
            $suggested = $roomDoors->contains(fn (Door $d) => $d->isSuggested());

            $verdict = match (true) {
                !$started => $room->isBlocked() ? 'blocked' : 'pending',
                $roomDoors->isEmpty() => 'no_door',
                $f->where('level', 'warn')->isNotEmpty() => 'check',
                $f->where('code', 'guest_no_card')->isNotEmpty() => 'waiting',
                $state === 'in_house' => 'ok',
                $state === 'arriving' => $live->isNotEmpty() ? 'ready' : 'waiting',
                $room->isBlocked() => 'blocked',
                default => 'idle',
            };

            return [
                'room'      => $room,
                'label'     => self::roomLabel($room),
                'doors'     => $roomDoors,
                'suggested' => $suggested,
                'cards'     => $live,
                'all_cards' => $detail ? $allCards : collect(),   // the room's own list, only in the detail
                'last_end'  => $live->isNotEmpty() ? null : ($detail ? $allCards->first()?->end_at : $roomDoors->map(fn (Door $d) => $lastEnds->get($d->door_id))->filter()->max()),
                'stay'      => $stay,
                'inmates'   => $inHouse->values(),
                'state'     => $state,
                'findings'  => $f->values(),
                'expiring'  => $live->contains(fn (DoorCard $c) => $c->end_at <= $soonSql),
                'verdict'   => $verdict,
                'timeline'  => $detail ? $history->timeline($events, $allCards, $doorsById, $roomStays->values(), 200) : collect(),
            ];
        })->sort(function ($a, $b) {
            $ba = $a['room']->building; $bb = $b['room']->building;

            return [(int) $ba?->sort_order, mb_strtolower((string) $ba?->name)] <=> [(int) $bb?->sort_order, mb_strtolower((string) $bb?->name)]
                ?: strnatcasecmp($a['room']->number, $b['room']->number);
        })->values();

        $inHouse = $rows->where('state', 'in_house');
        // Doors still without a room and their live cards. This is the door-matching job, so every card counts here, master cards too
        // (a card on a door with no room is a master card once Door cards is live, but its door still has to be matched or left alone).
        $unmatchedDoorIds = $doors->whereNull('room_id')->pluck('door_id');
        $unmatchedCards = $unmatchedDoorIds->isEmpty() ? collect()
            : DoorCard::whereIn('door_id', $unmatchedDoorIds)->whereNull('disabled_at')->where('end_at', '>', $nowSql)->orderByDesc('end_at')->get()->groupBy('door_id');
        $unmatchedDoors = $doors->whereNull('room_id')->map(fn (Door $d) => [
            'door'  => $d,
            'cards' => $unmatchedCards->get($d->door_id, collect())->values(),
        ])->filter(fn ($x) => $x['cards']->isNotEmpty())->values();

        return [
            'now'       => $now,
            'reader'    => $run['reader'],
            'stage'     => DoorCards::stage(),
            'started'   => $started,
            'rows'      => $rows,
            'buildings' => $rooms->map(fn (Room $r) => $r->building)->unique('id')->sortBy(fn ($b) => [(int) $b->sort_order, mb_strtolower($b->name)], SORT_REGULAR)->values(),
            'unmatched' => $unmatchedDoors,
            'counts'    => [
                'rooms'     => $rows->count(),
                'in_house'  => $inHouse->count(),
                'with_card' => $inHouse->filter(fn ($r) => $r['cards']->isNotEmpty())->count(),
                'expiring'  => $rows->where('expiring', true)->count(),
                'check'     => $rows->where('verdict', 'check')->count(),
                'no_door'   => $rows->filter(fn ($r) => $r['doors']->isEmpty())->count(),
                'matched'   => $rows->filter(fn ($r) => $r['doors']->isNotEmpty())->count(),
                'suggested' => $rows->where('suggested', true)->count(),
                'confirmed' => $rows->filter(fn ($r) => $r['doors']->isNotEmpty() && !$r['suggested'])->count(),
            ],
        ];
    }

    /** How the reader is doing: none (no reader made), waiting (made, never reported), ok, error (cannot read BTLock) or silent (not heard from for a while). */
    public function reader(Carbon $now): array
    {
        $device = DoorDevice::active()->orderByDesc('last_seen_at')->orderByDesc('id')->first();
        if (!$device) {
            return ['state' => 'none', 'device' => null, 'seen' => null, 'message' => 'No reader is set up yet.'];
        }
        if (!$device->last_seen_at) {
            return ['state' => 'waiting', 'device' => $device, 'seen' => null, 'message' => 'Waiting for the reader on the front-desk PC to report for the first time.'];
        }
        $seen = $device->last_seen_at->copy()->setTimezone(DoorCards::timezone());
        if ($device->last_state === 'error') {
            return ['state' => 'error', 'device' => $device, 'seen' => $seen, 'message' => 'The reader cannot read BTLock: ' . ($device->last_error ?: 'no reason given') . '. What is shown below may be out of date.'];
        }
        if ($device->last_seen_at->lt(now()->subMinutes(DoorCards::silentMinutes()))) {
            return ['state' => 'silent', 'device' => $device, 'seen' => $seen, 'message' => 'The reader has not reported since ' . $seen->format('D d/m H:i') . '. Is the front-desk PC on? What is shown below may be out of date.'];
        }

        return ['state' => 'ok', 'device' => $device, 'seen' => $seen, 'message' => 'The reader reported at ' . $seen->format('H:i') . '.'];
    }

    public static function roomLabel(Room $room): string
    {
        $b = $room->building;

        return trim(($b?->code ?: $b?->name ?: '') . ' · ' . $room->number, ' ·');
    }

    /** "Sat 26/12 12:30". */
    public static function fmt(?Carbon $t): string
    {
        return $t ? $t->format('D d/m H:i') : '—';
    }

    /** "3 days 1 h" / "40 min": how much longer the first moment is than the second. */
    public static function span(Carbon $later, Carbon $earlier): string
    {
        $min = max(0, (int) round(abs($earlier->floatDiffInMinutes($later))));
        $d = intdiv($min, 1440);
        $h = intdiv($min % 1440, 60);
        $m = $min % 60;
        if ($d) {
            return $d . ' day' . ($d === 1 ? '' : 's') . ($h ? ' ' . $h . ' h' : '');
        }

        return $h ? $h . ' h' . ($m ? ' ' . $m . ' min' : '') : $m . ' min';
    }
}
