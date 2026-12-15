@extends('layouts.admin')
@section('page-title', 'Day close')
@section('content')
@include('admin.sheet._ui')
@include('admin.sheet.audit._ui')
@php
    $m = fn ($v) => number_format((float) $v, 2);
    $k = fn ($v) => ((float) $v < 0 ? '−' : '') . $currency . number_format(abs((float) $v), 0);
    $sm = fn ($v) => ((float) $v < 0 ? '−' : '') . $currency . number_format(abs((float) $v), 2);
    $sch = $schedule;
    $filtered = $f['from'] || $f['to'] || $f['status'] || $f['method'] || $f['issues'];
    $stripNeed = collect($strip)->where('state', 'missing')->count();
    $dayLabels = ['closed' => 'Closed', 'issues' => 'Closed, checks to review', 'reopened' => 'Reopened', 'missing' => 'Not closed', 'open' => 'Still open'];
@endphp
<div class="cs au">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <div class="cs-crumb"><a href="{{ route('admin.sheet.index') }}">Daily Sheet</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><span>Day close</span></div>
            <h1 class="cs-title"><i class="bi bi-moon-stars" style="color:var(--gold)"></i>Day close</h1>
            <div class="cs-sub mt-1">The night audit: each day is frozen when it ends, compared with the day before, and checked for exceptions.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @if($canInsights)<a href="{{ route('admin.sheet-audit.insights') }}" class="cs-btn"><i class="bi bi-graph-up-arrow"></i>Insights</a>@endif
            @if($canExport)<a href="{{ route('admin.sheet-audit.export', array_filter(['from' => $f['from']?->toDateString(), 'to' => $f['to']?->toDateString()])) }}" class="cs-btn"><i class="bi bi-filetype-csv"></i>Export CSV</a>@endif
            @if($canCreate)<button type="button" class="cs-btn dark" data-bs-toggle="modal" data-bs-target="#closeDayModal"><i class="bi bi-lock"></i>Close a day</button>@endif
        </div>
    </div>

    {{-- automatic close --}}
    <div class="cs-card">
        <div class="au-sched {{ $sch['enabled'] ? '' : 'off' }}">
            <div class="ic"><i class="bi {{ $sch['enabled'] ? 'bi-moon-stars-fill' : 'bi-pause-circle' }}"></i></div>
            <div class="grow">
                @if($sch['enabled'])
                    <div class="t">Automatic close is on · every day at {{ $sch['time'] }}</div>
                    <div class="s">Next close {{ $sch['next']->isToday() ? 'tonight' : 'tomorrow' }} at {{ $sch['next']->format('H:i') }} (in {{ $sch['next']->diffForHumans($sch['now'], ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2]) }}) · closes {{ (int) substr($sch['time'], 0, 2) < 12 ? 'the day that just ended' : 'the same day' }} · hotel time {{ $sch['now']->format('H:i') }} ({{ $sch['timezone'] }})</div>
                @else
                    <div class="t">Automatic close is off</div>
                    <div class="s">Days are only closed when someone does it by hand. Turn it on to freeze each day by itself at a time you choose.</div>
                @endif
                @if($sch['error'])<div class="s mt-1" style="color:#B91C1C"><i class="bi bi-exclamation-triangle"></i> The last automatic close failed: {{ $sch['error'] }}</div>@endif
            </div>
            @if($canSchedule)<button type="button" class="cs-btn" data-bs-toggle="modal" data-bs-target="#scheduleModal"><i class="bi bi-sliders"></i>{{ $sch['enabled'] ? 'Change' : 'Set it up' }}</button>@endif
        </div>
    </div>

    {{-- the last two weeks --}}
    <div class="cs-card">
        <div class="cs-h"><h2><i class="bi bi-calendar-week"></i>Last two weeks</h2>@if($stripNeed)<span class="cs-pill red"><i class="bi bi-exclamation-circle"></i>{{ $stripNeed }} not closed</span>@else<span class="cs-pill green"><i class="bi bi-check2-circle"></i>Up to date</span>@endif</div>
        <div class="au-strip">
            @foreach($strip as $s)
                @php $inner = '<div class="w">' . $s['date']->format('D') . '</div><div class="n">' . $s['date']->format('j') . '</div><div class="m">' . $s['date']->format('M') . '</div><div class="d"></div>'; @endphp
                @if($s['close'])
                    <a href="{{ route('admin.sheet-audit.show', $s['close']) }}" class="au-day {{ $s['state'] }}" title="{{ $s['date']->format('d M Y') }}: {{ $dayLabels[$s['state']] }}">{!! $inner !!}</a>
                @elseif($s['state'] === 'missing' && $canCreate)
                    <form method="POST" action="{{ route('admin.sheet-audit.store') }}" data-confirm="Close {{ $s['date']->format('d M Y') }} now from the live data?">
                        @csrf<input type="hidden" name="business_date" value="{{ $s['date']->toDateString() }}">
                        <button class="au-day missing" title="{{ $s['date']->format('d M Y') }}: not closed. Click to close it now.">{!! $inner !!}</button>
                    </form>
                @else
                    <div class="au-day {{ $s['state'] }}" title="{{ $s['date']->format('d M Y') }}: {{ $dayLabels[$s['state']] }}">{!! $inner !!}</div>
                @endif
            @endforeach
        </div>
        <div class="au-legend"><span><i style="background:var(--au-ok)"></i>Closed</span><span><i style="background:var(--au-warn)"></i>Closed with checks to review</span><span><i style="background:var(--au-bad)"></i>Reopened or not closed</span><span><i style="background:#D1D5DB"></i>Still open</span></div>
    </div>

    {{-- latest close --}}
    @if($latest)
    <div class="cs-card"><div class="cs-kpis k6">
        <a class="cs-kpi" href="{{ route('admin.sheet-audit.show', $latest) }}"><div class="l"><i class="bi bi-door-open"></i>Rooms sold</div><div class="v">{{ $latest->rooms_occupied }} <span class="cs-muted" style="font-size:.85rem">/ {{ $latest->rooms_total }}</span></div><div class="t">{{ $latest->occupancyPct() }}% on {{ $latest->business_date->format('d M') }}</div></a>
        <div class="cs-kpi"><div class="l"><i class="bi bi-tag"></i>Average rate</div><div class="v">{{ $currency }}{{ $m($latest->adr()) }}</div><div class="t">RevPAR {{ $currency }}{{ $m($latest->revpar()) }}</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-receipt"></i>Billed</div><div class="v">{{ $k($latest->billed) }}</div><div class="t">that day</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-cash-coin"></i>Collected</div><div class="v">{{ $k($latest->collected) }}</div><div class="t">{{ $latest->billed > 0 ? round($latest->collected / $latest->billed * 100) : 0 }}% of billed</div></div>
        <div class="cs-kpi {{ $latest->closing_due > 0 ? 'warn' : '' }}"><div class="l"><i class="bi bi-hourglass-split"></i>Closing balance</div><div class="v">{{ $k($latest->closing_due) }}</div><div class="t">{{ $latest->closing_due >= $latest->opening_due ? '+' : '−' }}{{ $k(abs($latest->closing_due - $latest->opening_due)) }} vs opening</div></div>
        <div class="cs-kpi {{ $latest->issues ? 'warn' : '' }}"><div class="l"><i class="bi bi-clipboard-check"></i>Checks to review</div><div class="v">{{ $latest->issues }}</div><div class="t">{{ $latest->hasDifference() ? 'earlier days changed' : 'balances match' }}</div></div>
    </div></div>
    @endif

    {{-- the closes --}}
    <div class="cs-card">
        <form method="GET" class="au-filters" id="auFilter">
            <div><label class="cs-l">From</label><input type="date" name="from" value="{{ $f['from']?->toDateString() }}" class="form-control form-control-sm" onchange="this.form.submit()"></div>
            <div><label class="cs-l">To</label><input type="date" name="to" value="{{ $f['to']?->toDateString() }}" class="form-control form-control-sm" onchange="this.form.submit()"></div>
            <div><label class="cs-l">Status</label><select name="status" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">All</option><option value="closed" @selected($f['status'] === 'closed')>Closed</option><option value="reopened" @selected($f['status'] === 'reopened')>Reopened</option></select></div>
            <div><label class="cs-l">Closed</label><select name="method" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">Any way</option>@foreach(\App\Models\Sheet\DayClose::METHODS as $key => $label)<option value="{{ $key }}" @selected($f['method'] === $key)>{{ $label }}</option>@endforeach</select></div>
            <div class="form-check ms-1 mb-2"><input class="form-check-input" type="checkbox" name="issues" value="1" id="auIssues" @checked($f['issues']) onchange="this.form.submit()"><label class="form-check-label cs-small" for="auIssues">Only days with checks to review</label></div>
            @if($filtered)<a href="{{ route('admin.sheet-audit.index') }}" class="cs-btn sm mb-1"><i class="bi bi-x-lg"></i>Clear</a>@endif
        </form>
        @if($closes->count())
        <div class="au-wrap"><table class="au-table">
            <thead><tr><th>Day</th><th>Status</th><th class="r">Rooms sold</th><th class="r">Billed</th><th class="r">Collected</th><th class="r">Opening</th><th class="r">Closing</th><th class="c">Matches</th><th>Checks</th><th>Closed</th></tr></thead>
            <tbody>
            @foreach($closes as $c)
                <tr>
                    <td><a class="au-link" href="{{ route('admin.sheet-audit.show', $c) }}">{{ $c->business_date->format('D d M Y') }}</a></td>
                    <td>@if($c->isReopened())<span class="cs-pill red"><i class="bi bi-unlock"></i>Reopened</span>@elseif($c->reviewed_at)<span class="cs-pill green"><i class="bi bi-patch-check"></i>Signed off</span>@else<span class="cs-pill navy"><i class="bi bi-lock"></i>Closed</span>@endif</td>
                    <td class="r num">{{ $c->rooms_occupied }}<span class="mute"> / {{ $c->rooms_total }} · {{ $c->occupancyPct() }}%</span></td>
                    <td class="r num">{{ $k($c->billed) }}</td>
                    <td class="r num">{{ $k($c->collected) }}</td>
                    <td class="r num mute">{{ $k($c->opening_due) }}</td>
                    <td class="r num">{{ $k($c->closing_due) }}</td>
                    <td class="c">@if($c->opening_source === 'live')<span class="mute" title="No previous close to compare with">–</span>@elseif($c->hasDifference())<span class="au-diff-bad" title="{{ $currency }}{{ $m($c->difference) }}"><i class="bi bi-x-circle-fill"></i></span>@else<span class="au-diff-ok"><i class="bi bi-check-circle-fill"></i></span>@endif</td>
                    <td>@if($c->issues)<span class="cs-pill amber">{{ $c->issues }} to review</span>@else<span class="cs-pill green">Clean</span>@endif</td>
                    <td class="cs-small"><div>{{ $c->closed_at?->setTimezone($sch['timezone'])->format('d M H:i') }}</div><div class="mute">{{ $c->closedByLabel() }}@if($c->method !== 'auto') · {{ $c->methodLabel() }}@endif @if($c->revision > 1) · rev {{ $c->revision }}@endif</div></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @if($closes->hasPages())<div class="p-3">{{ $closes->links() }}</div>@endif
        @else
        <div class="cs-empty"><div class="ic"><i class="bi bi-moon-stars"></i></div><h3>{{ $filtered ? 'No closes match these filters' : 'No day has been closed yet' }}</h3><div>{{ $filtered ? 'Try a wider range.' : 'Turn on the automatic close above, or close a day by hand.' }}</div></div>
        @endif
    </div>

    @if($canCreate)
    <div class="modal fade cs-modal" id="closeDayModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="{{ route('admin.sheet-audit.store') }}">
        @csrf
        <div class="modal-header"><h5 class="modal-title">Close a day</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <label class="cs-l">Business date</label>
            <input type="date" name="business_date" class="form-control" value="{{ $dueDate->lte($today) ? $dueDate->toDateString() : $today->toDateString() }}" max="{{ $today->toDateString() }}" required>
            <div class="cs-hint">The day's figures are frozen from the live data now and compared with the day before. A day can only be closed once; to fix one that is closed, re-take it from its page.</div>
        </div>
        <div class="modal-footer"><button type="button" class="cs-btn" data-bs-dismiss="modal">Cancel</button><button class="cs-btn dark"><i class="bi bi-lock"></i>Close the day</button></div>
    </form></div></div>
    @endif

    @if($canSchedule)
    <div class="modal fade cs-modal" id="scheduleModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="{{ route('admin.sheet-audit.schedule') }}">
        @csrf
        <div class="modal-header"><h5 class="modal-title">Automatic close</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" name="enabled" value="1" id="eodOn" @checked($sch['enabled'])><label class="form-check-label fw-semibold" for="eodOn">Close the day by itself</label></div>
            <div class="row g-3">
                <div class="col-5"><label class="cs-l">Close time</label><input type="time" name="time" value="{{ $sch['time'] }}" class="form-control" required></div>
                <div class="col-7"><label class="cs-l">Hotel time zone</label>
                    <select name="timezone" class="form-select">@foreach($timezones as $tz)<option value="{{ $tz }}" @selected($sch['timezone'] === $tz)>{{ $tz }}</option>@endforeach</select></div>
            </div>
            <div class="cs-hint mt-3">A time before 12:00 (for example 03:00) closes the day that just ended; 12:00 or later closes the same day. If the server was off at that time, the missing days are closed in order when it is back. Closing never stops anyone from editing: it saves what the day looked like and flags any later change.</div>
        </div>
        <div class="modal-footer"><button type="button" class="cs-btn" data-bs-dismiss="modal">Cancel</button><button class="cs-btn gold"><i class="bi bi-check2"></i>Save</button></div>
    </form></div></div>
    @endif
</div>
@endsection
