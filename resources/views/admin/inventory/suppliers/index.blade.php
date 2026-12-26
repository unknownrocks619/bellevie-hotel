@extends('layouts.admin')
@section('page-title', 'Suppliers')
@section('content')
@include('admin.inventory._assets')
<div class="iv">
@section('page-actions')
<div class="ph-scope iv">
    @canroute('admin.inventory.suppliers.merge')<button class="iv-btn" type="button" data-bs-toggle="modal" data-bs-target="#mergeSuppliers"><i class="bi bi-union"></i> Merge</button>@endcanroute
    @canroute('admin.inventory.suppliers.import')<a class="iv-btn" href="{{ route('admin.inventory.suppliers.import') }}"><i class="bi bi-upload"></i> Import</a>@endcanroute @canroute('admin.inventory.suppliers.create')<a class="iv-btn iv-btn-gold" href="{{ route('admin.inventory.suppliers.create') }}"><i class="bi bi-plus-lg"></i> Add supplier</a>@endcanroute
</div>
@endsection
    @include('admin.inventory._import-result')
    <form data-ajax-list method="GET" class="iv-filters">
        <input class="iv-in" style="width:240px" type="search" name="q" value="{{ request('q') }}" placeholder="Name, contact or phone" aria-label="Search suppliers">
        <select class="iv-in" name="status" aria-label="Status" data-autosubmit><option value="">Active</option><option value="inactive" @selected(request('status') === 'inactive')>Inactive</option></select>
        <button class="iv-btn" type="submit">Filter</button>
        @if(request()->hasAny(['q', 'status']))<a href="{{ route('admin.inventory.suppliers.index') }}">Clear</a>@endif
    </form>
    <div class="iv-card iv-scroll">
        <table class="iv-t">
            <thead><tr><th>Supplier</th><th>Contact</th><th>PAN</th><th class="n">Items</th><th class="n">Open orders</th>@if($seeCosts)<th class="n">Bought (90 days)</th>@endif<th>Last delivery</th><th></th></tr></thead>
            <tbody>
            @forelse($suppliers as $s)
                @php $sp = $spend[$s->id] ?? null; @endphp
                <tr>
                    <td style="font-weight:600">{{ $s->name }}@if($s->address)<div class="muted">{{ $s->address }}</div>@endif</td>
                    <td>{{ $s->contact_person }}<div class="muted">{{ $s->phone }}@if($s->phone && $s->email) · @endif{{ $s->email }}</div></td>
                    <td class="muted">{{ $s->pan_number }}</td>
                    <td class="n">{{ $s->items_count }}</td>
                    <td class="n">@if($s->open_orders_count)<a href="{{ route('admin.inventory.purchase-orders.index', ['supplier' => $s->id]) }}">{{ $s->open_orders_count }}</a>@else 0 @endif</td>
                    @if($seeCosts)<td class="n">{{ $sp ? number_format($sp->v, 2) : '—' }}</td>@endif
                    <td class="muted">{{ $sp?->last ? \Carbon\Carbon::parse($sp->last)->format('j M Y') : '—' }}</td>
                    <td class="text-end text-nowrap">
                        @canroute('admin.inventory.purchase-orders.create')<a class="iv-btn iv-btn-sm" href="{{ route('admin.inventory.purchase-orders.create', ['supplier' => $s->id]) }}">New PO</a>@endcanroute
                        @canroute('admin.inventory.suppliers.edit')<a class="iv-btn iv-btn-sm" href="{{ route('admin.inventory.suppliers.edit', $s) }}" aria-label="Edit {{ $s->name }}"><i class="bi bi-pencil"></i></a>@endcanroute
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="iv-empty">No suppliers yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $suppliers->links() }}
    @canroute('admin.inventory.suppliers.merge')
    @error('merge')<div class="alert alert-danger">{{ $message }}</div>@enderror
    <div class="modal fade" id="mergeSuppliers" tabindex="-1" aria-labelledby="mergeTitle" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" method="POST" action="{{ route('admin.inventory.suppliers.merge') }}" data-confirm="Merge these two suppliers? This cannot be undone.">
                @csrf
                <div class="modal-header"><h2 class="modal-title h6" id="mergeTitle">Merge two suppliers</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    @foreach(['from' => 'Remove this supplier', 'into' => 'Keep this supplier'] as $field => $label)
                        <label class="form-label fw-semibold" for="merge_{{ $field }}">{{ $label }}</label>
                        <select class="form-select mb-3" id="merge_{{ $field }}" name="{{ $field }}" required>
                            <option value="">Choose…</option>
                            @foreach($mergeable as $m)<option value="{{ $m->id }}" @selected(old($field) == $m->id)>{{ $m->name }}{{ $m->is_active ? '' : ' (inactive)' }}</option>@endforeach
                        </select>
                    @endforeach
                    <p class="muted small mb-0">Purchase orders, stock entries and items of the first move to the second. Contact details the kept one is missing are copied over.</p>
                </div>
                <div class="modal-footer"><button class="iv-btn" type="button" data-bs-dismiss="modal">Cancel</button><button class="iv-btn iv-btn-gold" type="submit">Merge</button></div>
            </form>
        </div>
    </div>
    @endcanroute
</div>
@endsection
