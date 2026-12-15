<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Guest extends Model
{
    protected $fillable = [
        'first_name', 'last_name', 'email', 'phone', 'nationality', 'id_type',
        'id_number', 'date_of_birth', 'address', 'city', 'country', 'zip_code',
        'vip_status', 'special_requests', 'internal_notes', 'is_blacklisted',
        'last_stay_at', 'total_stays', 'total_spent', 'source', 'initials'
    ];

    /** Where the guest came from. */
    public const SOURCES = ['frontend' => 'Frontend', 'google_sheet' => 'Google Sheet', 'staff' => 'Staff entry'];
    public const SOURCE_COLORS = ['frontend' => 'info', 'google_sheet' => 'success', 'staff' => 'secondary'];

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? ucfirst((string) $this->source);
    }

    /** Names are always stored as "Title Case", whoever typed them (see App\Support\PersonName). */
    public function setFirstNameAttribute($v): void
    {
        $this->attributes['first_name'] = \App\Support\PersonName::titleCase($v);
    }

    public function setLastNameAttribute($v): void
    {
        $this->attributes['last_name'] = \App\Support\PersonName::titleCase($v);
    }

    public function setInitialsAttribute($v): void
    {
        $this->attributes['initials'] = \App\Support\PersonName::initials($v) ?: null;
    }

    public function setEmailAttribute($v): void
    {
        $this->attributes['email'] = $v === null || trim((string) $v) === '' ? null : mb_strtolower(trim($v));
    }

    /** "Mr Nwanzia Moses Wambua". */
    public function displayName(): string
    {
        return \App\Support\PersonName::display($this->initials, trim($this->first_name . ' ' . $this->last_name));
    }

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'last_stay_at' => 'datetime',
            'total_spent' => 'decimal:2',
            'is_blacklisted' => 'boolean',
        ];
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Stays / spend / last stay, counted from the guest's checked-out bookings (invoice total when invoiced).
     * Counting instead of incrementing means moving a booking back and checking out again never counts twice.
     */
    public function recalculateStats(): void
    {
        // Stays where this guest is the primary contact or one of the other people on the booking; spend only counts
        // for the primary contact (the booking's invoice is against them).
        $done = Booking::where('status', 'checked_out')
            ->where(fn ($q) => $q->where('guest_id', $this->id)->orWhereHas('people', fn ($p) => $p->where('guest_id', $this->id)))
            ->with('invoice')->get();
        $own = $done->where('guest_id', $this->id);

        $this->update([
            'total_stays'  => $done->count(),
            'total_spent'  => round($own->sum(fn (Booking $b) => (float) ($b->invoice->total ?? $b->total_amount)), 2),
            'last_stay_at' => $done->map(fn (Booking $b) => $b->completed_at ?? $b->check_out)->max(),
        ]);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(GuestNote::class);
    }

    protected function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    public function getFullName(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    protected function getVipBadgeClassAttribute(): string
    {
        return match($this->vip_status) {
            'silver' => 'badge-secondary',
            'gold' => 'badge-warning',
            'platinum' => 'badge-dark',
            default => 'badge-light',
        };
    }
}
