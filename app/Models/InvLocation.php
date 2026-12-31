<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A place stock is kept: Main Store, Kitchen, Bar, Banquet, Minibar… */
class InvLocation extends Model
{
    public const TYPES = [
        'store' => 'Store', 'kitchen' => 'Kitchen', 'bar' => 'Bar',
        'banquet' => 'Banquet', 'minibar' => 'Minibar', 'housekeeping' => 'Housekeeping', 'engineering' => 'Engineering',
    ];

    protected $fillable = ['name', 'type', 'allows_negative', 'is_default_store', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['allows_negative' => 'boolean', 'is_default_store' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function balances(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(InvBalance::class, 'location_id')->where('qty', '!=', 0);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('sort_order')->orderBy('name');
    }

    /** Locations goods can be bought for (everything but the stores), for "For department" pickers. */
    public static function departments()
    {
        return static::active()->where('type', '!=', 'store')->ordered()->get();
    }

    public static function defaultStore(): ?self
    {
        return static::where('is_default_store', true)->first() ?? static::where('type', 'store')->orderBy('sort_order')->first();
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }
}
