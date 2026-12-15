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

    /** How many months of Google Sheet history (runs and their changes) are kept. */
    public const KEEP_MONTHS = 3;

    /**
     * Delete the runs (and their changes) older than $months months. A run counts from when it finished (a long streak of
     * "unchanged" checks is one row, so it counts from its latest check). Who changed what in the system stays in System → History;
     * the sheet's own log only needs the recent past. Returns how many runs and changes were removed.
     */
    public static function prune(int $months = self::KEEP_MONTHS): array
    {
        $cutoff = now()->subMonthsNoOverflow(max(1, $months));
        $runs = 0;
        $changes = SyncChange::where('occurred_at', '<', $cutoff)->delete();

        static::query()->whereRaw('COALESCE(finished_at, started_at) < ?', [$cutoff])->orderBy('id')->pluck('id')->chunk(1000)->each(function ($ids) use (&$runs, &$changes) {
            $changes += SyncChange::whereIn('run_id', $ids)->delete();
            $runs += static::whereIn('id', $ids)->delete();
        });

        return ['runs' => $runs, 'changes' => $changes];
    }

    public function changes(): HasMany
    {
        return $this->hasMany(SyncChange::class, 'run_id');
    }
}
