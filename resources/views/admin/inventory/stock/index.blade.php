@extends('layouts.admin')
@section('page-title', 'Stock on Hand')
@section('content')
@include('admin.inventory._assets')
@php
    use App\Models\InvItem;
    $cols = $location ? collect([$location]) : $locations;
    $qs = request()->except(['location', 'page']);
@endphp
<div class="iv">
@section('page-heading')
    Stock on hand
@endsection
@section('page-sub')
    Live balances from posted entries · {{ now()->format('D j M Y, g:i A') }}
@endsection
@section('page-actions')
<div class="ph-scope iv">
    <a class="iv-btn" href="{{ route('admin.inventory.stock.export', request()->query()) }}"><i class="bi bi-download"></i> Export CSV</a>
    @canroute('admin.inventory.counts.create')<a class="iv-btn" href="{{ route('admin.inventory.counts.create') }}"><i class="bi bi-clipboard-check"></i> Start a stock count</a>@endcanroute
    @include('admin.inventory._new-entry')
</div>
@endsection

    <div class="iv-kpis">
        @if($seeCosts)
        <div class="iv-kpi"><span class="iv-kpi-i " aria-hidden="true"><i class="bi bi-cash-stack"></i></span><div class="l">Stock value (at cost)</div><div class="v">{{ $cur }}{{ number_format($kpi['value'], 2) }}</div>
            <div class="h">@foreach($locations->take(2) as $l){{ $l->name }} {{ $kpi['value'] > 0 ? round(($kpi['value_by_location'][$l->id] ?? 0) / $kpi['value'] * 100) : 0 }}%@if(!$loop->last) · @endif @endforeach</div></div>
        @endif
        @if($kpi['low'] !== null)<a class="iv-kpi" href="{{ route('admin.inventory.reorder.index') }}"><span class="iv-kpi-i red" aria-hidden="true"><i class="bi bi-arrow-repeat"></i></span><div class="l">Below reorder level</div><div class="v {{ $kpi['low'] ? 'iv-neg' : '' }}">{{ $kpi['low'] }} {{ Str::plural('item', $kpi['low']) }}</div><div class="h">Open the reorder list</div></a>@endif
        <div class="iv-kpi"><span class="iv-kpi-i red" aria-hidden="true"><i class="bi bi-trash3"></i></span><div class="l">Wastage this month</div><div class="v">{{ $seeCosts ? $cur . number_format($kpi['wastage'], 2) : $kpi['wastage_entries'] . ' ' . Str::plural('entry', $kpi['wastage_entries']) }}</div><div class="h">{{ $kpi['wastage_entries'] }} posted {{ Str::plural('entry', $kpi['wastage_entries']) }}</div></div>
        <div class="iv-kpi"><span class="iv-kpi-i navy" aria-hidden="true"><i class="bi bi-clipboard-check"></i></span><div class="l">Last count</div>
            @if($kpi['last_count'])
                <div class="v {{ $kpi['last_count']->total_value < 0 ? 'iv-neg' : '' }}">{{ $seeCosts ? ($kpi['last_count']->total_value < 0 ? '− ' : '') . $cur . number_format(abs($kpi['last_count']->total_value), 2) : $kpi['last_count']->number }}</div>
                <div class="h">{{ $kpi['last_count']->fromLocation?->name }} · {{ $kpi['last_count']->doc_date->format('j M') }}</div>
            @else<div class="v">—</div><div class="h">No count posted yet</div>@endif
        </div>
    </div>

    <nav class="iv-tabs" aria-label="Location">
        <a href="{{ route('admin.inventory.stock.index', $qs) }}" class="{{ !$location ? 'on' : '' }}">All locations</a>
        @foreach($locations as $l)
            <a href="{{ route('admin.inventory.stock.index', $qs + ['location' => $l->id]) }}" class="{{ $location?->id === $l->id ? 'on' : '' }}">{{ $l->name }} <span class="c">{{ $counts[$l->id] ?? 0 }}</span></a>
        @endforeach
    </nav>

    <form data-ajax-list method="GET" class="iv-filters">
        @if($location)<input type="hidden" name="location" value="{{ $location->id }}">@endif
        <input class="iv-in" style="width:240px" type="search" name="q" value="{{ request('q') }}" placeholder="Search item or SKU" aria-label="Search items">
        <select class="iv-in" name="category" aria-label="Category" data-autosubmit>
            <option value="">All categories</option>
            @foreach(\App\Models\InvCategory::ordered()->get() as $c)<option value="{{ $c->id }}" @selected(request('category') == $c->id)>{{ $c->name }}</option>@endforeach
        </select>
        @unless($limited)<label class="iv-check"><input type="checkbox" name="low" value="1" @checked(request()->boolean('low')) data-autosubmit> Below reorder only</label>@endunless
        <label class="iv-check"><input type="checkbox" name="key" value="1" @checked(request()->boolean('key')) data-autosubmit> Key items</label>
        <button class="iv-btn" type="submit">Filter</button>
        @if(request()->hasAny(['q', 'category', 'low', 'key']))<a href="{{ route('admin.inventory.stock.index', $location ? ['location' => $location->id] : []) }}">Clear</a>@endif
    </form>

    <div class="iv-card iv-scroll">
        <table class="iv-t">
            <thead><tr>
                <th>Item</th><th>Category</th>
                @foreach($cols as $l)<th class="n">{{ $l->name }}</th>@endforeach
                @if(!$location)<th class="n">Total</th>@endif
                @unless($limited)<th class="n">Reorder at</th>@endunless
                @if($seeCosts)<th class="n">Avg cost</th><th class="n">Value</th>@endif
                @unless($limited)<th>Status</th>@endunless
            </tr></thead>
            <tbody>
            @forelse($items as $item)
                @php
                    $total = $cols->sum(fn ($l) => $item->balanceAt($l->id));
                    $storeQty = $store ? $item->balanceAt($store->id) : $total;
                    $reorder = $item->reorderBase($store?->id);
                    $value = $item->balances->whereIn('location_id', $cols->pluck('id'))->sum('value');
                    $status = $storeQty <= 0 && $item->reorder_level > 0 ? ['Out', 'iv-pill-low'] : ($reorder > 0 && $storeQty <= $reorder ? ['Low', 'iv-pill-warn'] : ['OK', 'iv-pill-ok']);
                @endphp
                <tr>
                    <td><a href="{{ route('admin.inventory.items.show', $item) }}" style="font-weight:600;color:#111827;text-decoration:none">{{ $item->name }}</a>
                        <div class="muted">{{ $item->count_unit_name ?: $item->base_unit }}@if($item->sku) · {{ $item->sku }}@endif @if($item->is_key_item)<i class="bi bi-key" title="Key item"></i>@endif</div></td>
                    <td class="muted">{{ $item->category?->name }}</td>
                    @foreach($cols as $l)
                        @php $q = $item->balanceAt($l->id); @endphp
                        <td class="n {{ $q < 0 ? 'iv-neg' : '' }}">{{ $q ? $item->formatQty($q) : '—' }}</td>
                    @endforeach
                    @if(!$location)<td class="n" style="font-weight:600">{{ $item->formatQty($total) }}</td>@endif
                    @unless($limited)<td class="n muted">{{ $reorder ? $item->formatQty($reorder) : '—' }}</td>@endunless
                    @if($seeCosts)
                        <td class="n">{{ number_format($item->avg_cost * ($item->count_unit_factor ?: 1), 2) }}<div class="muted">per {{ $item->count_unit_name ?: $item->base_unit }}</div></td>
                        <td class="n">{{ number_format($value, 2) }}</td>
                    @endif
                    @unless($limited)<td><span class="iv-pill {{ $status[1] }}">{{ $status[0] }}</span></td>@endunless
                </tr>
            @empty
                <tr><td colspan="20" class="iv-empty">No items match. @canroute('admin.inventory.items.create')<a href="{{ route('admin.inventory.items.create') }}">Add an item</a>@endcanroute</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $items->links() }}
</div>
@endsection
