@extends('layouts.admin')
@section('page-title', 'Analytics')
@section('content')
@php
    use App\Models\VisitorSession;
    use App\Models\Lead;
    use Illuminate\Support\Str;
    $delta = function ($cur, $prev, $invert = false) {
        if (!$prev) return '<span class="ax-delta flat">new</span>';
        $pct = round(($cur - $prev) / $prev * 100);
        if ($pct == 0) return '<span class="ax-delta flat">0%</span>';
        $good = $invert ? $pct < 0 : $pct > 0;
        return '<span class="ax-delta ' . ($good ? 'up' : 'down') . '"><i class="bi bi-arrow-' . ($pct > 0 ? 'up' : 'down') . '-short"></i>' . abs($pct) . '%</span>';
    };
    $dur = fn($s) => $s < 60 ? $s . 's' : floor($s / 60) . 'm ' . str_pad($s % 60, 2, '0', STR_PAD_LEFT) . 's';
    $srcColor = fn($s) => "var(--s-$s)";
    $totalSessions = max(1, $current['sessions']);
    $maxPage = max(1, $topPages->max('views'));
    $maxRef = max(1, $referrers->max('sessions'));
    $maxLeadSrc = max(1, $leadsBySource->max() ?? 1);
    $range = request('from') ? $from->format('d M') . ' – ' . $to->format('d M Y') : 'Last ' . ((int) request('range', 30) === 1 ? 'day' : (int) request('range', 30) . ' days');
@endphp

<div class="ax">
@include('admin.analytics._tabs')

<div class="ax-head">
    <div>
        <h1 class="ax-h1">Website traffic</h1>
        <div class="ax-h1-sub">{{ $range }} · compared with the previous period</div>
    </div>
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <span class="ax-live"><i></i><strong>{{ $live }}</strong> online now</span>
        @include('admin.analytics._range')
    </div>
</div>

@if($current['sessions'] === 0)
    <div class="ax-tip"><i class="bi bi-lightbulb me-1"></i>No visits recorded in this period yet. Every public page view is tracked automatically (staff, bots and AJAX are excluded). Tag shared links like <code>?utm_source=facebook&amp;utm_campaign=winter-offer</code> to see campaigns.</div>
@endif

{{-- KPI tiles --}}
<div class="row g-3 mb-4">
    @foreach([
        ['Sessions', 'bi-cursor', number_format($current['sessions']), $delta($current['sessions'], $previous['sessions']), $trend['sessions'], null],
        ['Visitors', 'bi-person', number_format($current['visitors']), $delta($current['visitors'], $previous['visitors']), $trend['visitors'], $current['new_visitors'] . ' new'],
        ['Page views', 'bi-file-earmark-text', number_format($current['page_views']), $delta($current['page_views'], $previous['page_views']), $trend['views'], $current['pages_per'] . ' / session'],
        ['Avg. session', 'bi-stopwatch', $dur($current['avg_duration']), $delta($current['avg_duration'], $previous['avg_duration']), $trend['duration'], null],
        ['Bounce rate', 'bi-box-arrow-up-right', $current['bounce_rate'] . '%', $delta($current['bounce_rate'], $previous['bounce_rate'], true), $trend['bounce'], '1-page visits'],
        ['Conversions', 'bi-bullseye', number_format($current['conversions']), $delta($current['conversions'], $previous['conversions']), $trend['conversions'], $current['conv_rate'] . '% rate'],
    ] as $i => [$label, $icon, $value, $d, $spark, $foot])
    <div class="col-6 col-md-4 col-xxl-2">
        <div class="ax-kpi">
            <div class="ax-kpi-l"><i class="bi {{ $icon }}"></i>{{ $label }}</div>
            <div class="ax-kpi-v">{{ $value }}</div>
            <div class="ax-kpi-f">{!! $d !!}@if($foot)<span>{{ $foot }}</span>@endif</div>
            <div style="height:38px;margin:.4rem -.3rem 0;"><canvas id="spark{{ $i }}" data-spark='@json($spark)'></canvas></div>
        </div>
    </div>
    @endforeach
</div>

<div class="row">
    {{-- Main trend --}}
    <div class="col-xl-8">
        <div class="ax-card">
            <div class="ax-card-head">
                <div><div class="ax-card-title">Trend</div><div class="ax-card-sub">Daily totals — hover for exact values</div></div>
                <div class="ax-seg" id="trendMetric">
                    <button type="button" class="on" data-m="sessions">Sessions</button>
                    <button type="button" data-m="visitors">Visitors</button>
                    <button type="button" data-m="views">Page views</button>
                    <button type="button" data-m="leads">Leads</button>
                </div>
            </div>
            <div class="ax-card-body"><div class="ax-chart" style="height:290px;"><canvas id="trendChart"></canvas></div></div>
        </div>
    </div>

    {{-- Sources --}}
    <div class="col-xl-4">
        <div class="ax-card">
            <div class="ax-card-head"><div><div class="ax-card-title">Traffic sources</div><div class="ax-card-sub">Where visits came from</div></div></div>
            <div class="ax-card-body">
                @if($bySource->isEmpty())
                    <div class="ax-empty"><i class="bi bi-signpost-split"></i>No data yet</div>
                @else
                <ul class="ax-bars">
                    @foreach($bySource as $s)
                        <li>
                            <div class="row1">
                                <span class="lbl">@canroute('admin.analytics.sessions')<a href="{{ route('admin.analytics.sessions', array_merge(request()->only('range','from','to'), ['source' => $s->source])) }}">@endcanroute<span class="ax-chip" style="background:none;padding:0;"><i class="dot" style="background:{{ $srcColor($s->source) }}"></i>{{ VisitorSession::SOURCES[$s->source] ?? $s->source }}</span>@canroute('admin.analytics.sessions')</a>@endcanroute</span>
                                <span class="val">{{ number_format($s->sessions) }}<small>{{ round($s->sessions / $totalSessions * 100) }}%</small></span>
                            </div>
                            <div class="track"><div class="fill" style="width:{{ max(2, round($s->sessions / $totalSessions * 100)) }}%;background:{{ $srcColor($s->source) }}"></div></div>
                            <div class="d-flex justify-content-between mt-1" style="font-size:.72rem;color:var(--faint);">
                                <span>{{ $s->sessions ? round($s->bounces / $s->sessions * 100) : 0 }}% bounce</span>
                                <span>{{ $s->conversions }} conversion{{ $s->conversions == 1 ? '' : 's' }}</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="row">
    {{-- Source mix over time --}}
    <div class="col-xl-8">
        <div class="ax-card">
            <div class="ax-card-head">
                <div><div class="ax-card-title">Sessions by source</div><div class="ax-card-sub">Channel mix per day</div></div>
                <div class="ax-legend">
                    @foreach(array_keys($sourceTrend) as $src)<span><i style="background:{{ $srcColor($src) }}"></i>{{ VisitorSession::SOURCES[$src] }}</span>@endforeach
                </div>
            </div>
            <div class="ax-card-body"><div class="ax-chart" style="height:250px;"><canvas id="sourceStack"></canvas></div></div>
        </div>
    </div>

    {{-- Audience --}}
    <div class="col-xl-4">
        <div class="ax-card">
            <div class="ax-card-head"><div><div class="ax-card-title">Audience</div><div class="ax-card-sub">New vs returning · devices</div></div></div>
            <div class="ax-card-body">
                @php $vis = max(1, $current['visitors']); $newPct = round($current['new_visitors'] / $vis * 100); @endphp
                <div class="d-flex justify-content-between mb-2" style="font-size:.84rem;">
                    <span><strong>{{ $newPct }}%</strong> <span style="color:var(--muted);">new</span></span>
                    <span><strong>{{ 100 - $newPct }}%</strong> <span style="color:var(--muted);">returning</span></span>
                </div>
                <div class="ax-meter mb-4" title="{{ $current['new_visitors'] }} new · {{ $current['returning'] }} returning">
                    <div style="width:{{ $newPct }}%;background:var(--gold);"></div>
                    <div style="flex:1;background:var(--ink);"></div>
                </div>
                <div class="ax-chart" style="height:120px;"><canvas id="deviceChart"></canvas></div>
                <div class="mt-3 pt-3" style="border-top:1px solid #f3f4f6;">
                    <div style="font-size:.75rem;color:var(--muted);font-weight:500;" class="mb-2">Browsers</div>
                    @php $maxB = max(1, $browsers->max() ?? 1); @endphp
                    <ul class="ax-bars">
                        @forelse($browsers as $b => $c)
                            <li style="padding:.3rem 0;border:0;"><div class="row1" style="margin-bottom:.2rem;"><span class="lbl">{{ $b ?: 'Unknown' }}</span><span class="val">{{ $c }}</span></div><div class="track" style="height:4px;"><div class="fill" style="width:{{ round($c / $maxB * 100) }}%;background:var(--ink);opacity:.75;"></div></div></li>
                        @empty<li class="ax-empty" style="padding:.5rem;">No data</li>@endforelse
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row">
    {{-- When --}}
    <div class="col-xl-8">
        <div class="ax-card">
            <div class="ax-card-head"><div><div class="ax-card-title">When visitors arrive</div><div class="ax-card-sub">Sessions by hour of day (server time) — staff the desk when it peaks</div></div></div>
            <div class="ax-card-body"><div class="ax-chart" style="height:200px;"><canvas id="hourChart"></canvas></div></div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="ax-card">
            <div class="ax-card-head"><div><div class="ax-card-title">By weekday</div><div class="ax-card-sub">Sessions per day of week</div></div></div>
            <div class="ax-card-body"><div class="ax-chart" style="height:200px;"><canvas id="dowChart"></canvas></div></div>
        </div>
    </div>
</div>

<div class="row">
    {{-- Pages --}}
    <div class="col-xl-6">
        <div class="ax-card">
            <div class="ax-card-head"><div><div class="ax-card-title">Top pages</div><div class="ax-card-sub">Views · avg. time on page</div></div></div>
            <div class="ax-card-body">
                <ul class="ax-bars">
                    @forelse($topPages as $p)
                        <li>
                            <div class="row1">
                                <span class="lbl" title="{{ $p->path }}">@canroute('admin.analytics.sessions')<a href="{{ route('admin.analytics.sessions', array_merge(request()->only('range','from','to'), ['path' => $p->path])) }}">{{ Str::limit($p->path, 48) }}</a>@else{{ Str::limit($p->path, 48) }}@endcanroute</span>
                                <span class="val">{{ number_format($p->views) }}<small>{{ $p->avg_time !== null ? $dur((int) $p->avg_time) : '—' }}</small></span>
                            </div>
                            <div class="track"><div class="fill" style="width:{{ max(2, round($p->views / $maxPage * 100)) }}%"></div></div>
                        </li>
                    @empty<li class="ax-empty"><i class="bi bi-file-earmark"></i>No page views yet</li>@endforelse
                </ul>
            </div>
        </div>
    </div>

    {{-- Landing pages --}}
    <div class="col-xl-6">
        <div class="ax-card">
            <div class="ax-card-head"><div><div class="ax-card-title">Landing pages</div><div class="ax-card-sub">First page of each visit and how it performs</div></div></div>
            <div class="ax-card-body p-0">
                <table class="ax-table">
                    <thead><tr><th>Page</th><th class="text-end">Sessions</th><th style="width:130px;">Bounce</th><th class="text-end">Conv.</th></tr></thead>
                    <tbody>
                    @forelse($landingPages as $p)
                        @php $b = $p->sessions ? round($p->bounces / $p->sessions * 100) : 0; @endphp
                        <tr>
                            <td title="{{ $p->landing_page }}">{{ Str::limit($p->landing_page, 38) }}</td>
                            <td class="text-end fw-semibold">{{ $p->sessions }}</td>
                            <td><div class="d-flex align-items-center gap-2"><div class="track flex-fill" style="height:5px;background:#f3f4f6;border-radius:4px;"><div style="height:100%;width:{{ $b }}%;background:{{ $b > 70 ? 'var(--bad)' : 'var(--faint)' }};border-radius:4px;"></div></div><span style="font-size:.76rem;width:32px;text-align:right;">{{ $b }}%</span></div></td>
                            <td class="text-end">{{ $p->conversions }}</td>
                        </tr>
                    @empty<tr><td colspan="4" class="ax-empty">No data</td></tr>@endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-xl-4">
        <div class="ax-card">
            <div class="ax-card-head"><div><div class="ax-card-title">Referring websites</div><div class="ax-card-sub">Sites that sent visitors</div></div></div>
            <div class="ax-card-body">
                <ul class="ax-bars">
                    @forelse($referrers as $r)
                        <li>
                            <div class="row1"><span class="lbl"><span class="ax-chip" style="background:none;padding:0;"><i class="dot" style="background:{{ $srcColor($r->source) }}"></i>{{ $r->referrer_host }}</span></span><span class="val">{{ $r->sessions }}</span></div>
                            <div class="track"><div class="fill" style="width:{{ round($r->sessions / $maxRef * 100) }}%;background:{{ $srcColor($r->source) }}"></div></div>
                        </li>
                    @empty<li class="ax-empty"><i class="bi bi-link-45deg"></i>No referrers yet</li>@endforelse
                </ul>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="ax-card">
            <div class="ax-card-head"><div><div class="ax-card-title">Campaigns</div><div class="ax-card-sub">From UTM-tagged links</div></div></div>
            <div class="ax-card-body p-0">
                <table class="ax-table">
                    <thead><tr><th>Campaign</th><th class="text-end">Sessions</th><th class="text-end">Conv.</th></tr></thead>
                    <tbody>
                    @forelse($campaigns as $c)
                        <tr><td><div class="fw-semibold">{{ $c->utm_campaign ?: '(not set)' }}</div><div style="font-size:.74rem;color:var(--faint);">{{ $c->utm_source ?: '—' }}{{ $c->utm_medium ? ' / ' . $c->utm_medium : '' }}</div></td><td class="text-end">{{ $c->sessions }}</td><td class="text-end">{{ $c->conversions }}</td></tr>
                    @empty<tr><td colspan="3" class="ax-empty">Add <code>?utm_source=…&amp;utm_campaign=…</code> to links you share.</td></tr>@endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="ax-card">
            <div class="ax-card-head"><div><div class="ax-card-title">Leads by source</div><div class="ax-card-sub">All enquiries recorded this period</div></div>@canroute('admin.analytics.leads')<a href="{{ route('admin.analytics.leads', request()->only('range','from','to')) }}" style="font-size:.78rem;color:#8a6d12;text-decoration:none;">Lead report →</a>@endcanroute</div>
            <div class="ax-card-body">
                <ul class="ax-bars">
                    @forelse($leadsBySource as $src => $c)
                        <li><div class="row1"><span class="lbl">{{ Lead::SOURCES[$src] ?? $src }}</span><span class="val">{{ $c }}</span></div><div class="track"><div class="fill" style="width:{{ round($c / $maxLeadSrc * 100) }}%"></div></div></li>
                    @empty<li class="ax-empty"><i class="bi bi-inbox"></i>No leads in this period</li>@endforelse
                </ul>
            </div>
        </div>
    </div>
</div>
</div>
@endsection

@push('page_script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const { C, nf, axes, fade } = AX;
    const trend = @json($trend);

    document.querySelectorAll('[data-spark]').forEach((el, i) => AX.spark(el, JSON.parse(el.dataset.spark), i === 4 ? C.faint : C.gold));

    // Main trend: one metric at a time (single axis)
    const names = { sessions: 'Sessions', visitors: 'Visitors', views: 'Page views', leads: 'Leads' };
    const trendChart = new Chart(document.getElementById('trendChart'), {
        type: 'line',
        data: { labels: trend.labels, datasets: [{ label: 'Sessions', data: trend.sessions, borderColor: C.gold, backgroundColor: ctx => fade(ctx, C.gold), fill: true, tension: .35, pointBackgroundColor: C.gold, pointBorderColor: '#fff', pointBorderWidth: 2 }] },
        options: { interaction: { mode: 'index', intersect: false }, scales: axes() },
    });
    document.querySelectorAll('#trendMetric button').forEach(b => b.addEventListener('click', () => {
        document.querySelectorAll('#trendMetric button').forEach(x => x.classList.toggle('on', x === b));
        const ds = trendChart.data.datasets[0];
        ds.data = trend[b.dataset.m]; ds.label = names[b.dataset.m];
        trendChart.update();
    }));

    // Stacked source mix
    const st = @json($sourceTrend);
    const srcNames = @json(\App\Models\VisitorSession::SOURCES);
    new Chart(document.getElementById('sourceStack'), {
        type: 'bar',
        data: { labels: trend.labels, datasets: Object.keys(st).map(k => ({ label: srcNames[k], data: st[k], backgroundColor: C.source[k], borderColor: '#fff', borderWidth: { top: 2 }, borderRadius: 2, borderSkipped: 'start', maxBarThickness: 28 })) },
        options: { interaction: { mode: 'index', intersect: false }, plugins: { tooltip: { filter: i => i.parsed.y > 0 } }, scales: Object.assign(axes(), { x: Object.assign(axes().x, { stacked: true }), y: Object.assign(axes().y, { stacked: true }) }) },
    });

    // Devices
    const dev = @json($devices);
    const devKeys = Object.keys(dev);
    if (devKeys.length) AX.hbar(document.getElementById('deviceChart'), devKeys.map(d => d ? d[0].toUpperCase() + d.slice(1) : 'Unknown'), Object.values(dev), devKeys.map(d => C.device[d] || C.faint), v => nf.format(v) + ' sessions');

    // Hour of day
    const hourly = @json($hourly);
    const peak = Math.max(...hourly);
    new Chart(document.getElementById('hourChart'), {
        type: 'bar',
        data: { labels: hourly.map((_, h) => String(h).padStart(2, '0') + ':00'), datasets: [{ label: 'Sessions', data: hourly, backgroundColor: hourly.map(v => v === peak && v > 0 ? C.gold : 'rgba(201,162,39,.35)'), borderSkipped: 'start', maxBarThickness: 22 }] },
        options: { scales: axes({ x: { ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 12 } } }) },
    });

    // Weekday
    const dow = @json($weekday);
    const dpeak = Math.max(...dow);
    new Chart(document.getElementById('dowChart'), {
        type: 'bar',
        data: { labels: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], datasets: [{ label: 'Sessions', data: dow, backgroundColor: dow.map(v => v === dpeak && v > 0 ? C.ink : 'rgba(13,27,42,.25)'), borderSkipped: 'start', maxBarThickness: 26 }] },
        options: { scales: axes() },
    });
});
</script>
@endpush
