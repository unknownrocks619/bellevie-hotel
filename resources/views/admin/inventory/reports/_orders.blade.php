{{-- Every purchase order in a date range, with what has arrived against it. --}}
@php $money = fn ($n) => number_format((float) $n, 2); @endphp
<form method="GET" action="{{ route('admin.inventory.reports.index') }}" class="iv-filters">
    <input type="hidden" name="report" value="orders">
    <input class="iv-in" style="width:200px" type="search" name="q" value="{{ $data['filters']['q'] }}" placeholder="PO or bill number" aria-label="PO or bill number">
    <select class="iv-in" name="supplier" aria-label="Supplier" data-autosubmit>
        <option value="">All suppliers</option>
        @foreach($data['suppliers'] as $id => $name)<option value="{{ $id }}" @selected($data['filters']['supplier'] === $id)>{{ $name }}</option>@endforeach
    </select>
    <select class="iv-in" name="status" aria-label="Status" data-autosubmit>
        <option value="">All statuses</option>
        @foreach(\App\Models\InvPurchaseOrder::STATUSES as $k => $s)<option value="{{ $k }}" @selected($data['filters']['status'] === $k)>{{ $s[0] }}</option>@endforeach
    </select>
    <select class="iv-in" name="location" aria-label="Deliver to" data-autosubmit>
        <option value="">{{ $limited ? 'All your departments' : 'All locations' }}</option>
        @foreach($locations as $l)<option value="{{ $l->id }}" @selected($location?->id === $l->id)>{{ $l->name }}</option>@endforeach
    </select>
    <label class="muted">From <input class="iv-in" type="date" name="from" value="{{ $data['filters']['from'] }}"></label>
    <label class="muted">to <input class="iv-in" type="date" name="to" value="{{ $data['filters']['to'] }}"></label>
    <button class="iv-btn" type="submit">Show</button>
</form>

<div class="iv-card iv-scroll"><table class="iv-t">
    <thead><tr><th>PO</th><th>Ordered on</th><th>Supplier</th><th>Deliver to</th><th>Status</th><th>Bill no.</th><th class="n">Lines</th><th class="n">Total ({{ $cur }})</th><th class="n">Received ({{ $cur }})</th></tr></thead>
    <tbody>
    @forelse($data['rows'] as $r)
        @php $po = $r['po']; @endphp
        <tr><td style="font-weight:600">@canroute('admin.inventory.purchase-orders.show')<a href="{{ route('admin.inventory.purchase-orders.show', $po) }}">{{ $po->number }}</a>@else{{ $po->number }}@endcanroute</td>
            <td>{{ $po->order_date->format('j M Y') }}</td><td>{{ $po->supplier?->name }}</td><td class="muted">{{ $po->location?->name }}</td>
            <td>@include('admin.inventory._status', ['label' => $po->status_label, 'style' => $po->status_style])</td>
            <td class="muted">{{ $r['bills'] ?: '—' }}</td>
            <td class="n">{{ $po->lines_count }}</td>
            <td class="n">{{ $r['total'] === null ? $po->currency . ' ' . $money($po->total) : $money($r['total']) }}</td>
            <td class="n">{{ $r['received'] ? $money($r['received']) : '—' }}</td></tr>
    @empty
        <tr><td colspan="9" class="iv-empty">{{ $data['filters']['q'] !== '' ? 'No order has that PO or bill number.' : 'No purchase orders in this period.' }}</td></tr>
    @endforelse
    </tbody>
    @if($data['rows']->isNotEmpty())<tfoot><tr><td colspan="7">{{ $data['rows']->count() }} {{ Str::plural('order', $data['rows']->count()) }}</td><td class="n">{{ $money($data['ordered']) }}</td><td class="n">{{ $money($data['arrived']) }}</td></tr></tfoot>@endif
</table></div>
<p class="muted">A search by PO or bill number looks at all dates. Totals leave out cancelled orders. Received is the value of goods booked into stock against the order, so it can differ from the order total (tax, part deliveries).</p>
