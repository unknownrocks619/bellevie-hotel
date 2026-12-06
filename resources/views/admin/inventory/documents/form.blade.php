@extends('layouts.admin')
@php
    use App\Models\InvDocument;
    $type = old('type', $doc->type);
    $title = $doc->exists ? $doc->number : 'New ' . strtolower(InvDocument::TYPES[$type][1]);
    $isPriced = in_array($type, $priced, true);
    $reasonList = match ($type) { 'wastage' => InvDocument::WASTAGE_REASONS, 'complimentary' => InvDocument::COMP_REASONS, default => null };
    $lines = old('lines', $doc->exists ? $doc->lines->map(fn ($l) => $l->only(['item_id', 'department_id', 'qty_entered', 'unit', 'unit_name', 'unit_price', 'reason', 'note']) + ['expiry_date' => $l->expiry_date?->toDateString()])->all() : []);
    if (!$lines) { $lines = [[]]; }
    $action = $doc->exists ? route("admin.inventory.{$group}.update", $doc) : route("admin.inventory.{$group}.store");
    $showPrice = $isPriced && ($seeCosts || $type !== 'purchase_return');
@endphp
@section('page-title', $title)
@section('content')
@include('admin.inventory._assets')
<div class="iv">
    <div class="iv-head has-ic">
        <div>@include('admin.inventory._head-icon')<div class="iv-crumb"><a href="{{ route('admin.inventory.entries.index') }}">Stock entries</a></div>
            <h1 class="iv-title">{{ $title }} @if($doc->exists)@include('admin.inventory._status', ['label' => $doc->status_label, 'style' => $doc->status_style])@endif</h1>
            <div class="iv-sub">
                @switch($type)
                    @case('issue') Stock handed from the store to a department (kitchen, bar…). @break
                    @case('transfer') Stock moved between two locations. @break
                    @case('wastage') Stock thrown away: spoiled, broken, expired. Worth more than {{ $cur }}{{ number_format($approvalValue) }} needs approval. @break
                    @case('complimentary') Stock given away or used without a sale: staff meals, guest complimentary, owner use. @break
                    @case('purchase') Goods bought without a purchase order. Use a purchase order when you can. @break
                    @case('purchase_return') Goods sent back to the supplier. @break
                    @case('opening') Stock already on the shelves when you start using inventory. @break
                @endswitch
            </div></div>
        @if(!$doc->exists && count($def['types']) > 1)
        <div class="iv-tabs mb-0" style="border:0">
            @foreach($def['types'] as $t)<a href="{{ route("admin.inventory.{$group}.create", ['type' => $t]) }}" class="{{ $type === $t ? 'on' : '' }}">{{ InvDocument::TYPES[$t][1] }}</a>@endforeach
        </div>
        @endif
    </div>
    @if($doc->status === 'pending_approval')
        <div class="iv-notice iv-notice-red">Waiting for approval. Nothing has moved yet.
            @canroute('admin.inventory.wastage.approve')
            <form method="POST" action="{{ route('admin.inventory.wastage.approve', $doc) }}" class="d-inline" data-confirm="Approve and post {{ $doc->number }}?">@csrf<button class="iv-btn iv-btn-gold iv-btn-sm ms-2">Approve &amp; post</button></form>
            @endcanroute</div>
    @endif
    @if($errors->any())<div class="iv-notice iv-notice-red">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <form method="POST" action="{{ $action }}" id="docForm" enctype="multipart/form-data">
        @csrf @if($doc->exists) @method('PUT') @endif
        <input type="hidden" name="type" value="{{ $type }}">
        <fieldset @disabled($doc->status === 'pending_approval')>
        <div class="iv-card"><div class="iv-card-b iv-grid">
            <div><label class="l" for="doc_date">Date</label><input class="form-control" type="date" id="doc_date" name="doc_date" value="{{ old('doc_date', $doc->doc_date?->toDateString()) }}" max="{{ now()->toDateString() }}" required></div>
            @if(in_array($type, $needsFrom, true))
            <div><label class="l" for="from_location_id">{{ in_array($type, ['wastage', 'complimentary']) ? 'Location' : 'From' }}</label>
                <select class="form-select" id="from_location_id" name="from_location_id" required @unless($doc->exists) data-reload="{{ route("admin.inventory.{$group}.create", ['type' => $type]) }}" @endunless>
                    <option value="">Choose…</option>
                    @foreach($locations as $l)<option value="{{ $l->id }}" @selected(old('from_location_id', $doc->from_location_id) == $l->id)>{{ $l->name }}</option>@endforeach</select>
                <div class="hint">Available stock shown for this location.</div></div>
            @endif
            @if(in_array($type, $needsTo, true))
            <div><label class="l" for="to_location_id">{{ in_array($type, ['purchase', 'opening']) ? 'Into' : 'To' }}</label>
                <select class="form-select" id="to_location_id" name="to_location_id" required><option value="">Choose…</option>
                    @foreach($locations as $l)<option value="{{ $l->id }}" @selected(old('to_location_id', $doc->to_location_id) == $l->id)>{{ $l->name }}</option>@endforeach</select></div>
            @endif
            @if(in_array($type, ['purchase', 'purchase_return'], true))
            <div><label class="l" for="supplier_id">Supplier</label>
                <select class="form-select" id="supplier_id" name="supplier_id" required><option value="">Choose…</option>
                    @foreach($suppliers as $s)<option value="{{ $s->id }}" data-currency="{{ strtoupper($s->currency ?: $home) }}" @selected(old('supplier_id', $doc->supplier_id) == $s->id)>{{ $s->name }}</option>@endforeach</select>
                <div class="muted mt-1">Prices in <strong data-currency-label>{{ $home }}</strong>, the supplier's currency.</div></div>
            <div><label class="l" for="bill_number">{{ $type === 'purchase' ? 'Bill number' : 'Debit note number' }}</label><input class="form-control" id="bill_number" name="bill_number" value="{{ old('bill_number', $doc->bill_number) }}"></div>
            @if($seeCosts)<div><label class="l" for="bill_amount">Bill amount ({{ trim($cur) }})</label><input class="form-control" type="number" step="0.01" min="0" id="bill_amount" name="bill_amount" value="{{ old('bill_amount', $doc->bill_amount) }}"></div>@endif
            @endif
            @if($reasonList)
            <div><label class="l" for="reason">Reason for every line</label>
                <select class="form-select" id="reason" name="reason"><option value="">Per line</option>
                    @foreach($reasonList as $r)<option value="{{ $r }}" @selected(old('reason', $doc->reason) === $r)>{{ InvDocument::REASONS[$r] }}</option>@endforeach</select></div>
            @endif
            <div style="grid-column:1/-1"><label class="l" for="notes">Notes</label><input class="form-control" id="notes" name="notes" value="{{ old('notes', $doc->notes) }}"></div>
            @if(in_array($type, App\Http\Controllers\Admin\Inventory\AttachmentController::TYPES, true))
                @include('admin.inventory._receipt-input')
                @if($doc->exists && ($n = $doc->attachments()->count()))<div style="grid-column:1/-1" class="muted">{{ $n }} {{ Str::plural('file', $n) }} already attached: see <a href="{{ route('admin.inventory.entries.show', $doc) }}#receipts-card">{{ $doc->number }}</a>.</div>@endif
            @endif
        </div></div>

        <div class="iv-card">
            <div class="iv-card-h">Items</div>
            <div class="iv-scroll">
            <table class="iv-t iv-lines" data-home="{{ $home }}" data-items='@json($items)' data-search-url="{{ route('admin.inventory.item-search') }}" data-location="{{ $stockLocation }}" data-unit="{{ in_array($type, ['purchase', 'purchase_return']) ? 'purchase' : 'count' }}" data-total="#docTotal">
                <thead><tr><th>Item</th>@if($type === 'purchase')<th>For department</th>@endif<th>Quantity</th><th>Unit</th>
                    @if($showPrice)<th>Price per unit</th><th class="n">Amount</th>@endif
                    @if($reasonList)<th>Reason</th>@endif
                    @if($type === 'purchase')<th>Expiry</th>@endif
                    <th>Note</th><th></th></tr></thead>
                <tbody>
                @foreach($lines as $n => $line)
                    @include('admin.inventory._line', ['n' => $n, 'line' => $line, 'items' => $items, 'priced' => $showPrice, 'reasons' => $reasonList, 'expiry' => $type === 'purchase', 'departments' => $type === 'purchase' ? $departments : null])
                @endforeach
                </tbody>
            </table>
            </div>
            <template data-line-template>@include('admin.inventory._line', ['n' => '__N__', 'line' => [], 'items' => $items, 'priced' => $showPrice, 'reasons' => $reasonList, 'expiry' => $type === 'purchase', 'departments' => $type === 'purchase' ? $departments : null])</template>
            <div class="iv-add-row"><button class="iv-btn iv-btn-sm" type="button" data-add-line><i class="bi bi-plus-lg"></i> Add item</button></div>
            @if($showPrice || $seeCosts)<div class="iv-total-bar">@if($showPrice && in_array($type, ['purchase', 'purchase_return']))Total <span data-currency-label>{{ $home }}</span>@elseif($showPrice)Total {{ trim($cur) }}@else Estimated value at cost {{ trim($cur) }}@endif <span id="docTotal">0.00</span></div>@endif
        </div>
        </fieldset>

        <div class="iv-sticky">
            @if($doc->exists && $doc->status === 'draft')
                <button class="iv-btn iv-btn-danger me-auto" type="submit" form="deleteDoc">Delete draft</button>
            @endif
            <a class="iv-btn" href="{{ route('admin.inventory.entries.index') }}">Back</a>
            @if($doc->status !== 'pending_approval')
                <button class="iv-btn" type="submit" name="action" value="save">Save draft</button>
                @if($canPost)<button class="iv-btn iv-btn-gold" type="submit" name="action" value="post" data-confirm="Post this entry? Stock moves at once and the entry is locked.">Save &amp; post</button>
                @else<span class="muted align-self-center">You can save a draft; someone with posting rights posts it.</span>@endif
            @endif
        </div>
    </form>
    @if($doc->exists && $doc->status === 'draft')
        <form id="deleteDoc" method="POST" action="{{ route("admin.inventory.{$group}.destroy", $doc) }}" data-confirm="Delete draft {{ $doc->number }}?">@csrf @method('DELETE')</form>
    @endif
</div>
@push('page_script')
<script>
/* New entry: changing "From" before anything is typed reloads the form so the available stock matches the location. */
(function () {
    var form = document.getElementById('docForm'), from = document.getElementById('from_location_id');
    form.addEventListener('input', function (e) { if (e.target !== from) { form.dataset.dirty = '1'; } });
    if (from && from.dataset.reload) {
        from.addEventListener('change', function () { if (!form.dataset.dirty) { location.href = from.dataset.reload + '&from=' + from.value; } });
    }
})();
</script>
@endpush
@endsection
