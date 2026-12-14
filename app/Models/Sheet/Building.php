<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/** A building of the hotel (BV2, BV3…). The "company" above it is the hotel name from Settings. */
class Building extends Model
{
    protected $table = 'cs_buildings';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function floors(): HasMany
    {
        return $this->hasMany(Floor::class, 'building_id')->orderBy('number');
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class, 'building_id');
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true);
    }

    /** Short label for tabs. */
    public function tabLabel(): string
    {
        return $this->code ?: $this->name;
    }
}
