<?php

namespace App\Services\Engineering;

use App\Models\Eng\Asset;
use App\Models\Eng\Job;
use App\Models\InvBalance;
use App\Models\InvDocument;
use App\Models\InvLocation;
use App\Models\User;
use App\Services\Inventory\ExchangeRates;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockPoster;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Keeps one record (eng_assets row) per piece of a "warranty record" item in step with the stock in Engineering, and puts a
 * piece into use. StockPoster calls assertReversible() and sync() inside its posting / reversing transaction.
 *
 * - brought into an engineering location from outside: one record per unit;
 * - taken out of Engineering: that many unused records, newest first, are set aside (removed_document_id), so reversing
 *   that entry brings them back as they were;
 * - between two engineering locations: the records move with the stock;
 * - reversing the entry that made records deletes them, and is refused while one of them is in use.
 * Counts and bar sheets don't say which pieces they mean and leave the records alone.
 */
class Stock
{
    private const UNNAMED = ['count', 'bar_sheet'];

    /** Called with a posted entry, or with the reversal just posted for one. */
    public static function sync(InvDocument $posted): void
    {
        $undone = $posted->type === 'reversal' ? $posted->reverses : null;
        $entry = $undone ?? $posted;
        // a `fitted` entry is written by putToUse(), which looks after its own piece
        if (in_array($entry->type, [...self::UNNAMED, 'fitted'], true)) {
            return;
        }
        [$from, $to] = self::engineeringEnds($entry);
        if (!$from && !$to) {
            return;
        }

        if ($undone) {
            match (true) {
                $from && $to => self::carry($entry, $to, $from),
                $to !== null => self::discard($entry, $to),
                default => self::bringBack($entry),
            };

            return;
        }
        match (true) {
            $from && $to => self::carry($entry, $from, $to),
            $to !== null => self::make($entry, $to),
            default => self::setAside($entry, $from),
        };
    }

    /** Refuses, before anything is written, to reverse an entry that brought in a piece which is in use by now. */
    public static function assertReversible(InvDocument $entry): void
    {
        if ($entry->type === 'fitted') {
            throw new StockException("{$entry->number} can't be reversed: it records a piece being put into use.");
        }
        [$from, $to] = self::engineeringEnds($entry);
        if (in_array($entry->type, self::UNNAMED, true) || !$to || $from) {
            return;
        }
        // all of them are locked, so none can be fitted while the reversal is under way
        $used = Asset::whereIn('document_id', self::madeBy($entry))->whereIn('item_id', $entry->lines()->pluck('item_id'))
            ->orderBy('id')->lockForUpdate()->get()
            ->first(fn (Asset $a) => $a->state() !== 'stock');
        if (!$used) {
            return;
        }
        $number = $used->document?->number ?? $entry->number;
        $is = match ($used->state()) {
            'retired' => 'has been used and retired',
            'fitted' => 'is already fitted in ' . ($used->parent?->type ?? 'a machine') . ', ' . $used->whereLabel(),
            default => 'is already in ' . $used->whereLabel(),
        };
        throw new StockException("{$used->name} from {$number} {$is}, so {$number} can't be reversed.");
    }

    /**
     * A piece in stock goes into a machine, or else a room or a named place: a `fitted` entry of 1 takes it out of stock.
     * All or nothing; a rule that isn't met (or stock that isn't there) throws EngineeringException.
     */
    public static function putToUse(Asset $piece, ?Asset $machine, ?int $roomId, ?string $place, User $by): void
    {
        $roomId = $machine ? null : ($roomId ?: null);
        $place = $machine || $roomId ? null : (trim((string) $place) ?: null);
        if (!$machine && !$roomId && $place === null) {
            throw new EngineeringException('Choose a machine, a room or a place.');
        }

        DB::transaction(function () use ($piece, $machine, $roomId, $place, $by) {
            $fresh = Asset::whereKey($piece->getKey())->lockForUpdate()->first();
            if (!$fresh || !$fresh->item_id || !$fresh->location_id || $fresh->state() !== 'stock') {
                throw new EngineeringException('That piece is no longer in stock.');
            }
            if (!$fresh->detailsDone()) {
                throw new EngineeringException('Fill in its details first: make, warranty and serial number.');
            }
            if ($machine) {
                $into = Asset::whereKey($machine->getKey())->lockForUpdate()->first();
                if (!$into || $into->is($fresh) || $into->state() !== 'installed') {
                    throw new EngineeringException('A part can only be fitted in a machine that is in a room or a place.');
                }
            }

            $doc = InvDocument::create([
                'type' => 'fitted', 'number' => InvDocument::nextNumber('fitted'), 'status' => 'draft', 'doc_date' => now()->toDateString(),
                'from_location_id' => $fresh->location_id, 'created_by' => $by->id,
                'notes' => mb_substr($fresh->name . ' put into ' . ($machine ? "{$into->type}, {$into->whereLabel()}" : ($roomId ? 'a room' : $place)), 0, 2000),
            ]);
            $item = $fresh->item;
            $doc->lines()->create([
                'item_id' => $item->id, 'qty_entered' => 1, 'unit' => 'base', 'unit_name' => $item->unitLabel('base'), 'unit_factor' => 1, 'qty' => 1,
            ]);
            try {
                app(StockPoster::class)->post($doc, $by);
            } catch (StockException $e) {
                throw new EngineeringException($e->getMessage(), 0, $e);
            }

            $fresh->update(['parent_id' => $machine?->getKey(), 'room_id' => $roomId, 'place' => $place, 'location_id' => null,
                'fitted_document_id' => $doc->id, 'fitted_after_job_id' => Job::where('asset_id', $fresh->id)->max('id')]);
            $piece->setRawAttributes($fresh->getAttributes(), true);
            $piece->unsetRelations();
        });
    }

    /**
     * Reverses the `fitted` entry of a piece put into use by mistake: it is in stock again, details and all. Refused once it
     * has a life of its own: a problem, a check or a move since, or parts in it.
     */
    public static function takeBack(Asset $piece, User $by): void
    {
        DB::transaction(function () use ($piece, $by) {
            $fresh = Asset::whereKey($piece->getKey())->lockForUpdate()->firstOrFail();
            $doc = $fresh->fitted_document_id && in_array($fresh->state(), ['fitted', 'installed'], true)
                ? InvDocument::find($fresh->fitted_document_id) : null;
            if (!$doc) {
                throw new EngineeringException('That piece was not put into use from stock, or it is back in stock already.');
            }
            if ($fresh->parts()->exists()) {
                throw new EngineeringException("{$fresh->name} has parts fitted in it, so its fitting can't be undone.");
            }
            // lines about its own parts (fitted, or a fitting undone) name the part; they are not a move of the piece
            $since = Job::where('asset_id', $fresh->id)->where('id', '>', $fresh->fitted_after_job_id ?? 0)->where('status', '!=', 'cancelled')
                ->where(fn ($q) => $q->where('kind', '!=', 'move')->orWhereNull('part_id'))->exists();
            if ($since) {
                throw new EngineeringException("{$fresh->name} has been moved, reported or checked since it was put into use, so the fitting can't be undone.");
            }
            if (!self::engineeringLocations()->contains($doc->from_location_id)) {
                throw new EngineeringException("The store it came from is no longer an Engineering store, so {$fresh->name} can't go back into it.");
            }
            try {
                app(StockPoster::class)->reverseFitting($doc, $by, 'Fitting undone in Engineering');
            } catch (StockException $e) {
                throw new EngineeringException($e->getMessage(), 0, $e);
            }

            $fresh->update(['parent_id' => null, 'room_id' => null, 'place' => null, 'location_id' => $doc->from_location_id,
                'fitted_document_id' => null, 'fitted_after_job_id' => null, 'check_every_months' => null, 'next_check_on' => null]);
            $piece->setRawAttributes($fresh->getAttributes(), true);
            $piece->unsetRelations();
        });
    }

    /* ---------- what an entry does to the records ---------- */

    /** [from, to] of the entry, each only when it is an engineering location. */
    private static function engineeringEnds(InvDocument $entry): array
    {
        $ids = self::engineeringLocations();

        return [
            $ids->contains($entry->from_location_id) ? (int) $entry->from_location_id : null,
            $ids->contains($entry->to_location_id) ? (int) $entry->to_location_id : null,
        ];
    }

    private static function engineeringLocations(): Collection
    {
        return InvLocation::where('type', 'engineering')->pluck('id');
    }

    /** The entries whose pieces this one made: itself, and for an automatic hand-over its goods-received entry. */
    private static function madeBy(InvDocument $entry): array
    {
        return array_values(array_filter([$entry->id, $entry->parent_id]));
    }

    /** item id => whole pieces on the entry. */
    private static function counts(InvDocument $entry): Collection
    {
        return $entry->lines()->get()->groupBy('item_id')->map(fn ($lines) => (int) floor($lines->sum('qty') + 0.0005))->filter();
    }

    /** Up to $count pieces still in stock at $location, newest first. */
    private static function unused(int $itemId, int $location, int $count): Collection
    {
        return Asset::inStock()->where('item_id', $itemId)->where('location_id', $location)
            ->orderByDesc('id')->limit($count)->lockForUpdate()->get();
    }

    private static function make(InvDocument $entry, int $location): void
    {
        // an automatic hand-over has no prices or order behind it: its goods-received entry does
        $source = $entry->parent_id ? $entry->parent : $entry;
        $lines = $source->lines()->with(['item', 'poLine'])
            ->when($entry->parent_id, fn ($q) => $q->where('department_id', $location))->get();
        // goods handed straight on out of Engineering are recorded last: the hand-over takes the newest
        $engineering = self::engineeringLocations();
        $lines = $lines->sortBy(fn ($l) => (int) ($l->department_id && !$engineering->contains($l->department_id)));

        $home = app(ExchangeRates::class)->home();
        foreach ($lines as $line) {
            $item = $line->item;
            if (!$item->keeps_record || $item->base_unit !== 'pcs') {
                continue;
            }
            $bought = $source->type === 'purchase';
            $priced = ($bought || $source->type === 'opening') && $line->unit_price !== null;
            $order = $line->poLine;
            $piece = new Asset([
                'type' => $item->name, 'item_id' => $item->id, 'location_id' => $location, 'document_id' => $source->id,
                'make' => $order?->eng_make, 'model' => $order?->eng_model,
                'supplier_id' => $bought ? $source->supplier_id : null, 'bought_on' => $bought ? $source->doc_date : null,
                'price' => $priced ? round($line->basePrice(), 4) : null,
                'currency' => $priced && $source->currency && $source->currency !== $home ? $source->currency : null,
                'created_by' => $entry->posted_by,
            ]);
            $piece->setWarranty($order?->eng_warranty_months, $source->doc_date);
            for ($n = (int) floor($line->qty + 0.0005); $n > 0; $n--) {
                $piece->replicate()->save();
            }
        }
    }

    private static function setAside(InvDocument $entry, int $location): void
    {
        foreach (self::counts($entry) as $itemId => $count) {
            self::unused($itemId, $location, $count)->each->update(['removed_document_id' => $entry->id]);
        }
    }

    private static function bringBack(InvDocument $entry): void
    {
        Asset::withoutGlobalScope(Asset::KEPT)->where('removed_document_id', $entry->id)->lockForUpdate()->get()
            ->each->update(['removed_document_id' => null]);
    }

    /**
     * The entry that brought stock in is reversed: its own pieces go. If some of them have left already (or it never made
     * any), others go only as far as the stock no longer accounts for them.
     */
    private static function discard(InvDocument $entry, int $location): void
    {
        foreach (self::counts($entry) as $itemId => $count) {
            $own = Asset::inStock()->where('item_id', $itemId)->where('location_id', $location)->whereIn('document_id', self::madeBy($entry))
                ->orderByDesc('id')->limit($count)->lockForUpdate()->get();
            $own->each->delete();

            // the balance is already the one after the reversal
            $stock = (float) InvBalance::where('item_id', $itemId)->where('location_id', $location)->value('qty');
            $unbacked = Asset::inStock()->where('item_id', $itemId)->where('location_id', $location)->count() - max(0, (int) floor($stock + 0.0005));
            if (($extra = min($count - $own->count(), $unbacked)) > 0) {
                self::unused($itemId, $location, $extra)->each->delete();
            }
        }
    }

    private static function carry(InvDocument $entry, int $from, int $to): void
    {
        foreach (self::counts($entry) as $itemId => $count) {
            self::unused($itemId, $from, $count)->each->update(['location_id' => $to]);
        }
    }
}
