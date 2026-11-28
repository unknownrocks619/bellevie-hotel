<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VisitorSession extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_new_visitor'   => 'boolean',
            'started_at'       => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    public const SOURCES = [
        'direct'   => 'Direct',
        'organic'  => 'Organic Search',
        'social'   => 'Social',
        'referral' => 'Referral',
        'campaign' => 'Campaign',
        'email'    => 'Email',
        'paid'     => 'Paid Ads',
    ];

    public function pageViews(): HasMany
    {
        return $this->hasMany(PageView::class)->orderBy('viewed_at');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function scopeBetween(Builder $q, $from, $to): Builder
    {
        return $q->whereBetween('started_at', [$from, $to]);
    }

    public function getDurationSecondsAttribute(): int
    {
        return (int) max(0, $this->last_activity_at->diffInSeconds($this->started_at, true));
    }

    public function getDurationLabelAttribute(): string
    {
        $s = $this->duration_seconds;
        if ($s < 60) return $s . 's';
        return floor($s / 60) . 'm ' . ($s % 60) . 's';
    }

    public function getSourceLabelAttribute(): string
    {
        return self::SOURCES[$this->source] ?? ucfirst($this->source);
    }

    /** Human readable "where they came from", e.g. "google.com" or "facebook / spring-promo". */
    public function getChannelDetailAttribute(): string
    {
        if ($this->utm_source) {
            return trim($this->utm_source . ($this->utm_campaign ? ' / ' . $this->utm_campaign : ''));
        }
        return $this->referrer_host ?: '—';
    }
}
