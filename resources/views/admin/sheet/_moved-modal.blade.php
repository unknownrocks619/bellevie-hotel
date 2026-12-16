{{-- "Moved" on a removed-row warning: which room did the guest go to? Opened by any [data-moved] button; one script for the page. --}}
<div class="modal fade cs-modal" id="sxMoved" tabindex="-1" aria-labelledby="sxMovedTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form method="POST" class="modal-content">
            @csrf
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="sxMovedTitle">Where did they move?</h5>
                    <div class="cs-small cs-muted" id="mvWho">Loading…</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mv-hint" id="mvHint" hidden></div>
                <div class="row g-3">
                    <div class="col-md-4"><label class="cs-l" for="mvB">Building</label><select id="mvB" class="form-select"></select></div>
                    <div class="col-md-4"><label class="cs-l" for="mvF">Floor</label><select id="mvF" class="form-select"></select></div>
                    <div class="col-md-4"><label class="cs-l" for="mvR">Room</label><select id="mvR" name="to_room_id" class="form-select" required></select></div>
                    <div class="col-md-4"><label class="cs-l" for="mvOn">Moved on</label><input type="date" id="mvOn" name="moved_on" class="form-control" required></div>
                    <div class="col-md-8"><label class="cs-l" for="mvNote">Note <span class="cs-muted">(optional)</span></label><input type="text" id="mvNote" name="note" maxlength="200" class="form-control" placeholder="e.g. air conditioning not working"></div>
                </div>
                <div class="mv-money" id="mvMoney" hidden>
                    <div class="fw-semibold mb-1">The new room shows different amounts</div>
                    <table class="mv-t"><thead><tr><th></th><th>Resto</th><th>Laundry</th><th>Other</th><th>Paid</th></tr></thead><tbody id="mvRows"></tbody></table>
                    <label class="mv-opt"><input type="radio" name="amounts" value="carried"> <span><b>Same money, carried over.</b> Use the new room's amounts; anything it leaves empty is kept.</span></label>
                    <label class="mv-opt"><input type="radio" name="amounts" value="added"> <span><b>Extra, spent after the move.</b> Add them to the old amounts.</span></label>
                </div>
                <div class="cs-small cs-muted mt-3">The stay continues from its first arrival date with its charges and payments, and the old room becomes free. Nothing is written back to the Google Sheet.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="cs-btn" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="cs-btn dark" id="mvSave" disabled><i class="bi bi-arrow-left-right"></i> Record the move</button>
            </div>
        </form>
    </div>
</div>
<style>
    #sxMoved .mv-hint { background:#ECFDF5; border:1px solid #A7F3D0; color:#065F46; border-radius:9px; padding:9px 12px; font-size:13px; margin-bottom:14px; }
    #sxMoved .mv-money { background:#FFFBF1; border:1px solid #F5D79E; border-radius:9px; padding:11px 13px; margin-top:16px; font-size:13px; }
    #sxMoved .mv-t { width:100%; margin-bottom:8px; } #sxMoved .mv-t th, #sxMoved .mv-t td { text-align:right; padding:3px 6px; } #sxMoved .mv-t tr > :first-child { text-align:left; }
    #sxMoved .mv-opt { display:flex; gap:8px; align-items:flex-start; padding:3px 0; cursor:pointer; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('sxMoved'), form = el.querySelector('form'), data = null, request = 0;
    var $id = function (i) { return document.getElementById(i); };
    var b = $id('mvB'), f = $id('mvF'), r = $id('mvR');
    var esc = function (t) { return String(t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
    var currency = @json(\App\Models\Setting::get('currency_symbol', '$'));
    var fill = function (sel, rows, ph) { sel.innerHTML = '<option value="">' + ph + '</option>' + rows.join(''); sel.disabled = !rows.length; };
    var find = function (list, id) { return (list || []).filter(function (x) { return String(x.id) === String(id); })[0]; };

    function floors() { var bd = find(data.buildings, b.value); fill(f, bd ? bd.floors.map(function (x) { return '<option value="' + x.id + '">' + esc(x.name) + '</option>'; }) : [], 'Choose floor…'); rooms(); }
    function rooms() {
        var bd = find(data.buildings, b.value), fl = bd && find(bd.floors, f.value);
        fill(r, fl ? fl.rooms.map(function (x) {
            var off = x.state === 'taken' || x.state === 'blocked';
            var note = x.state === 'same' ? ' · same guest' : x.state === 'taken' ? ' · ' + x.note : x.state === 'blocked' ? ' · blocked' : '';
            return '<option value="' + x.id + '"' + (off ? ' disabled' : '') + '>' + esc(x.number + note) + '</option>';
        }) : [], 'Choose room…');
        picked();
    }
    function picked() {
        var same = data && data.same[r.value];
        $id('mvSave').disabled = !r.value;
        $id('mvMoney').hidden = !(same && same.choose);
        form.querySelectorAll('[name=amounts]').forEach(function (x) { x.checked = false; x.required = !!(same && same.choose); });
        if (same && same.arrival > data.arrival) $id('mvOn').value = same.arrival;
        if (same && same.choose) {
            var line = function (label, v) { return '<tr><td>' + label + '</td>' + ['resto', 'laundry', 'other', 'paid'].map(function (k) { return '<td>' + (v[k] ? currency + v[k].toFixed(2) : '–') + '</td>'; }).join('') + '</tr>'; };
            $id('mvRows').innerHTML = line('Old room ' + esc(data.room), data.old) + line('New room', same);
        }
    }
    function choose(roomId) {
        data.buildings.forEach(function (bd) { bd.floors.forEach(function (fl) { fl.rooms.forEach(function (x) {
            if (x.id === roomId) { b.value = bd.id; floors(); f.value = fl.id; rooms(); r.value = x.id; picked(); }
        }); }); });
    }
    b.addEventListener('change', floors); f.addEventListener('change', rooms); r.addEventListener('change', picked);

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-moved]'); if (!btn) return;
        var mine = ++request;
        form.reset(); form.action = btn.dataset.action; data = null;
        $id('mvWho').textContent = 'Loading…'; $id('mvHint').hidden = true; $id('mvMoney').hidden = true; $id('mvSave').disabled = true;
        fill(b, [], 'Choose building…'); fill(f, [], 'Choose floor…'); fill(r, [], 'Choose room…');
        bootstrap.Modal.getOrCreateInstance(el).show();
        fetch(btn.dataset.moved, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (res) { if (!res.ok) throw new Error(res.status); return res.json(); })
            .then(function (d) {
                if (mine !== request) return;
                data = d;
                $id('mvWho').textContent = d.guest + ' · was in ' + d.room;
                var on = $id('mvOn'); on.min = d.arrival; on.max = @json(today()->toDateString()); on.value = d.moved_on;
                fill(b, d.buildings.map(function (x) { return '<option value="' + x.id + '">' + esc(x.name) + '</option>'; }), 'Choose building…');
                if (d.suggested) { choose(d.suggested); $id('mvHint').textContent = 'The sheet now shows this guest in another room, so it is already picked.'; $id('mvHint').hidden = false; }
            })
            .catch(function () { if (mine === request) $id('mvWho').textContent = 'Could not load the rooms. Reload the page and try again.'; });
    });
});
</script>
