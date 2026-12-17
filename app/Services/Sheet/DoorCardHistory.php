<?php

namespace App\Services\Sheet;

use App\Models\Sheet\Door;
use App\Models\Sheet\DoorCard;
use App\Models\Sheet\DoorCardEvent;
use App\Models\Sheet\Stay;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What happened to the key cards of a room, in words: who made a card, when and for which guest, and what changed later (extended, moved to
 * another door, disabled...). Read only. BTLock keeps no log of changes, so the events are what the reader noticed (see DoorCardIngest);
 * "for whom" is worked out from the Daily Sheet (the stay in that room on that day), not from BTLock.
 */
class DoorCardHistory
{
    /** kind => [label, icon, tone] */
    public const KINDS = [
        'issued'        => ['Card issued',             'bi-credit-card-2-front', 'green'],
        'reissued'      => ['Card written again',      'bi-arrow-repeat',        'blue'],
        'extended'      => ['Card extended',           'bi-calendar-plus',       'blue'],
        'shortened'     => ['Card shortened',          'bi-calendar-minus',      'amber'],
        'start_changed' => ['Start time changed',      'bi-clock',               'grey'],
        'moved'         => ['Re-assigned to another door', 'bi-arrow-left-right', 'amber'],
        'disabled'      => ['Card disabled',           'bi-slash-circle',        'red'],
        'enabled'       => ['Card switched back on',   'bi-check-circle',        'green'],
    ];

    /** A card made up to this many days before the guest arrives is "made ahead", not "added later". */
    private const AHEAD_DAYS = 3;

    /**
     * One room's timeline, newest first.
     *
     * @param  Collection<int, DoorCardEvent>  $events    events on this room's doors (as the card's door or the door it came from)
     * @param  Collection<int, DoorCard>       $cards     this room's cards (an "issued" line is made from the card itself when no event says so)
     * @param  Collection<string, Door>        $doorsById every door by BTLock id (for names)
     * @param  Collection<int, Stay>           $roomStays the room's stays
     */
    public function timeline(Collection $events, Collection $cards, Collection $doorsById, Collection $roomStays, int $limit = 40): Collection
    {
        $have = $events->where('kind', 'issued')->pluck('card_no')->flip();
        foreach ($cards as $card) {
            if (!$have->has($card->card_no)) {
                $events->push(new DoorCardEvent([
                    'card_no' => $card->card_no, 'kind' => 'issued', 'door_id' => $card->door_id, 'actor' => $card->issuer_id, 'happened_at' => $card->issued_at,
                    'to_value' => $card->end_at, 'seen_at' => $card->first_seen_at ?? now(),
                ]));
            }
        }

        $door = fn (?string $id) => $id ? 'door ' . ($doorsById->get($id)?->label() ?? $id) : null;

        return $events->map(function (DoorCardEvent $e) use ($roomStays, $door) {
            [$label, $icon, $tone] = self::KINDS[$e->kind] ?? [ucfirst(str_replace('_', ' ', $e->kind)), 'bi-dot', 'grey'];
            $when = $e->whenHotel();
            $stay = in_array($e->kind, ['issued', 'reissued'], true) ? $this->stayAt($roomStays, $when) : $this->stayAt($roomStays, $when, false);
            $arrived = $stay?->arrival_date?->toDateString();
            $detail = match ($e->kind) {
                'issued'        => $e->to_value ? 'Valid until ' . DoorCardCheck::fmt(Carbon::parse($e->to_value, DoorCards::timezone())) . '.' : null,
                'reissued'      => ($e->to_value ? 'Now valid until ' . DoorCardCheck::fmt(Carbon::parse($e->to_value, DoorCards::timezone())) : 'Written again')
                    . ($e->from_value ? ' (was ' . DoorCardCheck::fmt(Carbon::parse($e->from_value, DoorCards::timezone())) . ')' : '') . ($e->from_door_id ? ', from ' . $door($e->from_door_id) . ' to ' . $door($e->door_id) : '') . '.',
                'extended', 'shortened' => DoorCardCheck::fmt(Carbon::parse($e->from_value, DoorCards::timezone())) . ' → ' . DoorCardCheck::fmt(Carbon::parse($e->to_value, DoorCards::timezone())),
                'start_changed' => DoorCardCheck::fmt(Carbon::parse($e->from_value, DoorCards::timezone())) . ' → ' . DoorCardCheck::fmt(Carbon::parse($e->to_value, DoorCards::timezone())),
                'moved'         => 'From ' . $door($e->from_door_id) . ' to ' . $door($e->door_id) . '.',
                default         => null,
            };
            $made = $e->kind === 'issued' && $stay && $arrived ? $when->toDateString() : null;

            return [
                'kind'    => $e->kind, 'label' => $label, 'icon' => $icon, 'tone' => $tone,
                'when'    => $when, 'exact' => $e->hasExactTime(),
                'who'     => $e->actor,
                'card_no' => $e->card_no, 'detail' => $detail,
                'guest'   => $stay?->displayName(), 'stay_id' => $stay?->id,
                'ahead'   => $made !== null && $arrived > $made,   // made before the guest arrived
                'late'    => $made !== null && $arrived < $made,   // made on a later day than the guest's arrival: added later
            ];
        })->sortByDesc(fn ($x) => $x['when']->timestamp)->take($limit)->values();
    }

    /**
     * The stay a card event belongs to: the guest in the room on that day or, for a card made ahead, the one arriving in the next few days.
     * Several can overlap in a shared room: the latest to arrive wins.
     */
    public function stayAt(Collection $stays, Carbon $when, bool $allowAhead = true): ?Stay
    {
        $d = $when->toDateString();
        $in = $stays->filter(fn (Stay $s) => $s->status !== 'cancelled' && $s->arrival_date && $s->arrival_date->toDateString() <= $d
            && (!$s->checked_out_on || $s->checked_out_on->toDateString() >= $d));
        if ($in->isNotEmpty()) {
            return $in->sortByDesc(fn (Stay $s) => $s->arrival_date->timestamp)->first();
        }
        if (!$allowAhead) {
            return null;
        }
        $limit = $when->copy()->addDays(self::AHEAD_DAYS)->toDateString();

        return $stays->filter(fn (Stay $s) => $s->status !== 'cancelled' && $s->arrival_date && $s->arrival_date->toDateString() > $d && $s->arrival_date->toDateString() <= $limit)
            ->sortBy(fn (Stay $s) => $s->arrival_date->timestamp)->first();
    }

    /**
     * For the stay panel on the Daily Sheet ("Card issued"): the cards of the guest's room that are live or were made since a few days
     * before they arrived, each with when it was issued and by whom. Only doors a person has confirmed count. Null when the room has none.
     *
     * @return array{doors: Collection, cards: Collection}|null
     */
    public function cardsForStay(Stay $stay): ?array
    {
        return $this->cardsForStays(collect([$stay]))[$stay->id] ?? null;
    }

    /**
     * The same for many stays at once (the Daily Sheet's card chips): two queries however many stays there are.
     *
     * @param  Collection<int, Stay>  $stays
     * @return array<int, array{doors: Collection, cards: Collection}|null>  keyed by stay id
     */
    public function cardsForStays(Collection $stays): array
    {
        $stays = $stays->filter(fn (Stay $s) => $s->room_id)->values();
        $out = $stays->mapWithKeys(fn (Stay $s) => [$s->id => null])->all();
        if ($stays->isEmpty()) {
            return $out;
        }
        $doorsByRoom = Door::whereIn('room_id', $stays->pluck('room_id')->unique())->whereNotNull('confirmed_at')->get()->groupBy('room_id');
        if ($doorsByRoom->isEmpty()) {
            return $out;
        }
        $now = DoorCards::now();
        $nowSql = $now->format('Y-m-d H:i:s');
        $sinceOf = fn (Stay $s) => ($s->arrival_date ?? $now)->copy()->subDays(self::AHEAD_DAYS)->startOfDay()->format('Y-m-d H:i:s');
        $earliest = $stays->map($sinceOf)->min();

        $cardsByDoor = DoorCard::notMaster()->whereIn('door_id', $doorsByRoom->flatten()->pluck('door_id'))
            ->where(fn ($q) => $q->where(fn ($l) => $l->whereNull('disabled_at')->where('end_at', '>', $nowSql))->orWhereNull('issued_at')->orWhere('issued_at', '>=', $earliest))
            ->get()->groupBy('door_id');

        foreach ($stays as $stay) {
            $doors = $doorsByRoom->get($stay->room_id);
            if (!$doors || $doors->isEmpty()) {
                continue;
            }
            $since = $sinceOf($stay);
            $cards = $doors->flatMap(fn (Door $d) => $cardsByDoor->get($d->door_id, collect()))
                ->filter(fn (DoorCard $c) => ($c->disabled_at === null && $c->end_at !== null && $c->end_at > $nowSql) || $c->issued_at === null || $c->issued_at >= $since)
                ->sortByDesc(fn (DoorCard $c) => ($c->issued_at ?? '') . '|' . str_pad((string) $c->id, 12, '0', STR_PAD_LEFT))
                ->take(8)->values()
                ->map(function (DoorCard $c) use ($nowSql) {
                    [$label, $tone] = match (true) {
                        $c->disabled_at !== null                          => ['Disabled', 'red'],
                        $c->end_at !== null && $c->end_at <= $nowSql      => ['Ended', 'grey'],
                        $c->begin_at !== null && $c->begin_at > $nowSql   => ['Not started yet', 'blue'],
                        default                                           => ['Live', 'green'],
                    };

                    return ['card' => $c, 'status' => $label, 'tone' => $tone];
                });
            $out[$stay->id] = ['doors' => $doors->values(), 'cards' => $cards];
        }

        return $out;
    }

    /**
     * What the Daily Sheet's small card chip shows for each stay: the card to look at (a live one first, else the latest made), when it was
     * issued and by whom. A guest in the house whose room has a confirmed door but no card gets "n: 0". Stays with no confirmed door are left out.
     *
     * @param  Collection<int, Stay>  $stays
     * @return array<int, array{n:int, card:?int, status:?string, tone:?string, issued:?string, by:?string, title:string}>
     */
    public function summaryForStays(Collection $stays): array
    {
        $out = [];
        foreach ($this->cardsForStays($stays) as $stayId => $k) {
            if ($k === null) {
                continue;
            }
            $stay = $stays->firstWhere('id', $stayId);
            $pick = $k['cards']->firstWhere('status', 'Live') ?? $k['cards']->first();
            if (!$pick) {
                if ($stay?->status === 'in_house') {
                    $out[$stayId] = ['n' => 0, 'card' => null, 'status' => null, 'tone' => null, 'issued' => null, 'by' => null, 'title' => 'BTLock has no card for this room since the guest arrived.'];
                }
                continue;
            }
            $c = $pick['card'];
            $issued = $c->issuedAt() ? DoorCardCheck::fmt($c->issuedAt()) : null;
            $out[$stayId] = [
                'n' => $k['cards']->count(), 'card' => (int) $c->card_no, 'status' => $pick['status'], 'tone' => $pick['tone'], 'issued' => $issued, 'short' => $c->issuedAt()?->format('d/m H:i'), 'by' => $c->issuer_id,
                'title' => 'Card ' . $c->card_no . ' · ' . $pick['status'] . ' · issued ' . ($issued ?? 'at a time BTLock did not record') . ($c->issuer_id ? ' by ' . $c->issuer_id : '') . ($k['cards']->count() > 1 ? ' · ' . $k['cards']->count() . ' cards in all' : ''),
            ];
        }

        return $out;
    }
}
