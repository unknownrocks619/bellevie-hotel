{{--
    "Against invoice" inside the shared payment dialog on the Daily Sheet (one guest). The row / panel button passes the
    stay's invoices that still ask for money (data-pay: invoices [{id, number, remaining}]). Picking one fills the amount
    with what it asks and caps it there; without one a guest may pay any amount, also ahead.
--}}
<div id="piBox" hidden>
    <div class="pm-head"><span class="pm-head-i"><i class="bi bi-receipt"></i></span>
        <div><div class="pm-head-t">Against invoice</div><div class="pm-head-s">Pick an invoice to settle it: the amount is filled in. Leave as it is for a general payment.</div></div>
    </div>
    <select name="invoice_id" id="piInvoice" class="form-select {{ $errors->payment->has('invoice_id') ? 'is-invalid' : '' }}" aria-label="Against invoice"><option value="">Not against an invoice</option></select>
</div>
@if($errors->payment->has('invoice_id'))<div class="text-danger small mt-1">{{ $errors->payment->first('invoice_id') }}</div>@endif
<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('payForm'), box = document.getElementById('piBox'), sel = document.getElementById('piInvoice');
    if (!form || !box) return;
    var cur = @json($currency), list = [], base = null;
    // Re-point the dialog; these calls carry no "invoices" key, so they don't rebuild the list.
    function point(d) { form.dispatchEvent(new CustomEvent('pm:configure', { detail: Object.assign({ action: form.getAttribute('action'), ref: base.ref, stay: base.stay }, d) })); }
    function pick() {
        var iv = list.filter(function (i) { return String(i.id) === sel.value; })[0];
        if (iv) point({ balance: iv.remaining, label: 'invoice balance due', what: 'the invoice', cap: true, amount: iv.remaining.toFixed(2) });
        else point({ balance: base.balance, label: base.label, what: base.what, cap: false, amount: base.balance > 0 ? base.balance.toFixed(2) : '' });
    }
    sel.addEventListener('change', pick);
    form.addEventListener('pm:configure', function (e) {
        var d = e.detail || {};
        if (!('invoices' in d)) return;
        base = d; list = d.invoices || [];
        sel.length = 1;
        list.forEach(function (i) { sel.add(new Option(i.number + ' · ' + cur + i.remaining.toFixed(2) + ' to pay', i.id)); });
        box.hidden = !list.length; sel.disabled = !list.length;
        // after a refused payment: put the chosen invoice back, once the dialog has taken the row's figures
        if (d.invoice && list.some(function (i) { return String(i.id) === String(d.invoice); })) { sel.value = d.invoice; setTimeout(function () { var typed = d.amount; pick(); if (typed) document.getElementById('pmAmount').value = typed; }, 0); }
    });
});
</script>
