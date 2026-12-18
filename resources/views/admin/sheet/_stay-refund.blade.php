{{--
    "Refund" for one guest stay on the Daily Sheet: money paid back. Opened by the REFUND status of the Payment status menu (any status whose
    trigger is "Refund"), through a button with data-refund='{"config","action","ref","stay"}'. It lists the guest's payments with what is left
    on each; ticking several shows their total, and the amount can't be more than that. With nothing ticked any amount can be typed.
    A reason is required, a proof is optional. Posts to admin.sheet.refunds.store (the opt-in "Refund payments" extra); errors come back in
    the "refund" bag and reopen the dialogue. Include once per page; the guest panel's button works too (it closes the panel first).
--}}
@canroute('admin.sheet.refunds.store')
@php
    $rfErr = $errors->getBag('refund');
    $rfStay = old('_refund_stay') ? \App\Models\Sheet\Stay::with('room')->find((int) old('_refund_stay')) : null;
    $rfCur = \App\Models\Setting::get('currency_symbol', '$');
    $rfMethods = \App\Services\Sheet\Refunds::methods();   // the fields Record payment asks for, worded for money going out
    $rfBanks = \App\Models\BookingPayment::banks();
    $rfMethod = old('method', 'cash');
    $rfCanSettings = auth()->user()->canRoute('admin.settings.index');
@endphp
<div class="modal fade" id="refundModal" tabindex="-1" aria-labelledby="refundTitle" aria-hidden="true" data-currency="{{ $rfCur }}">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" method="POST" action="#" enctype="multipart/form-data" id="refundForm" novalidate>
            @csrf
            <input type="hidden" name="_refund_stay" value="">
            <input type="hidden" name="_back" value="{{ request()->getRequestUri() }}">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="refundTitle"><i class="bi bi-arrow-return-left me-1" style="color:#7C3AED"></i>Refund</h5>
                    <div class="small text-muted"><span id="rfRef"></span></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body rf">
                @if($rfErr->any())
                    <div class="alert alert-danger py-2 small" role="alert"><b>The refund was not saved.</b><ul class="mb-0 ps-3">@foreach($rfErr->all() as $m)<li>{{ $m }}</li>@endforeach</ul></div>
                @endif

                <div class="rf-h"><span class="rf-hi"><i class="bi bi-receipt"></i></span><div><div class="rf-ht">Which payments is the money paid back from?</div>
                    <div class="rf-hs" id="rfPickHint">Tick one or more. Tick none to type any amount.</div></div></div>
                <div id="rfList" class="rf-list" aria-live="polite"><div class="rf-empty">Loading the payments…</div></div>
                <div class="rf-total" id="rfTotal" hidden>
                    <span><i class="bi bi-check2-square me-1"></i><span id="rfTotalWhat"></span></span>
                    <span>Can be paid back <b id="rfTotalVal"></b></span>
                </div>

                <div class="row g-3 mt-1">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold" for="rfAmount">Refund amount ({{ $rfCur }}) <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text">{{ $rfCur }}</span>
                            <input type="number" id="rfAmount" name="amount" step="0.01" min="0.01" inputmode="decimal" required class="form-control rf-amount" placeholder="0.00" autocomplete="off">
                            <button type="button" class="btn btn-outline-secondary" id="rfFull" hidden>All of it</button>
                        </div>
                        <div class="small mt-1" id="rfAmtHint"></div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold" for="rfMethod">Paid back by</label>
                        <select class="form-select" id="rfMethod" name="method">@foreach($rfMethods as $k => $mm)<option value="{{ $k }}" @selected($rfMethod === $k)>{{ $mm['label'] }}</option>@endforeach</select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold" for="rfDate">Refund date</label>
                        <input type="date" class="form-control" id="rfDate" name="refunded_on" max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}" required>
                    </div>
                    <div class="col-12" id="rfDetails">
                        @foreach($rfMethods as $mk => $md)
                            <fieldset class="rf-det" data-method="{{ $mk }}" @if($rfMethod !== $mk) hidden disabled @endif>
                                <div class="rf-dh"><span class="rf-hi"><i class="bi {{ $md['icon'] }}"></i></span><div><div class="rf-ht">{{ $md['label'] }} details</div><div class="rf-hs">{{ $md['hint'] }}</div></div></div>
                                <div class="row g-3">
                                    @foreach($md['fields'] as $fk => $f)
                                        @php $ferr = $rfErr->first("details.$fk"); $fid = 'rf_' . $mk . '_' . $fk; $fval = $rfMethod === $mk ? old("details.$fk") : null; @endphp
                                        <div class="{{ $f['type'] === 'textarea' ? 'col-12' : 'col-md-6' }}">
                                            <label class="form-label small fw-semibold" for="{{ $fid }}">{{ $f['label'] }}@if($f['required']) <span class="text-danger">*</span>@else <span class="text-muted fw-normal">· optional</span>@endif</label>
                                            @if($f['type'] === 'bank')
                                                @if($rfBanks)
                                                    <select id="{{ $fid }}" name="details[{{ $fk }}]" class="form-select {{ $ferr ? 'is-invalid' : '' }}" @if($f['required']) required @endif>
                                                        <option value="">Choose…</option>
                                                        @foreach($rfBanks as $bk)@php $lbl = \App\Models\BookingPayment::bankLabel($bk); @endphp<option value="{{ $lbl }}" @selected($fval === $lbl)>{{ $lbl }}</option>@endforeach
                                                    </select>
                                                @else
                                                    <div class="rf-nobank"><i class="bi bi-exclamation-triangle me-1"></i>No banks set up yet.@if($rfCanSettings) <a href="{{ route('admin.settings.index') }}#payments" target="_blank">Add them in Settings → Payments</a>.@else Ask an administrator to add them in Settings → Payments.@endif</div>
                                                    <input type="hidden" name="details[{{ $fk }}]" value="">
                                                @endif
                                            @elseif($f['type'] === 'textarea')
                                                <textarea id="{{ $fid }}" name="details[{{ $fk }}]" rows="2" maxlength="1000" class="form-control {{ $ferr ? 'is-invalid' : '' }}" @if($f['required']) required @endif>{{ $fval }}</textarea>
                                            @elseif($f['type'] === 'date')
                                                <input type="date" id="{{ $fid }}" name="details[{{ $fk }}]" max="{{ now()->addDays(60)->toDateString() }}" class="form-control {{ $ferr ? 'is-invalid' : '' }}" value="{{ $fval ?? now()->toDateString() }}" data-today="1" @if($f['required']) required @endif>
                                            @elseif($f['type'] === 'last4')
                                                <input id="{{ $fid }}" name="details[{{ $fk }}]" inputmode="numeric" pattern="\d{4}" maxlength="4" placeholder="1234" class="form-control {{ $ferr ? 'is-invalid' : '' }}" value="{{ $fval }}">
                                            @else
                                                <input id="{{ $fid }}" name="details[{{ $fk }}]" maxlength="120" class="form-control {{ $ferr ? 'is-invalid' : '' }}" value="{{ $fval }}" autocomplete="off" @if($f['required']) required @endif>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="rfReason">Reason for the refund <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="rfReason" name="reason" rows="2" maxlength="500" required placeholder="e.g. Guest left a day early; room moved to a cheaper rate; paid twice by mistake"></textarea>
                    </div>
                    <div class="col-12">
                        <div class="rf-det rf-sign">
                            <div class="rf-dh"><span class="rf-hi"><i class="bi bi-pen"></i></span><div><div class="rf-ht">Received by</div><div class="rf-hs">Whoever takes the money signs for it: it is the hotel's record that it was handed over. No screen to sign on? Attach the signed receipt as the proof below instead.</div></div></div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold" for="rfReceived">Name of the person who received it <span class="text-danger">*</span></label>
                                    <input class="form-control" id="rfReceived" name="received_by" maxlength="120" required autocomplete="off" value="{{ old('received_by') }}">
                                </div>
                                <div class="col-12">
                                    <label class="form-label small fw-semibold">Signature <span class="text-muted fw-normal">· drawn with a finger, a stylus or the mouse</span></label>
                                    <div class="rf-pad"><canvas id="rfPad" aria-label="Signature of the person who received the money"></canvas><span class="rf-pad-ph" id="rfPadPh"><i class="bi bi-pen me-1"></i>Sign here</span></div>
                                    <input type="hidden" name="signature" id="rfSignature" value="">
                                    <div class="d-flex justify-content-between align-items-center mt-1"><span class="small text-muted" id="rfSignState">Not signed yet.</span><button type="button" class="btn btn-sm btn-outline-secondary" id="rfPadClear"><i class="bi bi-eraser me-1"></i>Clear</button></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Proof <span class="text-muted fw-normal">· optional when the guest signed above, otherwise the signed receipt</span></label>
                        <label class="rf-drop" for="rfProof"><i class="bi bi-cloud-arrow-up"></i><span id="rfProofName">Drop a file here or click to choose: a photo or PDF of the receipt or transfer slip, up to {{ \App\Models\BookingPayment::PROOF_MAX_KB / 1024 }} MB</span>
                            <input type="file" id="rfProof" name="proof" accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,application/pdf,image/*"></label>
                        <div class="small text-muted mt-1"><i class="bi bi-shield-lock me-1"></i>Stored privately, like payment proofs.</div>
                    </div>
                </div>
                <div class="rf-note"><i class="bi bi-info-circle me-1"></i>The refund counts as money paid back: it lowers what the guest has paid, appears in the day close and the payment list, and the row shows REFUND until the next payment.</div>
            </div>
            <div class="modal-footer">
                <span class="me-auto small text-danger" id="rfFootErr"></span>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn text-white" style="background:#7C3AED;" id="rfSubmit"><i class="bi bi-arrow-return-left me-1"></i>Record refund</button>
            </div>
        </form>
    </div>
</div>
<style>
    .rf-h { display:flex; align-items:center; gap:12px; margin:0 0 12px; }
    .rf-hi { flex:none; width:34px; height:34px; border-radius:9px; display:flex; align-items:center; justify-content:center; background:#F4EFFE; color:#6D28D9; font-size:1rem; }
    .rf-ht { font-size:.98rem; font-weight:600; color:#111827; line-height:1.3; }
    .rf-hs { font-size:.8rem; color:#6B7280; margin-top:2px; }
    .rf-list { display:flex; flex-direction:column; gap:6px; }
    .rf-empty { border:1px dashed #D1D5DB; border-radius:10px; padding:14px; text-align:center; color:#6B7280; font-size:.84rem; background:#FAFAFB; }
    .rf-pay { display:grid; grid-template-columns:22px 62px minmax(120px,1.3fr) repeat(3, minmax(88px,.8fr)); gap:10px; align-items:center; margin:0; padding:10px 12px; border:1px solid #E3E6EA; border-radius:10px; background:#fff; cursor:pointer; font-size:.84rem; }
    .rf-pay:hover { border-color:#cfd4da; }
    .rf-pay:has(input:checked) { border-color:#7C3AED; background:#FAF7FF; box-shadow:0 0 0 3px rgba(124,58,237,.12); }
    .rf-pay.off { opacity:.55; cursor:not-allowed; background:#F9FAFB; }
    .rf-pay input { margin:0; }
    .rf-pay small { display:block; color:#6B7280; font-size:.74rem; }
    .rf-n { color:#4B5563; white-space:nowrap; } .rf-n b, .rf-l b { display:block; color:#111827; font-size:.9rem; }
    .rf-l { color:#6D28D9; white-space:nowrap; font-weight:600; font-size:.74rem; } .rf-l b { color:#6D28D9; }
    .rf-total { display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-top:8px; padding:10px 14px; border-radius:10px; background:#F4EFFE; color:#4C1D95; font-size:.86rem; }
    .rf-total b { font-size:1rem; }
    .rf-amount { font-weight:600; }
    .rf-amount.bad { border-color:#DC2626; }
    .rf-drop { display:flex; align-items:center; gap:10px; border:1.5px dashed #D1D5DB; border-radius:10px; padding:12px 16px; cursor:pointer; color:#4B5563; font-size:.84rem; background:#FAFAFB; margin:0; }
    .rf-drop:hover, .rf-drop.over { border-color:#7C3AED; background:#FAF7FF; }
    .rf-drop.has { border-style:solid; border-color:#16A34A; background:#F0FDF4; color:#166534; }
    .rf-drop i { font-size:1.3rem; }
    .rf-drop input { position:absolute; width:1px; height:1px; opacity:0; }
    .rf-det { min-width:0; margin:0; padding:14px 16px 16px; border:1px solid #E3E6EA; border-radius:10px; background:#FAFAFB; }
    .rf-dh { display:flex; align-items:center; gap:12px; margin:0 0 12px; }
    .rf-pad { position:relative; height:150px; border:1.5px dashed #C4B5FD; border-radius:10px; background:#fff; overflow:hidden; }
    .rf-pad canvas { display:block; width:100%; height:100%; touch-action:none; cursor:crosshair; }
    .rf-pad-ph { position:absolute; inset:0; display:flex; align-items:center; justify-content:center; color:#C4B5FD; font-size:1.1rem; pointer-events:none; }
    .rf-pad.bad { border-color:#DC2626; }
    .rf-nobank { font-size:.8rem; color:#92400E; background:#FEF5E7; border-radius:8px; padding:8px 10px; }
    .rf-note { margin-top:16px; padding:10px 12px; border-radius:10px; background:#F9FAFB; color:#4B5563; font-size:.78rem; }
    @media (max-width:640px) { .rf-pay { grid-template-columns:22px 1fr 1fr; } .rf-pay > :nth-child(3) { grid-column:2 / -1; } }
</style>
@if($rfStay)<script type="application/json" id="rfReopen">{!! json_encode([
    'cfg' => ['config' => route('admin.sheet.refunds.config', $rfStay), 'action' => route('admin.sheet.refunds.store', $rfStay), 'ref' => $rfStay->guest_name . ' · room ' . ($rfStay->room->number ?? '?'), 'stay' => $rfStay->id],
    'old' => ['payments' => array_map('intval', (array) old('payments', [])), 'amount' => old('amount'), 'method' => old('method'), 'refunded_on' => old('refunded_on'), 'reason' => old('reason'), 'received_by' => old('received_by'), 'signature' => str_starts_with((string) old('signature'), 'data:image/png;base64,') ? old('signature') : null],
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>@endif
<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalEl = document.getElementById('refundModal'), form = document.getElementById('refundForm');
    if (!modalEl || !form) return;
    var cur = modalEl.dataset.currency, $ = function (id) { return document.getElementById(id); };
    var list = $('rfList'), amount = $('rfAmount'), full = $('rfFull'), hint = $('rfAmtHint'), total = $('rfTotal');
    var payments = [], lastAuto = '', loadSeq = 0;

    function money(n) { return cur + Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : t; return d.innerHTML; }
    function day(s) { var d = new Date(s + 'T00:00:00'); return isNaN(d) ? s : d.toLocaleDateString(undefined, { day: '2-digit', month: 'short' }); }
    function checks() { return Array.prototype.slice.call(list.querySelectorAll('input[name="payments[]"]')); }
    function chosen() { return checks().filter(function (c) { return c.checked; }).map(function (c) { return payments.filter(function (p) { return String(p.id) === c.value; })[0]; }).filter(Boolean); }
    function cap() { return Math.round(chosen().reduce(function (a, p) { return a + p.left; }, 0) * 100) / 100; }

    function render() {
        if (!payments.length) {
            list.innerHTML = '<div class="rf-empty"><i class="bi bi-info-circle me-1"></i>No payment has been recorded for this guest. You can still type the amount that is paid back.</div>';
            $('rfPickHint').textContent = 'Nothing to pick from.';
            return;
        }
        $('rfPickHint').textContent = 'Tick one or more. Tick none to type any amount.';
        list.innerHTML = payments.map(function (p) {
            var off = p.left <= 0.004;
            return '<label class="rf-pay' + (off ? ' off' : '') + '"><input type="checkbox" name="payments[]" value="' + p.id + '"' + (off ? ' disabled' : '') + '>' +
                '<span><b>' + esc(day(p.paid_on)) + '</b></span>' +
                '<span><b>' + esc(p.method_label) + '</b>' + (p.reference ? '<small>' + esc(p.reference) + '</small>' : '') + '</span>' +
                '<span class="rf-n">Paid<b>' + money(p.paid) + '</b></span><span class="rf-n">Already refunded<b>' + money(p.refunded) + '</b></span>' +
                '<span class="rf-l">' + (off ? 'Nothing left' : 'Can be paid back') + '<b>' + money(p.left) + '</b></span></label>';
        }).join('');
    }

    // The picked payments set the ceiling of the amount; with none picked it is free.
    function sync(auto) {
        var sel = chosen(), c = cap(), has = sel.length > 0;
        total.hidden = !has;
        full.hidden = !has;
        if (has) {
            $('rfTotalWhat').textContent = sel.length === 1 ? '1 payment chosen' : sel.length + ' payments chosen, together';
            $('rfTotalVal').textContent = money(c);
            amount.max = c;
            // Follow the choice while the amount is still what the last choice filled in (or empty).
            if (auto && (amount.value === '' || amount.value === lastAuto)) { amount.value = c.toFixed(2); lastAuto = amount.value; }
            var methods = sel.map(function (p) { return p.method; }).filter(function (m, i, a) { return a.indexOf(m) === i; });
            if (auto && methods.length === 1) { var opt = $('rfMethod').querySelector('option[value="' + methods[0] + '"]'); if (opt) { $('rfMethod').value = methods[0]; syncMethod(); } }
        } else {
            amount.removeAttribute('max');
            if (auto && amount.value === lastAuto) { amount.value = ''; lastAuto = ''; }
        }
        check();
    }
    function check() {
        var has = chosen().length > 0, c = cap(), v = parseFloat(amount.value), bad = false, msg = '';
        if (has && !isNaN(v) && v - c > 0.009) { bad = true; msg = 'That is more than the chosen payments can give back (' + money(c) + ').'; }
        else if (has) msg = 'Up to ' + money(c) + ', the payments you ticked.';
        else msg = payments.length ? 'No payment ticked: any amount can be typed.' : 'Any amount can be typed.';
        amount.classList.toggle('bad', bad);
        hint.className = 'small mt-1 ' + (bad ? 'text-danger' : 'text-muted'); hint.textContent = msg;
        return !bad;
    }
    // Each method asks for its own details (the same as Record payment): only the chosen method's box is shown and sent.
    var methodSel = $('rfMethod');
    function syncMethod() {
        form.querySelectorAll('#rfDetails .rf-det').forEach(function (fs) { var on = fs.dataset.method === methodSel.value; fs.hidden = !on; fs.disabled = !on; });
    }
    methodSel.addEventListener('change', syncMethod);
    list.addEventListener('change', function (e) { if (e.target.matches('input[name="payments[]"]')) sync(true); });
    full.addEventListener('click', function () { amount.value = cap().toFixed(2); lastAuto = amount.value; check(); amount.focus(); });
    amount.addEventListener('input', check);

    // Proof box
    var proof = $('rfProof'), drop = proof.closest('.rf-drop'), pname = $('rfProofName'), pdef = pname.textContent;
    proof.addEventListener('change', function () { var f = proof.files[0]; drop.classList.toggle('has', !!f); pname.textContent = f ? f.name : pdef; });
    ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function () { drop.classList.remove('over'); }); });
    drop.addEventListener('drop', function (e) { e.preventDefault(); if (e.dataTransfer && e.dataTransfer.files.length) { proof.files = e.dataTransfer.files; proof.dispatchEvent(new Event('change')); } });

    // Signature pad: drawn with a finger, a stylus or the mouse; kept as a PNG in the hidden box.
    var pad = $('rfPad'), padBox = pad.parentNode, sigInput = $('rfSignature'), padCtx = null, down = false, moved = false, signed = false, pendingSig = null;
    function sigState() { $('rfPadPh').hidden = signed; $('rfSignState').textContent = signed ? 'Signed.' : 'Not signed yet.'; padBox.classList.remove('bad'); }
    function sizePad() {
        var r = Math.max(window.devicePixelRatio || 1, 1), w = pad.clientWidth, h = pad.clientHeight;
        if (!w) return;
        pad.width = Math.round(w * r); pad.height = Math.round(h * r);
        padCtx = pad.getContext('2d'); padCtx.scale(r, r); padCtx.lineWidth = 2.2; padCtx.lineCap = 'round'; padCtx.lineJoin = 'round'; padCtx.strokeStyle = '#111827';
    }
    function clearPad() { sizePad(); signed = false; sigInput.value = ''; sigState(); }
    function at(e) { var b = pad.getBoundingClientRect(); return [e.clientX - b.left, e.clientY - b.top]; }
    pad.addEventListener('pointerdown', function (e) {
        if (!padCtx) sizePad(); if (!padCtx) return;
        e.preventDefault(); down = true; moved = false; pad.setPointerCapture(e.pointerId);
        var p = at(e); padCtx.beginPath(); padCtx.moveTo(p[0], p[1]); $('rfPadPh').hidden = true;
    });
    pad.addEventListener('pointermove', function (e) { if (!down) return; var p = at(e); padCtx.lineTo(p[0], p[1]); padCtx.stroke(); moved = true; });
    function endStroke() {
        if (!down) return; down = false;
        if (moved) { signed = true; sigInput.value = pad.toDataURL('image/png'); }
        sigState();
    }
    pad.addEventListener('pointerup', endStroke); pad.addEventListener('pointercancel', endStroke);
    $('rfPadClear').addEventListener('click', clearPad);
    // The canvas has no size while the dialogue is hidden: size it once it shows, and put back a signature that came back with errors.
    modalEl.addEventListener('shown.bs.modal', function () {
        if (!signed) sizePad();
        if (pendingSig) {
            var img = new Image(), data = pendingSig; pendingSig = null;
            img.onload = function () { if (!padCtx) sizePad(); padCtx.drawImage(img, 0, 0, pad.clientWidth, pad.clientHeight); signed = true; sigInput.value = data; sigState(); };
            img.src = data;
        }
    });

    form.addEventListener('submit', function (e) {
        var err = $('rfFootErr'); err.textContent = '';
        var v = parseFloat(amount.value);
        if (isNaN(v) || v <= 0) { e.preventDefault(); err.textContent = 'Type how much is paid back.'; amount.focus(); return; }
        if (!check()) { e.preventDefault(); err.textContent = 'The amount is more than the chosen payments can give back.'; amount.focus(); return; }
        var missing = Array.prototype.slice.call(form.querySelectorAll('#rfDetails .rf-det:not([disabled]) [required]')).filter(function (el) { return !String(el.value).trim(); })[0];
        if (missing) {
            e.preventDefault(); missing.classList.add('is-invalid');
            err.textContent = 'Fill in the ' + ((missing.labels && missing.labels[0] ? missing.labels[0].textContent : 'details').replace(/[*·]|optional/g, '').trim().toLowerCase()) + '.'; missing.focus(); return;
        }
        if (!$('rfReason').value.trim()) { e.preventDefault(); err.textContent = 'Say why the money is paid back.'; $('rfReason').focus(); return; }
        if (!$('rfReceived').value.trim()) { e.preventDefault(); err.textContent = 'Say who received the money.'; $('rfReceived').focus(); return; }
        if (!signed && !proof.files.length) { e.preventDefault(); err.textContent = 'Have the guest sign, or attach the signed receipt as the proof.'; padBox.classList.add('bad'); return; }
        var b = $('rfSubmit'); b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Recording…';
    });

    // Open for a guest: reset, load their payments, show.
    function openFor(cfg, old) {
        var seq = ++loadSeq;
        form.reset(); lastAuto = ''; drop.classList.remove('has');
        if (!old) form.querySelectorAll('#rfDetails input:not([type=hidden]), #rfDetails textarea, #rfDetails select').forEach(function (el) { el.value = el.dataset.today ? $('rfDate').max : ''; el.classList.remove('is-invalid'); });
        syncMethod(); pendingSig = null; if (!old) clearPad(); else { signed = false; sigInput.value = ''; sigState(); } pname.textContent = pdef; $('rfFootErr').textContent = '';
        var b = $('rfSubmit'); b.disabled = false; b.innerHTML = '<i class="bi bi-arrow-return-left me-1"></i>Record refund';
        form.action = cfg.action; form.querySelector('[name=_refund_stay]').value = cfg.stay; $('rfRef').textContent = cfg.ref;
        payments = []; list.innerHTML = '<div class="rf-empty">Loading the payments…</div>'; total.hidden = true; full.hidden = true; amount.removeAttribute('max');
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        fetch(cfg.config, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
            .then(function (j) {
                if (seq !== loadSeq) return;
                payments = j.payments || []; render();
                if (!old && j.guest && !$('rfReceived').value) $('rfReceived').value = j.guest;   // the guest is the one who usually takes it
                if (old) {
                    (old.payments || []).forEach(function (id) { var c = list.querySelector('input[value="' + id + '"]'); if (c && !c.disabled) c.checked = true; });
                    if (old.method) { $('rfMethod').value = old.method; syncMethod(); }
                    if (old.refunded_on) $('rfDate').value = old.refunded_on;
                    $('rfReason').value = old.reason || ''; $('rfReceived').value = old.received_by || ''; pendingSig = old.signature || null;
                    sync(false); amount.value = old.amount || ''; check();
                } else sync(true);
            })
            .catch(function () { list.innerHTML = '<div class="rf-empty text-danger">The payments could not be loaded. Close this and try again.</div>'; });
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-refund]'); if (!b) return;
        e.preventDefault();
        var cfg = JSON.parse(b.dataset.refund), oc = b.closest('.offcanvas');
        if (oc) { oc.addEventListener('hidden.bs.offcanvas', function () { openFor(cfg); }, { once: true }); bootstrap.Offcanvas.getOrCreateInstance(oc).hide(); } else openFor(cfg);
    });
    var re = document.getElementById('rfReopen');
    if (re) { var r = JSON.parse(re.textContent); openFor(r.cfg, r.old); }
});
</script>
@endcanroute
