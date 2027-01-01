{{-- Purchase history, items purchased and price changes (one item's rate history when ?item= is set). --}}
@php
    $rate = fn ($n) => number_format((float) $n, 2);
    $pct = fn ($v) => $v === null ? '—' : ($v > 0 ? '+' : '') . $v . '%';
    $tone = fn ($v) => $v > 0.5 ? 'iv-neg' : ($v < -0.5 ? 'iv-pos' : '');
    $historyUrl = fn ($item) => route('admin.inventory.reports.index', $q(['report' => 'prices', 'item' => $item->id, 'q' => null]));
@endphp
<form method="GET" action="{{ route('admin.inventory.reports.index') }}" class="iv-filters">
    <input type="hidden" name="report" value="{{ $report }}">
    @if($data['item'])<input type="hidden" name="item" value="{{ $data['item']->id }}">
    @else<input class="iv-in" style="width:200px" type="search" name="q" value="{{ $data['filters']['q'] }}" placeholder="Item or SKU" aria-label="Item or SKU">@endif
    <select class="iv-in" name="supplier" aria-label="Supplier" data-autosubmit>
        <option value="">All suppliers</option>
        @foreach($data['suppliers'] as $id => $name)<option value="{{ $id }}" @selected($data['filters']['supplier'] === $id)>{{ $name }}</option>@endforeach
    </select>
    <select class="iv-in" name="location" aria-label="Received at" data-autosubmit>
        <option value="">{{ $limited ? 'All your departments' : 'All locations' }}</option>
        @foreach($locations as $l)<option value="{{ $l->id }}" @selected($location?->id === $l->id)>{{ $l->name }}</option>@endforeach
    </select>
    <label class="muted">From <input class="iv-in" type="date" name="from" value="{{ $data['filters']['from'] }}"></label>
    <label class="muted">to <input class="iv-in" type="date" name="to" value="{{ $data['filters']['to'] }}"></label>
    @if($report === 'prices' && !$data['item'])
        <select class="iv-in" name="show" aria-label="Show" data-autosubmit>
            <option value="">Only prices that moved</option>
            <option value="all" @selected($data['filters']['show'] === 'all')>All items bought</option>
        </select>
    @endif
    <button class="iv-btn" type="submit">Show</button>
</form>

@if($data['item'])
    <p><a href="{{ route('admin.inventory.reports.index', $q(['report' => $report, 'item' => null])) }}"><i class="bi bi-arrow-left"></i> All items</a></p>
    <h2 class="h5">{{ $data['item']->name }} <span class="muted small">price per {{ $data['item']->purchase_unit_name ?: $data['item']->base_unit }}</span></h2>
    @isset($data['charts']['rate'])
        @include('admin.inventory.reports._chart', ['chart' => $data['charts']['rate'], 'title' => 'Price paid', 'sub' => 'each purchase', 'emptyText' => 'Not bought in this period.'])
    @endisset
@endif

@if($report === 'purchased')
    <div class="iv-card iv-scroll"><table class="iv-t">
        <thead><tr><th>Item</th><th class="n">Times bought</th><th class="n">Quantity</th><th class="n">Spent ({{ $cur }})</th><th class="n">Average price</th><th class="n">Last price</th><th>Last bought</th><th>Suppliers</th></tr></thead>
        <tbody>
        @forelse($data['rows'] as $r)
            <tr><td><a href="{{ $historyUrl($r['item']) }}" style="font-weight:600">{{ $r['item']->name }}</a><div class="muted">{{ $r['item']->sku }}</div></td>
                <td class="n">{{ $r['times'] }}</td><td class="n">{{ $r['item']->formatQty($r['qty']) }}</td><td class="n" style="font-weight:600">{{ $rate($r['value']) }}</td>
                <td class="n">{{ $rate($r['avg']) }}<div class="muted">per {{ $r['per'] }}</div></td><td class="n">{{ $rate($r['last']) }}</td>
                <td>{{ $r['last_date']->format('j M Y') }}</td><td class="muted">{{ $r['suppliers'] }}</td></tr>
        @empty
            <tr><td colspan="8" class="iv-empty">Nothing was bought in this period.</td></tr>
        @endforelse
        </tbody>
        @if($data['rows']->isNotEmpty())<tfoot><tr><td>{{ $data['rows']->count() }} items</td><td class="n">{{ $data['rows']->sum('times') }}</td><td></td><td class="n">{{ $rate($data['total']) }}</td><td colspan="4"></td></tr></tfoot>@endif
    </table></div>
@elseif($report === 'prices' && !$data['item'])
    <div class="iv-card iv-scroll"><table class="iv-t">
        <thead><tr><th>Item</th><th class="n">First price</th><th class="n">Latest price</th><th class="n">Change</th><th class="n">Lowest</th><th class="n">Highest</th><th class="n">Times moved</th><th>Last moved</th></tr></thead>
        <tbody>
        @forelse($data['rows'] as $r)
            <tr><td><a href="{{ $historyUrl($r['item']) }}" style="font-weight:600">{{ $r['item']->name }}</a><div class="muted">per {{ $r['per'] }} · bought {{ $r['times'] }}×</div></td>
                <td class="n">{{ $rate($r['first']) }}<div class="muted">{{ $r['first_date']->format('j M') }}</div></td>
                <td class="n" style="font-weight:600">{{ $rate($r['latest']) }}<div class="muted">{{ $r['latest_date']->format('j M') }}</div></td>
                <td class="n {{ $tone($r['change']) }}" style="font-weight:600">{{ $pct($r['change']) }}</td>
                <td class="n">{{ $rate($r['low']) }}</td><td class="n">{{ $rate($r['high']) }}</td><td class="n">{{ $r['moves'] }}</td>
                <td>{{ $r['moved_on']?->format('j M Y') ?? '—' }}</td></tr>
        @empty
            <tr><td colspan="8" class="iv-empty">{{ $data['filters']['show'] === 'all' ? 'Nothing was bought in this period.' : 'No price moved in this period.' }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <p class="muted">Change compares the latest price with the first in the period. Click an item to see every purchase. Prices are in {{ $cur }}, per "bought in" unit.</p>
@else
    <div class="iv-card iv-scroll"><table class="iv-t">
        <thead><tr><th>Date</th><th>Entry</th>@unless($data['item'])<th>Item</th>@endunless<th>Supplier</th><th class="n">Quantity</th><th class="n">Price ({{ $cur }})</th><th class="n">Change</th><th class="n">Amount ({{ $cur }})</th></tr></thead>
        <tbody>
        @forelse($data['rows'] as $r)
            <tr><td>{{ $r['date']->format('j M Y') }}</td>
                <td><a href="{{ route('admin.inventory.entries.show', $r['doc']) }}">{{ $r['doc']->number }}</a></td>
                @unless($data['item'])<td><a href="{{ $historyUrl($r['item']) }}" style="font-weight:600">{{ $r['item']->name }}</a></td>@endunless
                <td class="muted">{{ $r['supplier'] }}</td><td class="n">{{ $r['entered'] }}</td>
                <td class="n">{{ $rate($r['rate']) }}<div class="muted">per {{ $r['per'] }}@if($r['currency'] && $r['paid'] !== null && $r['currency'] !== $home) · paid in {{ $r['currency'] }}@endif</div></td>
                <td class="n {{ $tone($r['change'] ?? 0) }}">{{ $pct($r['change'] ?? null) }}</td><td class="n">{{ $rate($r['value']) }}</td></tr>
        @empty
            <tr><td colspan="8" class="iv-empty">Nothing was bought in this period.</td></tr>
        @endforelse
        </tbody>
        @if($data['total'] > 0)<tfoot><tr><td colspan="{{ $data['item'] ? 6 : 7 }}">{{ $data['count'] }} {{ Str::plural('purchase', $data['count']) }}</td><td class="n">{{ $rate($data['total']) }}</td></tr></tfoot>@endif
    </table></div>
    @if($data['pager']){{ $data['pager']->links() }}@endif
@endif
