<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvPurchaseOrderLine extends Model
{
    protected $fillable = ['purchase_order_id', 'item_id', 'department_id', 'qty_entered', 'unit', 'unit_name', 'unit_factor', 'qty',
        'unit_price', 'discount_pct', 'tax_rate', 'amount', 'tax_amount', 'received_qty', 'rejected_qty', 'eng_make', 'eng_model', 'eng_warranty_months'];

    protected function casts(): array
    {
        return ['qty_entered' => 'float', 'unit_factor' => 'float', 'qty' => 'float', 'unit_price' => 'float',
            'amount' => 'float', 'discount_pct' => 'float', 'tax_rate' => 'float', 'tax_amount' => 'float', 'received_qty' => 'float', 'rejected_qty' => 'float', 'eng_warranty_months' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(InvPurchaseOrder::class, 'purchase_order_id');
    }

    /** The department (location) the item is bought for; null = kept in the receiving store. */
    public function department(): BelongsTo
    {
        return $this->belongsTo(InvLocation::class, 'department_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InvItem::class, 'item_id');
    }

    /** Quantity × price, before discount and tax. */
    public function grossAmount(): float
    {
        return round($this->qty_entered * $this->unit_price, 2);
    }

    /** What the line costs: after discount, with tax. (`amount` is after discount, before tax.) */
    public function lineTotal(): float
    {
        return round($this->amount + $this->tax_amount, 2);
    }

    /**
     * Price per entered unit that goes into stock: after the discount, without VAT (the hotel
     * claims purchase VAT back), unless setting inventory_vat_in_cost says it can't.
     * Works for both kinds of order: prices before VAT, and prices that include it.
     */
    public function netUnitPrice(): float
    {
        $price = $this->unit_price * (1 - $this->discount_pct / 100);
        $inclusive = (bool) ($this->order?->prices_include_tax);
        $vatInCost = (bool) (float) \App\Models\Setting::get('inventory_vat_in_cost', 0);
        if ($inclusive && !$vatInCost) {
            $price /= 1 + $this->tax_rate / 100;
        } elseif (!$inclusive && $vatInCost) {
            $price *= 1 + $this->tax_rate / 100;
        }
        return round($price, 4);
    }

    /** Base quantity still to come. */
    public function pendingQty(): float
    {
        return max(0, round($this->qty - $this->received_qty - $this->rejected_qty, 3));
    }

    public function lineStatus(): string
    {
        if ($this->pendingQty() <= 0) {
            return 'full';
        }
        return ($this->received_qty + $this->rejected_qty) > 0 ? 'part' : 'none';
    }
}
