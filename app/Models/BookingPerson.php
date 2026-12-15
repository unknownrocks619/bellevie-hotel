<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One person on a booking: their own contact details, room and stay dates. Exactly one person per booking is the
 * primary contact (invoice, emails and the booking's guest_* columns follow them). Status, payments, invoice,
 * company and tax exemption belong to the booking as a whole.
 */
class BookingPerson extends Model
{
    protected $table = 'booking_people';

    public function setFirstNameAttribute($v): void
    {
        $this->attributes['first_name'] = \App\Support\PersonName::titleCase($v);
    }

    public function setLastNameAttribute($v): void
    {
        $this->attributes['last_name'] = \App\Support\PersonName::titleCase($v);
    }

    protected $fillable = [
        'booking_id', 'guest_id', 'first_name', 'last_name', 'email', 'phone', 'is_primary',
        'room_id', 'check_in', 'check_out', 'nights', 'price_per_night', 'subtotal', 'adults', 'children', 'sort_order',
        'checked_in_at', 'checked_in_by', 'checked_out_at', 'checked_out_by',
    ];

    /** Set to keep nights / subtotal exactly as given (copying a booking's own columns) instead of recalculating them. */
    public bool $keepAmounts = false;

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'check_in' => 'date',
            'check_out' => 'date',
            'price_per_night' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (BookingPerson $p) {
            // An invoiced booking is frozen (the booking model has the same guard).
            $p->booking?->assertNotInvoiced();
            if (!$p->keepAmounts && ($p->isDirty(['check_in', 'check_out', 'price_per_night']) || !$p->exists)) {
                $p->nights = max(0, (int) Carbon::parse($p->check_in)->diffInDays(Carbon::parse($p->check_out)));
                $p->subtotal = round($p->nights * (float) $p->price_per_night, 2);
            }
        });
        static::deleting(fn (BookingPerson $p) => $p->booking?->assertNotInvoiced());
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }

    public function checkedOutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_out_by');
    }

    /** Where this person is in the stay: waiting (not arrived), in (in house) or out (checked out). */
    public function stayState(): string
    {
        return $this->checked_out_at ? 'out' : ($this->checked_in_at ? 'in' : 'waiting');
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name . ' ' . $this->last_name);
    }

    /** The room's name. Room numbers are internal and are never shown on the booking page, emails or invoices. */
    public function roomLabel(): string
    {
        return $this->room ? $this->room->name : 'Room removed';
    }

    /**
     * People whose room is held for any night between the two dates by a pending, confirmed or checked-in booking
     * (a check-out day is free again). Use ->with('booking') to name the booking in a message.
     */
    public function scopeClashing(Builder $q, $checkIn, $checkOut, $roomIds = null, ?int $exceptBookingId = null): Builder
    {
        return $q->whereHas('booking', fn ($b) => $b->whereIn('status', ['pending', 'confirmed', 'checked_in']))
            ->whereDate('check_in', '<', $checkOut)
            ->whereDate('check_out', '>', $checkIn)
            ->when($roomIds !== null, fn ($q) => $q->whereIn('room_id', (array) $roomIds))
            ->when($exceptBookingId, fn ($q) => $q->where('booking_id', '!=', $exceptBookingId));
    }
}
