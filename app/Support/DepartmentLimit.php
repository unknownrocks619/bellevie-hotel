<?php

namespace App\Support;

use App\Models\InvCategory;
use App\Models\InvDocument;
use App\Models\InvItem;
use App\Models\InvItemLocation;
use App\Models\InvLocation;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Only their own departments": what a ticked staff member may read and change in Inventory.
 *
 * A record belongs to the department it is FOR, not to whoever typed it:
 *  - an order line: its "For department", else the order's delivery location;
 *  - goods received: each line the same way; every other entry: the location it moves stock from or into.
 * They SEE a record when any part of it is theirs, and may CHANGE it only when all of it is theirs (for an
 * issue or transfer the other end may be a store). Not limited (super admin, or not ticked) = everything is theirs.
 * An empty department list means nothing at all, so filters are applied whenever a limit is active, even then.
 *
 * ITEMS carry their own departments (none by default). They SEE an item when any of them is theirs, and CHANGE it
 * only when all are. Records already made keep every line, whatever the item's departments.
 *
 * Not a global scope: document numbering and stock posting must still see every record.
 */
final class DepartmentLimit
{
    public const PERMISSION = 'inventory_stock.own_departments';

    /** Record routes a person may use on a record that is only partly theirs. Every other one needs all of it. */
    private const PART_IS_ENOUGH = [
        'admin.inventory.entries.show',
        'admin.inventory.purchase-orders.show',
        'admin.inventory.purchase-orders.receive',
        'admin.inventory.purchase-orders.receive-store',
    ];

    private ?array $stores = null;

    private function __construct(private readonly ?array $ids)
    {
    }

    public static function for(?User $user): self
    {
        // Ticked only: a super admin has every permission but is never limited.
        if (!$user || $user->isSuperAdmin() || !in_array(self::PERMISSION, $user->permissions ?? [], true)) {
            return new self(null);
        }

        // The loaded relation is reused: menus ask many times on one page.
        return new self($user->departments->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    public function active(): bool
    {
        return $this->ids !== null;
    }

    /** Their department ids, or null when not limited. */
    public function ids(): ?array
    {
        return $this->ids;
    }

    public function has(?int $locationId): bool
    {
        return $this->ids === null || ($locationId !== null && in_array($locationId, $this->ids, true));
    }

    /** The one department of someone limited to exactly one: forms fill it in. */
    public function only(): ?int
    {
        return $this->ids !== null && count($this->ids) === 1 ? $this->ids[0] : null;
    }

    /** The same limit on one of their departments only (a report narrowed by its filter). Call only when active. */
    public function narrowedTo(int $locationId): self
    {
        return new self($this->has($locationId) ? [$locationId] : []);
    }

    /** May a form of theirs name this location: their department, or a store goods come from. */
    public function mayUse(?int $locationId): bool
    {
        return $this->has($locationId) || in_array($locationId, $this->stores(), true);
    }

    public function locations(Collection $all): Collection
    {
        return $all->filter(fn ($l) => $this->has($l->id))->values();
    }

    public function places(Collection $all): Collection
    {
        return $all->filter(fn ($l) => $this->mayUse($l->id))->values();
    }

    /* ---------- queries ---------- */

    public function orders(Builder $q): Builder
    {
        return $this->ids === null ? $q : $q->whereExists(fn ($line) => $this->orderLine($line, true));
    }

    public function ownedOrders(Builder $q): Builder
    {
        if ($this->ids === null) {
            return $q;
        }

        return $this->orders($q)->whereNotExists(fn ($line) => $this->orderLine($line, false))
            ->whereIn('inv_purchase_orders.location_id', array_merge($this->ids, $this->stores()));
    }

    public function documents(Builder $q): Builder
    {
        return $this->ids === null ? $q : $q->where(fn ($w) => $w
            ->where(fn ($d) => $this->plainDocuments($d, false))
            ->orWhere(fn ($r) => $r->where('inv_documents.type', 'reversal')->whereIn('inv_documents.reverses_id', $this->reversible())));
    }

    public function ownedDocuments(Builder $q): Builder
    {
        return $this->ids === null ? $q : $q->where(fn ($w) => $w
            ->where(fn ($d) => $this->plainDocuments($d, true))
            ->orWhere(fn ($r) => $r->where('inv_documents.type', 'reversal')->whereIn('inv_documents.reverses_id', $this->reversible())));
    }

    /**
     * History rows (ActivityLog). In the inventory sections only those about their own records: a document or order
     * that is wholly theirs, one of their locations, or an item / supplier / category change that names no document.
     */
    public function history(Builder $q): Builder
    {
        if ($this->ids === null) {
            return $q;
        }

        return $q->where(fn ($w) => $w->where('module', 'not like', 'inventory\_%')
            ->orWhere(fn ($d) => $d->where('subject_type', InvDocument::class)
                ->whereIn('subject_id', $this->ownedDocuments(InvDocument::query())->select('inv_documents.id')))
            ->orWhere(fn ($o) => $o->where('subject_type', InvPurchaseOrder::class)
                ->whereIn('subject_id', $this->ownedOrders(InvPurchaseOrder::query())->select('inv_purchase_orders.id')))
            ->orWhere(fn ($l) => $l->where('subject_type', InvLocation::class)->whereIn('subject_id', $this->ids))
            ->orWhere(fn ($i) => $i->where('subject_type', InvItem::class)
                ->whereIn('subject_id', $this->items(InvItem::query())->select('inv_items.id'))->where($this->namesNoRecord()))
            ->orWhere(fn ($m) => $m->whereIn('subject_type', [InvSupplier::class, InvCategory::class])->where($this->namesNoRecord())));
    }

    /** A history row's changes without other departments' items, or their levels (reorder point, par, shelf). */
    public function historyChanges(?array $changes): ?array
    {
        if ($this->ids === null || !$changes) {
            return $changes;
        }
        $levels = collect($changes)->where('model', 'Inv Item Location')->pluck('id');
        $mine = $levels->isEmpty() ? [] : InvItemLocation::whereIn('id', $levels)->whereIn('location_id', $this->ids)->pluck('id')->all();

        $items = collect($changes)->where('model', 'Inv Item')->pluck('id');
        $seen = $items->isEmpty() ? [] : $this->items(InvItem::query())->whereIn('inv_items.id', $items)->pluck('id')->all();

        // A level or item that was since removed no longer says whose it was, so it is left out too.
        return array_values(array_filter($changes, fn ($c) => match ($c['model'] ?? '') {
            'Inv Item Location' => in_array($c['id'] ?? null, $mine),
            'Inv Item' => in_array($c['id'] ?? null, $seen),
            default => true,
        }));
    }

    /* ---------- items ---------- */

    /** Items of their departments. $column is the item id in $q. */
    public function items($q, string $column = 'inv_items.id')
    {
        return $this->ids === null ? $q : $q->whereIn($column, fn ($d) => $d->select('item_id')->from('inv_item_department')->whereIn('location_id', $this->ids));
    }

    /** Items they may change: none of its departments is somebody else's. */
    public function ownedItems($q, string $column = 'inv_items.id')
    {
        return $this->ids === null ? $q : $this->items($q, $column)
            ->whereNotIn($column, fn ($d) => $d->select('item_id')->from('inv_item_department')->whereNotIn('location_id', $this->ids));
    }

    public function seesItem(InvItem $item): bool
    {
        return $this->ids === null || $item->departments->contains(fn ($d) => $this->has($d->id));
    }

    public function ownsItem(InvItem $item): bool
    {
        return $this->ids === null || ($item->departments->isNotEmpty() && $item->departments->every(fn ($d) => $this->has($d->id)));
    }

    /* ---------- one record ---------- */

    public function sees(InvDocument|InvPurchaseOrder $record): bool
    {
        return $this->ids === null || $this->matches($record, false);
    }

    public function owns(InvDocument|InvPurchaseOrder $record): bool
    {
        return $this->ids === null || $this->matches($record, true);
    }

    /**
     * Drops other departments' lines from a record about to be shown, and totals what is left. In memory only:
     * never save a trimmed record. True when something was dropped.
     */
    public function trim(InvDocument|InvPurchaseOrder $record): bool
    {
        if ($this->ids === null || !($record instanceof InvPurchaseOrder || $record->type === 'purchase')) {
            return false;
        }
        $record->loadMissing('lines');
        $place = $record instanceof InvPurchaseOrder ? $record->location_id : $record->to_location_id;
        $mine = $record->lines->filter(fn ($l) => $this->has((int) ($l->department_id ?: $place)))->values();
        if ($mine->count() === $record->lines->count()) {
            return false;
        }
        $record->setRelation('lines', $mine);

        if ($record instanceof InvPurchaseOrder) {
            $record->subtotal = round($mine->sum(fn ($l) => $l->grossAmount()), 2);
            $record->discount_total = round($mine->sum(fn ($l) => $l->grossAmount() * $l->discount_pct / 100), 2);
            $record->tax_total = round($mine->sum('tax_amount'), 2);
            $record->total = round($mine->sum(fn ($l) => $l->lineTotal()), 2);
        } else {
            $record->total_value = round($mine->sum('amount'), 2);
            $record->bill_number = $record->bill_amount = null; // the supplier's bill is for everyone's goods
        }
        if (array_key_exists('lines_count', $record->getAttributes())) {
            $record->lines_count = $mine->count();
        }

        return true;
    }

    /** trim() every one of them. Not through Collection::each(), which stops at the first that had nothing to drop. */
    public function trimEach(Collection $records): Collection
    {
        foreach ($records as $record) {
            $this->trim($record);
        }

        return $records;
    }

    /** The record guard of the admin panel (CheckPermission): may this person use $route on the records in its address? */
    public function allows(string $route, array $parameters): bool
    {
        if ($this->ids === null || !str_starts_with($route, 'admin.inventory.')) {
            return true;
        }
        foreach ($parameters as $record) {
            if ($record instanceof InvDocument || $record instanceof InvPurchaseOrder) {
                if (in_array($route, self::PART_IS_ENOUGH, true) ? !$this->sees($record) : !$this->owns($record)) {
                    return false;
                }
            } elseif ($record instanceof InvItem) {
                if ($route === 'admin.inventory.items.show' ? !$this->seesItem($record) : !$this->ownsItem($record)) {
                    return false;
                }
            } elseif ($record instanceof InvLocation && str_starts_with($route, 'admin.inventory.bar-sheet.') && !$this->has($record->id)) {
                return false;
            }
        }

        return true;
    }

    /* ---------- internals ---------- */

    /** An item, supplier or category change that names no entry or order (those are filtered by their own rows). */
    private function namesNoRecord(): \Closure
    {
        return fn ($c) => $c->whereNull('changes')->orWhere(fn ($n) => $n
            ->where('changes', 'not like', '%Inv Document%')->where('changes', 'not like', '%Inv Purchase Order%'));
    }

    private function matches(InvDocument|InvPurchaseOrder $record, bool $all): bool
    {
        $query = $record instanceof InvPurchaseOrder
            ? InvPurchaseOrder::whereKey($record->getKey())
            : InvDocument::whereKey($record->getKey());

        if ($record instanceof InvPurchaseOrder) {
            return ($all ? $this->ownedOrders($query) : $this->orders($query))->exists();
        }

        return ($all ? $this->ownedDocuments($query) : $this->documents($query))->exists();
    }

    /** A line of the order in the outer query that is (or, with $mine false, is not) for one of their departments. */
    private function orderLine($q, bool $mine): void
    {
        $for = DB::raw('COALESCE(pl.department_id, inv_purchase_orders.location_id)');
        $q->selectRaw('1')->from('inv_purchase_order_lines as pl')->whereColumn('pl.purchase_order_id', 'inv_purchase_orders.id');
        $mine ? $q->whereIn($for, $this->ids) : $q->whereNotIn($for, $this->ids);
    }

    private function documentLine($q, bool $mine, string $doc): void
    {
        $for = DB::raw("COALESCE(dl.department_id, {$doc}.to_location_id)");
        $q->selectRaw('1')->from('inv_document_lines as dl')->whereColumn('dl.document_id', "{$doc}.id");
        $mine ? $q->whereIn($for, $this->ids) : $q->whereNotIn($for, $this->ids);
    }

    /** Every entry but reversals: goods received by their lines, the rest by where stock moves from and into. */
    private function plainDocuments($q, bool $all, string $doc = 'inv_documents'): void
    {
        $stores = $this->stores();
        $q->where(function ($w) use ($all, $doc, $stores) {
            $w->where(function ($p) use ($all, $doc, $stores) {
                $p->where("{$doc}.type", 'purchase')->whereExists(fn ($l) => $this->documentLine($l, true, $doc));
                if ($all) {
                    $p->whereNotExists(fn ($l) => $this->documentLine($l, false, $doc))
                        ->whereIn("{$doc}.to_location_id", array_merge($this->ids, $stores));
                }
            })->orWhere(function ($o) use ($all, $doc, $stores) {
                $o->whereNotIn("{$doc}.type", ['purchase', 'reversal'])
                    ->where(fn ($e) => $e->whereIn("{$doc}.from_location_id", $this->ids)->orWhereIn("{$doc}.to_location_id", $this->ids));
                if ($all) {
                    foreach (["{$doc}.from_location_id", "{$doc}.to_location_id"] as $end) {
                        $o->where(fn ($e) => $e->whereNull($end)->orWhereIn($end, array_merge($this->ids, $stores)));
                    }
                }
            });
        });
    }

    /**
     * Entries whose reversal they may see: those they see, but a delivery only when all of it is theirs, because
     * trim() doesn't drop other departments' lines from a reversal.
     */
    private function reversible()
    {
        return DB::table('inv_documents as o')->select('o.id')->where(function ($w) {
            $w->where(fn ($p) => $this->plainDocuments($p->where('o.type', 'purchase'), true, 'o'))
                ->orWhere(fn ($n) => $this->plainDocuments($n->where('o.type', '!=', 'purchase'), false, 'o'));
        });
    }

    private function stores(): array
    {
        return $this->stores ??= InvLocation::where('type', 'store')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
