<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SyncWarning extends Model
{
    protected $table = 'cs_sync_warnings';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['raised_at' => 'datetime', 'resolved_at' => 'datetime', 'edited_at' => 'datetime'];
    }

    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class, 'stay_id');
    }

    public function scopeOpen($q)
    {
        return $q->whereNull('resolved_at');
    }
}
