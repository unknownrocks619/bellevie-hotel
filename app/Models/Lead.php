<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use SoftDeletes;

    protected $guarded = ['id', 'reference'];

    protected function casts(): array
    {
        return [
            'check_in'               => 'date',
            'check_out'              => 'date',
            'conference_start_date'  => 'date',
            'expected_decision_date' => 'date',
            'next_follow_up_at'      => 'datetime',
            'last_contacted_at'      => 'datetime',
            'closed_at'              => 'datetime',
            'reminder_sent_at'       => 'datetime',
            'needs_conference'       => 'boolean',
            'tax_exempt'             => 'boolean',
            'tax_document_received'  => 'boolean',
            'estimated_value'        => 'decimal:2',
        ];
    }

    /** Pipeline stages, in order. `probability` drives the weighted pipeline value. */
    public const STATUSES = [
        'new'         => ['label' => 'New',               'color' => '#6c757d', 'probability' => 10],
        'contacted'   => ['label' => 'Contacted',         'color' => '#0dcaf0', 'probability' => 25],
        'quoted'      => ['label' => 'Proforma Sent',     'color' => '#6f42c1', 'probability' => 50],
        'negotiation' => ['label' => 'Negotiation',       'color' => '#fd7e14', 'probability' => 75],
        'won'         => ['label' => 'Won / Confirmed',   'color' => '#198754', 'probability' => 100],
        'lost'        => ['label' => 'Lost',              'color' => '#dc3545', 'probability' => 0],
    ];

    public const OPEN_STATUSES = ['new', 'contacted', 'quoted', 'negotiation'];

    public const SOURCES = [
        'walk_in'         => 'Walk-in',
        'phone'           => 'Phone Call',
        'email'           => 'Email',
        'whatsapp'        => 'WhatsApp / Viber',
        'website_contact' => 'Website – Contact Form',
        'website_conference' => 'Website – Conference Form',
        'website_booking' => 'Website – Booking',
        'referral'        => 'Referral',
        'travel_agent'    => 'Travel Agent',
        'ota'             => 'OTA (Booking.com, Agoda…)',
        'social'          => 'Social Media',
        'repeat'          => 'Repeat Client',
        'other'           => 'Other',
    ];

    public const ENQUIRY_TYPES = [
        'rooms'            => 'Rooms only',
        'conference'       => 'Conference / Meeting only',
        'rooms_conference' => 'Rooms + Conference',
        'event'            => 'Event / Banquet',
        'restaurant'       => 'Restaurant / Catering',
        'other'            => 'Other',
    ];

    public const ORGANIZATION_TYPES = [
        'government'   => 'Government / Ministry',
        'ngo'          => 'NGO',
        'ingo'         => 'INGO / UN Agency',
        'corporate'    => 'Corporate',
        'embassy'      => 'Embassy / Diplomatic',
        'travel_agent' => 'Travel Agent / Tour Operator',
        'education'    => 'Education',
        'individual'   => 'Individual',
        'other'        => 'Other',
    ];

    public const SEATING = [
        'theatre'    => 'Theatre',
        'classroom'  => 'Classroom',
        'u_shape'    => 'U-Shape',
        'boardroom'  => 'Boardroom',
        'hollow'     => 'Hollow Square',
        'banquet'    => 'Banquet / Round Tables',
        'cluster'    => 'Cluster / Cabaret',
        'cocktail'   => 'Cocktail / Standing',
    ];

    public const PAYMENT_MODES = [
        'cash'          => 'Cash',
        'bank_transfer' => 'Bank Transfer',
        'cheque'        => 'Cheque',
        'card'          => 'Card',
        'credit'        => 'Credit / Bill to Company',
        'online'        => 'Online Wallet / QR',
        'advance_rest'  => 'Advance + Balance on Checkout',
    ];

    public const PRIORITIES = [
        'hot'  => ['label' => 'Hot',  'color' => '#dc3545'],
        'warm' => ['label' => 'Warm', 'color' => '#fd7e14'],
        'cold' => ['label' => 'Cold', 'color' => '#0dcaf0'],
    ];

    public const LOST_REASONS = [
        'price'       => 'Price too high',
        'availability'=> 'No availability',
        'competitor'  => 'Chose a competitor',
        'cancelled'   => 'Event / trip cancelled',
        'no_response' => 'No response from client',
        'budget'      => 'Budget not approved',
        'other'       => 'Other',
    ];

    protected static function booted(): void
    {
        static::creating(function (Lead $lead) {
            $lead->reference = self::nextReference();
        });
    }

    public static function nextReference(): string
    {
        $prefix = 'LD-' . now()->format('Y') . '-';
        $last = self::withTrashed()->where('reference', 'like', $prefix . '%')->orderByDesc('id')->value('reference');
        $n = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;
        return $prefix . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    // ── Relations ───────────────────────────────────────────────
    public function items(): HasMany
    {
        return $this->hasMany(LeadItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(LeadActivity::class)->latest();
    }

    public function proformas(): HasMany
    {
        return $this->hasMany(Proforma::class)->latest('id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function visitorSession(): BelongsTo
    {
        return $this->belongsTo(VisitorSession::class);
    }

    // ── Scopes ──────────────────────────────────────────────────
    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereIn('status', self::OPEN_STATUSES);
    }

    /** Open leads whose follow-up is due, or whose decision date has passed. */
    public function scopeNeedsAttention(Builder $q): Builder
    {
        return $q->open()->where(function ($q) {
            $q->where('next_follow_up_at', '<=', now())
              ->orWhereDate('expected_decision_date', '<', today());
        });
    }

    // ── Helpers ─────────────────────────────────────────────────
    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status]['label'] ?? ucfirst($this->status);
    }

    public function getStatusColorAttribute(): string
    {
        return self::STATUSES[$this->status]['color'] ?? '#6c757d';
    }

    public function getNightsAttribute(): ?int
    {
        return $this->check_in && $this->check_out ? (int) $this->check_in->diffInDays($this->check_out) : null;
    }

    public function getWeightedValueAttribute(): float
    {
        return (float) $this->estimated_value * (self::STATUSES[$this->status]['probability'] ?? 0) / 100;
    }

    public function getIsFollowUpOverdueAttribute(): bool
    {
        return $this->isOpen() && $this->next_follow_up_at && $this->next_follow_up_at->isPast();
    }

    public function getIsDecisionOverdueAttribute(): bool
    {
        return $this->isOpen() && $this->expected_decision_date && $this->expected_decision_date->lt(today());
    }

    public function recalculateValue(): void
    {
        $this->forceFill(['estimated_value' => $this->items()->sum('amount')])->saveQuietly();
    }

    public function log(string $type, ?string $body = null, array $meta = []): LeadActivity
    {
        return $this->activities()->create([
            'user_id' => auth()->id(),
            'type'    => $type,
            'body'    => $body,
            'meta'    => $meta ?: null,
        ]);
    }
}
