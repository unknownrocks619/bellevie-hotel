<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A free label put on rooms ("Double bed", "Balcony"…). */
class Tag extends Model
{
    protected $table = 'cs_tags';
    protected $guarded = ['id'];

    public const COLORS = ['#2563EB', '#7C3AED', '#0D9488', '#D97706', '#DB2777', '#4B5563', '#16A34A', '#DC2626'];

    public function rooms(): BelongsToMany
    {
        return $this->belongsToMany(Room::class, 'cs_room_tag', 'tag_id', 'room_id');
    }

    /** Find a tag by name (case ignored) or create it with the next colour in the palette. */
    public static function named(string $name): ?self
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        if ($name === '') {
            return null;
        }
        $name = mb_substr($name, 0, 60);

        return static::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first()
            ?? static::create(['name' => $name, 'color' => self::COLORS[static::count() % count(self::COLORS)]]);
    }
}
