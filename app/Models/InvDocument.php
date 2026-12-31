<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * A stock entry. Drafts can be edited; App\Services\Inventory\StockPoster posts it (writes the
 * movements). Posted entries are locked and can only be reversed by a `reversal` entry.
 */
class InvDocument extends Model
{
    /** type => [number prefix, label, route group] */
    public const TYPES = [
        'purchase'        => ['GRN', 'Goods received',      'purchases'],
        'purchase_return' => ['RTN', 'Purchase return',     'purchases'],
        'issue'           => ['ISS', 'Issue',               'issues'],
        'transfer'        => ['TRF', 'Transfer',            'issues'],
        'wastage'         => ['WST', 'Wastage',             'wastage'],
        'complimentary'   => ['CMP', 'Complimentary',       'wastage'],
        'count'           => ['CNT', 'Stock count',         'counts'],
        'bar_sheet'       => ['BAR', 'Bar closing sheet',   'bar-sheet'],
        'opening'         => ['OPN', 'Opening stock',       'opening'],
        'reversal'        => ['REV', 'Reversal',            null],
        'fitted'          => ['FIT', 'Fitted in a room',    null], // a piece put into use from Engineering (never typed in by hand)
    ];

    public const STATUSES = [
        'draft'            => ['Draft',            'background:#FFF7ED;color:#B45309'],
        'pending_approval' => ['Awaiting approval','background:#FEF2F2;color:#B91C1C'],
        'posted'           => ['Posted',           'background:#ECFDF5;color:#047857'],
        'reversed'         => ['Reversed',         'background:#F3F4F6;color:#4B5563'],
    ];

    public const TYPE_STYLES = [
        'purchase' => 'background:#ECFDF5;color:#047857', 'purchase_return' => 'background:#FFF7ED;color:#B45309',
        'issue' => 'background:#EFF6FF;color:#1D4ED8', 'transfer' => 'background:#EFF6FF;color:#1D4ED8',
        'wastage' => 'background:#FEF2F2;color:#B91C1C', 'complimentary' => 'background:#FDF2F8;color:#9D174D',
        'count' => 'background:#F5F3FF;color:#5B21B6', 'bar_sheet' => 'background:#F3E8C4;color:#5C470A',
        'opening' => 'background:#F3F4F6;color:#374151', 'reversal' => 'background:#F3F4F6;color:#374151',
        'fitted' => 'background:#ECFEFF;color:#0E7490',
    ];

    /** Reasons for stock that leaves without being sold (spec §4.2). */
    public const REASONS = [
        'expired' => 'Expired', 'spoiled' => 'Spoiled', 'damaged' => 'Damaged', 'broken' => 'Broken',
        'spilled' => 'Spilled', 'returned_by_guest' => 'Returned by guest', 'remade' => 'Remade',
        'staff_meal' => 'Staff meal', 'complimentary_guest' => 'Complimentary (guest)', 'owner_use' => 'Owner use',
        'promotion' => 'Promotion', 'kitchen_use' => 'Kitchen use (cooking)', 'count_correction' => 'Count correction',
        'other' => 'Other',
    ];

    public const WASTAGE_REASONS = ['expired', 'spoiled', 'damaged', 'broken', 'spilled', 'returned_by_guest', 'remade', 'other'];
    public const COMP_REASONS = ['staff_meal', 'complimentary_guest', 'owner_use', 'promotion', 'kitchen_use', 'other'];

    protected $fillable = [
        'type', 'number', 'status', 'doc_date', 'from_location_id', 'to_location_id', 'supplier_id',
        'purchase_order_id', 'currency', 'exchange_rate', 'bill_number', 'bill_amount', 'reason', 'notes', 'reverses_id', 'parent_id', 'total_value',
        'created_by', 'posted_by', 'posted_at', 'approved_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return ['doc_date' => 'date', 'bill_amount' => 'float', 'total_value' => 'float', 'exchange_rate' => 'float', 'posted_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (InvDocument $doc) {
            $was = $doc->getOriginal('status');
            if (in_array($was, ['posted', 'reversed'], true)) {
                $allowed = ['status', 'updated_at'];
                if ($was !== 'posted' || $doc->status !== 'reversed' || array_diff(array_keys($doc->getDirty()), $allowed)) {
                    throw new LogicException("{$doc->number} is posted and can't be changed. Reverse it instead.");
                }
            }
        });
        static::deleting(function (InvDocument $doc) {
            if (!in_array($doc->status, ['draft', 'pending_approval'], true)) {
                throw new LogicException("{$doc->number} is posted and can't be deleted. Reverse it instead.");
            }
        });
    }

    /* ---------- relations ---------- */

    public function lines(): HasMany
    {
        return $this->hasMany(InvDocumentLine::class, 'document_id')->orderBy('id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InvMovement::class, 'document_id')->orderBy('id');
    }

    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(InvLocation::class, 'from_location_id');
    }

    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(InvLocation::class, 'to_location_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(InvSupplier::class, 'supplier_id');
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(InvPurchaseOrder::class, 'purchase_order_id');
    }

    public function reverses(): BelongsTo
    {
        return $this->belongsTo(InvDocument::class, 'reverses_id');
    }

    public function reversedBy(): HasOne
    {
        return $this->hasOne(InvDocument::class, 'reverses_id');
    }

    /** Supplier bills / receipts (private Cloudinary files). */
    public function attachments(): HasMany
    {
        return $this->hasMany(InvAttachment::class, 'document_id')->orderBy('id');
    }

    /** The goods-received entry an automatic department handover was made from. */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(InvDocument::class, 'parent_id');
    }

    /** Handovers to departments made automatically when this goods-received entry was posted. */
    public function handovers(): HasMany
    {
        return $this->hasMany(InvDocument::class, 'parent_id')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /* ---------- helpers ---------- */

    public function scopeOfType(Builder $q, string|array $types): Builder
    {
        return $q->whereIn('type', (array) $types);
    }

    public static function nextNumber(string $type): string
    {
        return self::numberFor(self::TYPES[$type][0], static::class);
    }

    /** PREFIX-YYYY-0001, read under a lock so two saves can't take the same number. */
    public static function numberFor(string $prefix, string $model): string
    {
        $base = $prefix . '-' . now()->year . '-';
        $last = DB::transaction(fn () => $model::where('number', 'like', $base . '%')->lockForUpdate()->orderByDesc('number')->value('number'));
        $n = $last ? ((int) substr($last, strlen($base))) + 1 : 1;
        return $base . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->type][1] ?? ucfirst($this->type);
    }

    public function getTypeStyleAttribute(): string
    {
        return self::TYPE_STYLES[$this->type] ?? '';
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status][0] ?? ucfirst($this->status);
    }

    public function getStatusStyleAttribute(): string
    {
        return self::STATUSES[$this->status][1] ?? '';
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'pending_approval'], true);
    }

    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }

    /** "Main Store → Bar", "→ Main Store", "Kitchen". */
    public function getRouteTextAttribute(): string
    {
        $from = $this->fromLocation?->name;
        $to = $this->toLocation?->name;
        if ($from && $to) {
            return "$from → $to";
        }
        return $to ? "→ $to" : ($from ?? '—');
    }

    /** Route group the edit/post routes live under (admin.inventory.{group}.*). */
    public function routeGroup(): ?string
    {
        return self::TYPES[$this->type][2] ?? null;
    }

    public function editUrl(): ?string
    {
        return match ($this->routeGroup()) {
            'counts'    => route('admin.inventory.counts.show', $this),
            'bar-sheet' => route('admin.inventory.bar-sheet.show', ['location' => $this->from_location_id, 'date' => $this->doc_date->toDateString()]),
            null        => null,
            default     => $this->purchase_order_id && $this->type === 'purchase'
                ? route('admin.inventory.purchase-orders.show', $this->purchase_order_id)
                : route("admin.inventory.{$this->routeGroup()}.edit", $this),
        };
    }

    /** The record's own page: a bar sheet opens its bar and day, a count its count sheet, anything else the entry. */
    public function historyLink(): ?string
    {
        return match (true) {
            $this->type === 'bar_sheet' && $this->from_location_id && $this->doc_date
                => route('admin.inventory.bar-sheet.show', [$this->from_location_id, $this->doc_date->toDateString()]),
            $this->type === 'count' => route('admin.inventory.counts.show', $this),
            default => route('admin.inventory.entries.show', $this),
        };
    }
}
