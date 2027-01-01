<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Models\InvBalance;
use App\Models\InvDocument;
use App\Models\InvItem;
use App\Models\InvLocation;
use App\Models\InvMovement;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Stock on hand: one row per item, a column per location (or one location's tab). */
class StockController extends InventoryController
{
    public function index(Request $request)
    {
        $limit = $this->limit();
        $locations = $limit->locations(InvLocation::active()->ordered()->get());
        $location = $locations->firstWhere('id', (int) $request->query('location'));
        // Reorder levels and "Low" are about what the Main Store holds.
        $limited = $limit->active();
        $store = $limited ? null : InvLocation::defaultStore();
        $items = $this->query($request, $location)->paginate(50)->withQueryString();
        $seeCosts = $this->seeCosts();

        $balances = fn () => InvBalance::query()->when($limited, fn ($q) => $q->whereIn('location_id', $limit->ids()));
        // Items are counted as the list shows them; money totals below cover everything their departments hold.
        $counts = $limit->items($balances(), 'inv_balances.item_id')->where('qty', '!=', 0)->selectRaw('location_id, count(*) as c')->groupBy('location_id')->pluck('c', 'location_id');
        $monthStart = now()->startOfMonth()->toDateString();
        $entries = fn (string $type) => $limit->documents(InvDocument::query())->where('type', $type)->where('status', 'posted');
        $kpi = [
            'value' => $seeCosts ? (float) $balances()->sum('value') : null,
            'value_by_location' => $seeCosts ? $balances()->selectRaw('location_id, sum(value) as v')->groupBy('location_id')->pluck('v', 'location_id') : collect(),
            'low' => $limited ? null : InvItem::belowReorderCount(),
            'wastage' => -(float) InvMovement::whereIn('kind', ['wastage'])->where('moved_on', '>=', $monthStart)
                ->when($limited, fn ($q) => $q->whereIn('location_id', $limit->ids()))->sum('value'),
            'wastage_entries' => $entries('wastage')->where('doc_date', '>=', $monthStart)->count(),
            'last_count' => $entries('count')->with('fromLocation')->latest('posted_at')->first(),
        ];

        return view('admin.inventory.stock.index', compact('locations', 'location', 'store', 'items', 'seeCosts', 'counts', 'kpi', 'limited'));
    }

    public function export(Request $request): StreamedResponse
    {
        $locations = $this->limit()->locations(InvLocation::active()->ordered()->get());
        $location = $locations->firstWhere('id', (int) $request->query('location'));
        $items = $this->query($request, $location)->get();
        $seeCosts = $this->seeCosts();
        $cols = $location ? collect([$location]) : $locations;

        return response()->streamDownload(function () use ($items, $cols, $seeCosts) {
            $out = fopen('php://output', 'w');
            $head = ['Item', 'SKU', 'Category', 'Base unit'];
            foreach ($cols as $l) {
                $head[] = $l->name;
            }
            $head[] = 'Total';
            if ($seeCosts) {
                array_push($head, 'Avg cost per base unit', 'Value');
            }
            fputcsv($out, $head);
            foreach ($items as $item) {
                $row = [$item->name, $item->sku, $item->category?->name, $item->base_unit];
                $total = 0;
                foreach ($cols as $l) {
                    $q = $item->balanceAt($l->id);
                    $total += $q;
                    $row[] = $q;
                }
                $row[] = round($total, 3);
                if ($seeCosts) {
                    array_push($row, $item->avg_cost, round($item->balances->whereIn('location_id', $cols->pluck('id'))->sum('value'), 2));
                }
                fputcsv($out, $row);
            }
            fclose($out);
        }, 'stock-on-hand-' . now()->format('Y-m-d') . '.csv', ['Content-Type' => 'text/csv']);
    }

    private function query(Request $request, ?InvLocation $location)
    {
        $store = InvLocation::defaultStore();
        $limit = $this->limit();
        return $limit->items(InvItem::query())->with(['category', 'balances', 'levels'])
            ->where('is_active', true)
            // Limited: only what their own departments hold or keep a level of.
            ->when($limit->active(), fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('balances', fn ($b) => $b->whereIn('location_id', $limit->ids())->where('qty', '!=', 0))
                ->orWhereHas('levels', fn ($l) => $l->whereIn('location_id', $limit->ids()))))
            ->when($location, fn ($q) => $q->whereHas('balances', fn ($b) => $b->where('location_id', $location->id)))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%' . $request->q . '%')->orWhere('sku', 'like', '%' . $request->q . '%')))
            ->when($request->filled('category'), fn ($q) => $q->where('category_id', $request->category))
            ->when($request->boolean('key'), fn ($q) => $q->where('is_key_item', true))
            ->when($request->boolean('low') && $store && !$limit->active(), fn ($q) => $q->where('reorder_level', '>', 0)
                ->whereRaw('coalesce((select qty from inv_balances b where b.item_id = inv_items.id and b.location_id = ?), 0) <= inv_items.reorder_level * inv_items.count_unit_factor', [$store->id]))
            ->orderBy('name');
    }
}
