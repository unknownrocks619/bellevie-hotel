{{--
    "Collate invoice": one invoice for a company's stays over a period.
    Step 1: company (collating companies only), start month → end month, Include: B "Queued stays only" or A "All stays of the
    period" (default from the company: B for Collated only, A otherwise). Step 2: preview (admin.invoices.collate-preview)
    with a tick per stay and live totals, then issue date, notes, terms and an optional Normalisée number.
    Opened by any [data-collate] button (data-company, data-company-name, data-mode, data-from, data-to preselect it),
    or on load with ?collate={company id}.
    Daily-sheet stays of the company are listed beside website bookings. Opened from a company statement (data-stays =
    JSON list of stay ids, with $lockCompany set) it skips step 1 and lists exactly those stays, already-invoiced ones
    ticked off and labelled; the issued invoice then returns to that statement (from_statement).
--}}
@php
    $lastMonth = today()->subMonthNoOverflow()->format('Y-m');
    $canNrm = auth()->user()->canRoute('admin.invoices.booking-normalisee');
@endphp
<div class="modal fade" id="collateModal" tabindex="-1" aria-labelledby="collateTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content cl" method="POST" action="{{ route('admin.invoices.collate') }}" id="collateForm">
            @csrf
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="collateTitle"><i class="bi bi-collection me-2" style="color:#C9A227;"></i>Collate invoice</h5>
                    <div class="small text-muted">One invoice for a company's stays over a period.</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="cl-steps"><span class="on" data-step-dot="1">1 · Company and period</span><i class="bi bi-chevron-right"></i><span data-step-dot="2">2 · Stays and invoice</span></div>

                <input type="hidden" name="from_statement" value="1" id="clFromStatement" disabled>
                <div id="clListNote" class="small text-muted mb-3" hidden><i class="bi bi-list-check me-1"></i>The stays picked on the company statement. Untick any you don't want on this invoice.</div>
                <div class="row g-3 align-items-end" id="clPickRow">
                    <div class="col-lg-5">
                        <label class="form-label small fw-semibold" for="clCompany">Company <span class="text-danger">*</span></label>
                        @if(!empty($lockCompany))
                            <input type="hidden" id="clCompany" name="company_id" value="{{ $lockCompany->id }}">
                            <div class="form-control bg-light">{{ $lockCompany->name }} · {{ $lockCompany->typeLabel() }}</div>
                        @else
                        <select id="clCompany" name="company_id" class="form-select" data-dx-picker data-url="{{ route('admin.companies.search') }}" data-extra="collating=1" data-placeholder="Search companies that collate…">
                            @if($collateCompany)<option value="{{ $collateCompany->id }}" selected>{{ $collateCompany->name }} · {{ $collateCompany->typeLabel() }}</option>@endif
                        </select>
                        @endif
                    </div>
                    <div class="col-6 col-lg-2"><label class="form-label small fw-semibold" for="clFrom">From month</label><input type="month" id="clFrom" name="from" class="form-control" value="{{ $collateCompany?->last_collated_until ? $collateCompany->last_collated_until->copy()->addDay()->format('Y-m') : $lastMonth }}" max="{{ today()->format('Y-m') }}" required></div>
                    <div class="col-6 col-lg-2"><label class="form-label small fw-semibold" for="clTo">To month</label><input type="month" id="clTo" name="to" class="form-control" value="{{ $lastMonth }}" max="{{ today()->format('Y-m') }}" required></div>
                    <div class="col-lg-3"><button type="button" class="fx-btn dark w-100" id="clLoad" style="height:38px;"><i class="bi bi-search"></i>Show stays</button></div>
                    <div class="col-12">
                        <div class="fx-choices" role="radiogroup" aria-label="Include">
                            <label class="fx-choice"><input type="radio" name="mode" value="B" @checked(($collateCompany?->defaultCollateMode() ?? 'B') === 'B')><span class="c"><i class="bi bi-inboxes"></i><span><b>Queued bookings only</b><span>Bookings added to the company's queue; checked-out daily-sheet stays are always listed. Default for "Collated only".</span></span></span></label>
                            <label class="fx-choice"><input type="radio" name="mode" value="A" @checked($collateCompany?->defaultCollateMode() === 'A')><span class="c"><i class="bi bi-calendar-range"></i><span><b>All stays of the period</b><span>Every checked-out stay, including ones invoiced on their own (a statement). Default for "Collated and individual".</span></span></span></label>
                        </div>
                        <label class="small mt-2 d-inline-flex align-items-center gap-2"><input type="checkbox" class="form-check-input mt-0" id="clInHouse" name="inhouse" value="1"> Also list daily-sheet guests still in the house <span class="text-muted">(billed up to today)</span></label>
                    </div>
                </div>

                <label class="form-check form-switch mt-3 mb-0 d-inline-flex align-items-center gap-2" for="clGross">
                    <input class="form-check-input mt-0" type="checkbox" role="switch" id="clGross" name="prices_include_tax" value="1">
                    <span class="small">Daily-sheet prices already include {{ \App\Models\Setting::vatLabel() }} <span class="text-muted" id="clGrossHint">(otherwise {{ \App\Models\Setting::vatLabel() }} is added on top)</span></span>
                </label>

                <div id="clResult" class="mt-3" hidden>
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <div><b id="clCompanyName"></b> <span class="text-muted small" id="clPeriod"></span></div>
                        <div class="small text-muted" id="clHint"></div>
                    </div>
                    <div class="cl-table-wrap">
                        <table class="fx-table" id="clTable">
                            <thead><tr><th style="width:34px;"><input type="checkbox" class="form-check-input" id="clAll" checked aria-label="Tick every stay"></th><th>Booking / room</th><th>Stay</th><th>Status</th><th class="num">Paid</th><th class="num">Amount <small class="fw-normal text-muted">excl. {{ \App\Models\Setting::vatLabel() }}</small></th></tr></thead>
                            <tbody></tbody>
                        </table>
                        <div class="fx-empty" id="clEmpty" hidden><i class="bi bi-inbox"></i><span></span></div>
                    </div>

                    <div class="row g-3 mt-2">
                        <div class="col-lg-7">
                            <div class="row g-3">
                                <div class="col-sm-6"><label class="form-label small fw-semibold" for="clIssue">Issue date <span class="text-danger">*</span></label><input type="date" id="clIssue" name="issue_date" class="form-control" value="{{ now()->toDateString() }}" required></div>
                                @if($canNrm)
                                <div class="col-sm-6"><label class="form-label small fw-semibold" for="clNrm">Normalisée number <span class="text-muted fw-normal">· optional, needs a payment on one of the stays</span></label><input id="clNrm" name="normalisee_number" maxlength="60" class="form-control" placeholder="Add now or later"><input type="hidden" name="normalisee_date" id="clNrmDate" value="{{ now()->toDateString() }}"></div>
                                @endif
                                <div class="col-sm-6"><label class="form-label small fw-semibold" for="clNotes">Notes</label><textarea id="clNotes" name="notes" rows="2" class="form-control" maxlength="3000" placeholder="PO number, contact…"></textarea></div>
                                <div class="col-sm-6"><label class="form-label small fw-semibold" for="clTerms">Terms</label><textarea id="clTerms" name="terms" rows="2" class="form-control" maxlength="5000">{{ \App\Models\Setting::get('invoice_terms', 'Thank you for your business.') }}</textarea></div>
                            </div>
                        </div>
                        <div class="col-lg-5">
                            <div class="cl-sum">
                                <div><span>Stays</span><b id="clCount">0</b></div>
                                <div><span>Subtotal <small class="text-muted">excl. {{ \App\Models\Setting::vatLabel() }}</small></span><b id="clSub">0.00</b></div>
                                <div id="clDiscRow"><span>Discount</span><b id="clDisc">0.00</b></div>
                                <div id="clScRow"><span>Service charge</span><b id="clSc">0.00</b></div>
                                <div><span>{{ \App\Models\Setting::vatLabel() }} <small class="text-muted" id="clRate"></small></span><b id="clTax">0.00</b></div>
                                <div class="g"><span>Invoice total</span><b id="clTotal">0.00</b></div>
                                <div class="p"><span>Already paid</span><b id="clPaid">0.00</b></div>
                                <div class="t"><span>Total to pay</span><b id="clDue">0.00</b></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="px-3 pb-2" id="clConsentBox" hidden>
                <div class="alert alert-warning small mb-0">
                    <div class="fw-semibold mb-1"><i class="bi bi-shield-exclamation me-1"></i>Tax exemption: confirm who pays</div>
                    <span id="clConsentWho"></span> tax exempt. The exemption applies only to payments made through the company's billing, never as a personal payment.
                    <div class="form-check mt-2">
                        <input class="form-check-input @error('exempt_consent') is-invalid @enderror" type="checkbox" name="exempt_consent" value="1" id="clConsent">
                        <label class="form-check-label fw-semibold" for="clConsent">I have checked that the payment is made through the company's billing.</label>
                        @error('exempt_consent')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <span class="me-auto small text-muted"><i class="bi bi-lock me-1"></i>The stays are locked once the collated invoice is issued.
                    @canroute('admin.invoices.email-composer')<label class="d-block mt-1 text-dark"><input class="form-check-input me-1" type="checkbox" name="email_after" value="1"> Email it to the company after generating</label>@endcanroute</span>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn text-white" style="background:#C9A227;" id="clSubmit" disabled><i class="bi bi-receipt me-1"></i>Generate invoice</button>
            </div>
        </form>
    </div>
</div>
<style>
    .cl-steps { display:flex; align-items:center; gap:8px; font-size:.78rem; color:#9CA3AF; margin-bottom:16px; }
    .cl-steps span.on { color:#8A6D12; font-weight:600; }
    .cl-table-wrap { border:1px solid #ECEEF1; border-radius:10px; max-height:340px; overflow:auto; }
    .cl-table-wrap thead th { position:sticky; top:0; z-index:1; }
    .cl-table-wrap tr.off td { opacity:.45; }
    .cl-sum { background:#F7F8FA; border-radius:12px; padding:14px 16px; font-size:.86rem; }
    .cl-sum > div { display:flex; justify-content:space-between; padding:3px 0; font-variant-numeric:tabular-nums; }
    .cl-sum span { color:#4B5563; }
    .cl-sum .t { border-top:2px solid #0D1B2A; margin-top:6px; padding-top:8px; font-size:1.1rem; }
    .cl-sum .t b { color:#111827; }
    .cl-sum .g { border-top:1px solid #E3E6EA; margin-top:6px; padding-top:8px; font-weight:600; }
    .cl-sum .p { color:#15803D; }
    .cl-sum .p span { color:#15803D; }
    .cl .fx-choices { margin-top:4px; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('collateModal');
    const form = document.getElementById('collateForm');
    const sel = document.getElementById('clCompany');
    const from = document.getElementById('clFrom'), to = document.getElementById('clTo');
    const tbody = document.querySelector('#clTable tbody');
    const result = document.getElementById('clResult');
    const submit = document.getElementById('clSubmit');
    const all = document.getElementById('clAll');
    const inHouse = document.getElementById('clInHouse'), gross = document.getElementById('clGross');
    const previewUrl = @json(route('admin.invoices.collate-preview'));
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    let cur = '$', lines = [], listIds = null;   // listIds = stay ids when opened from a company statement
    const money = v => cur + ' ' + Number(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const mode = () => (form.querySelector('input[name=mode]:checked') || {}).value || 'B';
    const step = n => document.querySelectorAll('[data-step-dot]').forEach(d => d.classList.toggle('on', +d.dataset.stepDot === n));

    function setCompany(id, text) {
        const $ = window.jQuery;
        if (!id) return;
        if (sel.tagName !== 'SELECT') { sel.value = id; return; }
        if (!sel.querySelector('option[value="' + id + '"]')) sel.append(new Option(text, id, true, true));
        sel.value = id;
        if ($) $(sel).trigger('change');
    }
    function setList(ids) {
        listIds = ids;
        document.getElementById('clPickRow').hidden = !!ids;
        document.getElementById('clListNote').hidden = !ids;
        document.getElementById('clFromStatement').disabled = !ids;
        [from, to].forEach(el => el.disabled = !!ids);
        form.querySelectorAll('input[name=mode]').forEach(r => r.disabled = !!ids);
        inHouse.disabled = !!ids;
        step(ids ? 2 : 1);
    }
    function reset() { result.hidden = true; submit.disabled = true; step(1); }

    function totals() {
        const on = lines.filter(l => l.on);
        const sum = k => on.reduce((a, l) => a + (k === 'paid' ? l.paid : l.money[k]), 0);
        const usable = lines.filter(l => !l.invoiced);
        document.getElementById('clCount').textContent = on.length + ' of ' + usable.length;
        document.getElementById('clSub').textContent = money(sum('subtotal'));
        document.getElementById('clDisc').textContent = '− ' + money(sum('discount'));
        document.getElementById('clDiscRow').hidden = sum('discount') < 0.005;
        document.getElementById('clSc').textContent = money(sum('service_charge'));
        document.getElementById('clScRow').hidden = sum('service_charge') < 0.005;
        document.getElementById('clTax').textContent = money(sum('tax'));
        document.getElementById('clTotal').textContent = money(sum('total'));
        document.getElementById('clPaid').textContent = '− ' + money(sum('paid'));
        document.getElementById('clDue').textContent = money(Math.max(0, sum('total') - sum('paid')));
        const need = on.filter(l => l.consent), box = document.getElementById('clConsentBox'), ok = document.getElementById('clConsent');
        box.hidden = need.length === 0;
        document.getElementById('clConsentWho').textContent = need.length ? (need.map(l => l.ref).join(', ') + (need.length === 1 ? ' is' : ' are')) : '';
        if (!need.length) ok.checked = false;
        submit.disabled = on.length === 0 || (need.length > 0 && !ok.checked);
        all.checked = on.length === usable.length && usable.length > 0;
        all.indeterminate = on.length > 0 && on.length < usable.length;
    }

    async function load() {
        if (!sel.value) { appAlert('Pick a company first.', 'info'); return; }
        const btn = document.getElementById('clLoad');
        btn.disabled = true;
        const params = new URLSearchParams({ company_id: sel.value });
        if (listIds) params.set('stay_ids', listIds.join(','));
        if (gross.checked) params.set('prices_include_tax', '1');
        if (!listIds) { params.set('from', from.value); params.set('to', to.value); params.set('mode', mode()); if (inHouse.checked) params.set('inhouse', '1'); }
        try {
            const r = await fetch(previewUrl + '?' + params, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const d = await r.json();
            if (!r.ok) { appAlert(Object.values(d.errors || {}).flat()[0] || d.message || 'Could not load the stays.', 'error'); return; }
            cur = d.currency;
            document.getElementById('clRate').textContent = d.tax_rate ? '(' + d.tax_rate + '%)' : '';
            lines = d.lines.map(l => Object.assign({ on: !l.invoiced }, l));
            document.getElementById('clCompanyName').textContent = d.company.name;
            document.getElementById('clPeriod').textContent = listIds ? '· ' + lines.length + ' ' + (lines.length === 1 ? 'stay' : 'stays') + ' from the statement' : '· ' + d.period + ' · ' + (mode() === 'B' ? 'queued bookings and sheet stays' : 'all stays');
            const hold = lines.filter(l => l.in_house && !l.invoiced).length;
            document.getElementById('clHint').textContent = hold ? hold + ' still in the house: billed up to today.' : (!listIds && mode() === 'B' && d.not_queued ? d.not_queued + ' other checked-out ' + (d.not_queued === 1 ? 'booking is' : 'bookings are') + ' not in the queue.' : '');
            tbody.innerHTML = lines.map((l, i) => `<tr data-i="${i}" class="${l.invoiced ? 'off' : ''}">
                <td><input type="checkbox" class="form-check-input" name="${l.kind === 'stay' ? 'stay_ids[]' : 'booking_ids[]'}" value="${l.id}" ${l.invoiced ? 'disabled' : 'checked'} aria-label="Include ${esc(l.ref)}"></td>
                <td><a href="${esc(l.url)}" target="_blank" class="fx-name">${esc(l.ref)}</a>${l.kind === 'stay' ? ' <span class="fx-tag"><i class="bi bi-grid-3x3-gap"></i>Daily sheet</span>' : ''}<div class="fx-small fx-muted">${esc(l.room)}</div>${l.billed_before ? `<div class="fx-small" style="color:#B45309;">Only what ${esc(l.billed_before)} didn't bill</div>` : ''}</td>
                <td>${esc(l.dates)}<div class="fx-small fx-muted">${esc(l.nights)}</div></td>
                <td>${l.invoiced ? `<span class="fx-tag" style="background:#E8EDF3;color:#0D1B2A;"><i class="bi bi-receipt"></i>Invoiced · ${esc(l.invoiced)}</span>` : (l.own ? `<span class="fx-tag"><i class="bi bi-receipt"></i>${esc(l.own)}</span>` : (l.queued ? '<span class="fx-tag"><i class="bi bi-inboxes"></i>Queued</span>' : (l.in_house ? '<span class="fx-tag"><i class="bi bi-door-open"></i>In house</span>' : '<span class="fx-muted fx-small">—</span>')))}</td>
                <td class="num ${l.paid + 0.009 >= l.total && l.total > 0 ? 'fx-up' : ''}">${l.paid > 0 ? money(l.paid) : '—'}</td>
                <td class="num fw-semibold">${money(l.money.subtotal - l.money.discount)}</td></tr>`).join('');
            const empty = document.getElementById('clEmpty');
            empty.hidden = lines.length > 0;
            empty.querySelector('span').textContent = listIds ? 'None of these stays can be invoiced.' : (mode() === 'B' ? 'No queued bookings or checked-out sheet stays in this period. Try "All stays of the period".' : 'No checked-out stays to collate in this period.');
            result.hidden = false;
            step(2);
            totals();
        } finally { btn.disabled = false; }
    }

    tbody.addEventListener('change', e => {
        const tr = e.target.closest('tr'); if (!tr) return;
        lines[+tr.dataset.i].on = e.target.checked;
        tr.classList.toggle('off', !e.target.checked);
        totals();
    });
    all.addEventListener('change', () => {
        tbody.querySelectorAll('input[type=checkbox]').forEach((c, i) => { if (lines[i].invoiced) return; c.checked = all.checked; lines[i].on = all.checked; c.closest('tr').classList.toggle('off', !all.checked); });
        totals();
    });
    document.getElementById('clConsent').addEventListener('change', totals);
    document.getElementById('clLoad').addEventListener('click', load);
    [from, to].forEach(el => el.addEventListener('change', reset));
    gross.addEventListener('change', () => { if (!result.hidden) load(); });
    inHouse.addEventListener('change', () => { if (!result.hidden) load(); });
    form.querySelectorAll('input[name=mode]').forEach(r => r.addEventListener('change', () => { if (!result.hidden) load(); }));
    // Picking a company sets the default "Include" from its invoice type.
    if (window.jQuery && sel.tagName === 'SELECT') window.jQuery(sel).on('select2:select', e => {
        const m = e.params.data.mode; if (m) form.querySelector('input[name=mode][value=' + m + ']').checked = true;
        reset();
    });
    document.getElementById('clNrm')?.addEventListener('input', e => { document.getElementById('clNrmDate').value = document.getElementById('clIssue').value; });
    form.addEventListener('submit', () => { submit.disabled = true; submit.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Generating…'; });

    document.querySelectorAll('[data-collate]').forEach(b => b.addEventListener('click', () => {
        let ids = null;
        try { ids = b.dataset.stays ? JSON.parse(b.dataset.stays) : null; } catch (e) { ids = null; }
        setList(ids && ids.length ? ids : null);
        if (b.dataset.company) {
            setCompany(b.dataset.company, b.dataset.companyName);
            if (!listIds) {
                form.querySelector('input[name=mode][value=' + (b.dataset.mode || 'B') + ']').checked = true;
                if (b.dataset.from) from.value = b.dataset.from;
                if (b.dataset.to) to.value = b.dataset.to;
            }
            reset();
            if (listIds) step(2);
            bootstrap.Modal.getOrCreateInstance(modal).show();
            load();
        } else {
            reset();
            bootstrap.Modal.getOrCreateInstance(modal).show();
        }
    }));
    @if($collateCompany)
        bootstrap.Modal.getOrCreateInstance(modal).show();
        load();
    @endif
});
</script>
