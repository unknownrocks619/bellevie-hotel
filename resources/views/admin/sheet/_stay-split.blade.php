{{--
    "Share this payment with other rooms" on the Daily Sheet (opt-in extra "Split payments between rooms"): the Split button of a payment line on
    the guest panel (data-split='{"config","ref","stay"}'). One payment, one voucher: the dialog lists the rooms that hold a part of it now; the
    room it was opened from keeps whatever the others do not take, other rooms are added from a list and given an amount, and a room that was
    already paid back from this payment cannot go below that. The total always stays the payment's amount. Posts to admin.sheet.payments.split,
    which says the same in words when it refuses. Include once per page; the panel's button closes the panel first.
--}}
@canroute('admin.sheet.payments.split')
<div class="modal fade" id="splitModal" tabindex="-1" aria-labelledby="splitTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" method="POST" action="#" id="splitForm" novalidate>
            @csrf
            <input type="hidden" name="_stay" value="">
            <input type="hidden" name="_back" value="{{ request()->getRequestUri() }}">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="splitTitle"><i class="bi bi-diagram-2 me-1" style="color:#1E40AF"></i>Share a payment between rooms</h5>
                    <div class="small text-muted"><span id="spRef"></span></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body sp">
                <div class="sp-pay" id="spPay"><span class="text-muted">Loading the payment…</span></div>
                <div class="sp-h">Who holds it</div>
                <div id="spRows" class="sp-rows" aria-live="polite"></div>
                <div class="sp-add">
                    <select id="spAdd" class="form-select form-select-sm" aria-label="Give a part of this payment to another room" disabled><option value="">Give a part to another room…</option></select>
                </div>
                <div class="sp-sum" id="spSum" aria-live="polite"></div>
                <div class="sp-note">It stays <b>one payment</b>: the same voucher and proof, counted once in Transactions and the day close. Each room's Paid shows only its part.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-dark" id="spSubmit" disabled><i class="bi bi-diagram-2 me-1"></i>Save split</button>
            </div>
        </form>
    </div>
</div>
<style>
    #splitModal .sp-pay { display:flex; flex-wrap:wrap; align-items:baseline; gap:6px 14px; padding:12px 14px; border:1px solid #DBE6FB; background:#F4F8FF; border-radius:12px; margin-bottom:16px; }
    #splitModal .sp-pay b { font-size:1.35rem; color:#111827; font-variant-numeric:tabular-nums; }
    #splitModal .sp-pay span { font-size:.85rem; color:#4B5563; }
    #splitModal .sp-h { font-size:.78rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; color:#6B7280; margin-bottom:8px; }
    #splitModal .sp-rows { display:grid; gap:8px; }
    #splitModal .sp-row { display:grid; grid-template-columns:minmax(0,1fr) 140px 34px; gap:10px; align-items:center; padding:8px 10px; border:1px solid #E3E6EA; border-radius:10px; background:#fff; }
    #splitModal .sp-row.me { background:#FFFDF5; border-color:#E8D9A0; }
    #splitModal .sp-who b { display:block; font-size:.92rem; color:#111827; overflow-wrap:anywhere; }
    #splitModal .sp-who small { display:block; font-size:.76rem; color:#6B7280; }
    #splitModal .sp-me-amt { text-align:right; font-weight:700; font-variant-numeric:tabular-nums; font-size:.95rem; padding-right:4px; }
    #splitModal .sp-me-amt.bad { color:#B91C1C; }
    #splitModal .sp-row .btn { padding:2px 0; height:30px; }
    #splitModal .sp-add { margin-top:10px; }
    #splitModal .sp-sum { margin-top:12px; font-size:.85rem; color:#374151; min-height:1.3em; }
    #splitModal .sp-sum.bad { color:#B91C1C; font-weight:600; }
    #splitModal .sp-note { margin-top:14px; padding:10px 12px; border-radius:10px; background:#F9FAFB; color:#4B5563; font-size:.78rem; }
    #splitModal .sp-note b { color:#111827; }
    .cp-x.sp:hover { background:#EFF6FF; color:#1E40AF; }
    @media (max-width:575px) { #splitModal .sp-row { grid-template-columns:minmax(0,1fr) 110px 34px; } }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalEl = document.getElementById('splitModal'), form = document.getElementById('splitForm');
    if (!modalEl || !form) return;
    var $ = function (id) { return document.getElementById(id); };
    var rowsEl = $('spRows'), addSel = $('spAdd'), sumEl = $('spSum'), submit = $('spSubmit');
    var cfg = null, me = null, total = 0, cur = '', seq = 0, others = [];   // others: {id, room, guest, floor, amount}

    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : t; return d.innerHTML; }
    function money(n) { return (n < 0 ? '−' : '') + cur + Math.abs(Number(n)).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function r2(n) { return Math.round(n * 100) / 100; }
    function day(s) { var d = new Date(s + 'T00:00:00'); return isNaN(d) ? s : d.toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: 'numeric' }); }

    // what the room it was opened from keeps = the payment minus what the other rooms take
    function keeps() { return r2(total - others.reduce(function (a, o) { return a + (parseFloat(o.amount) || 0); }, 0)); }

    function draw() {
        var k = keeps(), html = '';
        var mine = cfg.shares.filter(function (s) { return String(s.stay_id) === String(me); })[0];
        var myFloor = mine ? mine.floor : 0;
        html += '<div class="sp-row me"><div class="sp-who"><b>Room ' + esc(mine ? mine.room : '') + ' · ' + esc(mine ? mine.guest : '') + '</b><small>This room keeps the rest' + (myFloor > 0 ? ' · ' + money(myFloor) + ' already paid back from it' : '') + '</small></div>'
            + '<div class="sp-me-amt' + (k < -0.004 || k + 0.004 < myFloor ? ' bad' : '') + '" id="spMe">' + money(k) + '</div><span></span>'
            + '<input type="hidden" name="shares[' + esc(me) + ']" value="' + (k > 0 ? k.toFixed(2) : '0') + '"></div>';
        others.forEach(function (o, i) {
            html += '<div class="sp-row" data-i="' + i + '"><div class="sp-who"><b>Room ' + esc(o.room) + ' · ' + esc(o.guest) + '</b>'
                + (o.floor > 0 ? '<small>' + money(o.floor) + ' already paid back from this room\'s part</small>' : '') + '</div>'
                + '<input type="number" class="form-control form-control-sm sp-in" name="shares[' + esc(o.id) + ']" step="0.01" min="' + o.floor.toFixed(2) + '" inputmode="decimal" value="' + esc(o.amount) + '" aria-label="Amount for room ' + esc(o.room) + '">'
                + '<button type="button" class="btn btn-sm btn-outline-secondary sp-del" ' + (o.floor > 0 ? 'disabled title="Part of it was paid back: it cannot be taken off this room"' : 'title="Take this room off"') + ' aria-label="Take room ' + esc(o.room) + ' off"><i class="bi bi-x-lg"></i></button></div>';
        });
        rowsEl.innerHTML = html;
        sync();
    }

    function sync() {
        var k = keeps(), mine = cfg.shares.filter(function (s) { return String(s.stay_id) === String(me); })[0], myFloor = mine ? mine.floor : 0, bad = '';
        others.forEach(function (o) { var v = parseFloat(o.amount); if (!(v >= 0)) bad = bad || 'Give each room an amount.'; if (v + 0.004 < o.floor) bad = bad || 'Room ' + o.room + ' cannot be less than ' + money(o.floor) + ': that was already paid back.'; });
        if (!bad && k < -0.004) bad = 'The rooms take ' + money(r2(total - k)) + ' but the payment is ' + money(total) + '.';
        if (!bad && k + 0.004 < myFloor) bad = 'This room keeps ' + money(k) + ' but ' + money(myFloor) + ' was already paid back from it.';
        var me$ = $('spMe'); if (me$) { me$.textContent = money(k); me$.classList.toggle('bad', k < -0.004 || k + 0.004 < myFloor); }
        var hid = rowsEl.querySelector('input[type=hidden]'); if (hid) hid.value = k > 0 ? k.toFixed(2) : '0';
        sumEl.className = 'sp-sum' + (bad ? ' bad' : '');
        var taken = r2(total - k);
        sumEl.textContent = bad || (others.length && taken > 0 ? 'Room ' + (mine ? mine.room : '') + ' keeps ' + money(k) + '; ' + others.length + (others.length > 1 ? ' other rooms take ' : ' other room takes ') + money(taken) + '.' : 'Nothing is shared yet: add a room below.');
        submit.disabled = !!bad || !cfg;
        // rooms already listed are not offered again
        Array.prototype.forEach.call(addSel.options, function (o) { o.hidden = o.disabled = !!o.value && (String(o.value) === String(me) || others.some(function (x) { return String(x.id) === String(o.value); })); });
    }

    rowsEl.addEventListener('input', function (e) {
        var row = e.target.closest('.sp-row'); if (!row || !e.target.classList.contains('sp-in')) return;
        others[+row.dataset.i].amount = e.target.value; sync();
    });
    rowsEl.addEventListener('click', function (e) {
        var b = e.target.closest('.sp-del'); if (!b || b.disabled) return;
        others.splice(+b.closest('.sp-row').dataset.i, 1); draw();
    });
    addSel.addEventListener('change', function () {
        var o = addSel.options[addSel.selectedIndex]; if (!o || !o.value) return;
        others.push({ id: o.value, room: o.dataset.room, guest: o.dataset.guest, floor: 0, amount: '' });
        addSel.value = ''; draw();
        var ins = rowsEl.querySelectorAll('.sp-in'); if (ins.length) ins[ins.length - 1].focus();
    });
    form.addEventListener('submit', function () { submit.disabled = true; submit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving…'; });

    function openFor(c) {
        var n = ++seq;
        cfg = null; me = c.stay; others = []; total = 0;
        $('spRef').textContent = c.ref; $('spPay').innerHTML = '<span class="text-muted">Loading the payment…</span>';
        rowsEl.innerHTML = ''; sumEl.textContent = ''; sumEl.className = 'sp-sum'; addSel.disabled = true; addSel.length = 1;
        submit.disabled = true; submit.innerHTML = '<i class="bi bi-diagram-2 me-1"></i>Save split';
        form.querySelector('[name=_stay]').value = c.stay;
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        var get = function (u) { return fetch(u, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }).then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); }); };
        get(c.config).then(function (j) {
            if (n !== seq) return;
            cfg = j; cur = j.currency || ''; total = j.payment.amount; form.action = j.action;
            $('spPay').innerHTML = '<b>' + money(total) + '</b><span>' + esc(j.payment.method_label) + (j.payment.reference ? ' · ' + esc(j.payment.reference) : '') + (j.payment.paid_on ? ' · ' + esc(day(j.payment.paid_on)) : '') + '</span>';
            others = j.shares.filter(function (s) { return String(s.stay_id) !== String(me); }).map(function (s) { return { id: s.stay_id, room: s.room, guest: s.guest, floor: s.floor, amount: s.amount.toFixed(2) }; });
            draw();
            return get(j.stays);
        }).then(function (j) {
            if (!j || n !== seq) return;
            (j.stays || []).forEach(function (s) {
                var o = new Option('Room ' + s.room + ' · ' + s.guest + (s.due > 0 ? ' · owes ' + money(s.due) : ''), s.id);
                o.dataset.room = s.room; o.dataset.guest = s.guest; addSel.add(o);
            });
            addSel.disabled = false; sync();
        }).catch(function () { if (n === seq) { $('spPay').innerHTML = '<span class="text-danger">This payment could not be loaded. Close this and try again.</span>'; } });
    }

    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-split]'); if (!b) return;
        e.preventDefault();
        var c = JSON.parse(b.dataset.split), oc = b.closest('.offcanvas');
        if (oc) { oc.addEventListener('hidden.bs.offcanvas', function () { openFor(c); }, { once: true }); bootstrap.Offcanvas.getOrCreateInstance(oc).hide(); } else openFor(c);
    });
});
</script>
@endcanroute
