<?php

namespace App\Models\Eng;

use App\Models\InvDocument;
use App\Models\InvItem;
use App\Models\InvLocation;
use App\Models\InvSupplier;
use App\Models\Sheet\Room;
use App\Services\Engineering\EngineeringSettings;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One physical thing Engineering looks after: a machine in a room or a named place, a part fitted in a machine, or a piece
 * bought for Engineering that is still in stock. Where it is decides its state (it is not stored).
 */
class Asset extends Model
{
    protected $table = 'eng_assets';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'no_serial' => 'boolean', 'bought_on' => 'date', 'price' => 'float', 'warranty_months' => 'integer',
            'warranty_starts_on' => 'date', 'warranty_ends_on' => 'date', 'check_every_months' => 'integer', 'next_check_on' => 'date',
            'details_done_at' => 'datetime', 'retired_at' => 'datetime',
        ];
    }

    /** A piece whose stock left Engineering is set aside, not shown anywhere (see App\Services\Engineering\Stock). */
    public const KEPT = 'kept';

    protected static function booted(): void
    {
        static::addGlobalScope(self::KEPT, fn (Builder $q) => $q->whereNull('eng_assets.removed_document_id'));
        // "details done" follows the fields, however they were saved
        static::saving(function (Asset $a) {
            $a->details_done_at = $a->detailsDone() ? ($a->details_done_at ?? now()) : null;
        });
    }

    /* ---------- relations ---------- */

    /** The parts fitted in this machine. */
    public function parts(): HasMany
    {
        return $this->hasMany(Asset::class, 'parent_id')->orderBy('id');
    }

    /** The machine this part is fitted in. */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'parent_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class, 'asset_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InvItem::class, 'item_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(InvSupplier::class, 'supplier_id');
    }

    /** Where an unused piece is stocked. */
    public function location(): BelongsTo
    {
        return $this->belongsTo(InvLocation::class, 'location_id');
    }

    /** The stock entry that brought the piece in. */
    public function document(): BelongsTo
    {
        return $this->belongsTo(InvDocument::class, 'document_id');
    }

    /* ---------- helpers ---------- */

    /**
     * retired | fitted (a part in a machine) | installed (in use) | stock. Only a piece of a stock item (item_id) can be in
     * stock: a machine added by hand is in use even when nobody has said which room or place it is in.
     */
    public function state(): string
    {
        return match (true) {
            $this->retired_at !== null => 'retired',
            $this->parent_id !== null => 'fitted',
            $this->room_id !== null || filled($this->place) || $this->item_id === null => 'installed',
            default => 'stock',
        };
    }

    /** Sets the three warranty fields (the caller saves). Months: null = not known, 0 = none. */
    public function setWarranty(?int $months, ?CarbonInterface $start): void
    {
        $this->warranty_months = $months;
        $this->warranty_starts_on = $start?->toDateString();
        $this->warranty_ends_on = $months && $start ? $start->copy()->addMonthsNoOverflow($months)->toDateString() : null;
    }

    /** Still in warranty on the last day, by the hotel's date. */
    public function inWarranty(): bool
    {
        return $this->warranty_ends_on !== null && $this->warranty_ends_on->toDateString() >= EngineeringSettings::today()->toDateString();
    }

    /** Make, warranty months (0 is an answer) and a serial number or "no serial number". */
    public function detailsDone(): bool
    {
        return filled($this->make) && $this->warranty_months !== null && (filled($this->serial) || $this->no_serial);
    }

    /** "Room 204", the place or "No place set"; a fitted part is where its machine is; a piece in stock is in its location. */
    public function whereLabel(): string
    {
        if ($this->parent_id && $this->parent) {
            return $this->parent->whereLabel();
        }
        if ($this->room_id && $this->room) {
            return 'Room ' . $this->room->number;
        }

        return filled($this->place) ? $this->place : ($this->location?->name ?? ($this->item_id ? 'In stock' : 'No place set'));
    }

    /** How History names the record. */
    public function getNameAttribute(): string
    {
        return trim($this->type . ' ' . $this->serial);
    }

    /** Where History's "back to the record" goes. */
    public function historyLink(): string
    {
        return route('admin.engineering.machines.show', $this);
    }

    /* ---------- lists ---------- */

    /** What stands in these rooms (not retired): a room with something in it cannot be deleted. */
    public function scopeInRooms(Builder $q, iterable $roomIds): Builder
    {
        return $q->whereNull('retired_at')->whereIn('room_id', collect($roomIds)->all());
    }

    /** Machines in use: in a room or a place, or added by hand with neither. */
    public function scopeInstalled(Builder $q): Builder
    {
        return $q->whereNull('retired_at')->whereNull('parent_id')
            ->where(fn ($w) => $w->whereNotNull('room_id')->orWhere('place', '!=', '')->orWhereNull('item_id'));
    }

    /** Machines in use that nobody has given a room or a place. */
    public function scopeUnplaced(Builder $q): Builder
    {
        return $q->installed()->whereNull('room_id')->where(fn ($w) => $w->whereNull('place')->orWhere('place', ''));
    }

    /** Pieces of a stock item that are not in a room, a place or a machine. */
    public function scopeInStock(Builder $q): Builder
    {
        return $q->whereNull('retired_at')->whereNotNull('item_id')->whereNull('parent_id')->whereNull('room_id')
            ->where(fn ($w) => $w->whereNull('place')->orWhere('place', ''));
    }

    /** Pieces of a stock item still waiting for make, serial number or warranty. */
    public function scopeNeedsDetails(Builder $q): Builder
    {
        return $q->whereNull('retired_at')->whereNotNull('item_id')->whereNull('details_done_at');
    }

    /** Regular checks that are overdue or due within the notice period. */
    public function scopeCheckDue(Builder $q, int $noticeDays): Builder
    {
        return $q->whereNull('retired_at')->whereNotNull('next_check_on')
            ->where('next_check_on', '<=', EngineeringSettings::today()->addDays($noticeDays)->toDateString());
    }

    /** Installed or fitted things whose warranty ends between today and then (parts of a retired machine are left out). */
    public function scopeWarrantyEndingWithin(Builder $q, int $days): Builder
    {
        return $q->whereNull('retired_at')
            ->where(fn ($w) => $w->whereNotNull('parent_id')->orWhereNotNull('room_id')->orWhere('place', '!=', '')->orWhereNull('item_id'))
            ->whereDoesntHave('parent', fn ($p) => $p->whereNotNull('retired_at'))
            ->where('warranty_ends_on', '>=', EngineeringSettings::today()->toDateString())
            ->where('warranty_ends_on', '<=', EngineeringSettings::today()->addDays($days)->toDateString());
    }
}
