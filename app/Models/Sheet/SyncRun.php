<?php

namespace App\Models\Sheet;

use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SyncRun extends Model
{
    protected $table = 'cs_sync_runs';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime', 'counts' => 'array', 'edited_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** How many runs of each direction (pull / push) the history keeps, with all their changes. */
    public const KEEP = 500;

    /**
     * Delete the runs older than the newest $keep of each direction, together with their changes (who changed what stays in System →
     * History, so the sheet's own log only needs the recent past). Returns how many runs and changes were removed.
     */
    public static function prune(int $keep = self::KEEP): array
    {
        $runs = $changes = 0;
        foreach (['pull', 'push'] as $direction) {
            $cutoff = static::query()->where('direction', $direction)->orderByDesc('id')->skip(max(1, $keep) - 1)->take(1)->value('id');
            if (!$cutoff) {
                continue;   // fewer than $keep runs
            }
            static::query()->where('direction', $direction)->where('id', '<', $cutoff)->orderBy('id')->pluck('id')->chunk(1000)->each(function ($ids) use (&$runs, &$changes) {
                $changes += SyncChange::whereIn('run_id', $ids)->delete();
                $runs += static::whereIn('id', $ids)->delete();
            });
        }

        return ['runs' => $runs, 'changes' => $changes];
    }

    public function changes(): HasMany
    {
        return $this->hasMany(SyncChange::class, 'run_id');
    }
}
