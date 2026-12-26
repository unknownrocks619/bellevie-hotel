{{-- Charts and breakdowns of the Daily Sheet report, shown only when "Display insights" is ticked. Every figure comes from
     DailySheetReport::insights() and covers all the listed stays, not only the page of the list on screen. --}}
@php
    $k = $insights['kpi'];
    $series = $insights['series'];
    $per = $series['unit'];
    // Billed is cut to the dates, the money paid and owed is not: the cards say so, or Due can look bigger than Billed by mistake.
    $whole = in_array($f['basis'], ['', 'stayed'], true) ? 'whole stays, not only these dates' : 'on these stays, to today';
    $cards = [
        ['Billed', 'bi-receipt', $money($k['billed']), $k['stays'] . ' ' . Str::plural('stay', $k['stays']) . ' · ' . $k['guests'] . ' ' . Str::plural('guest', $k['guests'])],
        ['Paid', 'bi-cash-coin', $money($k['paid']), $whole],
        ['Still due', 'bi-exclamation-circle', $money($k['due']), $k['credit'] > 0.004 ? $whole . ' · ' . $money($k['credit']) . ' held in credit' : $whole],
        ['Days billed', 'bi-moon', number_format($k['days']), $k['length'] !== null ? $k['length'] . ' a stay on average' : null],
        ['Average daily rate', 'bi-tag', $k['rate'] !== null ? $money($k['rate']) : '—', 'room charge ÷ days billed'],
    ];
    if ($k['occupancy'] !== null) {
        $cards[] = ['Occupancy', 'bi-door-open', $k['occupancy'] . '%', 'of all room-days, by these guests'];
    }
    // [title, what it counts, rows, how a value is written]
    $breakdowns = [
        ['What was billed', 'Room and extras', $insights['mix'], $money],
        ['Who it was billed to', 'Companies and individual guests', $insights['companies'], $money],
        ['Money received', 'Between the two dates, by method', $insights['methods'], $money],
        ['Billed by building', null, $insights['buildings'], $money],
        ['Still due, by age', 'Days since check-out', $insights['ageing'], $money],
        ['Payment status', 'Stays', $insights['payStatus'], fn ($v) => number_format($v)],
        ['Rooms status', 'Stays', $insights['roomStatus'], fn ($v) => number_format($v)],
    ];
@endphp

<div id="dsr-insights">
    <div class="row g-3 mb-3">
        @foreach($cards as [$label, $icon, $value, $foot])
            <div class="col-6 col-md-4 col-xxl-2">
                <div class="ax-kpi" style="padding-bottom:1rem;">
                    <div class="ax-kpi-l"><i class="bi {{ $icon }}"></i>{{ $label }}</div>
                    <div class="ax-kpi-v">{{ $value }}</div>
                    @if($foot)<div class="ax-kpi-f">{{ $foot }}</div>@endif
                </div>
            </div>
        @endforeach
    </div>

    @if($series['labels'])
        <div class="row g-3">
            <div class="col-xl-7">
                <div class="ax-card h-100">
                    <div class="ax-card-head">
                        <div><div class="ax-card-title">Billed per {{ $per }}</div><div class="ax-card-sub">Room charge and extras, on the day each was charged</div></div>
                        <div class="ax-legend"><span><i style="background:#257de0"></i>Room</span><span><i style="background:#f47230"></i>Extras</span></div>
                    </div>
                    <div class="ax-card-body"><div class="ax-chart" style="height:250px;"><canvas id="dsrBilled" role="img" aria-label="Billed per {{ $per }}; the figures are in the table below the charts"></canvas></div></div>
                </div>
            </div>
            <div class="col-xl-5">
                <div class="ax-card h-100">
                    <div class="ax-card-head"><div><div class="ax-card-title">Rooms occupied</div><div class="ax-card-sub">By the guests in this report{{ $per === 'day' ? '' : ', average day of each ' . $per }}</div></div></div>
                    <div class="ax-card-body"><div class="ax-chart" style="height:250px;"><canvas id="dsrRooms" role="img" aria-label="Rooms occupied per {{ $per }}; the figures are in the table below the charts"></canvas></div></div>
                </div>
            </div>
        </div>
        <details class="ax-card mt-3">
            <summary class="px-3 py-2" style="font-size:.84rem;font-weight:600;cursor:pointer;">Show these two charts as a table</summary>
            <div class="table-responsive" style="max-height:320px;">
                <table class="ax-table">
                    <thead><tr><th>{{ ucfirst($per) }}</th><th class="text-end">Room</th><th class="text-end">Extras</th><th class="text-end">Rooms occupied</th></tr></thead>
                    <tbody>
                        @foreach($series['labels'] as $i => $label)
                            <tr><td>{{ $label }}</td><td class="text-end">{{ $money($series['room'][$i]) }}</td><td class="text-end">{{ $money($series['extras'][$i]) }}</td><td class="text-end">{{ $series['rooms'][$i] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif

    <div class="row g-3 mb-1 mt-0">
        @foreach($breakdowns as [$title, $sub, $list, $format])
            @continue(!$list)
            @php $max = max(array_map(fn ($r) => abs($r['value']), $list)) ?: 1; $total = array_sum(array_column($list, 'value')); @endphp
            <div class="col-md-6 col-xxl-4">
                <div class="ax-card h-100">
                    <div class="ax-card-head"><div><div class="ax-card-title">{{ $title }}</div>@if($sub)<div class="ax-card-sub">{{ $sub }}</div>@endif</div></div>
                    <div class="ax-card-body">
                        <ul class="ax-bars">
                            @foreach($list as $r)
                                <li>
                                    <div class="row1"><span class="lbl">{{ $r['label'] }}</span><span class="val">{{ $format($r['value']) }}@if($total > 0)<small>{{ round($r['value'] / $total * 100) }}%</small>@endif</span></div>
                                    <div class="track"><div class="fill" style="width:{{ max(1, round(abs($r['value']) / $max * 100)) }}%;background:{{ $r['color'] ?? '#257de0' }};"></div></div>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <div class="mb-3"></div>
</div>

@push('page_script')
<script>
(function () {
    const s = @json($series), cur = @json($currency);
    if (!window.Chart || !window.AX) return;
    const money = v => cur + AX.nf.format(v);
    const billed = document.getElementById('dsrBilled');
    if (billed) new Chart(billed, {
        type: 'bar',
        data: { labels: s.labels, datasets: [
            { label: 'Room', data: s.room, backgroundColor: '#257de0', borderColor: '#fff', borderWidth: { top: 2 }, maxBarThickness: 24 },
            { label: 'Extras', data: s.extras, backgroundColor: '#f47230', maxBarThickness: 24 },
        ] },
        options: {
            interaction: { mode: 'index', intersect: false },
            plugins: { tooltip: { callbacks: { label: c => ' ' + c.dataset.label + ': ' + money(c.parsed.y), footer: items => 'Total: ' + money(Math.round(items.reduce((a, c) => a + c.parsed.y, 0) * 100) / 100) } } },
            scales: AX.axes({ money: cur, x: { stacked: true }, y: { stacked: true } }),
        },
    });
    const rooms = document.getElementById('dsrRooms');
    if (rooms) new Chart(rooms, {
        type: 'line',
        data: { labels: s.labels, datasets: [{ label: 'Rooms occupied', data: s.rooms, borderColor: '#257de0', fill: true, backgroundColor: ctx => AX.fade(ctx, '#257de0'), tension: .25, pointRadius: s.labels.length === 1 ? 4 : 0 }] },
        options: { interaction: { mode: 'index', intersect: false }, scales: AX.axes() },
    });
})();
</script>
@endpush
