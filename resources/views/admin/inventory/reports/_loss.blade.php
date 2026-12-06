{{-- Loss watch: warning signs of stock going missing. --}}
@php
    $levels = ['high' => ['critical', 'bi-exclamation-octagon-fill', 'High'], 'medium' => ['warning', 'bi-exclamation-triangle-fill', 'Medium']];
@endphp
<div class="iv-caution"><i class="bi bi-info-circle" aria-hidden="true"></i>
    <div>These are signals to check, not proof. A miscount, a missing issue slip or a broken case look the same in the numbers. Recount the item and check its entries before you talk to anyone.</div></div>
<div class="iv-kpis">
    <div class="iv-kpi"><span class="iv-kpi-i red" aria-hidden="true"><i class="bi bi-flag"></i></span><div class="l">Items flagged</div><div class="v">{{ $data['flagged']->count() }}</div><div class="h">{{ $data['high'] }} with a high signal</div></div>
    <div class="iv-kpi"><span class="iv-kpi-i red" aria-hidden="true"><i class="bi bi-question-octagon"></i></span><div class="l">Found missing at counts</div><div class="v">{{ $cur }}{{ number_format($data['missing'], 2) }}</div><div class="h">{{ $start->format('j M') }} – {{ $data['to']->format('j M') }}</div></div>
    <div class="iv-kpi"><span class="iv-kpi-i red" aria-hidden="true"><i class="bi bi-trash3"></i></span><div class="l">Wastage and giveaways</div><div class="v">{{ $cur }}{{ number_format($data['writeoffs'], 2) }}</div></div>
</div>
@include('admin.inventory.reports._chart', ['chart' => $data['charts']['weekly'], 'title' => 'Found missing per week', 'sub' => 'counts and bar sheets, last 12 weeks', 'emptyText' => 'No shortages found at counts in the last 12 weeks.'])
<div class="row g-3">
    <div class="col-lg-8"><div class="iv-card"><div class="iv-card-h">Flagged items</div>
        <div class="iv-scroll"><table class="iv-t"><thead><tr><th>Item</th><th>Why</th><th class="n">Value at risk</th></tr></thead><tbody>
        @forelse($data['flagged'] as $r)
            <tr><td style="font-weight:600">{{ $r['item']->name }}<div class="muted">{{ $r['item']->category?->name }}</div></td>
                <td>@foreach($r['signals'] as $sig)@php [$tone, $icon, $label] = $levels[$sig['level']]; @endphp
                    <div class="iv-signal"><span class="iv-status iv-status-{{ $tone }}"><i class="bi {{ $icon }}" aria-hidden="true"></i>{{ $label }}</span><span>{{ $sig['text'] }}</span></div>@endforeach</td>
                <td class="n">{{ $r['at_risk'] > 0 ? $cur . number_format($r['at_risk'], 2) : '—' }}</td></tr>
        @empty
            <tr><td colspan="3" class="iv-empty">No warning signs in this period.</td></tr>
        @endforelse
        </tbody></table></div></div></div>
    <div class="col-lg-4"><div class="iv-card"><div class="iv-card-h">Wastage and giveaways by person</div>
        <table class="iv-t"><thead><tr><th>Posted by</th><th class="n">Entries</th><th class="n">Value</th></tr></thead><tbody>
        @forelse($data['staff'] as $s)
            <tr><td>{{ $s['user'] }}</td><td class="n">{{ $s['entries'] }}</td><td class="n">{{ number_format($s['value'], 2) }}</td></tr>
        @empty
            <tr><td colspan="3" class="iv-empty">None.</td></tr>
        @endforelse
        </tbody></table></div></div>
</div>
<p class="muted">Signals: stock missing at counts above {{ $cur }}{{ number_format((float) \App\Models\Setting::get('inventory_variance_alert_value', 2000)) }} (high) or half that (medium); short on 3 of the last 5 counts; bar sheets short beyond twice the spillage allowance; wastage and giveaways above {{ \App\Models\Setting::get('inventory_writeoff_alert_pct', 10) }}% of usage; last week's usage over twice the usual. Change the limits in Inventory Setup → Rules.</p>
