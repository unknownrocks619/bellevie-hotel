<?php

namespace App\Models\Sheet;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * The reader program on the front-desk PC. It signs in with a token that is shown once, when it is made, and kept only as a hash,
 * so a copy of the database cannot be used to pretend to be the reader.
 */
class DoorDevice extends Model
{
    protected $table = 'cs_door_devices';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['revoked_at' => 'datetime', 'last_seen_at' => 'datetime', 'started_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /** "Start integration" was pressed: until then the server refuses everything this reader sends. */
    public function isStarted(): bool
    {
        return $this->started_at !== null;
    }

    public function scopeActive($q)
    {
        return $q->whereNull('revoked_at');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Make a reader and return it with its token (the only time the token exists in readable form). */
    public static function issue(string $name, ?int $userId): array
    {
        $token = 'dc_' . Str::random(40);
        $device = static::create([
            'name'       => $name,
            'token_hash' => static::hash($token),
            'token_hint' => substr($token, -4),
            'created_by' => $userId,
        ]);

        return [$device, $token];
    }

    public static function findByToken(string $token): ?self
    {
        return static::active()->where('token_hash', static::hash($token))->first();
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }
}
