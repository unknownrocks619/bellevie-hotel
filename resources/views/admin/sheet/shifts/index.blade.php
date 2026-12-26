@extends('layouts.admin')
@section('page-title', 'Shift close')
@section('content')
@include('admin.sheet._ui')
@include('admin.sheet.audit._ui')
@php
    $sm = fn ($v) => ((float) $v < 0 ? '−' : '') . $currency . number_format(abs((float) $v), 2);
    $local = fn ($t) => $t ? \Illuminate\Support\Carbon::parse($t, 'UTC')->setTimezone($timezone)->format('d M H:i') : '–';
@endphp
<div class="cs au">
@section('page-sub')
<div class="ph-scope cs au">
    Close your shift when you hand over: every payment recorded since the last close is frozen under your shift.
</div>
@endsection
@section('page-actions')
<div class="ph-scope cs au">
    @if($can['setup'])<button type="button" class="cs-btn" data-bs-toggle="modal" data-bs-target="#shiftSetup"><i class="bi bi-sliders"></i>Shifts</button>@endif
    @if($can['close'])<button type="button" class="cs-btn dark" data-bs-toggle="modal" data-bs-target="#shiftModal"><i class="bi bi-lock"></i>Close my shift</button>@endif
</div>
@endsection

    <div class="cs-card">
        <div class="cs-h"><h2><i class="bi bi-hourglass-split"></i>Waiting to be closed</h2><span class="cs-muted cs-small">since {{ $local($open['since']) }}</span></div>
        <div class="cs-kpis">
            <div class="cs-kpi"><div class="l"><i class="bi bi-cash-coin"></i>Net</div><div class="v">{{ $sm($open['net']) }}</div><div class="t">{{ $open['count'] }} payment{{ $open['count'] === 1 ? '' : 's' }}</div></div>
            <div class="cs-kpi"><div class="l"><i class="bi bi-arrow-down-circle"></i>Collected</div><div class="v">{{ $sm($open['collected']) }}</div><div class="t">refunded {{ $sm($open['refunded']) }}</div></div>
            @foreach($open['by_method'] as $key => $v)
                <div class="cs-kpi"><div class="l">{{ $methods[$key] ?? ucfirst($key) }}</div><div class="v">{{ $sm($v) }}</div></div>
            @endforeach
        </div>
        @if($open['lines'])
            @include('admin.sheet.shifts._payments', ['lines' => $open['lines']])
        @else
            <div class="au-empty-row">No payments recorded since the last close.</div>
        @endif
    </div>

    @if($all && $days)
    <div class="cs-card">
        <div class="cs-h"><h2><i class="bi bi-calendar-week"></i>By day</h2></div>
        <div class="au-wrap"><table class="au-table">
            <thead><tr><th>Date</th>@foreach($shifts as $s)<th class="r">{{ $s }}</th>@endforeach<th class="r">Total</th><th>By method</th></tr></thead>
            <tbody>
            @foreach($days as $d)
                <tr>
                    <td>{{ $d['date']->format('D d M Y') }}</td>
                    @foreach($shifts as $s)
                        <td class="r num">@if($c = $d['shifts'][$s] ?? null)<a class="au-link" href="{{ route('admin.sheet-shifts.show', $c) }}">{{ $sm($c->net) }}</a><div class="mute cs-small">{{ $c->closed_by_name }}</div>@else<span class="mute">not closed</span>@endif</td>
                    @endforeach
                    <td class="r num"><strong>{{ $sm($d['net']) }}</strong></td>
                    <td class="cs-small">@foreach($d['by_method'] as $key => $v){{ $methods[$key] ?? ucfirst($key) }} {{ $sm($v) }}@if(!$loop->last) · @endif @endforeach</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </div>
    @endif

    <div class="cs-card">
        <div class="cs-h"><h2><i class="bi bi-lock"></i>{{ $all ? 'Shift closes' : 'My closes' }}</h2></div>
        @if($closes->count())
        <div class="au-wrap"><table class="au-table">
            <thead><tr><th>Date</th><th>Shift</th><th>Closed by</th><th>Closed</th><th class="r">Payments</th><th class="r">Net</th><th class="r">Rooms occupied</th></tr></thead>
            <tbody>
            @foreach($closes as $c)
                <tr>
                    <td><a class="au-link" href="{{ route('admin.sheet-shifts.show', $c) }}">{{ $c->business_date->format('D d M Y') }}</a></td>
                    <td>{{ $c->shift }}</td><td>{{ $c->closed_by_name }}</td><td class="cs-small">{{ $local($c->closed_at) }}</td>
                    <td class="r num">{{ $c->payments_count }}</td><td class="r num">{{ $sm($c->net) }}</td>
                    <td class="r num">{{ $c->rooms_occupied }} <span class="mute">/ {{ $c->rooms_total }}</span></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @if($closes->hasPages())<div class="p-3">{{ $closes->links() }}</div>@endif
        @else
            <div class="au-empty-row">No shift has been closed yet.</div>
        @endif
    </div>

    @if($can['close'])
    <div class="modal fade cs-modal" id="shiftModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="{{ route('admin.sheet-shifts.store') }}">
        @csrf
        <div class="modal-header"><h5 class="modal-title">Close my shift</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="row g-3">
                <div class="col-7"><label class="cs-l">Business date</label><input type="date" name="business_date" class="form-control" value="{{ old('business_date', $suggestDate) }}" max="{{ $today }}" required></div>
                <div class="col-5"><label class="cs-l">Shift</label><select name="shift" class="form-select">@foreach($shifts as $s)<option @selected(old('shift', $suggestShift) === $s)>{{ $s }}</option>@endforeach</select></div>
                <div class="col-12"><label class="cs-l">Note (optional)</label><textarea name="note" rows="2" maxlength="500" class="form-control">{{ old('note') }}</textarea></div>
            </div>
            <div class="cs-hint mt-3">This freezes {{ $open['count'] }} payment{{ $open['count'] === 1 ? '' : 's' }}, net {{ $sm($open['net']) }}, with the rooms and rates as they are now. A night shift counts under the date it started on.</div>
        </div>
        <div class="modal-footer"><button type="button" class="cs-btn" data-bs-dismiss="modal">Cancel</button><button class="cs-btn dark"><i class="bi bi-lock"></i>Close the shift</button></div>
    </form></div></div>
    @endif

    @if($can['setup'])
    <div class="modal fade cs-modal" id="shiftSetup" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="{{ route('admin.sheet-shifts.setup') }}">
        @csrf
        <div class="modal-header"><h5 class="modal-title">Shifts</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <label class="cs-l">Shift names, in the order they happen</label>
            <input type="text" name="shifts" class="form-control" value="{{ implode(', ', $shifts) }}" required maxlength="200">
            <div class="cs-hint">Separate them with commas. Renaming a shift does not rename closes already made.</div>
        </div>
        <div class="modal-footer"><button type="button" class="cs-btn" data-bs-dismiss="modal">Cancel</button><button class="cs-btn gold"><i class="bi bi-check2"></i>Save</button></div>
    </form></div></div>
    @endif
</div>
@endsection
