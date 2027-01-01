@extends('layouts.admin')
@section('page-title', 'Inventory Items')
@section('content')
@include('admin.inventory._assets')
<div class="iv">
@section('page-heading')
    Items
@endsection
@section('page-sub')
    What you stock, the units it's bought and counted in, and when to reorder.
@endsection
@section('page-actions')
<div class="ph-scope iv">
    @canroute('admin.inventory.items.units')<a class="iv-btn" href="{{ route('admin.inventory.items.index', ['units' => 'all']) }}" data-full-load><i class="bi bi-rulers"></i> Edit units</a>@endcanroute
    @canroute('admin.inventory.items.import')<a class="iv-btn" href="{{ route('admin.inventory.items.import') }}"><i class="bi bi-upload"></i> Import</a>@endcanroute @canroute('admin.inventory.items.create')<a class="iv-btn iv-btn-gold" href="{{ route('admin.inventory.items.create') }}"><i class="bi bi-plus-lg"></i> Add item</a>@endcanroute
</div>
@endsection
    @include('admin.inventory._import-result')
    @if($missingCount)
        <a class="alert alert-warning d-flex align-items-center gap-2 text-decoration-none" role="alert" data-full-load href="{{ route('admin.inventory.items.index', ['units' => 'missing']) }}">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <span><strong>{{ $missingCount }} {{ Str::plural('item', $missingCount) }}</strong> {{ $missingCount === 1 ? 'is' : 'are' }} missing a measurement unit.</span>
            <span class="ms-auto fw-semibold text-nowrap">Show and fix <i class="bi bi-arrow-right"></i></span>
        </a>
    @endif
    <form data-ajax-list method="GET" action="{{ route('admin.inventory.items.index') }}" class="iv-filters">
        <input class="iv-in" style="width:240px" type="search" name="q" value="{{ request('q') }}" placeholder="Search item or SKU" aria-label="Search items">
        <select class="iv-in" name="category" aria-label="Category" data-autosubmit>
            <option value="">All categories</option>
            @foreach($categories as $c)<option value="{{ $c->id }}" @selected(request('category') == $c->id)>{{ $c->name }}</option>@endforeach
        </select>
        @if($departments->isNotEmpty())
            <select class="iv-in" name="department" aria-label="Department" data-autosubmit>
                <option value="">All departments</option>
                @unless($limit->active())<option value="none" @selected($department === 'none')>No department</option>@endunless
                @foreach($departments as $d)<option value="{{ $d->id }}" @selected((int) $department === $d->id)>{{ $d->name }}</option>@endforeach
            </select>
        @endif
        <select class="iv-in" name="status" aria-label="Status" data-autosubmit>
            <option value="">Active</option><option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
        </select>
        <button class="iv-btn" type="submit">Filter</button>
        @if(request()->anyFilled(['q', 'category', 'status', 'department']))<a href="{{ route('admin.inventory.items.index') }}">Clear</a>@endif
    </form>
    @php
        $canEdit = auth()->user()->canRoute('admin.inventory.items.units');
        $canSet = $departments->isNotEmpty() && auth()->user()->canRoute('admin.inventory.items.departments');
    @endphp
    @if($errors->any())<div class="alert alert-danger">Nothing was saved. {{ $errors->first() }}</div>@endif
    <style>.iv .iv-units th, .iv .iv-units td { padding-left: 8px; padding-right: 8px; } .iv .iv-sticky[hidden] { display: none; }
        .iv .iv-bars { position: sticky; bottom: 0; z-index: 5; } .iv .iv-bars .iv-sticky { position: static; flex-wrap: wrap; }
        .iv .iv-units td.iv-pick:first-child, .iv .iv-units th.iv-pick:first-child { width: 36px; min-width: 0; padding-right: 0; }</style>
    @if($canEdit)<p class="muted small">Change units here and save them together. The small number is how many base units are in one.</p>@endif
    @if($canSet)
        <p class="muted small">Tick items to give several their departments at once.</p>
        <form id="itemDepartments" method="POST" action="{{ route('admin.inventory.items.departments') }}">@csrf<input type="hidden" name="departments[]" value=""></form>
    @endif
    <form method="POST" action="{{ route('admin.inventory.items.units') }}" data-unit-form>
        @csrf
        <div class="iv-card iv-scroll">
            <table class="iv-t iv-units">
                <thead><tr>@if($canSet)<th class="iv-pick"><input type="checkbox" data-pick-all aria-label="Select every item on this page"></th>@endif<th>Item</th><th>Base unit</th><th>Bought in · size</th><th>Counted in · size</th><th class="n">Reorder / par</th><th>Supplier</th>@if($seeCosts)<th class="n">Last cost</th>@endif<th></th></tr></thead>
                <tbody>
                @forelse($items as $item)
                    @php $mine = $limit->ownsItem($item); @endphp
                    <tr data-unit-row="{{ $item->id }}">
                        @if($canSet)<td class="iv-pick">@if($mine)<input type="checkbox" data-pick value="{{ $item->id }}" aria-label="Select {{ $item->name }}">@endif</td>@endif
                        <td style="min-width:150px"><a href="{{ route('admin.inventory.items.show', $item) }}" style="font-weight:600;color:#111827;text-decoration:none">{{ $item->name }}</a>
                            <div class="muted">{{ collect([$item->sku, $item->category?->name])->filter()->implode(' · ') }}@if($item->is_liquor) · {{ (float) $item->bottle_ml }} ml, pegs {{ (float) $item->peg_small_ml }}/{{ (float) $item->peg_large_ml }}@endif</div>
                            <div class="d-flex flex-wrap gap-1 mt-1">@forelse($item->departments as $d)<span class="iv-pill iv-pill-mute">{{ $d->name }}</span>@empty<span class="muted">No department</span>@endforelse</div></td>
                        @include('admin.inventory.items._unit-cells', ['canEdit' => $canEdit && $mine])
                        <td class="n">{{ App\Models\InvItem::num($item->reorder_level) }} / {{ App\Models\InvItem::num($item->par_level) }}</td>
                        <td class="muted">{{ $item->supplier?->name }}</td>
                        @if($seeCosts)<td class="n">{{ $item->last_cost ? number_format($item->last_cost * ($item->purchase_unit_factor ?: 1), 2) : '—' }}</td>@endif
                        <td class="text-end">@if($mine) @canroute('admin.inventory.items.edit')<a class="iv-btn iv-btn-sm" href="{{ route('admin.inventory.items.edit', $item) }}" aria-label="Edit {{ $item->name }}"><i class="bi bi-pencil"></i></a>@endcanroute @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="iv-empty">{{ request()->anyFilled(['q', 'category', 'status', 'department']) ? 'No items match.' : 'No items yet.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="iv-bars">
            @if($canSet)
                {{-- These belong to the departments form above: a form cannot sit inside the units form. --}}
                <div class="iv-sticky" id="pickBar" hidden>
                    <span class="me-auto fw-semibold" id="pickCount"></span>
                    @foreach($departments as $d)<label class="iv-check"><input type="checkbox" name="departments[]" value="{{ $d->id }}" form="itemDepartments"> {{ $d->name }}</label>@endforeach
                    <button class="iv-btn iv-btn-gold" type="submit" form="itemDepartments">Set departments</button>
                </div>
            @endif
            @if($canEdit)
                <div class="iv-sticky" id="unitBar" hidden>
                    <span class="me-auto fw-semibold" id="unitCount"></span>
                    <button class="iv-btn" type="button" data-unit-discard>Discard</button>
                    <button class="iv-btn iv-btn-gold" type="submit">Save changes</button>
                </div>
            @endif
        </div>
    </form>
    @include('admin.inventory.items._unit-names')
    @include('admin.inventory.items._units-js')
    @include('admin.inventory.items._departments-js')
    {{ $items->links() }}
</div>
@endsection
