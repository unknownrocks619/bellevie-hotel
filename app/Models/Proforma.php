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

    /** Compute totals. Service charge applies on (subtotal - discount); VAT on that plus service charge (Nepal practice). */
    public static function calculate(float $subtotal, float $discount, float $scRate, float $taxRate, bool $taxExempt): array
    {
        $base = max(0, $subtotal - $discount);
        $sc   = round($base * $scRate / 100, 2);
        $tax  = $taxExempt ? 0 : round(($base + $sc) * $taxRate / 100, 2);
        return [
            'subtotal'       => round($subtotal, 2),
            'discount'       => round($discount, 2),
            'service_charge' => $sc,
            'tax'            => $tax,
            'total'          => round($base + $sc + $tax, 2),
        ];
    }
}
