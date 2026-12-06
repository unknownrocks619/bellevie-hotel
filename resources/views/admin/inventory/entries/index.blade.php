@extends('layouts.admin')
@section('page-title', 'Stock Entries')
@section('content')
@include('admin.inventory._assets')
@php use App\Models\InvDocument; $qs = request()->except(['tab', 'page']); @endphp
<div class="iv">
    <div class="iv-head has-ic">
        <div>@include('admin.inventory._head-icon')
            <div class="iv-crumb">Inventory</div>
            <h1 class="iv-title">Stock entries</h1>
            <div class="iv-sub">Everything that moved stock: goods received, issues, transfers, wastage, counts, bar sheets. Posted entries are locked.</div>
        </div>
        <div class="iv-actions">@include('admin.inventory._new-entry')</div>
    </div>

    <nav class="iv-tabs" aria-label="Status">
        @foreach(\App\Http\Controllers\Admin\Inventory\EntryController::TABS as $k => $label)
            <a href="{{ route('admin.inventory.entries.index', $qs + ($k === 'all' ? [] : ['tab' => $k])) }}" class="{{ $tab === $k ? 'on' : '' }}">{{ $label }}
                <span class="c">{{ $k === 'all' ? $counts->sum() : ($counts[$k] ?? 0) }}</span></a>
        @endforeach
    </nav>

    <form method="GET" class="iv-filters">
        @if($tab !== 'all')<input type="hidden" name="tab" value="{{ $tab }}">@endif
        <input class="iv-in" style="width:200px" type="search" name="q" value="{{ request('q') }}" placeholder="Entry or bill number" aria-label="Search">
        <select class="iv-in" name="type" aria-label="Type" data-autosubmit>
            <option value="">All types</option>
            @foreach(InvDocument::TYPES as $k => $t)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $t[1] }}</option>@endforeach
        </select>
        <select class="iv-in" name="location" aria-label="Location" data-autosubmit>
            <option value="">All locations</option>
            @foreach($locations as $l)<option value="{{ $l->id }}" @selected(request('location') == $l->id)>{{ $l->name }}</option>@endforeach
        </select>
        <input class="iv-in" type="date" name="from" value="{{ request('from') }}" aria-label="From date">
        <input class="iv-in" type="date" name="to" value="{{ request('to') }}" aria-label="To date">
        <button class="iv-btn" type="submit">Filter</button>
        @if(request()->hasAny(['q', 'type', 'location', 'from', 'to']))<a href="{{ route('admin.inventory.entries.index') }}">Clear</a>@endif
    </form>

    <div class="iv-card iv-scroll">
        <table class="iv-t">
            <thead><tr><th>Entry</th><th>Date</th><th>Type</th><th>Where</th><th>Supplier / reason</th><th class="n">Lines</th>@if($seeCosts)<th class="n">Value</th>@endif<th>Status</th><th>By</th></tr></thead>
            <tbody>
            @forelse($entries as $e)
                <tr>
                    <td><a href="{{ route('admin.inventory.entries.show', $e) }}" style="font-weight:600">{{ $e->number }}</a>@if($e->bill_number)<div class="muted">Bill {{ $e->bill_number }}</div>@endif</td>
                    <td>{{ $e->doc_date->format('j M Y') }}</td>
                    <td>@include('admin.inventory._status', ['label' => $e->type_label, 'style' => $e->type_style])</td>
                    <td>{{ $e->route_text }}</td>
                    <td class="muted">{{ $e->supplier?->name ?? ($e->reason ? (InvDocument::REASONS[$e->reason] ?? $e->reason) : '') }}</td>
                    <td class="n">{{ $e->lines_count }}</td>
                    @if($seeCosts)<td class="n {{ $e->total_value < 0 ? 'iv-neg' : '' }}">{{ $e->status === 'posted' || $e->status === 'reversed' ? number_format($e->total_value, 2) : '—' }}</td>@endif
                    <td>@include('admin.inventory._status', ['label' => $e->status_label, 'style' => $e->status_style])</td>
                    <td class="muted">{{ $e->creator?->name }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="iv-empty">No entries yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $entries->links() }}
</div>
@endsection
