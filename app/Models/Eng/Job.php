<?php

namespace App\Models\Eng;

use App\Models\Sheet\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One line of a machine's (or room's) history: a reported problem, a regular check or a move. */
class Job extends Model
{
    protected $table = 'eng_jobs';
    protected $guarded = ['id'];

    public const KINDS = ['problem' => 'Problem', 'check' => 'Regular check', 'move' => 'Move'];
    public const STATUSES = ['open' => 'Open', 'done' => 'Done', 'cancelled' => 'Cancelled'];
    public const NOTICED_BY = ['guest' => 'A guest told the front desk', 'staff' => 'Staff'];
    public const PAID_BY = ['hotel' => 'The hotel', 'supplier' => 'Supplier, under warranty'];

    protected function casts(): array
    {
        return ['reported_at' => 'datetime', 'done_at' => 'datetime', 'cost' => 'float', 'blocked_room' => 'boolean'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(JobPhoto::class, 'job_id')->orderBy('id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    /** The part used to finish the job. */
    public function part(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'part_id');
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->where('status', 'open');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** How History names the record. */
    public function getTitleAttribute(): string
    {
        return $this->fault ?: (self::KINDS[$this->kind] ?? 'Job');
    }
}
