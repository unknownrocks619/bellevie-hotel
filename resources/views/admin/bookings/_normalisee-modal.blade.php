{{--
    Normalisée (DGI "facture normalisée") dialogs on the booking page.
    #normaliseeModal: "Send to Normalisée" for a booking with no invoice → admin.invoices.booking-normalisee (Normalisée-only record).
    #nrmEditModal: record / amend the number on an existing invoice ([data-nrm-edit] buttons give data-action/number/date/title).
    Buttons with [data-open-dgi="key"] also open the DGI site in a new tab, the first time only: the key is then kept in
    localStorage (nrm-dgi:key) and the button becomes "Normalisée entry", which only opens the dialog (its link opens the
    site again). Errors come back in the "normalisee" bag.
    Vars: $booking, $currency, $normaliseeUrl. On a lead page (no booking) give $nrmAction (url), $nrmTotal (prefilled total) and
    $nrmSubject ("lead") instead of $booking; $nrmKind ("lead") keeps its errors apart from the booking dialog.
--}}
@php
    $ne = $errors->normalisee;
    $which = old('_nrm');
    $nrmKind = $nrmKind ?? 'booking';
    $nrmSubject = $nrmSubject ?? 'booking';
    if (isset($nrmTotal)) {
        $calc = ['total' => $nrmTotal];
    } else {
        $draft = \App\Models\Invoice::draftFor($booking);
        $calc = \App\Models\Proforma::calculate($draft['lines'], (float) $draft['discount'], (float) $draft['service_charge_rate'], (float) $draft['tax_rate'], false, (float) $draft['tax_rate']);
    }
@endphp
<div class="modal fade" id="normaliseeModal" tabindex="-1" aria-labelledby="nrmLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" action="{{ $nrmAction ?? route('admin.invoices.booking-normalisee', $booking) }}">
            @csrf <input type="hidden" name="_nrm" value="{{ $nrmKind }}">
            <div class="modal-header"><h5 class="modal-title" id="nrmLabel"><i class="bi bi-send me-2" style="color:#15803D;"></i>Send to Normalisée</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <ol class="nrm-steps">
                    <li><b>Create the invoice on the DGI site.</b> <span data-dgi-opened>It opened in a new tab.</span> <a href="{{ $normaliseeUrl }}" target="_blank" rel="noopener" data-dgi-link><span data-dgi-opened>Open it again</span><span data-dgi-closed hidden>Open the DGI site</span> <i class="bi bi-box-arrow-up-right"></i></a></li>
                    <li><b>Type the invoice number it gave you</b> here. Each Normalisée number can be used only once.</li>
                </ol>
                <div class="row g-3">
                    <div class="col-12"><label class="form-label small fw-semibold" for="nrmNo">Normalisée invoice number <span class="text-danger">*</span></label>
                        <input id="nrmNo" name="normalisee_number" required maxlength="60" autocomplete="off" class="form-control form-control-lg {{ $which === $nrmKind && $ne->has('normalisee_number') ? 'is-invalid' : '' }}" value="{{ $which === $nrmKind ? old('normalisee_number') : '' }}" placeholder="e.g. 0012345678">
                        @if($which === $nrmKind && $ne->has('normalisee_number'))<div class="invalid-feedback">{{ $ne->first('normalisee_number') }}</div>@endif</div>
                    <div class="col-6"><label class="form-label small fw-semibold" for="nrmDate">Invoice date <span class="text-danger">*</span></label>
                        <input type="date" id="nrmDate" name="normalisee_date" required max="{{ now()->toDateString() }}" class="form-control {{ $which === $nrmKind && $ne->has('normalisee_date') ? 'is-invalid' : '' }}" value="{{ $which === $nrmKind ? old('normalisee_date', now()->toDateString()) : now()->toDateString() }}">
                        @if($which === $nrmKind && $ne->has('normalisee_date'))<div class="invalid-feedback">{{ $ne->first('normalisee_date') }}</div>@endif</div>
                    <div class="col-6"><label class="form-label small fw-semibold" for="nrmAmt">Total on it ({{ $currency }}) <span class="text-danger">*</span></label>
                        <input type="number" id="nrmAmt" name="amount" required step="0.01" min="0" class="form-control {{ $which === $nrmKind && $ne->has('amount') ? 'is-invalid' : '' }}" value="{{ $which === $nrmKind ? old('amount', $calc['total']) : $calc['total'] }}">
                        @if($which === $nrmKind && $ne->has('amount'))<div class="invalid-feedback">{{ $ne->first('amount') }}</div>@endif
                        <div class="form-text">Incl. {{ \App\Models\Setting::vatLabel() }}. Prefilled with what our invoice would say.</div></div>
                </div>
                @if($nrmConsent ?? false)
                    <div class="alert alert-warning small mt-3 mb-0">
                        <div class="fw-semibold mb-1"><i class="bi bi-shield-exclamation me-1"></i>Tax exemption: confirm who pays</div>
                        This booking is tax exempt, and the exemption applies only to payments made through the company's billing, never as a personal payment.
                        <div class="form-check mt-2">
                            <input class="form-check-input {{ $which === $nrmKind && $ne->has('exempt_consent') ? 'is-invalid' : '' }}" type="checkbox" name="exempt_consent" value="1" id="nrmConsent" required @checked($which === $nrmKind && old('exempt_consent'))>
                            <label class="form-check-label fw-semibold" for="nrmConsent">I have checked that the payment for this booking is made through the company's billing.</label>
                            @if($which === $nrmKind && $ne->has('exempt_consent'))<div class="invalid-feedback d-block">{{ $ne->first('exempt_consent') }}</div>@endif
                        </div>
                    </div>
                @endif
                <div class="alert alert-info small mt-3 mb-0"><i class="bi bi-lock me-1"></i>Recording it locks the {{ $nrmSubject }}, like an invoice. You can still generate our own invoice afterwards; it keeps this number.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn text-white" style="background:#15803D;"><i class="bi bi-check2 me-1"></i>Save Normalisée number</button></div>
        </form>
    </div>
</div>

<div class="modal fade" id="nrmEditModal" tabindex="-1" aria-labelledby="nrmEditLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST" action="{{ $which === 'edit' ? old('_nrm_action') : '' }}" id="nrmEditForm">
            @csrf @method('PATCH') <input type="hidden" name="_nrm" value="edit"><input type="hidden" name="_nrm_action" value="{{ old('_nrm_action') }}">
            <div class="modal-header"><h5 class="modal-title" id="nrmEditLabel">{{ old('_nrm_title', 'Normalisée number') }}</h5><input type="hidden" name="_nrm_title" value="{{ old('_nrm_title') }}"><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <p class="small text-muted" id="nrmEditHelp">Create the invoice on the <a href="{{ $normaliseeUrl }}" target="_blank" rel="noopener">DGI Normalisée site</a>, then type the number it gave you. Each number can be used only once; every change is kept in History.</p>
                <div class="row g-3">
                    <div class="col-7"><label class="form-label small fw-semibold" for="nrmEditNo">Normalisée invoice number <span class="text-danger">*</span></label>
                        <input id="nrmEditNo" name="normalisee_number" required maxlength="60" autocomplete="off" class="form-control {{ $which === 'edit' && $ne->has('normalisee_number') ? 'is-invalid' : '' }}" value="{{ $which === 'edit' ? old('normalisee_number') : '' }}">
                        @if($which === 'edit' && $ne->has('normalisee_number'))<div class="invalid-feedback">{{ $ne->first('normalisee_number') }}</div>@endif</div>
                    <div class="col-5"><label class="form-label small fw-semibold" for="nrmEditDate">Invoice date <span class="text-danger">*</span></label>
                        <input type="date" id="nrmEditDate" name="normalisee_date" required max="{{ now()->toDateString() }}" class="form-control" value="{{ $which === 'edit' ? old('normalisee_date') : now()->toDateString() }}">
                        @if($which === 'edit' && $ne->has('normalisee_date'))<div class="text-danger small">{{ $ne->first('normalisee_date') }}</div>@endif</div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn text-white" style="background:#15803D;"><i class="bi bi-check2 me-1"></i>Save</button></div>
        </form>
    </div>
</div>
<style>
    .nrm-steps { padding-left:1.2rem; margin-bottom:1rem; font-size:.86rem; color:#4B5563; }
    .nrm-steps li { margin-bottom:6px; }
    .nrm-steps li::marker { color:#15803D; font-weight:700; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const url = @json($normaliseeUrl);
    // "Send to Normalisée": open the DGI site next to the admin, then ask for the number.
    // First click opens the site and asks for the number; after that the button only reopens the dialog.
    const seen = key => { try { return localStorage.getItem('nrm-dgi:' + key) === '1'; } catch (e) { return false; } };
    const remember = key => { try { localStorage.setItem('nrm-dgi:' + key, '1'); } catch (e) {} };
    const asEntry = b => {
        b.querySelector('i')?.classList.replace('bi-send', 'bi-pencil-square');
        const label = b.querySelector('span');
        if (label) label.textContent = 'Normalisée entry';
        b.title = 'Type the number the DGI site gave you';
    };
    // Step 1 of the dialog says "It opened in a new tab" only when it just did.
    const opened = on => {
        document.querySelectorAll('[data-dgi-opened]').forEach(el => el.hidden = !on);
        document.querySelectorAll('[data-dgi-closed]').forEach(el => el.hidden = on);
    };
    document.querySelectorAll('[data-open-dgi]').forEach(b => {
        const key = b.dataset.openDgi;
        if (seen(key)) asEntry(b);
        b.addEventListener('click', () => {
            const first = !seen(key);
            if (first) { window.open(url, '_blank', 'noopener'); remember(key); }
            opened(first);
            asEntry(b);
        });
    });
    const modal = document.getElementById('nrmEditModal');
    const form = document.getElementById('nrmEditForm');
    document.querySelectorAll('[data-nrm-edit]').forEach(b => b.addEventListener('click', () => {
        form.action = b.dataset.action;
        form.querySelector('[name=_nrm_action]').value = b.dataset.action;
        form.querySelector('[name=_nrm_title]').value = b.dataset.title;
        document.getElementById('nrmEditLabel').textContent = b.dataset.title;
        document.getElementById('nrmEditNo').value = b.dataset.number || '';
        document.getElementById('nrmEditDate').value = b.dataset.date || '';
        bootstrap.Modal.getOrCreateInstance(modal).show();
        setTimeout(() => document.getElementById('nrmEditNo').focus(), 300);
    }));
    document.getElementById('normaliseeModal')?.addEventListener('shown.bs.modal', () => document.getElementById('nrmNo').focus());
    @if($ne->any() && $which === $nrmKind)
    bootstrap.Modal.getOrCreateInstance(document.getElementById('normaliseeModal')).show();
    @elseif($ne->any() && $which === 'edit')
    bootstrap.Modal.getOrCreateInstance(modal).show();
    @endif
});
</script>
