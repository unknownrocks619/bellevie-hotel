{{-- Script for the panel's Invoices section (_panel-invoices). Include once on the Daily Sheet: the panel itself is fetched, so it can't carry scripts. --}}
@include('admin.bookings._email-composer-js')
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Live total of the "New invoice" form, with the same rounding as the server (each line, then added up).
    function day(v) { var p = v.split('-'); return Date.UTC(+p[0], +p[1] - 1, +p[2]); }
    function r2(v) { return Math.round((v + Number.EPSILON) * 100) / 100; }
    function recalc(form) {
        var d = form.dataset, cur = d.currency, rate = +d.tax || 0;
        var fmt = function (v) { return cur + v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
        var lines = [];
        var room = form.querySelector('[data-inv-room]'), upto = form.querySelector('[name="upto"]');
        if (room && upto && upto.value) {
            var days = Math.max(0, Math.round((day(upto.value) - day(d.from)) / 86400000) + (+d.inclusive));
            var value = r2(days * (+d.rate));
            form.querySelector('[data-days]').textContent = days + ' × ' + fmt(+d.rate) + ' from ' + d.from.slice(8, 10) + '/' + d.from.slice(5, 7);
            form.querySelector('[data-room-amount]').textContent = fmt(value);
            upto.disabled = !room.checked;
            if (room.checked && days) lines.push(value);
        }
        form.querySelectorAll('[data-amount]').forEach(function (c) { if (c.checked) lines.push(+c.dataset.amount); });
        var gross = form.querySelector('[data-gross]'), included = gross && gross.checked && rate > 0;
        var net = 0, vat = 0;
        lines.forEach(function (v) {
            var n = included ? r2(v / (1 + rate / 100)) : r2(v);
            net = r2(net + n);
            vat = r2(vat + (included ? r2(v - n) : r2(v * rate / 100)));
        });
        form.querySelector('[data-subtotal]').textContent = fmt(net);
        form.querySelector('[data-vat]').textContent = fmt(vat);
        form.querySelector('[data-total]').textContent = fmt(r2(net + vat));
        form.querySelector('[data-generate]').disabled = !lines.length;
    }
    var panel = document.getElementById('csPanel'), body = document.getElementById('csPanelBody');
    new MutationObserver(function () { body.querySelectorAll('form.cp-inv').forEach(recalc); }).observe(body, { childList: true });
    document.addEventListener('input', function (e) { var f = e.target.closest('form.cp-inv'); if (f) recalc(f); });
    document.addEventListener('change', function (e) { var f = e.target.closest('form.cp-inv'); if (f) recalc(f); });

    // Email an invoice: the panel traps focus, so it is closed before the composer opens.
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-invoice-email]'); if (!b) return;
        e.preventDefault();
        var open = function () { bmOpenComposer(b.dataset.invoiceEmail); };
        if (b.closest('.offcanvas')) { panel.addEventListener('hidden.bs.offcanvas', open, { once: true }); bootstrap.Offcanvas.getOrCreateInstance(panel).hide(); } else { open(); }
    });
    @if(session('open_invoice_email') && auth()->user()->canRoute('admin.invoices.email-composer'))
    // "Email it after generating": nothing is sent until Send. (The panel reopens from ?open=, so it is closed first.)
    var openNow = function () { bmOpenComposer(@json(route('admin.invoices.email-composer', session('open_invoice_email')))); };
    panel.addEventListener('shown.bs.offcanvas', function () { panel.addEventListener('hidden.bs.offcanvas', openNow, { once: true }); bootstrap.Offcanvas.getOrCreateInstance(panel).hide(); }, { once: true });
    if (!new URLSearchParams(location.search).get('open')) openNow();
    @endif
});
</script>
