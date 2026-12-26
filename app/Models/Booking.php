<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Booking extends Model
{
    protected $fillable = [
        'booking_reference', 'room_id', 'guest_id', 'guest_first_name', 'guest_last_name',
        'guest_email', 'guest_phone', 'check_in', 'check_out', 'nights', 'adults',
        'children', 'price_per_night', 'subtotal', 'tax_amount', 'discount_amount',
        'total_amount', 'status', 'payment_status', 'payment_method', 'special_requests',
        'internal_notes', 'cancellation_token', 'cancelled_at', 'cancellation_reason', 'source',
        'review_token', 'completed_at', 'thank_you_sent_at',
        'no_show_reason', 'no_show_at', 'no_show_by',
        'company_id', 'collate_queued_at', 'collate_queued_by', 'tax_exempt', 'tax_amount_prev',
    ];

    /** Stays that count as revenue: confirmed, in house or checked out (not pending, cancelled or no-show). */
    public const EARNING_STATUSES = ['confirmed', 'checked_in', 'checked_out'];

    public const STATUSES = [
        'pending'     => 'Pending',
        'confirmed'   => 'Confirmed',
        'checked_in'  => 'Checked in',
        'checked_out' => 'Checked out / Complete',
        'cancelled'   => 'Cancelled',
        'no_show'     => 'No show',
    ];

    /** Soft pill colours for the admin lists (tint background + strong text). */
    public const STATUS_STYLES = [
        'pending'     => ['bg' => '#FEF5E7', 'fg' => '#B45309'],
        'confirmed'   => ['bg' => '#EFF4FF', 'fg' => '#2563EB'],
        'checked_in'  => ['bg' => '#ECFDF3', 'fg' => '#15803D'],
        'checked_out' => ['bg' => '#F3F4F6', 'fg' => '#4B5563'],
        'cancelled'   => ['bg' => '#FEF2F2', 'fg' => '#B91C1C'],
        'no_show'     => ['bg' => '#F3F4F6', 'fg' => '#111827'],
    ];

    public const PAYMENT_STYLES = [
        'paid'    => ['label' => 'Paid',    'fg' => '#15803D'],
        'partial' => ['label' => 'Partial', 'fg' => '#B45309'],
        'pending' => ['label' => 'Unpaid',  'fg' => '#9CA3AF'],
        'refunded' => ['label' => 'Refunded', 'fg' => '#7C3AED'],
    ];

    public const PAYMENT_METHODS = [
        'cash'          => 'Cash',
        'card'          => 'Card',
        'bank_transfer' => 'Bank transfer',
        'virtual_card'  => 'Virtual card',
        'online'        => 'Online wallet / gateway',
        'cheque'        => 'Cheque',
        'other'         => 'Other',
    ];

    /** Fields whose change is reported to the super admin ("Amount changes"). */
    public const AMOUNT_FIELDS = [
        'room_id'         => 'Room',
        'check_in'        => 'Check-in',
        'check_out'       => 'Check-out',
        'nights'          => 'Nights',
        'price_per_night' => 'Price per night',
        'subtotal'        => 'Subtotal',
        'tax_amount'      => 'Tax',
        'discount_amount' => 'Discount',
        'total_amount'    => 'Total',
    ];

    /**
     * "Amount changes" are about money. Moving a stay without changing what it costs (same nights, same rate: dates,
     * check-in / check-out and night counts differ but the amounts don't) is not reported.
     */
    public static function hasMoneyChange(array $changes): bool
    {
        foreach ($changes as $label => $pair) {
            if (in_array($label, ['Check-in', 'Check-out', 'Nights'], true) || str_starts_with((string) $label, 'Stay —')) {
                continue;
            }
            [$from, $to] = array_values((array) $pair) + [null, null];
            if (is_numeric($from) && is_numeric($to) && (float) $from === (float) $to) {
                continue;
            }
            return true;
        }

        return false;
    }

    /** The only things that may still change once the booking is invoiced (emails and review links). */
    /** Payments can still be recorded on an invoiced booking (they don't change its amounts), so its payment status follows. */
    private const EDITABLE_WHEN_INVOICED = ['thank_you_sent_at', 'review_token', 'updated_at', 'payment_status', 'payment_method', 'collate_queued_at', 'collate_queued_by'];

    /** Money changes made on a person (room, dates, rate), reported together with the booking's own change. */
    public array $personChanges = [];

    /** Don't report amount changes (a booking being built from its people for the first time). */
    public bool $skipAlert = false;

    /** Skip the automatic primary person after create (the caller adds the people itself). */
    public bool $skipDefaultPerson = false;

    /** True while the booking's status is being set from its people (so it isn't pushed back onto them). */
    private static bool $statusFromPeople = false;

    /** True while the booking's summary columns are being rewritten from its people (so they aren't mirrored back). */
    private static bool $summarising = false;

    /** Booking columns copied onto the only person of a single-person booking, when something sets them directly. */
    private const MIRRORED = ['room_id', 'check_in', 'check_out', 'nights', 'price_per_night', 'subtotal', 'adults', 'children',
        'guest_id', 'guest_first_name', 'guest_last_name', 'guest_email', 'guest_phone'];

    protected function casts(): array
    {
        return [
            'check_in' => 'date',
            'check_out' => 'date',
            'cancelled_at' => 'datetime',
            'no_show_at' => 'datetime',
            'completed_at' => 'datetime',
            'thank_you_sent_at' => 'datetime',
            'collate_queued_at' => 'datetime',
            'price_per_night' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'tax_exempt' => 'boolean',
            'tax_amount_prev' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
        ];
    }

    protected static function boot()
    {
        parent::boot();
        
        static::creating(function ($model) {
            if (!$model->booking_reference) {
                $model->booking_reference = 'BLV-' . strtoupper(Str::random(8));
            }
            if (!$model->cancellation_token) {
                $model->cancellation_token = Str::random(32);
            }
            if (!$model->review_token) {
                $model->review_token = Str::random(40);
            }
        });
    }

    protected static function booted(): void
    {
        // An invoiced booking is frozen: the invoice has to be deleted first. This is the last line of
        // defence for every code path; controllers check first to show a friendlier message.
        static::updating(function (Booking $b) {
            if (array_diff(array_keys($b->getDirty()), self::EDITABLE_WHEN_INVOICED)) {
                $b->assertNotInvoiced();
            }
        });
        static::deleting(function (Booking $b) {
            $b->assertNotInvoiced();
            $b->assertNoPayments();
        });

        static::updated(function (Booking $b) {
            $changes = [];
            foreach (array_intersect_key(self::AMOUNT_FIELDS, $b->getChanges()) as $field => $label) {
                $from = $b->getRawOriginal($field);
                $to = $b->getAttributes()[$field] ?? null;
                $same = is_numeric($from) && is_numeric($to) ? (float) $from === (float) $to : substr((string) $from, 0, 19) === substr((string) $to, 0, 19);
                if (!$same) {
                    $changes[$label] = [$from, $to];
                }
            }
            if ($changes && !$b->skipAlert) {
                $changes += $b->personChanges;   // room / date / rate changes of individual people travel with it
                $b->personChanges = [];
                if (self::hasMoneyChange($changes)) {
                    BookingAlert::raise($b, 'amount', $changes);
                }
            }
            if (array_intersect(['status', 'total_amount', 'guest_id'], array_keys($b->getChanges()))) {
                $b->recalculateGuestStats();
            }
        });

        // Every booking has at least one person: the primary contact, copied from the booking's own columns.
        static::created(function (Booking $b) {
            if (!$b->skipDefaultPerson && !$b->people()->exists()) {
                $b->people()->save(self::personFromColumns($b));
            }
        });

        // Status changed on the booking itself (status bar, older code): check everyone in / out, or reset them, to match.
        static::updated(function (Booking $b) {
            if (!self::$statusFromPeople && $b->wasChanged('status')) {
                $b->applyStatusToPeople($b->status);
            }
        });

        // A single-person booking changed through its own columns (older code paths) keeps its person in step.
        static::updated(function (Booking $b) {
            if (self::$summarising || !array_intersect(self::MIRRORED, array_keys($b->getChanges()))) {
                return;
            }
            $people = $b->people()->get();
            if ($people->count() === 1) {
                $p = $people->first();
                $p->keepAmounts = true;
                $p->forceFill(array_intersect_key(self::personAttributes($b), array_flip(['guest_id', 'first_name', 'last_name', 'email', 'phone',
                    'room_id', 'check_in', 'check_out', 'nights', 'price_per_night', 'subtotal', 'adults', 'children'])))->saveQuietly();
            }
        });

        static::deleted(function (Booking $b) {
            BookingAlert::raise($b, 'booking_deleted', ['Total' => [$b->total_amount, null]]);
            $b->guest?->recalculateStats();
        });
    }

    /** Person attributes taken from the booking's own columns. */
    private static function personAttributes(Booking $b): array
    {
        return [
            'guest_id' => $b->guest_id, 'first_name' => $b->guest_first_name, 'last_name' => (string) $b->guest_last_name,
            'email' => $b->guest_email, 'phone' => $b->guest_phone, 'is_primary' => true,
            'room_id' => $b->room_id, 'check_in' => $b->check_in, 'check_out' => $b->check_out,
            'nights' => $b->nights, 'price_per_night' => $b->price_per_night, 'subtotal' => $b->subtotal,
            'adults' => max(1, (int) $b->adults), 'children' => (int) $b->children, 'sort_order' => 0,
        ];
    }

    private static function personFromColumns(Booking $b): BookingPerson
    {
        $p = new BookingPerson(self::personAttributes($b));
        $p->keepAmounts = true;
        if (in_array($b->status, ['checked_in', 'checked_out'], true)) {
            $p->checked_in_at = now();
            $p->checked_out_at = $b->status === 'checked_out' ? now() : null;
        }

        return $p;
    }

    /** Everyone on the booking, primary contact first. */
    public function people(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BookingPerson::class)->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id');
    }

    public function primaryPerson(): ?BookingPerson
    {
        $people = $this->relationLoaded('people') ? $this->people : $this->people()->get();

        return $people->firstWhere('is_primary', true) ?? $people->first();
    }

    public function hasSeveralPeople(): bool
    {
        return ($this->relationLoaded('people') ? $this->people->count() : $this->people()->count()) > 1;
    }

    /**
     * One row per person for documents and emails: [name, room (name only), check_in, check_out, nights, price, subtotal].
     * A booking that isn't saved (sample data) or has no people yet gives one row from its own columns.
     */
    public function stayLines(): \Illuminate\Support\Collection
    {
        $people = $this->exists ? ($this->relationLoaded('people') ? $this->people : $this->people()->with('room')->get()) : collect();
        if ($people->isEmpty()) {
            return collect([['name' => $this->guest_name, 'room' => $this->room->name ?? 'Room', 'check_in' => $this->check_in, 'check_out' => $this->check_out,
                'nights' => (int) $this->nights, 'price' => (float) $this->price_per_night, 'subtotal' => (float) $this->subtotal, 'primary' => true]]);
        }

        return $people->map(fn (BookingPerson $p) => ['name' => $p->full_name, 'room' => $p->room->name ?? 'Room', 'check_in' => $p->check_in, 'check_out' => $p->check_out,
            'nights' => (int) $p->nights, 'price' => (float) $p->price_per_night, 'subtotal' => (float) $p->subtotal, 'primary' => (bool) $p->is_primary]);
    }

    /** Rooms of everyone on the booking, e.g. "Deluxe, Suite" (names only: room numbers are internal; $numbers is kept for old callers). */
    public function roomsLabel(bool $numbers = true): string
    {
        $people = $this->relationLoaded('people') ? $this->people : $this->people()->with('room')->get();
        $names = $people->map(fn (BookingPerson $p) => $p->room->name ?? 'Room removed')->unique()->values();

        return $names->isEmpty() ? ($this->room->name ?? 'room') : $names->join(', ');
    }

    /**
     * Rewrite the booking's summary from its people: contact = primary, room = primary's room, earliest check-in,
     * latest check-out, nights / subtotal / adults / children summed. Tax keeps the same share of the subtotal as
     * before and the discount is capped at the subtotal. $personChanges ("Room — Ana" => [from, to]) go into the
     * amount alert sent to the super admin together with whatever else changed.
     */
    public function syncFromPeople(array $personChanges = []): void
    {
        $people = $this->people()->get();
        if ($people->isEmpty()) {
            return;
        }
        $primary = $people->firstWhere('is_primary', true) ?? $people->first();
        $subtotal = round((float) $people->sum('subtotal'), 2);
        $nights = (int) $people->sum('nights');
        $oldSubtotal = (float) $this->subtotal;
        $ratio = $oldSubtotal > 0 ? (float) $this->tax_amount / $oldSubtotal : 0.0;
        $tax = round($subtotal * $ratio, 2);
        $discount = min((float) $this->discount_amount, $subtotal);

        $attrs = [
            'guest_id' => $primary->guest_id ?? $this->guest_id,
            'guest_first_name' => $primary->first_name, 'guest_last_name' => $primary->last_name,
            'guest_email' => $primary->email ?: $this->guest_email, 'guest_phone' => $primary->phone,
            'room_id' => $primary->room_id ?? $this->room_id,
            'check_in' => $people->min('check_in'), 'check_out' => $people->max('check_out'),
            'nights' => $nights,
            'price_per_night' => $people->count() === 1 ? (float) $primary->price_per_night : ($nights > 0 ? round($subtotal / $nights, 2) : (float) $primary->price_per_night),
            'subtotal' => $subtotal, 'tax_amount' => $tax, 'discount_amount' => $discount,
            'total_amount' => round($subtotal - $discount + $tax, 2),
            'adults' => max(1, (int) $people->sum('adults')), 'children' => (int) $people->sum('children'),
        ];
        if ($this->tax_exempt && (float) $this->tax_amount_prev > 0 && $oldSubtotal > 0) {
            $attrs['tax_amount_prev'] = round((float) $this->tax_amount_prev * $subtotal / $oldSubtotal, 2); // the tax to restore follows the new subtotal
        }

        $this->personChanges = $personChanges;
        self::$summarising = true;
        try {
            $this->fill($attrs)->save();
        } finally {
            self::$summarising = false;
        }
        if ($this->personChanges && !$this->skipAlert) { // the booking's own columns didn't change, so the alert hook didn't run
            if (self::hasMoneyChange($this->personChanges)) {
                BookingAlert::raise($this, 'amount', $this->personChanges);
            }
            $this->personChanges = [];
        }
    }

    /**
     * The booking's status was set as a whole: moving forward checks everyone in (and out for "checked out"), moving
     * back to pending / confirmed clears every check-in, and leaving "checked out" for "checked in" reopens everyone.
     * Cancelled and no-show keep the people's history.
     */
    public function applyStatusToPeople(string $status): void
    {
        $userId = auth()->id();
        foreach ($this->people()->get() as $p) {
            $before = [$p->checked_in_at, $p->checked_out_at];
            if (in_array($status, ['checked_in', 'checked_out'], true)) {
                if (!$p->checked_in_at) {
                    $p->forceFill(['checked_in_at' => now(), 'checked_in_by' => $userId]);
                }
                if ($status === 'checked_out' && !$p->checked_out_at) {
                    $p->forceFill(['checked_out_at' => now(), 'checked_out_by' => $userId]);
                } elseif ($status === 'checked_in') {
                    $p->forceFill(['checked_out_at' => null, 'checked_out_by' => null]);
                }
            } elseif (in_array($status, ['pending', 'confirmed'], true)) {
                $p->forceFill(['checked_in_at' => null, 'checked_in_by' => null, 'checked_out_at' => null, 'checked_out_by' => null]);
            }
            if ($p->isDirty()) {
                $p->saveQuietly();
            }
        }
        $this->unsetRelation('people');
    }

    /** Set the status because of what happened to its people (no push back onto them). */
    public function setStatusFromPeople(string $status): void
    {
        self::$statusFromPeople = true;
        try {
            $this->update(['status' => $status]);
        } finally {
            self::$statusFromPeople = false;
        }
    }

    /** "2 of 3 in house" style summary of who is where. */
    public function stayProgress(): array
    {
        $people = $this->relationLoaded('people') ? $this->people : $this->people()->get();

        return [
            'total'   => $people->count(),
            'waiting' => $people->filter(fn ($p) => $p->stayState() === 'waiting')->count(),
            'in'      => $people->filter(fn ($p) => $p->stayState() === 'in')->count(),
            'out'     => $people->filter(fn ($p) => $p->stayState() === 'out')->count(),
        ];
    }

    /** The stay is over: stamp completion, recount guest stays and note it on related leads. */
    public function onCheckedOut(): void
    {
        $this->update(['completed_at' => now()]);
        $this->recalculateGuestStats();
        $this->logToLeads('stay', 'Stay completed — ' . $this->booking_reference . ' (' . $this->roomsLabel(false) . ', '
            . $this->check_in?->format('d M') . ' – ' . $this->check_out?->format('d M Y') . ')');
    }

    /** Make one person the primary contact (invoice, emails and the booking's guest columns follow them). */
    public function makePrimary(BookingPerson $person): void
    {
        $this->assertNotInvoiced();
        DB::transaction(function () use ($person) {
            $this->people()->where('id', '!=', $person->id)->update(['is_primary' => false]);
            $person->forceFill(['is_primary' => true])->saveQuietly();
            $this->unsetRelation('people');
            $this->syncFromPeople();
        });
    }

    /** Past-stay figures for the primary contact and everyone else on the booking. */
    public function recalculateGuestStats(): void
    {
        $ids = $this->people()->pluck('guest_id')->push($this->guest_id)->filter()->unique();
        Guest::whereIn('id', $ids)->get()->each->recalculateStats();
    }

    /**
     * New nightly rate: nights × rate, with tax kept at the same share of the subtotal as before
     * (website bookings add tax on top, front-desk ones store none).
     */
    public function repriced(float $pricePerNight): array
    {
        $oldSubtotal = (float) $this->subtotal;
        $subtotal = round($pricePerNight * (int) $this->nights, 2);
        $tax = $oldSubtotal > 0 ? round($subtotal * ((float) $this->tax_amount / $oldSubtotal), 2) : 0.0;
        $discount = min((float) $this->discount_amount, $subtotal);

        return [
            'price_per_night' => $pricePerNight,
            'subtotal'        => $subtotal,
            'tax_amount'      => $tax,
            'discount_amount' => $discount,
            'total_amount'    => round($subtotal - $discount + $tax, 2),
        ];
    }

    /** New stay: nights recounted at the same nightly rate, tax share kept (see repriced). */
    public function restayed(string $checkIn, string $checkOut): array
    {
        $nights = (int) \Illuminate\Support\Carbon::parse($checkIn)->diffInDays(\Illuminate\Support\Carbon::parse($checkOut));
        $oldSubtotal = (float) $this->subtotal;
        $subtotal = round((float) $this->price_per_night * $nights, 2);
        $tax = $oldSubtotal > 0 ? round($subtotal * ((float) $this->tax_amount / $oldSubtotal), 2) : 0.0;
        $discount = min((float) $this->discount_amount, $subtotal);

        return [
            'check_in'        => $checkIn,
            'check_out'       => $checkOut,
            'nights'          => $nights,
            'subtotal'        => $subtotal,
            'tax_amount'      => $tax,
            'discount_amount' => $discount,
            'total_amount'    => round($subtotal - $discount + $tax, 2),
        ];
    }

    /** The booking's own invoice (internal or Normalisée-only); collated invoices are reached through invoices(). */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    /** Every invoice that covers this booking (its own and collated ones), through invoice_booking. Deleted ones excluded. */
    public function invoices(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Invoice::class, 'invoice_booking')->withPivot('amount')->withTimestamps();
    }

    /** The invoice that locks this booking: its own one first, else the latest collated one. */
    public function lockingInvoice(): ?Invoice
    {
        return $this->invoices()->orderByRaw("FIELD(invoices.type, 'collated') ASC")->orderByDesc('invoices.id')->first();
    }

    public function isInvoiced(): bool
    {
        return $this->invoices()->exists();
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function queuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collate_queued_by');
    }

    public function payments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BookingPayment::class)->orderBy('paid_at')->orderBy('id');
    }

    /** What the guest / company owes for this stay: the invoiced amount once invoiced (VAT may be added then), else the booking total. */
    public function amountDue(): float
    {
        $inv = $this->lockingInvoice();

        return round((float) ($inv ? $inv->pivot->amount : $this->total_amount), 2);
    }

    /** Normalisée (DGI) is only done once money has come in: why a number can't be recorded yet, or null. */
    public function normaliseeBlocker(): ?string
    {
        return $this->payments()->exists() ? null : 'Record a payment on this booking first: a stay is sent to Normalisée only after a payment is recorded.';
    }

    public function amountPaid(): float
    {
        return round((float) $this->payments()->sum('amount'), 2);
    }

    public function balance(): float
    {
        return round(max(0, $this->amountDue() - $this->amountPaid()), 2);
    }

    /**
     * Payment status follows the recorded payments: none → Unpaid, some → Partial, all → Paid. Refunded is set by
     * hand and stays. Bookings that never had a payment recorded keep the status that was set before payments existed.
     */
    public function refreshPaymentStatus(): void
    {
        if ($this->payment_status === 'refunded' || $this->payments()->withTrashed()->doesntExist()) {
            return;
        }
        $paid = $this->amountPaid();
        $status = $paid <= 0 ? 'pending' : ($paid + 0.009 >= $this->amountDue() ? 'paid' : 'partial');
        $this->forceFill([
            'payment_status' => $status,
            'payment_method' => $this->payments()->reorder()->latest('paid_at')->latest('id')->value('method'),
        ])->save();
    }

    /**
     * Adds `due_amount` (invoiced amount, else the booking total) and `paid_amount` (payments) columns, the same
     * figures as amountDue() / amountPaid(), for lists and insights without one query per booking.
     */
    public function scopeWithMoney(Builder $q): Builder
    {
        if (!$q->getQuery()->columns) {
            $q->select('bookings.*');
        }

        return $q->selectRaw("COALESCE((SELECT ib.amount FROM invoice_booking ib JOIN invoices i ON i.id = ib.invoice_id
                WHERE ib.booking_id = bookings.id AND i.deleted_at IS NULL ORDER BY i.type = 'collated', i.id DESC LIMIT 1), bookings.total_amount) AS due_amount")
            ->selectRaw('(SELECT COALESCE(SUM(p.amount), 0) FROM booking_payments p WHERE p.booking_id = bookings.id AND p.deleted_at IS NULL) AS paid_amount');
    }

    /** Invoice actions the booking's company allows: [individual invoice / Normalisée allowed, collation queue allowed]. */
    public function invoiceModes(): array
    {
        $type = $this->company?->invoice_type ?? 'individual';

        return [$type !== 'collate', $type !== 'individual'];
    }

    /** Reasons offered when marking a no-show (Settings → Bookings). */
    public static function noShowReasons(): array
    {
        $list = json_decode((string) Setting::get('no_show_reasons', '[]'), true);
        return array_values(array_filter(array_map('trim', is_array($list) ? $list : []), 'strlen'));
    }

    /**
     * "Other" (a typed reason) on the no-show dialog: super admins only. Staff must pick one of the reasons
     * from Settings → Bookings; only when no reason is set up at all do they get "Other" so they aren't stuck.
     */
    public static function allowsOtherNoShowReason(?User $user = null): bool
    {
        $user ??= auth()->user();

        return (bool) $user?->isSuperAdmin() || !self::noShowReasons();
    }

    public function noShowUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'no_show_by');
    }

    public function assertNotInvoiced(): void
    {
        if ($inv = $this->lockingInvoice()) {
            $label = $inv->displayNumber();
            throw \Illuminate\Validation\ValidationException::withMessages([
                'invoice' => "Booking {$this->booking_reference} is locked by invoice {$label}. Delete the invoice first to change anything.",
            ]);
        }
    }

    /** The database removes a booking's payments with it, so it is not deleted while any is recorded. */
    public function assertNoPayments(): void
    {
        if ($this->payments()->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'payments' => "Booking {$this->booking_reference} has " . Setting::get('currency_symbol', '$') . ' ' . number_format($this->amountPaid(), 2)
                    . ' in payments recorded, so it cannot be deleted. Remove the payments first, or cancel the booking instead.',
            ]);
        }
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    /** Emails sent to the guest from the booking page, newest first. */
    public function emails(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BookingEmail::class)->latest('id');
    }

    /** Public "rate your stay" page. $via tags where the guest came from (email, qr, desk). */
    public function reviewUrl(?string $via = null): string
    {
        if (!$this->review_token) {
            $this->forceFill(['review_token' => Str::random(40)])->save();
        }
        return route('review.show', array_filter(['token' => $this->review_token, 'via' => $via]));
    }

    public function isComplete(): bool
    {
        return $this->status === 'checked_out';
    }

    /** Attributes that make the stay tax exempt: tax removed from the total (kept in tax_amount_prev so it can be restored). */
    public function exempted(): array
    {
        $rate = (float) Setting::get('tax_rate', 10);
        // A room price that already contains the tax (nothing added on top) has it taken out for an exempt stay.
        $inclusive = (float) $this->tax_amount <= 0 && $rate > 0 && (bool) ($this->room->price_includes_vat ?? false);
        $net = $inclusive ? round((float) $this->subtotal / (1 + $rate / 100), 2) : (float) $this->subtotal;

        return [
            'tax_exempt'      => true,
            'tax_amount_prev' => (float) $this->tax_amount > 0 ? (float) $this->tax_amount : $this->tax_amount_prev,
            'tax_amount'      => 0,
            'total_amount'    => round($net - (float) $this->discount_amount, 2),
        ];
    }

    /** Attributes that switch the exemption off again, restoring the tax that was removed. */
    public function unexempted(): array
    {
        $tax = (float) $this->tax_amount_prev;

        return [
            'tax_exempt'      => false,
            'tax_amount_prev' => null,
            'tax_amount'      => $tax,
            'total_amount'    => round((float) $this->subtotal - (float) $this->discount_amount + $tax, 2),
        ];
    }

    /**
     * Why this stay can't be marked tax exempt, or null: only companies are exempt, so it must be billed to a company
     * whose details are complete and whose exemption certificate is uploaded (a stay from an exempt lead uses the lead's).
     */
    public function exemptionBlocker(): ?string
    {
        if ($this->company_id && ($company = Company::find($this->company_id))) {
            return $company->taxExemptionBlocker();
        }
        if (($lead = $this->sourceLead()) && $lead->tax_exempt) {
            return $lead->taxDocumentBlocker();
        }

        return 'Choose the company this stay is billed to first: only companies can be tax exempt.';
    }

    /**
     * A tax-exempt booking (marked exempt, or made from an exempt lead), however many people it has: the exemption holds
     * only when the company pays, so whoever invoices it must confirm that payment is made through company billing.
     */
    public function needsExemptionConsent(): bool
    {
        return (bool) $this->tax_exempt || (bool) $this->sourceLead()?->tax_exempt;
    }

    /** An exempt stay whose exemption papers have gone missing (e.g. the certificate was cancelled): can't be invoiced or paid. */
    public function exemptionProblem(): ?string
    {
        return $this->tax_exempt ? $this->exemptionBlocker() : null;
    }

    /** The lead this booking was made from (on winning it), or the website enquiry it is linked to. */
    public function sourceLead(): ?Lead
    {
        return ($this->lead_id ? Lead::find($this->lead_id) : null) ?? Lead::where('booking_id', $this->id)->first();
    }

    /** Leads this stay belongs to: linked directly, or the same guest / email. */
    public function relatedLeads(): Builder
    {
        return Lead::query()->where(function ($q) {
            $q->where('booking_id', $this->id);
            if ($this->lead_id) {
                $q->orWhere('id', $this->lead_id);
            }
            if ($this->guest_id) {
                $q->orWhere('guest_id', $this->guest_id);
            }
            if ($this->guest_email) {
                $q->orWhere('email', $this->guest_email);
            }
        });
    }

    /** Write the same timeline entry on every related lead. */
    public function logToLeads(string $type, string $body, array $meta = []): void
    {
        try {
            $this->relatedLeads()->get()->each(fn (Lead $lead) => $lead->log($type, $body, $meta + ['booking_id' => $this->id]));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function getGuestNameAttribute(): string
    {
        return "{$this->guest_first_name} {$this->guest_last_name}";
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match($this->status) {
            'pending' => 'badge-warning',
            'confirmed' => 'badge-info',
            'checked_in' => 'badge-success',
            'checked_out' => 'badge-secondary',
            'cancelled' => 'badge-danger',
            'no_show' => 'badge-dark',
            default => 'badge-light',
        };
    }

    /**
     * Bookings in which someone holds a room for any night between the two dates (a check-out day is free again).
     * $roomIds limits it to those rooms (a person's room, not the booking's summary room).
     */
    public function scopeOverlapping(Builder $query, $checkIn, $checkOut, $roomIds = null): Builder
    {
        return $query->whereIn('status', ['pending', 'confirmed', 'checked_in'])
            ->whereHas('people', fn ($p) => $p->whereDate('check_in', '<', $checkOut)->whereDate('check_out', '>', $checkIn)
                ->when($roomIds !== null, fn ($p) => $p->whereIn('room_id', (array) $roomIds)));
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', ['confirmed', 'checked_in']);
    }

    public function scopeToday(Builder $query): Builder
    {
        return $query->whereDate('check_in', today());
    }

    public function scopeCheckingOut(Builder $query): Builder
    {
        return $query->whereDate('check_out', today());
    }
}
