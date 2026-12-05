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
            'price_includes_vat' => 'boolean',
            'check_in'   => 'date',
            'check_out'  => 'date',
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

    /** The line as printed on proformas and invoices: room numbers are internal (older documents stored them). */
    public static function printedDescription(array $line): string
    {
        $text = (string) ($line['description'] ?? '');

        return ($line['category'] ?? 'room') === 'room' ? preg_replace('/\s*#[\w\/-]+$/', '', $text) : $text;
    }

    public function hasOwnStay(): bool
    {
        return $this->category === 'room' && $this->check_in && $this->check_out;
    }

    /** [check-in, check-out] of a room line: its own dates, else the lead's. */
    public function stay(Lead $lead): array
    {
        return $this->hasOwnStay() ? [$this->check_in, $this->check_out] : [$lead->check_in, $lead->check_out];
    }

    /** "20 Dec – 25 Dec 2026" from dates or date strings; null unless both are there. */
    public static function stayText($from, $to): ?string
    {
        if (!$from || !$to) {
            return null;
        }
        $from = \Illuminate\Support\Carbon::parse($from);
        $to = \Illuminate\Support\Carbon::parse($to);

        return $from->format($from->year === $to->year ? 'd M' : 'd M Y') . ' – ' . $to->format('d M Y');
    }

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
        $own = $this->hasOwnStay() ? ' [' . self::stayText($this->check_in, $this->check_out) . ']' : '';

        return "{$this->description}{$own} ×{$n($this->quantity)} ({$n($this->duration)} " . strtolower($c['dur']) . " @ " . number_format((float) $this->unit_price) . ')';
    }

    public function getQuantityLabelAttribute(): string
    {
        $c = self::CATEGORIES[$this->category] ?? self::CATEGORIES['other'];
        return rtrim(rtrim(number_format((float) $this->quantity, 2), '0'), '.') . ' ' . $c['qty']
            . ' × ' . rtrim(rtrim(number_format((float) $this->duration, 2), '0'), '.') . ' ' . $c['dur'];
    }
}
