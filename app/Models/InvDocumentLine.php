<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvDocumentLine extends Model
{
    protected $fillable = [
        'document_id', 'item_id', 'po_line_id', 'department_id', 'qty_entered', 'unit', 'unit_name', 'unit_factor', 'qty',
        'rejected_qty', 'unit_price', 'unit_cost', 'amount', 'reason', 'note', 'expiry_date', 'empties_returned',
        'system_qty', 'counted_qty', 'variance_qty', 'sold_small', 'sold_large', 'comp_qty', 'full_bottles',
        'open_ml', 'open_weight_g',
    ];

    protected function casts(): array
    {
        $f = 'float';
        return [
            'qty_entered' => $f, 'unit_factor' => $f, 'qty' => $f, 'rejected_qty' => $f, 'unit_price' => $f,
            'unit_cost' => $f, 'amount' => $f, 'expiry_date' => 'date', 'empties_returned' => 'integer',
            'system_qty' => $f, 'counted_qty' => $f, 'variance_qty' => $f, 'sold_small' => $f, 'sold_large' => $f,
            'comp_qty' => $f, 'full_bottles' => $f, 'open_ml' => $f, 'open_weight_g' => $f,
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(InvDocument::class, 'document_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InvItem::class, 'item_id');
    }

    /** The department (location) the goods were bought for, on purchase lines. */
    public function department(): BelongsTo
    {
        return $this->belongsTo(InvLocation::class, 'department_id');
    }

    public function poLine(): BelongsTo
    {
        return $this->belongsTo(InvPurchaseOrderLine::class, 'po_line_id');
    }

    /** Purchase price per base unit (unit_price is per entered unit). */
    public function basePrice(): float
    {
        return $this->unit_factor > 0 ? (float) $this->unit_price / $this->unit_factor : (float) $this->unit_price;
    }
}
