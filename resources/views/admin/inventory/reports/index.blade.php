@extends('layouts.admin')
@section('page-title', 'Inventory Reports')
@section('content')
@include('admin.inventory._assets')
@php
    use App\Http\Controllers\Admin\Inventory\ReportController;
    use App\Models\InvCategory;
    $m = $start->format('Y-m');
    $dated = in_array($report, ReportController::DATED, true);
    // The query this report is on, for links that stay in it.
    $q = fn (array $extra = []) => array_filter(array_merge(['report' => $report, 'month' => $dated ? null : $m, 'location' => $location?->id],
        $dated ? request()->only(['from', 'to', 'supplier', 'q', 'show', 'item', 'status']) : [],
        $report === 'item_costs' ? request()->only(['q', 'category']) : [], $extra));
    $isPoint = $location && in_array($location->type, App\Services\Inventory\UsageForecast::CONSUMPTION_TYPES, true);
    $money = fn ($n) => number_format((float) $n, 2);
@endphp
<div class="iv">
@section('page-heading')
    {{ ReportController::REPORTS[$report] }}
@endsection
@section('page-here')
    {{ ReportController::REPORTS[$report] }}
@endsection
@section('page-sub')
    {{ $location ? $location->name : ($limited ? 'Your departments' : 'All locations') }} · {{ $dated ? \Carbon\Carbon::parse($data['filters']['from'])->format('j M Y') . ' to ' . \Carbon\Carbon::parse($data['filters']['to'])->format('j M Y') : (in_array($report, ReportController::CURRENT_ONLY, true) ? 'today' : $start->format('F Y')) }}
@endsection
@section('page-actions')
<div class="ph-scope iv">
    @unless($dated || $report === 'item_costs')<form method="GET" class="d-flex gap-2"><input type="hidden" name="report" value="{{ $report }}">
        <select class="iv-in" name="location" aria-label="Location" data-autosubmit>
            <option value="">{{ $limited ? 'All your departments' : 'All locations' }}</option>
            @foreach($locations as $l)<option value="{{ $l->id }}" @selected($location?->id === $l->id)>{{ $l->name }}</option>@endforeach
        </select>
        @unless(in_array($report, ReportController::CURRENT_ONLY, true))<input class="iv-in" type="month" name="month" value="{{ $m }}" max="{{ now()->format('Y-m') }}" aria-label="Month" data-autosubmit>@endunless</form>@endunless
    @if($canExport)<a class="iv-btn" href="{{ route('admin.inventory.reports.export', $q()) }}"><i class="bi bi-download"></i> Export CSV</a>@endif
</div>
@endsection
    @if($dated)
        @include($report === 'orders' ? 'admin.inventory.reports._orders' : 'admin.inventory.reports._purchases')

    @elseif($report === 'item_costs')
        @include('admin.inventory.reports._items')

    @elseif($report === 'consumption')
        <div class="iv-kpis">
            <div class="iv-kpi"><span class="iv-kpi-i " aria-hidden="true"><i class="bi bi-egg-fried"></i></span><div class="l">Food consumption</div><div class="v">{{ $cur }}{{ $money($data['food']) }}</div></div>
            @unless($location || $limited)<div class="iv-kpi"><span class="iv-kpi-i navy" aria-hidden="true"><i class="bi bi-percent"></i></span><div class="l">Food cost %</div><div class="v">{{ $data['pct']['food'] !== null ? $data['pct']['food'] . '%' : '—' }}</div><div class="h">{{ $data['sales'] ? 'of ' . $cur . $money($data['sales']->food_sales) . ' food sales' : 'add outlet sales in Setup' }}</div></div>
            <div class="iv-kpi"><span class="iv-kpi-i " aria-hidden="true"><i class="bi bi-cup-straw"></i></span><div class="l">Beverage consumption</div><div class="v">{{ $cur }}{{ $money($data['bev']) }}</div></div>
            <div class="iv-kpi"><span class="iv-kpi-i navy" aria-hidden="true"><i class="bi bi-percent"></i></span><div class="l">Beverage cost %</div><div class="v">{{ $data['pct']['beverage'] !== null ? $data['pct']['beverage'] . '%' : '—' }}</div><div class="h">{{ $data['sales'] ? 'of ' . $cur . $money($data['sales']->beverage_sales) . ' beverage sales' : 'add outlet sales in Setup' }}</div></div>@endunless
        </div>
        @include('admin.inventory.reports._chart', ['chart' => $data['charts']['monthly'], 'title' => 'Usage by category', 'sub' => 'last 6 months, this month and next projected at the current pace', 'tall' => true, 'emptyText' => 'No stock has been used yet.'])
        <div class="iv-card iv-scroll"><table class="iv-t">
            <thead><tr><th>Group</th><th class="n">Opening value</th><th class="n">+ {{ $location || $limited ? 'Arrivals' : 'Purchases' }}</th><th class="n">− Closing value</th><th class="n">{{ $isPoint ? 'Used' : '= Consumption' }}</th><th class="n">of which wastage / variance</th></tr></thead>
            <tbody>
            @forelse($data['rows'] as $r)
                <tr><td style="font-weight:600">{{ $r['label'] }}</td><td class="n">{{ $money($r['opening']) }}</td><td class="n">{{ $money($r['in']) }}</td><td class="n">{{ $money($r['closing']) }}</td>
                    <td class="n" style="font-weight:600">{{ $money($r['used']) }}</td><td class="n {{ $r['loss'] > 0 ? 'iv-neg' : '' }}">{{ $money($r['loss']) }}</td></tr>
            @empty
                <tr><td colspan="6" class="iv-empty">No stock movements in {{ $start->format('F Y') }}.</td></tr>
            @endforelse
            </tbody>
            @if($data['rows'])<tfoot><tr><td>Total</td><td class="n">{{ $money(collect($data['rows'])->sum('opening')) }}</td><td class="n">{{ $money(collect($data['rows'])->sum('in')) }}</td><td class="n">{{ $money(collect($data['rows'])->sum('closing')) }}</td><td class="n">{{ $money(collect($data['rows'])->sum('used')) }}</td><td class="n">{{ $money(collect($data['rows'])->sum('loss')) }}</td></tr></tfoot>@endif
        </table></div>
        @if($isPoint)
            <p class="muted">{{ $location->name }} doesn't keep counted stock: what arrives there (from the store or bought for it) counts as used when it arrives. Cost % is shown for the whole hotel only.</p>
        @elseif($location || $limited)
            <p class="muted">At {{ $location?->name ?? 'your departments' }}: arrivals = purchases plus stock moved in from other locations (less stock moved out). Used = sold, wasted, given away or found missing there. Cost % is shown for the whole hotel only.</p>
        @else
            <p class="muted">Consumption = what was used up: issued and sold, plus wastage, complimentary and count differences. Transfers between locations don't count.</p>
        @endif

    @elseif($report === 'wastage')
        @include('admin.inventory.reports._chart', ['chart' => $data['charts']['daily'], 'title' => 'Lost per day', 'sub' => 'wastage, giveaways and count differences', 'emptyText' => 'Nothing lost this month.'])
        <div class="row g-3">
            <div class="col-lg-4">
                @if(count($data['byReason']) > 1)@include('admin.inventory.reports._chart', ['chart' => $data['charts']['reasons'], 'title' => 'By reason'])@endif
                <div class="iv-card"><div class="iv-card-h">By reason <span>{{ $cur }}{{ $money($data['total']) }}</span></div>
                <table class="iv-t"><tbody>
                @forelse($data['byReason'] as $r)
                    <tr><td>{{ $r['label'] }}<div class="muted">{{ $r['entries'] }} {{ Str::plural('entry', $r['entries']) }}</div></td><td class="n {{ $r['value'] > 0 ? 'iv-neg' : 'iv-pos' }}">{{ $money($r['value']) }}</td></tr>
                @empty
                    <tr><td class="iv-empty">Nothing lost this month.</td></tr>
                @endforelse
                </tbody></table></div></div>
            <div class="col-lg-8"><div class="iv-card"><div class="iv-card-h">Top items</div>
                <div class="iv-scroll"><table class="iv-t"><thead><tr><th>Item</th><th class="n">Quantity</th><th class="n">Value</th><th>Where</th></tr></thead><tbody>
                @forelse($data['byItem'] as $r)
                    <tr><td style="font-weight:600">{{ $r['item']->name }}</td><td class="n">{{ $r['item']->formatQty($r['qty']) }}</td><td class="n">{{ $money($r['value']) }}</td><td class="muted">{{ $r['locations'] }}</td></tr>
                @empty
                    <tr><td colspan="4" class="iv-empty">—</td></tr>
                @endforelse
                </tbody></table></div></div></div>
        </div>
        <p class="muted">Positive values are stock lost; negative values (green) are counts that found more than expected.</p>

    @elseif($report === 'bar_yield')
        <div class="iv-kpis">
            <div class="iv-kpi"><span class="iv-kpi-i green" aria-hidden="true"><i class="bi bi-cash-coin"></i></span><div class="l">Expected revenue</div><div class="v">{{ $cur }}{{ $money($data['revenue']) }}</div><div class="h">pegs sold × sale price</div></div>
            <div class="iv-kpi"><span class="iv-kpi-i " aria-hidden="true"><i class="bi bi-receipt"></i></span><div class="l">Cost of liquor sold</div><div class="v">{{ $cur }}{{ $money($data['cost']) }}</div></div>
            <div class="iv-kpi"><span class="iv-kpi-i navy" aria-hidden="true"><i class="bi bi-droplet-half"></i></span><div class="l">Pour cost</div><div class="v">{{ $data['pour'] !== null ? $data['pour'] . '%' : '—' }}</div></div>
        </div>
        @include('admin.inventory.reports._chart', ['chart' => $data['charts']['variance'], 'title' => 'Variance by item', 'sub' => 'blue = more than expected, red = short', 'emptyText' => 'No bar sheet variances this month.'])
        <div class="iv-card iv-scroll"><table class="iv-t">
            <thead><tr><th>Item</th><th class="n">Small</th><th class="n">Large</th><th class="n">Sold</th><th class="n">Revenue</th><th class="n">Cost</th><th class="n">Pour %</th><th class="n">Variance</th><th class="n">Variance value</th></tr></thead>
            <tbody>
            @forelse($data['rows'] as $r)
                <tr><td style="font-weight:600">{{ $r['item']->name }}</td><td class="n">{{ (float) $r['small'] }}</td><td class="n">{{ (float) $r['large'] }}</td><td class="n">{{ $r['item']->formatQty($r['sold']) }}</td>
                    <td class="n">{{ $money($r['revenue']) }}</td><td class="n">{{ $money($r['cost']) }}</td><td class="n">{{ $r['pour'] !== null ? $r['pour'] . '%' : '—' }}</td>
                    <td class="n {{ $r['variance'] < 0 ? 'iv-neg' : '' }}">{{ $r['item']->formatQty($r['variance']) }}</td><td class="n {{ $r['variance_value'] < 0 ? 'iv-neg' : '' }}">{{ $money($r['variance_value']) }}</td></tr>
            @empty
                <tr><td colspan="9" class="iv-empty">No posted bar sheets in {{ $start->format('F Y') }}.</td></tr>
            @endforelse
            </tbody>
        </table></div>

    @elseif($report === 'valuation')
        @include('admin.inventory.reports._chart', ['chart' => $data['charts']['trend'], 'title' => 'Stock value', 'sub' => 'last 90 days', 'emptyText' => 'No stock yet.'])
        <div class="iv-card iv-scroll"><table class="iv-t">
            <thead><tr><th>Group</th>@foreach($data['locations'] as $l)<th class="n">{{ $l->name }}</th>@endforeach<th class="n">Total</th></tr></thead>
            <tbody>
            @forelse($data['grid'] as $g => $byLoc)
                <tr><td style="font-weight:600">{{ InvCategory::GROUPS[$g] ?? $g }}</td>@foreach($data['locations'] as $l)<td class="n">{{ isset($byLoc[$l->id]) ? $money($byLoc[$l->id]) : '—' }}</td>@endforeach<td class="n" style="font-weight:600">{{ $money(array_sum($byLoc)) }}</td></tr>
            @empty
                <tr><td colspan="20" class="iv-empty">No stock yet.</td></tr>
            @endforelse
            </tbody>
            <tfoot><tr><td>Total</td>@foreach($data['locations'] as $l)<td class="n">{{ $money(collect($data['grid'])->sum(fn ($b) => $b[$l->id] ?? 0)) }}</td>@endforeach<td class="n">{{ $money($data['total']) }}</td></tr></tfoot>
        </table></div>
        <p class="muted">At weighted-average cost.</p>

    @elseif($report === 'forecast')
        @include('admin.inventory.reports._forecast')

    @elseif($report === 'departments')
        @include('admin.inventory.reports._departments')

    @else
        @include('admin.inventory.reports._loss')
    @endif
</div>
@endsection
