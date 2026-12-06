@extends('layouts.admin')
@section('page-title', 'Reorder List')
@section('content')
@include('admin.inventory._assets')
<div class="iv">
    <div class="iv-head has-ic">
        <div>@include('admin.inventory._head-icon')<div class="iv-crumb">Inventory</div><h1 class="iv-title">Reorder list</h1>
            <div class="iv-sub">Items at or below their reorder level in {{ $store?->name ?? 'the main store' }}. Suggested quantities top up to par in whole purchase units, after what is already on order.</div></div>
    </div>
    @forelse($groups as $sid => $g)
        <form method="POST" action="{{ route('admin.inventory.reorder.store') }}" class="iv-card">@csrf
            <div class="iv-card-h">
                <span>{{ $g['supplier']?->name ?? 'No usual supplier' }} <span class="muted">· {{ count($g['lines']) }} {{ Str::plural('item', count($g['lines'])) }}@if($seeCosts && $g['total']) · about {{ $cur }}{{ number_format($g['total'], 2) }}@endif</span></span>
                @canroute('admin.inventory.purchase-orders.create')
                <span class="d-flex gap-2 align-items-center">
                    @if($g['supplier'])<input type="hidden" name="supplier_id" value="{{ $g['supplier']->id }}">
                    @else<select class="iv-in" name="supplier_id" required aria-label="Supplier"><option value="">Choose supplier…</option>@foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>@endif
                    <button class="iv-btn iv-btn-gold iv-btn-sm" type="submit"><i class="bi bi-cart3"></i> Create purchase order</button>
                </span>
                @endcanroute
            </div>
            <div class="iv-scroll"><table class="iv-t">
                <thead><tr><th>Item</th><th class="n">In store</th><th class="n">Reorder at</th><th class="n">Par</th><th class="n">On order</th><th>Order</th>@if($seeCosts)<th class="n">Last price</th><th class="n">Amount</th>@endif</tr></thead>
                <tbody>
                @foreach($g['lines'] as $l)
                    @php $item = $l['item']; @endphp
                    <tr class="{{ $l['balance'] <= 0 ? 'red' : '' }}">
                        <td><a href="{{ route('admin.inventory.items.show', $item) }}" style="font-weight:600;color:#111827">{{ $item->name }}</a><div class="muted">{{ $item->category?->name }}</div></td>
                        <td class="n {{ $l['balance'] <= 0 ? 'iv-neg' : '' }}">{{ $item->formatQty($l['balance']) }}</td>
                        <td class="n muted">{{ $item->formatQty($item->reorderBase($store?->id)) }}</td>
                        <td class="n muted">{{ $item->formatQty($item->parBase($store?->id)) }}</td>
                        <td class="n">{{ $l['on_order'] ? $item->formatQty($l['on_order']) : '—' }}</td>
                        <td class="text-nowrap"><input class="form-control form-control-sm d-inline-block" style="width:80px;text-align:right" type="number" step="1" min="0" name="items[{{ $item->id }}]" value="{{ $l['suggested'] }}" aria-label="Order quantity of {{ $item->name }}"> {{ $item->purchase_unit_name ?: ($item->count_unit_name ?: $item->base_unit) }}</td>
                        @if($seeCosts)<td class="n">{{ $l['unit_price'] ? number_format($l['unit_price'], 2) : '—' }}</td><td class="n">{{ $l['amount'] ? number_format($l['amount'], 2) : '—' }}</td>@endif
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </form>
    @empty
        <div class="iv-card"><div class="iv-empty"><i class="bi bi-check2-circle" style="font-size:1.6rem;color:#047857"></i><br>Nothing is below its reorder level.</div></div>
    @endforelse
</div>
@endsection
