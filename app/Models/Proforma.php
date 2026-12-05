<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Proforma extends Model
{
    protected $guarded = ['id', 'number'];

    protected function casts(): array
    {
        return [
            'issue_date'  => 'date',
            'valid_until' => 'date',
            'items'       => 'array',
            'tax_exempt'  => 'boolean',
            'subtotal'    => 'decimal:2',
            'discount'    => 'decimal:2',
            'service_charge' => 'decimal:2',
            'tax'         => 'decimal:2',
            'total'       => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Proforma $p) {
            $prefix = 'PI-' . now()->format('Y') . '-';
            $last = self::where('number', 'like', $prefix . '%')->orderByDesc('id')->value('number');
            $n = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;
            $p->number = $prefix . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
        });
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Compute totals from item lines (each with unit_price, amount and optional vat_inclusive).
     *
     * Lines whose price already includes VAT (rooms flagged "price includes VAT") are converted
     * to their pre-VAT amount, so Subtotal is always excluding VAT; VAT is then added back and the
     * total equals the room's listed price (when there is no discount or service charge).
     * Service charge applies on (subtotal - discount); VAT on that plus service charge (Nepal practice).
     * $inclusiveRate is the VAT rate used to take VAT out of inclusive prices; it defaults to
     * $taxRate and is still applied for tax-exempt clients (they pay the price without VAT).
     *
     * @return array{subtotal: float, discount: float, service_charge: float, tax: float, total: float, items: array}
     */
    public static function calculate(array $lines, float $discount, float $scRate, float $taxRate, bool $taxExempt, ?float $inclusiveRate = null): array
    {
        $factor = 1 + (($inclusiveRate ?? $taxRate) / 100);
        $incGross = 0.0;
        $incNet = 0.0;
        $subtotal = 0.0;

        foreach ($lines as &$line) {
            $line['vat_inclusive'] = !empty($line['vat_inclusive']) && $factor > 1;
            if ($line['vat_inclusive']) {
                $line['gross_unit_price'] = (float) $line['unit_price'];
                $line['gross_amount']     = (float) $line['amount'];
                $line['unit_price']       = round($line['unit_price'] / $factor, 2);
                $line['amount']           = round($line['amount'] / $factor, 2);
                $incGross += $line['gross_amount'];
                $incNet   += $line['amount'];
            }
            $subtotal += (float) $line['amount'];
        }
        unset($line);

        $base = max(0, round($subtotal, 2) - $discount);
        $sc   = round($base * $scRate / 100, 2);
        $tax  = 0.0;
        if (!$taxExempt && $taxRate > 0) {
            $tax = round(($base + $sc) * $taxRate / 100, 2);
            // Absorb the cent left over from taking VAT out of inclusive prices, so they add back up exactly.
            if ($incGross > 0 && abs($taxRate - (($factor - 1) * 100)) < 0.0001) {
                $tax = round($tax + round(($incGross - $incNet) - $incNet * $taxRate / 100, 2), 2);
            }
        }

        return [
            'subtotal'       => round($subtotal, 2),
            'discount'       => round($discount, 2),
            'service_charge' => $sc,
            'tax'            => $tax,
            'total'          => round($base + $sc + $tax, 2),
            'items'          => $lines,
        ];
    }
}
