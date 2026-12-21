<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Final invoice of a checked-out booking. While it exists the booking can't be changed (see Booking::booted).
 * Deleting is a soft delete, so numbers are never reused and the record stays traceable.
 */
class Invoice extends Model
{
    use SoftDeletes;

    protected $guarded = ['id', 'number', 'number_year', 'number_seq', 'normalisee_active'];

    /**
     * internal = our INV-… invoice of one booking or lead; normalisee = only the official DGI number; collated = one invoice for a
     * company's stays; stay = one of the invoices of a single daily-sheet guest (App\Services\StayBilling).
     */
    public const TYPES = [
        'internal'   => ['label' => 'Internal',   'bg' => '#EFF4FF', 'fg' => '#1D4ED8', 'icon' => 'bi-receipt'],
        'normalisee' => ['label' => 'Normalisée', 'bg' => '#ECFDF3', 'fg' => '#15803D', 'icon' => 'bi-patch-check'],
        'collated'   => ['label' => 'Collated',   'bg' => '#FBF6E6', 'fg' => '#8A6D12', 'icon' => 'bi-collection'],
        'stay'       => ['label' => 'Guest stay', 'bg' => '#F5F3FF', 'fg' => '#6D28D9', 'icon' => 'bi-door-open'],
    ];

    protected function casts(): array
    {
        return [
            'issue_date'       => 'date',
            'normalisee_date'  => 'date',
            'normalisee_at'    => 'datetime',
            'period_from'      => 'date',
            'period_to'        => 'date',
            'company_snapshot' => 'array',
            'booking_snapshot' => 'array',
            'lead_snapshot'    => 'array',
            'tax_exempt'       => 'boolean',
            'pdf_stored_at'    => 'datetime',
            'items'            => 'array',
            'subtotal'         => 'decimal:2',
            'discount'         => 'decimal:2',
            'service_charge'   => 'decimal:2',
            'tax'              => 'decimal:2',
            'total'            => 'decimal:2',
        ];
    }

    public array $historyHidden = ['number_year', 'number_seq', 'booking_snapshot', 'lead_snapshot', 'company_snapshot', 'normalisee_active', 'items', 'pdf_public_id', 'pdf_bytes', 'pdf_stored_at', 'pdf_error'];

    protected static function booted(): void
    {
        static::creating(function (Invoice $i) {
            $i->type ??= 'internal';
        });
        // Every invoice but a Normalisée-only record is numbered, including such a record when it becomes our invoice.
        static::saving(function (Invoice $i) {
            if ($i->needsNumber()) {
                \App\Support\InvoiceNumbering::assign($i);
            }
        });
        static::created(function (Invoice $i) {
            if ($i->booking_id) {
                // The booking's own invoice covers (and locks) it.
                $i->bookings()->syncWithoutDetaching([$i->booking_id => ['amount' => $i->total]]);
                Booking::whereKey($i->booking_id)->update(['collate_queued_at' => null, 'collate_queued_by' => null]);
            }
            $i->afterIssued();
        });
        static::deleted(function (Invoice $i) {
            if ($i->lead_id && !$i->booking_id) {
                // A lead's invoice attached to its bookings: they are unlocked now, so their figures go back to the booking total.
                $i->bookings()->get()->each(function (Booking $b) {
                    $b->refreshPaymentStatus();
                    $b->recalculateGuestStats();
                });
            }
            if ($i->booking) {
                BookingAlert::raise($i->booking, 'invoice_deleted', ['Invoice ' . $i->displayNumber() => [$i->total, null]]);
                $i->booking->guest?->recalculateStats();
                $i->booking->refreshPaymentStatus();
                if ($lead = $i->booking->sourceLead()) {
                    InvoiceDisparity::refreshFor($lead);
                }
            }
        });
    }

    /** Checks run once an invoice of a booking is issued (or a Normalisée record becomes our own invoice). */
    public function afterIssued(): void
    {
        if (!$this->booking) {
            return; // a lead or collated invoice: nothing to compare or recount here
        }
        $lead = $this->booking->sourceLead();
        // Extra items and VAT are normal; a discount bigger than the one agreed (booking or proforma) lowers the price.
        $booked = max((float) $this->booking->discount_amount, (float) $lead?->proformas()->reorder()->latest('id')->value('discount'));
        if ((float) $this->discount - $booked >= 0.01) {
            BookingAlert::raise($this->booking, 'invoice_differs', ['Discount on invoice ' . $this->displayNumber() => [$booked, $this->discount]]);
        }
        $this->booking->guest?->recalculateStats();
        $this->booking->refreshPaymentStatus(); // the invoiced amount may differ from the booking total (VAT, extras)
        if ($lead) {
            InvoiceDisparity::refreshFor($lead);
        }
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function needsNumber(): bool
    {
        return $this->number === null && ($this->type ?? 'internal') !== 'normalisee';
    }

    /** The number is handed out under a lock that must last until the row is written. */
    public function save(array $options = [])
    {
        return $this->needsNumber()
            ? \Illuminate\Support\Facades\DB::transaction(fn () => parent::save($options))
            : parent::save($options);
    }

    /** The number made safe for a file name (formats can contain "/"). */
    public function fileStem(): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $this->number), '-');
    }

    /** INV number, or the Normalisée number for a Normalisée-only record. */
    public function displayNumber(): string
    {
        return $this->number ?? ('Normalisée ' . $this->normalisee_number);
    }

    public function typeStyle(): array
    {
        return self::TYPES[$this->type] ?? self::TYPES['internal'];
    }

    /** Every booking this invoice covers (one for a booking invoice, several for a collated one). */
    public function bookings(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Booking::class, 'invoice_booking')->withPivot('amount')->withTimestamps();
    }

    /** Daily-sheet stays billed on this invoice (collated or guest stay), with the amount billed for each. */
    public function stays(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(\App\Models\Sheet\Stay::class, 'invoice_stay')->withPivot('amount')->withTimestamps();
    }

    /** What each sheet stay on this invoice still has to pay against it (stay_id => remaining). */
    public function stayRemaining(): \Illuminate\Support\Collection
    {
        $paid = $this->stayPaid();

        return $this->stays->mapWithKeys(fn ($s) => [$s->id => max(0.0, round((float) $s->pivot->amount - $paid[$s->id], 2))]);
    }

    /** What counts on this invoice from each of its sheet stays' money (stay_id => paid); see StayBilling::paidByInvoice(). */
    public function stayPaid(): \Illuminate\Support\Collection
    {
        $this->loadMissing('stays.invoices', 'stays.allocations.payment');
        $billing = app(\App\Services\StayBilling::class);

        return $this->stays->mapWithKeys(fn ($s) => [$s->id => $billing->paidByInvoice($s)[$this->id] ?? 0.0]);
    }

    /**
     * Paid and balance of a collated or guest-stay invoice: payments on its website bookings plus what counts on it from
     * its sheet stays. status = paid | part | unpaid.
     */
    public function paidSummary(): array
    {
        $paid = 0.0;
        if ($this->coversStays()) {
            $this->loadMissing('bookings.payments');
            $paid = (float) $this->bookings->sum(fn ($b) => (float) $b->payments->sum('amount')) + (float) $this->stayPaid()->sum();
        }
        $paid = round($paid, 2);
        $balance = max(0.0, round((float) $this->total - $paid, 2));

        return ['paid' => $paid, 'balance' => $balance, 'status' => $paid <= 0.004 ? 'unpaid' : ($balance <= 0.004 ? 'paid' : 'part')];
    }

    /** Invoices with their own page under Invoices (collated and guest stay), as opposed to a booking's or lead's. */
    public function coversStays(): bool
    {
        return in_array($this->type, ['collated', 'stay'], true);
    }

    /** Has money been recorded against this invoice (on its bookings or its sheet stays)? */
    public function hasPayments(): bool
    {
        return $this->paidSummary()['paid'] > 0.004;
    }

    /**
     * The money booked against this invoice itself (a sheet payment recorded with "Against invoice" set to it), one row
     * per guest it was spread over: who, amount, day paid. Every other receipt, before or after the invoice was made, and
     * every website-booking payment (those cannot be booked against an invoice) is only money on the guest: deleting the
     * invoice leaves it where it was, so it is not listed here.
     *
     * @return \Illuminate\Support\Collection<int, array{who: string, amount: float, on: \Illuminate\Support\Carbon}>
     */
    public function paymentsAgainstInvoice(): \Illuminate\Support\Collection
    {
        if (!$this->coversStays()) {
            return collect();
        }

        return \App\Models\Sheet\Payment::with('allocations.stay')->where('invoice_id', $this->id)->get()
            ->flatMap(fn ($p) => $p->allocations->isEmpty()
                ? [['who' => 'Company payment', 'amount' => (float) $p->amount, 'on' => $p->paid_on]]
                : $p->allocations->map(fn ($a) => ['who' => $a->stay?->displayName() ?? 'Guest', 'amount' => (float) $a->amount, 'on' => $p->paid_on]))
            ->values();
    }

    /**
     * Would deleting this invoice be refused to this user because of money on it? The delete action and the statement's
     * trash icon ask the same: a super admin is stopped only by money booked against the invoice itself, anyone else by
     * any money counted on it (what the Paid column shows).
     */
    public function deleteBlockedByPayments(User $user): bool
    {
        if (!$this->coversStays()) {
            return false;
        }

        return $user->isSuperAdmin() ? $this->hasPaymentsAgainstInvoice() : $this->hasPayments();
    }

    /** Is money booked against this invoice itself? (a refund of such money cancels it out). */
    public function hasPaymentsAgainstInvoice(): bool
    {
        return round((float) $this->paymentsAgainstInvoice()->sum('amount'), 2) > 0.004;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function normaliseeUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'normalisee_by');
    }

    /** Where to open this invoice in the admin (the booking / lead invoice page, or the Invoices page for collated ones). */
    public function adminUrl(): ?string
    {
        return match (true) {
            $this->coversStays()                         => route('admin.invoices.show', $this),
            $this->type === 'normalisee' && (bool) $this->booking_id => route('admin.bookings.show', $this->booking_id) . '#invoice',
            $this->type === 'normalisee' && (bool) $this->lead_id    => route('admin.leads.show', $this->lead_id) . '#lead-invoice',
            (bool) $this->booking_id                     => route('admin.bookings.invoice.show', $this->booking_id),
            (bool) $this->lead_id                        => route('admin.leads.invoices.show', [$this->lead_id, $this->id]),
            default                                      => null,
        };
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function proforma(): BelongsTo
    {
        return $this->belongsTo(Proforma::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** File name of the PDF copy, e.g. INV-2026-0007.pdf */
    /**
     * Recording a Normalisée number (sending it to the DGI) needs a recorded payment: on the booking, the lead, or
     * (collated invoice) at least one of its stays. Why not, or null. Amending an existing number isn't blocked.
     */
    public function normaliseeBlocker(): ?string
    {
        if ($this->coversStays()) {
            $paid = $this->relationLoaded('bookings')
                ? $this->bookings->contains(fn ($b) => $b->relationLoaded('payments') ? $b->payments->isNotEmpty() : $b->payments()->exists())
                : BookingPayment::whereIn('booking_id', $this->bookings()->pluck('bookings.id'))->exists();
            // Money received on one of its daily-sheet stays counts the same.
            $paid = $paid || \App\Models\Sheet\PaymentAllocation::whereIn('stay_id', \Illuminate\Support\Facades\DB::table('invoice_stay')->where('invoice_id', $this->id)->pluck('stay_id'))->exists();

            return $paid ? null : 'Record a payment on ' . ($this->type === 'stay' ? 'this stay' : 'one of its stays') . ' first: an invoice is sent to Normalisée only after a payment is recorded.';
        }
        if ($this->booking_id) {
            $b = $this->booking ?? Booking::find($this->booking_id);

            return $b ? $b->normaliseeBlocker() : null;
        }

        return $this->lead_id ? ($this->lead ?? Lead::find($this->lead_id))?->normaliseeBlocker() : null;
    }

    public function emails(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(InvoiceEmail::class)->latest('id');
    }

    public function pdfFilename(): string
    {
        return $this->fileStem() . '.pdf';
    }

    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /** The invoice line and the starting values of the "Generate invoice" form (same logic as proformas). */
    public static function draftFor(Booking $booking): array
    {
        $booking->loadMissing('room.roomType', 'people.room');
        $subtotal = (float) $booking->subtotal;
        $setting = (float) Setting::get('tax_rate', 10);

        // Tax already added on top at booking time (website) → same rate again; otherwise each room price
        // either contains VAT (room flag) or VAT is added from Settings.
        $taxedAtBooking = (float) $booking->tax_amount > 0 && $subtotal > 0;

        // One room line per person (own room, dates and nights); the invoice itself is one for the whole booking.
        $people = $booking->people->isNotEmpty() ? $booking->people : collect([$booking->primaryPerson()])->filter();
        $several = $people->count() > 1;
        $lines = $people->map(function (\App\Models\BookingPerson $p) use ($taxedAtBooking, $several) {
            $nights = (int) $p->nights;

            return [
                'category'    => 'room',
                'description' => ($p->room->name ?? 'Room') . ($several ? ' · ' . $p->full_name : ''),
                'qty_label'   => $nights . ' ' . \Illuminate\Support\Str::plural('night', $nights),
                'quantity'    => 1.0,
                'duration'    => (float) $nights,
                'unit_price'  => (float) $p->price_per_night,
                'amount'      => (float) $p->subtotal,
                'vat_inclusive' => !$taxedAtBooking && (bool) ($p->room->price_includes_vat ?? false),
                'check_in'    => $p->check_in?->toDateString(),
                'check_out'   => $p->check_out?->toDateString(),
            ];
        })->values()->all();

        // Re-issuing after a delete: start from what the deleted invoice had, so extras aren't retyped.
        $last = static::onlyTrashed()->where('booking_id', $booking->id)->latest('id')->first();

        $draft = [
            'line'  => $lines[0],   // the first room line (single-person bookings have only this one)
            'lines' => $lines,      // every person's room line
            'discount'            => (float) $booking->discount_amount,
            'service_charge_rate' => (float) Setting::get('service_charge_rate', 0),
            'tax_rate'            => $taxedAtBooking ? round((float) $booking->tax_amount / $subtotal * 100, 2) : $setting,
            'terms'               => Setting::get('invoice_terms', 'Thank you for staying with us.'),
            'notes'               => null,
            'extras'              => [],
            'from'                => null,
            'lead'                => null,
            'tax_exempt'          => (bool) $booking->tax_exempt,
        ];

        if (!$last && ($lead = $booking->sourceLead())) {
            $draft = static::withLead($draft, $booking, $lead);
        }
        if ($last) {
            $draft = array_merge($draft, [
                'discount'            => (float) $last->discount,
                'service_charge_rate' => (float) $last->service_charge_rate,
                'tax_rate'            => (float) $last->tax_rate,
                'terms'               => $last->terms,
                'notes'               => $last->notes,
                'extras'              => array_values(array_filter($last->items, fn ($i) => !empty($i['extra']))),
                'from'                => $last->number,
            ]);
        }

        if ($draft['tax_exempt']) {
            $draft['tax_rate'] = 0.0; // exempt: no tax on the invoice, whatever an earlier invoice had
        }

        return $draft;
    }

    /**
     * Start from what was agreed on the lead: its other requirements and the latest proforma's discount,
     * service charge and VAT. With several bookings, the extras and discount go on the first one invoiced.
     */
    private static function withLead(array $draft, Booking $booking, Lead $lead): array
    {
        $proforma = $lead->proformas()->reorder()->latest('id')->first();
        $first = !static::whereIn('booking_id', $lead->activeBookings()->where('id', '!=', $booking->id)->pluck('id'))->exists();

        if ($proforma) {
            $draft['service_charge_rate'] = (float) $proforma->service_charge_rate;
            $draft['tax_rate'] = $proforma->tax_exempt ? 0.0 : (float) $proforma->tax_rate;
        }
        if ($lead->tax_exempt || $proforma?->tax_exempt) {
            $draft['tax_exempt'] = true; // an exempt lead's stay is invoiced without tax, with or without a proforma
        }
        if ($first) {
            $draft['extras'] = $lead->items()->where('category', '!=', 'room')->get()
                ->filter(fn (LeadItem $i) => (float) $i->quantity > 0 && (float) $i->duration > 0)
                ->map(fn (LeadItem $i) => static::extraLine($i->only('category', 'description', 'quantity', 'duration', 'unit_price')))
                ->values()->all();
            $draft['discount'] = max($draft['discount'], (float) $proforma?->discount);
        }
        $draft['lead'] = $lead->reference . ($proforma ? " and proforma {$proforma->number}" : '');

        return $draft;
    }

    /** A line added by hand on the invoice (food, hall, service…), priced like a lead requirement. VAT is added on top. */
    public static function extraLine(array $row): array
    {
        $line = [
            'category'    => $row['category'],
            'description' => trim($row['description']),
            'quantity'    => (float) $row['quantity'],
            'duration'    => (float) $row['duration'],
            'unit_price'  => round((float) $row['unit_price'], 2),
        ];

        return $line + [
            'qty_label'     => (new LeadItem($line))->quantity_label,
            'amount'        => round($line['quantity'] * $line['duration'] * $line['unit_price'], 2),
            'vat_inclusive' => false,
            'extra'         => true,
        ];
    }
}
