<?php

namespace App\Models\Sheet;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One closed business day of the Client Sheet: the frozen figures, the checks and who closed it. */
class DayClose extends Model
{
    protected $table = 'cs_day_closes';
    protected $guarded = ['id'];

    public const METHODS = ['auto' => 'Automatic', 'catchup' => 'Automatic (catch-up)', 'manual' => 'By hand'];

    protected function casts(): array
    {
        return [
            'business_date' => 'date', 'closed_at' => 'datetime', 'reopened_at' => 'datetime', 'reviewed_at' => 'datetime',
            'payments_by_method' => 'array', 'by_building' => 'array', 'checks' => 'array', 'earlier_changes' => 'array', 'sync' => 'array',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DayCloseLine::class, 'close_id')->orderBy('room_label');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(DayCloseRevision::class, 'close_id')->orderByDesc('id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function reopener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    public function isReopened(): bool
    {
        return $this->status === 'reopened';
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? ucfirst($this->method);
    }

    /** Who closed it, for screens. */
    public function closedByLabel(): string
    {
        return $this->closer?->name ?? 'The system';
    }

    public function occupancyPct(): float
    {
        return $this->rooms_total > 0 ? round($this->rooms_occupied / $this->rooms_total * 100, 1) : 0.0;
    }

    /** Average daily rate: room revenue per room sold. */
    public function adr(): float
    {
        return $this->rooms_occupied > 0 ? round((float) $this->room_revenue / $this->rooms_occupied, 2) : 0.0;
    }

    /** Revenue per available room. */
    public function revpar(): float
    {
        return $this->rooms_total > 0 ? round((float) $this->room_revenue / $this->rooms_total, 2) : 0.0;
    }

    public function hasDifference(): bool
    {
        return abs((float) $this->difference) > 0.004;
    }

    /** The headline figures kept in a revision, to show what a re-take changed. */
    public function headline(): array
    {
        return [
            'rooms_occupied' => (int) $this->rooms_occupied, 'billed' => (float) $this->billed, 'collected' => (float) $this->collected,
            'closing_due' => (float) $this->closing_due, 'difference' => (float) $this->difference,
        ];
    }

    /** History tab: the close page. */
    public function historyLink(): ?array
    {
        return ['label' => 'View', 'url' => route('admin.sheet-audit.show', $this->id)];
    }
}
