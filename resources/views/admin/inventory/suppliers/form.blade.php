@extends('layouts.admin')
@section('page-title', $supplier->exists ? 'Edit ' . $supplier->name : 'Add Supplier')
@section('content')
@include('admin.inventory._assets')
@php
    $v = fn ($f, $d = null) => old($f, $supplier->{$f} ?? $d);
    $hasInsight = collect($insight)->filter(fn ($x) => $x !== null)->isNotEmpty();
@endphp
<div class="iv" @unless($hasInsight) style="max-width:820px" @endunless>
    <div class="iv-head has-ic"><div>@include('admin.inventory._head-icon')<div class="iv-crumb"><a href="{{ route('admin.inventory.suppliers.index') }}">Suppliers</a></div>
        <h1 class="iv-title">{{ $supplier->exists ? $supplier->name : 'Add supplier' }}</h1></div></div>
    <div class="{{ $hasInsight ? 'iv-split' : '' }}">
    <form method="POST" action="{{ $supplier->exists ? route('admin.inventory.suppliers.update', $supplier) : route('admin.inventory.suppliers.store') }}">
        @csrf @if($supplier->exists) @method('PUT') @endif
        <div class="iv-card"><div class="iv-card-b iv-grid">
            @foreach(['name' => 'Name', 'contact_person' => 'Contact person', 'phone' => 'Phone', 'email' => 'Email', 'pan_number' => 'PAN / ' . $tax . ' number', 'address' => 'Address'] as $f => $label)
                <div @if($f === 'name' || $f === 'address') style="grid-column:1/-1" @endif><label class="l" for="{{ $f }}">{{ $label }}</label>
                    <input class="form-control @error($f) is-invalid @enderror" id="{{ $f }}" name="{{ $f }}" value="{{ $v($f) }}" @if($f === 'email') type="email" @endif @required($f === 'name')>
                    @error($f)<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            @endforeach
            <div><label class="l" for="currency">Buying currency</label>
                <select class="form-select @error('currency') is-invalid @enderror" id="currency" name="currency">
                    @foreach($currencies as $code => $name)<option value="{{ $code }}" @selected(strtoupper($v('currency', $home) ?? $home) === $code)>{{ $code }} · {{ $name }}</option>@endforeach
                </select>
                @error('currency')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="muted mt-1">Purchase orders to this supplier are always in this currency. Stock is valued in {{ $home }} at the official rate on the day goods arrive.</div></div>
            <div style="grid-column:1/-1"><label class="l" for="notes">Notes</label><textarea class="form-control" id="notes" name="notes" rows="3" placeholder="Delivery days, credit terms…">{{ $v('notes') }}</textarea></div>
            <label class="iv-check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($v('is_active', true))> Active</label>
        </div>
        <div class="iv-sticky">
            <a class="iv-btn" href="{{ route('admin.inventory.suppliers.index') }}">Cancel</a>
            @if($supplier->exists)@canroute('admin.inventory.suppliers.destroy')<button class="iv-btn iv-btn-danger" type="submit" form="deleteSupplier">Delete</button>@endcanroute @endif
            <button class="iv-btn iv-btn-gold" type="submit">Save supplier</button>
        </div></div>
    </form>
    @if($hasInsight)@include('admin.inventory.suppliers._insights')@endif
    </div>
    @if($supplier->exists)
        <form id="deleteSupplier" method="POST" action="{{ route('admin.inventory.suppliers.destroy', $supplier) }}" data-confirm="Delete {{ $supplier->name }}? Suppliers with orders are deactivated instead.">@csrf @method('DELETE')</form>
    @endif
</div>
@endsection
