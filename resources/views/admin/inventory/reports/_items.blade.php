{{-- Item report: stock now and what one unit of each item costs, for pricing dishes and drinks. --}}
@php
    // under 1, keep enough decimals to mean something (0.125), never fewer than two
    $cost = fn ($n) => $n === null ? '—' : ($n >= 1 ? number_format($n, 2) : preg_replace('/(\.\d\d\d*?)0+$/', '$1', number_format($n, 4)));
@endphp
<form method="GET" action="{{ route('admin.inventory.reports.index') }}" class="iv-filters">
    <input type="hidden" name="report" value="item_costs">
    <input class="iv-in" style="width:220px" type="search" name="q" value="{{ $data['filters']['q'] }}" placeholder="Item or SKU" aria-label="Item or SKU">
    <select class="iv-in" name="category" aria-label="Category" data-autosubmit>
        <option value="">All categories</option>
        @foreach($data['categories'] as $id => $name)<option value="{{ $id }}" @selected($data['filters']['category'] === $id)>{{ $name }}</option>@endforeach
    </select>
    <select class="iv-in" name="location" aria-label="Location" data-autosubmit>
        <option value="">{{ $limited ? 'All your departments' : 'All locations' }}</option>
        @foreach($locations as $l)<option value="{{ $l->id }}" @selected($location?->id === $l->id)>{{ $l->name }}</option>@endforeach
    </select>
    <button class="iv-btn">Show</button>
</form>

<div class="iv-card iv-scroll"><table class="iv-t">
    <thead><tr><th>Item</th><th class="n">In stock</th><th>Unit</th><th class="n">Last purchase cost ({{ $cur }})</th><th class="n">Average cost ({{ $cur }})</th><th class="n">Last vs average</th><th>Bought as</th></tr></thead>
    <tbody>
    @forelse($data['rows'] as $r)
        <tr>
            <td>@canroute('admin.inventory.items.show')<a href="{{ route('admin.inventory.items.show', $r['item']) }}" style="font-weight:600">{{ $r['item']->name }}</a>@else<span style="font-weight:600">{{ $r['item']->name }}</span>@endcanroute
                <div class="muted">{{ $r['item']->sku }}{{ $r['item']->category ? ' · ' . $r['item']->category->name : '' }}</div></td>
            <td class="n">{{ $r['item']->formatQty($r['stock']) }}</td>
            <td style="white-space:nowrap">{{ $r['unit'] }}</td>
            <td class="n" style="font-weight:600">{{ $cost($r['last']) }}<div class="muted" style="font-weight:400">@if($r['last_date']){{ $r['last_date']->format('j M Y') }}@if($r['supplier'])<br>{{ $r['supplier'] }}@endif @else Not bought yet @endif</div></td>
            <td class="n" style="font-weight:600">{{ $cost($r['avg']) }}@foreach($r['pegs'] as $ml => $v)<div class="muted" style="font-weight:400;white-space:nowrap">{{ $ml }} ml {{ $cost($v) }}</div>@endforeach</td>
            <td class="n {{ $r['change'] === null ? '' : ($r['change'] > 0.5 ? 'iv-neg' : ($r['change'] < -0.5 ? 'iv-pos' : '')) }}">{{ $r['change'] === null ? '—' : ($r['change'] > 0 ? '+' : '') . $r['change'] . '%' }}</td>
            <td>{{ $r['bought_as'] ?? '—' }}@if($r['bought_as'] && abs($r['size'] - 1) > 0.0001)<div class="muted">{{ App\Models\InvItem::num($r['size']) }} {{ $r['unit'] }}{{ $r['bought_price'] === null ? '' : ' · ' . $cost($r['bought_price']) }}</div>@endif</td>
        </tr>
    @empty
        <tr><td colspan="7" class="iv-empty">No items match.</td></tr>
    @endforelse
    </tbody>
    @if($data['rows']->isNotEmpty())<tfoot><tr><td colspan="7">{{ $data['rows']->count() }} items</td></tr></tfoot>@endif
</table></div>
<p class="muted">Costs are for one of the unit shown, after discount and {{ $data['vat'] ? 'with' : 'without' }} VAT, as bought: allow for trimming and cooking loss. <b>Last purchase cost</b> is the newest delivery or direct purchase; <b>average cost</b> is what the stock on the shelves is valued at. Both are for the whole hotel: choosing a location changes only the quantity.</p>
