<?php

namespace App\Services\Sheet;

use App\Models\Setting;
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
use App\Support\PersonName;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Moved": a guest's row left the Google Sheet because they changed rooms. The sheet cannot say that, so the sync may already have
 * added the row typed into the new room as a second guest. Both are joined back into one continuous stay, without counting the
 * money twice.
 *
 * Money the sheet owns (the from_sheet charge and payment lines): a row that carried its totals over replaces the old amounts on the
 * same lines; a row that only shows what is new is added to them; what the new row leaves empty is kept and no longer owned by the sheet.
 */
class SheetMoves
{
    private const KINDS = ['resto', 'laundry', 'other'];

    public function __construct(private StayService $stays) {}

    /** The record of the same person in that room (what the sync made from the row typed there). */
    public function same(Stay $stay, Room $room): ?Stay
    {
        $name = PersonName::slug($stay->guest_name);

        return Stay::where('room_id', $room->id)->where('id', '!=', $stay->id)->whereIn('status', ['reserved', 'in_house'])->get()
            ->first(fn (Stay $s) => PersonName::slug($s->guest_name) === $name);
    }

    /** What the move dialog shows: rooms with their state, the room to suggest, and the sheet amounts of both records. */
    public function options(SyncWarning $warning): array
    {
        $stay = $warning->stay->load('room.building');
        $name = PersonName::slug($stay->guest_name);
        $open = Stay::whereIn('status', ['reserved', 'in_house'])->where('id', '!=', $stay->id)->get()->keyBy('room_id');
        $same = $open->filter(fn (Stay $s) => PersonName::slug($s->guest_name) === $name);
        $old = $this->figures($stay);

        $buildings = Building::active()->orderBy('name')->with(['floors' => fn ($q) => $q->orderBy('number'), 'floors.rooms' => fn ($q) => $q->orderByRaw('LENGTH(number), number')])->get()
            ->map(fn ($b) => [
                'id' => $b->id, 'name' => $b->name,
                'floors' => $b->floors->filter(fn ($f) => $f->rooms->isNotEmpty())->map(fn ($f) => [
                    'id' => $f->id, 'name' => $f->heading(),
                    'rooms' => $f->rooms->reject(fn ($r) => $r->id === $stay->room_id)->map(function ($r) use ($open, $same) {
                        $state = $same->has($r->id) ? 'same' : ($r->isBlocked() ? 'blocked' : ($open->has($r->id) ? 'taken' : 'free'));

                        return ['id' => $r->id, 'number' => $r->number, 'state' => $state, 'note' => $state === 'taken' ? $open[$r->id]->guest_name : ''];
                    })->values()->all(),
                ])->values()->all(),
            ])->all();

        $first = $same->first();
        $on = $first && $first->arrival_date->gt($stay->arrival_date) ? $first->arrival_date : $warning->raised_at->copy()->startOfDay();

        return [
            'guest'     => $stay->displayName(),
            'room'      => $stay->room->building->name . ' · ' . $stay->room->number,
            'arrival'   => $stay->arrival_date->toDateString(),
            'moved_on'  => $on->min(today())->max($stay->arrival_date)->toDateString(),
            'suggested' => $same->count() === 1 ? $first->room_id : null,
            'buildings' => $buildings,
            'old'       => $old,
            'same'      => $same->mapWithKeys(fn (Stay $s) => [$s->room_id => $this->figures($s) + [
                'arrival' => $s->arrival_date->toDateString(), 'choose' => $this->needsChoice($old, $this->figures($s)),
            ]])->all(),
        ];
    }

    public function move(SyncWarning $warning, Room $to, Carbon $on, ?string $amounts, ?string $note, ?int $userId): StayMove
    {
        $stay = $warning->stay;
        $fail = fn (string $m) => throw ValidationException::withMessages(['to_room_id' => $m]);

        if ($warning->resolved_at || !$stay || !in_array($stay->status, ['reserved', 'in_house'], true)) {
            $fail('This warning has already been dealt with.');
        }
        $second = $this->same($stay, $to);
        if ($second && $second->invoices()->exists()) {
            $fail("The record in room {$to->number} is already on an invoice. Delete that invoice first, then mark the move.");
        }
        if ($second && !in_array($amounts, ['carried', 'added'], true) && $this->needsChoice($this->figures($stay), $this->figures($second))) {
            $fail('The new room shows different amounts. Say whether they are the same money or extra.');
        }

        $paused = PushQueue::$paused;
        PushQueue::$paused = true;   // the sheet is where this came from: nothing is written back, and nothing there is cleared
        try {
            return DB::transaction(function () use ($warning, $stay, $second, $to, $on, $amounts, $note, $userId) {
                $take = null;
                if ($second) {
                    $take = $second->only(['pax', 'rate', 'company_id', 'status_id', 'status']);
                    $links = SyncLink::where('kind', 'stay')->where('stay_id', $second->id)->get();
                    $this->absorb($stay, $second, $amounts === 'added');
                }

                $reason = 'Moved in the Google Sheet' . (trim((string) $note) !== '' ? ': ' . trim($note) : '');
                $move = $this->stays->move($stay, $to, $on, $reason, $userId);

                // the old room's row no longer belongs to this guest: a new guest there with the same arrival date is someone else
                SyncLink::where('kind', 'stay')->where('stay_id', $stay->id)->delete();

                if ($second) {
                    $stay->update(array_filter([
                        'pax' => $take['pax'], 'rate' => (float) $take['rate'] > 0 ? $take['rate'] : null,
                        'status_id' => $take['status_id'], 'status' => $take['status'] === 'in_house' ? 'in_house' : null,
                    ], fn ($v) => $v !== null) + ['company_id' => $take['company_id']]);
                    $links->each->update(['stay_id' => $stay->id, 'room_id' => $to->id]);
                    app(StayPeople::class)->countAtLeast($stay);   // the sheet's number never hides a person who is named
                } else {
                    // the row may already be in the sheet: read the file again at the next check
                    Setting::set('sheet_sync_hash', '', 'sheet');
                    Setting::set('sheet_sync_modified_at', '', 'sheet');
                }

                $warning->update(['resolved_at' => now(), 'resolved_by' => $userId, 'resolution' => 'moved']);

                return $move;
            });
        } finally {
            PushQueue::$paused = $paused;
        }
    }

    /**
     * A moved guest's row is typed into the new room after the move was recorded here. Amounts the row leaves empty must not wipe
     * what the stay already holds. Returns the "previous state" to compare the row with.
     */
    public function keepWhatTheRowDoesNotCarry(Stay $stay, array $snap): array
    {
        $old = array_fill_keys(array_keys($snap), '?');   // '?' differs from everything: the row's values are applied
        foreach (self::KINDS as $kind) {
            if ((float) $snap[$kind] <= 0) {
                $old[$kind] = $snap[$kind];
                Charge::where('stay_id', $stay->id)->where('kind', $kind)->get()->each(fn (Charge $c) => $this->disown($c));
            }
        }
        if ((float) $snap['paid'] <= 0) {
            $old['paid'] = $snap['paid'];
            PaymentAllocation::where('stay_id', $stay->id)->with('payment')->get()->each(fn ($a) => $this->disownPayment($a));
        }
        if (!$snap['factures']) {
            $old['factures'] = $snap['factures'];
            Facture::where('stay_id', $stay->id)->where('from_sheet', true)->update(['from_sheet' => false]);
        }

        return $old;
    }

    /** True when this stay was moved into the room and no sheet row is tied to it yet. */
    public function awaitsItsRow(Stay $stay, Room $room): bool
    {
        return StayMove::where('stay_id', $stay->id)->where('to_room_id', $room->id)->exists()
            && !SyncLink::where('kind', 'stay')->where('stay_id', $stay->id)->whereNull('gone_at')->exists();
    }

    /** The sheet-owned amounts of one record. */
    public function figures(Stay $stay): array
    {
        // a stay whose charges and payments are already loaded (the move form looks at every occupied room) is not asked again
        $lines = $stay->relationLoaded('charges') ? $stay->charges->where('from_sheet', true) : Charge::where('stay_id', $stay->id)->where('from_sheet', true)->get();
        $charges = $lines->groupBy('kind')->map(fn ($g) => round((float) $g->sum('amount'), 2));
        $paid = $stay->relationLoaded('allocations')
            ? (float) $stay->allocations->filter(fn ($a) => $a->payment && $a->payment->from_sheet)->sum('amount')
            : (float) PaymentAllocation::where('stay_id', $stay->id)->whereHas('payment', fn ($q) => $q->where('from_sheet', true))->sum('amount');

        return [
            'rate'    => (float) $stay->rate,
            'resto'   => $charges['resto'] ?? 0.0,
            'laundry' => $charges['laundry'] ?? 0.0,
            'other'   => $charges['other'] ?? 0.0,
            'paid'    => round($paid, 2),
        ];
    }

    /** Only when both rows show an amount and they differ can we not tell "carried over" from "extra". */
    public function needsChoice(array $old, array $new): bool
    {
        return collect([...self::KINDS, 'paid'])->contains(fn ($k) => $old[$k] > 0 && $new[$k] > 0 && abs($old[$k] - $new[$k]) >= 0.005);
    }

    /** Everything on $from goes to $into, then $from is removed. */
    private function absorb(Stay $into, Stay $from, bool $added): void
    {
        foreach (self::KINDS as $kind) {
            $old = Charge::where('stay_id', $into->id)->where('kind', $kind)->where('from_sheet', true)->first();
            $new = Charge::where('stay_id', $from->id)->where('kind', $kind)->where('from_sheet', true)->first();
            if ($old && $new && !$added) {
                $old->update(['amount' => $new->amount]);   // the same line, so an invoice that billed it still knows it
                $new->delete();
            } elseif ($old) {
                $this->disown($old);
            }
        }
        Charge::where('stay_id', $from->id)->update(['stay_id' => $into->id]);

        $sheetPaid = fn (Stay $s) => PaymentAllocation::where('stay_id', $s->id)->whereHas('payment', fn ($q) => $q->where('from_sheet', true))->with('payment')->first();
        $old = $sheetPaid($into);
        $new = $sheetPaid($from);
        if ($old && $new && !$added) {
            $old->update(['amount' => $new->amount]);
            $old->payment->update(['amount' => $new->amount]);
            $payment = $new->payment;
            $new->delete();
            $payment->allocations()->exists() || $payment->delete();
        } elseif ($old) {
            $this->disownPayment($old);
        }
        foreach (PaymentAllocation::where('stay_id', $from->id)->get() as $a) {
            $held = PaymentAllocation::where('stay_id', $into->id)->where('payment_id', $a->payment_id)->first();
            if ($held) {
                $held->update(['amount' => (float) $held->amount + (float) $a->amount]);
                $a->delete();
            } else {
                $a->update(['stay_id' => $into->id]);
            }
        }

        $have = Facture::where('stay_id', $into->id)->pluck('number')->map('strval')->all();
        foreach (Facture::where('stay_id', $from->id)->get() as $f) {
            in_array((string) $f->number, $have, true) ? $f->delete() : $f->update(['stay_id' => $into->id]);
        }

        $known = collect([$into->guest_name])->merge($into->people()->pluck('name'))->map(fn ($n) => PersonName::slug($n));
        foreach (StayPerson::where('stay_id', $from->id)->get() as $p) {
            $known->contains(PersonName::slug($p->name)) ? $p->delete() : $p->update(['stay_id' => $into->id]);
        }
        StayMove::where('stay_id', $from->id)->update(['stay_id' => $into->id]);
        SyncWarning::where('stay_id', $from->id)->delete();
        PushItem::where('stay_id', $from->id)->delete();
        ChangeFeed::merged($from, $into, $from->room_id);   // the guest is about to be moved into the room of the record that ends
        $from->delete();
    }

    /** Kept, but the sheet no longer changes or removes it. */
    private function disown(Charge $c): void
    {
        if ($c->from_sheet || $c->description === 'From the Excel sheet') {
            $c->update(['from_sheet' => false, 'description' => 'Before the move (Google Sheet)']);
        }
    }

    private function disownPayment(PaymentAllocation $a): void
    {
        if ($a->payment && ($a->payment->from_sheet || $a->payment->reference === 'Excel sheet')) {
            $a->payment->update(['from_sheet' => false, 'reference' => 'Before the move']);
        }
    }
}
