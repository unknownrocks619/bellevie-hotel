@extends('layouts.admin')
@section('page-title', 'Purchase Orders')
@section('content')
@include('admin.inventory._assets')
@php $qs = request()->except(['tab', 'page']); @endphp
<div class="iv">
    <div class="iv-head has-ic">
        <div>@include('admin.inventory._head-icon')<div class="iv-crumb">Inventory</div><h1 class="iv-title">Purchase orders</h1>
            <div class="iv-sub">Order → approve (above {{ $cur }}{{ number_format(App\Models\InvPurchaseOrder::approvalLimit()) }}) → awaiting supplier → receive goods. The order closes itself once everything has arrived.</div></div>
        <div class="iv-actions">
            @canroute('admin.inventory.reorder.index')<a class="iv-btn" href="{{ route('admin.inventory.reorder.index') }}"><i class="bi bi-arrow-repeat"></i> Reorder list</a>@endcanroute
            @canroute('admin.inventory.purchase-orders.create')<a class="iv-btn iv-btn-gold" href="{{ route('admin.inventory.purchase-orders.create') }}"><i class="bi bi-plus-lg"></i> New purchase order</a>@endcanroute
        </div>
    </div>

    <div class="iv-kpis">
        <a class="iv-kpi" href="{{ route('admin.inventory.purchase-orders.index', ['tab' => 'pending_approval']) }}"><span class="iv-kpi-i" aria-hidden="true"><i class="bi bi-hourglass-split"></i></span><div class="l">Awaiting approval</div><div class="v {{ $kpi['approval'] ? 'iv-neg' : '' }}">{{ $kpi['approval'] }}</div></a>
        <a class="iv-kpi" href="{{ route('admin.inventory.purchase-orders.index', ['tab' => 'ordered']) }}"><span class="iv-kpi-i blue" aria-hidden="true"><i class="bi bi-truck"></i></span><div class="l">Awaiting supplier</div><div class="v">{{ $seeCosts ? $cur . number_format($kpi['awaiting_value'], 2) : ($counts['ordered'] + $counts['partial']) . ' orders' }}</div><div class="h">ordered or partly received</div></a>
        <div class="iv-kpi"><span class="iv-kpi-i red" aria-hidden="true"><i class="bi bi-exclamation-octagon"></i></span><div class="l">Overdue deliveries</div><div class="v {{ $kpi['overdue'] ? 'iv-neg' : '' }}">{{ $kpi['overdue'] }}</div><div class="h">past the expected date</div></div>
        <div class="iv-kpi"><span class="iv-kpi-i green" aria-hidden="true"><i class="bi bi-box-arrow-in-down"></i></span><div class="l">Received this month</div><div class="v">{{ $kpi['received_month'] }}</div></div>
    </div>

    <nav class="iv-tabs" aria-label="Status">
        @foreach(\App\Http\Controllers\Admin\Inventory\PurchaseOrderController::TABS as $k => $t)
            <a href="{{ route('admin.inventory.purchase-orders.index', $qs + ($k === 'open' ? [] : ['tab' => $k])) }}" class="{{ $tab === $k ? 'on' : '' }}">{{ $t[0] }} <span class="c">{{ $counts[$k] }}</span></a>
        @endforeach
    </nav>

    <form method="GET" class="iv-filters">
        @if($tab !== 'open')<input type="hidden" name="tab" value="{{ $tab }}">@endif
        <input class="iv-in" type="search" name="q" value="{{ request('q') }}" placeholder="PO number" aria-label="Search">
        <select class="iv-in" name="supplier" aria-label="Supplier" data-autosubmit><option value="">All suppliers</option>
            @foreach($suppliers as $s)<option value="{{ $s->id }}" @selected(request('supplier') == $s->id)>{{ $s->name }}</option>@endforeach</select>
        <button class="iv-btn" type="submit">Filter</button>
        @if(request()->hasAny(['q', 'supplier']))<a href="{{ route('admin.inventory.purchase-orders.index') }}">Clear</a>@endif
    </form>

    <div class="iv-card iv-scroll">
        <table class="iv-t">
            <thead><tr><th>PO</th><th>Supplier</th><th>Deliver to</th><th>Ordered</th><th>Expected</th><th class="n">Items</th>@if($seeCosts)<th class="n">Total</th>@endif<th>Received</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($orders as $po)
                <tr>
                    <td><a href="{{ route('admin.inventory.purchase-orders.show', $po) }}" style="font-weight:600">{{ $po->number }}</a><div class="muted">{{ $po->creator?->name }}</div></td>
                    <td>{{ $po->supplier?->name }}</td>
                    <td class="muted">{{ $po->location?->name }}</td>
                    <td>{{ $po->order_date->format('j M') }}</td>
                    <td class="{{ $po->isOverdue() ? 'iv-neg' : '' }}">{{ $po->expected_date?->format('j M') ?? '—' }}@if($po->isOverdue())<div class="muted iv-neg">overdue</div>@endif</td>
                    <td class="n">{{ $po->lines->count() }}</td>
                    @if($seeCosts)<td class="n">@if($po->isForeign())<span class="muted">{{ $po->currency }}</span> @endif{{ number_format($po->total, 2) }}</td>@endif
                    <td>@if(in_array($po->status, ['partial', 'received', 'closed_short']))
                        <div class="d-flex align-items-center gap-2"><div class="iv-progress"><span style="width:{{ $po->receivedPercent() }}%"></span></div><span class="muted">{{ $po->receivedPercent() }}%</span></div>
                        @else<span class="muted">—</span>@endif</td>
                    <td>@include('admin.inventory._status', ['label' => $po->status_label, 'style' => $po->status_style])</td>
                </tr>
            @empty
                <tr><td colspan="9" class="iv-empty">No purchase orders here.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $orders->links() }}
</div>
@endsection
