{{-- Supplier insight cards; each one only when the user has its permission (SupplierInsights::SECTIONS). --}}
@php
    $c = $insightCurrency;
    $fx = fn ($n) => $c . ' ' . number_format((float) $n, 2);
    $foreign = $c !== $home;
    $pct = fn ($n) => $n === null ? '—' : rtrim(rtrim(number_format($n, 1), '0'), '.') . '%';
@endphp
<aside class="iv-insights" aria-label="Supplier insights">
    @if($insight['spend'])
        @php $s = $insight['spend']; @endphp
        <div class="iv-card" data-insight="spend">
            <div class="iv-card-h">Spend <span class="iv-card-sub">in {{ $c }}{{ $foreign ? ', with ' . $home . ' at the rate on each bill' : '' }}</span></div>
            <div class="iv-stats">
                <div><div class="l">This month</div><div class="v">{{ $fx($s['month']) }}</div>@if($foreign)<div class="h">{{ $cur }}{{ number_format($s['month_home'], 2) }}</div>@endif</div>
                <div><div class="l">Last 12 months</div><div class="v">{{ $fx($s['year']) }}</div>@if($foreign)<div class="h">{{ $cur }}{{ number_format($s['year_home'], 2) }}</div>@endif</div>
                <div><div class="l">Open orders</div><div class="v">{{ $s['open_orders'] }}</div><div class="h">{{ $s['open_orders'] ? $fx($s['open_value']) . ' still to come' : 'nothing on order' }}</div></div>
            </div>
        </div>
        @include('admin.inventory.reports._chart', ['chart' => $s['chart'], 'title' => 'Bought per month', 'sub' => $home . ', last 12 months', 'emptyText' => 'Nothing bought from this supplier in the last 12 months.'])
    @endif

    @if($insight['delivery'])
        @php $d = $insight['delivery']; @endphp
        <div class="iv-card mb-3" data-insight="delivery">
            <div class="iv-card-h">Delivery <span class="iv-card-sub">{{ $d['orders'] }} {{ Str::plural('order', $d['orders']) }} in the last 12 months</span></div>
            @if(!$d['received_orders'])
                <div class="iv-empty">No deliveries received yet.</div>
            @else
                <div class="iv-stats iv-stats-4">
                    <div><div class="l">Lead time</div><div class="v">{{ $d['lead_days'] }} {{ Str::plural('day', (int) ceil($d['lead_days'])) }}</div><div class="h">order to first delivery</div></div>
                    <div><div class="l">On time</div><div class="v">{{ $pct($d['on_time_pct']) }}</div><div class="h">by the expected date</div></div>
                    <div><div class="l">Fill rate</div><div class="v">{{ $pct($d['fill_pct']) }}</div><div class="h">of what was ordered arrived</div></div>
                    <div><div class="l">Rejected</div><div class="v">{{ $pct($d['rejected_pct']) }}</div><div class="h">refused at the door</div></div>
                </div>
            @endif
        </div>
    @endif

    @if($insight['prices'] !== null)
        <div class="iv-card mb-3" data-insight="prices">
            <div class="iv-card-h">Price changes <span class="iv-card-sub">items bought most, per purchase unit in {{ $c }}</span></div>
            <table class="iv-t"><thead><tr><th>Item</th><th class="n">Last price</th><th class="n">Change</th></tr></thead><tbody>
            @forelse($insight['prices'] as $p)
                <tr><td style="font-weight:600">{{ $p['item']->name }}<div class="muted">per {{ $p['unit'] }} · {{ $p['last_date']->format('j M Y') }}</div></td>
                    <td class="n">{{ number_format($p['last'], 2) }}@if($p['previous'] !== null)<div class="muted">was {{ number_format($p['previous'], 2) }}</div>@endif</td>
                    <td class="n">@if($p['change_pct'] === null)<span class="muted">—</span>@elseif($p['change_pct'] == 0)<span class="muted">same</span>@else
                        <span class="{{ $p['change_pct'] > 0 ? 'iv-neg' : 'iv-pos' }}"><i class="bi {{ $p['change_pct'] > 0 ? 'bi-arrow-up-right' : 'bi-arrow-down-right' }}" aria-hidden="true"></i> {{ $p['change_pct'] > 0 ? 'up' : 'down' }} {{ $pct(abs($p['change_pct'])) }}</span>@endif</td></tr>
            @empty
                <tr><td colspan="3" class="iv-empty">No purchases yet.</td></tr>
            @endforelse
            </tbody></table>
        </div>
    @endif

    @if($insight['orders'] !== null)
        <div class="iv-card mb-3" data-insight="orders">
            <div class="iv-card-h">Recent orders
                @canroute('admin.inventory.purchase-orders.index')<a class="iv-card-sub" href="{{ route('admin.inventory.purchase-orders.index', ['supplier' => $supplier->id]) }}">All orders</a>@endcanroute</div>
            <table class="iv-t"><tbody>
            @forelse($insight['orders'] as $po)
                <tr><td><a href="{{ route('admin.inventory.purchase-orders.show', $po) }}" style="font-weight:600">{{ $po->number }}</a><div class="muted">{{ $po->order_date?->format('j M Y') }}</div></td>
                    <td>@include('admin.inventory._status', ['label' => $po->status_label, 'style' => $po->status_style])</td>
                    <td class="n">{{ ($po->currency ?: $c) }} {{ number_format($po->total, 2) }}</td></tr>
            @empty
                <tr><td class="iv-empty">No purchase orders yet.</td></tr>
            @endforelse
            </tbody></table>
        </div>
    @endif
</aside>
