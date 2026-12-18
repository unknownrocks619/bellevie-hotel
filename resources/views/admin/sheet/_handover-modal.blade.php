{{-- Daily Sheet → Hand over (permission sheet.handover). The dialog, its styles and its script; the button sits next to New check-in in index.blade.php.
     Two lists, chosen at the top (Restaurant = the guests, the default; Housekeeping = a status for every room). The list comes from HandoverController::list,
     Print records the print (store) and then opens the recorded list on the print page (show) in a hidden frame. --}}
<style>
    #csHandover .ho-bar { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
    #csHandover .ho-chip { display:inline-flex; align-items:center; gap:6px; height:32px; padding:0 13px; border-radius:999px; border:1px solid var(--line2); background:#fff; color:var(--ink); font-size:.82rem; font-weight:500; cursor:pointer; }
    #csHandover .ho-chip:hover { border-color:#cfd4da; background:#FCFCFD; }
    #csHandover .ho-chip.on { background:var(--navy); border-color:var(--navy); color:#fff; }
    #csHandover .ho-chip .n { font-size:.72rem; opacity:.75; font-weight:600; }
    #csHandover .ho-tools { display:flex; align-items:center; justify-content:space-between; gap:10px; flex-wrap:wrap; margin:12px 0 8px; }
    #csHandover .ho-sec { margin-bottom:18px; }
    #csHandover .ho-bname { font-size:.74rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase; color:var(--gold7); margin-bottom:5px; }
    #csHandover table.ho-t { width:100%; border-collapse:collapse; font-size:.84rem; table-layout:fixed; }
    #csHandover table.ho-t th, #csHandover table.ho-t td { border:1px solid #1f2937; padding:5px 9px; }
    #csHandover table.ho-t th { background:#F3F4F6; font-weight:700; white-space:nowrap; }
    #csHandover table.ho-t td.c, #csHandover table.ho-t th.c { text-align:center; }
    #csHandover table.ho-t td.k, #csHandover table.ho-t th.k { width:34px; text-align:center; padding:5px 4px; }
    #csHandover table.ho-t tr.off td { color:#9CA3AF; text-decoration:line-through; background:#FAFAFA; }
    #csHandover table.ho-t tr.off td.k, #csHandover table.ho-t tr.off td.c:not(.pax) { text-decoration:none; }
    #csHandover table.ho-t td.nm { font-weight:600; text-transform:uppercase; }
    #csHandover table.ho-t td.nm .tag { font-weight:500; text-transform:none; font-size:.72rem; margin-left:6px; padding:1px 7px; border-radius:999px; background:#EFF6FF; color:#1D4ED8; white-space:nowrap; text-decoration:none; display:inline-block; }
    #csHandover table.ho-t td.nm .tag.grey { background:#F3F4F6; color:#4B5563; }
    #csHandover table.ho-t tr.tot td { background:#FBF6E6; font-weight:700; }
    #csHandover table.ho-t tr.tot2 td { background:#FAFAFA; font-weight:600; color:#4B5563; }
    #csHandover table.ho-t tr.grand td { background:#E8EDF3; font-weight:700; }
    #csHandover .ho-past table { width:100%; font-size:.82rem; border-collapse:collapse; } #csHandover .ho-past th { font-size:.72rem; text-transform:uppercase; letter-spacing:.04em; color:var(--ink3); text-align:left; padding:6px 8px; border-bottom:1px solid var(--line); }
    #csHandover .ho-past td { padding:7px 8px; border-bottom:1px solid var(--line); } #csHandover .ho-past .r { text-align:right; }
    #csHandover .ho-note { font-size:.78rem; color:var(--ink2); }
    #csHandover input[type=checkbox] { cursor:pointer; }
    #csHandover .ho-seg { display:inline-flex; padding:3px; gap:3px; border-radius:11px; background:#F3F4F6; border:1px solid var(--line2); margin-bottom:12px; }
    #csHandover .ho-seg button { display:inline-flex; align-items:center; gap:7px; height:34px; padding:0 18px; border:0; border-radius:8px; background:transparent; color:var(--ink2); font-size:.86rem; font-weight:600; cursor:pointer; }
    #csHandover .ho-seg button:hover { color:var(--ink); }
    #csHandover .ho-seg button.on { background:#fff; color:var(--navy); box-shadow:0 1px 3px rgba(15,23,42,.18); }
    #csHandover .ho-occ { float:right; color:var(--ink); letter-spacing:.02em; }
    #csHandover .ho-cnt { font-size:.76rem; color:var(--ink2); margin:-2px 0 7px; }
    #csHandover table.ho-g { table-layout:auto; margin-bottom:10px; font-size:.8rem; }
    #csHandover table.ho-g th, #csHandover table.ho-g td { padding:3px 7px; }
    #csHandover table.ho-g th { font-size:.7rem; }
    #csHandover table.ho-g td { white-space:nowrap; }
    #csHandover table.ho-g td { font-weight:700; font-style:italic; }
    #csHandover table.ho-g td.none { border:0; }
    #csHandover table.ho-g td.co { background:#BDD7EE; }
    #csHandover table.ho-g .gs { border-left:2px solid #1f2937; }
</style>

<div class="modal fade cs-modal" id="csHandover" tabindex="-1" aria-labelledby="csHandoverTitle" aria-hidden="true"
     data-list="{{ route('admin.sheet.handover.list') }}" data-store="{{ route('admin.sheet.handover.store') }}" data-history="{{ route('admin.sheet.handover.history') }}">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content" style="border-radius:14px;">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="csHandoverTitle" style="font-size:1rem;">Hand over</h5>
                    <div class="cs-small cs-muted" id="hoSub">Guests in the house on <b id="hoDate">{{ today()->format('d/m/Y') }}</b>, to print for the next shift</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="ho-seg" id="hoKinds" role="group" aria-label="Which list to print">
                    <button type="button" class="on" data-ho-kind="restaurant" aria-pressed="true"><i class="bi bi-cup-hot"></i>Restaurant</button>
                    <button type="button" data-ho-kind="housekeeping" aria-pressed="false"><i class="bi bi-house-door"></i>Housekeeping</button>
                </div>
                <div class="ho-bar" id="hoChips" role="group" aria-label="Building"></div>
                <div class="ho-tools" id="hoTools">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <button type="button" class="cs-btn sm" id="hoAll"><i class="bi bi-check2-square"></i>Select all</button>
                        <button type="button" class="cs-btn sm" id="hoNone"><i class="bi bi-square"></i>Deselect all</button>
                        <span class="cs-small cs-muted" id="hoCount"></span>
                    </div>
                    <label class="form-check cs-small mb-0 d-flex align-items-center gap-2" style="cursor:pointer;" title="Also list the bookings whose arrival date has passed and who are not checked in, and the guests who checked out today: everything today's Daily Sheet shows">
                        <input type="checkbox" class="form-check-input m-0" id="hoEverything"> Everything on the Daily Sheet
                    </label>
                </div>
                <div id="hoList"><div class="cs-empty"><div class="ic"><i class="bi bi-hourglass-split"></i></div>Loading…</div></div>
                <div class="alert alert-danger py-2 mt-2 mb-0" id="hoError" hidden></div>
                <div class="ho-past mt-3" id="hoPast" hidden>
                    <div class="cs-h" style="padding:8px 0;border-bottom:1px solid var(--line);"><h2><i class="bi bi-clock-history"></i>Past hand-overs</h2></div>
                    <div id="hoPastBody"></div>
                </div>
            </div>
            <div class="modal-footer justify-content-between">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <button type="button" class="cs-btn" id="hoPastBtn"><i class="bi bi-clock-history"></i>Past hand-overs</button>
                    <span class="ho-note" id="hoDone" hidden></span>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="cs-btn" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="cs-btn gold" id="hoPrint" disabled><i class="bi bi-printer"></i><span>Print</span></button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var M = document.getElementById('csHandover'); if (!M) return;
    var $ = function (id) { return document.getElementById(id); };
    var csrf = (document.querySelector('meta[name=csrf-token]') || {}).content || '';
    var S = { kind: 'restaurant', rows: [], blocks: [], statuses: {}, weekday: '', date: '', buildings: [], states: {}, building: 'all', everything: false, off: {}, ready: false, saving: false, seq: 0 };
    var COLS = '<colgroup><col style="width:36px"><col style="width:76px"><col><col style="width:62px"><col style="width:108px"><col style="width:112px"></colgroup>';   // the same columns in every table, so the totals line up
    var TAG = { in_house: null, arriving: null, not_arrived: null, left: ['Checked out', 'grey'] };   // arriving / not arrived carry no label: OCC 0 and the "not in the house" total say it

    function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }
    function shown() { return S.building === 'all' ? S.rows : S.rows.filter(function (r) { return r.building_id === S.building; }); }
    function picked(rows) { return rows.filter(function (r) { return !S.off[r.id]; }); }
    function sum(rows) {
        var t = { rooms: 0, pax: 0, others: 0, othersPax: 0 };
        rows.forEach(function (r) { if (r.state === 'in_house') { t.rooms++; t.pax += r.pax; } else { t.others++; t.othersPax += r.pax; } });
        return t;
    }

    // the totals rows of a list of ticked guests: occupied rooms and their pax, and (apart) the ticked ones who are not in the house yet or any more
    function totalRows(rows, label, cls) {
        var t = sum(rows);
        var h = '<tr class="' + (cls || 'tot') + '"><td class="k"></td><td colspan="2">' + label + '</td><td class="c">' + t.rooms + '</td><td class="c pax">' + t.pax + '</td><td></td></tr>';
        if (t.others) {
            var kinds = [];
            rows.forEach(function (r) { if (r.state !== 'in_house' && kinds.indexOf(S.states[r.state]) < 0) kinds.push(S.states[r.state]); });
            h += '<tr class="tot2"><td class="k"></td><td colspan="2">NOT IN THE HOUSE: ' + esc(kinds.join(' / ').toUpperCase()) + '</td><td class="c">' + t.others + '</td><td class="c pax">' + t.othersPax + '</td><td></td></tr>';
        }
        return h;
    }

    function section(rows, name) {
        var sel = picked(rows), all = sel.length === rows.length, none = sel.length === 0;
        var h = '<div class="ho-sec">' + (name ? '<div class="ho-bname">' + esc(name) + '</div>' : '') + '<table class="ho-t">' + COLS + '<thead><tr>'
            + '<th class="k"><input type="checkbox" data-sec="' + esc(rows[0].building_id) + '" aria-label="Select every guest of ' + esc(rows[0].building) + '"' + (all ? ' checked' : '') + (!all && !none ? ' data-mixed="1"' : '') + '></th>'
            + '<th>R.NO.</th><th>CLIENT NAME</th><th class="c">OCC</th><th class="c">NO. OF PAX</th><th>DATE FROM</th></tr></thead><tbody>';
        rows.forEach(function (r) {
            var on = !S.off[r.id], tag = TAG[r.state];
            h += '<tr class="' + (on ? '' : 'off') + '"><td class="k"><input type="checkbox" data-id="' + r.id + '" aria-label="Print room ' + esc(r.room) + '"' + (on ? ' checked' : '') + '></td>'
                + '<td>' + esc(r.room) + '</td><td class="nm">' + esc(r.name) + (tag ? '<span class="tag ' + tag[1] + '">' + esc(tag[0]) + '</span>' : '') + '</td>'
                + '<td class="c">' + (r.state === 'in_house' ? 1 : 0) + '</td><td class="c pax">' + r.pax + '</td><td>' + esc(r.from) + '</td></tr>';
        });
        return h + totalRows(sel, 'TOTAL OCCUPIED ROOMS') + '</tbody></table></div>';
    }

    // ---- Housekeeping: every room, floors side by side (three to a row, like the Excel sheet), CHECK OUT shaded
    function hkShown() { return S.building === 'all' ? S.blocks : S.blocks.filter(function (b) { return b.id === S.building; }); }
    function hkGrid(floors) {
        var n = floors.length, deepest = Math.max.apply(null, floors.map(function (f) { return f.rooms.length; }));
        var h = '<table class="ho-t ho-g" style="width:' + (100 * n / 3).toFixed(2) + '%"><colgroup>';
        floors.forEach(function () { h += '<col style="width:' + (40 / n).toFixed(3) + '%"><col style="width:' + (60 / n).toFixed(3) + '%">'; });
        h += '</colgroup><thead><tr>';
        floors.forEach(function (f, i) { h += '<th' + (i ? ' class="gs"' : '') + '>ROOM NO.</th><th>STATUS</th>'; });
        h += '</tr></thead><tbody>';
        for (var k = 0; k < deepest; k++) {
            h += '<tr>';
            floors.forEach(function (f, i) {
                var r = f.rooms[k];
                if (!r) { h += '<td class="none"></td><td class="none"></td>'; return; }
                h += '<td' + (i ? ' class="gs"' : '') + '>' + esc(r.room) + '</td><td' + (r.status === 'checkout' ? ' class="co"' : '') + '>' + esc(S.statuses[r.status] || r.status) + '</td>';
            });
            h += '</tr>';
        }
        return h + '</tbody></table>';
    }
    function hkRender() {
        var all = S.blocks.reduce(function (n, b) { return n + b.occupancy; }, 0);
        var chips = '<button type="button" class="ho-chip' + (S.building === 'all' ? ' on' : '') + '" data-b="all" title="Rooms with a client">All buildings <span class="n">' + all + '</span></button>';
        S.buildings.forEach(function (b) {
            var blk = S.blocks.filter(function (x) { return x.id === b.id; })[0];
            chips += '<button type="button" class="ho-chip' + (S.building === b.id ? ' on' : '') + '" data-b="' + b.id + '" title="Rooms with a client">' + esc(b.name) + ' <span class="n">' + (blk ? blk.occupancy : 0) + '</span></button>';
        });
        $('hoChips').innerHTML = chips;

        var blocks = hkShown(), h = '';
        if (!blocks.length) {
            h = '<div class="cs-empty"><div class="ic"><i class="bi bi-door-closed"></i></div><h3>No rooms to list</h3><div>Add the rooms of the building in Buildings &amp; rooms first.</div></div>';
        } else {
            h = '<div class="cs-small mb-2">Room status for <b>' + esc(S.weekday) + ' ' + esc(S.date) + '</b>: CLIENT is a guest staying on, CHECK OUT a room being left today, EMPTY nobody in it.</div>';
            blocks.forEach(function (b) {
                h += '<div class="ho-sec"><div class="ho-bname">' + esc(b.name) + '<span class="ho-occ">OCCUPANCY: ' + b.occupancy + '</span></div>'
                    + '<div class="ho-cnt">Being checked out: ' + b.checkout + ' · Empty: ' + b.empty + '</div>';
                for (var i = 0; i < b.floors.length; i += 3) h += hkGrid(b.floors.slice(i, i + 3));
                h += '</div>';
            });
        }
        $('hoList').innerHTML = h;
        var btn = $('hoPrint'); btn.disabled = !blocks.length || S.saving;
        btn.querySelector('span').textContent = 'Print room status';
    }

    // what depends on the list chosen at the top: the switch itself, the tools row (select / deselect, everything: Restaurant only) and the sub title
    function chrome() {
        $('hoKinds').querySelectorAll('[data-ho-kind]').forEach(function (b) { var on = b.dataset.hoKind === S.kind; b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
        $('hoTools').hidden = S.kind !== 'restaurant';
        var d = esc(S.date || '{{ today()->format('d/m/Y') }}');
        $('hoSub').innerHTML = S.kind === 'housekeeping'
            ? 'Every room on <b>' + d + '</b>: CLIENT, EMPTY or CHECK OUT, to print for housekeeping'
            : 'Guests in the house on <b>' + d + '</b>, to print for the next shift';
    }

    function render() {
        chrome();
        if (S.kind === 'housekeeping') { hkRender(); return; }

        // chips: All buildings + one per active building, with how many guests each has
        var chips = '<button type="button" class="ho-chip' + (S.building === 'all' ? ' on' : '') + '" data-b="all">All buildings <span class="n">' + S.rows.length + '</span></button>';
        S.buildings.forEach(function (b) {
            var n = S.rows.filter(function (r) { return r.building_id === b.id; }).length;
            chips += '<button type="button" class="ho-chip' + (S.building === b.id ? ' on' : '') + '" data-b="' + b.id + '">' + esc(b.name) + ' <span class="n">' + n + '</span></button>';
        });
        $('hoChips').innerHTML = chips;

        var rows = shown(), h = '';
        if (!rows.length) {
            h = '<div class="cs-empty"><div class="ic"><i class="bi bi-door-closed"></i></div><h3>Nobody to list</h3><div>' + (S.building === 'all' ? 'No guest is in the house' : 'No guest is in this building') + (S.everything ? '.' : ' and nobody arrives today. Tick “Everything on the Daily Sheet” to list the rest.') + '</div></div>';
        } else {
            var groups = [], at = {};
            rows.forEach(function (r) { if (!(r.building_id in at)) { at[r.building_id] = groups.length; groups.push([]); } groups[at[r.building_id]].push(r); });
            groups.forEach(function (g) { h += section(g, S.building === 'all' ? g[0].building : ''); });
            if (groups.length > 1) h += '<table class="ho-t">' + COLS + '<tbody>' + totalRows(picked(rows), 'GRAND TOTAL OCCUPIED ROOMS', 'grand') + '</tbody></table>';
        }
        $('hoList').innerHTML = h;
        $('hoList').querySelectorAll('input[data-mixed]').forEach(function (c) { c.indeterminate = true; });

        var sel = picked(rows);
        $('hoCount').textContent = sel.length + ' of ' + rows.length + ' selected';
        var btn = $('hoPrint'); btn.disabled = !sel.length || S.saving;
        btn.querySelector('span').textContent = sel.length ? 'Print ' + plural(sel.length, 'guest', 'guests') : 'Print';
        $('hoEverything').checked = S.everything;
    }

    function fail(msg) { var e = $('hoError'); e.textContent = msg || ''; e.hidden = !msg; }

    function load() {
        fail(''); S.ready = false;
        var seq = ++S.seq, kind = S.kind;   // a late answer for the list that was left must not draw over the one on screen
        return fetch(M.dataset.list + '?kind=' + kind + (kind === 'restaurant' && S.everything ? '&everything=1' : ''), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (d) {
                if (seq !== S.seq) return;
                S.buildings = d.buildings; S.date = d.date;
                if (kind === 'housekeeping') { S.blocks = d.blocks; S.statuses = d.statuses; S.weekday = d.weekday; } else { S.rows = d.rows; S.states = d.states; }
                if (S.building !== 'all' && !S.buildings.some(function (b) { return b.id === S.building; })) S.building = 'all';
                S.ready = true; render();
            })
            .catch(function () { if (seq !== S.seq) return; $('hoList').innerHTML = '<div class="cs-empty"><div class="ic"><i class="bi bi-exclamation-triangle"></i></div>The list could not be loaded. Close this window and try again.</div>'; });
    }

    // ---- open
    document.addEventListener('click', function (e) {
        if (!e.target.closest('[data-handover-open]')) return;
        e.preventDefault();
        S.kind = 'restaurant'; S.building = 'all'; S.everything = false; S.off = {}; S.saving = false;
        chrome();
        $('hoPast').hidden = true; $('hoDone').hidden = true; fail('');
        $('hoList').innerHTML = '<div class="cs-empty"><div class="ic"><i class="bi bi-hourglass-split"></i></div>Loading…</div>';
        $('hoPrint').disabled = true; $('hoCount').textContent = '';
        bootstrap.Modal.getOrCreateInstance(M).show();
        load();
    });

    // ---- filter, tick, untick
    M.addEventListener('click', function (e) {
        var kind = e.target.closest('[data-ho-kind]');
        if (kind) {
            if (kind.dataset.hoKind === S.kind) return;
            S.kind = kind.dataset.hoKind; S.saving = false; $('hoDone').hidden = true; fail('');
            chrome(); $('hoChips').innerHTML = ''; $('hoCount').textContent = '';
            $('hoList').innerHTML = '<div class="cs-empty"><div class="ic"><i class="bi bi-hourglass-split"></i></div>Loading…</div>';
            $('hoPrint').disabled = true; load();
            return;
        }
        var chip = e.target.closest('[data-b]');
        if (chip) { S.building = chip.dataset.b === 'all' ? 'all' : parseInt(chip.dataset.b, 10); render(); return; }
        if (e.target.closest('#hoAll') || e.target.closest('#hoNone')) {
            var on = !!e.target.closest('#hoAll');
            shown().forEach(function (r) { if (on) delete S.off[r.id]; else S.off[r.id] = 1; });
            render();
        }
    });
    M.addEventListener('change', function (e) {
        var c = e.target;
        if (c.id === 'hoEverything') { S.everything = c.checked; load(); return; }
        if (c.dataset.id) { if (c.checked) delete S.off[c.dataset.id]; else S.off[c.dataset.id] = 1; render(); return; }
        if (c.dataset.sec) {
            shown().filter(function (r) { return String(r.building_id) === c.dataset.sec; }).forEach(function (r) { if (c.checked) delete S.off[r.id]; else S.off[r.id] = 1; });
            render();
        }
    });

    // ---- print: record it first (History + the Past hand-overs list), then open the recorded list in a hidden frame, which opens the print dialog
    $('hoPrint').addEventListener('click', function () {
        var hk = S.kind === 'housekeeping', ids = hk ? [] : picked(shown()).map(function (r) { return r.id; });
        if ((hk ? !hkShown().length : !ids.length) || S.saving) return;
        S.saving = true; fail(''); $('hoDone').hidden = true; render();
        fetch(M.dataset.store, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(hk ? { kind: 'housekeeping', building: S.building } : { kind: 'restaurant', building: S.building, everything: S.everything ? 1 : 0, stays: ids })
        }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); }).then(function (res) {
            if (!res.ok) { fail((res.d && (res.d.message || (res.d.errors && Object.values(res.d.errors)[0][0]))) || 'The hand-over could not be recorded, so it was not printed.'); return; }
            var f = $('hoFrame');
            if (!f) { f = document.createElement('iframe'); f.id = 'hoFrame'; f.title = 'Hand over, for printing'; f.setAttribute('aria-hidden', 'true'); f.tabIndex = -1; f.style.cssText = 'position:fixed;right:0;bottom:0;width:1px;height:1px;border:0;opacity:0;pointer-events:none;'; document.body.appendChild(f); }
            f.src = res.d.url;
            var d = $('hoDone'); d.hidden = false;
            d.innerHTML = '<i class="bi bi-check-circle" style="color:#15803D"></i> Recorded in History. <a href="' + esc(res.d.url) + '" target="_blank" rel="noopener">Print window not open? Open the page.</a>';
            if (!$('hoPast').hidden) pastLoad();
        }).catch(function () { fail('Could not reach the server, so the hand-over was not recorded or printed.'); })
          .then(function () { S.saving = false; render(); });
    });

    // ---- past hand-overs
    function pastLoad() {
        var body = $('hoPastBody'); body.innerHTML = '<div class="cs-small cs-muted py-2">Loading…</div>';
        fetch(M.dataset.history, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (d) {
                if (!d.handovers.length) { body.innerHTML = '<div class="cs-small cs-muted py-2">Nothing has been printed yet.</div>'; return; }
                var h = '<table><thead><tr><th>When</th><th>Printed by</th><th>List</th><th>Building</th><th>Totals</th><th></th></tr></thead><tbody>';
                d.handovers.forEach(function (x) {
                    h += '<tr><td>' + esc(x.when) + '</td><td>' + esc(x.by) + '</td><td>' + esc(x.kind_label) + '</td><td>' + esc(x.filter) + '</td><td>' + esc(x.summary) + '</td>'
                        + '<td class="r"><a href="' + esc(x.url) + '" target="_blank" rel="noopener">View</a></td></tr>';
                });
                body.innerHTML = h + '</tbody></table><div class="cs-hint">The last ' + d.handovers.length + ' prints, newest first. Each is also in History.</div>';
            })
            .catch(function () { body.innerHTML = '<div class="cs-small text-danger py-2">The list could not be loaded.</div>'; });
    }
    $('hoPastBtn').addEventListener('click', function () {
        var p = $('hoPast'); p.hidden = !p.hidden;
        if (!p.hidden) { pastLoad(); p.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
    });
})();
</script>
