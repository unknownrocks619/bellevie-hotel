<?php

namespace App\Services\Inventory;

use App\Models\InvDocumentLine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What was bought, from posted goods-received entries. A "rate" is the cost of one "bought in" unit in the hotel
 * currency (after discount and exchange rate), so purchases typed in different units or currencies compare.
 */
class PurchaseReport
{
    /** A price moved when it differs from the purchase before by more than this share. */
    private const MOVED = 0.005;

    /** The newest posted purchase of each item, by item id: unit_cost (per base unit), doc_date and the supplier's name. */
    public function newest(Collection $items, ?array $departments = null): Collection
    {
        return InvDocumentLine::query()
            ->join('inv_documents as d', 'd.id', '=', 'inv_document_lines.document_id')
            ->leftJoin('inv_suppliers as s', 's.id', '=', 'd.supplier_id')
            ->where('d.type', 'purchase')->where('d.status', 'posted')->whereIn('inv_document_lines.item_id', $items)
            ->where('inv_document_lines.unit_cost', '>', 0)   // goods given free say nothing about the price
            ->when($departments !== null, fn ($q) => $q->whereIn(DB::raw('COALESCE(inv_document_lines.department_id, d.to_location_id)'), $departments))
            ->orderBy('d.doc_date')->orderBy('d.id')->orderBy('inv_document_lines.id')
            ->get(['inv_document_lines.item_id', 'inv_document_lines.unit_cost', 'd.doc_date', 's.name as supplier'])
            ->keyBy('item_id');   // the last of each stays
    }

    /** One row per purchase line, oldest first. $departments: only lines bought for these (see DepartmentLimit). */
    public function lines(string $from, string $to, ?int $location = null, ?int $supplier = null, string $search = '', ?int $item = null, ?array $departments = null): Collection
    {
        return InvDocumentLine::query()->select('inv_document_lines.*')
            ->join('inv_documents as d', 'd.id', '=', 'inv_document_lines.document_id')
            ->join('inv_items as i', 'i.id', '=', 'inv_document_lines.item_id')
            ->where('d.type', 'purchase')->where('d.status', 'posted')->whereBetween('d.doc_date', [$from, $to])
            ->when($location, fn ($q) => $q->where('d.to_location_id', $location))
            ->when($departments !== null, fn ($q) => $q->whereIn(DB::raw('COALESCE(inv_document_lines.department_id, d.to_location_id)'), $departments))
            ->when($supplier, fn ($q) => $q->where('d.supplier_id', $supplier))
            ->when($item, fn ($q) => $q->where('i.id', $item))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('i.name', 'like', "%{$search}%")->orWhere('i.sku', 'like', "%{$search}%")))
            ->with(['item.category', 'document.supplier'])
            ->orderBy('d.doc_date')->orderBy('d.id')->orderBy('inv_document_lines.id')->get()
            ->map(function (InvDocumentLine $l) {
                $item = $l->item;
                $factor = (float) ($item->purchase_unit_factor ?: 1);

                return [
                    'item' => $item, 'doc' => $l->document, 'date' => $l->document->doc_date, 'supplier' => $l->document->supplier?->name ?? '—',
                    'qty' => (float) $l->qty, 'value' => round($l->qty * $l->unit_cost, 2), 'rate' => (float) $l->unit_cost * $factor,
                    'per' => $item->purchase_unit_name ?: $item->base_unit,
                    'entered' => \App\Models\InvItem::num($l->qty_entered) . ' ' . ($l->unit_name ?: $item->base_unit),
                    'paid' => $l->unit_price === null ? null : (float) $l->unit_price, 'currency' => $l->document->currency,
                ];
            });
    }

    /** One row per item: how often, how much, what it cost. */
    public function byItem(Collection $lines): Collection
    {
        return $lines->groupBy(fn ($l) => $l['item']->id)->map(function ($g) {
            $item = $g->first()['item'];
            $factor = (float) ($item->purchase_unit_factor ?: 1);
            $qty = $g->sum('qty');

            return [
                'item' => $item, 'times' => $g->count(), 'qty' => $qty, 'value' => round($g->sum('value'), 2),
                'avg' => $qty > 0 ? $g->sum('value') / $qty * $factor : 0, 'last' => $g->last()['rate'], 'last_date' => $g->last()['date'],
                'per' => $g->first()['per'], 'suppliers' => $g->pluck('supplier')->unique()->implode(', '),
            ];
        })->sortByDesc('value')->values();
    }

    /** One row per item: first and latest rate, range, and how many times it moved. Biggest moves first. */
    public function priceChanges(Collection $lines): Collection
    {
        return $lines->where('rate', '>', 0)->groupBy(fn ($l) => $l['item']->id)->map(function ($g) {
            $history = $this->history($g);
            $first = $history->first();
            $last = $history->last();
            $moves = $history->where('change', '!=', null)->filter(fn ($l) => abs($l['change']) > self::MOVED * 100);

            return [
                'item' => $first['item'], 'per' => $first['per'], 'times' => $history->count(), 'moves' => $moves->count(),
                'first' => $first['rate'], 'first_date' => $first['date'], 'latest' => $last['rate'], 'latest_date' => $last['date'],
                'low' => $history->min('rate'), 'high' => $history->max('rate'), 'moved_on' => $moves->last()['date'] ?? null,
                'change' => round(($last['rate'] - $first['rate']) / $first['rate'] * 100, 1),
            ];
        })->sortByDesc(fn ($r) => [abs($r['change']), $r['moves']])->values();
    }

    /** One item's purchases, each with its change in % from the one before (null for the first). */
    public function history(Collection $lines): Collection
    {
        $before = null;

        return $lines->where('rate', '>', 0)->values()->map(function ($l) use (&$before) {
            $l['change'] = $before ? round(($l['rate'] - $before) / $before * 100, 1) : null;
            $before = $l['rate'];

            return $l;
        });
    }
}
