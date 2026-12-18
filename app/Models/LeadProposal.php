<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stage 2 of the client lifecycle, "Service proposal submitted": one time a commercial proposal was handed to the client, either
 * by email (recipients with their job titles, status Sent / Opened / Awaiting feedback) or physically (courier, receiver, signed proof
 * of receipt). Shown on the lead page's Proposal tab. An email sent from the lead with a proforma attached records itself here.
 */
class LeadProposal extends Model
{
    protected $guarded = ['id'];

    public const EMAIL = 'email';
    public const PHYSICAL = 'physical';

    /** Where an emailed proposal stands. "Opened" is set by hand: the hotel's mail does not track opens. */
    public const STATUSES = [
        'sent'     => ['label' => 'Sent',              'bg' => '#E0E7FF', 'fg' => '#3730A3'],
        'opened'   => ['label' => 'Opened',            'bg' => '#DCFCE7', 'fg' => '#15803D'],
        'awaiting' => ['label' => 'Awaiting feedback', 'bg' => '#FEF3C7', 'fg' => '#92400E'],
    ];

    /** Services offered with a proposal (tick any, or add your own on the form). */
    public const SERVICES = ['Breakfast', 'Wi-Fi', 'Airport pickup', 'Meeting hall', 'Catering', 'Restaurant', 'Laundry', 'Gym and wellness', 'Parking'];

    /**
     * What a proforma offers, to pre-tick a new proposal: the room categories its room lines name, and the services behind its other lines
     * (halls, food and beverage, services). The staff member can still change every box.
     *
     * @return array{rooms: string[], services: string[]}
     */
    public static function offeredBy(?Proforma $proforma): array
    {
        $rooms = [];
        $services = [];
        $types = RoomType::query()->where('is_active', true)->orderBy('name')->pluck('name');
        foreach ($proforma?->items ?? [] as $line) {
            $cat = $line['category'] ?? '';
            $desc = trim((string) ($line['description'] ?? ''));
            if ($cat === 'room') {
                foreach ($types as $t) {
                    if (stripos($desc, $t) !== false) {
                        $rooms[] = $t;
                    }
                }
            } elseif ($cat === 'hall') {
                $services[] = 'Meeting hall';
            } elseif ($cat === 'food') {
                $services[] = 'Catering';
            } elseif ($desc !== '') {
                $services[] = mb_substr($desc, 0, 80);
            }
        }

        return ['rooms' => array_values(array_unique($rooms)), 'services' => array_values(array_unique($services))];
    }

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'status_at'   => 'datetime',
            'valid_until' => 'date',
            'rooms'       => 'array',
            'services'    => 'array',
            'recipients'  => 'array',
        ];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function proforma(): BelongsTo
    {
        return $this->belongsTo(Proforma::class);
    }

    public function rateType(): BelongsTo
    {
        return $this->belongsTo(RateType::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function email(): BelongsTo
    {
        return $this->belongsTo(LeadEmail::class, 'lead_email_id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(LeadProposalFile::class)->orderBy('id');
    }

    public function isEmail(): bool
    {
        return $this->channel === self::EMAIL;
    }

    public function isPhysical(): bool
    {
        return $this->channel === self::PHYSICAL;
    }

    /** The files attached to an email proposal. */
    public function attachments()
    {
        return $this->files->where('kind', 'attachment')->values();
    }

    /** The signed acknowledgement of a physical delivery. */
    public function proof(): ?LeadProposalFile
    {
        return $this->files->firstWhere('kind', 'proof');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status]['label'] ?? ucfirst((string) $this->status);
    }

    /** Names of the people an email proposal went to ("Sita Gurung, Paul Mbuyi"). */
    public function recipientNames(): string
    {
        return collect($this->recipients ?? [])->map(fn ($r) => $r['name'] ?: $r['email'])->filter()->join(', ');
    }
}
