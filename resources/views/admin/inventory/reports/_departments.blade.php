{{-- Departments: per department, ordered for it, received from those orders, issued from the stores, used, pending, in stock. --}}
@php
    $typeLabel = fn ($t) => App\Models\InvLocation::TYPES[$t] ?? ucfirst((string) $t);
    $deptUrl = fn ($id) => route('admin.inventory.reports.index', ['report' => 'departments', 'month' => $m, 'location' => $id]);
@endphp
@if(!$location)
    @php $t = $data['totals']; @endphp
    <div class="iv-kpis">
        <div class="iv-kpi"><span class="iv-kpi-i navy" aria-hidden="true"><i class="bi bi-cart3"></i></span><div class="l">Ordered</div><div class="v">{{ $cur }}{{ $money($t['ordered']) }}</div><div class="h">on orders dated {{ $start->format('F') }}, before VAT</div></div>
        <div class="iv-kpi"><span class="iv-kpi-i green" aria-hidden="true"><i class="bi bi-box-seam"></i></span><div class="l">Received from orders</div><div class="v">{{ $cur }}{{ $money($t['from_orders']) }}</div><div class="h">at the price paid</div></div>
        <div class="iv-kpi"><span class="iv-kpi-i " aria-hidden="true"><i class="bi bi-fire"></i></span><div class="l">Used</div><div class="v">{{ $cur }}{{ $money($t['used']) }}</div><div class="h">at average cost · {{ $cur }}{{ $money($t['wasted']) }} damaged / wasted</div></div>
        <div class="iv-kpi"><span class="iv-kpi-i blue" aria-hidden="true"><i class="bi bi-hourglass-split"></i></span><div class="l">Still to arrive</div><div class="v">{{ $cur }}{{ $money($t['pending']) }}</div><div class="h">on open orders, today</div></div>
    </div>
    @if(!empty($data['charts']['used']))
        @include('admin.inventory.reports._chart', ['chart' => $data['charts']['used'], 'title' => 'Used by department', 'sub' => $start->format('F Y') . ', at average cost'])
    @endif
    <div class="iv-card iv-scroll"><table class="iv-t">
        <thead><tr><th>Department</th><th class="n">Ordered</th><th class="n">Received from orders</th><th class="n">Issued from stores</th><th class="n">Used</th><th class="n">Damaged / wasted</th><th class="n">Pending on orders</th><th class="n">In stock now</th></tr></thead>
        <tbody>
        @forelse($data['rows'] as $r)
            <tr>
                <td><a href="{{ $deptUrl($r['location']->id) }}" style="font-weight:600">{{ $r['name'] }}</a><div class="muted">{{ $typeLabel($r['type']) }}</div></td>
                <td class="n">{{ $r['ordered'] ? $money($r['ordered']) : '—' }}</td>
                <td class="n">{{ $r['from_orders'] ? $money($r['from_orders']) : '—' }}</td>
                <td class="n">{{ $r['issued'] ? $money($r['issued']) : '—' }}</td>
                <td class="n" style="font-weight:600">{{ $r['used'] ? $money($r['used']) : '—' }}</td>
                <td class="n {{ $r['wasted'] > 0 ? 'iv-neg' : '' }}">{{ $r['wasted'] ? $money($r['wasted']) : '—' }}</td>
                <td class="n">{{ $r['pending'] ? $money($r['pending']) : '—' }}</td>
                <td class="n">{{ $r['on_hand'] ? $money($r['on_hand']) : '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="iv-empty">No departments set up yet.</td></tr>
        @endforelse
        </tbody>
        @if(count($data['rows']))<tfoot><tr><td>Total</td>@foreach(['ordered', 'from_orders', 'issued', 'used', 'wasted', 'pending', 'on_hand'] as $k)<td class="n">{{ $money($t[$k]) }}</td>@endforeach</tr></tfoot>@endif
    </table></div>
    <p class="muted">Pick a department (click its name, or use the location picker) to see its items and orders.
        "For a department" = order lines with that department, or with none and delivered there. Ordered and received are at the price paid;
        issued, used, damaged and stock at average cost. Elsewhere than a kitchen, banquet or housekeeping, stock is used when sold, given away or found missing.
        A kitchen, banquet or housekeeping uses what it receives, so what it damaged or wasted is part of its Used figure too.</p>
@else
    @php $r = $data['row']; @endphp
    @if($r)
    <div class="iv-kpis">
        <div class="iv-kpi"><span class="iv-kpi-i navy" aria-hidden="true"><i class="bi bi-cart3"></i></span><div class="l">Ordered for {{ $location->name }}</div><div class="v">{{ $cur }}{{ $money($r['ordered']) }}</div><div class="h">{{ $start->format('F') }}, before VAT</div></div>
        <div class="iv-kpi"><span class="iv-kpi-i green" aria-hidden="true"><i class="bi bi-box-seam"></i></span><div class="l">Received from orders</div><div class="v">{{ $cur }}{{ $money($r['from_orders']) }}</div><div class="h">+ {{ $cur }}{{ $money($r['issued']) }} issued from stores</div></div>
        <div class="iv-kpi"><span class="iv-kpi-i " aria-hidden="true"><i class="bi bi-fire"></i></span><div class="l">Used</div><div class="v">{{ $cur }}{{ $money($r['used']) }}</div><div class="h">at average cost · {{ $cur }}{{ $money($r['wasted']) }} damaged / wasted</div></div>
        <div class="iv-kpi"><span class="iv-kpi-i blue" aria-hidden="true"><i class="bi bi-hourglass-split"></i></span><div class="l">Still to arrive</div><div class="v">{{ $cur }}{{ $money($r['pending']) }}</div><div class="h">in stock now {{ $cur }}{{ $money($r['on_hand']) }}</div></div>
    </div>
    @endif
    <div class="iv-card iv-scroll"><div class="iv-card-h">Items <span class="muted">{{ $start->format('F Y') }}</span></div><table class="iv-t">
        <thead><tr><th>Item</th><th class="n">Ordered</th><th class="n">Received from orders</th><th class="n">Issued from stores</th><th class="n">Used</th><th class="n">Damaged / wasted</th><th class="n">Pending on orders</th><th class="n">In stock now</th></tr></thead>
        <tbody>
        @forelse($data['items'] as $row)
            @php $it = $row['item']; $f = fn ($q) => $q ? $it->formatQty($q) : '—'; @endphp
            <tr>
                <td style="font-weight:600">{{ $it->name }}<div class="muted">{{ $it->category?->name }}</div></td>
                <td class="n">{{ $f($row['ordered']) }}</td>
                <td class="n">{{ $f($row['from_orders']) }}</td>
                <td class="n">{{ $f($row['issued']) }}</td>
                <td class="n" style="font-weight:600">{{ $f($row['used']) }}@if($row['used_value'])<div class="muted">{{ $cur }}{{ $money($row['used_value']) }}</div>@endif</td>
                <td class="n {{ $row['wasted'] > 0 ? 'iv-neg' : '' }}">{{ $f($row['wasted']) }}@if($row['wasted_value'])<div class="muted">{{ $cur }}{{ $money($row['wasted_value']) }}</div>@endif</td>
                <td class="n">{{ $f($row['pending']) }}</td>
                <td class="n">{{ $f($row['on_hand']) }}@if($row['on_hand_value'])<div class="muted">{{ $cur }}{{ $money($row['on_hand_value']) }}</div>@endif</td>
            </tr>
        @empty
            <tr><td colspan="8" class="iv-empty">Nothing ordered, received or used at {{ $location->name }} in {{ $start->format('F Y') }}.</td></tr>
        @endforelse
        </tbody>
    </table></div>

    <div class="iv-card iv-scroll"><div class="iv-card-h">Orders for {{ $location->name }} <span class="muted">dated {{ $start->format('F') }}, or still open</span></div><table class="iv-t">
        <thead><tr><th>Order</th><th>Supplier</th><th>Item</th><th class="n">Ordered</th><th class="n">Received</th><th class="n">Rejected</th><th class="n">Pending</th><th class="n">Value</th><th>Status</th></tr></thead>
        <tbody>
        @forelse($data['orders'] as $o)
            @php $it = $o['item']; $po = $o['po']; @endphp
            <tr>
                <td><a href="{{ route('admin.inventory.purchase-orders.show', $po) }}" style="font-weight:600">{{ $po->number }}</a><div class="muted">{{ $po->order_date?->format('j M Y') }}</div></td>
                <td>{{ $po->supplier?->name }}</td>
                <td>{{ $it->name }}</td>
                <td class="n">{{ $it->formatQty($o['ordered']) }}</td>
                <td class="n">{{ $o['received'] ? $it->formatQty($o['received']) : '—' }}</td>
                <td class="n {{ $o['rejected'] ? 'iv-neg' : '' }}">{{ $o['rejected'] ? $it->formatQty($o['rejected']) : '—' }}</td>
                <td class="n" style="font-weight:600">{{ $o['pending'] ? $it->formatQty($o['pending']) : '—' }}</td>
                <td class="n">{{ $cur }}{{ $money($o['value']) }}</td>
                <td>@include('admin.inventory._status', ['label' => $po->status_label, 'style' => $po->status_style])</td>
            </tr>
        @empty
            <tr><td colspan="9" class="iv-empty">No orders for {{ $location->name }}.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <p class="muted">Ordered and received are at the price paid (before {{ $tax }}); used, damaged and stock at average cost.
        @if($isPoint){{ $location->name }} uses up what it receives, so what arrives counts as used, and what it damaged or wasted is part of Used too.@else Used at {{ $location->name }} = sold, given away or found missing there; damaged and wasted stock has its own column.@endif
        <a href="{{ route('admin.inventory.reports.index', ['report' => 'departments', 'month' => $m]) }}">All departments</a></p>
@endif
