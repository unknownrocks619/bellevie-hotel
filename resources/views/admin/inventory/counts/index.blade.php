@extends('layouts.admin')
@section('page-title', 'Stock Counts')
@section('content')
@include('admin.inventory._assets')
<div class="iv">
    <div class="iv-head has-ic">
        <div>@include('admin.inventory._head-icon')<div class="iv-crumb">Inventory</div><h1 class="iv-title">Stock counts</h1>
            <div class="iv-sub">Count what is on the shelf; posting sets the balance to the count and records the difference as a variance.</div></div>
        <div class="iv-actions">
            @canroute('admin.inventory.bar-sheet.index')<a class="iv-btn" href="{{ route('admin.inventory.bar-sheet.index') }}"><i class="bi bi-cup-straw"></i> Bar closing sheets</a>@endcanroute
            @canroute('admin.inventory.counts.create')<a class="iv-btn iv-btn-gold" href="{{ route('admin.inventory.counts.create') }}"><i class="bi bi-plus-lg"></i> Start a count</a>@endcanroute
        </div>
    </div>
    <form method="GET" class="iv-filters">
        <select class="iv-in" name="location" aria-label="Location" data-autosubmit><option value="">All locations</option>
            @foreach($locations as $l)<option value="{{ $l->id }}" @selected(request('location') == $l->id)>{{ $l->name }}</option>@endforeach</select>
        <select class="iv-in" name="status" aria-label="Status" data-autosubmit><option value="">Any status</option>
            <option value="draft" @selected(request('status') === 'draft')>In progress</option><option value="posted" @selected(request('status') === 'posted')>Posted</option></select>
        @if(request()->hasAny(['location', 'status']))<a href="{{ route('admin.inventory.counts.index') }}">Clear</a>@endif
    </form>
    <div class="iv-card iv-scroll">
        <table class="iv-t">
            <thead><tr><th>Count</th><th>Date</th><th>Location</th><th class="n">Items</th>@if($seeCosts)<th class="n">Variance</th>@endif<th>Status</th><th>By</th></tr></thead>
            <tbody>
            @forelse($counts as $c)
                <tr><td><a href="{{ route('admin.inventory.counts.show', $c) }}" style="font-weight:600">{{ $c->number }}</a></td>
                    <td>{{ $c->doc_date->format('j M Y') }}</td><td>{{ $c->fromLocation?->name }}</td><td class="n">{{ $c->lines_count }}</td>
                    @if($seeCosts)<td class="n {{ $c->total_value < 0 ? 'iv-neg' : '' }}">{{ $c->status === 'posted' ? number_format($c->total_value, 2) : '—' }}</td>@endif
                    <td>@include('admin.inventory._status', ['label' => $c->status === 'draft' ? 'In progress' : $c->status_label, 'style' => $c->status_style])</td>
                    <td class="muted">{{ $c->poster?->name ?? $c->creator?->name }}</td></tr>
            @empty
                <tr><td colspan="7" class="iv-empty">No counts yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $counts->links() }}
</div>
@endsection
