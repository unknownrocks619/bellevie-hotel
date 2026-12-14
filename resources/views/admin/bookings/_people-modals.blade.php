{{-- Dialogs for the people on a booking (add, edit contact details) and the date-tile pickers. --}}
@php $roomOptions = fn ($sel = null) => $rooms->map(fn ($r) => '<option value="' . $r->id . '" data-price="' . $r->price_per_night . '"' . ($sel == $r->id ? ' selected' : '') . '>' . e($r->name . ($rooms->where('name', $r->name)->count() > 1 && $r->room_number ? ' (' . $r->room_number . ')' : '') . ' — ' . $currency . ' ' . number_format((float) $r->price_per_night, 2) . '/night') . '</option>')->join(''); @endphp

@if($canPeople)
<div class="modal fade" id="addPersonModal" tabindex="-1" aria-labelledby="addPersonTitle" aria-hidden="true">
    <div class="modal-dialog"><form method="POST" action="{{ route('admin.bookings.people.store', $booking) }}" class="modal-content">@csrf
        <div class="modal-header"><h5 class="modal-title" id="addPersonTitle">Add a person</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <div class="row g-2">
                <div class="col-6"><label class="form-label small">First name *</label><input name="first_name" class="form-control form-control-sm" required value="{{ old('first_name') }}"></div>
                <div class="col-6"><label class="form-label small">Last name</label><input name="last_name" class="form-control form-control-sm" value="{{ old('last_name') }}"></div>
                <div class="col-6"><label class="form-label small">Email</label><input type="email" name="email" class="form-control form-control-sm" value="{{ old('email') }}"></div>
                <div class="col-6"><label class="form-label small">Phone</label><input name="phone" class="form-control form-control-sm" value="{{ old('phone') }}"></div>
                <div class="col-12"><label class="form-label small">Room *</label><select name="room_id" class="form-select form-select-sm" required data-rate-target="#addPersonRate"><option value="">— Select a room —</option>{!! $roomOptions(old('room_id')) !!}</select></div>
                <div class="col-6"><label class="form-label small">Check-in *</label><input name="check_in" class="form-control form-control-sm js-fp" required value="{{ old('check_in', $booking->check_in->toDateString()) }}"></div>
                <div class="col-6"><label class="form-label small">Check-out *</label><input name="check_out" class="form-control form-control-sm js-fp" required value="{{ old('check_out', $booking->check_out->toDateString()) }}"></div>
                <div class="col-4"><label class="form-label small">Adults</label><input type="number" name="adults" min="1" class="form-control form-control-sm" value="{{ old('adults', 1) }}"></div>
                <div class="col-4"><label class="form-label small">Children</label><input type="number" name="children" min="0" class="form-control form-control-sm" value="{{ old('children', 0) }}"></div>
                <div class="col-4"><label class="form-label small">Rate / night</label><input type="number" step="0.01" min="0" name="price_per_night" id="addPersonRate" class="form-control form-control-sm" placeholder="Room price" value="{{ old('price_per_night') }}"></div>
            </div>
            <div class="bk-small bk-muted mt-2">The room must be free on these dates. The nights and amount are added to the booking's total and the super admin is told. The invoice stays one for the whole booking.</div>
        </div>
        <div class="modal-footer"><button type="button" class="bk-btn" data-bs-dismiss="modal">Cancel</button><button class="bk-btn gold"><i class="bi bi-person-plus"></i>Add person</button></div>
    </form></div>
</div>

<div class="modal fade" id="editPersonModal" tabindex="-1" aria-labelledby="editPersonTitle" aria-hidden="true">
    <div class="modal-dialog"><form method="POST" id="editPersonForm" class="modal-content">@csrf @method('PATCH')
        <div class="modal-header"><h5 class="modal-title" id="editPersonTitle">Edit person</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <div class="row g-2">
                <div class="col-6"><label class="form-label small">First name *</label><input name="first_name" id="epFirst" class="form-control form-control-sm" required></div>
                <div class="col-6"><label class="form-label small">Last name</label><input name="last_name" id="epLast" class="form-control form-control-sm"></div>
                <div class="col-6"><label class="form-label small">Email <span id="epEmailReq"></span></label><input type="email" name="email" id="epEmail" class="form-control form-control-sm"></div>
                <div class="col-6"><label class="form-label small">Phone</label><input name="phone" id="epPhone" class="form-control form-control-sm"></div>
                <div class="col-6"><label class="form-label small">Adults</label><input type="number" name="adults" id="epAdults" min="1" class="form-control form-control-sm"></div>
                <div class="col-6"><label class="form-label small">Children</label><input type="number" name="children" id="epChildren" min="0" class="form-control form-control-sm"></div>
            </div>
        </div>
        <div class="modal-footer"><button type="button" class="bk-btn" data-bs-dismiss="modal">Cancel</button><button class="bk-btn gold"><i class="bi bi-check2"></i>Save</button></div>
    </form></div>
</div>
@endif

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Date tiles: a calendar opens under the tile; the new date is saved as soon as it is chosen.
    document.querySelectorAll('form[data-date-form]').forEach(function (form) {
        var inputs = {};
        form.querySelectorAll('input.bk-fp').forEach(function (i) { inputs[i.name] = i; });
        function day(v) { return new Date(v + 'T00:00:00'); }
        function plus(v, n) { var d = day(v); d.setDate(d.getDate() + n); return d; }
        var stayNights = Math.max(1, Math.round((day(inputs.check_out.value) - day(inputs.check_in.value)) / 86400000));   // the stay's length when the page loaded
        form.querySelectorAll('[data-date-tile]').forEach(function (tile) {
            var field = tile.dataset.dateTile, input = inputs[field];
            var fp = flatpickr(input, {
                dateFormat: 'Y-m-d', defaultDate: input.value, positionElement: tile, clickOpens: false, disableMobile: true,
                onOpen: function (sel, str, inst) {
                    // Check-in is free: pick any date. Check-out can't be on or before check-in.
                    if (field === 'check_out') inst.set('minDate', plus(inputs.check_in.value, 1));
                },
                onChange: function (sel, str) {
                    if (!str || str === input.dataset.original) return;
                    // Check-in moved on or past check-out: keep the length of the stay, so check-out follows.
                    if (field === 'check_in' && day(str) >= day(inputs.check_out.value)) {
                        var d = plus(str, stayNights), pad = function (n) { return (n < 10 ? '0' : '') + n; };
                        inputs.check_out.value = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
                    }
                    form.submit();
                }
            });
            tile.addEventListener('click', function () { fp.open(); });
        });
    });

    // Rooms: picking one fills the rate with the room's list price.
    document.querySelectorAll('select[data-rate-target]').forEach(function (sel) {
        sel.addEventListener('change', function () {
            var o = sel.options[sel.selectedIndex], t = document.querySelector(sel.dataset.rateTarget);
            if (o && o.dataset.price && t) t.value = o.dataset.price;
        });
    });
    document.querySelectorAll('.js-fp').forEach(function (el) { flatpickr(el, { dateFormat: 'Y-m-d' }); });

    document.querySelectorAll('[data-edit-person]').forEach(function (b) {
        b.addEventListener('click', function () {
            var d = b.dataset;
            document.getElementById('editPersonForm').action = d.action;
            document.getElementById('epFirst').value = d.first; document.getElementById('epLast').value = d.last;
            var em = document.getElementById('epEmail'), ph = document.getElementById('epPhone');
            em.value = d.email; em.placeholder = d.emailPh; ph.value = d.phone; ph.placeholder = d.phonePh;
            document.getElementById('epAdults').value = d.adults; document.getElementById('epChildren').value = d.children;
            document.getElementById('epEmailReq').textContent = d.primary === '1' ? '(required: primary contact)' : '';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('editPersonModal')).show();
        });
    });

    // ---- Inline stay editor (pencil on a Payment-card line) ----
    var curSym = @json($currency);
    function fmtMoney(v) { return curSym + ' ' + (Math.round(v * 100) / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function dayNum(v) { return Math.round(new Date(v + 'T00:00:00').getTime() / 86400000); }
    document.querySelectorAll('tr[data-stay-form]').forEach(function (row) {
        var id = row.dataset.stayForm, view = row.previousElementSibling;   // the same person's read-only line sits just above
        var f = {}; row.querySelectorAll('[data-f]').forEach(function (el) { f[el.dataset.f] = el; });
        var errBox = row.querySelector('[data-stay-errors]');
        var start = {};
        function snapshot() { Object.keys(f).forEach(function (k) { start[k] = f[k].value; }); }
        snapshot();
        function live() {
            var n = Math.max(0, dayNum(f.check_out.value) - dayNum(f.check_in.value)), rate = parseFloat(f.price_per_night.value) || 0;
            row.querySelector('[data-live-nights]').textContent = n + (n === 1 ? ' night' : ' nights');
            row.querySelector('[data-live-rate]').textContent = fmtMoney(rate);
            row.querySelector('[data-live-amount]').textContent = fmtMoney(n * rate);
        }
        var rowNights = Math.max(1, dayNum(start.check_out) - dayNum(start.check_in));
        ['check_in', 'check_out'].forEach(function (k) {
            if (f[k].readOnly) return;
            flatpickr(f[k], { dateFormat: 'Y-m-d', disableMobile: true, allowInput: false, onChange: function (sel, str) {
                // Check-in on or past check-out: check-out follows, keeping the stay's length.
                if (k === 'check_in' && f.check_out._flatpickr && dayNum(str) >= dayNum(f.check_out.value)) {
                    var d = new Date(str + 'T00:00:00'); d.setDate(d.getDate() + rowNights);
                    f.check_out._flatpickr.setDate(d, false);
                }
                live();
            } });
        });
        f.room_id.addEventListener('change', function () {
            var o = f.room_id.options[f.room_id.selectedIndex];
            if (o && o.dataset.price) f.price_per_night.value = o.dataset.price;   // the new room's list price (editable)
            live();
        });
        f.price_per_night.addEventListener('input', live);
        function open() {
            view.hidden = true; row.hidden = false; errBox.textContent = '';
            (f.room_id.disabled ? f.check_in.readOnly ? f.price_per_night : f.check_in : f.room_id).focus();
        }
        function close() {
            Object.keys(f).forEach(function (k) { f[k].value = start[k]; if (f[k]._flatpickr) f[k]._flatpickr.setDate(start[k], false); });
            live(); row.hidden = true; view.hidden = false;
        }
        var busy = false;
        function save() {
            if (busy) return; busy = true; errBox.textContent = '';
            var btn = row.querySelector('[data-stay-save]'); btn.disabled = true;
            var body = new URLSearchParams(); body.set('_method', 'PATCH');
            Object.keys(f).forEach(function (k) { body.set(k, f[k].value); });
            fetch(row.dataset.url, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]') ? document.querySelector('meta[name=csrf-token]').content : '', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString()
            }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, status: r.status, j: j }; }); }).then(function (res) {
                if (res.ok) {
                    sessionStorage.setItem('bkReturn', JSON.stringify({ y: window.scrollY, id: id }));
                    location.reload();
                    return;
                }
                var msgs = [];
                if (res.j && res.j.errors) Object.keys(res.j.errors).forEach(function (k) { msgs = msgs.concat(res.j.errors[k]); });
                else msgs.push((res.j && res.j.message) || ('Could not save (' + res.status + ').'));
                errBox.textContent = msgs.join(' ');
                busy = false; btn.disabled = false;
            }).catch(function () { errBox.textContent = 'Could not reach the server. Try again.'; busy = false; btn.disabled = false; });
        }
        row.querySelector('[data-stay-save]').addEventListener('click', save);
        row.querySelector('[data-stay-cancel]').addEventListener('click', close);
        row.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { e.preventDefault(); close(); }
            else if (e.key === 'Enter' && e.target.tagName !== 'BUTTON') { e.preventDefault(); save(); }
        });
        row._open = function () { if (row.hidden) open(); row.scrollIntoView({ block: 'center', behavior: 'smooth' }); };
    });
    // Pencils: open the editor on the same tab, or on Stay and guests when this tab has none (Overview).
    document.querySelectorAll('[data-stay-edit]').forEach(function (b) {
        b.addEventListener('click', function () {
            var id = b.dataset.stayEdit, pane = b.closest('[data-pane]');
            var row = pane && pane.querySelector('tr[data-stay-form="' + id + '"]');
            if (!row) { if (window.bkShowTab) window.bkShowTab('stay'); row = document.querySelector('#pane-stay tr[data-stay-form="' + id + '"]'); }
            if (row && row._open) row._open();
        });
    });
    // after a save the page reloads: put the scroll back where it was
    try {
        var back = JSON.parse(sessionStorage.getItem('bkReturn') || 'null');
        if (back) { sessionStorage.removeItem('bkReturn'); requestAnimationFrame(function () { window.scrollTo(0, back.y); }); }
    } catch (e) {}
    @if($errors->hasAny(['first_name', 'email', 'room_id', 'check_out']) && old('first_name') && !old('_method'))
    bootstrap.Modal.getOrCreateInstance(document.getElementById('addPersonModal')).show();
    @endif
});
</script>
<style>
    .bk-pencil { border:0; background:transparent; color:var(--ink3); width:26px; height:26px; border-radius:7px; margin-left:4px; padding:0; line-height:1; vertical-align:middle; }
    .bk-pencil:hover, .bk-pencil:focus-visible { background:#FBF6E6; color:var(--gold7); outline:none; }
    .bk-rows td.bk-stay-edit { text-align:left; white-space:normal; background:#FBF9F2; border:1px solid var(--line); border-radius:10px; padding:12px 14px; }
    .bk-btn.icon.sm { width:32px; padding:0; justify-content:center; }
    .bk-tile { display:block; width:100%; background:transparent; border:1px dashed transparent; border-radius:10px; padding:4px 6px; margin:-4px -6px; cursor:pointer; text-align:left; color:inherit; }
    .bk-tile.text-end { text-align:right; }
    .bk-tile:hover, .bk-tile:focus-visible { border-color:var(--gold); background:#FBF6E6; outline:none; }
    .bk-tile .k { font-size:.7rem; color:var(--ink3); text-transform:uppercase; letter-spacing:.05em; }
    .bk-tile .k i { color:var(--gold); margin-left:3px; }
    .bk-tile .v { font-family:Georgia,'Times New Roman',serif; font-size:1.45rem; font-weight:600; color:#0D1B2A; line-height:1.2; margin-top:4px; }
    .bk-fp { position:absolute; width:1px; height:1px; opacity:0; pointer-events:none; padding:0; border:0; }
    .bk-person.multi { border:1px solid var(--line); border-radius:12px; padding:12px 14px; margin-bottom:14px; }
    .bk-person.multi .bk-room { margin-top:12px; }
    .bk-person:not(.multi) + .bk-person { margin-top:14px; }
    .bk-pp.sep { padding-bottom:12px; margin-bottom:12px; border-bottom:1px dashed var(--line2); }
    @media (max-width:575px) { .bk-tile .v { font-size:1.1rem; white-space:nowrap; } }
</style>
