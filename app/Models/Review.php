<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Review extends Model
{
    public const STATUSES = [
        'pending'  => ['label' => 'Awaiting approval', 'color' => '#f59e0b'],
        'approved' => ['label' => 'Published',         'color' => '#16a34a'],
        'hidden'   => ['label' => 'Hidden',            'color' => '#6b7280'],
    ];

    /** Where the guest opened the review form from. */
    public const VIA = [
        'email' => 'Email button',
        'qr'    => 'QR code in email',
        'desk'  => 'QR shown at front desk',
        'link'  => 'Shared link',
    ];

    protected $fillable = [
        'booking_id', 'room_id', 'guest_id', 'guest_name', 'guest_email',
        'rating', 'title', 'comment', 'status', 'via',
    ];

    protected function casts(): array
    {
        return ['rating' => 'integer'];
    }

    public function booking(): BelongsTo { return $this->belongsTo(Booking::class); }
    public function room(): BelongsTo { return $this->belongsTo(Room::class); }
    public function guest(): BelongsTo { return $this->belongsTo(Guest::class); }

    public function scopeApproved(Builder $q): Builder
    {
        return $q->where('status', 'approved');
    }

    /** "★★★★☆" for emails, timelines and plain-text places. */
    public function getStarsAttribute(): string
    {
        return str_repeat('★', $this->rating) . str_repeat('☆', 5 - $this->rating);
    }
}
