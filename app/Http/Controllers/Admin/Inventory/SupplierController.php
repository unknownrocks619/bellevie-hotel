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
        $suppliers = InvSupplier::query()
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%' . $request->q . '%')->orWhere('contact_person', 'like', '%' . $request->q . '%')->orWhere('phone', 'like', '%' . $request->q . '%')))
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false), fn ($q) => $q->where('is_active', true))
            ->withCount(['items', 'purchaseOrders as open_orders_count' => fn ($q) => $q->whereIn('status', InvPurchaseOrder::OPEN)])
            ->orderBy('name')->paginate(50)->withQueryString();

        $spend = InvDocument::where('type', 'purchase')->where('status', 'posted')->where('doc_date', '>=', now()->subDays(90)->toDateString())
            ->selectRaw('supplier_id, sum(total_value) as v, max(doc_date) as last')->groupBy('supplier_id')->get()->keyBy('supplier_id');

        return view('admin.inventory.suppliers.index', ['suppliers' => $suppliers, 'spend' => $spend, 'seeCosts' => $this->seeCosts()]);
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
        $supplier = InvSupplier::create($this->validated($request));
        return redirect()->route('admin.inventory.suppliers.index')->with('success', "{$supplier->name} added.");
    }

    public function edit(InvSupplier $supplier)
    {
        $insights = app(SupplierInsights::class);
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
