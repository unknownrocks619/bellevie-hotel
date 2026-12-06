@extends('layouts.admin')
@section('page-title', 'Receive ' . $po->number)
@section('content')
@include('admin.inventory._assets')
<div class="iv">
    <div class="iv-head has-ic">
        <div>@include('admin.inventory._head-icon')<div class="iv-crumb"><a href="{{ route('admin.inventory.purchase-orders.show', $po) }}">{{ $po->number }}</a></div>
            <h1 class="iv-title">Receive goods</h1>
            <div class="iv-sub">{{ $po->supplier?->name }} → {{ $po->location?->name }}. Enter everything that arrived. If some of it is refused (broken, spoiled…), put that in Rejected with a reason: the rest goes into stock. Anything still missing stays pending on the order.</div></div>
    </div>
    @if($errors->any())<div class="iv-notice iv-notice-red">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <form method="POST" action="{{ route('admin.inventory.purchase-orders.receive-store', $po) }}" id="receiveForm" enctype="multipart/form-data">@csrf
        <div class="iv-card"><div class="iv-card-b iv-grid">
            <div><label class="l" for="doc_date">Received on</label><input class="form-control" type="date" id="doc_date" name="doc_date" value="{{ old('doc_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required></div>
            <div><label class="l" for="bill_number">Supplier bill / challan no.</label><input class="form-control" id="bill_number" name="bill_number" value="{{ old('bill_number') }}"></div>
            @if($seeCosts)<div><label class="l" for="bill_amount">Bill amount ({{ $po->currency ?: trim($cur) }})</label><input class="form-control" type="number" step="0.01" min="0" id="bill_amount" name="bill_amount" value="{{ old('bill_amount') }}"><div class="hint">Received value: {{ $po->currency ?: trim($cur) }} <span id="rcvTotal">0.00</span>@if($po->isForeign())<br>Prices are in {{ $po->currency }}. Stock is valued in {{ app(\App\Services\Inventory\ExchangeRates::class)->home() }} at the official rate on the received date.@endif</div></div>@endif
            <div style="grid-column:1/-1"><label class="l" for="notes">Notes</label><input class="form-control" id="notes" name="notes" value="{{ old('notes') }}"></div>
            @include('admin.inventory._receipt-input')
        </div></div>

        <div class="iv-card"><div class="iv-card-h"><span>Items <span class="iv-card-sub">Arrived = everything the supplier delivered, rejected goods included. Rejected can be counted in another unit (e.g. 3 bottles out of 2 cartons).</span></span>
                <button class="iv-btn iv-btn-sm" type="button" id="fillAll"><i class="bi bi-check2-all"></i> Everything arrived</button></div>
            <div class="iv-scroll"><table class="iv-t iv-rcv" id="rcvTable">
                <thead><tr><th>Item</th><th class="n">Pending</th><th>Arrived</th><th>Rejected</th><th>Reject reason</th><th class="n">Into stock</th>@if($seeCosts)<th>Cost per arrived unit ({{ $po->currency ?: trim($cur) }})<div class="muted" style="font-weight:400;text-transform:none;letter-spacing:0">as ordered, after discount{{ (float) App\Models\Setting::get('inventory_vat_in_cost', 0) ? ', with ' . $tax : ', without ' . $tax }}</div></th>@endif<th>Expiry</th></tr></thead>
                <tbody>
                @foreach($po->lines as $l)
                    @php
                        $item = $l->item; $pending = $l->pendingQty(); $units = $item->unitChoices(); $unit = old("lines.{$l->id}.unit", $l->unit);
                        $rejUnit = old("lines.{$l->id}.reject_unit", $unit);
                        // Pre-filled with what is still pending and the ordered price (after discount), in the line's unit.
                        $f = $units[$unit]['factor'] ?? 1;
                        $qtyDefault = $f > 0 ? round($pending / $f, 3) : $pending;
                        $priceDefault = $l->unit_factor > 0 ? round($l->netUnitPrice() / $l->unit_factor * $f, 2) : 0;
                    @endphp
                    <tr data-pending="{{ $pending }}" data-po-price="{{ $l->unit_factor > 0 ? $l->netUnitPrice() / $l->unit_factor : 0 }}" data-base-unit="{{ $item->base_unit }}" @if($pending <= 0) style="opacity:.55" @endif>
                        <td style="font-weight:600">{{ $item->name }}<div class="muted">ordered {{ App\Models\InvItem::num($l->qty_entered) }} {{ $l->unit_name }}@if($l->department) · for {{ $l->department->name }}@endif</div></td>
                        <td class="n">@if($pending > 0)<strong>{{ App\Models\InvItem::num($l->unit_factor > 0 ? $pending / $l->unit_factor : $pending) }} {{ $l->unit_name }}</strong><div class="muted">{{ $item->formatQty($pending) }}</div>@else<span class="iv-pill iv-pill-ok">complete</span>@endif</td>
                        @if($pending > 0)
                        <td><div class="iv-qty-unit">
                            <input class="form-control form-control-sm" type="number" step="0.001" min="0" name="lines[{{ $l->id }}][arrived]" value="{{ old("lines.{$l->id}.arrived", App\Models\InvItem::num($qtyDefault)) }}" data-rq aria-label="Arrived quantity of {{ $item->name }}">
                            <select class="form-select form-select-sm" name="lines[{{ $l->id }}][unit]" data-ru aria-label="Arrived unit">
                                @foreach($units as $k => $u)<option value="{{ $k }}" data-factor="{{ $u['factor'] }}" @selected($unit === $k)>{{ $u['label'] }}</option>@endforeach</select>
                        </div></td>
                        <td><div class="iv-qty-unit">
                            <input class="form-control form-control-sm" type="number" step="0.001" min="0" name="lines[{{ $l->id }}][rejected]" value="{{ old("lines.{$l->id}.rejected") }}" placeholder="0" data-rj aria-label="Rejected quantity of {{ $item->name }}">
                            <select class="form-select form-select-sm" name="lines[{{ $l->id }}][reject_unit]" data-rju aria-label="Rejected unit">
                                @foreach($units as $k => $u)<option value="{{ $k }}" data-factor="{{ $u['factor'] }}" @selected($rejUnit === $k)>{{ $u['label'] }}</option>@endforeach</select>
                        </div></td>
                        <td><select class="form-select form-select-sm" name="lines[{{ $l->id }}][reject_reason]" aria-label="Reject reason">
                            <option value="">—</option>@foreach(['damaged', 'broken', 'expired', 'spoiled', 'other'] as $r)<option value="{{ $r }}" @selected(old("lines.{$l->id}.reject_reason") === $r)>{{ App\Models\InvDocument::REASONS[$r] }}</option>@endforeach</select></td>
                        <td class="n"><strong data-into>—</strong><div class="warn" data-qty-warn></div></td>
                        @if($seeCosts)<td><input class="form-control form-control-sm p" type="number" step="0.01" min="0" name="lines[{{ $l->id }}][unit_price]" value="{{ old("lines.{$l->id}.unit_price", number_format($priceDefault, 2, '.', '')) }}" data-rp aria-label="Price per arrived unit for {{ $item->name }}">
                            <div class="warn" data-price-warn></div></td>@endif
                        <td><input class="form-control form-control-sm" type="date" name="lines[{{ $l->id }}][expiry_date]" value="{{ old("lines.{$l->id}.expiry_date") }}" aria-label="Expiry date"></td>
                        @else
                        <td colspan="{{ $seeCosts ? 6 : 5 }}"></td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </div>

        <div class="iv-sticky">
            <label class="iv-check me-auto"><input type="checkbox" name="close_short" value="1"> Nothing else is coming — close the order short</label>
            <a class="iv-btn" href="{{ route('admin.inventory.purchase-orders.show', $po) }}">Cancel</a>
            <button class="iv-btn iv-btn-gold" type="submit" data-confirm="Post this delivery? Stock is added at once.">Receive &amp; post</button>
        </div>
    </form>
</div>
@push('page_script')
<script>
/*
 * Receive goods: Arrived starts filled with what is pending at the ordered price; changing its unit converts
 * both (until typed over). Rejected (own unit) comes out of Arrived; "Into stock" shows the rest, with a warning
 * when more arrived than is pending or more was rejected than arrived. The received value totals live.
 */
(function () {
    var table = document.getElementById('rcvTable'), alertPct = {{ (float) $priceAlertPct }};
    function opt(sel) { return sel ? sel.options[sel.selectedIndex] : null; }
    function fac(sel) { var o = opt(sel); return o ? parseFloat(o.dataset.factor) : 1; }
    function num(n) { return (Math.round(n * 1000) / 1000).toLocaleString('en-IN', { maximumFractionDigits: 3 }); }
    // A base quantity shown in the first unit that makes it a whole number (21 Bottle rather than 1.75 Case).
    function show(base, sels, baseLabel) {
        for (var i = 0; i < sels.length; i++) {
            var f = fac(sels[i]), n = base / f;
            if (Math.abs(n - Math.round(n)) < 0.0005) { return num(n) + ' ' + opt(sels[i]).text; }
        }
        return num(base) + ' ' + baseLabel;
    }
    function recalc() {
        var total = 0;
        table.querySelectorAll('tbody tr[data-pending]').forEach(function (tr) {
            var q = tr.querySelector('[data-rq]'); if (!q) { return; }
            var ru = tr.querySelector('[data-ru]'), rju = tr.querySelector('[data-rju]'), f = fac(ru);
            var arrived = (parseFloat(q.value) || 0) * f, rejected = (parseFloat(tr.querySelector('[data-rj]').value) || 0) * fac(rju);
            var into = Math.max(0, arrived - rejected), pending = parseFloat(tr.dataset.pending);
            var warn = rejected > arrived + 0.0005 ? 'More rejected than arrived'
                : (arrived > pending + 0.0005 ? 'More than pending (' + show(pending, [ru, rju], tr.dataset.baseUnit) + ')' : '');
            tr.querySelector('[data-into]').textContent = arrived > 0 ? show(into, [ru, rju], tr.dataset.baseUnit) : '—';
            tr.querySelector('[data-qty-warn]').textContent = warn;
            var poPrice = parseFloat(tr.dataset.poPrice) * f, p = tr.querySelector('[data-rp]');
            var price = p && p.value !== '' ? parseFloat(p.value) : poPrice;
            total += into / f * price;
            var w = tr.querySelector('[data-price-warn]');
            if (w) { w.textContent = p && p.value !== '' && poPrice > 0 && Math.abs(price - poPrice) / poPrice * 100 > alertPct ? 'PO price ' + poPrice.toFixed(2) : ''; }
        });
        var t = document.getElementById('rcvTotal'); if (t) { t.textContent = total.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    }
    document.getElementById('fillAll').addEventListener('click', function () {
        table.querySelectorAll('tbody tr[data-pending]').forEach(function (tr) {
            var q = tr.querySelector('[data-rq]'); if (!q) { return; }
            q.value = Math.round(parseFloat(tr.dataset.pending) / fac(tr.querySelector('[data-ru]')) * 1000) / 1000;
        });
        recalc();
    });
    table.addEventListener('input', function (e) { if (e.target.matches('[data-rq],[data-rp]')) { e.target.dataset.typed = '1'; } recalc(); });
    table.addEventListener('change', function (e) {
        if (e.target.matches('[data-ru]')) {
            var tr = e.target.closest('tr'), f = fac(e.target), q = tr.querySelector('[data-rq]'), p = tr.querySelector('[data-rp]');
            if (q && !q.dataset.typed) { q.value = Math.round(parseFloat(tr.dataset.pending) / f * 1000) / 1000; }
            if (p && !p.dataset.typed) { p.value = (parseFloat(tr.dataset.poPrice) * f).toFixed(2); }
        }
        recalc();
    });
    recalc();
})();
</script>
@endpush
@endsection
