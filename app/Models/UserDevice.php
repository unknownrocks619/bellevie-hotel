<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One browser a username account signs in from (App\Services\UsernameLogin). Not recorded in History: its events are logged explicitly. */
class UserDevice extends Model
{
    protected $fillable = ['user_id', 'device_hash', 'label', 'status', 'requested_at', 'expires_at', 'decided_at', 'decided_by', 'decision_note', 'last_seen_at', 'last_ip', 'requests', 'info'];

    protected $hidden = ['device_hash'];

    protected function casts(): array
    {
        return [
            'info'         => 'array',
            'requested_at' => 'datetime',
            'expires_at'   => 'datetime',
            'decided_at'   => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    /** A pending request that has not run out. */
    public function isWaiting(): bool
    {
        return $this->status === 'pending' && $this->expires_at && $this->expires_at->isFuture();
    }

    public function isExpired(): bool
    {
        return $this->status === 'pending' && (!$this->expires_at || $this->expires_at->isPast());
    }

    public function scopeWaiting(Builder $q): Builder
    {
        return $q->where('status', 'pending')->where('expires_at', '>', now());
    }

    public function scopeApproved(Builder $q): Builder
    {
        return $q->where('status', 'approved');
    }

    public static function hashOf(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Short name for lists: the label, else "Chrome on Windows". */
    public function displayName(): string
    {
        return $this->label ?: (($this->info['browser'] ?? 'Browser') . ' on ' . ($this->info['os'] ?? 'unknown system'));
    }
}
