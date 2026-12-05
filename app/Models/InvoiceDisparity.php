<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Proforma vs actual invoice(s) of a lead. An "open" row mirrors the current invoices and is rebuilt
 * whenever one is issued or deleted; "resolved" and "rejected" rows are the super admin's record.
 */
class InvoiceDisparity extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['invoice_ids' => 'array', 'breakdown' => 'array', 'handled_at' => 'datetime'];
    }

    public const STATUSES = [
        'open'     => ['label' => 'Open',     'color' => '#B45309', 'bg' => '#FEF5E7'],
        'resolved' => ['label' => 'Resolved', 'color' => '#15803D', 'bg' => '#ECFDF3'],
        'rejected' => ['label' => 'Rejected', 'color' => '#B91C1C', 'bg' => '#FEF2F2'],
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class)->withTrashed();
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /** Compare the lead's latest proforma with its invoices, once every booking of the lead is invoiced. */
    public static function refreshFor(Lead $lead): void
    {
        $proforma = $lead->proformas()->reorder()->latest('id')->first();
        $bookings = $lead->activeBookings()->pluck('id');
        $invoices = Invoice::whereIn('booking_id', $bookings)->orderBy('id')->get();
        $open = static::where('lead_id', $lead->id)->where('status', 'open');

        if (!$proforma || $invoices->isEmpty() || $invoices->count() < $bookings->count()) {
            $open->delete();
            return;
        }

        $breakdown = static::compare($proforma, $invoices);
        $ids = $invoices->pluck('id')->all();
        // Already decided for exactly these invoices: leave it.
        $decided = static::where('lead_id', $lead->id)->where('status', '!=', 'open')->where('invoice_numbers', $invoices->pluck('number')->join(', '))->exists();
        if (!$breakdown || $decided) {
            $open->delete();
            return;
        }

        $quoted = (float) $proforma->total;
        $invoiced = round((float) $invoices->sum('total'), 2);
        static::updateOrCreate(['lead_id' => $lead->id, 'status' => 'open'], [
            'proforma_number' => $proforma->number,
            'invoice_ids'     => $ids,
            'invoice_numbers' => $invoices->pluck('number')->join(', '),
            'quoted_total'    => $quoted,
            'invoiced_total'  => $invoiced,
            'difference'      => round($invoiced - $quoted, 2),
            'breakdown'       => $breakdown,
        ]);
    }

    /** [label => [quoted, invoiced]] for every part that differs. */
    private static function compare(Proforma $proforma, $invoices): array
    {
        $parts = function (array $items, $docs) {
            $out = [];
            foreach (LeadItem::CATEGORIES as $key => $c) {
                $out[$c['label']] = collect($items)->where('category', $key)->sum(fn ($i) => (float) ($i['amount'] ?? 0));
            }
            return $out + [
                'Discount'       => collect($docs)->sum(fn ($d) => (float) $d->discount),
                'Service charge' => collect($docs)->sum(fn ($d) => (float) $d->service_charge),
                'Tax'            => collect($docs)->sum(fn ($d) => (float) $d->tax),
                'Total'          => collect($docs)->sum(fn ($d) => (float) $d->total),
            ];
        };
        $quoted = $parts($proforma->items ?? [], [$proforma]);
        $actual = $parts($invoices->flatMap->items->all(), $invoices);

        $diff = [];
        foreach ($quoted as $label => $q) {
            // A few cents come from rounding VAT-inclusive prices, not from a change.
            if (abs($q - $actual[$label]) >= 0.05) {
                $diff[$label] = [round($q, 2), round($actual[$label], 2)];
            }
        }
        return $diff;
    }
}
