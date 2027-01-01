<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Models\InvDocument;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Services\Inventory\ExchangeRates;
use App\Services\Inventory\SupplierInsights;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupplierController extends InventoryController
{
    use ImportsCsv;

    protected function importConfig(): array
    {
        return [
            'what' => 'suppliers', 'singular' => 'supplier', 'title' => 'Import suppliers', 'columns' => \App\Services\Inventory\SupplierImporter::COLUMNS,
            'withDate' => false,
            'examples' => [
                ['Grain Co', 'Jean Mukendi', '+243 81 000 0000', 'orders@grainco.example', 'A1234567', 'CDF', 'Kinshasa, Gombe', 'Delivers Tuesdays'],
                ['Spirits Ltd', '', '', '', '', 'USD', '', ''],
            ],
            'runner' => fn (string $path, Request $r) => app(\App\Services\Inventory\SupplierImporter::class)->import($path),
        ];
    }

    public function index(Request $request)
    {
        $suppliers = InvSupplier::query()->notMerged()
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%' . $request->q . '%')->orWhere('contact_person', 'like', '%' . $request->q . '%')->orWhere('phone', 'like', '%' . $request->q . '%')))
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false), fn ($q) => $q->where('is_active', true))
            ->withCount(['items' => fn ($q) => $this->limit()->items($q), 'purchaseOrders as open_orders_count' => fn ($q) => $this->limit()->orders($q->whereIn('status', InvPurchaseOrder::OPEN))])
            ->orderBy('name')->paginate(50)->withQueryString();

        $limit = $this->limit();
        $recent = InvDocument::where('type', 'purchase')->where('status', 'posted')->where('doc_date', '>=', now()->subDays(90)->toDateString());
        // Limited: what was bought for their departments only.
        $spend = $limit->active()
            ? $limit->trimEach($limit->documents($recent)->with('lines')->get())
                ->groupBy('supplier_id')->map(fn ($g) => (object) ['v' => $g->sum('total_value'), 'last' => $g->max('doc_date')])
            : $recent->selectRaw('supplier_id, sum(total_value) as v, max(doc_date) as last')->groupBy('supplier_id')->get()->keyBy('supplier_id');

        return view('admin.inventory.suppliers.index', ['suppliers' => $suppliers, 'spend' => $spend, 'seeCosts' => $this->seeCosts(),
            'mergeable' => InvSupplier::notMerged()->orderBy('name')->get(['id', 'name', 'is_active'])]);
    }

    /** One supplier entered twice: move everything to the one that is kept. */
    public function merge(Request $request, \App\Services\Inventory\SupplierMerge $merger)
    {
        $data = $request->validate(['from' => 'required|exists:inv_suppliers,id', 'into' => 'required|exists:inv_suppliers,id'],
            [], ['from' => 'supplier to remove', 'into' => 'supplier to keep']);
        $from = InvSupplier::findOrFail($data['from']);
        $into = InvSupplier::findOrFail($data['into']);
        $moved = $merger->merge($from, $into);

        $said = "Merged {$from->name} into {$into->name}: {$moved['orders']} purchase orders, {$moved['entries']} stock entries and {$moved['items']} items moved";
        app(\App\Services\HistoryRecorder::class)->describeAs(\Illuminate\Support\Str::limit($said, 240));

        return redirect()->route('admin.inventory.suppliers.index')->with('success', "{$said}.");
    }

    public function create()
    {
        return view('admin.inventory.suppliers.form', [
            'supplier' => new InvSupplier(['is_active' => true]), 'currencies' => ExchangeRates::CURRENCIES,
            'home' => app(ExchangeRates::class)->home(), 'insight' => [],
        ]);
    }

    public function store(Request $request)
    {
        if ($request->expectsJson()) {
            return $this->quickStore($request);
        }
        $supplier = InvSupplier::create($this->validated($request));
        return redirect()->route('admin.inventory.suppliers.index')->with('success', "{$supplier->name} added.");
    }

    /** "Add new supplier" inside a supplier picker: a name only; an existing one of that name is picked instead. */
    private function quickStore(Request $request)
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $request->validate(['name' => 'required|string|max:255'])['name']));
        $supplier = InvSupplier::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
        $supplier = $supplier?->mergedInto ?? $supplier;
        $added = !$supplier;
        if ($added) {
            $supplier = InvSupplier::create(['name' => $name, 'is_active' => true]);
        } elseif (!$supplier->is_active) {
            return response()->json(['message' => "{$supplier->name} is switched off. Switch it on under Suppliers to use it."], 422);
        }

        return response()->json([
            'id' => $supplier->id, 'name' => $supplier->name,
            'currency' => strtoupper($supplier->currency ?: app(ExchangeRates::class)->home()),
        ], $added ? 201 : 200);
    }

    public function edit(InvSupplier $supplier)
    {
        $insights = app(SupplierInsights::class)->within($this->limit());
        $show = collect(SupplierInsights::SECTIONS)->filter(fn ($extra) => $this->can('inventory_purchases', $extra));
        return view('admin.inventory.suppliers.form', [
            'supplier' => $supplier, 'currencies' => ExchangeRates::CURRENCIES, 'home' => app(ExchangeRates::class)->home(),
            'insight' => [
                'spend' => $show->has('spend') ? $insights->spend($supplier) : null,
                'delivery' => $show->has('delivery') ? $insights->delivery($supplier) : null,
                'prices' => $show->has('prices') ? $insights->prices($supplier) : null,
                'orders' => $show->has('orders') ? $insights->recentOrders($supplier) : null,
            ],
            'insightCurrency' => $insights->currency($supplier),
        ]);
    }

    public function update(Request $request, InvSupplier $supplier)
    {
        $supplier->update($this->validated($request));
        return redirect()->route('admin.inventory.suppliers.index')->with('success', "{$supplier->name} saved.");
    }

    public function destroy(InvSupplier $supplier)
    {
        if ($supplier->purchaseOrders()->exists() || $supplier->documents()->exists()) {
            $supplier->update(['is_active' => false]);
            return redirect()->route('admin.inventory.suppliers.index')->with('success', "{$supplier->name} has orders on record, so it was deactivated.");
        }
        $supplier->delete();
        return redirect()->route('admin.inventory.suppliers.index')->with('success', "{$supplier->name} deleted.");
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'contact_person' => 'nullable|string|max:255', 'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255', 'pan_number' => 'nullable|string|max:50', 'currency' => ['nullable', Rule::in(array_keys(ExchangeRates::CURRENCIES))], 'address' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:2000',
        ]);
        $data['is_active'] = $request->boolean('is_active');
        return $data;
    }
}
