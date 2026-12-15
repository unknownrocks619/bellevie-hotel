{{--
    "Apply to stays" block inside the shared payment dialog (admin/bookings/_payment-modal) on a company statement:
    spreads what the company paid over the stays it settles (inputs apply[stay_id]). Vars: $rows (statement rows), $currency, $errors,
    $openInvoices (collated invoices that still ask for money on their sheet stays: id, number, period, balance) and
    $stayInvoice (stay id => [inv, rem]: the invoice a stay is billed on and what it still owes against it).
    "Against invoice": picking one fills the amount with that invoice's balance and shows only its stays (capped at what
    the invoice still asks of each); the payment is then saved with the invoice, so it counts as paid on that invoice.
--}}
@php
    $openInvoices = $openInvoices ?? collect();
    $stayInvoice = $stayInvoice ?? [];
    // A stay billed on an invoice is listed only while that invoice still asks for money on it; a stay on no invoice while it owes.
    $owe = $rows->filter(function ($r) use ($stayInvoice) {
        $si = $stayInvoice[$r['stay']->id] ?? null;

        return $si ? $si['rem'] > 0.004 : $r['fig']['due'] > 0.004;
    })->values();
@endphp
@if($openInvoices->isNotEmpty())
<div class="pm-head"><span class="pm-head-i"><i class="bi bi-receipt"></i></span>
    <div class="flex-grow-1"><div class="pm-head-t">Against invoice</div><div class="pm-head-s">Pick an invoice to settle it: the amount is filled in and its stays are marked paid. Leave empty for a general payment.</div></div>
</div>
<select name="invoice_id" id="spInvoice" class="form-select mb-3" aria-label="Against invoice">
    <option value="">Not against an invoice</option>
    @foreach($openInvoices as $iv)
        <option value="{{ $iv['id'] }}" data-balance="{{ $iv['balance'] }}" @selected((string) old('invoice_id') === (string) $iv['id'])>{{ $iv['number'] }} · {{ $iv['period'] }} · {{ $currency }}{{ number_format($iv['balance'], 2) }} to pay</option>
    @endforeach
</select>
@endif
<div class="pm-head"><span class="pm-head-i"><i class="bi bi-diagram-3"></i></span>
    <div class="flex-grow-1"><div class="pm-head-t">Which stays does it settle?</div><div class="pm-head-s">Oldest stays are filled first. Change any amount if the company paid differently.</div></div>
    <button type="button" class="btn btn-sm btn-outline-secondary" id="spOldest"><i class="bi bi-sort-down me-1"></i>Oldest first</button>
</div>
<div class="border rounded-3 overflow-hidden" style="max-height:260px;overflow-y:auto!important;">
    <table class="table table-sm align-middle mb-0" style="font-size:.84rem;">
        <thead class="table-light" style="position:sticky;top:0;z-index:1;"><tr><th>Guest</th><th>Room</th><th>From</th><th class="text-end" id="spDueHead">Due</th><th class="text-end" style="width:130px;">Apply</th></tr></thead>
        <tbody>
        @foreach($owe as $r)
            @php $s = $r['stay']; $si = $stayInvoice[$s->id] ?? null; @endphp
            <tr data-inv="{{ $si['inv'] ?? '' }}" data-rem="{{ isset($si) ? round($si['rem'], 2) : '' }}">
                <td class="fw-semibold">{{ $s->guest_name }}</td>
                <td>{{ $s->room->number }}</td>
                <td>{{ $s->arrival_date->format('d/m/Y') }}</td>
                <td class="text-end"><span class="sp-due">{{ number_format(max(0, $r['fig']['due']), 2) }}</span>@if(isset($si))<span class="sp-ask" hidden>{{ number_format($si['rem'], 2) }}</span><div class="text-muted sp-note" style="font-size:.7rem;">on {{ $si['number'] ?? 'an invoice' }}</div>@endif</td>
                <td><input type="number" step="0.01" min="0" max="{{ round(max($r['fig']['due'], $si['rem'] ?? 0), 2) }}" name="apply[{{ $s->id }}]" data-due="{{ round(max(0, $r['fig']['due']), 2) }}" value="{{ old('apply.' . $s->id) }}" class="form-control form-control-sm text-end" aria-label="Amount applied to {{ $s->guest_name }}"></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
<div class="d-flex justify-content-between align-items-center mt-2 small" id="spSum" style="background:#F7F8FA;border-radius:8px;padding:8px 12px;">
    <span>Applied <b id="spApplied">0.00</b> of <b id="spAmount">0.00</b> received</span><span id="spState" class="text-muted"></span>
</div>
@if($errors->payment->has('apply'))<div class="text-danger small mt-1">{{ $errors->payment->first('apply') }}</div>@endif
<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('payForm'), amt = document.getElementById('pmAmount'), invSel = document.getElementById('spInvoice');
    var ins = Array.prototype.slice.call(form.querySelectorAll('input[data-due]')), manual = {{ old('apply') ? 'true' : 'false' }};
    var round = function (v) { return Math.round(v * 100) / 100; };
    // What one stay can take: its due, and with an invoice picked no more than the invoice still asks of it (stays not on it take nothing).
    function cap(i) {
        var due = parseFloat(i.dataset.due), tr = i.closest('tr');
        if (!invSel || !invSel.value) return due;
        return tr.dataset.inv === invSel.value ? parseFloat(tr.dataset.rem || 0) : 0;
    }
    function applied() { return round(ins.reduce(function (a, i) { return a + (parseFloat(i.value) || 0); }, 0)); }
    function refresh() {
        var a = applied(), v = round(parseFloat(amt.value) || 0), ok = a > 0 && Math.abs(a - v) < 0.01;
        document.getElementById('spApplied').textContent = a.toFixed(2); document.getElementById('spAmount').textContent = v.toFixed(2);
        var st = document.getElementById('spState'), box = document.getElementById('spSum');
        st.textContent = ok ? 'Adds up' : (v > 0 ? (a < v ? (v - a).toFixed(2) + ' not yet applied' : (a - v).toFixed(2) + ' too much') : '');
        box.style.background = ok ? '#ECFDF3' : (a > 0 && v > 0 ? '#FEF2F2' : '#F7F8FA'); st.style.color = ok ? '#15803D' : (a > 0 && v > 0 ? '#B91C1C' : '');
    }
    function oldest() {
        var left = round(parseFloat(amt.value) || 0);
        ins.forEach(function (i) { var take = Math.min(left, cap(i)); i.value = take > 0 ? take.toFixed(2) : ''; left = round(left - take); });
        manual = false; refresh();
    }
    function showRows() {
        var head = document.getElementById('spDueHead'); if (head) head.textContent = (invSel && invSel.value) ? 'Invoice asks' : 'Due';
        ins.forEach(function (i) {
            var c = cap(i), tr = i.closest('tr');
            tr.style.display = c <= 0 ? 'none' : '';
            i.max = c.toFixed(2); if (c <= 0) i.value = '';
            var on = !!(invSel && invSel.value), d = tr.querySelector('.sp-due'), k = tr.querySelector('.sp-ask');
            if (k) { k.hidden = !on; d.hidden = on; }   // with an invoice picked the column shows what the invoice asks
        });
    }
    showRows();   // rows that only an invoice still asks for stay hidden until it is picked
    amt.addEventListener('input', function () { if (!manual) oldest(); else refresh(); });
    ins.forEach(function (i) { i.addEventListener('input', function () { manual = true; refresh(); }); });
    document.getElementById('spOldest').addEventListener('click', oldest);
    // Picking an invoice re-points the dialog's balance, header, "Full balance" button and amount limit at that invoice's balance
    // (it can be more than the stays' own balances: it includes TVA); clearing it puts the stays' figures back.
    var orig = null;
    function point(d) { form.dispatchEvent(new CustomEvent('pm:configure', {detail: Object.assign({action: form.getAttribute('action'), ref: document.getElementById('pmRef').textContent, stay: (form.querySelector('[name="_stay"]') || {}).value || ''}, d)})); }
    if (invSel) invSel.addEventListener('change', function () {
        var opt = invSel.options[invSel.selectedIndex];
        if (invSel.value) {
            if (!orig) orig = {balance: parseFloat(form.querySelector('[data-pm-full]').dataset.pmFull) || 0, label: document.getElementById('pmBalLabel').textContent, what: 'everything due', cap: amt.max !== ''};
            var bal = round(parseFloat(opt.dataset.balance) || 0);
            point({balance: bal, label: 'invoice balance due', what: 'the invoice', amount: bal.toFixed(2)});
        } else if (orig) {
            point({balance: orig.balance, label: orig.label, what: orig.what, cap: orig.cap, amount: orig.balance > 0 ? orig.balance.toFixed(2) : ''});
            orig = null;
        }
        showRows();
        if (invSel.value) {   // the stays take the invoice's balance, oldest first
            amt.value = round(ins.reduce(function (a, i) { return a + cap(i); }, 0)).toFixed(2);
            amt.dispatchEvent(new Event('input', {bubbles: true}));
        }
        oldest();
    });
    // Mismatch: stop before the dialog's own "Saving…" handler runs, so the proof file the user picked isn't lost to a server round-trip
    form.addEventListener('submit', function (e) {
        var a = applied(), v = round(parseFloat(amt.value) || 0);
        if (Math.abs(a - v) >= 0.01) { e.preventDefault(); e.stopImmediatePropagation(); refresh(); document.getElementById('spSum').scrollIntoView({block: 'center', behavior: 'smooth'}); }
    }, true);
    showRows();
    if (!manual) oldest(); else refresh();
});
</script>
