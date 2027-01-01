@extends('layouts.admin')
@section('page-title', 'Machines')
@section('content')
@include('admin.engineering._assets')
@php
    use App\Support\EngineeringUi as Ui;
    $canShow = auth()->user()->canRoute('admin.engineering.machines.show');
@endphp
@section('page-actions')
<div class="ph-scope iv">
    @canroute('admin.engineering.machines.create')<a class="iv-btn" href="{{ route('admin.engineering.machines.create') }}">Add a machine</a>@endcanroute
    @canroute('admin.engineering.report.create')<a class="iv-btn iv-btn-gold" href="{{ route('admin.engineering.report.create') }}" data-report-src="{{ route('admin.engineering.report.create', ['embed' => 1]) }}"><i class="bi bi-plus-lg"></i> Report a problem</a>@endcanroute
</div>
@endsection
<div class="iv eng">
    <form data-ajax-list method="GET" class="iv-filters">
        <input class="iv-in" style="width:280px" type="search" name="q" value="{{ $q }}" placeholder="Room, machine or serial number" aria-label="Search machines">
        <select class="iv-in" name="show" aria-label="Which" data-autosubmit>
            <option value="">In rooms and places</option>
            <option value="stock" @selected($show === 'stock')>Still in stock</option>
            <option value="retired" @selected($show === 'retired')>Retired</option>
        </select>
        <button class="iv-btn" type="submit">Filter</button>
        @if($q !== '' || $show !== '')<a href="{{ route('admin.engineering.machines.index', ['reset' => 1]) }}">Clear</a>@endif
    </form>

    <div class="iv-card">
        @php
            [$heading, $about] = match ($show) {
                'stock'   => ['Still in stock', 'Pieces that have not been put into use yet.'],
                'retired' => ['Retired', 'Machines and parts no longer in use. Their history is kept.'],
                default   => ['All machines', 'In rooms and in other places. A machine keeps its history when it is moved.'],
            };
        @endphp
        <div class="iv-card-h"><span>{{ $heading }}<span class="iv-card-sub">{{ $about }}</span></span></div>
        <div class="iv-scroll">
            <table class="iv-t">
                <thead><tr><th>Where</th><th>Machine</th><th>Make and model</th><th>Warranty until</th><th>Next check</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($machines as $asset)
                    @php [$tone, $words] = Ui::status($asset, (int) $asset->open_problems); @endphp
                    <tr @if($canShow) data-href="{{ route('admin.engineering.machines.show', $asset) }}" @endif>
                        <td><strong>{{ $asset->whereLabel() }}</strong></td>
                        <td>@if($canShow)<a href="{{ route('admin.engineering.machines.show', $asset) }}">{{ $asset->type }}</a>@else{{ $asset->type }}@endif
                            @if($asset->serial)<div class="muted">{{ $asset->serial }}</div>@endif</td>
                        <td>{{ trim($asset->make . ' ' . $asset->model) ?: '—' }}</td>
                        <td class="text-nowrap">{{ Ui::warrantyUntil($asset) }}</td>
                        <td class="text-nowrap">{{ Ui::date($asset->next_check_on) }}</td>
                        <td><span class="iv-pill iv-pill-{{ $tone }}">{{ $words }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="iv-empty">{{ $q !== '' || $show !== '' ? 'No machine matches.' : 'No machine yet. Add the first one.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    {{ $machines->links() }}
</div>
@endsection
