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

    protected $guarded = ['id', 'number'];

    protected function casts(): array
    {
        return [
            'issue_date'       => 'date',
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

    public array $historyHidden = ['booking_snapshot', 'lead_snapshot', 'items', 'pdf_public_id', 'pdf_bytes', 'pdf_stored_at', 'pdf_error'];

    protected static function booted(): void
    {
        static::creating(function (Invoice $i) {
            $prefix = 'INV-' . now()->format('Y') . '-';
            $last = static::withTrashed()->where('number', 'like', $prefix . '%')->orderByDesc('id')->value('number');
            $i->number = $prefix . str_pad((string) (($last ? (int) substr($last, strlen($prefix)) : 0) + 1), 4, '0', STR_PAD_LEFT);
        });
        static::created(function (Invoice $i) {
            if (!$i->booking) {
                return; // a lead invoice (no booking): nothing to compare or recount
            }
            $lead = $i->booking->sourceLead();
            // Extra items and VAT are normal; a discount bigger than the one agreed (booking or proforma) lowers the price.
            $booked = max((float) $i->booking->discount_amount, (float) $lead?->proformas()->reorder()->latest('id')->value('discount'));
            if ((float) $i->discount - $booked >= 0.01) {
                BookingAlert::raise($i->booking, 'invoice_differs', ["Discount on invoice {$i->number}" => [$booked, $i->discount]]);
            }
            $i->booking->guest?->recalculateStats();
            if ($lead) {
                InvoiceDisparity::refreshFor($lead);
            }
        });
        static::deleted(function (Invoice $i) {
            if ($i->booking) {
                BookingAlert::raise($i->booking, 'invoice_deleted', ["Invoice {$i->number}" => [$i->total, null]]);
                $i->booking->guest?->recalculateStats();
                if ($lead = $i->booking->sourceLead()) {
                    InvoiceDisparity::refreshFor($lead);
                }
            }
        });
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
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
    public function pdfFilename(): string
    {
        return $this->number . '.pdf';
    }

    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    /** The invoice line and the starting values of the "Generate invoice" form (same logic as proformas). */
    public static function draftFor(Booking $booking): array
    {
        $booking->loadMissing('room.roomType');
        $nights = (int) $booking->nights;
        $subtotal = (float) $booking->subtotal;
        $setting = (float) Setting::get('tax_rate', 10);

        // Tax already added on top at booking time (website) → same rate again; otherwise the room price
        // either contains VAT (room flag) or VAT is added from Settings.
        $taxedAtBooking = (float) $booking->tax_amount > 0 && $subtotal > 0;
        $inclusive = !$taxedAtBooking && (bool) ($booking->room->price_includes_vat ?? false);

        // Re-issuing after a delete: start from what the deleted invoice had, so extras aren't retyped.
        $last = static::onlyTrashed()->where('booking_id', $booking->id)->latest('id')->first();

        $draft = [
            'line' => [
                'category'    => 'room',
                'description' => $booking->room->name ?? 'Room',
                'qty_label'   => $nights . ' ' . \Illuminate\Support\Str::plural('night', $nights),
                'quantity'    => 1.0,
                'duration'    => (float) $nights,
                'unit_price'  => (float) $booking->price_per_night,
                'amount'      => $subtotal,
                'vat_inclusive' => $inclusive,
                'check_in'    => $booking->check_in?->toDateString(),
                'check_out'   => $booking->check_out?->toDateString(),
            ],
            'discount'            => (float) $booking->discount_amount,
            'service_charge_rate' => (float) Setting::get('service_charge_rate', 0),
            'tax_rate'            => $taxedAtBooking ? round((float) $booking->tax_amount / $subtotal * 100, 2) : $setting,
            'terms'               => Setting::get('invoice_terms', 'Thank you for staying with us.'),
            'notes'               => null,
            'extras'              => [],
            'from'                => null,
            'lead'                => null,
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
