@extends('layouts.admin')
@section('page-title', 'Room ' . $room->number . ' · History')
@section('content')
@include('admin.sheet._ui')
@include('admin.sheet._company-ui')
@php
    $me = auth()->user();
    $sortLink = fn (string $key, string $label) => \App\Support\SheetUi::sortLink($key, $label, $f, \App\Http\Controllers\Admin\Sheet\RoomHistoryController::SORTS, 'admin.sheet.rooms.history', [$room]);
    $dueColor = fn ($v) => \App\Support\SheetUi::dueColor((float) $v);
    $m = fn ($v) => number_format((float) $v, 2);
    $k = fn ($v) => $currency . number_format((float) $v, 0);
    $d = fn ($c) => $c ? $c->format('d/m/Y') : '–';
    $keep = request()->except(['page', 'restore']);
    $filtered = $f['q'] !== '' || $f['company'] !== '' || $f['status'] !== '' || $f['from'] !== '' || $f['to'] !== '';
    $tone = ['in_house' => 'green', 'reserved' => 'blue', 'checked_out' => '', 'cancelled' => 'red'];
    $canEditOut = $me->canRoute('admin.sheet.stays.checkout-details'); // sheet.edit_checkout: correct dates / days / total of a guest who has left
@endphp
<div class="cs">
    <div class="cs-crumb"><a href="{{ route('admin.sheet.index') }}">Daily Sheet</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><span>{{ $room->building->name }}</span><i class="bi bi-chevron-right" style="font-size:.6rem"></i><span>Room {{ $room->number }}</span></div>
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <h1 class="cs-title">Room {{ $room->number }} <span class="cs-muted" style="font-weight:500;">history</span>@if($room->isBlocked())<span class="cs-pill amber"><i class="bi bi-slash-circle"></i>Blocked</span>@endif</h1>
            <div class="cs-sub mt-1 d-flex gap-2 flex-wrap align-items-center">
                <span>{{ $room->building->name }} · {{ $room->floor->heading() }}</span>
                @foreach($room->tags as $t)<span class="cs-tag" style="background:{{ $t->color }}14;color:{{ $t->color }};border-color:{{ $t->color }}33;">{{ $t->name }}</span>@endforeach
                @if($room->default_rate !== null)<span class="cs-muted">usual rate {{ $m($room->default_rate) }}</span>@endif
            </div>
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <a href="{{ route('admin.sheet.index', ['restore' => 1]) }}" class="cs-btn"><i class="bi bi-arrow-left"></i>Back</a>
            @canroute('admin.sheet.rooms.history.csv')<a href="{{ route('admin.sheet.rooms.history.csv', [$room] + $keep) }}" class="cs-btn"><i class="bi bi-filetype-csv"></i>CSV</a>@endcanroute
        </div>
    </div>

    <div class="cs-card"><div class="cs-kpis k6">
        <div class="cs-kpi"><div class="l"><i class="bi bi-people"></i>Guests</div><div class="v">{{ $sum['guests'] }}</div><div class="t">{{ $sum['stays'] }} {{ $sum['stays'] === 1 ? 'stay' : 'stays' }}@if($sum['first']) since {{ $sum['first']->format('M Y') }}@endif</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-moon-stars"></i>Days used</div><div class="v">{{ number_format($sum['days']) }}</div><div class="t">average stay {{ $sum['avg'] }} days</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-graph-up"></i>Last 12 months</div><div class="v">{{ $occupancy['pct'] }}%</div><div class="t">{{ $occupancy['days'] }} of 365 days occupied</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-receipt"></i>Billed</div><div class="v">{{ $k($sum['total']) }}</div><div class="t">in the list below</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-cash-coin"></i>Paid</div><div class="v">{{ $k($sum['paid']) }}</div></div>
        <div class="cs-kpi {{ $sum['due'] > 0.004 ? 'warn' : '' }}"><div class="l"><i class="bi bi-hourglass-split"></i>Still due</div><div class="v">{{ $k($sum['due']) }}</div></div>
    </div></div>

    <div class="cs-card"><div class="cs-h"><h2><i class="bi bi-door-open"></i>Right now</h2></div>
        <div class="ins-b d-flex gap-4 flex-wrap align-items-center">
            @if($current)
                <div><span class="cs-pill green">In the room</span> <a href="{{ route('admin.sheet.index', ['open' => $current['stay']->id]) }}" class="fw-semibold" style="color:inherit;">{{ $current['stay']->guest_name }}</a>
                    <span class="cs-muted">{{ $current['stay']->company->name ?? 'Individual' }} · since {{ $d($current['stay']->arrival_date) }}@if($current['stay']->planned_departure), plans to leave {{ $d($current['stay']->planned_departure) }}@endif</span></div>
            @else
                <div><span class="cs-pill">Empty</span> <span class="cs-muted">@if($last)since {{ $d($last['stay']->checked_out_on) }}, last guest {{ $last['stay']->guest_name }}@else never used @endif</span></div>
                @if(!$room->isBlocked() && auth()->user()->canRoute('admin.sheet.stays.store'))
                    <a href="{{ route('admin.sheet.index', ['building' => $room->building_id, 'checkin' => $room->id]) }}" class="cs-btn gold sm"><i class="bi bi-person-plus"></i>Check in a guest</a>
                @endif
            @endif
            @if($next)<div><span class="cs-pill blue">Next</span> {{ $next['stay']->guest_name }} <span class="cs-muted">arrives {{ $d($next['stay']->arrival_date) }}</span></div>@endif
        </div>
    </div>

    <div class="cs-card">
        <form method="GET" action="{{ route('admin.sheet.rooms.history', $room) }}" class="cp-fil" id="rhFilters">
            <input type="hidden" name="sort" value="{{ $f['sort'] }}"><input type="hidden" name="dir" value="{{ $f['dir'] }}">
            <div style="flex:1 1 220px;"><label>Search</label><input name="q" value="{{ $f['q'] }}" class="form-control" placeholder="Guest, company or facture no."></div>
            <div><label>Company</label><select name="company" class="form-select"><option value="">Any</option><option value="none" @selected($f['company'] === 'none')>Individual</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected($f['company'] === (string) $c->id)>{{ $c->name }}</option>@endforeach</select></div>
            <div><label>Status</label><select name="status" class="form-select">@foreach($statuses as $v => $l)<option value="{{ $v }}" @selected($f['status'] === $v)>{{ $l }}</option>@endforeach</select></div>
            <div><label>Stayed from</label><input type="date" name="from" value="{{ $f['from'] }}" class="form-control"></div>
            <div><label>Stayed until</label><input type="date" name="to" value="{{ $f['to'] }}" class="form-control"></div>
            <div class="d-flex gap-2"><button class="cs-btn dark">Filter</button>@if($filtered)<a href="{{ route('admin.sheet.rooms.history', $room) }}" class="cs-btn">Clear</a>@endif</div>
        </form>
        <div style="overflow-x:auto;"><table class="cs-t2">
            <thead><tr>
                <th>{!! $sortLink('guest', 'Guest') !!}</th>
                <th>{!! $sortLink('company', 'Company') !!}</th>
                <th class="c">Pax</th>
                <th>{!! $sortLink('arrival', 'Stay') !!}</th>
                <th class="r">{!! $sortLink('days', 'Days') !!}</th>
                <th class="r">Rate</th>
                <th class="r">{!! $sortLink('total', 'Total') !!}</th>
                <th class="r">{!! $sortLink('paid', 'Paid') !!}</th>
                <th class="r">{!! $sortLink('due', 'Due') !!}</th>
                <th>Status</th>
                @if($canEditOut)<th></th>@endif
            </tr></thead>
            <tbody>
            @forelse($rows as $r)
                @php($s = $r['stay'])@php($fig = $r['fig'])
                <tr @if($s->status === 'cancelled') style="opacity:.55;" @endif>
                    <td><a href="{{ route('admin.sheet.index', ['open' => $s->id]) }}" class="fw-semibold" style="color:inherit;text-decoration:none;">{{ $s->guest_name }}</a>@if($s->people->isNotEmpty())<div class="cs-small cs-muted">with {{ $s->people->map->displayName()->implode(', ') }}</div>@endif @if($s->factures->isNotEmpty())<div class="cs-small cs-muted">Facture {{ $s->factures->pluck('number')->implode(', ') }}</div>@endif</td>
                    <td>@if($s->company)<a href="{{ route('admin.sheet.companies.show', $s->company) }}" style="color:inherit;">{{ $s->company->name }}</a>@else<span class="cs-muted">Individual</span>@endif</td>
                    <td class="c">{{ $s->pax }}</td>
                    <td>{{ $d($s->arrival_date) }} <i class="bi bi-arrow-right cs-muted"></i> {{ $s->checked_out_on ? $d($s->checked_out_on) : ($s->planned_departure && $s->status !== 'cancelled' ? 'plans ' . $s->planned_departure->format('d/m/Y') : 'open') }}</td>
                    <td class="r">{{ $fig['days'] }}</td>
                    <td class="r">{{ $m($s->rate) }}</td>
                    <td class="r">{{ $m($fig['total']) }}@if($fig['charges'] > 0)<div class="cs-small cs-muted">room {{ $m($fig['room']) }} + extras {{ $m($fig['charges']) }}</div>@endif</td>
                    <td class="r">{{ $m($fig['paid']) }}</td>
                    <td class="r" style="color:{{ $dueColor($fig['due']) }};font-weight:600;">{{ $s->status === 'cancelled' ? '–' : $m(abs($fig['due'])) }}@if($fig['due'] < -0.004 && $s->status !== 'cancelled')<div class="cs-small">credit</div>@endif</td>
                    <td><span class="cs-pill {{ $tone[$s->status] ?? '' }}">{{ \App\Models\Sheet\Stay::STATUS_LABELS[$s->status] ?? $s->status }}</span></td>
                    @if($canEditOut)
                        <td class="r">
                            @if($s->status === 'checked_out' && $s->checked_out_on)
                                @if($s->invoices->isNotEmpty())
                                    <span class="cs-small cs-muted" title="This stay is on an invoice. Delete the invoice to change it."><i class="bi bi-lock"></i> Invoiced</span>
                                @else
                                    <button type="button" class="cs-btn sm" data-edit-stay="{{ route('admin.sheet.stays.checkout-details', $s) }}" data-guest="{{ $s->guest_name }}" data-room="{{ $room->number }}"
                                        data-arrival="{{ $s->arrival_date->toDateString() }}" data-out="{{ $s->checked_out_on->toDateString() }}" data-days="{{ $fig['days'] }}"
                                        data-rate="{{ $s->rate }}" data-extras="{{ $fig['charges'] }}" data-total="{{ $fig['total'] }}"><i class="bi bi-pencil"></i> Edit</button>
                                @endif
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canEditOut ? 11 : 10 }}"class="text-center py-5 cs-muted">@if($filtered)No stays match these filters.@else Nobody has stayed in this room yet.@endif</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if($rows->hasPages())<div class="p-3">{{ $rows->links() }}</div>@endif
    </div>

    @if($syncChanges->isNotEmpty())
    <div class="cs-card"><div class="cs-h"><h2><i class="bi bi-google"></i>Google Sheet changes in this room</h2><span class="cs-small cs-muted">latest {{ $syncChanges->count() }}</span></div>
        <div class="ins-b">
            @foreach($syncChanges as $c)
                <div class="d-flex gap-2 align-items-baseline py-1" style="border-top:1px dashed #EEF0F3;">
                    <span class="cs-small cs-muted" style="width:92px;flex:none;">{{ $c->occurred_at->format('d/m/Y H:i') }}</span>
                    <span class="cs-pill {{ $c->tone() }}">{{ $c->label() }}</span>
                    <span>{{ $c->guest }}@if($c->field) <span class="cs-muted">· {{ $c->field }}: {{ $c->old_value === null || $c->old_value === '' ? '–' : $c->old_value }} → {{ $c->new_value === null || $c->new_value === '' ? '–' : $c->new_value }}</span>@endif @if($c->isPush())<span class="cs-small cs-muted"> · sent to the sheet{{ $c->cell ? ' (' . $c->cell . ')' : '' }}, changed by {{ $c->user_name ?: 'the system' }}</span>@elseif($c->editor_name)<span class="cs-small cs-muted"> · sheet edited by {{ $c->editor_name }}</span>@endif</span>
                </div>
            @endforeach
        </div>
    </div>
    @endif
</div>
@if($canEditOut)@include('admin.sheet._checkout-edit-modal')@endif
@endsection
