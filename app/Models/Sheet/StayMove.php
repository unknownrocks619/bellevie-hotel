<?php

namespace App\Models\Sheet;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A guest moved to another room during a stay (same stay, new room). The labels are kept as they were written. */
class StayMove extends Model
{
    protected $table = 'cs_stay_moves';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['moved_on' => 'date'];
    }

    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class, 'stay_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
