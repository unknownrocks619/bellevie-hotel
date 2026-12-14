@if($canInvoice && $latestProforma)
{{-- Generate the lead's invoice from its latest proforma (won, no booking) --}}
<div class="modal fade" id="leadInvoiceModal" tabindex="-1" aria-labelledby="leadInvoiceTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content" style="border-radius:12px;">
    <form method="POST" action="{{ route('admin.leads.invoices.store', $lead) }}" data-confirm="Issue the invoice for {{ $money($latestProforma->total) }}? {{ in_array($lead->status, ['won', 'lost'], true) ? 'The lead\'s stage is locked while it exists.' : 'After this the lead can only be marked Confirmed or Lost.' }}">
        @csrf
        <input type="hidden" name="proforma_id" value="{{ $latestProforma->id }}">
        <div class="modal-header"><h5 class="modal-title" id="leadInvoiceTitle"><i class="bi bi-receipt me-2"></i>Generate invoice</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <div class="ld-pf mb-3">
                <span class="ic"><i class="bi bi-file-earmark-text"></i></span>
                <div style="flex:1;min-width:0;"><div class="fw-semibold">From proforma {{ $latestProforma->number }}</div>
                    <div class="lx-muted lx-small">{{ count($latestProforma->items ?? []) }} {{ \Illuminate\Support\Str::plural('line', count($latestProforma->items ?? [])) }} · issued {{ $latestProforma->issue_date->format('d M Y') }}@if($latestProforma->discount > 0) · discount {{ $money($latestProforma->discount) }}@endif @if($latestProforma->tax_exempt)· {{ $vat }} exempt @endif</div></div>
                <div class="fw-semibold text-nowrap">{{ $money($latestProforma->total) }}</div>
            </div>
            @if($lead->needsExemptionConsent())
                <div class="alert alert-warning small">
                    <div class="fw-semibold mb-1"><i class="bi bi-shield-exclamation me-1"></i>Tax exemption: confirm who pays</div>
                    This invoice carries the {{ $vat }} exemption. It is valid only when the payment is made through the company's billing, never as a personal payment.
                    <div class="form-check mt-2">
                        <input class="form-check-input @error('exempt_consent') is-invalid @enderror" type="checkbox" name="exempt_consent" value="1" id="liConsent" required @checked(old('exempt_consent'))>
                        <label class="form-check-label fw-semibold" for="liConsent">I have checked that the payment is made through the company's billing.</label>
                        @error('exempt_consent')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                </div>
            @endif
            <p class="lx-muted lx-small">Lines, discount, service charge and {{ $vat }} are copied exactly from the latest proforma. A PDF copy is saved privately in Cloudinary.</p>
            <div class="mb-3"><label class="form-label" for="liDate">Invoice date</label><input type="date" name="issue_date" id="liDate" class="form-control" value="{{ today()->toDateString() }}" required></div>
            <div class="mb-3"><label class="form-label" for="liNotes">Notes <span class="lx-muted lx-small">(optional, printed)</span></label><textarea name="notes" id="liNotes" rows="2" class="form-control" maxlength="3000"></textarea></div>
            <div class="mb-3"><label class="form-label" for="liTerms">Terms</label><textarea name="terms" id="liTerms" rows="3" class="form-control" maxlength="5000">{{ \App\Models\Setting::get('invoice_terms', $latestProforma->terms) }}</textarea></div>
            @if($normRecord)
                <div class="small" style="color:#15803D;"><i class="bi bi-patch-check-fill me-1"></i>Normalisée number <b>{{ $normRecord->normalisee_number }}</b> is kept on this invoice.</div>
            @elseif($canNrmField)
                <div class="row g-2">
                    <div class="col-md-6"><label class="form-label" for="liNrm">Normalisée invoice number <span class="lx-muted lx-small">· optional</span></label>
                        <input id="liNrm" name="normalisee_number" maxlength="60" autocomplete="off" class="form-control @error('normalisee_number') is-invalid @enderror" value="{{ old('normalisee_number') }}" placeholder="From the DGI site, if already issued">
                        @error('normalisee_number')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-3"><label class="form-label" for="liNrmDate">Normalisée date</label>
                        <input type="date" id="liNrmDate" name="normalisee_date" class="form-control @error('normalisee_date') is-invalid @enderror" value="{{ old('normalisee_date', today()->toDateString()) }}" max="{{ today()->toDateString() }}"></div>
                    <div class="col-md-3 d-flex align-items-end"><a href="{{ $normaliseeUrl }}" target="_blank" rel="noopener" class="lx-btn w-100"><i class="bi bi-box-arrow-up-right"></i>Open Normalisée</a></div>
                </div>
            @endif
        </div>
        @if($lead->email && auth()->user()->canRoute('admin.leads.emails.store') && auth()->user()->canRoute('admin.leads.invoices.show'))
        <div class="px-3 pb-2"><div class="form-check"><input class="form-check-input" type="checkbox" name="email_after" value="1" id="liEmail"><label class="form-check-label" for="liEmail">Email the invoice to {{ \Illuminate\Support\Str::before($lead->contact_name, ' ') ?: $lead->contact_name }} after generating <span class="lx-muted lx-small">(opens the email with the PDF attached, nothing is sent until you press Send)</span></label></div></div>
        @endif
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn text-white" style="background:#C9A227;"><i class="bi bi-receipt me-1"></i>Generate invoice</button></div>
    </form>
</div></div></div>
@endif
