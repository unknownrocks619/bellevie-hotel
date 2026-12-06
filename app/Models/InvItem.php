<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A stock item. Quantities are kept in the base unit (g, ml or pcs); the purchase unit
 * (e.g. "Case of 12" = 9000 ml) and the count unit (e.g. "Bottle" = 750 ml) convert to it.
 * Reorder / par levels are in count units.
 */
class InvItem extends Model
{
    public const BASE_UNITS = ['g' => 'Grams (g)', 'ml' => 'Millilitres (ml)', 'pcs' => 'Pieces (pcs)'];

    protected $fillable = [
        'category_id', 'name', 'sku', 'base_unit', 'purchase_unit_name', 'purchase_unit_factor',
        'count_unit_name', 'count_unit_factor', 'is_liquor', 'bottle_ml', 'peg_small_ml', 'peg_large_ml',
        'spillage_pct', 'bottle_empty_g', 'bottle_full_g', 'sale_price_small', 'sale_price_large',
        'reorder_level', 'par_level', 'is_key_item', 'default_supplier_id', 'is_active',
    ];

    /** Maintained by StockPoster only. */
    public array $historyHidden = ['avg_cost', 'last_cost'];

    protected function casts(): array
    {
        return [
            'purchase_unit_factor' => 'float', 'count_unit_factor' => 'float', 'is_liquor' => 'boolean',
            'bottle_ml' => 'float', 'peg_small_ml' => 'float', 'peg_large_ml' => 'float', 'spillage_pct' => 'float',
            'bottle_empty_g' => 'float', 'bottle_full_g' => 'float', 'sale_price_small' => 'float', 'sale_price_large' => 'float',
            'reorder_level' => 'float', 'par_level' => 'float', 'is_key_item' => 'boolean',
            'avg_cost' => 'float', 'last_cost' => 'float', 'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(InvCategory::class, 'category_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(InvSupplier::class, 'default_supplier_id');
    }

    public function balances(): HasMany
    {
        return $this->hasMany(InvBalance::class, 'item_id');
    }

    public function levels(): HasMany
    {
        return $this->hasMany(InvItemLocation::class, 'item_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InvMovement::class, 'item_id');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function historyLink(): ?string
    {
        return route('admin.inventory.items.show', $this);
    }

    /* ---------- units ---------- */

    /** Units a quantity can be typed in: key => [label, factor to base]. */
    public function unitChoices(): array
    {
        $choices = ['base' => ['label' => $this->base_unit, 'factor' => 1.0]];
        if ($this->count_unit_name && $this->count_unit_factor != 1.0) {
            $choices['count'] = ['label' => $this->count_unit_name, 'factor' => (float) $this->count_unit_factor];
        }
        if ($this->purchase_unit_name && $this->purchase_unit_factor != 1.0) {
            $choices['purchase'] = ['label' => $this->purchase_unit_name, 'factor' => (float) $this->purchase_unit_factor];
        }
        return $choices;
    }

    public function unitFactor(string $unit): float
    {
        return match ($unit) {
            'count'    => (float) ($this->count_unit_factor ?: 1),
            'purchase' => (float) ($this->purchase_unit_factor ?: 1),
            default    => 1.0,
        };
    }

    public function unitLabel(string $unit): string
    {
        return $this->unitChoices()[$unit]['label'] ?? $this->base_unit;
    }

    public function toBase(float $qty, string $unit): float
    {
        return round($qty * $this->unitFactor($unit), 3);
    }

    /** "2 btl + 120 ml" for liquor, "42.5 kg" in the count unit, else "38 pcs". */
    public function formatQty(?float $base): string
    {
        if ($base === null) {
            return '—';
        }
        $sign = $base < 0 ? '− ' : '';
        $abs = abs($base);

        if ($this->is_liquor && $this->bottle_ml > 0) {
            $bottles = (int) floor($abs / $this->bottle_ml + 1e-9);
            $rest = round($abs - $bottles * $this->bottle_ml, 1);
            return $sign . $bottles . ' btl' . ($rest > 0 ? ' + ' . self::num($rest) . ' ml' : '');
        }

        $factor = (float) ($this->count_unit_factor ?: 1);
        if ($factor != 1.0 && $this->count_unit_name) {
            return $sign . self::num($abs / $factor) . ' ' . $this->count_unit_name;
        }
        return $sign . self::num($abs) . ' ' . $this->base_unit;
    }

    /** Quantity in count units, as a number (for inputs and reports). */
    public function inCountUnits(float $base): float
    {
        return round($base / ($this->count_unit_factor ?: 1), 3);
    }

    public static function num(float $n): string
    {
        $s = number_format($n, 3, '.', ',');
        return rtrim(rtrim($s, '0'), '.');
    }

    /* ---------- levels and balances ---------- */

    public function reorderBase(?int $locationId = null): float
    {
        $level = $locationId ? $this->levelFor($locationId)?->reorder_level : null;
        return round(($level ?? $this->reorder_level) * ($this->count_unit_factor ?: 1), 3);
    }

    public function parBase(?int $locationId = null): float
    {
        $level = $locationId ? $this->levelFor($locationId)?->par_level : null;
        return round(($level ?? $this->par_level) * ($this->count_unit_factor ?: 1), 3);
    }

    public function levelFor(int $locationId): ?InvItemLocation
    {
        return $this->relationLoaded('levels')
            ? $this->levels->firstWhere('location_id', $locationId)
            : $this->levels()->where('location_id', $locationId)->first();
    }

    public function balanceAt(int $locationId): float
    {
        if ($this->relationLoaded('balances')) {
            return (float) ($this->balances->firstWhere('location_id', $locationId)?->qty ?? 0);
        }
        return (float) InvBalance::where('item_id', $this->id)->where('location_id', $locationId)->value('qty');
    }

    public function totalQty(): float
    {
        return (float) ($this->relationLoaded('balances') ? $this->balances->sum('qty') : $this->balances()->sum('qty'));
    }

    /** Sidebar badge: items at or below their reorder level in the default store. */
    public static function belowReorderCount(): int
    {
        return app(\App\Services\Inventory\ReorderPlanner::class)->count();
    }

    /* ---------- liquor ---------- */

    /** ml left in an open bottle from its weight on the scale, when empty / full weights are set. */
    public function mlFromWeight(float $grams): ?float
    {
        if (!$this->bottle_ml || !$this->bottle_empty_g || !$this->bottle_full_g || $this->bottle_full_g <= $this->bottle_empty_g) {
            return null;
        }
        $ml = ($grams - $this->bottle_empty_g) / ($this->bottle_full_g - $this->bottle_empty_g) * $this->bottle_ml;
        return round(max(0, min($this->bottle_ml, $ml)), 1);
    }

    /** Small pegs / large pegs per bottle after the spillage allowance. */
    public function pegsPerBottle(string $size = 'large'): ?float
    {
        $peg = $size === 'small' ? $this->peg_small_ml : $this->peg_large_ml;
        if (!$this->bottle_ml || !$peg) {
            return null;
        }
        return round($this->bottle_ml * (1 - $this->spillage_pct / 100) / $peg, 1);
    }

    /** Bottles and liquor are sold by peg; other bar items (beer, cans) by the piece. */
    public function soldByPeg(): bool
    {
        return $this->is_liquor && $this->peg_large_ml > 0;
    }
}
