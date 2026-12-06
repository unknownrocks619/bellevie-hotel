@extends('layouts.admin')
@section('page-title', 'Inventory Setup')
@section('content')
@include('admin.inventory._assets')
@php use App\Models\InvCategory; use App\Models\InvLocation; @endphp
<div class="iv">
    <div class="iv-head has-ic">
        <div>@include('admin.inventory._head-icon')<div class="iv-crumb">Inventory</div><h1 class="iv-title">Setup</h1>
            <div class="iv-sub">Where stock is kept, how items are grouped, the rules, and monthly outlet sales for cost %.</div></div>
        <div class="iv-actions">@canroute('admin.inventory.opening.create')<a class="iv-btn iv-btn-gold" href="{{ route('admin.inventory.opening.create') }}"><i class="bi bi-box2"></i> Enter opening stock</a>@endcanroute</div>
    </div>
    <nav class="iv-tabs">
        @foreach(['locations' => 'Locations', 'categories' => 'Categories', 'rules' => 'Rules', 'sales' => 'Outlet sales', 'currencies' => 'Currencies'] as $k => $l)
            <a href="{{ route('admin.inventory.setup.index', ['tab' => $k]) }}" class="{{ $tab === $k ? 'on' : '' }}">{{ $l }}</a>
        @endforeach
    </nav>

    @if($tab === 'locations')
        <div class="iv-card iv-scroll"><table class="iv-t">
            <thead><tr><th>Name</th><th>Type</th><th>Order</th><th>Main store</th><th>May go below zero</th><th>Active</th><th class="n">Items</th><th></th></tr></thead>
            <tbody>
            @foreach($locations as $l)
                <tr><form method="POST" action="{{ route('admin.inventory.setup.locations.update', $l) }}">@csrf @method('PUT')
                    <td><input class="form-control form-control-sm" name="name" value="{{ $l->name }}" required @disabled(!$canEdit) aria-label="Name"></td>
                    <td><select class="form-select form-select-sm" name="type" @disabled(!$canEdit) aria-label="Type">@foreach(InvLocation::TYPES as $k => $t)<option value="{{ $k }}" @selected($l->type === $k)>{{ $t }}</option>@endforeach</select></td>
                    <td><input class="form-control form-control-sm" style="width:64px" type="number" min="0" name="sort_order" value="{{ $l->sort_order }}" @disabled(!$canEdit) aria-label="Order"></td>
                    <td><input type="checkbox" name="is_default_store" value="1" @checked($l->is_default_store) @disabled(!$canEdit) aria-label="Main store"></td>
                    <td><input type="checkbox" name="allows_negative" value="1" @checked($l->allows_negative) @disabled(!$canEdit) aria-label="May go below zero"></td>
                    <td><input type="checkbox" name="is_active" value="1" @checked($l->is_active) @disabled(!$canEdit) aria-label="Active"></td>
                    <td class="n">{{ $l->items_count }}</td>
                    <td>@if($canEdit)<button class="iv-btn iv-btn-sm">Save</button>@endif</td>
                </form></tr>
            @endforeach
            @if($canEdit)
                <tr><form method="POST" action="{{ route('admin.inventory.setup.locations.store') }}">@csrf
                    <td><input class="form-control form-control-sm" name="name" placeholder="New location" required aria-label="New location name"></td>
                    <td><select class="form-select form-select-sm" name="type" aria-label="Type">@foreach(InvLocation::TYPES as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach</select></td>
                    <td><input class="form-control form-control-sm" style="width:64px" type="number" min="0" name="sort_order" value="{{ $locations->count() + 1 }}" aria-label="Order"></td>
                    <td><input type="checkbox" name="is_default_store" value="1" aria-label="Main store"></td><td><input type="checkbox" name="allows_negative" value="1" aria-label="May go below zero"></td>
                    <td><input type="checkbox" name="is_active" value="1" checked aria-label="Active"></td><td></td>
                    <td><button class="iv-btn iv-btn-gold iv-btn-sm">Add</button></td>
                </form></tr>
            @endif
            </tbody>
        </table></div>
        <p class="muted">"May go below zero" suits places like a banquet kitchen where stock is used before the issue is typed. Elsewhere a shortage blocks posting.</p>

    @elseif($tab === 'categories')
        <div class="iv-card iv-scroll"><table class="iv-t">
            <thead><tr><th>Name</th><th>Report group</th><th>Order</th><th>Active</th><th class="n">Items</th><th></th></tr></thead>
            <tbody>
            @foreach($categories as $c)
                <tr><form method="POST" action="{{ route('admin.inventory.setup.categories.update', $c) }}">@csrf @method('PUT')
                    <td><input class="form-control form-control-sm" name="name" value="{{ $c->name }}" required @disabled(!$canEdit) aria-label="Name"></td>
                    <td><select class="form-select form-select-sm" name="group" @disabled(!$canEdit) aria-label="Group">@foreach(InvCategory::GROUPS as $k => $g)<option value="{{ $k }}" @selected($c->group === $k)>{{ $g }}</option>@endforeach</select></td>
                    <td><input class="form-control form-control-sm" style="width:64px" type="number" min="0" name="sort_order" value="{{ $c->sort_order }}" @disabled(!$canEdit) aria-label="Order"></td>
                    <td><input type="checkbox" name="is_active" value="1" @checked($c->is_active) @disabled(!$canEdit) aria-label="Active"></td>
                    <td class="n">{{ $c->items_count }}</td>
                    <td>@if($canEdit)<button class="iv-btn iv-btn-sm">Save</button>@endif</td>
                </form></tr>
            @endforeach
            @if($canEdit)
                <tr><form method="POST" action="{{ route('admin.inventory.setup.categories.store') }}">@csrf
                    <td><input class="form-control form-control-sm" name="name" placeholder="New category" required aria-label="New category name"></td>
                    <td><select class="form-select form-select-sm" name="group" aria-label="Group">@foreach(InvCategory::GROUPS as $k => $g)<option value="{{ $k }}">{{ $g }}</option>@endforeach</select></td>
                    <td><input class="form-control form-control-sm" style="width:64px" type="number" min="0" name="sort_order" value="{{ $categories->count() + 1 }}" aria-label="Order"></td>
                    <td><input type="checkbox" name="is_active" value="1" checked aria-label="Active"></td><td></td>
                    <td><button class="iv-btn iv-btn-gold iv-btn-sm">Add</button></td>
                </form></tr>
            @endif
            </tbody>
        </table></div>
        <p class="muted">The report group decides whether a category counts as food cost or beverage (bar) cost.</p>

    @elseif($tab === 'rules')
        <form method="POST" action="{{ route('admin.inventory.setup.rules.update') }}" class="iv-card" style="max-width:720px">@csrf @method('PUT')
            <div class="iv-card-b">
            @foreach($rules as $key => $r)
                <div class="d-flex justify-content-between align-items-center gap-3 py-2" style="border-bottom:1px solid #F1F1F1">
                    <label for="{{ $key }}">{{ $r['label'] }}</label>
                    <input class="form-control form-control-sm" style="width:120px;text-align:right" type="number" step="0.01" min="0" id="{{ $key }}" name="{{ $key }}" value="{{ $r['value'] }}" required @disabled(!$canEdit)>
                </div>
            @endforeach
            </div>
            <div class="iv-card-h" style="border-top:1px solid #F1F1F1">{{ $tax }} on purchases</div>
            <div class="iv-card-b">
                @foreach($vatChoices as $key => $c)
                    <fieldset class="py-2" style="border-bottom:1px solid #F1F1F1">
                        <legend class="l" style="font-size:.9rem;font-weight:600;margin-bottom:2px">{{ $c['title'] }}</legend>
                        <div class="muted mb-2">{{ $c['hint'] }}</div>
                        <div class="iv-choices">
                            @foreach($c['options'] as $val => [$label, $desc])
                                <label class="iv-choice">
                                    <input type="radio" name="{{ $key }}" value="{{ $val }}" @checked((int) old($key, $c['value']) === $val) @disabled(!$canEdit)>
                                    <span><strong>{{ $label }}</strong><small>{{ $desc }}</small></span>
                                </label>
                            @endforeach
                        </div>
                        @error($key)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </fieldset>
                @endforeach
                <fieldset class="py-2">
                    <legend class="l" style="font-size:.9rem;font-weight:600;margin-bottom:2px">Tax rates to choose from on purchase lines</legend>
                    <div class="muted mb-2">DRC rates: 16% standard, 8% reduced (some basic goods), 0% for exempt goods and exports.</div>
                    <div class="d-flex flex-wrap gap-2 align-items-center" id="taxRateList">
                        @foreach(old('inventory_tax_rates', $taxRates) as $r)
                            <span class="iv-rate-chip"><input type="hidden" name="inventory_tax_rates[]" value="{{ $r }}">{{ App\Models\InvPurchaseOrder::taxLabel((float) $r) }}
                                @if($canEdit)<button type="button" data-remove-rate aria-label="Remove {{ (float) $r }}%"><i class="bi bi-x"></i></button>@endif</span>
                        @endforeach
                        @if($canEdit)
                            <span class="d-inline-flex gap-1 align-items-center">
                                <input class="form-control form-control-sm" style="width:80px;text-align:right" type="number" step="0.01" min="0" max="100" id="newTaxRate" placeholder="%" aria-label="New tax rate (%)">
                                <button class="iv-btn iv-btn-sm" type="button" id="addTaxRate"><i class="bi bi-plus-lg"></i> Add rate</button>
                            </span>
                        @endif
                    </div>
                    @error('inventory_tax_rates')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    @foreach($errors->get('inventory_tax_rates.*') as $m)<div class="invalid-feedback d-block">{{ $m[0] }}</div>@endforeach
                </fieldset>
            </div>
            @if($canEdit)<div class="iv-sticky"><button class="iv-btn iv-btn-gold">Save rules</button></div>@endif
        </form>
        @if($canEdit)
        @push('page_script')
        <script>
        (function () {
            const list = document.getElementById('taxRateList'), input = document.getElementById('newTaxRate');
            if (!list || !input) return;
            const taxName = @json($tax);
            const label = v => v > 0 ? taxName + ' ' + (Math.round(v * 100) / 100) + '%' : 'No ' + taxName + ' (0%)';
            list.addEventListener('click', e => {
                const b = e.target.closest('[data-remove-rate]');
                if (!b) return;
                if (list.querySelectorAll('.iv-rate-chip').length <= 1) { appAlert('Keep at least one rate. Use 0% for goods without ' + taxName + '.', 'info'); return; }
                b.closest('.iv-rate-chip').remove();
            });
            function add() {
                const v = parseFloat(input.value);
                if (isNaN(v) || v < 0 || v > 100) { input.focus(); return; }
                const exists = [...list.querySelectorAll('input[name="inventory_tax_rates[]"]')].some(i => parseFloat(i.value) === v);
                if (!exists) {
                    const chip = document.createElement('span');
                    chip.className = 'iv-rate-chip';
                    chip.innerHTML = '<input type="hidden" name="inventory_tax_rates[]"><span></span> <button type="button" data-remove-rate><i class="bi bi-x"></i></button>';
                    chip.querySelector('input').value = v;
                    chip.querySelector('span').textContent = label(v);
                    chip.querySelector('button').setAttribute('aria-label', 'Remove ' + v + '%');
                    list.insertBefore(chip, input.parentElement);
                }
                input.value = '';
            }
            document.getElementById('addTaxRate').addEventListener('click', add);
            input.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); add(); } });
        })();
        </script>
        @endpush
        @endif

    @elseif($tab === 'currencies')
        <div class="row g-3">
            <div class="col-lg-8">
                <div class="iv-card">
                    <div class="iv-card-h d-flex justify-content-between align-items-center gap-2">
                        <span>Official rates · Banque Centrale du Congo</span>
                        @if($canEdit)
                            <form method="POST" action="{{ route('admin.inventory.setup.rates.sync') }}">@csrf<button class="iv-btn iv-btn-sm"><i class="bi bi-arrow-repeat"></i> Sync now</button></form>
                        @endif
                    </div>
                    <div class="iv-scroll"><table class="iv-t">
                        <thead><tr><th>Currency</th><th>Date</th><th class="n">CDF for 1 unit</th><th class="n">1 unit in {{ $home }}</th><th>Source</th></tr></thead>
                        <tbody>
                        @forelse($rates as $row)
                            @php $r = $row['rate']; @endphp
                            <tr>
                                <td><strong>{{ $r->currency }}</strong> <span class="muted">{{ $currencyNames[$r->currency] ?? '' }}</span></td>
                                <td>{{ $r->rate_date->format('j M Y') }}</td>
                                <td class="n">{{ number_format($r->cdf_per_unit, 4) }}</td>
                                <td class="n">{{ $row['in_home'] === null ? '—' : number_format($row['in_home'], 6) }}</td>
                                <td>{{ $r->source === 'bcc' ? 'BCC' : 'Typed in' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="iv-empty">No rates yet. Sync now to fetch today's official rates.</td></tr>
                        @endforelse
                        </tbody>
                    </table></div>
                </div>
                <p class="muted">The hotel currency is <strong>{{ $home }}</strong> (Settings → General). Purchase orders use the supplier's currency. Stock, sales and reports use {{ $home }}: goods received are converted at the official rate on the day they arrive. Rates sync every morning; the mid rate (between buy and sell) is used. Last synced: {{ $rateSync['synced_at'] ? \Carbon\Carbon::parse($rateSync['synced_at'])->format('j M Y H:i') : 'never' }}.</p>
                @if($rateSync['error'])<div class="iv-notice iv-notice-red"><strong>Last sync failed</strong> ({{ \Carbon\Carbon::parse($rateSync['checked_at'])->format('j M H:i') }}): {{ $rateSync['error'] }}</div>@endif
            </div>
            @if($canEdit)
            <div class="col-lg-4">
                <form method="POST" action="{{ route('admin.inventory.setup.rates.store') }}" class="iv-card">@csrf
                    <div class="iv-card-h">Type a rate in</div>
                    <div class="iv-card-b iv-grid">
                        <div><label class="l" for="rate_date">Date</label><input class="form-control" type="date" id="rate_date" name="rate_date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required></div>
                        <div><label class="l" for="rate_currency">Currency</label><select class="form-select" id="rate_currency" name="currency" required>
                            @foreach($currencyNames as $code => $name)@continue($code === 'CDF')<option value="{{ $code }}" @selected($code === $home)>{{ $code }} · {{ $name }}</option>@endforeach</select></div>
                        <div style="grid-column:1/-1"><label class="l" for="cdf_per_unit">Congolese francs for 1 unit</label><input class="form-control" type="number" step="0.000001" min="0" id="cdf_per_unit" name="cdf_per_unit" required></div>
                    </div>
                    <div class="iv-sticky"><button class="iv-btn iv-btn-gold">Save rate</button></div>
                </form>
                <p class="muted">Only when the BCC website is down. A sync for the same day replaces it with the official rate.</p>
            </div>
            @endif
        </div>

    @else
        <div class="row g-3">
            <div class="col-lg-5">
                @if($canEdit)
                <form method="POST" action="{{ route('admin.inventory.setup.sales.store') }}" class="iv-card">@csrf
                    <div class="iv-card-h">Enter a month</div>
                    <div class="iv-card-b iv-grid">
                        <div><label class="l" for="month">Month</label><input class="form-control" type="month" id="month" name="month" value="{{ now()->subMonth()->format('Y-m') }}" required></div>
                        <div><label class="l" for="food_sales">Food sales ({{ trim($cur) }})</label><input class="form-control" type="number" step="0.01" min="0" id="food_sales" name="food_sales" required></div>
                        <div><label class="l" for="beverage_sales">Beverage sales ({{ trim($cur) }})</label><input class="form-control" type="number" step="0.01" min="0" id="beverage_sales" name="beverage_sales" required></div>
                    </div>
                    <div class="iv-sticky"><button class="iv-btn iv-btn-gold">Save</button></div>
                </form>
                @endif
                <p class="muted">There is no restaurant point of sale in Bellevie yet, so monthly food and beverage sales are typed here (net of {{ $tax }} and service charge) to work out cost %.</p>
            </div>
            <div class="col-lg-7"><div class="iv-card"><table class="iv-t">
                <thead><tr><th>Month</th><th class="n">Food sales</th><th class="n">Beverage sales</th></tr></thead><tbody>
                @forelse($sales as $s)
                    <tr><td>{{ $s->month->format('F Y') }}</td><td class="n">{{ number_format($s->food_sales, 2) }}</td><td class="n">{{ number_format($s->beverage_sales, 2) }}</td></tr>
                @empty
                    <tr><td colspan="3" class="iv-empty">No months entered.</td></tr>
                @endforelse
                </tbody></table></div></div>
        </div>
    @endif
</div>
@endsection
