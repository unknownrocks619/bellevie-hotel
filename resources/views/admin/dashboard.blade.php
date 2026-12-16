@extends('layouts.admin')
@section('page-title', 'Dashboard')

@section('content')
@php
    $amount = fn ($v) => $cur . number_format((float) $v, 0);
    // "▲ 12% vs previous 7 days"; nothing to compare with → say so.
    $delta = function (?int $pct) use ($period) {
        if ($pct === null) {
            return '<span>No earlier figure to compare</span>';
        }
        return '<span class="' . ($pct >= 0 ? 'db-up' : 'db-down') . '">' . ($pct >= 0 ? '▲' : '▼') . ' ' . abs($pct) . '%</span> ' . e($period['vs']);
    };
    $levels = ['crit' => 'urgent', 'warn' => 'check', 'info' => 'to do'];
    $levelTitles = ['crit' => 'urgent', 'warn' => 'to check', 'info' => 'to do'];
    $sheet = $right['sheet'] ?? null;
    $web = $right['web'] ?? null;
    $traffic = $sales['traffic'] ?? null;
    $leads = $sales['leads'] ?? null;
    $bar = fn (float $v, float $max) => $v > 0 && $max > 0 ? max(1, round($v / $max * 100, 1)) : 0;
@endphp
<style>
.db{--s1:#9a7b12;--s2:#2a78d6;--s3:#008300;--db-ink2:#5d6876;--db-line:#e6e8ec;font-size:13.5px}
.db [hidden]{display:none!important}
.db-head{display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:10px;margin-bottom:14px}
.db-head h4{margin:0;font-weight:700}
.db-sub{color:var(--db-ink2,#5d6876);font-size:12.5px}
.db-seg{display:inline-flex;background:#fff;border:1px solid var(--db-line);border-radius:8px;padding:2px}
.db-seg a{padding:5px 11px;border-radius:6px;color:var(--db-ink2);text-decoration:none}
.db-seg a.on{background:#0D1B2A;color:#fff}
.db-card{background:#fff;border:1px solid var(--db-line);border-radius:12px;padding:14px 16px;box-shadow:0 1px 2px rgba(13,27,42,.05);min-width:0}
.db h6.db-sec{font-size:11.5px;text-transform:uppercase;letter-spacing:.07em;color:var(--db-ink2);margin:22px 0 8px;font-weight:700}
.db h6.db-sec small{text-transform:none;letter-spacing:0;font-weight:400}
.db .db-t{font-size:13px;font-weight:700;margin-bottom:10px}
.db-grid{display:grid;gap:12px}
.db-k4{grid-template-columns:repeat(auto-fit,minmax(170px,1fr))}
.db-c{grid-template-columns:repeat(auto-fit,minmax(300px,1fr))}
.db-wide{grid-template-columns:minmax(0,2fr) minmax(0,1fr)}
@media(max-width:1100px){.db-wide{grid-template-columns:minmax(0,1fr)}}
.db-kpi .l{color:var(--db-ink2);font-size:12px}
.db-kpi .v{font-size:25px;font-weight:700;margin:2px 0;line-height:1.2}
.db-kpi .d{font-size:12px;color:var(--db-ink2)}
a.db-kpi{display:block;color:inherit;text-decoration:none}
.db-up{color:#0b7a3b;font-weight:600}.db-down{color:#c02f2f;font-weight:600}
.db-att{padding:0;overflow:hidden}
.db-att-head{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;padding:11px 16px;border-bottom:1px solid var(--db-line)}
.db-pill{display:inline-block;border-radius:20px;padding:2px 9px;font-size:11.5px;font-weight:600;border:1px solid;margin-left:4px}
.db-crit{color:#c02f2f;background:#fdecec;border-color:#f4c6c6}
.db-warn{color:#9a5b00;background:#fff3df;border-color:#f1d9ac}
.db-info{color:#2a62a8;background:#eaf2fc;border-color:#c5daf3}
.db-rows{display:grid;grid-template-columns:repeat(auto-fill,minmax(330px,1fr))}
.db-row{display:flex;gap:11px;align-items:center;padding:9px 16px;border-bottom:1px solid var(--db-line);box-shadow:inset 1px 0 0 var(--db-line);color:inherit;text-decoration:none}
.db-row:hover{background:#faf8f1;color:inherit}
.db-row .n{width:46px;flex:none;padding:3px 0;border-radius:7px;text-align:center;font-weight:700;font-size:14px;line-height:1.15}
.db-row .n small{display:block;font-size:10px;font-weight:600}
.db-row .t{flex:1;min-width:0}
.db-row .t b{display:block;font-size:13px}
.db-row .t span{color:var(--db-ink2);font-size:12px}
.db-row .w{font-size:11px;color:var(--db-ink2);text-align:right;white-space:nowrap}
.db-meter{display:grid;grid-template-columns:52px minmax(0,1fr) 92px;gap:10px;align-items:center;margin:9px 0}
.db-track{height:10px;background:#efe9d6;border-radius:4px;overflow:hidden}
.db-track i{display:block;height:100%;background:var(--s1);border-radius:0 4px 4px 0}
.db-meter .r{text-align:right;color:var(--db-ink2);font-size:12px}
.db-bl{display:grid;grid-template-columns:105px minmax(0,1fr) 76px;gap:8px;align-items:center;margin:7px 0;font-size:12.5px}
.db-bl i{display:block;height:9px;border-radius:0 4px 4px 0;background:var(--s1)}
.db-bl b{text-align:right;font-weight:600}
.db table{width:100%;font-size:12.5px;border-collapse:collapse}
.db td,.db th{padding:6px 4px;border-bottom:1px solid var(--db-line);text-align:left}
.db th{color:var(--db-ink2);font-weight:500}
.db td.num,.db th.num{text-align:right}
.db table a{text-decoration:none}
.db-legend{display:flex;gap:14px;flex-wrap:wrap;font-size:12px;color:var(--db-ink2);margin-bottom:6px}
.db-legend i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:5px}
.db svg.db-chart{display:block;width:100%;height:auto;overflow:visible}
.db svg.db-chart text{fill:#5d6876;font-size:10.5px}
#dbTip{position:fixed;background:#fff;border:1px solid #e6e8ec;box-shadow:0 6px 20px rgba(13,27,42,.16);border-radius:8px;padding:8px 10px;font-size:12px;pointer-events:none;z-index:1080;min-width:150px}
#dbTip div{display:flex;justify-content:space-between;gap:14px}
.db-feed{display:flex;gap:10px;padding:7px 0;border-bottom:1px solid var(--db-line);font-size:12.5px}
.db-feed time{color:var(--db-ink2);width:52px;flex:none}
.db details{margin-top:6px;font-size:12px;color:var(--db-ink2)}
</style>

<div class="db">
    <div class="db-head">
        <div>
            <h4>{{ $greeting }}, {{ \Illuminate\Support\Str::before(auth()->user()->name . ' ', ' ') }}</h4>
            <div class="db-sub">{{ $now->format('l j F Y') }} · figures as of {{ $now->format('H:i') }}</div>
        </div>
        @if($money || $sales)
            <div class="db-seg" role="group" aria-label="Period for money, sales and traffic">
                @foreach(\App\Services\DashboardInsights::PERIODS as $k => $label)
                    <a href="{{ route('admin.dashboard', ['period' => $k]) }}" class="{{ $period['key'] === (string) $k ? 'on' : '' }}" @if($period['key'] === (string) $k) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Needs attention --}}
    <div class="db-card db-att">
        <div class="db-att-head">
            <b>Needs attention</b>
            <span>
                @foreach($levelTitles as $k => $title)
                    @if($c = $attention->where('level', $k)->count())<span class="db-pill db-{{ $k }}">{{ $c }} {{ $title }}</span>@endif
                @endforeach
            </span>
        </div>
        @if($attention->isEmpty())
            <div class="p-3 db-sub"><i class="bi bi-check-circle text-success"></i> Nothing needs attention right now.</div>
        @else
            <div class="db-rows">
                @foreach($attention as $a)
                    <a class="db-row" href="{{ $a['url'] }}">
                        <div class="n db-{{ $a['level'] }}">{{ number_format($a['count']) }}<small>{{ $levels[$a['level']] }}</small></div>
                        <div class="t"><b>{{ $a['title'] }}</b><span>{{ $a['detail'] }}</span></div>
                        <div class="w">Open →<br>{{ $a['where'] }}</div>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Right now --}}
    @if($right)
        <h6 class="db-sec">Right now <small>· not affected by the period</small></h6>
        <div class="db-grid {{ $sheet ? 'db-wide' : '' }}">
            @if($sheet)
                <div class="db-card">
                    <div class="db-t">Occupancy by building</div>
                    @foreach($sheet['buildings'] as $b)
                        <div class="db-meter">
                            <b>{{ $b['name'] }}</b>
                            <div class="db-track" role="img" aria-label="{{ $b['name'] }} {{ $b['pct'] }}% occupied"><i style="width:{{ $b['pct'] }}%"></i></div>
                            <div class="r">{{ $b['occupied'] }}/{{ $b['lettable'] }} · {{ $b['pct'] }}%</div>
                        </div>
                    @endforeach
                    <div class="db-sub">{{ $sheet['blocked'] }} {{ \Illuminate\Support\Str::plural('room', $sheet['blocked']) }} blocked · {{ $sheet['empty'] }} empty</div>
                    @if($web)
                        <div class="db-sub mt-2">Website bookings: {{ $web['in_house'] }} in house · {{ $web['arriving'] }} arriving today · {{ $web['leaving'] }} leaving today</div>
                    @endif
                </div>
                <div class="db-grid" style="grid-template-columns:1fr 1fr;align-content:start">
                    <div class="db-card db-kpi"><div class="l">In house</div><div class="v">{{ $sheet['stays'] }}</div><div class="d">{{ $sheet['pax'] }} {{ \Illuminate\Support\Str::plural('person', $sheet['pax']) }}</div></div>
                    <div class="db-card db-kpi"><div class="l">Occupancy</div><div class="v">{{ $sheet['pct'] }}%</div>
                        <div class="d">@if($sheet['week_points'] !== null)<span class="{{ $sheet['week_points'] >= 0 ? 'db-up' : 'db-down' }}">{{ $sheet['week_points'] >= 0 ? '+' : '' }}{{ $sheet['week_points'] }} pts</span> on last week @else Rooms taken tonight @endif</div></div>
                    <div class="db-card db-kpi"><div class="l">Arrivals today</div><div class="v">{{ $sheet['arrived'] + $sheet['to_arrive'] }}</div><div class="d">{{ $sheet['arrived'] }} checked in · {{ $sheet['to_arrive'] }} to come</div></div>
                    <div class="db-card db-kpi"><div class="l">Departures today</div><div class="v">{{ $sheet['left'] + $sheet['to_leave'] }}</div><div class="d">{{ $sheet['left'] }} gone · {{ $sheet['to_leave'] }} still in</div></div>
                </div>
            @else
                <div class="db-grid db-k4">
                    <div class="db-card db-kpi"><div class="l">Website bookings in house</div><div class="v">{{ $web['in_house'] }}</div></div>
                    <div class="db-card db-kpi"><div class="l">Arriving today</div><div class="v">{{ $web['arriving'] }}</div></div>
                    <div class="db-card db-kpi"><div class="l">Leaving today</div><div class="v">{{ $web['leaving'] }}</div></div>
                </div>
            @endif
        </div>
    @endif

    {{-- Money --}}
    @if($money)
        <h6 class="db-sec">Money <small>· {{ $period['name'] }}</small></h6>
        <div class="db-grid db-k4">
            <a class="db-card db-kpi" href="{{ route('admin.transactions.index', ['from' => $period['from']->toDateString(), 'to' => $period['to']->toDateString()]) }}" title="Every payment received in this period">
                <div class="l">Collected</div><div class="v">{{ $amount($money['collected']) }}</div><div class="d">{!! $delta($money['collected_delta']) !!}</div></a>
            <div class="db-card db-kpi" title="Daily-sheet nights and charges, website bookings by check-in date, and invoices raised straight on a lead">
                <div class="l">Billed <i class="bi bi-info-circle"></i></div><div class="v">{{ $amount($money['billed']) }}</div><div class="d">{!! $delta($money['billed_delta']) !!}</div></div>
            <div class="db-card db-kpi"><div class="l">Still owed (all time)</div><div class="v">{{ $amount($money['owed']) }}</div><div class="d">{{ $amount($money['owed_staying']) }} by guests still staying</div></div>
            <div class="db-card db-kpi"><div class="l">Owed over 30 days</div><div class="v {{ $money['overdue'] > 0 ? 'db-down' : '' }}">{{ $amount($money['overdue']) }}</div><div class="d">{{ $money['overdue_count'] }} {{ \Illuminate\Support\Str::plural('balance', $money['overdue_count']) }}</div></div>
        </div>
        <div class="db-grid db-wide" style="margin-top:12px">
            <div class="db-card">
                <div class="db-t">Collected per day{{ $period['key'] === 'today' ? ' · last 7 days' : '' }}</div>
                <div class="db-legend">
                    @foreach(array_values(\App\Services\DashboardInsights::MONEY_SOURCES) as $i => $label)
                        <span><i style="background:var(--s{{ $i + 1 }})"></i>{{ $label }}</span>
                    @endforeach
                </div>
                <svg class="db-chart" id="dbCollect" viewBox="0 0 640 210" role="img" aria-label="Money collected per day by source"></svg>
                <details>
                    <summary>Show as table</summary>
                    <div style="max-height:200px;overflow:auto">
                        <table>
                            <tr><th>Day</th>@foreach(\App\Services\DashboardInsights::MONEY_SOURCES as $label)<th class="num">{{ $label }}</th>@endforeach</tr>
                            @foreach($money['days'] as $d)
                                <tr><td>{{ $d['label'] }}</td><td class="num">{{ $amount($d['sheet']) }}</td><td class="num">{{ $amount($d['web']) }}</td><td class="num">{{ $amount($d['lead']) }}</td></tr>
                            @endforeach
                        </table>
                    </div>
                </details>
            </div>
            <div class="db-card">
                <div class="db-t">By source</div>
                @php($max = (float) $money['by_source']->max('amount'))
                @foreach($money['by_source'] as $i => $s)
                    <div class="db-bl"><span>{{ $s['label'] }}</span><div><i style="width:{{ $bar($s['amount'], $max) }}%;background:var(--s{{ $i + 1 }})"></i></div><b>{{ $amount($s['amount']) }}</b></div>
                @endforeach
                <div class="db-t mt-3">By payment method</div>
                @php($max = (float) $money['by_method']->max('amount'))
                @forelse($money['by_method'] as $m)
                    <div class="db-bl"><span>{{ $m['label'] }}</span><div><i style="width:{{ $bar($m['amount'], $max) }}%"></i></div><b>{{ $amount($m['amount']) }}</b></div>
                @empty
                    <div class="db-sub">No payments in this period.</div>
                @endforelse
            </div>
        </div>
        <div class="db-grid db-c" style="margin-top:12px">
            <div class="db-card">
                <div class="db-t">Who owes the most</div>
                @if($money['debtors']->isEmpty())
                    <div class="db-sub">Nobody owes anything.</div>
                @else
                    <table>
                        <tr><th>Company or guest</th><th class="num">Oldest</th><th class="num">Owes</th></tr>
                        @foreach($money['debtors'] as $d)
                            <tr>
                                <td>@if($d['url'])<a href="{{ $d['url'] }}">{{ $d['name'] }}</a>@else{{ $d['name'] }}@endif</td>
                                <td class="num">{{ $d['staying'] ? 'Staying' : $d['age'] . ' ' . \Illuminate\Support\Str::plural('day', $d['age']) }}</td>
                                <td class="num">{{ $amount($d['due']) }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
            </div>
            <div class="db-card">
                <div class="db-t">Age of money owed</div>
                @php($max = (float) collect($money['ageing'])->max('amount'))
                @foreach($money['ageing'] as $b)
                    <div class="db-bl"><span>{{ $b['label'] }}</span><div><i style="width:{{ $bar($b['amount'], $max) }}%"></i></div><b>{{ $amount($b['amount']) }}</b></div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Sales and traffic --}}
    @if($sales)
        <h6 class="db-sec">{{ $traffic && $leads ? 'Sales and traffic' : ($traffic ? 'Traffic' : 'Sales') }} <small>· {{ $period['name'] }}</small></h6>
        <div class="db-grid db-k4">
            @if($traffic)
                <div class="db-card db-kpi"><div class="l">Visitors</div><div class="v">{{ number_format($traffic['visitors']) }}</div><div class="d">{!! $delta($traffic['delta']) !!}</div></div>
            @endif
            @if($leads)
                <div class="db-card db-kpi"><div class="l">Enquiries</div><div class="v">{{ number_format($leads['enquiries']) }}</div><div class="d">{!! $delta($leads['enquiries_delta']) !!}</div></div>
                <div class="db-card db-kpi"><div class="l">Confirmed</div><div class="v">{{ number_format($leads['confirmed']) }}</div><div class="d">{!! $delta($leads['confirmed_delta']) !!}</div></div>
                <div class="db-card db-kpi"><div class="l">Open pipeline value</div><div class="v">{{ $amount($leads['pipeline']) }}</div><div class="d">{{ $leads['open'] }} open {{ \Illuminate\Support\Str::plural('lead', $leads['open']) }} now</div></div>
            @endif
        </div>
        <div class="db-grid db-c" style="margin-top:12px">
            @if($traffic)
                <div class="db-card">
                    <div class="db-t">Website visitors per day</div>
                    <svg class="db-chart" id="dbVisits" viewBox="0 0 440 170" role="img" aria-label="Website visitors per day"></svg>
                </div>
                <div class="db-card">
                    <div class="db-t">Where visits come from</div>
                    @php($max = (float) $traffic['sources']->max('n'))
                    @forelse($traffic['sources'] as $s)
                        <div class="db-bl"><span>{{ $s['label'] }}</span><div><i style="width:{{ $bar($s['n'], $max) }}%"></i></div><b>{{ number_format($s['n']) }}</b></div>
                    @empty
                        <div class="db-sub">No visits recorded in this period.</div>
                    @endforelse
                </div>
            @endif
            @if($leads)
                <div class="db-card">
                    <div class="db-t">Enquiry pipeline <span class="db-sub fw-normal">· open leads now</span></div>
                    <table>
                        <tr><th>Stage</th><th class="num">Leads</th><th class="num">Value</th></tr>
                        @foreach($leads['stages'] as $s)
                            <tr><td><a href="{{ route('admin.leads.index', ['stage' => [$s['key']]]) }}">{{ $s['label'] }}</a></td><td class="num">{{ $s['n'] }}</td><td class="num">{{ $amount($s['value']) }}</td></tr>
                        @endforeach
                    </table>
                </div>
            @endif
        </div>
    @endif

    {{-- Operations --}}
    @if($waiting->isNotEmpty() || $activity || $myDay)
        <h6 class="db-sec">Operations</h6>
        <div class="db-grid db-c">
            @if($myDay)
                <div class="db-card">
                    <div class="db-t">My day</div>
                    <table>
                        @foreach($myDay as $r)
                            <tr><td>{{ $r['label'] }}</td><td class="num"><a href="{{ $r['url'] }}">{{ $r['value'] }}</a></td></tr>
                        @endforeach
                    </table>
                </div>
            @endif
            @if($waiting->isNotEmpty())
                <div class="db-card">
                    <div class="db-t">Waiting on someone</div>
                    <table>
                        @foreach($waiting as $r)
                            <tr><td>{{ $r['label'] }}</td><td class="num"><a href="{{ $r['url'] }}">{{ number_format($r['value']) }}</a></td></tr>
                        @endforeach
                    </table>
                </div>
            @endif
            @if($activity)
                <div class="db-card">
                    <div class="db-t">Latest activity</div>
                    @forelse($activity as $a)
                        <div class="db-feed">
                            @php($at = $a['at']->copy()->setTimezone($now->timezone))
                            <time datetime="{{ $at->toIso8601String() }}" title="{{ $at->format('j M Y H:i') }}">{{ $at->isSameDay($now) ? $at->format('H:i') : $at->format('j M') }}</time>
                            <span><b>{{ $a['who'] }}</b> · {{ $a['what'] }}</span>
                        </div>
                    @empty
                        <div class="db-sub">Nothing recorded yet.</div>
                    @endforelse
                    <div class="pt-2"><a href="{{ route('admin.history.index') }}">All history →</a></div>
                </div>
            @endif
        </div>
    @endif
    <div id="dbTip" hidden></div>
</div>

<script>
(function () {
    const money = @json($money['days'] ?? null), visits = @json($traffic['days'] ?? null), cur = @json($cur);
    const tip = document.getElementById('dbTip');
    const esc = s => String(s).replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
    const amount = n => cur + Math.round(n).toLocaleString('en-US');
    const short = n => n >= 1000 ? (Math.round(n / 100) / 10) + 'k' : Math.round(n);
    const nice = m => { if (!m) return 4; const s = Math.pow(10, Math.floor(Math.log10(m))); return Math.ceil(m / s * 2) / 2 * s; };
    const axis = (W, H, L, B, max, fmt) => [0, .5, 1].map(f => {
        const y = H - B - f * (H - B - 10);
        return `<line x1="${L}" x2="${W}" y1="${y}" y2="${y}" stroke="#e6e8ec"/><text x="${L - 6}" y="${y + 3}" text-anchor="end">${fmt(max * f)}</text>`;
    }).join('');
    function hover(svg, html) {
        svg.querySelectorAll('[data-i]').forEach(r => {
            r.addEventListener('mousemove', e => {
                tip.innerHTML = html(+r.dataset.i);
                tip.hidden = false;
                tip.style.left = Math.min(e.clientX + 14, innerWidth - 190) + 'px';
                tip.style.top = (e.clientY - 20) + 'px';
            });
            r.addEventListener('mouseleave', () => tip.hidden = true);
        });
    }
    const collect = document.getElementById('dbCollect');
    if (collect && money) {
        const W = 640, H = 210, L = 44, B = 20, keys = ['sheet', 'web', 'lead'];
        const total = d => d.sheet + d.web + d.lead;
        const max = nice(Math.max(...money.map(total))), slot = (W - L) / money.length, bw = Math.min(28, slot * .68), sc = (H - B - 10) / max;
        let h = axis(W, H, L, B, max, v => cur + short(v));
        money.forEach((d, i) => {
            let y = H - B;
            const x = L + i * slot + (slot - bw) / 2;
            const parts = keys.map((k, j) => [k, j]).filter(p => d[p[0]] > 0);
            parts.forEach((p, j) => {
                const hh = d[p[0]] * sc;
                y -= hh;
                const gap = j ? 2 : 0, vis = Math.max(1, hh - gap), r = j === parts.length - 1 ? Math.min(4, vis, bw / 2) : 0;
                h += `<path d="M${x},${y + vis}V${y + r}q0,-${r} ${r},-${r}h${bw - 2 * r}q${r},0 ${r},${r}V${y + vis}Z" fill="var(--s${p[1] + 1})"/>`;
            });
            if (money.length <= 10 || i % Math.ceil(money.length / 8) === 0) h += `<text x="${x + bw / 2}" y="${H - 5}" text-anchor="middle">${esc(d.label)}</text>`;
            h += `<rect data-i="${i}" x="${L + i * slot}" y="0" width="${slot}" height="${H - B}" fill="transparent"/>`;
        });
        collect.innerHTML = h;
        hover(collect, i => {
            const d = money[i];
            return `<b>${esc(d.label)}</b><div><span>Client Sheet</span><b>${amount(d.sheet)}</b></div><div><span>Website</span><b>${amount(d.web)}</b></div><div><span>Leads</span><b>${amount(d.lead)}</b></div><div style="border-top:1px solid #e6e8ec"><span>Total</span><b>${amount(total(d))}</b></div>`;
        });
    }
    const line = document.getElementById('dbVisits');
    if (line && visits) {
        const W = 440, H = 170, L = 34, B = 20;
        const max = nice(Math.max(...visits.map(d => d.visitors))), step = (W - L - 8) / Math.max(1, visits.length - 1);
        const pt = (d, i) => [L + 4 + i * step, H - B - d.visitors / max * (H - B - 10)];
        let h = axis(W, H, L, B, max, v => short(v)) + `<polyline fill="none" stroke="var(--s2)" stroke-width="2" stroke-linejoin="round" points="${visits.map((d, i) => pt(d, i).join(',')).join(' ')}"/>`;
        visits.forEach((d, i) => {
            const [x, y] = pt(d, i);
            if (i % Math.ceil(visits.length / 6) === 0) h += `<text x="${x}" y="${H - 5}" text-anchor="middle">${esc(d.label)}</text>`;
            if (visits.length <= 16) h += `<circle cx="${x}" cy="${y}" r="4" fill="var(--s2)" stroke="#fff" stroke-width="2"/>`;
            h += `<rect data-i="${i}" x="${x - step / 2}" y="0" width="${step}" height="${H - B}" fill="transparent"/>`;
        });
        line.innerHTML = h;
        hover(line, i => `<b>${esc(visits[i].label)}</b><div><span>Visitors</span><b>${visits[i].visitors}</b></div>`);
    }
})();
</script>
@endsection
