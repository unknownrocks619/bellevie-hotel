@extends('layouts.admin')
@section('page-title', 'Day close insights')
@section('content')
@include('admin.sheet._ui')
@include('admin.sheet.audit._ui')
@php
    $m = fn ($v) => number_format((float) $v, 2);
    $k = fn ($v) => ((float) $v < 0 ? '−' : '') . $currency . number_format(abs((float) $v), 0);
    $sm = fn ($v) => ((float) $v < 0 ? '−' : '') . $currency . number_format(abs((float) $v), 2);
    $d = $data;
    $presets = ['7' => '7 days', '30' => '30 days', '90' => '90 days', 'month' => 'This month', 'last-month' => 'Last month', '365' => '12 months'];
    $n = $closes->count();
    $maxBilled = max(1, (float) $closes->max('billed'), (float) $closes->max('collected'));
    $maxRev = max(1, (float) $closes->max(fn ($c) => $c->room_revenue + $c->resto + $c->laundry + $c->other));
    $revTotal = max(0.01, $d['room_revenue'] + $d['resto'] + $d['laundry'] + $d['other']);
    $methodMax = max(0.01, (float) max($d['methods'] ?: [0]));
    $mid = $n > 2 ? $closes[(int) floor($n / 2)]->business_date : null;
    $few = $n <= 16;   // few days: label every bar and keep the bars slim
    $axis = fn () => $few
        ? '<div class="au-xaxis few">' . $closes->map(fn ($c) => '<span title="' . $c->business_date->format('D d M') . '">' . $c->business_date->format('j') . '</span>')->implode('') . '</div>'
        : '<div class="au-xaxis"><span>' . $closes->first()?->business_date->format('d M') . '</span><span>' . ($mid?->format('d M')) . '</span><span>' . $closes->last()?->business_date->format('d M') . '</span></div>';

    // closing balance line
    $vals = $closes->pluck('closing_due')->map(fn ($v) => (float) $v)->all();
    $lo = $vals ? min($vals) : 0; $hi = $vals ? max($vals) : 0; $span = max(0.01, $hi - $lo);
    $pts = [];
    foreach ($vals as $i => $v) { $pts[] = round(($n > 1 ? $i / ($n - 1) : 0.5) * 600, 1) . ',' . round(110 - (($v - $lo) / $span) * 100, 1); }
@endphp
<div class="cs au">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <div class="cs-crumb"><a href="{{ route('admin.sheet.index') }}">Daily Sheet</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><a href="{{ route('admin.sheet-audit.index') }}">Day close</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><span>Insights</span></div>
            <h1 class="cs-title"><i class="bi bi-graph-up-arrow" style="color:var(--gold)"></i>Insights</h1>
            <div class="cs-sub mt-1">{{ $from->format('d M Y') }} to {{ $to->format('d M Y') }} · {{ $n }} closed {{ $n === 1 ? 'day' : 'days' }}. Built from the frozen figures of each day, so they do not move when old data is edited.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('admin.sheet-audit.index') }}" class="cs-btn"><i class="bi bi-arrow-left"></i>All days</a>
            @if($canExport)<a href="{{ route('admin.sheet-audit.export', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" class="cs-btn"><i class="bi bi-filetype-csv"></i>Export CSV</a>@endif
        </div>
    </div>

    <div class="cs-card"><div class="au-filters" style="border:0">
        <div class="au-seg">@foreach($presets as $key => $label)<a href="{{ route('admin.sheet-audit.insights', ['range' => $key]) }}" class="{{ $range === $key ? 'on' : '' }}">{{ $label }}</a>@endforeach</div>
        <form method="GET" class="d-flex gap-2 align-items-end ms-auto flex-wrap">
            <input type="hidden" name="range" value="custom">
            <div><label class="cs-l">From</label><input type="date" name="from" value="{{ $from->toDateString() }}" class="form-control form-control-sm"></div>
            <div><label class="cs-l">To</label><input type="date" name="to" value="{{ $to->toDateString() }}" class="form-control form-control-sm"></div>
            <button class="cs-btn sm">Show</button>
        </form>
    </div></div>

    @if(!$n)
        <div class="cs-card"><div class="cs-empty"><div class="ic"><i class="bi bi-moon-stars"></i></div><h3>No closed day in this period</h3><div>Insights are built from closed days. Close a day, or pick a wider range.</div></div></div>
    @else
    <div class="cs-card"><div class="cs-kpis k6">
        <div class="cs-kpi"><div class="l"><i class="bi bi-door-open"></i>Occupancy</div><div class="v">{{ $d['occupancy'] }}%</div><div class="t">average of {{ $n }} days</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-tag"></i>Average rate (ADR)</div><div class="v">{{ $currency }}{{ $m($d['adr']) }}</div><div class="t">room revenue per room sold</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-building"></i>RevPAR</div><div class="v">{{ $currency }}{{ $m($d['revpar']) }}</div><div class="t">per available room</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-receipt"></i>Billed</div><div class="v">{{ $k($d['billed']) }}</div><div class="t">{{ $k($d['avg_billed']) }} a day</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-cash-coin"></i>Collected</div><div class="v">{{ $k($d['collected']) }}</div><div class="t">{{ $d['collection_rate'] }}% of billed</div></div>
        <div class="cs-kpi {{ $d['closing_now'] > 0 ? 'warn' : '' }}"><div class="l"><i class="bi bi-hourglass-split"></i>Still owed</div><div class="v">{{ $k($d['closing_now']) }}</div><div class="t">{{ $d['closing_change'] >= 0 ? '+' : '−' }}{{ $k(abs($d['closing_change'])) }} over the period</div></div>
    </div></div>

    <div class="au-grid2 mb-3">
        <div class="cs-card">
            <div class="cs-h"><h2><i class="bi bi-bar-chart"></i>Occupancy by day</h2><span class="cs-small cs-muted">rooms sold ÷ rooms</span></div>
            <div class="cs-b">
                <div class="au-cols {{ $few ? 'few' : '' }}">@foreach($closes as $c)<div class="col" title="{{ $c->business_date->format('D d M') }}: {{ $c->rooms_occupied }} of {{ $c->rooms_total }} ({{ $c->occupancyPct() }}%)"><i style="height:{{ min(100, $c->occupancyPct()) }}%;background:var(--au-navy)"></i></div>@endforeach</div>
                {!! $axis() !!}
            </div>
        </div>
        <div class="cs-card">
            <div class="cs-h"><h2><i class="bi bi-bar-chart-steps"></i>Revenue by day</h2><span class="cs-small cs-muted">room, restaurant, laundry, other</span></div>
            <div class="cs-b">
                <div class="au-cols {{ $few ? 'few' : '' }}">@foreach($closes as $c)
                    @php $tot = max(0.01, $c->room_revenue + $c->resto + $c->laundry + $c->other); @endphp
                    <div class="col" title="{{ $c->business_date->format('D d M') }}: room {{ $currency }}{{ $m($c->room_revenue) }} · resto {{ $currency }}{{ $m($c->resto) }} · laundry {{ $currency }}{{ $m($c->laundry) }} · other {{ $currency }}{{ $m($c->other) }}">
                        <div style="display:flex;flex-direction:column-reverse;width:100%;height:{{ $tot / $maxRev * 100 }}%"><i style="height:{{ $c->room_revenue / $tot * 100 }}%;background:var(--au-room)"></i><i style="height:{{ $c->resto / $tot * 100 }}%;background:var(--au-resto)"></i><i style="height:{{ $c->laundry / $tot * 100 }}%;background:var(--au-laundry)"></i><i style="height:{{ $c->other / $tot * 100 }}%;background:var(--au-other)"></i></div>
                    </div>
                @endforeach</div>
                {!! $axis() !!}
                <div class="au-key"><span style="--c:var(--au-room)">Room {{ $k($d['room_revenue']) }}</span><span style="--c:var(--au-resto)">Restaurant {{ $k($d['resto']) }}</span><span style="--c:var(--au-laundry)">Laundry {{ $k($d['laundry']) }}</span><span style="--c:var(--au-other)">Other {{ $k($d['other']) }}</span></div>
            </div>
        </div>
        <div class="cs-card">
            <div class="cs-h"><h2><i class="bi bi-cash-stack"></i>Billed and collected</h2><span class="cs-small cs-muted">per day</span></div>
            <div class="cs-b">
                <div class="au-cols {{ $few ? 'few' : '' }}">@foreach($closes as $c)<div class="col" style="flex-direction:row;align-items:flex-end;gap:1px" title="{{ $c->business_date->format('D d M') }}: billed {{ $currency }}{{ $m($c->billed) }} · collected {{ $currency }}{{ $m($c->collected) }}"><i style="height:{{ $c->billed / $maxBilled * 100 }}%;background:var(--au-navy);flex:1;border-radius:3px 3px 0 0"></i><i style="height:{{ $c->collected / $maxBilled * 100 }}%;background:var(--au-gold);flex:1;border-radius:3px 3px 0 0"></i></div>@endforeach</div>
                {!! $axis() !!}
                <div class="au-key"><span style="--c:var(--au-navy)">Billed</span><span style="--c:var(--au-gold)">Collected</span></div>
            </div>
        </div>
        <div class="cs-card">
            <div class="cs-h"><h2><i class="bi bi-hourglass-split"></i>What guests owe</h2><span class="cs-small cs-muted">closing balance each day</span></div>
            <div class="cs-b">
                <svg viewBox="0 0 600 120" preserveAspectRatio="none" style="width:100%;height:150px;display:block">
                    @if(count($pts) > 1)<polygon points="0,120 {{ implode(' ', $pts) }} 600,120" fill="rgba(201,162,39,.14)"/><polyline points="{{ implode(' ', $pts) }}" fill="none" stroke="#C9A227" stroke-width="2.2" vector-effect="non-scaling-stroke" stroke-linejoin="round"/>@elseif(count($pts))<circle cx="300" cy="60" r="4" fill="#C9A227"/>@endif
                </svg>
                {!! $axis() !!}
                <div class="au-key"><span style="--c:var(--au-gold)">Low {{ $k($lo) }} · high {{ $k($hi) }} · now {{ $k($d['closing_now']) }}</span></div>
            </div>
        </div>
    </div>

    <div class="au-grid3 mb-3">
        <div class="cs-card">
            <div class="cs-h"><h2><i class="bi bi-wallet2"></i>How guests paid</h2></div>
            <div class="cs-b">@forelse($d['methods'] as $method => $v)
                <div class="au-hbar" style="grid-template-columns:110px 1fr 88px"><span>{{ \App\Models\Sheet\Payment::methods()[$method] ?? ucfirst(str_replace('_', ' ', $method)) }}</span><span class="track"><i class="gold" style="width:{{ $v / $methodMax * 100 }}%"></i></span><span class="v">{{ $k($v) }}</span></div>
            @empty<div class="cs-muted">No payments recorded.</div>@endforelse</div>
        </div>
        <div class="cs-card">
            <div class="cs-h"><h2><i class="bi bi-buildings"></i>Buildings</h2></div>
            <div class="cs-b">@foreach($d['buildings'] as $b)
                <div class="au-hbar" style="grid-template-columns:110px 1fr 70px"><span>{{ $b['name'] }}</span><span class="track"><i style="width:{{ min(100, $b['pct']) }}%"></i></span><span class="v">{{ $b['pct'] }}%</span></div>
                <div class="cs-small cs-muted" style="margin:-4px 0 6px">{{ $k($b['revenue']) }} billed · {{ $k($b['collected']) }} collected</div>
            @endforeach</div>
        </div>
        <div class="cs-card">
            <div class="cs-h"><h2><i class="bi bi-calendar-week"></i>Busiest weekdays</h2><span class="cs-small cs-muted">average occupancy</span></div>
            <div class="cs-b">
                <div class="au-cols" style="height:110px">@foreach($d['weekdays'] as $w)<div class="col" title="{{ $w['label'] }}: {{ $w['pct'] }}% · {{ $k($w['billed']) }} billed on average ({{ $w['n'] }} days)"><i style="height:{{ max(2, min(100, $w['pct'])) }}%;background:{{ $w['n'] ? 'var(--au-navy)' : '#E5E7EB' }}"></i></div>@endforeach</div>
                <div class="d-flex justify-content-between cs-small cs-muted mt-1">@foreach($d['weekdays'] as $w)<span style="flex:1;text-align:center">{{ $w['label'] }}</span>@endforeach</div>
            </div>
        </div>
    </div>

    <div class="au-grid2 mb-3">
        <div class="cs-card">
            <div class="cs-h"><h2><i class="bi bi-clipboard-check"></i>How clean the closes were</h2></div>
            <div class="cs-b">
                <div class="au-hbar" style="grid-template-columns:200px 1fr 70px"><span>Days with checks to review</span><span class="track"><i class="gold" style="width:{{ $n ? $d['with_issues'] / $n * 100 : 0 }}%"></i></span><span class="v">{{ $d['with_issues'] }} / {{ $n }}</span></div>
                <div class="au-hbar" style="grid-template-columns:200px 1fr 70px"><span>Balance did not match</span><span class="track"><i style="width:{{ $n ? $d['with_difference'] / $n * 100 : 0 }}%;background:var(--au-bad)"></i></span><span class="v">{{ $d['with_difference'] }} / {{ $n }}</span></div>
                <div class="au-hbar" style="grid-template-columns:200px 1fr 70px"><span>Signed off</span><span class="track"><i style="width:{{ $n ? $d['reviewed'] / $n * 100 : 0 }}%;background:var(--au-ok)"></i></span><span class="v">{{ $d['reviewed'] }} / {{ $n }}</span></div>
                <div class="au-hbar" style="grid-template-columns:200px 1fr 70px"><span>Closed by the system</span><span class="track"><i style="width:{{ $n ? $d['auto'] / $n * 100 : 0 }}%"></i></span><span class="v">{{ $d['auto'] }} / {{ $n }}</span></div>
                <div class="cs-small cs-muted mt-2">{{ $d['arrivals'] }} arrivals · {{ $d['departures'] }} departures · {{ $d['no_shows'] }} not-arrived flags in the period.</div>
            </div>
        </div>
        <div class="cs-card">
            <div class="cs-h"><h2><i class="bi bi-trophy"></i>Best days</h2></div>
            <div class="au-wrap"><table class="au-table"><thead><tr><th>Biggest billing</th><th class="r">Billed</th><th class="r">Occupancy</th></tr></thead><tbody>
                @foreach($d['best'] as $c)<tr><td><a class="au-link" href="{{ route('admin.sheet-audit.show', $c) }}">{{ $c->business_date->format('D d M Y') }}</a></td><td class="r num">{{ $k($c->billed) }}</td><td class="r num">{{ $c->occupancyPct() }}%</td></tr>@endforeach
            </tbody></table>
            <table class="au-table"><thead><tr><th>Fullest</th><th class="r">Rooms sold</th><th class="r">Occupancy</th></tr></thead><tbody>
                @foreach($d['busiest'] as $c)<tr><td><a class="au-link" href="{{ route('admin.sheet-audit.show', $c) }}">{{ $c->business_date->format('D d M Y') }}</a></td><td class="r num">{{ $c->rooms_occupied }}</td><td class="r num">{{ $c->occupancyPct() }}%</td></tr>@endforeach
            </tbody></table></div>
        </div>
    </div>
    @endif
</div>
@endsection
