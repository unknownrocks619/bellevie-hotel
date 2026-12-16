<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Proforma;
use App\Models\Setting;
use App\Models\Sheet\Stay;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One invoice for a company's stays over a period (Invoices → Collate invoice).
 *
 * Mode B = the stays queued for collation; mode A = every checked-out stay of the period, including ones already
 * invoiced on their own (the collated invoice is then the company's statement). A booking is never on two collated
 * invoices; a daily-sheet stay can be on several invoices, each billing only what the earlier ones didn't. Each is one line: its own invoice's figures when it has one, else what its individual invoice would
 * say (Invoice::draftFor: room line, booking discount, service charge and tax rate).
 */
class CollatedInvoice
{
    /** The line and money of one stay on a collated invoice. */
    public function lineFor(Booking $b): array
    {
        $b->loadMissing(['room', 'invoice']);
        $own = $b->invoice && $b->invoice->type !== 'collated' ? $b->invoice : null;

        if ($own) {
            $money = ['subtotal' => (float) $own->subtotal, 'discount' => (float) $own->discount, 'service_charge' => (float) $own->service_charge,
                'tax' => (float) $own->tax, 'total' => (float) $own->total];
        } else {
            $draft = Invoice::draftFor($b);
            $calc = Proforma::calculate($draft['lines'], (float) $draft['discount'], (float) $draft['service_charge_rate'], (float) $draft['tax_rate'], false, (float) $draft['tax_rate']);
            $money = array_intersect_key($calc, array_flip(['subtotal', 'discount', 'service_charge', 'tax', 'total']));
        }
        $nights = (int) $b->nights;

        return [
            'booking_id'  => $b->id,
            'booking_ref' => $b->booking_reference,
            'guest'       => $b->guest_name,
            'category'    => 'room',
            'description' => trim($b->roomsLabel(false) . ' · ' . $b->guest_name . ($b->hasSeveralPeople() ? ' +' . ($b->people()->count() - 1) : '')),
            'qty_label'   => $nights . ' ' . \Illuminate\Support\Str::plural('night', $nights),
            'quantity'    => 1.0,
            'duration'    => (float) $nights,
            'unit_price'  => (float) $b->price_per_night,
            'amount'      => round($money['subtotal'], 2),
            'check_in'    => $b->check_in?->toDateString(),
            'check_out'   => $b->check_out?->toDateString(),
            'own_invoice' => $own?->displayNumber(),
            'money'       => array_map(fn ($v) => round((float) $v, 2), $money),
        ];
    }

    /**
     * The line of one daily-sheet stay: what no invoice has billed yet (room days × rate + restaurant / laundry / other),
     * without TVA (or with it, when $gross), plus the TVA at the Settings rate. The sheet has no discount of its own.
     * "bill" is what the invoice will remember as billed (StayBilling); it is not stored in the invoice's lines.
     */
    public function stayLine(Stay $s, float $taxRate = 0.0, bool $gross = false): array
    {
        $s->loadMissing('room.building');
        $u = app(StayBilling::class)->unbilled($s);
        // Sheet prices are without TVA: TVA is added on top. With $gross the sheet price already contains it, so it is taken out
        // (net + TVA = the sheet price again).
        $sheet = $u['total'];
        $net = $gross && $taxRate > 0 ? round($sheet / (1 + $taxRate / 100), 2) : $sheet;
        $tax = $gross && $taxRate > 0 ? round($sheet - $net, 2) : round($net * $taxRate / 100, 2);
        $k = $gross && $taxRate > 0 ? 1 / (1 + $taxRate / 100) : 1.0;
        $days = $u['days'];
        $room = 'Room ' . $s->room->number . ' · ' . $s->room->building->tabLabel();
        $charged = collect($u['charges']);
        $billedBefore = $s->loadMissing('invoices')->invoices->map->displayNumber()->implode(', ');
        // The first invoice covers from arrival; a later one from the first day not billed yet. Extras only: their dates.
        $from = $days ? ($billedBefore === '' ? $s->arrival_date : $u['from']) : ($charged->min('date') ?? $s->arrival_date);
        $to = $days ? $s->countedUntil(today()) : ($charged->max('date') ?? $s->arrival_date);

        return [
            'booking_id'  => null,
            'stay_id'     => $s->id,
            'source'      => 'sheet',
            'booking_ref' => $room,
            'guest'       => $s->displayName(),
            'category'    => 'room',
            'description' => $s->displayName() . ' · ' . $room,
            'qty_label'   => $days ? $days . ' ' . \Illuminate\Support\Str::plural('day', $days) : 'extras only',
            'quantity'    => 1.0,
            'duration'    => (float) $days,
            'unit_price'  => round((float) $s->rate * $k, 4),
            'extras'      => round((float) $charged->sum('amount') * $k, 2),
            'amount'      => $net,
            'check_in'    => $from->toDateString(),
            'check_out'   => $to->toDateString(),
            'own_invoice' => null,
            'billed_before' => $billedBefore ?: null,
            'in_house'    => $s->status === 'in_house',
            'money'       => ['subtotal' => $net, 'discount' => 0.0, 'service_charge' => 0.0, 'tax' => $tax, 'total' => round($net + $tax, 2)],
            'bill'        => ['days' => $days, 'room_amount' => $u['room'], 'charges' => (object) $charged->pluck('amount', 'id')->all()],
        ];
    }

    /** TVA rate applied to sheet stays: the Settings rate, none for a company whose exemption is in order. */
    public function stayTaxRate(?Company $company): float
    {
        return ($company?->tax_exempt && $company->taxExemptionReady()) ? 0.0 : (float) Setting::get('tax_rate', 10);
    }

    /**
     * Sheet stays of a company that could go on a collated invoice: checked out (or, with $inHouse, still in the house,
     * billed up to today). preview() keeps those with something not billed yet. With a period: checked out inside it, or in house and arrived by its end.
     */
    public function stayQuery(Company $company, ?Carbon $from, ?Carbon $to, bool $inHouse = false, ?array $ids = null): Builder
    {
        return Stay::query()->where('company_id', $company->id)
            ->whereIn('status', $inHouse || $ids !== null ? ['checked_out', 'in_house'] : ['checked_out'])
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids), fn ($q) => $q->where(function ($w) use ($from, $to) {
                $w->where(fn ($x) => $x->where('status', 'checked_out')
                    ->when($from, fn ($y) => $y->whereDate('checked_out_on', '>=', $from))->whereDate('checked_out_on', '<=', $to))
                  ->orWhere(fn ($x) => $x->where('status', 'in_house')->whereDate('arrival_date', '<=', $to));
            }));
    }

    /**
     * Stays that match, with their lines and the totals (preview and create use the same numbers).
     * $ids / $stayIds: null = everything the period gives; an array = exactly those (an empty array = none of that kind).
     */
    public function preview(Company $company, ?Carbon $from, ?Carbon $to, string $mode, ?array $ids = null, ?array $stayIds = null, bool $inHouse = false, bool $gross = false): array
    {
        $bookings = ($ids === null || $ids)
            ? $company->collatableBookings($from, $to, $mode)
                ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
                ->with(['room:id,name', 'people.room:id,name', 'invoice'])->withMoney()->orderBy('check_out')->get()
            : collect();
        $lines = $bookings->map(fn (Booking $b) => $this->lineFor($b) + ['paid' => round((float) $b->paid_amount, 2), 'queued' => (bool) $b->collate_queued_at])->values()->all();

        $stays = ($stayIds === null || $stayIds)
            ? $this->stayQuery($company, $from, $to, $inHouse, $stayIds)->with(['room.building', 'charges', 'allocations.payment', 'invoices'])->get()
            : collect();
        $billing = app(StayBilling::class);
        $stays = $stays->filter(fn (Stay $s) => $billing->unbilled($s)['total'] > 0.004)->values();
        $asOf = today();
        $rate = $this->stayTaxRate($company);
        foreach ($stays as $s) {
            // money already counted on an earlier invoice isn't "already paid" on this one
            $paid = max(0, round($s->paidTotal($asOf) - array_sum($billing->paidByInvoice($s)), 2));
            $lines[] = $this->stayLine($s, $rate, $gross) + ['paid' => $paid, 'queued' => false];
        }
        usort($lines, fn ($a, $b) => [$a['check_out'], $a['booking_ref']] <=> [$b['check_out'], $b['booking_ref']]);

        return ['bookings' => $bookings, 'stays' => $stays, 'lines' => $lines, 'totals' => $this->totals($lines), 'stay_tax_rate' => $rate];
    }

    public function totals(array $lines): array
    {
        $sum = fn ($k) => round(array_sum(array_map(fn ($l) => $l['money'][$k], $lines)), 2);
        $t = ['subtotal' => $sum('subtotal'), 'discount' => $sum('discount'), 'service_charge' => $sum('service_charge'), 'tax' => $sum('tax'), 'total' => $sum('total')];
        $base = max(0.0, $t['subtotal'] - $t['discount']);
        // Effective rates, printed on the invoice (stays may have had different ones).
        $t['service_charge_rate'] = $base > 0 ? round($t['service_charge'] / $base * 100, 2) : 0.0;
        $t['tax_rate'] = ($base + $t['service_charge']) > 0 ? round($t['tax'] / ($base + $t['service_charge']) * 100, 2) : 0.0;

        return $t;
    }

    /**
     * Issue the collated invoice for exactly $ids (they must all still qualify). Locks the stays, takes them out of the
     * queue and moves the company's "last collated up to".
     */
    public function create(Company $company, Carbon $from, Carbon $to, string $mode, array $ids, array $data, array $stayIds = []): Invoice
    {
        return DB::transaction(function () use ($company, $from, $to, $mode, $ids, $data, $stayIds) {
            $company = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
            Booking::whereIn('id', $ids)->lockForUpdate()->get(['id']);
            Stay::whereIn('id', $stayIds)->lockForUpdate()->get(['id']);
            $p = $this->preview($company, $from, $to, $mode, $ids, $stayIds, true, !empty($data['prices_include_tax']));
            if (count($p['lines']) !== count(array_unique($ids)) + count(array_unique($stayIds)) || !$p['lines']) {
                throw ValidationException::withMessages(['booking_ids' => 'Some of the stays changed in the meantime (invoiced, collated or moved). Load the list again.']);
            }
            $t = $p['totals'];
            // A tax-exempt stay with several people is exempt only when the company pays: the user must confirm that.
            $consent = $p['bookings']->contains(fn (Booking $b) => $b->needsExemptionConsent());
            if ($consent && empty($data['exempt_consent'])) {
                throw ValidationException::withMessages(['exempt_consent' => 'Confirm that the payment for the tax-exempt stays is made through the company\'s billing.']);
            }

            $invoice = Invoice::create([
                'type'                => 'collated',
                'company_id'          => $company->id,
                'period_from'         => $from->copy()->startOfMonth()->toDateString(),
                'period_to'           => $to->copy()->endOfMonth()->toDateString(),
                'collate_mode'        => $mode,
                'issue_date'          => $data['issue_date'],
                'items'               => array_map(fn ($l) => array_diff_key($l, array_flip(['paid', 'queued', 'bill', 'billed_before'])), $p['lines']),
                'subtotal'            => $t['subtotal'],
                'discount'            => $t['discount'],
                'service_charge_rate' => $t['service_charge_rate'],
                'service_charge'      => $t['service_charge'],
                'tax_rate'            => $t['tax_rate'],
                'tax'                 => $t['tax'],
                'tax_label'           => Setting::vatLabel(),
                'exempt_consent_by'   => $consent ? auth()->id() : null,
                'exempt_consent_at'   => $consent ? now() : null,
                'total'               => $t['total'],
                'notes'               => $data['notes'] ?? null,
                'terms'               => $data['terms'] ?? null,
                'normalisee_number'   => $data['normalisee_number'] ?? null,
                'normalisee_date'     => !empty($data['normalisee_number']) ? ($data['normalisee_date'] ?? $data['issue_date']) : null,
                'normalisee_by'       => !empty($data['normalisee_number']) ? auth()->id() : null,
                'normalisee_at'       => !empty($data['normalisee_number']) ? now() : null,
                'created_by'          => auth()->id(),
                'company_snapshot'    => $company->snapshot() + ['previous_last_collated_until' => $company->last_collated_until?->toDateString()],
            ]);
            $invoice->bookings()->attach(collect($p['lines'])->filter(fn ($l) => $l['booking_id'])->mapWithKeys(fn ($l) => [$l['booking_id'] => ['amount' => $l['money']['total']]])->all());
            $invoice->stays()->attach(collect($p['lines'])->filter(fn ($l) => !empty($l['stay_id']))->mapWithKeys(fn ($l) => [$l['stay_id'] => [
                'amount' => $l['money']['total'], 'days' => $l['bill']['days'], 'room_amount' => $l['bill']['room_amount'], 'charges' => json_encode($l['bill']['charges']),
            ]])->all());

            Booking::whereIn('id', $ids)->update(['collate_queued_at' => null, 'collate_queued_by' => null]);
            $end = $to->copy()->endOfMonth()->startOfDay();
            // "Collated up to" is about website bookings: a statement of sheet stays doesn't move it.
            if ($ids && (!$company->last_collated_until || $company->last_collated_until->lt($end))) {
                $company->forceFill(['last_collated_until' => $end->toDateString()])->save();
            }
            foreach ($p['bookings'] as $b) {
                $b->refreshPaymentStatus();
            }

            return $invoice;
        });
    }

    /** Undo a collated invoice (soft delete): stays are unlocked, queued ones go back to the queue, "last collated" goes back. */
    public function delete(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $bookings = $invoice->bookings()->get();
            $invoice->forceFill(['deleted_by' => auth()->id()])->save();
            $invoice->delete();

            if ($invoice->collate_mode === 'B') {
                Booking::whereIn('id', $bookings->pluck('id'))->whereDoesntHave('invoices')
                    ->update(['collate_queued_at' => now(), 'collate_queued_by' => auth()->id()]);
            }
            if ($company = $invoice->company) {
                $prev = Invoice::where('company_id', $company->id)->where('type', 'collated')->latest('period_to')->value('period_to');
                $company->forceFill(['last_collated_until' => $prev ?? ($invoice->company_snapshot['previous_last_collated_until'] ?? null)])->save();
            }
            foreach ($bookings as $b) {
                $b->refreshPaymentStatus();
            }
        });
    }
}
