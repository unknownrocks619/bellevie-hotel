<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A room of the client sheet (not the website's rooms table). */
class Room extends Model
{
    protected $table = 'cs_rooms';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['default_rate' => 'decimal:2'];
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class, 'building_id');
    }

    public function floor(): BelongsTo
    {
        return $this->belongsTo(Floor::class, 'floor_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'cs_room_tag', 'room_id', 'tag_id')->orderBy('name');
    }

    public function stays(): HasMany
    {
        return $this->hasMany(Stay::class, 'room_id');
    }

    public function isBlocked(): bool
    {
        return $this->status === 'blocked';
    }

    /** Replace the room's tags with these names (created when new). */
    public function syncTagNames(array $names): void
    {
        $ids = collect($names)->map(fn ($n) => Tag::named((string) $n))->filter()->pluck('id')->unique()->all();
        $this->tags()->sync($ids);
    }
}
