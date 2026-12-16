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
 *  - the occupant is somebody else: refused, except for a super admin who ticks "Force", which does the same merge and says so.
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
     * What a move into $to does: 'move' (the room is free), 'merge' (the same guest holds it) or 'force' (somebody else does and a super
     * admin asked for it). Anything else is refused with the reason, the same words as before for a taken or blocked room.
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
        if ($force && $user?->isSuperAdmin()) {
            return ['mode' => 'force', 'into' => $into];
        }

        throw ValidationException::withMessages(['to_room_id' => "Room {$to->number} is taken by {$into->displayName()}, who is not the same guest as {$stay->displayName()} (the name, company and arrival date must all match)."
            . ($user?->isSuperAdmin() ? ' As a super admin you can tick Force to keep that record and delete this one.' : '')]);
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
     * and, for a super admin, 'force' (somebody else: a forced merge). `merge` holds, per room that would be merged, the amounts to compare.
     *
     * @return array{tree: array, merge: array}
     */
    public function tree(Stay $stay, bool $canForce): array
    {
        $open = Stay::whereIn('status', ['reserved', 'in_house'])->where('id', '!=', $stay->id)->get()->keyBy('room_id');
        $mine = $this->moves->figures($stay);
        $merge = new \ArrayObject();   // an object: the nested arrow functions below copy a plain array, and the entries would be lost

        $buildings = Building::active()->orderBy('name')->with(['floors' => fn ($q) => $q->orderBy('number'), 'floors.rooms' => fn ($q) => $q->orderByRaw('LENGTH(number), number')])->get()
            ->map(fn ($b) => [
                'id' => $b->id, 'name' => $b->name,
                'floors' => $b->floors->filter(fn ($f) => $f->rooms->isNotEmpty())->map(fn ($f) => [
                    'id' => $f->id, 'name' => $f->heading(),
                    'rooms' => $f->rooms->reject(fn ($r) => $r->id === $stay->room_id)->map(function ($r) use ($open, $stay, $mine, $canForce, $merge) {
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
                                'choose' => $this->moves->needsChoice($mine, $theirs), 'invoiced' => $stay->invoices()->exists()];
                        }

                        return ['id' => $r->id, 'number' => $r->number, 'state' => $same ? 'same' : ($canForce ? 'force' : 'taken'),
                            'note' => $same ? 'same guest, will be merged' : 'occupied · ' . $other->displayName()];
                    })->values()->all(),
                ])->values()->all(),
            ])->all();

        return ['tree' => $buildings, 'merge' => $merge->getArrayCopy()];
    }

    /**
     * End $from by merging it into $into (the record that stays), as of $on. Returns the move that was recorded on $into and a sentence
     * that says what was carried over (shown to the person and written to History).
     *
     * @return array{move: StayMove, text: string}
     */
    public function merge(Stay $from, Stay $into, Carbon $on, string $reason, ?string $amounts, bool $forced, ?int $userId): array
    {
        $on = $on->copy()->startOfDay();
        $from->loadMissing('room.building', 'room.floor');
        $into->loadMissing('room.building', 'room.floor');
        $fail = fn (string $m) => throw ValidationException::withMessages(['to_room_id' => $m]);

        $this->stays->assertMovable($from, $into->room, $on, $reason);
        if ($from->invoices()->exists()) {
            $fail("The record in room {$from->room->number} is already on an invoice. Delete that invoice first, then move.");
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
            return DB::transaction(function () use ($from, $into, $on, $reason, $userId, $forced, $added) {
                $label = fn (Room $r) => $r->building->name . ' · ' . $r->floor->heading() . ' · Room ' . $r->number;
                $fromRoom = $from->room;
                $fromName = $from->displayName();

                $carried = $this->absorb($into, $from, $added);

                StayMove::where('stay_id', $from->id)->update(['stay_id' => $into->id]);
                $move = StayMove::create([
                    'stay_id' => $into->id, 'from_room_id' => $fromRoom->id, 'to_room_id' => $into->room_id,
                    'from_label' => $label($fromRoom), 'to_label' => $label($into->room),
                    'moved_on' => $on, 'reason' => mb_substr(trim($reason), 0, 255), 'user_id' => $userId,
                ]);

                // the old room's sheet row no longer belongs to a guest here; nothing in the sheet is touched
                SyncLink::where('kind', 'stay')->where('stay_id', $from->id)->delete();
                SyncWarning::where('stay_id', $from->id)->delete();
                PushItem::where('stay_id', $from->id)->delete();

                $what = $carried ? ' Carried over: ' . implode(', ', $carried) . '.' : '';
                $text = $forced
                    ? "Forced a move: the record of {$fromName} in room {$fromRoom->number} was deleted and the record of {$into->displayName()} in room {$into->room->number} stays (they are not the same guest)." . $what
                    : "Merged the record of {$fromName} in room {$fromRoom->number} into the one in room {$into->room->number} (same guest, company and arrival date). Room {$fromRoom->number} is free." . $what;
                app(HistoryRecorder::class)->describeAs($text);

                $from->delete();

                return ['move' => $move, 'text' => $text];
            });
        } finally {
            PushQueue::$paused = $paused;
        }
    }

    /**
     * Everything on $from goes to $into. Returns what was carried over, as short phrases.
     *
     * @return array<int, string>
     */
    private function absorb(Stay $into, Stay $from, bool $added): array
    {
        // sheet-owned amounts: when the surviving record's sheet row shows the same kind of money it is the same money, so the line of the
        // ending record is dropped; when the surviving row shows none, the line is kept (and no longer owned by the sheet: the next sync
        // would otherwise remove it); "added" keeps both
        foreach (self::KINDS as $kind) {
            $current = (float) Charge::where('stay_id', $into->id)->where('kind', $kind)->where('from_sheet', true)->sum('amount');
            foreach (Charge::where('stay_id', $from->id)->where('kind', $kind)->where('from_sheet', true)->get() as $line) {
                if ($current > 0.004 && !$added) {
                    $line->delete();
                } else {
                    $line->update(['from_sheet' => false, 'description' => 'Before the move (Google Sheet)']);
                }
            }
        }
        $sheetPaid = fn (Stay $s) => PaymentAllocation::where('stay_id', $s->id)->whereHas('payment', fn ($q) => $q->where('from_sheet', true))->with('payment')->first();
        $current = $sheetPaid($into);
        if ($theirs = $sheetPaid($from)) {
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

        $have = Facture::where('stay_id', $into->id)->pluck('number')->map('strval')->all();
        $factures = 0;
        foreach (Facture::where('stay_id', $from->id)->get() as $f) {
            if (in_array((string) $f->number, $have, true)) {
                $f->delete();
            } else {
                $f->update(['stay_id' => $into->id]);
                $factures++;
            }
        }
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
