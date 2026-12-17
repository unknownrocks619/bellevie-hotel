<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One of BTLock's doors, matched to a Daily Sheet room (room_id stays empty until it is, and a door the staff matched by hand is never re-matched).
 * A match by name is only a SUGGESTION: the door is bound to the room (and takes part in the comparison) once a person has checked it
 * and confirmed it (confirmed_at). A match made by hand counts as confirmed at once.
 */
class Door extends Model
{
    protected $table = 'cs_doors';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'confirmed_by');
    }

    public function isConfirmed(): bool
    {
        return $this->room_id !== null && $this->confirmed_at !== null;
    }

    /** Matched to a room by name but nobody has checked it yet. */
    public function isSuggested(): bool
    {
        return $this->room_id !== null && $this->confirmed_at === null;
    }

    /** The label used for the door everywhere. */
    public function label(): string
    {
        return $this->door_name ?: $this->door_id;
    }

    /** What History calls it. */
    public function getNameAttribute(): string
    {
        return 'door ' . ($this->door_name ?: $this->door_id);
    }
}
