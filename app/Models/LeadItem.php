<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'quantity'   => 'decimal:2',
            'duration'   => 'decimal:2',
            'unit_price' => 'decimal:2',
            'amount'     => 'decimal:2',
        ];
    }

    /** label, quantity unit, duration unit */
    public const CATEGORIES = [
        'room'    => ['label' => 'Room',            'qty' => 'Rooms', 'dur' => 'Nights'],
        'hall'    => ['label' => 'Conference Hall', 'qty' => 'Halls', 'dur' => 'Days'],
        'food'    => ['label' => 'Food & Beverage', 'qty' => 'Pax',   'dur' => 'Days'],
        'service' => ['label' => 'Service / AV',    'qty' => 'Units', 'dur' => 'Days'],
        'other'   => ['label' => 'Other',           'qty' => 'Qty',   'dur' => 'Times'],
    ];

    /** Quick-add presets shown in the lead form (description => category). */
    public const PRESETS = [
        'food' => ['Breakfast', 'Buffet Lunch', 'Buffet Dinner', 'Morning Tea Break', 'Afternoon Tea Break', 'Hi-Tea', 'Cocktail / Mocktail', 'Packed Lunch'],
        'service' => ['Projector & Screen', 'Sound System & Microphones', 'Flip Chart / Whiteboard', 'Stage Backdrop / Banner', 'Airport Transfer', 'Extra Bed', 'Interpreter Booth'],
        'hall' => ['Conference Hall (Full Day)', 'Conference Hall (Half Day)', 'Breakout Room'],
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORIES[$this->category]['label'] ?? ucfirst($this->category);
    }

    /** Short text used in the timeline, e.g. "Deluxe Double ×2 (3 nights @ 5,500)". */
    public function getSummaryAttribute(): string
    {
        $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
        $c = self::CATEGORIES[$this->category] ?? self::CATEGORIES['other'];
        return "{$this->description} ×{$n($this->quantity)} ({$n($this->duration)} " . strtolower($c['dur']) . " @ " . number_format((float) $this->unit_price) . ')';
    }

    public function getQuantityLabelAttribute(): string
    {
        $c = self::CATEGORIES[$this->category] ?? self::CATEGORIES['other'];
        return rtrim(rtrim(number_format((float) $this->quantity, 2), '0'), '.') . ' ' . $c['qty']
            . ' × ' . rtrim(rtrim(number_format((float) $this->duration, 2), '0'), '.') . ' ' . $c['dur'];
    }
}
