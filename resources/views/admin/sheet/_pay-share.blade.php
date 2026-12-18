{{--
    "Share with other rooms" inside the shared payment dialog on the Daily Sheet (opt-in extra "Split payments between rooms").
    One guest pays for more than one room: the payment stays ONE payment (one voucher, one proof) and the rooms named here get their
    part of it. Example: room 101 pays 850 and 50 is for room 202: type 850 as the amount, add room 202 with 50, and room 101 keeps 800.
    Collapsed until asked for. The rooms come from admin.sheet.payments.stays (loaded once, when it is first opened). Each row posts
    share[<stay id>] = amount; the paying room is never in the list, and it is not offered when the payment is against an invoice.
    After a refused payment the page reloads with the dialog open: the rows come back from old('share').
--}}
@php
    $psOld = collect((array) old('share', []))->filter(fn ($v) => is_numeric($v) && (float) $v > 0)->all();
    $psErr = $errors->payment->first('share');
@endphp
<div id="psBox" hidden data-url="{{ route('admin.sheet.payments.stays') }}">
    <button type="button" class="ps-toggle" id="psToggle" aria-expanded="false" aria-controls="psBody">
        <span class="pm-head-i"><i class="bi bi-diagram-2"></i></span>
        <span class="ps-t"><b>Share with other rooms</b><small>Part of this money belongs to another room? Name it here: it stays one payment, one voucher.</small></span>
        <i class="bi bi-chevron-down ps-chev" aria-hidden="true"></i>
    </button>
    <div id="psBody" hidden>
        <div id="psRows" class="ps-rows"></div>
        <div class="ps-foot">
            <button type="button" class="btn btn-sm btn-outline-secondary" id="psAdd"><i class="bi bi-plus-lg me-1"></i>Add a room</button>
            <div id="psSummary" class="ps-sum" aria-live="polite"></div>
        </div>
        <div id="psMsg" class="small mt-2" role="status"></div>
    </div>
    @if($psErr)<div class="text-danger small mt-1" id="psServerErr">{{ $psErr }}</div>@endif
</div>
<style>
    #psBox { margin-top:18px; border:1px solid #E3E6EA; border-radius:12px; background:#fff; }
    #psBox .ps-toggle { display:flex; align-items:center; gap:12px; width:100%; text-align:left; background:none; border:0; padding:12px 14px; cursor:pointer; border-radius:12px; }
    #psBox .ps-toggle:hover { background:#FAFAF7; }
    #psBox .ps-t { flex:1 1 auto; min-width:0; }
    #psBox .ps-t b { display:block; font-size:.92rem; color:#111827; }
    #psBox .ps-t small { display:block; font-size:.78rem; color:#6B7280; }
    #psBox .ps-chev { flex:none; color:#6B7280; transition:transform .15s; }
    #psBox .ps-toggle[aria-expanded="true"] .ps-chev { transform:rotate(180deg); }
    #psBox.has .ps-toggle { background:#FFFDF5; }
    #psBody { padding:4px 14px 14px; }
    #psRows { display:grid; gap:8px; }
    #psRows .ps-row { display:grid; grid-template-columns:minmax(0,1fr) 130px 36px; gap:8px; align-items:center; }
    #psRows .ps-none { font-size:.84rem; color:#6B7280; padding:6px 2px; }
    #psBox .ps-foot { display:flex; flex-wrap:wrap; gap:10px 16px; align-items:center; justify-content:space-between; margin-top:10px; }
    #psBox .ps-sum { font-size:.85rem; color:#374151; text-align:right; margin-left:auto; }
    #psBox .ps-sum b { color:#111827; }
    #psBox .ps-sum.bad, #psMsg.bad { color:#B91C1C; }
    #psMsg.bad { font-weight:600; }
    @media (max-width:575px) { #psRows .ps-row { grid-template-columns:minmax(0,1fr) 110px 36px; } #psBox .ps-sum { text-align:left; margin-left:0; } }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('payForm'), box = document.getElementById('psBox');
    if (!form || !box) return;
    var toggle = document.getElementById('psToggle'), body = document.getElementById('psBody'), rowsEl = document.getElementById('psRows'),
        addBtn = document.getElementById('psAdd'), sumEl = document.getElementById('psSummary'), msgEl = document.getElementById('psMsg'),
        amount = document.getElementById('pmAmount'), inv = document.getElementById('piInvoice');
    var cur = @json($currency), old = @json((object) $psOld), oldStay = @json(old('_stay'));
    var stays = null, loading = null, me = null, meRef = '';

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function money(v) { return cur + ' ' + Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function rows() { return Array.prototype.slice.call(rowsEl.querySelectorAll('.ps-row')); }

    function load() {
        if (stays) return Promise.resolve(stays);
        if (loading) return loading;
        loading = fetch(box.dataset.url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (j) { stays = j.stays || []; return stays; })
            .catch(function (e) { loading = null; msgEl.className = 'small mt-2 bad'; msgEl.textContent = 'Could not load the rooms. Close this window and try again.'; throw e; });
        return loading;
    }

    function open(on) {
        toggle.setAttribute('aria-expanded', on ? 'true' : 'false');
        body.hidden = !on;
        if (on) load().then(function () { if (!rows().length) addRow(); update(); }).catch(function () {});
    }

    function addRow(id, amt) {
        var row = document.createElement('div');
        row.className = 'ps-row';
        var opts = '<option value="">Pick a room…</option>';
        (stays || []).forEach(function (s) {
            if (String(s.id) === String(me)) return;
            opts += '<option value="' + s.id + '">Room ' + esc(s.room) + ' · ' + esc(s.guest) + (s.due > 0 ? ' · owes ' + money(s.due) : '') + '</option>';
        });
        row.innerHTML = '<select class="form-select form-select-sm ps-room" aria-label="Room that gets a part of this payment">' + opts + '</select>'
            + '<input type="number" class="form-control form-control-sm ps-amt" step="0.01" min="0.01" placeholder="Amount" aria-label="Amount for that room" inputmode="decimal">'
            + '<button type="button" class="btn btn-sm btn-outline-secondary ps-del" aria-label="Take this room off"><i class="bi bi-x-lg"></i></button>';
        rowsEl.appendChild(row);
        if (id) row.querySelector('.ps-room').value = String(id);
        if (amt) row.querySelector('.ps-amt').value = amt;
        return row;
    }

    // one room only once: a room taken by another row is not offered again; the amount's field name is the room's id
    function update() {
        var taken = {};
        rows().forEach(function (r) { var v = r.querySelector('.ps-room').value; if (v) taken[v] = true; });
        var sum = 0, bad = false;
        rows().forEach(function (r) {
            var sel = r.querySelector('.ps-room'), amt = r.querySelector('.ps-amt');
            Array.prototype.forEach.call(sel.options, function (o) { o.disabled = !!o.value && !!taken[o.value] && o.value !== sel.value; });
            amt.name = sel.value ? 'share[' + sel.value + ']' : '';
            var v = parseFloat(amt.value);
            if (sel.value && v > 0) sum += v;
        });
        var total = parseFloat(amount.value) || 0, keeps = Math.round((total - sum) * 100) / 100;
        bad = sum > 0 && keeps < -0.004;
        rows().forEach(function (r) { r.querySelector('.ps-amt').setCustomValidity(bad ? 'Together the rooms take more than the payment.' : ''); });
        var any = sum > 0;
        box.classList.toggle('has', any);
        sumEl.className = 'ps-sum' + (bad ? ' bad' : '');
        if (!any) { sumEl.innerHTML = total > 0 ? '<span class="text-muted">All ' + money(total) + ' stays with ' + esc(meRef || 'this room') + '.</span>' : ''; }
        else if (bad) { sumEl.textContent = 'The rooms take ' + money(sum) + ' but the payment is ' + money(total) + '.'; }
        else { sumEl.innerHTML = '<b>' + esc(meRef || 'This room') + '</b> keeps <b>' + money(keeps) + '</b> of ' + money(total) + '; the other room' + (rows().filter(function (r) { return r.querySelector('.ps-room').value; }).length > 1 ? 's take ' : ' takes ') + '<b>' + money(sum) + '</b>.'; }
        msgEl.className = 'small mt-2'; msgEl.textContent = '';
    }

    function clear() { rowsEl.innerHTML = ''; open(false); box.classList.remove('has'); sumEl.textContent = ''; }
    // a payment against an invoice settles that invoice for this guest only: nothing to share then
    function show() { var against = inv && inv.value; box.hidden = !me || !!against; if (against) { rowsEl.innerHTML = ''; update(); } }

    toggle.addEventListener('click', function () { open(body.hidden); });
    addBtn.addEventListener('click', function () { var r = addRow(); update(); r.querySelector('.ps-room').focus(); });
    rowsEl.addEventListener('change', update);
    rowsEl.addEventListener('input', update);
    rowsEl.addEventListener('click', function (e) {
        var b = e.target.closest('.ps-del'); if (!b) return;
        b.closest('.ps-row').parentNode.removeChild(b.closest('.ps-row'));
        if (!rows().length) addRow();
        update();
    });
    amount.addEventListener('input', update);
    if (inv) inv.addEventListener('change', show);

    // the dialog is pointed at a guest (the cash icon, the panel button, Quick Pay, or again after a refused payment)
    form.addEventListener('pm:configure', function (e) {
        var d = e.detail || {};
        if (!('invoices' in d)) return;   // the invoice picker re-points the dialog without changing the room
        me = d.stay ? String(d.stay) : null; meRef = d.ref ? String(d.ref) : '';
        clear(); show();
        var keep = oldStay && me && String(oldStay) === me && Object.keys(old).length ? old : null;
        old = {};   // only the first time, for the refused payment
        if (keep) {
            toggle.setAttribute('aria-expanded', 'true'); body.hidden = false;
            load().then(function () { Object.keys(keep).forEach(function (id) { addRow(id, keep[id]); }); update(); }).catch(function () {});
        } else { update(); }
    });
    @if($psErr)
    toggle.setAttribute('aria-expanded', 'true'); body.hidden = false;
    @endif
});
</script>
