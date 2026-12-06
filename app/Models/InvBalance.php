<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cached quantity and value per item × location. Always equals the sum of inv_movements. */
class InvBalance extends Model
{
    protected $fillable = ['item_id', 'location_id', 'qty', 'value'];

    protected function casts(): array
    {
        return ['qty' => 'float', 'value' => 'float'];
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
