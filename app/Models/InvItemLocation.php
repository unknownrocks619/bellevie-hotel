<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Per-location reorder / par levels (count units) and shelf for an item. */
class InvItemLocation extends Model
{
    protected $fillable = ['item_id', 'location_id', 'reorder_level', 'par_level', 'bin'];

    protected function casts(): array
    {
        return ['reorder_level' => 'float', 'par_level' => 'float'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InvItem::class, 'item_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(InvLocation::class, 'location_id');
    }
}
