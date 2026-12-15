<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A label put on rooms: one of the hotel's rooms ("Executive Suite → 101, 120"). Older free-text tags keep working until they are removed. */
class Tag extends Model
{
    protected $table = 'cs_tags';
    protected $guarded = ['id'];

    public const COLORS = ['#2563EB', '#7C3AED', '#0D9488', '#D97706', '#DB2777', '#4B5563', '#16A34A', '#DC2626'];

    public function rooms(): BelongsToMany
    {
        return $this->belongsToMany(Room::class, 'cs_room_tag', 'tag_id', 'room_id');
    }

    /** The names a room may be tagged with: the hotel's own rooms list (Executive Suite, Deluxe Room…), so tags are never typed freehand. */
    public static function choices(): array
    {
        return \App\Models\Room::orderBy('name')->pluck('name')->map(fn ($n) => trim(preg_replace('/\s+/', ' ', (string) $n)))->filter()->unique()->values()->all();
    }

    /** The listed spelling of a name (case and spacing ignored), or the name as typed when it is not on the list. */
    public static function canonical(string $name, array $list): string
    {
        $key = mb_strtolower(trim(preg_replace('/\s+/', ' ', $name)));
        foreach ($list as $n) {
            if (mb_strtolower($n) === $key) {
                return $n;
            }
        }

        return $name;
    }

    /** A posted tag list in the listed spellings, without duplicates. */
    public static function canonicalList($names, array $list): array
    {
        $out = [];
        foreach ((array) $names as $n) {
            if (is_string($n)) {
                $c = static::canonical($n, $list);
                $out[mb_strtolower($c)] = $c;
            }
        }

        return array_values($out);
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
