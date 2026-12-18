<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LeadActivity extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    public const TYPES = [
        'note'     => ['label' => 'Note',          'icon' => 'bi-sticky'],
        'call'     => ['label' => 'Phone Call',    'icon' => 'bi-telephone'],
        'email'    => ['label' => 'Email',         'icon' => 'bi-envelope'],
        'meeting'  => ['label' => 'Meeting / Visit','icon' => 'bi-people'],
        'whatsapp' => ['label' => 'WhatsApp / SMS','icon' => 'bi-chat-dots'],
        'status'   => ['label' => 'Stage Change',  'icon' => 'bi-arrow-right-circle'],
        'proforma' => ['label' => 'Proforma',      'icon' => 'bi-receipt'],
        'proposal' => ['label' => 'Proposal',      'icon' => 'bi-send-check'],
        'payment'  => ['label' => 'Payment',       'icon' => 'bi-cash-coin'],
        'change'   => ['label' => 'Updated',       'icon' => 'bi-pencil-square'],
        'stay'     => ['label' => 'Stay',          'icon' => 'bi-door-closed'],
        'review'   => ['label' => 'Guest Review',  'icon' => 'bi-star-fill'],
        'system'   => ['label' => 'System',        'icon' => 'bi-info-circle'],
    ];

    /** Types a staff member can log manually. */
    public const LOGGABLE = ['note', 'call', 'email', 'meeting', 'whatsapp'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(LeadActivityFile::class)->orderBy('id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getIconAttribute(): string
    {
        return self::TYPES[$this->type]['icon'] ?? 'bi-dot';
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type]['label'] ?? ucfirst($this->type);
    }
}
