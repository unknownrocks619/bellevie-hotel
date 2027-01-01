<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Models\ExchangeRate;
use App\Services\Inventory\ExchangeRates;
use App\Services\Inventory\StockException;
use Carbon\Carbon;
use App\Models\InvCategory;
use App\Models\InvDocument;
use App\Models\InvLocation;
use App\Models\InvOutletSale;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Locations, categories, monthly outlet sales (for cost %), inventory rules (settings) and opening stock. */
class SetupController extends InventoryController
{
    public const RULES = [
        'inventory_po_approval_limit' => ['Purchase orders above this total need approval (hotel currency)', 10000],
        'inventory_wastage_approval_value' => ['Wastage entries above this value need approval (hotel currency)', 5000],
        'inventory_variance_alert_value' => ['Flag a count variance above (hotel currency)', 2000],
        'inventory_writeoff_alert_pct' => ['Flag an item when wastage and giveaways pass this share of its usage (%)', 10],
        'inventory_price_alert_pct' => ['Warn when a received price differs from the PO by more than (%)', 15],
        'inventory_peg_small_ml' => ['Default small peg (ml)', 30],
        'inventory_peg_large_ml' => ['Default large peg (ml)', 60],
    ];

    /** Tax rules shown as two plain choices each (stored as 0 / 1). "VAT" in the text is shown as the tax label from Settings. */
    public const VAT_CHOICES = [
        'inventory_prices_include_vat' => [
            'title' => 'Prices on purchase orders',
            'hint' => 'The default for new orders. Each order can still be switched; existing orders keep theirs.',
            'options' => [
                0 => ['Before VAT', 'VAT is added on top of the price. 100 at 16% = 116 to pay.'],
                1 => ['Include VAT', 'The price already includes VAT. 116 at 16% = 100 + 16 VAT.'],
            ],
        ],
        'inventory_vat_in_cost' => [
            'title' => 'VAT paid on purchases',
            'hint' => 'Decides what stock is valued at.',
            'options' => [
                0 => ['Claimed back', 'The hotel recovers purchase VAT, so stock is valued without it.'],
                1 => ['Not claimed back', 'VAT is a real cost to the hotel, so it is added to the stock value.'],
            ],
        ],
    ];

    private static function withTaxLabel(array $choice): array
    {
        $label = Setting::vatLabel();
        array_walk_recursive($choice, function (&$text) use ($label) {
            $text = is_string($text) ? preg_replace('/\bVAT\b/', $label, $text) : $text;
        });
        return $choice;
    }

    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), ['locations', 'categories', 'sales', 'rules', 'currencies'], true) ? $request->query('tab') : 'locations';
        // Limited: the settings are the hotel's, but how much another location holds is not theirs to see.
        $limit = $this->limit();
        $locations = InvLocation::ordered()->withCount('balances as items_count')->get();
        $locations->each(fn (InvLocation $l) => $limit->has($l->id) ?: $l->items_count = null);

        return view('admin.inventory.setup.index', [
            'tab' => $tab,
            'locations' => $locations,
            'categories' => InvCategory::ordered()->withCount('items')->get(),
            'sales' => InvOutletSale::orderByDesc('month')->take(12)->get(),
            'rules' => collect(self::RULES)->map(fn ($r, $k) => ['label' => $r[0], 'value' => Setting::get($k, $r[1])]),
            'taxRates' => \App\Models\InvPurchaseOrder::taxRates(),
            'vatChoices' => collect(self::VAT_CHOICES)->map(fn ($c, $k) => self::withTaxLabel($c) + ['value' => (int) (float) Setting::get($k, 0)]),
            'openings' => $limit->documents(InvDocument::query())->where('type', 'opening')->latest('id')->take(10)->with('toLocation')->get(),
            'canEdit' => $this->can('inventory_setup', 'edit'),
            'rates' => $tab === 'currencies' ? $this->latestRates() : collect(),
            'rateSync' => [
                'synced_at' => Setting::get('exchange_rates_synced_at'), 'checked_at' => Setting::get('exchange_rates_checked_at'),
                'error' => Setting::get('exchange_rates_error'),
            ],
            'currencyNames' => ExchangeRates::CURRENCIES,
        ]);
    }

    /** Latest rate per currency, with what 1 unit is worth in the hotel currency today. */
    private function latestRates()
    {
        $rates = app(ExchangeRates::class);
        // Each currency's newest day (looking back a year is plenty: the BCC publishes daily).
        return ExchangeRate::where('rate_date', '>=', Carbon::today()->subYear())->orderByDesc('rate_date')->get()
            ->unique('currency')
            ->sortBy(fn ($r) => [$r->currency === $rates->home() ? 0 : 1, $r->currency])
            ->map(fn ($r) => ['rate' => $r, 'in_home' => $rates->rateOrNull($r->currency)])->values();
    }

    /** Fetch today's official rates from the Banque Centrale du Congo. */
    public function syncRates()
    {
        try {
            $result = app(ExchangeRates::class)->sync();
        } catch (StockException $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->route('admin.inventory.setup.index', ['tab' => 'currencies'])
            ->with('success', "{$result['count']} official rates saved for " . Carbon::parse($result['date'])->format('j M Y') . '.');
    }

    /** Type a rate in by hand (e.g. when the BCC site is down). */
    public function storeRate(Request $request)
    {
        $data = $request->validate([
            'rate_date' => 'required|date|before_or_equal:today',
            'currency' => ['required', Rule::in(array_diff(array_keys(ExchangeRates::CURRENCIES), [ExchangeRates::BASE]))],
            'cdf_per_unit' => 'required|numeric|gt:0',
        ]);
        ExchangeRate::updateOrCreate(['rate_date' => $data['rate_date'], 'currency' => $data['currency']],
            ['cdf_per_unit' => $data['cdf_per_unit'], 'buy' => null, 'sell' => null, 'source' => 'manual', 'created_by' => $this->user()->id]);
        return redirect()->route('admin.inventory.setup.index', ['tab' => 'currencies'])
            ->with('success', "Rate for {$data['currency']} on " . Carbon::parse($data['rate_date'])->format('j M Y') . ' saved.');
    }

    public function storeLocation(Request $request)
    {
        $location = InvLocation::create($this->location($request));
        $this->singleDefault($location);
        return redirect()->route('admin.inventory.setup.index', ['tab' => 'locations'])->with('success', "{$location->name} added.");
    }

    public function updateLocation(Request $request, InvLocation $location)
    {
        $location->update($this->location($request, $location));
        $this->singleDefault($location);
        return redirect()->route('admin.inventory.setup.index', ['tab' => 'locations'])->with('success', "{$location->name} saved.");
    }

    public function storeCategory(Request $request)
    {
        $category = InvCategory::create($this->category($request));
        if ($request->expectsJson()) {
            // Added from the item form's category dropdown
            return response()->json($category->only(['id', 'name', 'group']), 201);
        }
        return redirect()->route('admin.inventory.setup.index', ['tab' => 'categories'])->with('success', "{$category->name} added.");
    }

    public function updateCategory(Request $request, InvCategory $category)
    {
        $category->update($this->category($request, $category));
        return redirect()->route('admin.inventory.setup.index', ['tab' => 'categories'])->with('success', "{$category->name} saved.");
    }

    public function storeSales(Request $request)
    {
        $data = $request->validate([
            'month' => 'required|date_format:Y-m', 'food_sales' => 'required|numeric|min:0', 'beverage_sales' => 'required|numeric|min:0',
        ]);
        InvOutletSale::updateOrCreate(['month' => $data['month'] . '-01'], [
            'food_sales' => $data['food_sales'], 'beverage_sales' => $data['beverage_sales'], 'created_by' => $this->user()->id,
        ]);
        return redirect()->route('admin.inventory.setup.index', ['tab' => 'sales'])->with('success', 'Outlet sales saved.');
    }

    public function updateRules(Request $request)
    {
        $data = $request->validate(collect(self::RULES)->map(fn () => 'required|numeric|min:0')->all() + [
            'inventory_prices_include_vat' => 'required|in:0,1',
            'inventory_vat_in_cost' => 'required|in:0,1',
            'inventory_tax_rates' => 'required|array|min:1|max:10',
            'inventory_tax_rates.*' => 'required|numeric|min:0|max:100',
        ], [
            'inventory_tax_rates.required' => 'Keep at least one tax rate (0% for no ' . Setting::vatLabel() . ').',
            'inventory_tax_rates.*.numeric' => 'Each tax rate must be a number.',
            'inventory_tax_rates.*.max' => 'A tax rate can\'t be more than 100%.',
        ]);
        $rates = collect($data['inventory_tax_rates'])->map(fn ($r) => (float) $r)->unique()->sort()->values();
        $data['inventory_tax_rates'] = $rates->map(fn ($r) => rtrim(rtrim(number_format($r, 2, '.', ''), '0'), '.'))->implode(',');
        foreach ($data as $key => $value) {
            Setting::set($key, $value, 'inventory');
        }
        return redirect()->route('admin.inventory.setup.index', ['tab' => 'rules'])->with('success', 'Inventory rules saved.');
    }

    private function location(Request $request, ?InvLocation $location = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('inv_locations', 'name')->ignore($location?->id)],
            'type' => ['required', Rule::in(array_keys(InvLocation::TYPES))], 'sort_order' => 'nullable|integer|min:0',
        ]);
        foreach (['allows_negative', 'is_default_store', 'is_active'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        $data['sort_order'] = $data['sort_order'] ?? 0;
        return $data;
    }

    private function singleDefault(InvLocation $location): void
    {
        if ($location->is_default_store) {
            InvLocation::where('id', '!=', $location->id)->update(['is_default_store' => false]);
        }
    }

    private function category(Request $request, ?InvCategory $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('inv_categories', 'name')->ignore($category?->id)], 'group' => ['required', Rule::in(array_keys(InvCategory::GROUPS))], 'sort_order' => 'nullable|integer|min:0',
        ]);
        $data['is_active'] = $request->expectsJson() ? true : $request->boolean('is_active');
        $data['sort_order'] = $data['sort_order'] ?? ((int) InvCategory::max('sort_order') + 1);
        return $data;
    }
}
