@extends('layouts.admin')
@section('page-title', 'Bar Closing Sheets')
@section('content')
@include('admin.inventory._assets')
<div class="iv">
    <div class="iv-head has-ic">
        <div>@include('admin.inventory._head-icon')<div class="iv-crumb">Inventory</div><h1 class="iv-title">Bar closing sheets</h1>
            <div class="iv-sub">One sheet per bar per night: pegs sold, complimentary, and the closing count. The difference against what should be left is the variance.</div></div>
        <div class="iv-actions">
            @foreach($bars as $b)
                <a class="iv-btn {{ $loop->first ? 'iv-btn-gold' : '' }}" href="{{ route('admin.inventory.bar-sheet.show', [$b->id, now()->toDateString()]) }}"><i class="bi bi-cup-straw"></i> Tonight · {{ $b->name }}</a>
            @endforeach
        </div>
    </div>
    @if($bars->isEmpty())<div class="iv-notice iv-notice-warn">Add a location of type Bar in Inventory Setup first.</div>@endif
    <form method="GET" class="iv-filters">
        <select class="iv-in" name="location" aria-label="Bar" data-autosubmit><option value="">All bars</option>
            @foreach($bars as $b)<option value="{{ $b->id }}" @selected(request('location') == $b->id)>{{ $b->name }}</option>@endforeach</select>
    </form>
    <div class="iv-card iv-scroll">
        <table class="iv-t">
            <thead><tr><th>Date</th><th>Bar</th><th>Sheet</th><th class="n">Items</th>@if($seeCosts)<th class="n">Variance</th>@endif<th>Status</th><th>Posted by</th></tr></thead>
            <tbody>
            @forelse($sheets as $s)
                <tr><td><a href="{{ route('admin.inventory.bar-sheet.show', [$s->from_location_id, $s->doc_date->toDateString()]) }}" style="font-weight:600">{{ $s->doc_date->format('D j M Y') }}</a></td>
                    <td>{{ $s->fromLocation?->name }}</td><td class="muted">{{ $s->number }}</td><td class="n">{{ $s->lines_count }}</td>
                    @if($seeCosts)<td class="n {{ $s->total_value < 0 ? 'iv-neg' : '' }}">{{ $s->status === 'posted' ? number_format($s->total_value, 2) : '—' }}</td>@endif
                    <td>@include('admin.inventory._status', ['label' => $s->status_label, 'style' => $s->status_style])</td>
                    <td class="muted">{{ $s->poster?->name }}</td></tr>
            @empty
                <tr><td colspan="7" class="iv-empty">No bar sheets yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $sheets->links() }}
</div>
@endsection
