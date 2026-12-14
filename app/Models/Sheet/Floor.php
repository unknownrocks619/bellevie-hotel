<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A floor, which only exists inside a building. */
class Floor extends Model
{
    protected $table = 'cs_floors';
    protected $guarded = ['id'];

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class, 'building_id');
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class, 'floor_id')->orderByRaw('CAST(number AS UNSIGNED), number');
    }

    public function heading(): string
    {
        if ($this->label) {
            return $this->label;
        }

        return $this->number === 0 ? 'Ground floor' : 'Floor ' . $this->number;
    }
}
