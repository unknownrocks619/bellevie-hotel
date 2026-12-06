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

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function historyLink(): ?string
    {
        return route('admin.inventory.suppliers.edit', $this);
    }
}
