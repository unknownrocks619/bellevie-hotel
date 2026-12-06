@extends('layouts.admin')
@section('page-title', 'Inventory Items')
@section('content')
@include('admin.inventory._assets')
<div class="iv">
    <div class="iv-head has-ic">
        <div>@include('admin.inventory._head-icon')<div class="iv-crumb">Inventory</div><h1 class="iv-title">Items</h1>
            <div class="iv-sub">What you stock, the units it's bought and counted in, and when to reorder.</div></div>
        <div class="iv-actions">@canroute('admin.inventory.items.import')<a class="iv-btn" href="{{ route('admin.inventory.items.import') }}"><i class="bi bi-upload"></i> Import</a>@endcanroute @canroute('admin.inventory.items.create')<a class="iv-btn iv-btn-gold" href="{{ route('admin.inventory.items.create') }}"><i class="bi bi-plus-lg"></i> Add item</a>@endcanroute</div>
    </div>
    @include('admin.inventory._import-result')
    <form method="GET" class="iv-filters">
        <input class="iv-in" style="width:240px" type="search" name="q" value="{{ request('q') }}" placeholder="Search item or SKU" aria-label="Search items">
        <select class="iv-in" name="category" aria-label="Category" data-autosubmit>
            <option value="">All categories</option>
            @foreach($categories as $c)<option value="{{ $c->id }}" @selected(request('category') == $c->id)>{{ $c->name }}</option>@endforeach
        </select>
        <select class="iv-in" name="status" aria-label="Status" data-autosubmit>
            <option value="">Active</option><option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
        </select>
        <button class="iv-btn" type="submit">Filter</button>
        @if(request()->hasAny(['q', 'category', 'status']))<a href="{{ route('admin.inventory.items.index') }}">Clear</a>@endif
    </form>
    <div class="iv-card iv-scroll">
        <table class="iv-t">
            <thead><tr><th>Item</th><th>Category</th><th>Bought in</th><th>Counted in</th><th class="n">Reorder / par</th><th>Supplier</th>@if($seeCosts)<th class="n">Last cost</th>@endif<th></th></tr></thead>
            <tbody>
            @forelse($items as $item)
                <tr>
                    <td><a href="{{ route('admin.inventory.items.show', $item) }}" style="font-weight:600;color:#111827;text-decoration:none">{{ $item->name }}</a>
                        <div class="muted">{{ $item->sku }}@if($item->is_liquor) · {{ (float) $item->bottle_ml }} ml, pegs {{ (float) $item->peg_small_ml }}/{{ (float) $item->peg_large_ml }}@endif</div></td>
                    <td class="muted">{{ $item->category?->name }}</td>
                    <td>{{ $item->purchase_unit_name ?: $item->base_unit }}@if($item->purchase_unit_factor != 1)<div class="muted">= {{ App\Models\InvItem::num($item->purchase_unit_factor) }} {{ $item->base_unit }}</div>@endif</td>
                    <td>{{ $item->count_unit_name ?: $item->base_unit }}@if($item->count_unit_factor != 1)<div class="muted">= {{ App\Models\InvItem::num($item->count_unit_factor) }} {{ $item->base_unit }}</div>@endif</td>
                    <td class="n">{{ App\Models\InvItem::num($item->reorder_level) }} / {{ App\Models\InvItem::num($item->par_level) }}</td>
                    <td class="muted">{{ $item->supplier?->name }}</td>
                    @if($seeCosts)<td class="n">{{ $item->last_cost ? number_format($item->last_cost * ($item->purchase_unit_factor ?: 1), 2) : '—' }}</td>@endif
                    <td class="text-end">@canroute('admin.inventory.items.edit')<a class="iv-btn iv-btn-sm" href="{{ route('admin.inventory.items.edit', $item) }}" aria-label="Edit {{ $item->name }}"><i class="bi bi-pencil"></i></a>@endcanroute</td>
                </tr>
            @empty
                <tr><td colspan="8" class="iv-empty">No items yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $items->links() }}
</div>
@endsection
