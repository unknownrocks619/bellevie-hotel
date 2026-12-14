<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One restaurant / laundry / other amount put on a stay (what the sheet kept as `=37+30+28…`). */
class Charge extends Model
{
    protected $table = 'cs_charges';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['charged_on' => 'date', 'amount' => 'decimal:2'];
    }

    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class, 'stay_id');
    }
}
