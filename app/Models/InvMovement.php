<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** One signed stock change. Append-only: rows can't be updated or deleted. */
class InvMovement extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['item_id', 'location_id', 'document_id', 'document_line_id', 'kind', 'reason',
        'qty', 'unit_cost', 'value', 'balance_after', 'moved_on'];

    protected function casts(): array
    {
        return ['qty' => 'float', 'unit_cost' => 'float', 'value' => 'float', 'balance_after' => 'float', 'moved_on' => 'date'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Stock movements cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Stock movements cannot be deleted.'));
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InvItem::class, 'item_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(InvLocation::class, 'location_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(InvDocument::class, 'document_id');
    }
}
