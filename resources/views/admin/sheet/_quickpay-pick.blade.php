{{--
    Quick Pay: the room picker on top of the "Record payment" dialog (included by admin/bookings/_payment-modal as $payTop, from
    admin/sheet/_stay-pay). The "Quick Pay" button on the Daily Sheet (data-quickpay-open) shows it, loads the rooms that still owe
    something (admin.sheet.quickpay.list) and lays them out like the floor map; clicking a room shows its guest, and choosing the guest
    points the one dialog at that stay (the form's "pm:configure" event, as the cash icon on a guest's row does). Until a guest is
    chosen the rest of the form is hidden and Record payment is off. Opened from a guest's row instead, the picker stays hidden and
    the dialog is exactly as before.
--}}
<div id="qpPick" hidden data-url="{{ route('admin.sheet.quickpay.list') }}">
    <div class="pm-head first"><span class="pm-head-i"><i class="bi bi-door-open"></i></span>
        <div class="flex-grow-1"><div class="pm-head-t">Which room is paying?</div><div class="pm-head-s">Only rooms that still owe something are shown. Pick a room to see its guest.</div></div>
    </div>
    <div class="qp-tools">
        <div class="qp-chips" id="qpChips" role="group" aria-label="Building" hidden></div>
        <input type="search" id="qpSearch" class="form-control form-control-sm" placeholder="Find a room or a guest" aria-label="Find a room or a guest" autocomplete="off">
    </div>
    <div id="qpMap" class="sx-map" tabindex="0" role="group" aria-label="Rooms that owe something, scrolls"></div>
    <div id="qpGuests" class="qp-guests" aria-live="polite"></div>
</div>
<style>
    #paymentModal.qp-on .modal-body > .pm-head.first { margin-top:24px; padding-top:20px; border-top:1px solid #EEF0F2; }
    #paymentModal.qp-wait .modal-body > :not(#qpPick) { display:none !important; }
    #paymentModal.qp-wait #pmBal, #paymentModal.qp-wait #pmAfter { display:none; }
    #paymentModal.qp-wait #pmSubmit { opacity:.45; pointer-events:none; }
    #qpPick .qp-tools { display:flex; flex-wrap:wrap; gap:8px; align-items:center; justify-content:space-between; margin-bottom:10px; }
    #qpPick .qp-tools .form-control { max-width:230px; }
    #qpPick .qp-chips { display:flex; flex-wrap:wrap; gap:6px; }
    #qpPick .qp-chip { border:1px solid #E3E6EA; background:#fff; border-radius:999px; padding:4px 12px; font-size:.8rem; font-weight:600; color:#4B5563; cursor:pointer; }
    #qpPick .qp-chip small { font-weight:500; color:#6B7280; margin-left:4px; }
    #qpPick .qp-chip:hover { border-color:#cfd4da; }
    #qpPick .qp-chip.on { border-color:#C9A227; background:#FFFDF5; color:#111827; box-shadow:0 0 0 3px rgba(201,162,39,.15); }
    #qpMap { max-height:230px; border:1px solid #E5E7EB; border-radius:10px; }
    #qpMap .sx-maprow { grid-template-columns:170px minmax(0,1fr); }
    #qpMap .sx-cell.sel { outline:2px solid #C9A227; outline-offset:1px; }
    #qpMap .qp-none { padding:18px 12px; text-align:center; font-size:.85rem; color:#6B7280; }
    #qpMap .qp-none i { display:block; font-size:1.5rem; margin-bottom:4px; color:#9CA3AF; }
    #qpGuests { margin-top:12px; display:grid; gap:8px; }
    #qpGuests .qp-hint { font-size:.84rem; color:#6B7280; }
    #qpGuests .qp-room { font-size:.8rem; font-weight:600; color:#4B5563; }
    #qpGuests .qp-guest { display:flex; align-items:center; gap:12px; width:100%; text-align:left; border:1px solid #E3E6EA; border-radius:10px; padding:10px 12px; background:#fff; cursor:pointer; }
    #qpGuests .qp-guest:hover { border-color:#cfd4da; }
    #qpGuests .qp-guest.on { border-color:#C9A227; background:#FFFDF5; box-shadow:0 0 0 3px rgba(201,162,39,.15); }
    #qpGuests .qp-guest > i { flex:none; font-size:1.15rem; color:#9CA3AF; }
    #qpGuests .qp-guest.on > i { color:#8A6D12; }
    #qpGuests .qp-gn { flex:1 1 auto; min-width:0; }
    #qpGuests .qp-gn b { display:block; font-size:.92rem; color:#111827; overflow-wrap:anywhere; }
    #qpGuests .qp-gn small { display:block; font-size:.78rem; color:#6B7280; }
    #qpGuests .qp-flag { display:inline-block; margin-left:6px; padding:0 8px; border-radius:999px; font-size:.7rem; font-weight:600; background:#FCE3E3; color:#991B1B; vertical-align:1px; }
    #qpGuests .qp-flag.warn { background:#FDEFD3; color:#92400E; } #qpGuests .qp-flag.soon { background:#E0ECFB; color:#1E40AF; }
    #qpGuests .qp-figs { display:flex; gap:16px; flex:none; font-size:.74rem; color:#6B7280; }
    #qpGuests .qp-figs b { display:block; font-size:.88rem; color:#111827; }
    #qpGuests .qp-figs .due b { color:#B91C1C; }
    @media (max-width:575px) { #qpMap .sx-maprow { grid-template-columns:1fr; } #qpGuests .qp-guest { flex-wrap:wrap; } }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var pick = document.getElementById('qpPick'), modalEl = document.getElementById('paymentModal'), form = document.getElementById('payForm');
    if (!pick || !modalEl || !form) return;
    var mapEl = document.getElementById('qpMap'), guestsEl = document.getElementById('qpGuests'), chipsEl = document.getElementById('qpChips'),
        searchEl = document.getElementById('qpSearch'), submit = document.getElementById('pmSubmit');
    var data = null, building = 'all', roomId = null, stayId = null, quick = false, req = 0, cur = '';
    var FLAG = { overdue: ['overdue', ''], noshow: ['no show', ''], departing: ['leaves today', 'warn'], checkin: ['arrived today', 'soon'], expected: ['expected today', 'soon'] };

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function money(v) { return cur + Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function short(v) { return cur + (v >= 1000 ? String(Math.round(v / 100) / 10) + 'k' : Math.round(v)); }
    function point(d) { form.dispatchEvent(new CustomEvent('pm:configure', { detail: d })); }

    // nothing chosen yet: the form below is hidden and Record payment is off
    function wait() {
        stayId = null;
        modalEl.classList.add('qp-wait'); submit.disabled = true;
        point({ action: '#', ref: 'Quick Pay', label: 'pick a room first', what: 'what is due', balance: 0, cap: false, amount: '', stay: '', invoices: [] });
    }
    function begin() {
        quick = true; building = 'all'; roomId = null; searchEl.value = '';
        pick.hidden = false; modalEl.classList.add('qp-on');
        mapEl.innerHTML = '<div class="qp-none"><span class="spinner-border spinner-border-sm"></span> Loading the rooms…</div>';
        guestsEl.innerHTML = ''; chipsEl.hidden = true;
        wait(); load();
    }
    function end() { quick = false; pick.hidden = true; modalEl.classList.remove('qp-on', 'qp-wait'); submit.disabled = false; }

    function load() {
        var n = ++req;
        fetch(pick.dataset.url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (j) { if (n !== req || !quick) return; data = j; cur = j.currency || ''; draw(); hint(); })
            .catch(function () { if (n === req) mapEl.innerHTML = '<div class="qp-none" style="color:#991B1B;">Could not load the rooms. Close this window and open Quick Pay again.</div>'; });
    }

    function floorsShown() {
        var t = searchEl.value.trim().toLowerCase();
        return data.floors.filter(function (f) { return building === 'all' || String(f.building_id) === String(building); }).map(function (f) {
            var rooms = f.rooms.filter(function (r) {
                if (!t) return true;
                return String(r.number).toLowerCase().indexOf(t) !== -1 || r.stays.some(function (s) { return String(s.name).toLowerCase().indexOf(t) !== -1; });
            });
            return { f: f, rooms: rooms };
        }).filter(function (x) { return x.rooms.length; });
    }

    function draw() {
        if (!data) return;
        // building chips only when more than one building has something owed
        if (data.buildings.length > 1) {
            var count = function (id) { return data.floors.filter(function (f) { return id === 'all' || f.building_id === id; }).reduce(function (n, f) { return n + f.rooms.length; }, 0); };
            var h = '<button type="button" class="qp-chip' + (building === 'all' ? ' on' : '') + '" data-qp-b="all" aria-pressed="' + (building === 'all') + '">All buildings<small>' + count('all') + '</small></button>';
            data.buildings.forEach(function (b) { h += '<button type="button" class="qp-chip' + (String(building) === String(b.id) ? ' on' : '') + '" data-qp-b="' + b.id + '" aria-pressed="' + (String(building) === String(b.id)) + '">' + esc(b.name) + '<small>' + count(b.id) + '</small></button>'; });
            chipsEl.innerHTML = h; chipsEl.hidden = false;
        } else { chipsEl.hidden = true; }

        if (!data.floors.length) { mapEl.innerHTML = '<div class="qp-none"><i class="bi bi-emoji-smile"></i>Nobody owes anything right now.</div>'; return; }
        var shown = floorsShown();
        if (!shown.length) { mapEl.innerHTML = '<div class="qp-none">No room or guest matches “' + esc(searchEl.value.trim()) + '”.</div>'; return; }
        var html = '';
        shown.forEach(function (x) {
            var cells = '';
            x.rooms.forEach(function (r) {
                var tip = 'Room ' + r.number + ' · ' + r.stays.map(function (s) { return s.name; }).join(', ') + (data.amounts ? ' · due ' + money(r.due) : '');
                cells += '<button type="button" class="sx-cell ' + esc(r.tone) + (String(r.id) === String(roomId) ? ' sel' : '') + '" data-qp-room="' + r.id + '" title="' + esc(tip) + '"><b>' + esc(r.number) + '</b><small>' + (data.amounts ? esc(short(r.due)) : '') + '</small></button>';
            });
            html += '<div class="sx-maprow"><span class="n">' + esc(x.f.label) + '</span><span class="cells">' + cells + '</span></div>';
        });
        mapEl.innerHTML = html;
    }

    function hint() {
        if (roomId) { showRoom(roomId); return; }
        guestsEl.innerHTML = data && data.floors.length ? '<div class="qp-hint"><i class="bi bi-hand-index me-1"></i>Pick a room to see who is in it.</div>' : '';
    }

    function findRoom(id) {
        var found = null;
        data.floors.forEach(function (f) { f.rooms.forEach(function (r) { if (String(r.id) === String(id)) found = { f: f, r: r }; }); });
        return found;
    }

    function showRoom(id) {
        var hit = data && findRoom(id);
        if (!hit) { roomId = null; wait(); hint(); return; }
        roomId = hit.r.id;
        var html = '<div class="qp-room">Room ' + esc(hit.r.number) + ' · ' + esc(hit.f.label) + (hit.r.stays.length > 1 ? ' · ' + hit.r.stays.length + ' guests owe something, pick one' : '') + '</div>';
        hit.r.stays.forEach(function (s) {
            var fl = FLAG[s.state];
            html += '<button type="button" class="qp-guest' + (String(s.id) === String(stayId) ? ' on' : '') + '" data-qp-stay="' + s.id + '" aria-pressed="' + (String(s.id) === String(stayId)) + '">'
                + '<i class="bi ' + (String(s.id) === String(stayId) ? 'bi-check-circle-fill' : 'bi-circle') + '"></i>'
                + '<span class="qp-gn"><b>' + esc(s.name) + (fl ? '<span class="qp-flag ' + fl[1] + '">' + fl[0] + '</span>' : '') + '</b>'
                + '<small>' + esc(s.company) + ' · ' + esc(s.from) + (s.to ? ' → ' + esc(s.to) : '') + ' · ' + s.pax + ' pax</small></span>'
                + '<span class="qp-figs"><span>Total<b>' + money(s.total) + '</b></span><span>Paid<b>' + money(s.paid) + '</b></span><span class="due">Due<b>' + money(s.due) + '</b></span></span></button>';
        });
        guestsEl.innerHTML = html;
        if (hit.r.stays.length === 1) choose(hit.r.stays[0].id, hit.r);
        else if (stayId && !hit.r.stays.some(function (s) { return String(s.id) === String(stayId); })) wait();
    }

    function choose(id, room) {
        var hit = room || (findRoom(roomId) || {}).r, s = hit && hit.stays.filter(function (x) { return String(x.id) === String(id); })[0];
        if (!s) return;
        if (String(stayId) !== String(id)) {
            stayId = s.id;
            point(Object.assign({}, s.pay, { cap: false, label: 'due now', what: 'what is due' }));
        }
        modalEl.classList.remove('qp-wait'); submit.disabled = false;
        guestsEl.querySelectorAll('[data-qp-stay]').forEach(function (b) {
            var on = String(b.dataset.qpStay) === String(id);
            b.classList.toggle('on', on); b.setAttribute('aria-pressed', on);
            b.querySelector('i').className = 'bi ' + (on ? 'bi-check-circle-fill' : 'bi-circle');
        });
    }

    document.addEventListener('click', function (e) {
        var open = e.target.closest('[data-quickpay-open]');
        if (open) { e.preventDefault(); begin(); bootstrap.Modal.getOrCreateInstance(modalEl).show(); return; }
        if (!quick || !pick.contains(e.target)) return;
        var chip = e.target.closest('[data-qp-b]'), cell = e.target.closest('[data-qp-room]'), guest = e.target.closest('[data-qp-stay]');
        if (chip) { building = chip.dataset.qpB; draw(); }
        else if (cell) { if (String(roomId) !== String(cell.dataset.qpRoom)) { stayId = null; wait(); } roomId = cell.dataset.qpRoom; draw(); showRoom(roomId); }
        else if (guest) { choose(guest.dataset.qpStay); }
    });
    searchEl.addEventListener('input', draw);
    searchEl.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });   // Enter must not submit the payment form
    modalEl.addEventListener('shown.bs.modal', function () { if (quick) searchEl.focus(); });
    modalEl.addEventListener('hidden.bs.modal', end);
});
</script>
