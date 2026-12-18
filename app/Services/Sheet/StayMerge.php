<?php

namespace App\Services\Sheet;

use App\Models\Guest;
use App\Models\Sheet\Building;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Facture;
use App\Models\Sheet\PaymentAllocation;
use App\Models\Sheet\PushItem;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\Sheet\StayMove;
use App\Models\Sheet\StayPerson;
use App\Models\Sheet\SyncLink;
use App\Models\Sheet\SyncWarning;
use App\Models\User;
use App\Services\HistoryRecorder;
use App\Support\PersonName;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Move to another room" onto a room that already holds the same guest.
 *
 * The Google Sheet cannot say a guest changed rooms: the row of the old room goes and a row typed into the new room becomes a second stay
 * for the same person. Moving the first one there used to be refused ("occupied"). Now:
 *  - the occupant is the SAME guest (same name without title, same company, same arrival date): the move is a merge. The stay already in
 *    the new room stays as the guest's record (it is the one the sheet's row feeds), the record in the old room ends, the old room is free;
 *  - the occupant is somebody else: refused, except for somebody with permission sheet.move_keep (a super admin always) who ticks "Force": the same merge, and it says so.
 *
 * Nothing is lost and nothing is counted twice. The surviving stay keeps its own arrival date, rate and company, so the nights are counted
 * once (room days are worked out from dates, they are not stored). Charges, payments, factures, notes, people and moves of the ending
 * record are carried over, except the amounts of its sheet-owned lines when the surviving record's sheet row already shows that money
 * (the same money the sheet moved with the guest). Where both show an amount and they differ, the person says whether it is the same money
 * ("carried over": the new room's amount wins) or extra ("added"), as in the "Moved" dialog. Nothing is written to the Google Sheet: the
 * push is paused for the merge and what was waiting for the ending record is dropped, so the sheet's rows are neither cleared nor rewritten.
 */
class StayMerge
{
    private const KINDS = ['resto', 'laundry', 'other'];

    public function __construct(private StayService $stays, private SheetMoves $moves) {}

    /** Same person, spelled alike: the name without its title, the company and the arrival date all match. */
    public function sameGuest(Stay $a, Stay $b): bool
    {
        $name = PersonName::slug($a->guest_name);

        return $name !== '' && $name === PersonName::slug($b->guest_name)
            && (int) $a->company_id === (int) $b->company_id
            && $a->arrival_date->isSameDay($b->arrival_date);
    }

    /**
     * Why two records are not "the same guest", in words: what matched and what did not (name without title, company, arrival date).
     * E.g. "same name and company, but the arrival dates differ (14/12 vs 15/12)". $short leaves out what matched and the two dates (History
     * already says them and keeps only 250 characters): "the arrival dates differ".
     */
    public function whyDifferent(Stay $a, Stay $b, bool $short = false): string
    {
        $a->loadMissing('company');
        $b->loadMissing('company');
        $same = [];
        $diff = [];
        PersonName::slug($a->guest_name) === PersonName::slug($b->guest_name) ? $same[] = 'name' : $diff[] = 'the names differ (' . $a->displayName() . ' vs ' . $b->displayName() . ')';
        (int) $a->company_id === (int) $b->company_id ? $same[] = 'company' : $diff[] = 'the companies differ (' . ($a->company->name ?? 'Individual') . ' vs ' . ($b->company->name ?? 'Individual') . ')';
        $a->arrival_date->isSameDay($b->arrival_date) ? $same[] = 'arrival date' : $diff[] = 'the arrival dates differ' . ($short ? '' : ' (' . $a->arrival_date->format('d/m') . ' vs ' . $b->arrival_date->format('d/m') . ')');

        return ($same && !$short ? 'same ' . implode(' and ', $same) . ', but ' : '') . implode('; ', $diff);
    }

    /**
     * What a move into $to does: 'move' (the room is free), 'merge' (the same guest holds it) or 'force' (somebody else does and the person
     * asked for it and has permission sheet.move_keep, which a super admin always has). Anything else is refused with the reason, the same
     * words as before for a taken or blocked room.
     *
     * @return array{mode: string, into: ?Stay}
     */
    public function decide(Stay $stay, Room $to, Carbon $on, bool $force, ?User $user): array
    {
        $on = $on->copy()->startOfDay();
        $open = ['reserved', 'in_house'];
        // the same guest's record in that room is a merge whatever its dates say (one that leaves today would otherwise count as "free" and the
        // guest would end up twice in the same room)
        if (!$to->isBlocked() && in_array($stay->status, $open, true)) {
            $twin = Stay::where('room_id', $to->id)->where('id', '!=', $stay->id)->whereIn('status', $open)->get()->first(fn (Stay $s) => $this->sameGuest($stay, $s));
            if ($twin) {
                return ['mode' => 'merge', 'into' => $twin];
            }
        }
        $planned = $stay->planned_departure && $stay->planned_departure->gt($on) ? $stay->planned_departure : null;
        $hits = $this->stays->conflicts($to, $on, $planned, $stay->id);
        if ($to->isBlocked() || $hits->isEmpty()) {
            return ['mode' => 'move', 'into' => null];   // the move itself says whether the room can be used
        }
        $into = $hits->count() === 1 ? $hits->first() : null;
        if (!$into || !in_array($into->status, ['reserved', 'in_house'], true) || !in_array($stay->status, ['reserved', 'in_house'], true)) {
            return ['mode' => 'move', 'into' => null];   // StayService::move refuses with the usual words
        }
        if ($this->sameGuest($stay, $into)) {
            return ['mode' => 'merge', 'into' => $into];
        }
        $mayForce = (bool) $user?->hasPermission('sheet', 'move_keep');
        if ($force && $mayForce) {
            return ['mode' => 'force', 'into' => $into];
        }

        throw ValidationException::withMessages(['to_room_id' => "Room {$to->number} is taken by {$into->displayName()}, who is not treated as the same guest as {$stay->displayName()}: {$this->whyDifferent($stay, $into)}. A merge needs the name, company and arrival date to match."
            . ($mayForce ? ' Tick Force and choose which of the two records to keep.' : ' Ask a super admin, or a colleague who may choose which record to keep, if one of them has to go.')]);
    }

    /** A guest of another room who looks like this one (same name, company and arrival date): the row that was typed into the new room. */
    public function twin(Stay $stay): ?array
    {
        $other = Stay::with('room.building')->whereIn('status', ['reserved', 'in_house'])->where('id', '!=', $stay->id)->where('room_id', '!=', $stay->room_id)->get()
            ->first(fn (Stay $s) => $this->sameGuest($stay, $s));
        if (!$other) {
            return null;
        }

        return [
            'stay'   => $other,
            'room'   => $other->room,
            'label'  => $other->room->building->name . ' · ' . $other->room->number,
            'choose' => $this->moves->needsChoice($this->moves->figures($stay), $this->moves->figures($other)),
        ];
    }

    /**
     * Guests who are in more than one room at once: open stays with the same name, company and arrival date. For the super admin's
     * "Duplicate guests" list on the Daily Sheet.
     *
     * @return \Illuminate\Support\Collection<int, array{name: string, company: string, arrival: string, choose: bool, stays: array}>
     */
    public function duplicates(): \Illuminate\Support\Collection
    {
        return Stay::with(['room.building', 'company'])->whereIn('status', ['reserved', 'in_house'])->get()
            ->groupBy(fn (Stay $s) => PersonName::slug($s->guest_name) . '|' . (int) $s->company_id . '|' . $s->arrival_date->toDateString())
            ->filter(fn ($group, $key) => $group->count() > 1 && !str_starts_with($key, '|'))
            ->map(function ($group) {
                $group = $group->sortBy(fn (Stay $s) => $s->room->building->name . ' ' . str_pad((string) $s->room->number, 8, '0', STR_PAD_LEFT))->values();
                $figures = $group->map(fn (Stay $s) => $this->moves->figures($s));
                $real = $group->map(fn (Stay $s) => $s->figures(today()));
                $choose = $figures->contains(fn ($a, $i) => $figures->contains(fn ($b, $j) => $i < $j && $this->moves->needsChoice($a, $b)));
                $first = $group->first();

                return [
                    'name' => $first->displayName(), 'company' => $first->company->name ?? 'Individual', 'arrival' => $first->arrival_date->format('d/m/Y'), 'choose' => $choose,
                    'stays' => $group->map(fn (Stay $s, $i) => ['id' => $s->id, 'room' => $s->room->number, 'label' => $s->room->building->name . ' · ' . $s->room->number, 'figures' => $figures[$i],
                        // what the Daily Sheet table shows for this record (all payments, not only the ones the sheet typed), to tell the records apart
                        'paid' => $real[$i]['paid'], 'due' => $real[$i]['due']])->all(),
                ];
            })->values();
    }

    /**
     * $keep is the final record: every other open stay of the same guest (same name, company, arrival date) is merged into it and its room
     * becomes empty. All or nothing. @return array{kept: Stay, emptied: array<int, string>, text: string}
     */
    public function mergeDuplicates(Stay $keep, ?string $amounts, ?int $userId): array
    {
        $keep->loadMissing('room.building', 'company');
        if (!in_array($keep->status, ['reserved', 'in_house'], true)) {
            throw ValidationException::withMessages(['keep' => 'That record is not in the house any more.']);
        }
        $others = Stay::with('room.building', 'company')->whereIn('status', ['reserved', 'in_house'])->where('id', '!=', $keep->id)->get()
            ->filter(fn (Stay $s) => $this->sameGuest($keep, $s))->values();
        if ($others->isEmpty()) {
            throw ValidationException::withMessages(['keep' => 'This guest is not in another room (any more), so there is nothing to merge.']);
        }
        $on = today()->max($keep->arrival_date);
        $emptied = $others->map(fn (Stay $s) => $s->room->number)->all();
        $name = $keep->displayName();
        $roomNo = $keep->room->number;

        DB::transaction(function () use ($keep, $others, $on, $amounts, $userId) {
            foreach ($others as $other) {
                $this->merge($other, $keep, $on, 'Duplicate entry merged', $amounts, false, $userId);
            }
        });
        $text = "Kept room {$roomNo} as the final record of {$name}; merged the duplicate entr" . (count($emptied) === 1 ? 'y' : 'ies') . ' of room' . (count($emptied) === 1 ? ' ' : 's ') . implode(', ', $emptied) . ' into it. ' . (count($emptied) === 1 ? 'That room is' : 'Those rooms are') . ' empty now.';
        app(HistoryRecorder::class)->describeAs($text);

        return ['kept' => $keep, 'emptied' => $emptied, 'text' => $text];
    }

    /**
     * Buildings, floors and rooms for the move form, with what is in each room: free, blocked, taken, 'same' (the same guest: a merge)
     * and, for somebody with sheet.move_keep (a super admin always), 'force' (somebody else: a forced merge). `merge` holds, per room that would be merged, the amounts to compare.
     *
     * @return array{tree: array, merge: array}
     */
    public function tree(Stay $stay, bool $canForce): array
    {
        // loaded together: the facts of every occupied room are worked out below, which must not cost a few queries per room
        $open = Stay::with(['company', 'charges', 'allocations.payment'])->withExists('invoices')->whereIn('status', ['reserved', 'in_house'])->where('id', '!=', $stay->id)->get()->keyBy('room_id');
        $stay->loadMissing('company', 'charges', 'allocations.payment', 'room');
        $mine = $this->moves->figures($stay);
        $invoiced = $stay->invoices()->exists();
        // what a person needs to choose which record to keep: arrival, rate, company, and where the money stands today
        $facts = function (Stay $s, string $room) {
            $f = $s->figures(today());

            return ['name' => $s->displayName(), 'room' => $room, 'arrival' => $s->arrival_date->format('d/m/Y'), 'rate' => round((float) $s->rate, 2), 'company' => $s->company->name ?? 'Individual', 'paid' => $f['paid'], 'due' => $f['due']];
        };
        $myFacts = $facts($stay, $stay->room->number);
        $merge = new \ArrayObject();   // an object: the nested arrow functions below copy a plain array, and the entries would be lost

        $buildings = Building::active()->orderBy('name')->with(['floors' => fn ($q) => $q->orderBy('number'), 'floors.rooms' => fn ($q) => $q->orderByRaw('LENGTH(number), number')])->get()
            ->map(fn ($b) => [
                'id' => $b->id, 'name' => $b->name,
                'floors' => $b->floors->filter(fn ($f) => $f->rooms->isNotEmpty())->map(fn ($f) => [
                    'id' => $f->id, 'name' => $f->heading(),
                    'rooms' => $f->rooms->reject(fn ($r) => $r->id === $stay->room_id)->map(function ($r) use ($open, $stay, $mine, $canForce, $merge, $invoiced, $facts, $myFacts) {
                        $other = $open[$r->id] ?? null;
                        if ($r->isBlocked()) {
                            return ['id' => $r->id, 'number' => $r->number, 'state' => 'blocked', 'note' => 'blocked'];
                        }
                        if (!$other) {
                            return ['id' => $r->id, 'number' => $r->number, 'state' => 'free', 'note' => ''];
                        }
                        $same = $this->sameGuest($stay, $other);
                        if ($same || $canForce) {
                            $theirs = $this->moves->figures($other);
                            $merge[$r->id] = ['kind' => $same ? 'same' : 'force', 'name' => $other->displayName(), 'room' => $r->number, 'new' => $theirs, 'old' => $mine,
                                'choose' => $this->moves->needsChoice($mine, $theirs), 'invoiced' => $invoiced, 'targetInvoiced' => (bool) $other->invoices_exists,
                                'why' => $same ? null : $this->whyDifferent($stay, $other),
                                'mover' => $myFacts, 'target' => $facts($other, $r->number)];
                        }

                        return ['id' => $r->id, 'number' => $r->number, 'state' => $same ? 'same' : ($canForce ? 'force' : 'taken'),
                            'note' => $same ? 'same guest, will be merged' : 'occupied · ' . $other->displayName()];
                    })->values()->all(),
                ])->values()->all(),
            ])->all();

        return ['tree' => $buildings, 'merge' => $merge->getArrayCopy()];
    }

    /**
     * Merge $from (the record being moved) with $into (the record in the room it moves to), as of $on. Normally $into stays and $from ends.
     * $keepMover (Force with a choice: permission sheet.move_keep) is the other way round: $from stays, takes the room and the sheet row of $into, and
     * $into ends. Either way the room $from leaves is free. Returns the move recorded on the surviving record, that record, and a sentence
     * that says what was done and carried over (shown to the person and written to History).
     *
     * @return array{move: StayMove, text: string, kept: Stay}
     */
    public function merge(Stay $from, Stay $into, Carbon $on, string $reason, ?string $amounts, bool $forced, ?int $userId, bool $keepMover = false): array
    {
        $on = $on->copy()->startOfDay();
        $from->loadMissing('room.building', 'room.floor');
        $into->loadMissing('room.building', 'room.floor');
        $fail = fn (string $m) => throw ValidationException::withMessages(['to_room_id' => $m]);
        $keepMover = $keepMover && $forced;   // the other record can only be chosen when forcing: the same guest's merge keeps the room's record
        $ending = $keepMover ? $into : $from;
        $survivor = $keepMover ? $from : $into;

        $this->stays->assertMovable($from, $into->room, $on, $reason);
        if ($ending->invoices()->exists()) {
            $fail("The record in room {$ending->room->number} is already on an invoice, so it cannot be the one that ends. Delete that invoice first" . ($forced ? ', or keep that record instead.' : ', then move.'));
        }
        if (!in_array($into->status, ['reserved', 'in_house'], true)) {
            $fail("The record in room {$into->room->number} is not in the house any more.");
        }
        $mine = $this->moves->figures($from);
        $theirs = $this->moves->figures($into);
        $choose = $this->moves->needsChoice($mine, $theirs);
        if ($choose && !in_array($amounts, ['carried', 'added'], true)) {
            $fail("The two records show different amounts. Say whether they are the same money (carried over) or extra.");
        }
        $added = $choose && $amounts === 'added';

        $paused = PushQueue::$paused;
        PushQueue::$paused = true;   // the sheet is where this came from: nothing is written to it and no row of it is cleared
        try {
            return DB::transaction(function () use ($from, $into, $on, $reason, $userId, $forced, $added, $keepMover, $ending, $survivor) {
                $label = fn (Room $r) => $r->building->name . ' · ' . $r->floor->heading() . ' · Room ' . $r->number;
                $fromRoom = $from->room;
                $toRoom = $into->room;
                $fromName = $from->displayName();
                $intoName = $into->displayName();
                $why = $forced ? $this->whyDifferent($from, $into, true) : '';
                $keptFacts = $keepMover ? 'arrived ' . $from->arrival_date->format('d/m') . ', ' . number_format((float) $from->rate, 2) . ' a night' : '';

                // the target room's sheet row is the one that goes on feeding the surviving record: its amounts are "the sheet's money"
                $carried = $this->absorb($survivor, $ending, $added, $into);

                StayMove::where('stay_id', $ending->id)->update(['stay_id' => $survivor->id]);
                $move = StayMove::create([
                    'stay_id' => $survivor->id, 'from_room_id' => $fromRoom->id, 'to_room_id' => $toRoom->id,
                    'from_label' => $label($fromRoom), 'to_label' => $label($toRoom),
                    'moved_on' => $on, 'reason' => mb_substr(trim($reason), 0, 255), 'user_id' => $userId,
                ]);

                if ($keepMover) {
                    // The moving record stays and takes over room $toRoom, so it takes over that room's sheet row too: the link (key, baseline and
                    // all) and any removed-row warning move to it, which makes the next pull a no-op for that row (it keeps its own arrival date,
                    // rate and company until the sheet changes them). What it had for the room it leaves is dropped: that row is no longer its.
                    SyncLink::where('kind', 'stay')->where('stay_id', $from->id)->delete();
                    SyncLink::where('kind', 'stay')->where('stay_id', $into->id)->update(['stay_id' => $from->id, 'room_id' => $toRoom->id]);
                    SyncWarning::where('stay_id', $from->id)->delete();
                    SyncWarning::where('stay_id', $into->id)->update(['stay_id' => $from->id]);
                    PushItem::where('stay_id', $from->id)->delete();   // meant for the row it leaves: would land in the other room's row
                    PushItem::where('stay_id', $into->id)->delete();
                    $from->update(['room_id' => $toRoom->id]);
                    $from->setRelation('room', $toRoom);
                } else {
                    // the old room's sheet row no longer belongs to a guest here; nothing in the sheet is touched
                    SyncLink::where('kind', 'stay')->where('stay_id', $from->id)->delete();
                    SyncWarning::where('stay_id', $from->id)->delete();
                    PushItem::where('stay_id', $from->id)->delete();
                }

                // History keeps 250 characters: what was kept and deleted comes first, the reason it was not "the same guest" last
                $what = $carried ? ' Carried over: ' . implode(', ', $carried) . '.' : '';
                $free = " Room {$fromRoom->number} is free.";
                $text = match (true) {
                    $forced && $keepMover => "Forced a move: kept the record of {$fromName} ({$keptFacts}) and put it in room {$toRoom->number}, deleting the one there (arrived {$into->arrival_date->format('d/m')}, " . number_format((float) $into->rate, 2) . " a night)." . $free . $what . " Not the same guest: {$why}.",
                    $forced => "Forced a move: the record of {$fromName} in room {$fromRoom->number} was deleted and the record in room {$toRoom->number} stays." . $free . $what . " Not the same guest: {$why}.",
                    default => "Merged the record of {$fromName} in room {$fromRoom->number} into the one in room {$toRoom->number} (same guest, company and arrival date)." . $free . $what,
                };
                app(HistoryRecorder::class)->describeAs($text);
                app(HistoryRecorder::class)->subjectAs($survivor);   // the record that remains: it shows in that guest's history (the other one is gone)

                ChangeFeed::merged($ending, $survivor);   // other people's open panels on the ending record are told where the guest went
                $ending->delete();

                return ['move' => $move, 'text' => $text, 'kept' => $survivor];
            });
        } finally {
            PushQueue::$paused = $paused;
        }
    }

    /**
     * Everything on $from goes to $into. Returns what was carried over, as short phrases.
     *
     * $rowKeeper is the record whose sheet row goes on feeding $into (the one in the target room: $into itself, or $from when the moving
     * record is the one that stays). Its sheet-owned money is "the sheet's money"; what the other record had from ITS sheet row is the same
     * money (dropped) or an extra (kept, no longer owned by the sheet).
     *
     * @return array<int, string>
     */
    private function absorb(Stay $into, Stay $from, bool $added, Stay $rowKeeper): array
    {
        $dropped = $rowKeeper->is($into) ? $from : $into;
        // sheet-owned amounts: when the row that goes on shows the same kind of money it is the same money, so the other record's line is
        // dropped; when that row shows none, the line is kept (and no longer owned by the sheet: the next sync would otherwise remove it);
        // "added" keeps both
        foreach (self::KINDS as $kind) {
            $current = (float) Charge::where('stay_id', $rowKeeper->id)->where('kind', $kind)->where('from_sheet', true)->sum('amount');
            foreach (Charge::where('stay_id', $dropped->id)->where('kind', $kind)->where('from_sheet', true)->get() as $line) {
                if ($current > 0.004 && !$added) {
                    $line->delete();
                } else {
                    $line->update(['from_sheet' => false, 'description' => 'Before the move (Google Sheet)']);
                }
            }
        }
        $sheetPaid = fn (Stay $s) => PaymentAllocation::where('stay_id', $s->id)->whereHas('payment', fn ($q) => $q->where('from_sheet', true))->with('payment')->first();
        $current = $sheetPaid($rowKeeper);
        if ($theirs = $sheetPaid($dropped)) {
            if ($current && (float) $current->amount > 0.004 && !$added) {
                $payment = $theirs->payment;
                $theirs->delete();
                $payment->allocations()->exists() || $payment->delete();
            } else {
                $theirs->payment->update(['from_sheet' => false, 'reference' => 'Before the move']);
            }
        }

        $carried = [];
        $charges = Charge::where('stay_id', $from->id)->count();
        Charge::where('stay_id', $from->id)->update(['stay_id' => $into->id]);
        $charges && $carried[] = $charges . ($charges === 1 ? ' charge' : ' charges');

        $payments = 0;
        foreach (PaymentAllocation::where('stay_id', $from->id)->get() as $a) {
            $held = PaymentAllocation::where('stay_id', $into->id)->where('payment_id', $a->payment_id)->first();
            if ($held) {
                $held->update(['amount' => (float) $held->amount + (float) $a->amount]);
                $a->delete();
            } else {
                $a->update(['stay_id' => $into->id]);
            }
            $payments++;
        }
        $payments && $carried[] = $payments . ($payments === 1 ? ' payment' : ' payments');

        // factures: a number on both is one facture; the other row's others are kept but no longer the sheet's (its next change would remove them)
        $kept = Facture::where('stay_id', $rowKeeper->id)->pluck('number')->map('strval')->all();
        foreach (Facture::where('stay_id', $dropped->id)->get() as $f) {
            in_array((string) $f->number, $kept, true) ? $f->delete() : $f->update(['from_sheet' => false]);
        }
        $factures = Facture::where('stay_id', $from->id)->count();
        Facture::where('stay_id', $from->id)->update(['stay_id' => $into->id]);
        $factures && $carried[] = $factures . ($factures === 1 ? ' facture' : ' factures');

        $known = collect([$into->guest_name])->merge($into->people()->pluck('name'))->map(fn ($n) => PersonName::slug($n));
        $people = 0;
        foreach (StayPerson::where('stay_id', $from->id)->get() as $p) {
            if ($known->contains(PersonName::slug($p->name))) {
                $p->delete();
            } else {
                $p->update(['stay_id' => $into->id]);
                $known->push(PersonName::slug($p->name));
                $people++;
            }
        }
        $people && $carried[] = $people . ($people === 1 ? ' person' : ' people');

        // what the surviving record lacks: contact details, notes, a check-in, the number of guests
        $fill = [];
        foreach (['guest_email', 'guest_phone', 'special_requests'] as $col) {
            if (trim((string) $into->{$col}) === '' && trim((string) $from->{$col}) !== '') {
                $fill[$col] = $from->{$col};
            }
        }
        if (!$into->guest_id && $from->guest_id && Guest::whereKey($from->guest_id)->exists()) {
            $fill['guest_id'] = $from->guest_id;
        }
        $note = trim((string) $from->notes);
        if ($note !== '' && !str_contains((string) $into->notes, $note)) {
            $fill['notes'] = mb_substr(trim(trim((string) $into->notes) . "\n" . "From room {$from->room->number}: " . $note), 0, 500);
            $carried[] = 'the notes';
        }
        if ($from->status === 'in_house' && $into->status === 'reserved') {
            $fill['status'] = 'in_house';
            $fill['status_id'] = null;
        }
        $fill && $into->update($fill);
        app(StayPeople::class)->countAtLeast($into->refresh());
        if ((int) $from->pax > (int) $into->pax) {
            $into->update(['pax' => $from->pax]);
        }

        return $carried;
    }
}
