<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Purchase order. Never moves stock itself: goods-received entries (InvDocument type `purchase`
 * with purchase_order_id) do, and posting / reversing them moves the PO between ordered,
 * partial and received.
 */
class InvPurchaseOrder extends Model
{
    /** status => [label, badge style] in workflow order. */
    public const STATUSES = [
        'draft'            => ['Draft',              'background:#F3F4F6;color:#374151'],
        'pending_approval' => ['Awaiting approval',  'background:#FEF2F2;color:#B91C1C'],
        'ordered'          => ['Awaiting supplier',  'background:#FFF7ED;color:#B45309'],
        'partial'          => ['Partially received', 'background:#EFF6FF;color:#1D4ED8'],
        'received'         => ['Received',           'background:#ECFDF5;color:#047857'],
        'closed_short'     => ['Closed short',       'background:#F3F4F6;color:#4B5563'],
        'cancelled'        => ['Cancelled',          'background:#FEF2F2;color:#991B1B'],
    ];

    /** Statuses goods can be received in. */
    public const RECEIVABLE = ['ordered', 'partial'];

    /** Statuses that count as "open" on the list page. */
    public const OPEN = ['draft', 'pending_approval', 'ordered', 'partial'];

    protected $fillable = ['number', 'supplier_id', 'location_id', 'currency', 'exchange_rate', 'prices_include_tax', 'status', 'order_date', 'expected_date', 'notes', 'subtotal', 'discount_total', 'tax_total', 'total',
        'created_by', 'submitted_at', 'approved_by', 'approved_at', 'rejected_note', 'sent_at', 'closed_at', 'closed_note', 'cancelled_at'];

    /**
     * A purchase order is always in its supplier's currency (hotel currency when the supplier has none).
     * While it is a draft, the currency follows the supplier and the rate follows the order date;
     * the rate is only an estimate for the approval limit — received stock is costed at the receipt date's rate.
     */
    protected static function booted(): void
    {
        static::saving(function (InvPurchaseOrder $po) {
            if ($po->exists && $po->status !== 'draft' && $po->currency) {
                return;
            }
            $rates = app(\App\Services\Inventory\ExchangeRates::class);
            $po->currency = strtoupper($po->supplier()->value('currency') ?: $rates->home());
            $po->exchange_rate = $rates->rateOrNull($po->currency, null, $po->order_date ?? now());
        });
    }

    /** Order total in the hotel currency (null while there is no rate for the currency). */
    public function homeTotal(): ?float
    {
        return $this->exchange_rate === null ? null : round($this->total * $this->exchange_rate, 2);
    }

    public function isForeign(): bool
    {
        return $this->currency && $this->currency !== app(\App\Services\Inventory\ExchangeRates::class)->home();
    }

    protected function casts(): array
    {
        return [
            'order_date' => 'date', 'expected_date' => 'date', 'total' => 'float', 'subtotal' => 'float', 'discount_total' => 'float', 'tax_total' => 'float', 'exchange_rate' => 'float', 'prices_include_tax' => 'boolean', 'submitted_at' => 'datetime',
            'approved_at' => 'datetime', 'sent_at' => 'datetime', 'closed_at' => 'datetime', 'cancelled_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvPurchaseOrderLine::class, 'purchase_order_id')->orderBy('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(InvDocument::class, 'purchase_order_id')->orderBy('id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(InvSupplier::class, 'supplier_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(InvLocation::class, 'location_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereIn('status', self::OPEN);
    }

    public static function nextNumber(): string
    {
        return InvDocument::numberFor('PO', static::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status][0] ?? ucfirst($this->status);
    }

    public function getStatusStyleAttribute(): string
    {
        return self::STATUSES[$this->status][1] ?? '';
    }

    /**
     * Editable until goods start arriving: a draft, an order waiting for approval, or an approved order
     * with nothing received yet. Saving an order that isn't a draft puts it back to draft (reopen()),
     * so it is submitted, and approved if over the limit, again.
     */
    public function isEditable(): bool
    {
        if (in_array($this->status, ['draft', 'pending_approval'], true)) {
            return true;
        }
        return $this->status === 'ordered'
            && !$this->lines()->where(fn ($q) => $q->where('received_qty', '>', 0)->orWhere('rejected_qty', '>', 0))->exists();
    }

    /**
     * What actually happened to the order, in order, for the timeline on the order page:
     * [label, sub, state (done | now | next), icon]. Only events that took place are listed
     * (no approval step when none was needed, one event per delivery with its share of the order,
     * no "partially received" for an order that arrived in one go), then the next thing to happen.
     */
    public function timeline(): array
    {
        $day = fn ($d) => $d ? $d->format('j M') : '';
        $events = [];
        $add = function (string $label, string $sub, string $state, string $icon) use (&$events) {
            $events[] = compact('label', 'sub', 'state', 'icon');
        };

        $add('Created', trim($day($this->created_at) . ($this->creator ? ' · ' . $this->creator->name : '')), 'done', 'bi-pencil-square');

        $needsApproval = $this->status === 'pending_approval' || (($this->homeTotal() ?? $this->total) > self::approvalLimit() && $this->submitted_at);
        if ($this->submitted_at) {
            if ($needsApproval) {
                $add('Submitted', $day($this->submitted_at) . ' · over ' . \App\Services\Inventory\ExchangeRates::symbol() . number_format(self::approvalLimit()), 'done', 'bi-send');
                if ($this->approved_at) {
                    $add('Approved', trim($day($this->approved_at) . ($this->approver ? ' · ' . $this->approver->name : '')), 'done', 'bi-check2-circle');
                }
            } else {
                $add('Ordered', $day($this->submitted_at) . ' · within the approval limit', 'done', 'bi-send');
            }
        }
        if ($this->sent_at) {
            $add('Sent to supplier', $day($this->sent_at), 'done', 'bi-envelope');
        }

        $lines = $this->relationLoaded('lines') ? $this->lines : $this->lines()->get();
        $orderValue = $lines->sum('amount');
        $n = 0;
        foreach ($this->receipts->where('type', 'purchase')->whereIn('status', ['posted', 'reversed']) as $grn) {
            $n++;
            $share = 0;
            if ($orderValue > 0) {
                foreach ($grn->lines as $gl) {
                    $pl = $lines->firstWhere('id', $gl->po_line_id);
                    if ($pl && $pl->qty > 0) {
                        $share += $gl->qty / $pl->qty * $pl->amount;
                    }
                }
                $share = (int) round($share / $orderValue * 100);
            }
            $sub = $grn->number . ' · ' . $day($grn->doc_date) . ' · ' . $share . '% of the order'
                . ($grn->lines->sum('rejected_qty') > 0 ? ' · some rejected' : '')
                . ($grn->status === 'reversed' ? ' · reversed' : '');
            $add('Delivery ' . $n, $sub, 'done', $grn->status === 'reversed' ? 'bi-arrow-counterclockwise' : 'bi-box-seam');
        }

        $pct = $this->receivedPercent();
        match ($this->status) {
            'draft' => $add('Submit the order', $this->rejected_note ? 'sent back: ' . \Illuminate\Support\Str::limit($this->rejected_note, 40) : 'still a draft', 'next', 'bi-send'),
            'pending_approval' => $add('Waiting for approval', 'over ' . \App\Services\Inventory\ExchangeRates::symbol() . number_format(self::approvalLimit()), 'now', 'bi-hourglass-split'),
            'ordered' => $add('Goods arrive', $this->expected_date ? 'expected ' . $day($this->expected_date) : '', 'next', 'bi-truck'),
            'partial' => $add('Rest of the goods', (100 - $pct) . '% still to come', 'next', 'bi-truck'),
            'received' => $add('Received in full', $day($this->receipts->where('status', 'posted')->max('doc_date')), 'now', 'bi-check-circle-fill'),
            'closed_short' => $add('Closed short', $day($this->closed_at) . ' · ' . $pct . '% arrived', 'now', 'bi-slash-circle'),
            'cancelled' => $add('Cancelled', $day($this->cancelled_at), 'now', 'bi-x-circle'),
            default => null,
        };

        return $events;
    }

    /** Back to draft for changes: the approval and submission are cleared. */
    public function reopen(User $by): void
    {
        if ($this->status === 'draft') {
            return;
        }
        if (!$this->isEditable()) {
            throw new LogicException("{$this->number} is {$this->status_label} and can't be changed.");
        }
        $this->update(['status' => 'draft', 'submitted_at' => null, 'approved_by' => null, 'approved_at' => null, 'sent_at' => null]);
    }

    /** Tax rates (%) offered on purchase lines: setting inventory_tax_rates, default DRC VAT 0 / 8 / 16. */
    public static function taxRates(): array
    {
        $rates = collect(explode(',', (string) Setting::get('inventory_tax_rates', '0,8,16')))
            ->map(fn ($r) => (float) trim($r))->filter(fn ($r) => $r >= 0 && $r <= 100)->unique()->sort()->values()->all();
        return $rates ?: [0.0];
    }

    /** Default for new orders: do suppliers' prices include VAT? (setting inventory_prices_include_vat) */
    public static function pricesIncludeTaxByDefault(): bool
    {
        return (bool) (float) Setting::get('inventory_prices_include_vat', 0);
    }

    /**
     * Amounts for one line: [amount after discount without tax, tax].
     * Prices before VAT: tax = net × rate. Prices with VAT: the discounted amount already holds the tax.
     */
    public static function lineAmounts(float $qty, float $price, float $discountPct, float $taxRate, bool $inclusive): array
    {
        $afterDiscount = $qty * $price * (1 - $discountPct / 100);
        if ($inclusive) {
            $net = round($afterDiscount / (1 + $taxRate / 100), 2);
            return [$net, round($afterDiscount - $net, 2)];
        }
        $net = round($afterDiscount, 2);
        return [$net, round($net * $taxRate / 100, 2)];
    }

    public static function taxLabel(float $rate): string
    {
        $tax = Setting::vatLabel();
        return $rate > 0 ? $tax . ' ' . rtrim(rtrim(number_format($rate, 2), '0'), '.') . '%' : "No {$tax} (0%)";
    }

    public function isReceivable(): bool
    {
        return in_array($this->status, self::RECEIVABLE, true);
    }

    public function isOverdue(): bool
    {
        return $this->expected_date && $this->expected_date->isPast() && !$this->expected_date->isToday()
            && in_array($this->status, ['ordered', 'partial'], true);
    }

    /** Share of ordered quantity received (by value), 0–100. */
    public function receivedPercent(): int
    {
        $lines = $this->relationLoaded('lines') ? $this->lines : $this->lines()->get();
        $ordered = $lines->sum(fn ($l) => $l->amount);
        if ($ordered <= 0) {
            return 0;
        }
        $done = $lines->sum(fn ($l) => $l->qty > 0 ? $l->amount * min(1, ($l->received_qty + $l->rejected_qty) / $l->qty) : 0);
        return (int) round($done / $ordered * 100);
    }

    /* ---------- workflow ---------- */

    public static function approvalLimit(): float
    {
        return (float) Setting::get('inventory_po_approval_limit', 10000);
    }

    /** Subtotal (quantity × price), discount, tax and total from the lines. */
    public function recalculateTotal(): void
    {
        // Subtotal and discount are in the prices as entered (with VAT when the order's prices include it).
        $lines = $this->lines()->get();
        $this->update([
            'subtotal' => round($lines->sum(fn ($l) => $l->grossAmount()), 2),
            'discount_total' => round($lines->sum(fn ($l) => $l->grossAmount() * $l->discount_pct / 100), 2),
            'tax_total' => round($lines->sum('tax_amount'), 2),
            'total' => round($lines->sum(fn ($l) => $l->lineTotal()), 2),
        ]);
    }

    /** Draft → Awaiting supplier (total within the approval limit) or Awaiting approval. */
    public function submit(User $by): void
    {
        $this->assertStatus(['draft'], 'submitted');
        if (!$this->lines()->exists()) {
            throw new LogicException('Add at least one item before submitting.');
        }
        $this->recalculateTotal();
        // The approval limit is in the hotel currency: convert at today's rate if the order-date rate is missing.
        $rate = $this->exchange_rate ?? app(\App\Services\Inventory\ExchangeRates::class)->rate($this->currency);
        $auto = round($this->total * $rate, 2) <= self::approvalLimit();
        $this->update([
            'status' => $auto ? 'ordered' : 'pending_approval', 'submitted_at' => now(), 'rejected_note' => null,
            'approved_by' => $auto ? $by->id : null, 'approved_at' => $auto ? now() : null,
        ]);
    }

    public function approve(User $by): void
    {
        $this->assertStatus(['pending_approval'], 'approved');
        $this->update(['status' => 'ordered', 'approved_by' => $by->id, 'approved_at' => now()]);
    }

    public function reject(User $by, string $note): void
    {
        $this->assertStatus(['pending_approval'], 'rejected');
        $this->update(['status' => 'draft', 'rejected_note' => $note, 'approved_by' => null, 'approved_at' => null]);
    }

    public function markSent(User $by): void
    {
        $this->assertStatus(['ordered', 'partial'], 'marked as sent');
        $this->update(['sent_at' => now()]);
    }

    /** The rest won't come: pending quantities are dropped. */
    public function closeShort(User $by, string $note): void
    {
        $this->assertStatus(['ordered', 'partial'], 'closed');
        $this->update(['status' => 'closed_short', 'closed_at' => now(), 'closed_note' => $note]);
    }

    public function cancel(User $by): void
    {
        $this->assertStatus(['draft', 'pending_approval', 'ordered'], 'cancelled');
        if ($this->lines()->where(fn ($q) => $q->where('received_qty', '>', 0)->orWhere('rejected_qty', '>', 0))->exists()) {
            throw new LogicException('Goods were already received on this order — close it short instead.');
        }
        $this->update(['status' => 'cancelled', 'cancelled_at' => now()]);
    }

    /** Add (sign 1) or take back (sign -1) the quantities of a goods-received entry, then recompute the status. */
    public function applyReceipt(InvDocument $grn, int $sign): void
    {
        foreach ($grn->lines()->whereNotNull('po_line_id')->get() as $line) {
            $poLine = $this->lines()->whereKey($line->po_line_id)->lockForUpdate()->first();
            if ($poLine) {
                $poLine->update([
                    'received_qty' => max(0, round($poLine->received_qty + $sign * $line->qty, 3)),
                    'rejected_qty' => max(0, round($poLine->rejected_qty + $sign * $line->rejected_qty, 3)),
                ]);
            }
        }
        $this->refreshStatus();
    }

    /** ordered / partial / received from what has arrived. Closed-short and cancelled orders stay as they are. */
    public function refreshStatus(): void
    {
        if (!in_array($this->status, ['ordered', 'partial', 'received'], true)) {
            return;
        }
        $lines = $this->lines()->get();
        $touched = $lines->contains(fn ($l) => $l->received_qty + $l->rejected_qty > 0);
        $complete = $lines->isNotEmpty() && $lines->every(fn ($l) => $l->pendingQty() <= 0);

        $status = $complete ? 'received' : ($touched ? 'partial' : 'ordered');
        $this->update(['status' => $status, 'closed_at' => $complete ? ($this->closed_at ?? now()) : null]);
    }

    private function assertStatus(array $allowed, string $verb): void
    {
        if (!in_array($this->status, $allowed, true)) {
            throw new LogicException("{$this->number} is {$this->status_label} and can't be {$verb}.");
        }
    }

    public function historyLink(): ?string
    {
        return route('admin.inventory.purchase-orders.show', $this);
    }
}
