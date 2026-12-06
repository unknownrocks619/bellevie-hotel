{{-- Usage forecast: run rate from the last 28 days, days of stock left, projected spend. --}}
@php
    $c = $data['counts'];
    $status = [
        'out' => ['critical', 'bi-x-octagon-fill', 'Out of stock'],
        'critical' => ['serious', 'bi-exclamation-octagon-fill', 'Under a week'],
        'low' => ['warning', 'bi-exclamation-triangle-fill', 'Low'],
        'ok' => ['good', 'bi-check-circle-fill', 'OK'],
        'idle' => ['idle', 'bi-dash-circle', 'Not used'],
    ];
@endphp
<div class="iv-kpis">
    <div class="iv-kpi"><span class="iv-kpi-i red" aria-hidden="true"><i class="bi bi-x-octagon"></i></span><div class="l">Out of stock</div><div class="v">{{ $c['out'] ?? 0 }}</div><div class="h">still being used</div></div>
    <div class="iv-kpi"><span class="iv-kpi-i red" aria-hidden="true"><i class="bi bi-alarm"></i></span><div class="l">Run out within a week</div><div class="v">{{ $c['critical'] ?? 0 }}</div></div>
    <div class="iv-kpi"><span class="iv-kpi-i " aria-hidden="true"><i class="bi bi-battery-half"></i></span><div class="l">Low</div><div class="v">{{ $c['low'] ?? 0 }}</div><div class="h">under 2 weeks or at reorder level</div></div>
    <div class="iv-kpi"><span class="iv-kpi-i blue" aria-hidden="true"><i class="bi bi-calendar3"></i></span><div class="l">Next 30 days</div><div class="v">{{ $cur }}{{ number_format($data['next30'], 2) }}</div><div class="h">expected usage at average cost</div></div>
</div>
@if($isPoint)<p class="muted">{{ $location->name }} uses up what it receives, so "In stock" is the stores' stock that feeds it.</p>@endif
<div class="row g-3">
    <div class="col-lg-7">@include('admin.inventory.reports._chart', ['chart' => $data['charts']['monthly'], 'title' => 'Usage value', 'sub' => 'this month and next projected', 'emptyText' => 'No stock has been used yet.'])</div>
    <div class="col-lg-5">@include('admin.inventory.reports._chart', ['chart' => $data['charts']['cover'], 'title' => 'Runs out soonest', 'sub' => 'days of stock left', 'emptyText' => 'Nothing is being used yet.'])</div>
</div>
<div class="iv-card iv-scroll"><table class="iv-t">
    <thead><tr><th>Item</th><th class="n">Used, 28 days</th><th class="n">Per day</th><th class="n">Trend</th><th class="n">In stock</th><th class="n">On order</th><th class="n">Days left</th><th>Runs out</th><th class="n">Next 30 days</th><th>Status</th></tr></thead>
    <tbody>
    @forelse($data['rows'] as $r)
        @php [$tone, $icon, $label] = $status[$r['status']]; $it = $r['item']; @endphp
        <tr>
            <td style="font-weight:600">{{ $it->name }}<div class="muted">{{ $it->category?->name }}</div></td>
            <td class="n">{{ $it->formatQty($r['used']) }}</td>
            <td class="n">{{ $it->formatQty($r['per_day']) }}</td>
            <td class="n">@if($r['trend_pct'] === null)<span class="muted">—</span>@else{{ $r['trend_pct'] > 0 ? '▲' : ($r['trend_pct'] < 0 ? '▼' : '') }} {{ abs($r['trend_pct']) }}%@endif</td>
            <td class="n">{{ $it->formatQty($r['on_hand']) }}</td>
            <td class="n">{{ $r['on_order'] > 0 ? $it->formatQty($r['on_order']) : '—' }}</td>
            <td class="n">{{ $r['days_cover'] ?? '—' }}</td>
            <td>{{ $r['runs_out']?->format('j M') ?? '—' }}</td>
            <td class="n">{{ $it->formatQty($r['next_30']) }}<div class="muted">{{ $cur }}{{ number_format($r['next_30_value'], 2) }}</div></td>
            <td><span class="iv-status iv-status-{{ $tone }}"><i class="bi {{ $icon }}" aria-hidden="true"></i>{{ $label }}</span></td>
        </tr>
    @empty
        <tr><td colspan="10" class="iv-empty">No stock or usage yet.</td></tr>
    @endforelse
    </tbody>
</table></div>
<p class="muted">Usage = stock issued to the kitchen, banquet and housekeeping, plus what the bar, minibar and stores sell, waste, give away or find missing at counts. Transfers between stores and the bar don't count. Days left = stock in stores, bar and minibar ÷ average daily usage over the last 28 days.</p>
