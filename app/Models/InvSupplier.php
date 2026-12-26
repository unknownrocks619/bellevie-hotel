<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InvSupplier extends Model
{
    protected $fillable = ['name', 'contact_person', 'phone', 'email', 'pan_number', 'currency', 'address', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(InvPurchaseOrder::class, 'supplier_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(InvDocument::class, 'supplier_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvItem::class, 'default_supplier_id');
    }

    public function mergedInto(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    /** Every name a supplier can be found by => the supplier it means now (merged names lead to the kept one). */
    public static function byName(\Closure $key): \Illuminate\Support\Collection
    {
        $all = self::get()->keyBy('id');

        return $all->sortByDesc(fn ($s) => (bool) $s->merged_into_id)
            ->mapWithKeys(fn ($s) => [$key($s->name) => $all[$s->merged_into_id] ?? $s]);
    }

    /** Suppliers that still stand on their own. */
    public function scopeNotMerged(Builder $q): Builder
    {
        return $q->whereNull('merged_into_id');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function historyLink(): ?string
    {
        return route('admin.inventory.suppliers.edit', $this);
    }
}
