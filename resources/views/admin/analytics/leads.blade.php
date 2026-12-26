@extends('layouts.admin')
@section('page-title', 'Analytics — Leads')
@section('content')
@php
    use App\Models\Lead;
    use App\Models\VisitorSession;
    $fmt = fn($v) => $currency . number_format((float) $v, 0);
    $funnelMax = max(1, $funnel['new'] ?? 1);
    $winPct = fn($won, $lost) => ($won + $lost) ? round($won / ($won + $lost) * 100) : null;
    $range = request('from') ? $from->format('d M') . ' – ' . $to->format('d M Y') : 'Last ' . ((int) request('range', 30) === 1 ? 'day' : (int) request('range', 30) . ' days');
    $lostMax = max(1, $lostReasons->max() ?? 1);
    $webMax = max(1, $webChannels->max('total') ?? 1);
    $stageKeys = array_keys($funnel);
    $sourceChart = $bySource->map(fn($r) => [
        'label' => Lead::SOURCES[$r->k] ?? ($r->k ?: 'Not set'),
        'won'   => (int) $r->won,
        'lost'  => (int) $r->lost,
        'open'  => (int) $r->total - (int) $r->won - (int) $r->lost,
    ])->values();
@endphp

<div class="ax">
@include('admin.analytics._tabs')

@section('page-heading')
    Leads &amp; conversions
@endsection
@section('page-sub')
    {{ $range }} · leads received in this period
@endsection
@section('page-actions')
<div class="ph-scope ax">
    @include('admin.analytics._range')
</div>
@endsection
<div class="row g-3 mb-4">
    @foreach([
        ['Leads received', 'bi-inbox', $stats['total'], $stats['open'] . ' still open', null],
        ['Confirmed', 'bi-trophy', $stats['won'], $fmt($stats['won_value']), 'var(--good)'],
        ['Lost', 'bi-x-circle', $stats['lost'], null, 'var(--bad)'],
        ['Confirmation rate', 'bi-percent', $stats['win_rate'] !== null ? $stats['win_rate'] . '%' : '—', 'confirmed ÷ closed', null],
        ['Avg. deal', 'bi-cash-stack', $fmt($stats['avg_deal']), null, null],
        ['Days to close', 'bi-hourglass-split', $stats['avg_days'] ?: '—', 'average', null],
        ['Open pipeline', 'bi-funnel', $fmt($stats['pipeline']), 'estimated value', null],
    ] as [$label, $icon, $value, $foot, $color])
        <div class="col-6 col-md-3 col-xxl">
            <div class="ax-kpi" style="padding-bottom:1rem;">
                <div class="ax-kpi-l"><i class="bi {{ $icon }}"></i>{{ $label }}</div>
                <div class="ax-kpi-v" @if($color) style="color:{{ $color }}" @endif>{{ $value }}</div>
                @if($foot)<div class="ax-kpi-f">{{ $foot }}</div>@endif
            </div>
        </div>
    @endforeach
</div>

<div class="row">
    <div class="col-xl-8">
        <div class="ax-card">
            <div class="ax-card-head">
                <div><div class="ax-card-title">Leads received</div><div class="ax-card-sub">Per {{ $leadTrend['unit'] }}, coloured by where each lead stands today</div></div>
                <div class="ax-legend"><span><i style="background:var(--good)"></i>Confirmed</span><span><i style="background:var(--open)"></i>Open</span><span><i style="background:var(--bad)"></i>Lost</span></div>
            </div>
            <div class="ax-card-body"><div class="ax-chart" style="height:270px;"><canvas id="leadTrend"></canvas></div></div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="ax-card">
            <div class="ax-card-head"><div><div class="ax-card-title">Conversion funnel</div><div class="ax-card-sub">How far leads progressed</div></div></div>
            <div class="ax-card-body">
                @foreach($funnel as $stage => $count)
                    @php $pct = round($count / $funnelMax * 100); $prev = $loop->first ? null : $funnel[$stageKeys[$loop->index - 1]]; @endphp
                    @if($prev !== null)
                        <div style="font-size:.7rem;color:var(--faint);padding:.15rem 0 .15rem .5rem;"><i class="bi bi-arrow-down-short"></i>{{ $prev ? round($count / $prev * 100) : 0 }}% moved on</div>
                    @endif
                    <div class="d-flex justify-content-between" style="font-size:.84rem;margin-bottom:.25rem;">
                        <span style="color:var(--ink);font-weight:500;">{{ \App\Models\LeadStatus::book()->get($stage)?->name ?? ucfirst($stage) }}</span>
                        <span><strong>{{ $count }}</strong> <span style="color:var(--faint);">{{ $pct }}%</span></span>
                    </div>
                    <div style="height:22px;background:#f3f4f6;border-radius:6px;overflow:hidden;">
                        <div style="width:{{ max(1, $pct) }}%;height:100%;border-radius:6px;background:{{ $stage === 'won' ? 'var(--good)' : 'var(--gold)' }};opacity:{{ $stage === 'won' ? 1 : 1 - $loop->index * .15 }};"></div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-xl-8">
        <div class="ax-card">
            <div class="ax-card-head"><div><div class="ax-card-title">Outcome by lead source</div><div class="ax-card-sub">Which channels bring deals that close</div></div>
                <div class="ax-legend"><span><i style="background:var(--good)"></i>Confirmed</span><span><i style="background:var(--open)"></i>Open</span><span><i style="background:var(--bad)"></i>Lost</span></div>
            </div>
            <div class="ax-card-body"><div class="ax-chart" style="height:{{ max(160, $bySource->count() * 38 + 40) }}px;"><canvas id="sourceOutcome"></canvas></div>
                @if($bySource->isEmpty())<div class="ax-empty">No leads in this period</div>@endif
            </div>
        </div>
    </div>
    <div class="col-xl-4">
        <div class="ax-card">
            <div class="ax-card-head"><div><div class="ax-card-title">Why we lose</div><div class="ax-card-sub">Lost reasons</div></div></div>
            <div class="ax-card-body">
                <ul class="ax-bars">
                    @forelse($lostReasons as $r => $c)
                        <li><div class="row1"><span class="lbl">{{ Lead::LOST_REASONS[$r] ?? 'Not specified' }}</span><span class="val">{{ $c }}</span></div><div class="track"><div class="fill" style="width:{{ round($c / $lostMax * 100) }}%;background:var(--bad);"></div></div></li>
                    @empty<li class="ax-empty"><i class="bi bi-emoji-smile"></i>No lost leads</li>@endforelse
                </ul>
            </div>
        </div>
        <div class="ax-card">
            <div class="ax-card-head"><div><div class="ax-card-title">Website leads by channel</div><div class="ax-card-sub">Traffic source of form enquiries</div></div></div>
            <div class="ax-card-body">
                <ul class="ax-bars">
                    @forelse($webChannels as $c)
                        <li><div class="row1"><span class="lbl"><span class="ax-chip" style="background:none;padding:0;"><i class="dot" style="background:var(--s-{{ $c->k }})"></i>{{ VisitorSession::SOURCES[$c->k] ?? $c->k }}</span></span><span class="val">{{ $c->total }}<small>{{ $c->won }} confirmed</small></span></div><div class="track"><div class="fill" style="width:{{ round($c->total / $webMax * 100) }}%;background:var(--s-{{ $c->k }});"></div></div></li>
                    @empty<li class="ax-empty"><i class="bi bi-globe"></i>No website-form leads</li>@endforelse
                </ul>
            </div>
        </div>
    </div>
</div>

@if($disparities)
    @include('admin.analytics._disparities')
@endif

<div class="row">
    <div class="col-xl-12">
        <div class="ax-card">
            <div class="ax-card-head"><div><div class="ax-card-title">Confirmed revenue</div><div class="ax-card-sub">Estimated value of deals closed as confirmed, last 12 months (by close date)</div></div></div>
            <div class="ax-card-body"><div class="ax-chart" style="height:230px;"><canvas id="revenueChart"></canvas></div></div>
        </div>
    </div>
</div>

<div class="row">
    @foreach(['Organization type' => [$byOrgType, Lead::ORGANIZATION_TYPES], 'Enquiry type' => [$byType, Lead::ENQUIRY_SERVICES + Lead::ENQUIRY_TYPES]] as $title => [$rows, $labels])
    <div class="col-xl-6">
        <div class="ax-card">
            <div class="ax-card-head"><div><div class="ax-card-title">By {{ strtolower($title) }}</div><div class="ax-card-sub">Volume and confirmation rate</div></div></div>
            <div class="ax-card-body p-0">
                <table class="ax-table">
                    <thead><tr><th>{{ $title }}</th><th class="text-end">Leads</th><th style="width:150px;">Confirmation rate</th><th class="text-end">Confirmed value</th></tr></thead>
                    <tbody>
                    @forelse($rows as $r)
                        @php $w = $winPct($r->won, $r->lost); @endphp
                        <tr>
                            <td>{{ $labels[$r->k] ?? ($r->k ?: 'Not set') }}</td>
                            <td class="text-end fw-semibold">{{ $r->total }}</td>
                            <td>@if($w !== null)<div class="d-flex align-items-center gap-2"><div class="flex-fill" style="height:5px;background:#f3f4f6;border-radius:4px;"><div style="height:100%;width:{{ $w }}%;background:var(--good);border-radius:4px;"></div></div><span style="font-size:.76rem;width:34px;text-align:right;">{{ $w }}%</span></div>@else<span style="color:var(--faint);font-size:.78rem;">none closed</span>@endif</td>
                            <td class="text-end">{{ $fmt($r->won_value) }}</td>
                        </tr>
                    @empty<tr><td colspan="4" class="ax-empty">No data</td></tr>@endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endforeach
</div>

<div class="ax-card">
    <div class="ax-card-head"><div><div class="ax-card-title">Team performance</div><div class="ax-card-sub">Leads by owner</div></div></div>
    <div class="ax-card-body p-0">
        <table class="ax-table">
            <thead><tr><th>Owner</th><th class="text-end">Leads</th><th class="text-end">Open</th><th class="text-end">Confirmed</th><th style="width:170px;">Share of confirmed</th><th class="text-end">Confirmed value</th></tr></thead>
            <tbody>
            @php $totalWon = max(1, $byStaff->sum('won')); @endphp
            @forelse($byStaff as $r)
                <tr>
                    <td><span class="ax-chip"><i class="bi bi-person-circle"></i>{{ $r->name }}</span></td>
                    <td class="text-end">{{ $r->total }}</td><td class="text-end">{{ $r->open }}</td><td class="text-end fw-semibold">{{ $r->won }}</td>
                    <td><div style="height:5px;background:#f3f4f6;border-radius:4px;"><div style="height:100%;width:{{ round($r->won / $totalWon * 100) }}%;background:var(--gold);border-radius:4px;"></div></div></td>
                    <td class="text-end">{{ $fmt($r->won_value) }}</td>
                </tr>
            @empty<tr><td colspan="6" class="ax-empty">No data</td></tr>@endforelse
            </tbody>
        </table>
    </div>
</div>
</div>
@endsection

@push('page_script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const { C, nf, axes } = AX;
    const money = @json($currency);
    const stacked = () => Object.assign(axes(), { x: Object.assign(axes().x, { stacked: true }), y: Object.assign(axes().y, { stacked: true }) });
    const seg = (label, data, color) => ({ label, data, backgroundColor: color, borderColor: '#fff', borderWidth: { top: 2 }, borderRadius: 2, borderSkipped: 'start', maxBarThickness: 30 });

    const lt = @json($leadTrend);
    new Chart(document.getElementById('leadTrend'), {
        type: 'bar',
        data: { labels: lt.labels, datasets: [seg('Confirmed', lt.won, C.good), seg('Open', lt.open, C.open), seg('Lost', lt.lost, C.bad)] },
        options: { interaction: { mode: 'index', intersect: false }, scales: stacked() },
    });

    const src = @json($sourceChart);
    if (src.length) {
        const hseg = (label, key, color) => ({ label, data: src.map(s => s[key]), backgroundColor: color, borderColor: '#fff', borderWidth: { right: 2 }, borderRadius: 2, borderSkipped: 'start', barThickness: 16 });
        new Chart(document.getElementById('sourceOutcome'), {
            type: 'bar',
            data: { labels: src.map(s => s.label), datasets: [hseg('Confirmed', 'won', C.good), hseg('Open', 'open', C.open), hseg('Lost', 'lost', C.bad)] },
            options: {
                indexAxis: 'y', interaction: { mode: 'index', intersect: false },
                scales: {
                    x: { stacked: true, beginAtZero: true, grid: { color: C.grid }, border: { display: false }, ticks: { precision: 0, maxTicksLimit: 5 } },
                    y: { stacked: true, grid: { display: false }, border: { display: false }, ticks: { color: C.ink } },
                },
            },
        });
    }

    const rev = @json($revenue);
    new Chart(document.getElementById('revenueChart'), {
        type: 'bar',
        data: { labels: rev.labels, datasets: [{ label: 'Confirmed value', data: rev.value, backgroundColor: rev.value.map((_, i) => i === rev.value.length - 1 ? C.gold : 'rgba(201,162,39,.45)'), borderSkipped: 'start', maxBarThickness: 40 }] },
        options: {
            plugins: { tooltip: { callbacks: { label: c => ' ' + money + nf.format(c.parsed.y), afterLabel: c => ' ' + rev.count[c.dataIndex] + ' deal(s)' } } },
            scales: axes({ money }),
        },
    });
});
</script>
@endpush
