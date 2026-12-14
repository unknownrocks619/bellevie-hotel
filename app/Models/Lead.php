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
            'spam_at'                => 'datetime',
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
        'won'         => ['label' => 'Confirmed',   'color' => '#198754', 'probability' => 100],
        'lost'        => ['label' => 'Lost',              'color' => '#dc3545', 'probability' => 0],
    ];

    public const OPEN_STATUSES = ['new', 'contacted', 'quoted', 'negotiation'];

    /** Soft stage pill colours used by the admin lead screens (tint background + strong text). */
    public const STAGE_STYLES = [
        'new'         => ['bg' => '#EFF4FF', 'fg' => '#2563EB'],
        'contacted'   => ['bg' => '#F4EFFE', 'fg' => '#7C3AED'],
        'quoted'      => ['bg' => '#FBF6E6', 'fg' => '#8A6D12'],
        'negotiation' => ['bg' => '#FEF5E7', 'fg' => '#B45309'],
        'won'         => ['bg' => '#ECFDF3', 'fg' => '#15803D'],
        'lost'        => ['bg' => '#F3F4F6', 'fg' => '#4B5563'],
    ];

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
        'ingo'         => 'INGO',
        'un_agency'    => 'UN Agency',
        'corporate'    => 'Corporate',
        'embassy'      => 'Embassy',
        'diplomatic'   => 'Diplomatic',
        'travel_agent' => 'Travel Agent',
        'tour_operator'=> 'Tour Operator',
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

    /** Invoices issued straight from the lead (won, no booking), newest first; deleted ones are soft deleted. */
    /** Documents (contracts, agreements) linked to this lead. */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class)->latest();
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->latest('id');
    }

    /**
     * Active invoices of this lead: its own (issued from the proforma) and those of its bookings.
     * While there is one, the lead's stage is locked (Lead::isInvoiced, LeadController::changeStatus).
     */
    public function invoiceNumbers(): \Illuminate\Support\Collection
    {
        // INV number, or "Normalisée …" for a record that only has the official number.
        return Invoice::where(fn ($q) => $q->where('lead_id', $this->id)
                ->orWhereIn('booking_id', $this->activeBookings()->select('id')))
            ->orderBy('id')->get(['id', 'number', 'normalisee_number'])->map(fn (Invoice $i) => $i->displayNumber());
    }

    public function isInvoiced(): bool
    {
        return $this->invoiceNumbers()->isNotEmpty();
    }

    /**
     * Stages an invoiced lead may still move to: Confirmed or Lost while it is open, nothing once it is closed.
     * (A lead without an invoice can move anywhere.)
     */
    public function invoicedStatusChoices(): array
    {
        return in_array($this->status, ['won', 'lost'], true) ? [] : ['won', 'lost'];
    }

    /** Which of these lead ids are invoiced (lists and the board, in one query). */
    public static function invoicedIds(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $direct = Invoice::whereIn('lead_id', $ids)->pluck('lead_id');
        $viaBooking = Booking::whereIn('lead_id', $ids)->whereNotIn('status', ['cancelled', 'no_show'])
            ->whereHas('invoice')->pluck('lead_id');
        $viaLink = static::whereIn('id', $ids)->whereNotNull('booking_id')
            ->whereHas('booking', fn ($q) => $q->whereNotIn('status', ['cancelled', 'no_show'])->whereHas('invoice'))->pluck('id');

        return $direct->merge($viaBooking)->merge($viaLink)->unique()->values()->all();
    }

    /**
     * Why an invoice can't be issued from this lead right now (null = it can): it must not be lost, have no
     * booking (bookings are invoiced from the booking page), have a proforma and no active invoice.
     * It doesn't have to be confirmed yet: an invoiced open lead can then only be marked Confirmed or Lost.
     */
    public function invoiceBlocker(): ?string
    {
        return match (true) {
            $this->status === 'lost'                 => 'This lead is lost. Reopen it to issue an invoice.',
            $this->activeBookings()->exists()        => 'This lead has a booking: issue the invoice from the booking after check-out.',
            !$this->proformas()->exists()            => 'Issue a proforma first: the invoice is built from the latest proforma.',
            !$this->taxDocumentReady()               => $this->taxDocumentBlocker(),
            $this->invoices()->where('type', '!=', 'normalisee')->exists() => 'This lead already has an invoice. Delete it to issue a new one.',
            default                                  => null,
        };
    }

    /**
     * The tax exemption document: one uploaded on this lead (category "Tax exemption", with its PDF), or else the certificate
     * of the exempt company named in the lead's organization (matched by name or legal name, ignoring case).
     */
    public function taxDocument(): ?Document
    {
        return $this->documents()->reorder()->whereRaw('LOWER(category) = ?', [mb_strtolower(Document::TAX_CATEGORY)])
            ->whereNotNull('current_version_id')->where('status', '!=', 'cancelled')->latest('id')->first()
            ?? $this->exemptCompany()?->taxDocument();
    }

    /** The company in the Companies list that this lead's organization is, when it is exempt with its certificate in order. */
    public function exemptCompany(): ?Company
    {
        $org = mb_strtolower(trim((string) $this->organization));
        if ($org === '') {
            return null;
        }

        return Company::query()->where('is_active', true)->where('tax_exempt', true)
            ->where(fn ($q) => $q->whereRaw('LOWER(name) = ?', [$org])->orWhereRaw('LOWER(legal_name) = ?', [$org]))
            ->get()->first(fn (Company $c) => $c->taxExemptionReady());
    }

    /** What a tax-exempt lead must have filled in: only companies are exempt, so the organization (its tax number is optional). */
    public function taxDetailsMissing(): array
    {
        return array_values(array_filter([
            trim((string) $this->organization) === '' ? 'organization name' : null, // the tax number is optional for now
        ]));
    }

    /** True when the lead needs no exemption, or has the organization details filled in and the document uploaded. */
    public function taxDocumentReady(): bool
    {
        return !$this->tax_exempt || (!$this->taxDetailsMissing() && $this->taxDocument() !== null);
    }

    /**
     * Why a tax-exempt lead can't go on (quote, win, book, invoice, Normalisée number, payments) until its exemption
     * document is uploaded in the Documents tab, or null.
     */
    public function taxDocumentBlocker(): ?string
    {
        if ($this->taxDocumentReady()) {
            return null;
        }
        $vat = Setting::vatLabel();
        if ($missing = $this->taxDetailsMissing()) {
            return "This lead is {$vat} exempt: fill in the " . implode(' and ', $missing) . ' first (only companies can be exempt, not individuals), then upload the exemption document.';
        }

        return "This lead is {$vat} exempt: upload the exemption document first (Documents tab, category \"" . Document::TAX_CATEGORY . '", with its PDF).';
    }

    /** What an invoice keeps of the lead (and the proforma it came from) as it was when issued. */
    public function invoiceSnapshot(Proforma $proforma): array
    {
        return [
            'reference'    => $this->reference,
            'organization' => $this->organization,
            'contact_name' => $this->contact_name,
            'position'     => $this->position,
            'address'      => $this->address,
            'email'        => $this->email,
            'phone'        => $this->phone,
            'tax_exempt_document' => $this->tax_exempt_document,
            'tax_number' => $this->tax_number,
            'proforma'     => $proforma->number,
        ];
    }

    /** The lead's Normalisée-only record (official number, no invoice of ours yet); Generate invoice turns it into our invoice. */
    public function normaliseeRecord(): ?Invoice
    {
        return $this->invoices()->where('type', 'normalisee')->first();
    }

    // ── Payments (a lead that has no booking is paid against its proforma, then its invoice) ──────

    public function payments(): HasMany
    {
        return $this->hasMany(BookingPayment::class)->orderBy('paid_at')->orderBy('id');
    }

    /** Why payments can't be recorded now, or null. Leads with a booking are paid on the booking. */
    public function paymentBlocker(): ?string
    {
        return match (true) {
            $this->status === 'lost'                 => 'This lead is lost. Reopen it to record a payment.',
            $this->activeBookings()->exists()        => 'This lead has a booking: payments are recorded on the booking.',
            !$this->proformas()->exists()            => 'Issue a proforma first: payments are recorded against it.',
            !$this->taxDocumentReady()               => $this->taxDocumentBlocker(),
            default                                  => null,
        };
    }

    /** What the client owes: the invoice once there is one, else the latest proforma. */
    public function amountDue(): float
    {
        $invoice = $this->invoices()->first();
        $total = $invoice ? $invoice->total : $this->proformas()->reorder()->latest('id')->value('total');

        return round((float) $total, 2);
    }

    /**
     * A tax-exempt lead (or one whose latest proforma is exempt): the exemption holds only when the company pays, so whoever
     * invoices it, or sends it to Normalisée, must confirm that payment is made through company billing.
     */
    public function needsExemptionConsent(): bool
    {
        return (bool) $this->tax_exempt || (bool) $this->proformas()->reorder()->latest('id')->value('tax_exempt');
    }

    /** Normalisée (DGI) is only done once money has come in: why a number can't be recorded yet, or null. */
    public function normaliseeBlocker(): ?string
    {
        return $this->payments()->exists() ? null : 'Record a payment on this lead first: it is sent to Normalisée only after a payment is recorded.';
    }

    public function amountPaid(): float
    {
        return round((float) $this->payments()->sum('amount'), 2);
    }

    public function balance(): float
    {
        return round(max(0, $this->amountDue() - $this->amountPaid()), 2);
    }

    // ── Requirement versions ────────────────────────────────────
    // The items on a lead are its current requirement version. Issuing a proforma locks that version;
    // to change anything afterwards the user starts a new version (a copy of the last one), so every
    // proforma keeps the exact requirements it was made from.

    /** The lock applies to staff; a super admin can still edit the lines and issue another proforma. */
    public function requirementsLockedFor(?User $user): bool
    {
        return !$user?->isSuperAdmin() && $this->requirementsLocked();
    }

    /** Proformas issued from the current requirement version. */
    public function currentProformas(): \Illuminate\Support\Collection
    {
        return $this->proformas->where('requirement_version', $this->requirement_version)->values();
    }

    /** Locked once a proforma exists for the current version (deleting it unlocks again). */
    public function requirementsLocked(): bool
    {
        return $this->relationLoaded('proformas')
            ? $this->currentProformas()->isNotEmpty()
            : $this->proformas()->where('requirement_version', $this->requirement_version)->exists();
    }

    /**
     * Earlier versions, newest first: version number, the lines (from its first proforma's snapshot),
     * its proformas and when it was quoted.
     */
    public function requirementHistory(): \Illuminate\Support\Collection
    {
        return $this->proformas
            ->where('requirement_version', '<', $this->requirement_version)
            ->groupBy('requirement_version')
            ->map(function ($pfs, $v) {
                $first = $pfs->sortBy('id')->first();
                return (object) [
                    'version'   => (int) $v,
                    'items'     => collect($first->items ?? []),
                    'proformas' => $pfs->sortByDesc('id')->values(),
                    'quoted_at' => $first->created_at,
                ];
            })
            ->sortByDesc('version')
            ->values();
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** Staff member who entered the lead in the admin (null for website / system leads). */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** Enquiry types that are about staying: dates are asked for, and winning can create bookings. */
    public const ROOM_ENQUIRIES = ['rooms', 'rooms_conference'];

    public function needsRoomBooking(): bool
    {
        return in_array($this->enquiry_type, self::ROOM_ENQUIRIES, true)
            || ($this->relationLoaded('items') ? $this->items->contains('category', 'room') : $this->items()->where('category', 'room')->exists());
    }

    /** This lead's bookings that still stand (created on winning it, or the website booking it came from). */
    public function activeBookings(): Builder
    {
        return Booking::query()
            ->where(fn ($q) => $q->where('lead_id', $this->id)->when($this->booking_id, fn ($q, $id) => $q->orWhere('id', $id)))
            ->whereNotIn('status', ['cancelled', 'no_show']);
    }

    public function createdBookings(): HasMany
    {
        return $this->hasMany(Booking::class)->whereNotIn('status', ['cancelled', 'no_show']);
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
        return $q->open()->whereNull('leads.spam_at')->where(function ($q) {
            $q->where('next_follow_up_at', '<=', now())
              ->orWhereDate('expected_decision_date', '<', today());
        });
    }

    /**
     * Leads a user may see: everything with the "See all leads" permission (and super admins),
     * otherwise only the leads assigned to them plus unassigned ones they can pick up.
     */
    public function scopeVisibleTo(Builder $q, ?User $user, bool $withSpam = false): Builder
    {
        // Spam is filed apart: it never shows in lists, counts, reports or reminders unless asked for.
        if (!$withSpam) {
            $q->whereNull('leads.spam_at');
        }
        if (!$user || $user->hasPermission('leads', 'view_all')) {
            return $q;
        }
        return $q->where(fn ($q) => $q->where('leads.assigned_to', $user->id)->orWhereNull('leads.assigned_to'));
    }

    public function scopeSpam(Builder $q): Builder
    {
        return $q->whereNotNull('leads.spam_at');
    }

    // ── Spam ────────────────────────────────────────────────────
    public function isSpam(): bool
    {
        return $this->spam_at !== null;
    }

    /** Why this lead can't be filed as spam (it is real work: confirmed, quoted, booked, invoiced, paid), or null. */
    public function spamBlocker(): ?string
    {
        if ($this->isSpam()) {
            return null;
        }
        if ($this->status === 'won' || $this->booking_id || $this->activeBookings()->exists()) {
            return 'A lead that was confirmed or has a booking is not spam.';
        }
        if ($this->proformas()->exists() || $this->payments()->exists() || $this->invoices()->exists()) {
            return 'A lead with a proforma, invoice or payment is not spam.';
        }
        return null;
    }

    /** File the lead as spam. $by = the staff member, null when detected automatically. */
    public function markSpam(string $reason, ?int $by = null): void
    {
        $this->forceFill(['spam_at' => now(), 'spam_reason' => mb_substr($reason, 0, 500), 'spam_by' => $by])->save();
    }

    public function restoreFromSpam(): void
    {
        $this->forceFill(['spam_at' => null, 'spam_reason' => null, 'spam_by' => null])->save();
    }

    // ── Helpers ─────────────────────────────────────────────────
    public function isVisibleTo(?User $user): bool
    {
        return !$user || $user->hasPermission('leads', 'view_all') || !$this->assigned_to || (int) $this->assigned_to === (int) $user->id;
    }

    /** Unassigned leads can be picked up by anyone who can see them, whatever their permissions. */
    public function canBeClaimedBy(?User $user): bool
    {
        return $user && !$this->assigned_to;
    }

    /** Owners a user may pick in the lead forms: anyone with "Assign to staff", otherwise just themselves (unassigned / new leads) or the current owner (locked). */
    public function ownerChoicesFor(?User $user, \Illuminate\Support\Collection $users): \Illuminate\Support\Collection
    {
        if (!$user || $user->hasPermission('leads', 'assign')) {
            return $users;
        }
        return $users->where('id', $this->assigned_to ?: $user->id)->values();
    }

    /** True when the owner field is locked for this user (assigned to someone and no "Assign to staff"). */
    public function ownerLockedFor(?User $user): bool
    {
        return $user && !$user->hasPermission('leads', 'assign') && $this->assigned_to;
    }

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

    /** What the "Confirmed" pop-up needs: the rooms that become bookings and whether the lead's dates are still needed. */
    public function wonDates(): array
    {
        $rooms = $this->items->where('category', 'room');

        return [
            'checkIn'    => $this->check_in?->toDateString(),
            'checkOut'   => $this->check_out?->toDateString(),
            // dates = null: the room uses the lead's dates.
            'rooms'      => $rooms->map(fn (LeadItem $i) => [
                'name'  => $i->description,
                'qty'   => max(1, (int) ceil((float) $i->quantity)),
                'dates' => $i->hasOwnStay() ? LeadItem::stayText($i->check_in, $i->check_out) : null,
            ])->values()->all(),
        ];
    }

    public function getNightsAttribute(): ?int
    {
        return $this->check_in && $this->check_out ? (int) $this->check_in->diffInDays($this->check_out) : null;
    }

    /** Pipeline stages a lead moves through, in order (Lost is an exit, not a step). */
    public const PIPELINE = ['new', 'contacted', 'quoted', 'negotiation', 'won'];

    /**
     * How far the lead is through the pipeline (4 working steps, then the won outcome = 100%).
     * Lost leads keep the step they reached (from the timeline when loaded), flagged as lost.
     */
    public function getProgressAttribute(): array
    {
        $of = count(self::PIPELINE);
        $lost = $this->status === 'lost';
        $stage = $lost ? $this->lostAtStage() : $this->status;
        $step = $stage ? (array_search($stage, self::PIPELINE, true) ?: 0) + 1 : ($lost ? 0 : $of);
        return [
            'step'  => $step,
            'of'    => $of,
            'pct'   => (int) round($step / $of * 100),
            'lost'  => $lost,
            'won'   => $this->status === 'won',
            // Confirmed is the outcome, not a step: open leads count the 4 working steps.
            'label' => $lost ? ($stage ? 'Lost at ' . self::STATUSES[$stage]['label'] : 'Lost')
                : ($this->status === 'won' ? 'Confirmed' : 'Step ' . $step . ' of ' . ($of - 1) . ' · outcome open'),
        ];
    }

    /** Stage the lead was at when it was marked lost (only if the timeline is already loaded, to avoid a query per row). */
    private function lostAtStage(): ?string
    {
        if (!$this->relationLoaded('activities')) {
            return null;
        }
        $labels = array_flip(array_map(fn ($s) => $s['label'], self::STATUSES));
        $entry = $this->activities->where('type', 'status')->filter(fn ($a) => ($a->meta['to'] ?? null) === 'lost')->sortByDesc('id')->first();
        $from = $entry ? trim(\Illuminate\Support\Str::before((string) $entry->body, '→')) : null;
        return $from && isset($labels[$from]) && $labels[$from] !== 'lost' ? $labels[$from] : null;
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

    /** Bookings for this lead: linked directly, or the same guest / email. */
    public function relatedBookings()
    {
        return Booking::query()->where(function ($q) {
            $q->where('lead_id', $this->id);
            if ($this->booking_id) {
                $q->orWhere('id', $this->booking_id);
            }
            if ($this->guest_id) {
                $q->orWhere('guest_id', $this->guest_id);
            }
            if ($this->email) {
                $q->orWhere('guest_email', $this->email);
            }
        });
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
