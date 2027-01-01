@extends('layouts.admin')
@section('page-title', $po->exists ? 'Edit ' . $po->number : 'New Purchase Order')
@section('content')
@include('admin.inventory._assets')
@php
    $lines = old('lines', $po->exists ? $po->lines->map(fn ($l) => ['item_id' => $l->item_id, 'qty_entered' => $l->qty_entered, 'unit' => $l->unit, 'unit_name' => $l->unit_name, 'unit_price' => $l->unit_price, 'department_id' => $l->department_id, 'discount_pct' => $l->discount_pct, 'tax_rate' => $l->tax_rate, 'eng_make' => $l->eng_make, 'eng_model' => $l->eng_model, 'eng_warranty_months' => $l->eng_warranty_months])->all() : []);
    if (!$lines) { $lines = [[]]; }
@endphp
<div class="iv">
@section('page-heading')
    {{ $po->exists ? $po->number : 'New purchase order' }}
@endsection
@section('page-sub')
    Saved as a draft. Submit it to order: totals above {{ $cur }}{{ number_format($limit) }} (converted at the official rate) wait for approval first.
@endsection
    @if($po->exists && $po->status !== 'draft')<div class="iv-notice iv-notice-warn">{{ $po->number }} is {{ $po->status_label }}. If you save changes it goes back to draft and must be submitted again{{ $po->status === 'ordered' ? ' (and approved if over the limit). Send the supplier the updated order.' : ' and approved.' }}</div>@endif
    @if($po->rejected_note)<div class="iv-notice iv-notice-red"><strong>Sent back:</strong> {{ $po->rejected_note }}</div>@endif
    @if($errors->any())<div class="iv-notice iv-notice-red">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ $po->exists ? route('admin.inventory.purchase-orders.update', $po) : route('admin.inventory.purchase-orders.store') }}">
        @csrf @if($po->exists) @method('PUT') @endif
        <div class="iv-card"><div class="iv-card-b iv-grid">
            <div><label class="l" for="supplier_id">Supplier</label>
                <select class="form-select" id="supplier_id" name="supplier_id" required data-supplier-picker @if(auth()->user()->canRoute('admin.inventory.suppliers.store')) data-add-url="{{ route('admin.inventory.suppliers.store') }}"@endif><option value="">Choose…</option>
                    @foreach($suppliers as $s)<option value="{{ $s->id }}" data-currency="{{ strtoupper($s->currency ?: $home) }}" @selected(old('supplier_id', $po->supplier_id) == $s->id)>{{ $s->name }}</option>@endforeach</select>
                <div class="muted mt-1">Prices in <strong data-currency-label>{{ $po->currency ?: $home }}</strong>, the supplier's currency.</div></div>
            <div><label class="l" for="location_id">Deliver to</label>
                <select class="form-select" id="location_id" name="location_id" required>
                    @foreach($locations as $l)<option value="{{ $l->id }}" @selected(old('location_id', $po->location_id) == $l->id)>{{ $l->name }}</option>@endforeach</select></div>
            <div><label class="l" for="prices_include_tax">Prices</label>
                <select class="form-select" id="prices_include_tax" name="prices_include_tax" data-vat-mode>
                    <option value="0" @selected(!(bool) old('prices_include_tax', $po->prices_include_tax))>Before {{ $tax }} ({{ $tax }} added on top)</option>
                    <option value="1" @selected((bool) old('prices_include_tax', $po->prices_include_tax))>Include {{ $tax }} ({{ $tax }} is part of the price)</option>
                </select></div>
            <div><label class="l" for="order_date">Order date</label><input class="form-control" type="date" id="order_date" name="order_date" value="{{ old('order_date', $po->order_date?->toDateString()) }}" required></div>
            <div><label class="l" for="expected_date">Expected delivery</label><input class="form-control" type="date" id="expected_date" name="expected_date" value="{{ old('expected_date', $po->expected_date?->toDateString()) }}"></div>
            <div style="grid-column:1/-1"><label class="l" for="notes">Notes for the supplier</label><textarea class="form-control" id="notes" name="notes" rows="2">{{ old('notes', $po->notes) }}</textarea></div>
        </div></div>

        <div class="iv-card">
            <div class="iv-card-h">Items</div>
            <div class="iv-scroll">
            <table class="iv-t iv-lines" data-tax-inclusive="{{ (bool) old('prices_include_tax', $po->prices_include_tax) ? 1 : 0 }}" data-breakdown="#poBreakdown" data-home="{{ $home }}" data-items='@json($items)' data-search-url="{{ route('admin.inventory.item-search') }}" data-unit="purchase" data-total="#poTotal" @if(count($departments)) data-narrow-by-department @endif>
                <thead><tr>@if(count($departments))<th>For department</th>@endif<th>Item</th><th>Quantity</th><th>Unit</th><th>Price per unit (<span data-currency-label>{{ $po->currency ?: $home }}</span>)</th><th>Discount %</th><th>Tax</th><th class="n">Line total</th><th></th></tr></thead>
                <tbody>
                @foreach($lines as $n => $line)
                    @include('admin.inventory._line', ['n' => $n, 'line' => $line, 'items' => $items, 'priced' => true, 'reasons' => null, 'note' => false, 'departments' => $departments, 'departmentFirst' => true, 'taxRates' => $taxRates, 'records' => true])
                @endforeach
                </tbody>
            </table>
            </div>
            <template data-line-template>@include('admin.inventory._line', ['n' => '__N__', 'line' => [], 'items' => $items, 'priced' => true, 'reasons' => null, 'note' => false, 'departments' => $departments, 'departmentFirst' => true, 'taxRates' => $taxRates, 'records' => true])</template>
            <div class="iv-add-row"><button class="iv-btn iv-btn-sm" type="button" data-add-line><i class="bi bi-plus-lg"></i> Add item</button></div>
            <div class="muted px-3 pb-2">"For department" = who the goods are for. Choose it first and the item list shows only that department's items. When they arrive they go into the delivery location and are handed straight on to that department. The same item can be on two lines for two departments.@if(empty($mustChoose)) "Store" keeps them in the delivery location.@else You can order only for your own departments.@endif</div>
            <div class="iv-total-bar" id="poBreakdown" style="flex-direction:column;align-items:flex-end;gap:2px">
                <div class="muted">Subtotal <span data-sum="gross" style="display:inline-block;min-width:110px">0.00</span></div>
                <div class="muted">Discount <span data-sum="disc" style="display:inline-block;min-width:110px">0.00</span></div>
                <div class="muted"><span data-tax-heading>{{ (bool) old('prices_include_tax', $po->prices_include_tax) ? $tax . ' included' : 'Tax' }}</span> <span data-sum="tax" style="display:inline-block;min-width:110px">0.00</span></div>
                <div>Total <span data-currency-label>{{ $po->currency ?: $home }}</span> <span id="poTotal" style="display:inline-block;min-width:110px">0.00</span></div>
            </div>
        </div>

        <div class="iv-sticky">
            <a class="iv-btn" href="{{ $po->exists ? route('admin.inventory.purchase-orders.show', $po) : route('admin.inventory.purchase-orders.index') }}">Cancel</a>
            <button class="iv-btn" type="submit" name="action" value="save">Save draft</button>
            <button class="iv-btn iv-btn-gold" type="submit" name="action" value="submit">Save &amp; submit</button>
        </div>
    </form>
</div>
@endsection
