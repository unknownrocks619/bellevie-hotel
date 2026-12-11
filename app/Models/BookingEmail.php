<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An email sent to a guest from the booking page, kept exactly as sent. */
class BookingEmail extends Model
{
    protected $guarded = ['id'];

    public const KINDS = [
        'confirmation' => ['label' => 'Booking confirmation', 'icon' => 'bi-envelope-check'],
        'thank_you'    => ['label' => 'Thank-you & review',   'icon' => 'bi-envelope-heart'],
        'no_show'      => ['label' => 'No-show apology',      'icon' => 'bi-envelope-exclamation'],
        'invoice'      => ['label' => 'Invoice (PDF)',        'icon' => 'bi-envelope-paper'],
    ];

    /** History: don't diff the stored HTML. */
    public array $historyHidden = ['html'];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getKindLabelAttribute(): string
    {
        return self::KINDS[$this->kind]['label'] ?? ucfirst($this->kind);
    }

    public function historyLink(): ?string
    {
        return $this->booking_id ? route('admin.bookings.show', $this->booking_id) . '#booking-emails' : null;
    }
}
