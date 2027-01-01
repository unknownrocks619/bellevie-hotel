@extends('layouts.admin')
@section('page-title', $item->name)
@section('content')
@include('admin.inventory._assets')
@php $total = $item->totalQty(); $unit = $item->count_unit_name ?: $item->base_unit; @endphp
<div class="iv">
@section('page-badges')
<div class="ph-scope iv">
    @unless($item->is_active)<span class="iv-pill iv-pill-mute">Inactive</span>@endunless
</div>
@endsection
@section('page-sub')
    {{ $item->category?->name }}@if($item->sku) · {{ $item->sku }}@endif · counted in {{ $unit }}@if($item->purchase_unit_name) · bought in {{ $item->purchase_unit_name }}@endif · {{ $item->departments->isNotEmpty() ? 'for ' . $item->departments->pluck('name')->implode(', ') : 'no department' }}
@endsection
@section('page-actions')
<div class="ph-scope iv">
    @if($mayChange) @canroute('admin.inventory.items.edit')<a class="iv-btn" href="{{ route('admin.inventory.items.edit', $item) }}"><i class="bi bi-pencil"></i> Edit</a>@endcanroute @endif
    @canroute('admin.inventory.purchase-orders.create')<a class="iv-btn iv-btn-gold" href="{{ route('admin.inventory.purchase-orders.create', ['supplier' => $item->default_supplier_id]) }}"><i class="bi bi-cart3"></i> Order</a>@endcanroute
</div>
@endsection

    <div class="iv-kpis">
        <div class="iv-kpi"><span class="iv-kpi-i " aria-hidden="true"><i class="bi bi-box-seam"></i></span><div class="l">On hand ({{ ($limited ?? false) ? 'your departments' : 'all locations' }})</div><div class="v">{{ $item->formatQty($total) }}</div></div>
        <div class="iv-kpi"><span class="iv-kpi-i blue" aria-hidden="true"><i class="bi bi-graph-down-arrow"></i></span><div class="l">Used last 30 days</div><div class="v">{{ $item->formatQty($used30) }}</div><div class="h">issued, sold, wasted{{ $item->keeps_record ? ', fitted' : '' }}</div></div>
        <div class="iv-kpi"><span class="iv-kpi-i blue" aria-hidden="true"><i class="bi bi-cart3"></i></span><div class="l">On order</div><div class="v">{{ $item->formatQty($onOrder->sum(fn ($l) => $l->pendingQty())) }}</div><div class="h">{{ $onOrder->count() }} open {{ Str::plural('order', $onOrder->count()) }}</div></div>
        @if($seeCosts)
            <div class="iv-kpi"><span class="iv-kpi-i navy" aria-hidden="true"><i class="bi bi-calculator"></i></span><div class="l">Average cost</div><div class="v">{{ $cur }}{{ number_format($item->avg_cost * ($item->count_unit_factor ?: 1), 2) }}</div><div class="h">per {{ $unit }} · last bought {{ $cur }}{{ number_format($item->last_cost * ($item->count_unit_factor ?: 1), 2) }}</div></div>
            <div class="iv-kpi"><span class="iv-kpi-i " aria-hidden="true"><i class="bi bi-cash-stack"></i></span><div class="l">Stock value</div><div class="v">{{ $cur }}{{ number_format($item->balances->sum('value'), 2) }}</div></div>
        @endif
    </div>

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="iv-card"><div class="iv-card-h">By location</div>
                <table class="iv-t"><thead><tr><th>Location</th><th class="n">On hand</th><th class="n">Reorder</th></tr></thead><tbody>
                @foreach($locations as $l)
                    @php $q = $item->balanceAt($l->id); $r = $item->reorderBase($l->id); @endphp
                    @continue(!$q && !$item->levelFor($l->id) && !$l->is_default_store)
                    <tr><td>{{ $l->name }}@if($bin = $item->levelFor($l->id)?->bin)<div class="muted">Bin {{ $bin }}</div>@endif</td>
                        <td class="n {{ $q < 0 ? 'iv-neg' : '' }}">{{ $item->formatQty($q) }}</td>
                        <td class="n muted">{{ $item->levelFor($l->id) || $l->is_default_store ? $item->formatQty($r) : '—' }}</td></tr>
                @endforeach
                </tbody></table>
            </div>
            @if($item->is_liquor)
            <div class="iv-card"><div class="iv-card-h">Bar</div><div class="iv-card-b"><dl class="iv-dl">
                <dt>Bottle</dt><dd>{{ (float) $item->bottle_ml }} ml</dd>
                <dt>Pegs</dt><dd>{{ (float) $item->peg_small_ml }} / {{ (float) $item->peg_large_ml }} ml</dd>
                <dt>Per bottle</dt><dd>{{ $item->pegsPerBottle('large') }} large or {{ $item->pegsPerBottle('small') }} small (after {{ (float) $item->spillage_pct }}% spillage)</dd>
                @if($seeCosts && auth()->user()->canRoute('admin.inventory.reports.index'))<dt>Prices</dt><dd><a href="{{ route('admin.inventory.reports.index', ['report' => 'prices', 'item' => $item->id]) }}">Price history</a></dd>@endif
                @if($item->sale_price_large)<dt>Sale price</dt><dd>{{ $cur }}{{ number_format($item->sale_price_small, 2) }} / {{ number_format($item->sale_price_large, 2) }}</dd>@endif
                @if($seeCosts && $item->sale_price_large && $item->avg_cost)<dt>Pour cost</dt><dd>{{ round($item->avg_cost * $item->peg_large_ml / $item->sale_price_large * 100, 1) }}% of a large peg</dd>@endif
            </dl></div></div>
            @endif
            @if($onOrder->isNotEmpty())
            <div class="iv-card"><div class="iv-card-h">Open orders</div>
                <table class="iv-t"><tbody>
                @foreach($onOrder as $l)
                    <tr><td><a href="{{ route('admin.inventory.purchase-orders.show', $l->order) }}">{{ $l->order->number }}</a><div class="muted">{{ $l->order->supplier?->name }}</div></td>
                        <td class="n">{{ $item->formatQty($l->pendingQty()) }}</td></tr>
                @endforeach
                </tbody></table></div>
            @endif
        </div>
        <div class="col-lg-8">
            <div class="iv-card"><div class="iv-card-h">Movements</div>
                <div class="iv-scroll"><table class="iv-t">
                    <thead><tr><th>Date</th><th>Entry</th><th>Location</th><th>Kind</th><th class="n">Qty</th>@if($seeCosts)<th class="n">Value</th>@endif<th class="n">Balance</th></tr></thead>
                    <tbody>
                    @forelse($movements as $m)
                        <tr><td>{{ $m->moved_on->format('j M Y') }}</td>
                            <td>@if($m->document)<a href="{{ route('admin.inventory.entries.show', $m->document) }}">{{ $m->document->number }}</a>@endif</td>
                            <td>{{ $m->location?->name }}</td>
                            <td class="muted">{{ str_replace('_', ' ', $m->kind) }}@if($m->reason && $m->reason !== $m->kind) · {{ App\Models\InvDocument::REASONS[$m->reason] ?? str_replace('_', ' ', $m->reason) }}@endif</td>
                            <td class="n {{ $m->qty < 0 ? 'iv-neg' : 'iv-pos' }}">{{ $m->qty > 0 ? '+' : '' }}{{ $item->formatQty($m->qty) }}</td>
                            @if($seeCosts)<td class="n">{{ number_format($m->value, 2) }}</td>@endif
                            <td class="n">{{ $item->formatQty($m->balance_after) }}</td></tr>
                    @empty
                        <tr><td colspan="7" class="iv-empty">No stock has moved yet.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </div>
            {{ $movements->links() }}
        </div>
    </div>
</div>
@endsection
