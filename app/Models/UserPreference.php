<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved per-user preference for one admin area.
 *
 *   UserPreference::read($user, 'leads.index');                 // saved filters (array|null)
 *   UserPreference::write($user, 'leads.index', ['view' => 'board']);
 *   UserPreference::forget($user, 'leads.index');
 *
 * Use another $key for non-filter settings, e.g. ('bookings.index', 'columns').
 */
class UserPreference extends Model
{
    protected $fillable = ['user_id', 'area', 'key', 'value'];

    protected $casts = ['value' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function read(User $user, string $area, string $key = 'filters', mixed $default = null): mixed
    {
        return static::where(['user_id' => $user->id, 'area' => $area, 'key' => $key])->first()?->value ?? $default;
    }

    public static function write(User $user, string $area, mixed $value, string $key = 'filters'): void
    {
        static::updateOrCreate(['user_id' => $user->id, 'area' => $area, 'key' => $key], ['value' => $value]);
    }

    public static function forget(User $user, string $area, string $key = 'filters'): void
    {
        static::where(['user_id' => $user->id, 'area' => $area, 'key' => $key])->delete();
    }
}
