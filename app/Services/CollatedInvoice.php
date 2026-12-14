<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Proforma;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One invoice for a company's stays over a period (Invoices → Collate invoice).
 *
 * Mode B = the stays queued for collation; mode A = every checked-out stay of the period, including ones already
 * invoiced on their own (the collated invoice is then the company's statement). A stay is never on two collated
 * invoices. Each stay is one line: its own invoice's figures when it has one, else what its individual invoice would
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

    /** Stays that match, with their lines and the totals (preview and create use the same numbers). */
    public function preview(Company $company, Carbon $from, Carbon $to, string $mode, ?array $ids = null): array
    {
        $bookings = $company->collatableBookings($from, $to, $mode)
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->with(['room:id,name', 'people.room:id,name', 'invoice'])->withMoney()->orderBy('check_out')->get();
        $lines = $bookings->map(fn (Booking $b) => $this->lineFor($b) + ['paid' => round((float) $b->paid_amount, 2), 'queued' => (bool) $b->collate_queued_at])->values()->all();

        return ['bookings' => $bookings, 'lines' => $lines, 'totals' => $this->totals($lines)];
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
    public function create(Company $company, Carbon $from, Carbon $to, string $mode, array $ids, array $data): Invoice
    {
        return DB::transaction(function () use ($company, $from, $to, $mode, $ids, $data) {
            $company = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
            Booking::whereIn('id', $ids)->lockForUpdate()->get(['id']);
            $p = $this->preview($company, $from, $to, $mode, $ids);
            if (count($p['lines']) !== count(array_unique($ids)) || !$p['lines']) {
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
                'items'               => array_map(fn ($l) => array_diff_key($l, array_flip(['paid', 'queued'])), $p['lines']),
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
            $invoice->bookings()->attach(collect($p['lines'])->mapWithKeys(fn ($l) => [$l['booking_id'] => ['amount' => $l['money']['total']]])->all());

            Booking::whereIn('id', $ids)->update(['collate_queued_at' => null, 'collate_queued_by' => null]);
            $end = $to->copy()->endOfMonth()->startOfDay();
            if (!$company->last_collated_until || $company->last_collated_until->lt($end)) {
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
