<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone sharing the room with the stay's main guest. */
class StayPerson extends Model
{
    protected $table = 'cs_stay_people';
    protected $guarded = ['id'];

    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class, 'stay_id');
    }

    public function displayName(): string
    {
        return \App\Support\PersonName::display($this->initials, $this->name);
    }
}
