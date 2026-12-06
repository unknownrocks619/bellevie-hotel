<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Inventory item category. `group` drives reports: food, liquor, beverage, minibar, housekeeping, other. */
class InvCategory extends Model
{
    public const GROUPS = [
        'food' => 'Food', 'liquor' => 'Liquor', 'beverage' => 'Beverage',
        'minibar' => 'Minibar', 'housekeeping' => 'Housekeeping', 'other' => 'Other',
    ];

    /** Groups whose cost counts as beverage cost (bar pour cost). */
    public const BAR_GROUPS = ['liquor', 'beverage'];

    protected $fillable = ['name', 'group', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvItem::class, 'category_id');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('sort_order')->orderBy('name');
    }
}
