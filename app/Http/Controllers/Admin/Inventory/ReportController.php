<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Models\InvBalance;
use App\Models\InvCategory;
use App\Models\InvDocument;
use App\Models\InvDocumentLine;
use App\Models\InvItem;
use App\Models\InvSupplier;
use App\Models\InvLocation;
use App\Models\InvMovement;
use App\Models\InvOutletSale;
use App\Models\InvPurchaseOrder;
use App\Models\Setting;
use App\Models\UserPreference;
use App\Services\Inventory\DepartmentReport;
use App\Services\Inventory\LossWatch;
use App\Services\Inventory\PurchaseReport;
use App\Services\Inventory\UsageForecast;
use App\Support\DepartmentLimit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Monthly inventory reports (?report=consumption|wastage|bar_yield|valuation|forecast|loss|departments&month=YYYY-MM&location=id).
 * Every report can be narrowed to one location (department); without it the whole hotel is shown.
 * Each report returns a `charts` list of chart specs drawn by ivChart (public/js/inventory.js);
 * usage forecast and loss watch come from UsageForecast and LossWatch.
 * Consumption per category group = opening value + purchases − closing value; cost % against
 * the month's outlet sales (Setup → Outlet sales). Reports show values: granting the reports
 * permission grants these totals.
 */
class ReportController extends InventoryController
{
    public const REPORTS = [
        'item_costs' => 'Item report', 'purchases' => 'Purchase history', 'orders' => 'Purchase orders', 'purchased' => 'Items purchased', 'prices' => 'Price changes',
        'consumption' => 'Consumption & cost %', 'wastage' => 'Wastage & variance', 'bar_yield' => 'Bar yield', 'valuation' => 'Stock valuation',
        'forecast' => 'Usage forecast', 'loss' => 'Loss watch', 'departments' => 'Departments',
    ];

    /** The card of each report in the grid the page opens on: [icon, what it shows]. */
    public const CARDS = [
        'item_costs' => ['bi-calculator', 'Stock on hand and what each item costs, for pricing dishes and drinks'],
        'purchases' => ['bi-clock-history', 'Every delivered line: date, supplier, quantity and price'],
        'orders' => ['bi-clipboard-check', 'Each order to a supplier and what has arrived'],
        'purchased' => ['bi-bag-check', 'What was spent on each item, biggest first'],
        'prices' => ['bi-graph-up-arrow', 'Items whose price went up or down'],
        'consumption' => ['bi-pie-chart', 'What was used in the month, with food and beverage cost %'],
        'wastage' => ['bi-trash3', 'Wastage, giveaways and differences found at counts'],
        'bar_yield' => ['bi-cup-straw', 'What the bar should have earned from what it poured'],
        'valuation' => ['bi-cash-stack', 'What the stock on the shelves is worth today'],
        'forecast' => ['bi-calendar2-week', 'What will run out, and what next month may cost'],
        'loss' => ['bi-exclamation-triangle', 'Signs that stock may be going missing'],
        'departments' => ['bi-diagram-3', 'What each department ordered, received and used'],
    ];

    /** Reports over a date range (?from=&to=) instead of one month. */
    public const DATED = ['purchases', 'orders', 'purchased', 'prices'];

    /** Reports that look at today rather than a chosen month. */
    public const CURRENT_ONLY = ['item_costs', 'valuation', 'forecast'];

    /** Fixed colour per category group (validated categorical palette, never cycled). */
    public const GROUP_COLORS = [
        'food' => '#257de0', 'liquor' => '#f47230', 'beverage' => '#00b894',
        'minibar' => '#f2a600', 'housekeeping' => '#ee7fac', 'other' => '#008a17',
    ];
    public const SERIES = '#257de0';
    public const PROJECTED = '#257de066';
    public const NEGATIVE = '#ec4647';
    public const NEUTRAL = '#c2c2c2';

    /** Reports this person can open: the usage forecast reckons with what the stores hold, so not a limited one. */
    private function reports(): array
    {
        return $this->limit()->active() ? array_diff_key(self::REPORTS, ['forecast' => 1]) : self::REPORTS;
    }

    /** The locations a report's stock figures cover: the chosen one, else a limited person's departments, else all (null). */
    private function at(?InvLocation $location): ?array
    {
        return $location ? [$location->id] : $this->limit()->ids();
    }

    /** What their orders are filtered and totalled by: the limit, narrowed to the department chosen. */
    private function within(?InvLocation $location): DepartmentLimit
    {
        $limit = $this->limit();

        return $location && $limit->active() ? $limit->narrowedTo($location->id) : $limit;
    }

    public function index(Request $request)
    {
        if (!array_key_exists((string) $request->query('report'), $this->reports())) {
            return $this->menu($request);
        }
        [$report, $start, $end, $location] = $this->params($request);
        $data = $this->{$report}($start, $end, $location);
        foreach ($data['charts'] ?? [] as $k => $chart) {
            $data['charts'][$k]['symbol'] = \App\Services\Inventory\ExchangeRates::symbol();
        }
        return view('admin.inventory.reports.index', [
            'report' => $report, 'start' => $start, 'end' => $end, 'data' => $data,
            'location' => $location, 'locations' => $this->limit()->locations(InvLocation::ordered()->get()), 'limited' => $this->limit()->active(),
            'canExport' => $this->can('inventory_reports', 'export'),
        ]);
    }

    /** The grid of reports. Each card opens its report on the choices last made that it can use. */
    private function menu(Request $request)
    {
        $saved = (array) UserPreference::read($request->user(), 'admin.inventory.reports.index');
        $cards = [];
        foreach ($this->reports() as $key => $label) {
            $keeps = in_array($key, self::DATED, true) ? ['from', 'to', 'supplier', 'location']
                : (in_array($key, self::CURRENT_ONLY, true) ? ['location'] : ['month', 'location']);
            [$icon, $about] = self::CARDS[$key];
            $cards[] = ['url' => route('admin.inventory.reports.index', ['report' => $key] + array_intersect_key($saved, array_flip($keeps))),
                'icon' => $icon, 'title' => $label, 'about' => $about];
        }

        return view('admin.inventory.reports.menu', ['cards' => $cards]);
    }

    public function export(Request $request)
    {
        abort_if($request->query('report') === 'forecast' && $this->limit()->active(), 403,
            'The usage forecast is not shown to people limited to their departments.');
        [$report, $start, $end, $location] = $this->params($request);
        $data = $this->{$report}($start, $end, $location);
        $slug = $location ? '-' . \Illuminate\Support\Str::slug($location->name) : '';
        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $data['columns']);
            foreach ($data['csv'] as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, "inventory-{$report}{$slug}-" . (in_array($report, self::DATED, true) ? now()->format('Y-m-d') : $start->format('Y-m')) . '.csv', ['Content-Type' => 'text/csv']);
    }

    private function params(Request $request): array
    {
        $report = array_key_exists($request->query('report'), self::REPORTS) ? $request->query('report') : 'consumption';
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? $request->query('month') : now()->format('Y-m');
        $start = Carbon::createFromFormat('Y-m-d', $month . '-01')->startOfDay();
        $location = $request->filled('location') ? InvLocation::find((int) $request->query('location')) : null;
        if ($location && !$this->limit()->has($location->id)) {
            $location = null;
        }
        return [$report, $start, $start->copy()->endOfMonth(), $location];
    }

    /** Every item in use with its stock now and what one unit of it costs: the figures a dish or drink is priced from. */
    private function item_costs(Carbon $start, Carbon $end, ?InvLocation $location = null): array
    {
        $filters = ['q' => trim((string) request()->query('q')), 'category' => (int) request()->query('category') ?: null];
        $items = $this->limit()->items(InvItem::with('category')->where('is_active', true))
            ->when($filters['category'], fn ($q) => $q->where('category_id', $filters['category']))
            ->when($filters['q'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$filters['q']}%")->orWhere('sku', 'like', "%{$filters['q']}%")))
            ->orderBy('name')->get();
        $at = $this->at($location);
        $stock = InvBalance::whereIn('item_id', $items->pluck('id'))->when($at !== null, fn ($q) => $q->whereIn('location_id', $at))
            ->selectRaw('item_id, sum(qty) as q')->groupBy('item_id')->pluck('q', 'item_id');
        $newest = app(PurchaseReport::class)->newest($items->pluck('id'), $this->limit()->ids());

        $rows = $items->map(function (InvItem $item) use ($stock, $newest) {
            // Stock is kept in grams or millilitres; a price for one of those is too small to read, so it is given per kg or litre.
            [$unit, $factor] = match ($item->base_unit) {
                'g' => ['kg', 1000], 'ml' => ['L', 1000], default => [$item->base_unit, 1],
            };
            $buy = $newest->get($item->id);
            $last = $buy ? $buy->unit_cost * $factor : null;
            $avg = $item->avg_cost > 0 ? $item->avg_cost * $factor : null;
            $packed = $item->purchase_unit_name ? (float) ($item->purchase_unit_factor ?: 1) : null;
            $pegs = $item->is_liquor && $avg ? collect([$item->peg_small_ml, $item->peg_large_ml])->filter()
                ->mapWithKeys(fn ($ml) => [(int) $ml => round($item->avg_cost * $ml, 4)])->all() : [];

            return [
                'item' => $item, 'stock' => (float) ($stock[$item->id] ?? 0), 'unit' => $unit, 'factor' => $factor,
                'last' => $last, 'last_date' => $buy ? Carbon::parse($buy->doc_date) : null, 'supplier' => $buy?->supplier,
                'avg' => $avg, 'change' => $last && $avg ? round(($last - $avg) / $avg * 100, 1) : null, 'pegs' => $pegs,
                'bought_as' => $packed ? $item->purchase_unit_name : null, 'size' => $packed ? $packed / $factor : null,
                'bought_price' => $packed && $buy ? $buy->unit_cost * $packed : null,
            ];
        });

        $n = fn ($v) => $v === null ? null : round($v, 4);

        return [
            'rows' => $rows, 'filters' => $filters, 'categories' => InvCategory::ordered()->pluck('name', 'id'),
            'vat' => Setting::get('inventory_vat_in_cost', '0') === '1',
            'columns' => ['SKU', 'Item', 'Category', 'In stock', 'Unit', 'Last purchase cost per unit', 'Last bought', 'Supplier', 'Average cost per unit',
                'Last against average %', 'Bought as', 'Units in one', 'Price of one'],
            'csv' => $rows->map(fn ($r) => [$r['item']->sku, $r['item']->name, $r['item']->category?->name, round($r['stock'] / $r['factor'], 3), $r['unit'],
                $n($r['last']), $r['last_date']?->toDateString(), $r['supplier'], $n($r['avg']), $r['change'], $r['bought_as'], $n($r['size']), $n($r['bought_price'])])->all(),
        ];
    }

    private function purchases(Carbon $start, Carbon $end, ?InvLocation $location = null): array
    {
        $data = $this->bought($location);
        // Each line's change is against the same item's purchase before it (inside the period); newest first in the full list.
        $report = app(PurchaseReport::class);
        $rows = $data['item'] ? $report->history($data['lines']) : $data['lines']->groupBy(fn ($l) => $l['item']->id)
            ->flatMap(fn ($g) => $report->history($g)->concat($g->where('rate', '<=', 0)))
            ->sortByDesc(fn ($l) => [$l['date']->timestamp, $l['doc']->id])->values();
        $csv = $rows->map(fn ($r) => [$r['date']->toDateString(), $r['doc']->number, $r['item']->sku, $r['item']->name, $r['supplier'], $r['entered'],
            round($r['rate'], 4), $r['per'], $r['value'], $r['currency'], $r['paid']])->all();

        $pager = new LengthAwarePaginator($rows->forPage($page = LengthAwarePaginator::resolveCurrentPage(), 100)->values(), $rows->count(), 100, $page,
            ['path' => request()->url(), 'query' => request()->except('page')]);

        return ['rows' => $pager->getCollection(), 'pager' => $pager, 'count' => $rows->count(), 'total' => round($rows->sum('value'), 2),
            'columns' => ['Date', 'Entry', 'SKU', 'Item', 'Supplier', 'Quantity', 'Price', 'Price per', 'Amount', 'Paid in', 'Price paid'],
            'csv' => $csv] + $data;
    }

    /** Every purchase order dated in the range, with what has arrived against it (hotel currency). */
    private function orders(Carbon $start, Carbon $end, ?InvLocation $location = null): array
    {
        [$filters, $suppliers] = $this->dateFilters();
        $status = (string) request()->query('status');
        $filters['status'] = array_key_exists($status, InvPurchaseOrder::STATUSES) ? $status : '';

        $limit = $this->within($location);
        $orders = $limit->orders(InvPurchaseOrder::with(['supplier', 'location'])->withCount('lines'))
            // A number that is searched for is found whatever its date.
            ->when($filters['q'] === '', fn ($q) => $q->whereBetween('order_date', [$filters['from'], $filters['to'] . ' 23:59:59']))
            ->when($filters['supplier'], fn ($q) => $q->where('supplier_id', $filters['supplier']))
            ->when($filters['status'], fn ($q) => $q->where('status', $filters['status']))
            // Limited: the department chosen is whom the goods are for (done above), not where they are delivered.
            ->when($location && !$limit->active(), fn ($q) => $q->where('location_id', $location->id))
            ->when($filters['q'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', "%{$filters['q']}%")
                ->orWhereIn('id', $this->limit()->ownedDocuments(InvDocument::where('type', 'purchase'))->where('status', 'posted')->whereNotNull('purchase_order_id')
                    ->where('bill_number', 'like', "%{$filters['q']}%")->select('purchase_order_id'))))
            ->orderByDesc('order_date')->orderByDesc('id')->get();
        // Orders others have a part in: only their own lines are totalled, and no bill numbers are shown.
        $shared = $orders->mapWithKeys(fn (InvPurchaseOrder $po) => [$po->id => $limit->trim($po)]);
        $received = InvDocument::where('type', 'purchase')->where('status', 'posted')->whereIn('purchase_order_id', $orders->pluck('id'))
            ->when($limit->active(), fn ($q) => $q->with('lines'))->orderBy('id')
            ->get($limit->active() ? ['*'] : ['purchase_order_id', 'total_value', 'bill_number']);
        $received = $limit->trimEach($received)->groupBy('purchase_order_id');

        $rows = $orders->map(fn (InvPurchaseOrder $po) => [
            'po' => $po, 'total' => $po->homeTotal() ?? ($po->isForeign() ? null : (float) $po->total), 'received' => (float) ($received[$po->id] ?? collect())->sum('total_value'),
            'bills' => $shared[$po->id] ? '' : ($received[$po->id] ?? collect())->pluck('bill_number')->filter()->unique()->implode(', '),
        ]);
        $live = $rows->where('po.status', '!=', 'cancelled');

        return [
            'rows' => $rows, 'filters' => $filters, 'suppliers' => $suppliers, 'item' => null,
            'ordered' => round($live->sum('total'), 2), 'arrived' => round($rows->sum('received'), 2),
            'columns' => ['PO', 'Order date', 'Supplier', 'Deliver to', 'Status', 'Lines', 'Currency', 'Total', 'Total (hotel currency)', 'Received value', 'Bill numbers'],
            'csv' => $rows->map(fn ($r) => [$r['po']->number, $r['po']->order_date->toDateString(), $r['po']->supplier?->name, $r['po']->location?->name,
                $r['po']->status_label, $r['po']->lines_count, $r['po']->currency, $r['po']->total, $r['total'], $r['received'], $r['bills']])->all(),
        ];
    }

    private function purchased(Carbon $start, Carbon $end, ?InvLocation $location = null): array
    {
        $data = $this->bought($location);
        $rows = app(PurchaseReport::class)->byItem($data['lines']);

        return ['rows' => $rows, 'total' => round($rows->sum('value'), 2),
            'columns' => ['SKU', 'Item', 'Category', 'Times bought', 'Quantity (base)', 'Base unit', 'Spent', 'Average price', 'Last price', 'Price per', 'Last bought', 'Suppliers'],
            'csv' => $rows->map(fn ($r) => [$r['item']->sku, $r['item']->name, $r['item']->category?->name, $r['times'], $r['qty'], $r['item']->base_unit,
                $r['value'], round($r['avg'], 4), round($r['last'], 4), $r['per'], $r['last_date']->toDateString(), $r['suppliers']])->all(),
        ] + $data;
    }

    private function prices(Carbon $start, Carbon $end, ?InvLocation $location = null): array
    {
        $data = $this->bought($location);
        if ($data['item']) {
            $history = $this->purchases($start, $end, $location);
            $all = app(PurchaseReport::class)->history($data['lines']);

            return ['charts' => ['rate' => ['type' => 'line', 'unit' => 'money', 'labels' => $all->map(fn ($r) => $r['date']->format('j M'))->all(),
                'series' => [['label' => 'Price', 'data' => $all->map(fn ($r) => round($r['rate'], 2))->all(), 'color' => self::SERIES]]]]] + $history;
        }
        $rows = app(PurchaseReport::class)->priceChanges($data['lines']);
        if ($data['filters']['show'] !== 'all') {
            $rows = $rows->filter(fn ($r) => $r['moves'] > 0)->values();
        }

        return ['rows' => $rows,
            'columns' => ['SKU', 'Item', 'Price per', 'First price', 'First bought', 'Latest price', 'Latest bought', 'Change %', 'Lowest', 'Highest', 'Times moved'],
            'csv' => $rows->map(fn ($r) => [$r['item']->sku, $r['item']->name, $r['per'], round($r['first'], 4), $r['first_date']->toDateString(),
                round($r['latest'], 4), $r['latest_date']->toDateString(), $r['change'], round($r['low'], 4), round($r['high'], 4), $r['moves']])->all(),
        ] + $data;
    }

    /** The purchase lines the three purchase reports share, with the filters that chose them. */
    private function bought(?InvLocation $location): array
    {
        $request = request();
        [$filters, $suppliers] = $this->dateFilters();
        // Limited: a department chosen is whom the goods were bought for, not where they were delivered.
        $limit = $this->limit();
        $limited = $limit->active();
        // An item is named only when it is one of theirs, or one bought for them.
        $item = $request->filled('item') ? InvItem::query()
            ->when($limited, fn ($q) => $q->where(fn ($w) => $limit->items($w)->orWhereIn('id', InvDocumentLine::select('item_id')
                ->whereIn('document_id', $limit->documents(InvDocument::query())->select('inv_documents.id')))))
            ->find((int) $request->query('item')) : null;

        return [
            'lines' => app(PurchaseReport::class)->lines($filters['from'], $filters['to'], $limited ? null : $location?->id,
                $filters['supplier'], $item ? '' : $filters['q'], $item?->id, $limited ? $this->at($location) : null),
            'filters' => $filters, 'item' => $item, 'suppliers' => $suppliers,
        ];
    }

    /** [the filters every dated report shares, suppliers to choose from] */
    private function dateFilters(): array
    {
        $request = request();
        $date = fn (string $key, string $default) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($key)) ? $request->query($key) : $default;

        return [[
            'from' => $date('from', now()->subMonths(2)->startOfMonth()->toDateString()), 'to' => $date('to', now()->toDateString()),
            'supplier' => (int) $request->query('supplier') ?: null, 'q' => trim((string) $request->query('q')), 'show' => (string) $request->query('show'),
        ], InvSupplier::notMerged()->orderBy('name')->pluck('name', 'id')];
    }

    /** Signed movement value per category group, optionally filtered. */
    private function valueByGroup(callable $filter, ?array $at = null)
    {
        $q = InvMovement::query()->when($at !== null, fn ($w) => $w->whereIn('inv_movements.location_id', $at))->join('inv_items as i', 'i.id', '=', 'inv_movements.item_id')
            ->join('inv_categories as c', 'c.id', '=', 'i.category_id')
            ->selectRaw('c.`group` as grp, sum(inv_movements.value) as v')->groupBy('c.group');
        $filter($q);
        return $q->pluck('v', 'grp')->map(fn ($v) => (float) $v);
    }

    private function consumption(Carbon $start, Carbon $end, ?InvLocation $location = null): array
    {
        $from = $start->toDateString();
        $to = $end->toDateString();
        // At one location (or a limited person's), stock moved in from other locations counts as arriving too.
        $at = $this->at($location);
        $inKinds = $at !== null ? ['purchase', 'opening', 'purchase_return', 'issue_in', 'issue_out', 'transfer_in', 'transfer_out']
            : ['purchase', 'opening', 'purchase_return'];
        $opening = $this->valueByGroup(fn ($q) => $q->where('moved_on', '<', $from), $at);
        $closing = $this->valueByGroup(fn ($q) => $q->where('moved_on', '<=', $to), $at);
        $in = $this->valueByGroup(fn ($q) => $q->whereBetween('moved_on', [$from, $to])->where(fn ($k) => $k->whereIn('kind', $inKinds)
            ->orWhere(fn ($w) => $w->where('kind', 'reversal')->whereIn('inv_movements.reason', $inKinds))), $at);
        $waste = $this->valueByGroup(fn ($q) => $q->whereBetween('moved_on', [$from, $to])->whereIn('kind', ['wastage', 'complimentary', 'count_variance']), $at);
        // Usage at one location follows the forecast rule (a kitchen uses what it receives).
        $usedAt = $at !== null ? UsageForecast::movements($start, $end, $at)->groupBy('c.group')
            ->selectRaw('c.`group` as grp, SUM(' . UsageForecast::usedSql('m.value') . ') as v')->pluck('v', 'grp')->map(fn ($v) => (float) $v) : null;
        $sales = $at !== null ? null : InvOutletSale::whereDate('month', $start->toDateString())->first();

        $rows = [];
        foreach (InvCategory::GROUPS as $key => $label) {
            $o = $opening[$key] ?? 0;
            $c = $closing[$key] ?? 0;
            $i = $in[$key] ?? 0;
            $used = round($usedAt ? ($usedAt[$key] ?? 0) : $o + $i - $c, 2);
            if (!$o && !$c && !$i && !$used) {
                continue;
            }
            $rows[$key] = ['label' => $label, 'opening' => $o, 'in' => $i, 'closing' => $c, 'used' => $used, 'loss' => -($waste[$key] ?? 0)];
        }
        $food = collect($rows)->only(['food'])->sum('used');
        $bev = collect($rows)->only(InvCategory::BAR_GROUPS)->sum('used');
        $pct = [
            'food' => $sales && $sales->food_sales > 0 ? round($food / $sales->food_sales * 100, 1) : null,
            'beverage' => $sales && $sales->beverage_sales > 0 ? round($bev / $sales->beverage_sales * 100, 1) : null,
        ];

        return [
            'rows' => $rows, 'sales' => $sales, 'pct' => $pct, 'food' => $food, 'bev' => $bev,
            'charts' => ['monthly' => $this->monthlyByGroupChart($at)],
            'columns' => ['Group', 'Opening value', $at !== null ? 'Arrivals' : 'Purchases', 'Closing value', 'Consumption', 'Of which wastage / variance'],
            'csv' => collect($rows)->map(fn ($r) => [$r['label'], $r['opening'], $r['in'], $r['closing'], $r['used'], $r['loss']])->values()->all(),
        ];
    }

    private function wastage(Carbon $start, Carbon $end, ?InvLocation $location = null): array
    {
        $at = $this->at($location);
        $moves = InvMovement::whereBetween('moved_on', [$start->toDateString(), $end->toDateString()])
            ->when($at !== null, fn ($q) => $q->whereIn('location_id', $at))
            ->whereIn('kind', ['wastage', 'complimentary', 'count_variance'])->with(['item', 'location'])->get();

        $byReason = $moves->groupBy(fn ($m) => $m->kind === 'count_variance' ? 'count_variance' : ($m->reason ?: 'other'))
            ->map(fn ($g, $r) => [
                'label' => $r === 'count_variance' ? 'Count variance' : (InvDocument::REASONS[$r] ?? ucfirst(str_replace('_', ' ', $r))),
                'value' => -round($g->sum('value'), 2), 'entries' => $g->pluck('document_id')->unique()->count(),
            ])->sortByDesc('value');
        $byItem = $moves->groupBy('item_id')->map(fn ($g) => [
            'item' => $g->first()->item, 'qty' => -$g->sum('qty'), 'value' => -round($g->sum('value'), 2),
            'locations' => $g->pluck('location.name')->unique()->implode(', '),
        ])->sortByDesc('value')->take(25);

        $last = $end->isFuture() ? Carbon::today() : $end;
        $perDay = $moves->groupBy(fn ($m) => $m->moved_on->toDateString())->map(fn ($g) => -round($g->sum('value'), 2));
        $labels = [];
        $daily = [];
        for ($d = $start->copy(); $d <= $last; $d->addDay()) {
            $labels[] = $d->format('j M');
            $daily[] = $perDay[$d->toDateString()] ?? 0;
        }

        return [
            'byReason' => $byReason, 'byItem' => $byItem, 'total' => -round($moves->sum('value'), 2),
            'charts' => [
                'daily' => ['type' => 'bar', 'unit' => 'money', 'labels' => $labels,
                    'series' => [['label' => 'Lost', 'data' => $daily, 'color' => self::SERIES]]],
                'reasons' => ['type' => 'bar', 'horizontal' => true, 'unit' => 'money', 'labels' => $byReason->pluck('label')->values()->all(),
                    'series' => [['label' => 'Lost', 'data' => $byReason->pluck('value')->values()->all(), 'color' => self::SERIES]]],
            ],
            'columns' => ['Item', 'Quantity lost (base)', 'Value', 'Locations'],
            'csv' => $byItem->map(fn ($r) => [$r['item']->name, $r['qty'], $r['value'], $r['locations']])->values()->all(),
        ];
    }

    private function bar_yield(Carbon $start, Carbon $end, ?InvLocation $location = null): array
    {
        $at = $this->at($location);
        $lines = InvDocumentLine::whereHas('document', fn ($q) => $q->where('type', 'bar_sheet')->where('status', 'posted')
            ->when($at !== null, fn ($w) => $w->whereIn('from_location_id', $at))
            ->whereBetween('doc_date', [$start->toDateString(), $end->toDateString()]))->with('item')->get();

        $rows = $lines->groupBy('item_id')->map(function ($g) {
            $item = $g->first()->item;
            $sold = $g->sum('qty');
            $revenue = $g->sum(fn ($l) => (float) $l->sold_small * (float) $item->sale_price_small + (float) $l->sold_large * (float) $item->sale_price_large);
            $cost = $g->sum(fn ($l) => $l->qty * $l->unit_cost);
            $variance = $g->sum('variance_qty');
            return [
                'item' => $item, 'sold' => $sold, 'small' => $g->sum('sold_small'), 'large' => $g->sum('sold_large'),
                'revenue' => round($revenue, 2), 'cost' => round($cost, 2), 'pour' => $revenue > 0 ? round($cost / $revenue * 100, 1) : null,
                'variance' => $variance, 'variance_value' => round($g->sum(fn ($l) => $l->variance_qty * $l->unit_cost), 2),
            ];
        })->sortBy(fn ($r) => $r['item']->name)->values();

        $revenue = $rows->sum('revenue');
        $byVariance = $rows->sortBy('variance_value')->values();
        return [
            'rows' => $rows, 'revenue' => $revenue, 'cost' => $rows->sum('cost'),
            'charts' => ['variance' => ['type' => 'bar', 'horizontal' => true, 'unit' => 'money',
                'labels' => $byVariance->map(fn ($r) => $r['item']->name)->all(),
                'series' => [['label' => 'Variance value', 'data' => $byVariance->pluck('variance_value')->all(), 'color' => self::SERIES,
                    'colors' => $byVariance->map(fn ($r) => $r['variance_value'] < 0 ? self::NEGATIVE : self::SERIES)->all()]]]],
            'pour' => $revenue > 0 ? round($rows->sum('cost') / $revenue * 100, 1) : null,
            'columns' => ['Item', 'Small pegs', 'Large pegs', 'Sold (base)', 'Expected revenue', 'Cost', 'Pour cost %', 'Variance (base)', 'Variance value'],
            'csv' => $rows->map(fn ($r) => [$r['item']->name, $r['small'], $r['large'], $r['sold'], $r['revenue'], $r['cost'], $r['pour'], $r['variance'], $r['variance_value']])->all(),
        ];
    }

    private function valuation(Carbon $start, Carbon $end, ?InvLocation $location = null): array
    {
        $at = $this->at($location);
        $locations = $location ? collect([$location]) : $this->limit()->locations(InvLocation::ordered()->get());
        $rows = InvBalance::when($at !== null, fn ($q) => $q->whereIn('inv_balances.location_id', $at))->join('inv_items as i', 'i.id', '=', 'inv_balances.item_id')
            ->join('inv_categories as c', 'c.id', '=', 'i.category_id')
            ->selectRaw('c.`group` as grp, inv_balances.location_id, sum(inv_balances.value) as v')
            ->groupBy('c.group', 'inv_balances.location_id')->get();
        $grid = [];
        foreach ($rows as $r) {
            $grid[$r->grp][$r->location_id] = (float) $r->v;
        }
        return [
            'locations' => $locations, 'grid' => $grid,
            'total' => (float) InvBalance::when($at !== null, fn ($q) => $q->whereIn('location_id', $at))->sum('value'),
            'charts' => ['trend' => $this->valueTrendChart(90, $at)],
            'columns' => array_merge(['Group'], $locations->pluck('name')->all(), ['Total']),
            'csv' => collect($grid)->map(fn ($byLoc, $g) => array_merge([InvCategory::GROUPS[$g] ?? $g],
                $locations->map(fn ($l) => $byLoc[$l->id] ?? 0)->all(), [array_sum($byLoc)]))->values()->all(),
        ];
    }

    private function forecast(Carbon $start, Carbon $end, ?InvLocation $location = null): array
    {
        $forecast = app(UsageForecast::class);
        $rows = collect($forecast->itemForecasts($location?->id));
        $monthly = $forecast->monthlyUsage(6, $location?->id);

        // Monthly totals: what was used, and the projection for the rest of this month and next month.
        $n = count($monthly['labels']);
        $used = array_fill(0, $n, 0.0);
        $projected = array_fill(0, $n, 0.0);
        foreach ($monthly['groups'] as $g => $label) {
            foreach ($monthly['actual'][$g] as $i => $v) {
                $used[$i] += $v;
            }
            $projected[$n - 1] += $monthly['projected'][$g][$n - 1] - $monthly['actual'][$g][$n - 1];
        }
        $used[] = 0;
        $projected[] = array_sum($monthly['next']);
        $labels = $monthly['labels'];
        $labels[] = $monthly['next_label'];

        $soonest = $rows->filter(fn ($r) => $r['days_cover'] !== null)->sortBy('days_cover')->take(12)->values();

        return [
            'rows' => $rows,
            'counts' => $rows->countBy('status')->all(),
            'next30' => round($rows->sum('next_30_value'), 2),
            'charts' => [
                'monthly' => ['type' => 'bar', 'stacked' => true, 'unit' => 'money', 'labels' => array_map(fn ($l) => $l, $labels),
                    'series' => [
                        ['label' => 'Used', 'data' => array_map(fn ($v) => round($v, 2), $used), 'color' => self::SERIES],
                        ['label' => 'Projected', 'data' => array_map(fn ($v) => round(max(0, $v), 2), $projected), 'color' => self::PROJECTED],
                    ]],
                'cover' => ['type' => 'bar', 'horizontal' => true, 'unit' => 'days', 'decimals' => 1,
                    'labels' => $soonest->map(fn ($r) => $r['item']->name)->all(),
                    'series' => [['label' => 'Days of stock left', 'data' => $soonest->pluck('days_cover')->all(), 'color' => self::SERIES]]],
            ],
            'columns' => ['Item', 'Category', 'Used last 28 days (base)', 'Per day (base)', 'Trend %', 'In stock (base)', 'On order (base)',
                'Days left', 'Runs out', 'Next 30 days (base)', 'Next 30 days value', 'Status'],
            'csv' => $rows->map(fn ($r) => [$r['item']->name, $r['item']->category?->name, $r['used'], $r['per_day'], $r['trend_pct'],
                $r['on_hand'], $r['on_order'], $r['days_cover'], $r['runs_out']?->toDateString(), $r['next_30'], $r['next_30_value'],
                $r['status']])->all(),
        ];
    }

    private function loss(Carbon $start, Carbon $end, ?InvLocation $location = null): array
    {
        $to = $end->isFuture() ? Carbon::today() : $end->copy()->startOfDay();
        $watch = app(LossWatch::class);
        $at = $this->at($location);
        $flagged = collect($watch->flagged($start, $to, $at));
        $staff = $watch->byStaff($start, $to, $at);
        $weekly = $watch->weeklyShortage(12, $to, $at);

        return [
            'flagged' => $flagged, 'staff' => $staff, 'to' => $to,
            'high' => $flagged->filter(fn ($r) => collect($r['signals'])->contains('level', 'high'))->count(),
            'missing' => $watch->shortageValue($start, $to, $at),
            'writeoffs' => round(collect($staff)->sum('value'), 2),
            'charts' => ['weekly' => ['type' => 'bar', 'unit' => 'money', 'labels' => $weekly['labels'],
                'series' => [['label' => 'Found missing', 'data' => $weekly['values'], 'color' => self::SERIES]]]],
            'columns' => ['Item', 'Category', 'Score', 'Signals', 'Value at risk'],
            'csv' => $flagged->map(fn ($r) => [$r['item']->name, $r['item']->category?->name, $r['score'],
                implode('; ', array_map(fn ($s) => strtoupper($s['level']) . ': ' . $s['text'], $r['signals'])), $r['at_risk']])->all(),
        ];
    }

    /**
     * Per department (DepartmentReport): ordered for it, received from those orders, issued to it by hand,
     * used, still pending and in stock. With a location: that department's items and its orders.
     */
    private function departments(Carbon $start, Carbon $end, ?InvLocation $location = null): array
    {
        $report = app(DepartmentReport::class);
        $rows = collect($report->summary($start, $end))->filter(fn ($r) => $this->limit()->has($r['location']->id))->values();
        $chartRows = $rows->filter(fn ($r) => $r['used'] > 0)->sortByDesc('used')->values();
        $charts = $chartRows->isEmpty() ? [] : ['used' => ['type' => 'bar', 'horizontal' => true, 'unit' => 'money',
            'labels' => $chartRows->pluck('name')->all(),
            'series' => [['label' => 'Used', 'data' => $chartRows->pluck('used')->all(), 'color' => self::SERIES]]]];

        if (!$location) {
            return [
                'rows' => $rows, 'charts' => $charts,
                'totals' => collect(['ordered', 'from_orders', 'issued', 'used', 'wasted', 'pending', 'on_hand'])->mapWithKeys(fn ($k) => [$k => round($rows->sum($k), 2)])->all(),
                'columns' => ['Department', 'Type', 'Ordered', 'Received from orders', 'Issued from stores', 'Used', 'Damaged / wasted', 'Pending on orders', 'In stock now'],
                'csv' => $rows->map(fn ($r) => [$r['name'], $r['type'], $r['ordered'], $r['from_orders'], $r['issued'], $r['used'], $r['wasted'], $r['pending'], $r['on_hand']])->all(),
            ];
        }

        $items = collect($report->items($location, $start, $end));
        // Limited: an item that is only sitting in stock, with nothing recorded, follows the item rule like Stock on hand.
        if ($this->limit()->active()) {
            $seen = $this->limit()->items(InvItem::query())->pluck('id')->flip();
            $items = $items->filter(fn ($r) => isset($seen[$r['item']->id])
                || $r['ordered'] || $r['from_orders'] || $r['issued'] || $r['used'] || $r['wasted'] || $r['pending'])->values();
        }
        return [
            'row' => $rows->firstWhere('location.id', $location->id),
            'items' => $items, 'orders' => $report->orders($location, $start, $end), 'charts' => [],
            'columns' => ['Item', 'Category', 'Base unit', 'Ordered', 'Received from orders', 'Issued from stores', 'Used', 'Used value',
                'Damaged / wasted', 'Damaged / wasted value', 'Pending on orders', 'In stock now', 'Stock value'],
            'csv' => $items->map(fn ($r) => [$r['item']->name, $r['item']->category?->name, $r['item']->base_unit, $r['ordered'], $r['from_orders'],
                $r['issued'], $r['used'], $r['used_value'], $r['wasted'], $r['wasted_value'], $r['pending'], $r['on_hand'], $r['on_hand_value']])->all(),
        ];
    }

    /** Value used per category group: last 6 months, the rest of this month and next month projected. */
    private function monthlyByGroupChart(?array $at = null): array
    {
        $m = app(UsageForecast::class)->monthlyUsage(6, $at);
        $n = count($m['labels']);
        $labels = $m['labels'];
        $labels[$n - 1] .= ' (so far)';
        $labels[] = $m['next_label'] . ' (projected)';

        $series = [];
        $rest = array_fill(0, $n + 1, 0.0);
        foreach ($m['groups'] as $g => $label) {
            $data = $m['actual'][$g];
            $data[] = $m['next'][$g];
            $rest[$n - 1] += $m['projected'][$g][$n - 1] - $m['actual'][$g][$n - 1];
            if (!array_filter($data)) {
                continue;
            }
            $color = self::GROUP_COLORS[$g] ?? self::SERIES;
            $colors = array_fill(0, $n, $color);
            $colors[] = $color . '66';
            $series[] = ['label' => $label, 'data' => $data, 'color' => $color, 'colors' => $colors];
        }
        $rest = array_map(fn ($v) => round(max(0, $v), 2), $rest);
        if (array_filter($rest)) {
            $series[] = ['label' => 'Rest of this month (projected)', 'data' => $rest, 'color' => self::NEUTRAL];
        }

        return ['type' => 'bar', 'stacked' => true, 'unit' => 'money', 'labels' => $labels, 'series' => $series];
    }

    /** Total stock value at the end of each of the last $days days, worked back from today's balances. */
    private function valueTrendChart(int $days, ?array $at = null): array
    {
        $today = Carbon::today();
        $since = $today->copy()->subDays($days - 1);
        $net = InvMovement::where('moved_on', '>', $since->toDateString())
            ->when($at !== null, fn ($q) => $q->whereIn('location_id', $at))
            ->groupBy('moved_on')->selectRaw('moved_on, sum(value) as v')->pluck('v', 'moved_on')
            ->mapWithKeys(fn ($v, $d) => [Carbon::parse($d)->toDateString() => (float) $v]);

        $value = (float) InvBalance::when($at !== null, fn ($q) => $q->whereIn('location_id', $at))->sum('value') - $net->filter(fn ($v, $d) => $d > $today->toDateString())->sum();
        $points = [];
        for ($d = $today->copy(); $d >= $since; $d->subDay()) {
            $points[$d->format('j M')] = round($value, 2);
            $value -= $net[$d->toDateString()] ?? 0;
        }
        $points = array_reverse($points, true);

        return ['type' => 'line', 'unit' => 'money', 'labels' => array_keys($points),
            'series' => [['label' => 'Stock value', 'data' => array_values($points), 'color' => self::SERIES]]];
    }
}
