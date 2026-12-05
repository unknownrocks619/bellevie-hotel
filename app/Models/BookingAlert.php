<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A change to the money side of a booking, waiting for the super admin to look at it. */
class BookingAlert extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'reviewed_at' => 'datetime'];
    }

    public const EVENTS = [
        'amount'          => ['label' => 'Amount changed',            'icon' => 'bi-cash-coin',       'color' => '#B91C1C'],
        'payment'         => ['label' => 'Payment updated',           'icon' => 'bi-wallet2',         'color' => '#B45309'],
        'invoice_differs' => ['label' => 'Discount added on invoice', 'icon' => 'bi-receipt',      'color' => '#B91C1C'],
        'invoice_deleted' => ['label' => 'Invoice deleted',           'icon' => 'bi-trash',           'color' => '#B91C1C'],
        'booking_deleted' => ['label' => 'Booking deleted',           'icon' => 'bi-calendar-x',      'color' => '#B91C1C'],
    ];

    public static function raise(Booking $booking, string $event, array $changes): void
    {
        static::create([
            'booking_id'        => $event === 'booking_deleted' ? null : $booking->id,
            'booking_reference' => $booking->booking_reference,
            'guest_name'        => $booking->guest_name,
            'event'             => $event,
            'changes'           => $changes,
            'user_id'           => auth()->id(),
        ]);
    }

    public function scopeUnreviewed($q)
    {
        return $q->whereNull('reviewed_at');
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
