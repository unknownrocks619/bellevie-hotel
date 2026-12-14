{{-- "Generate invoice": the room charge plus any extra items, calculated like a proforma, with a live total. --}}
@php
    $draft = \App\Models\Invoice::draftFor($booking);
    $vatName = \App\Models\Setting::vatLabel();
    $cats = \App\Models\LeadItem::CATEGORIES;
    $presets = \App\Models\LeadItem::PRESETS;
    $num = fn ($v) => (float) $v;
@endphp
<style>
    .inv-items th { font-size:.72rem; font-weight:600; color:#6B7280; text-transform:uppercase; letter-spacing:.03em; border-bottom:1px solid #ECEEF1; padding:6px 4px; }
    .inv-items td { padding:6px 4px; vertical-align:middle; border-bottom:1px solid #F3F4F6; }
    .inv-items .amt { text-align:right; white-space:nowrap; font-weight:600; }
    .inv-add { border:1px dashed #D1D5DB; background:#fff; border-radius:8px; padding:4px 10px; font-size:.8rem; color:#374151; }
    .inv-add:hover { border-color:#C9A227; color:#8A6D12; }
</style>
<div class="modal fade" id="invoiceModal" tabindex="-1" aria-labelledby="invoiceModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" method="POST" action="{{ route('admin.bookings.invoice.store', $booking) }}" id="invoiceForm" style="border-radius:12px;"
              data-amount="{{ round(array_sum(array_column($draft['lines'], 'amount')), 2) }}" data-lines="{{ json_encode(array_map(fn ($l) => ['a' => (float) $l['amount'], 'i' => (bool) $l['vat_inclusive']], $draft['lines'])) }}" data-exempt="{{ $draft['tax_exempt'] ? 1 : 0 }}" data-exempt-rate="{{ (float) \App\Models\Setting::get('tax_rate', 10) }}" data-booked-discount="{{ (float) $booking->discount_amount }}" data-currency="{{ $currency }}">
            @csrf
            <div class="modal-header"><h5 class="modal-title" id="invoiceModalTitle"><i class="bi bi-receipt me-2"></i>Generate invoice</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                @if($booking->needsExemptionConsent())
                    <div class="alert alert-warning py-3 mb-3" id="invConsentBox" role="alert">
                        <div class="fw-semibold mb-1"><i class="bi bi-shield-exclamation me-1"></i>Tax exemption: confirm who pays</div>
                        <p class="small mb-2">This booking is invoiced with the {{ $vatName }} exemption{{ $booking->company ? ' for ' . $booking->company->name : '' }}. The exemption is valid only when the payment is made through the company's billing, never as a personal payment{{ $booking->hasSeveralPeople() ? ' by any of the ' . $booking->people->count() . ' people' : '' }}.</p>
                        <div class="form-check">
                            <input class="form-check-input @error('exempt_consent') is-invalid @enderror" type="checkbox" name="exempt_consent" value="1" id="invConsent" @checked(old('exempt_consent'))>
                            <label class="form-check-label small fw-semibold" for="invConsent">I have checked that the payment for this booking is made through the company's billing.</label>
                            @error('exempt_consent')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                    </div>
                @endif
                @if($draft['from'])<div class="alert alert-info small py-2">Filled in from the deleted invoice {{ $draft['from'] }}. Check the lines before generating.</div>@endif
                @if($draft['lead'])<div class="alert alert-info small py-2">Filled in from lead {{ $draft['lead'] }}. Remove anything that wasn't provided.</div>@endif
                @if($rejected = \App\Models\InvoiceDisparity::where('status', 'rejected')->where('lead_id', $booking->sourceLead()?->id)->latest('handled_at')->first())
                    <div class="alert alert-danger small py-2">{{ $rejected->invoice_numbers }} was rejected: {{ $rejected->note }}</div>
                @endif
                <div class="table-responsive">
                    <table class="w-100 inv-items small" style="min-width:720px;">
                        <thead><tr><th style="width:170px;">Type</th><th>Description</th><th style="width:90px;">Qty</th><th style="width:90px;">Days</th><th style="width:130px;">Rate ({{ $currency }})</th><th class="amt" style="width:130px;">Amount</th><th style="width:36px;"></th></tr></thead>
                        <tbody>
                            @foreach($draft['lines'] as $rl)
                            <tr>
                                <td><span class="text-muted">{{ $cats['room']['label'] }}</span></td>
                                <td>{{ $rl['description'] }}@if($rl['vat_inclusive']) <span class="text-muted">(price includes {{ $vatName }})</span>@endif @if(count($draft['lines']) > 1)<div class="text-muted" style="font-size:.72rem;">{{ \Carbon\Carbon::parse($rl['check_in'])->format('d M') }} – {{ \Carbon\Carbon::parse($rl['check_out'])->format('d M Y') }}</div>@endif</td>
                                <td>1</td>
                                <td>{{ $num($rl['duration']) }}</td>
                                <td>{{ number_format((float) $rl['unit_price'], 2) }}</td>
                                <td class="amt">{{ $currency }} {{ number_format((float) $rl['amount'], 2) }}</td>
                                <td><i class="bi bi-lock text-muted" title="The room charge comes from the booking. Change the price on the Payment card."></i></td>
                            </tr>
                            @endforeach
                        </tbody>
                        <tbody id="invRows">
                            @foreach($draft['extras'] as $i => $x)
                                @include('admin.bookings._invoice-row', ['i' => $i, 'x' => $x])
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <template id="invRowTpl">@include('admin.bookings._invoice-row', ['i' => '__i__', 'x' => []])</template>
                @foreach($presets as $cat => $list)
                    <datalist id="invPreset-{{ $cat }}">@foreach($list as $p)<option value="{{ $p }}">@endforeach</datalist>
                @endforeach
                <div class="d-flex flex-wrap gap-2 align-items-center mt-2 mb-3">
                    <span class="small text-muted">Add item:</span>
                    @foreach(['food', 'hall', 'service', 'room', 'other'] as $cat)
                        <button type="button" class="inv-add" data-add="{{ $cat }}"><i class="bi bi-plus-lg me-1"></i>{{ $cats[$cat]['label'] }}</button>
                    @endforeach
                    <span class="small text-muted ms-auto">Rates of added items are before {{ $vatName }}.</span>
                </div>
                <div class="row g-2">
                    <div class="col-md-3"><label class="form-label small" for="invDate">Issue date</label><input type="date" id="invDate" name="issue_date" class="form-control" value="{{ now()->toDateString() }}" required></div>
                    <div class="col-md-3"><label class="form-label small" for="invDisc">Discount ({{ $currency }})</label><input type="number" id="invDisc" name="discount" step="0.01" min="0" class="form-control" value="{{ $draft['discount'] }}"></div>
                    <div class="col-md-3"><label class="form-label small" for="invSc">Service charge %</label><input type="number" id="invSc" name="service_charge_rate" step="0.01" min="0" max="100" class="form-control" value="{{ $draft['service_charge_rate'] }}"></div>
                    <div class="col-md-3"><label class="form-label small" for="invTax">{{ $vatName }} %</label><input type="number" id="invTax" name="tax_rate" step="0.01" min="0" max="100" class="form-control" value="{{ $draft['tax_exempt'] ? 0 : $draft['tax_rate'] }}" @readonly($draft['tax_exempt'])>@if($draft['tax_exempt'])<div class="form-text" style="color:#15803D;"><i class="bi bi-patch-check-fill"></i> {{ $vatName }} exempt</div>@endif</div>
                    <div class="col-md-6"><label class="form-label small" for="invNotes">Notes to guest</label><textarea id="invNotes" name="notes" rows="2" class="form-control">{{ $draft['notes'] }}</textarea></div>
                    <div class="col-md-6"><label class="form-label small" for="invTerms">Terms</label><textarea id="invTerms" name="terms" rows="2" class="form-control">{{ $draft['terms'] }}</textarea></div>
                    @if($booking->invoice?->type === 'normalisee')
                        <div class="col-12"><div class="small" style="color:#15803D;"><i class="bi bi-patch-check-fill me-1"></i>Normalisée number <b>{{ $booking->invoice->normalisee_number }}</b> is kept on this invoice.</div></div>
                    @elseif(auth()->user()->canRoute('admin.invoices.booking-normalisee') && !$booking->normaliseeBlocker())
                        <div class="col-md-6"><label class="form-label small" for="invNrm">Normalisée invoice number <span class="text-muted">· optional</span></label>
                            <input id="invNrm" name="normalisee_number" maxlength="60" class="form-control @error('normalisee_number') is-invalid @enderror" value="{{ old('normalisee_number') }}" placeholder="From the DGI site, if already issued">
                            @error('normalisee_number')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div class="col-md-3"><label class="form-label small" for="invNrmDate">Normalisée date</label>
                            <input type="date" id="invNrmDate" name="normalisee_date" class="form-control @error('normalisee_date') is-invalid @enderror" value="{{ old('normalisee_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}"></div>
                        <div class="col-md-3 d-flex align-items-end"><a href="{{ \App\Http\Controllers\Admin\InvoiceController::normaliseeUrl() }}" target="_blank" rel="noopener" class="btn btn-outline-secondary w-100"><i class="bi bi-box-arrow-up-right me-1"></i>Open Normalisée</a></div>
                    @endif
                </div>
                @if($booking->guest_email && auth()->user()->canRoute('admin.invoices.email-composer'))
                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" name="email_after" value="1" id="invEmailAfter" @checked(old('email_after'))>
                        <label class="form-check-label small" for="invEmailAfter">Email it to the guest after generating <span class="text-muted">· opens the email with the PDF attached; nothing is sent until you press Send</span></label>
                    </div>
                @endif
                <div class="alert alert-warning small mt-3 mb-0">Payment is recorded as <b>{{ \App\Models\Booking::PAYMENT_STYLES[$booking->payment_status]['label'] ?? $booking->payment_status }}</b>. After generating, the booking can't change until the invoice is deleted (payments can still be recorded).</div>
            </div>
            <div class="modal-footer">
                <div class="me-auto">
                    <div>Invoice total <b class="fs-5 ms-2" id="invTotal"></b></div>
                    <div class="small text-muted">Booking total {{ $currency }} {{ number_format((float) $booking->total_amount, 2) }}</div>
                    <div class="small text-danger" id="invDiff" hidden>Discount is higher than on the booking: the super admin is told.</div>
                </div>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn text-white" style="background:#C9A227;" id="invSubmit">Generate invoice</button>
            </div>
        </form>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var f = document.getElementById('invoiceForm'), rows = document.getElementById('invRows'), tpl = document.getElementById('invRowTpl');
    var next = rows.children.length;
    var r = function (v) { return Math.round((v + Number.EPSILON) * 100) / 100; };
    var n = function (id) { return parseFloat(document.getElementById(id).value) || 0; };
    var money = function (v) { return f.dataset.currency + ' ' + v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    function total() {
        var extras = 0;
        rows.querySelectorAll('tr').forEach(function (tr) {
            var v = function (k) { return parseFloat(tr.querySelector('[data-f="' + k + '"]').value) || 0; };
            var line = r(v('quantity') * v('duration') * r(v('unit_price')));
            tr.querySelector('.amt').textContent = money(line);
            extras = r(extras + line);
        });
        var room = +f.dataset.amount, disc = n('invDisc'), sc = n('invSc'), tax = n('invTax');
        var ex = f.dataset.exempt === '1', factor = 1 + (ex ? +f.dataset.exemptRate : tax) / 100;
        // One room line per person; lines whose price includes VAT have it taken out line by line, like the server does.
        var net = 0, incGross = 0, incNet = 0;
        JSON.parse(f.dataset.lines).forEach(function (l) {
            if (l.i && factor > 1) { var nn = r(l.a / factor); incGross += l.a; incNet += nn; net += nn; } else { net += l.a; }
        });
        net = r(net);
        var base = Math.max(0, r(net + extras) - disc), s = r(base * sc / 100), t = tax > 0 ? r((base + s) * tax / 100) : 0;
        if (incGross > 0 && tax > 0) t = r(t + r((incGross - incNet) - incNet * tax / 100)); // same cent adjustment as the server
        document.getElementById('invDisc').max = r(room + extras);
        document.getElementById('invTotal').textContent = money(r(base + s + t));
        document.getElementById('invDiff').hidden = disc - +f.dataset.bookedDiscount < 0.01;
    }
    function setType(tr) {
        var cat = tr.querySelector('[data-f="category"]'), opt = cat.options[cat.selectedIndex];
        tr.querySelector('[data-f="description"]').setAttribute('list', 'invPreset-' + cat.value);
        tr.querySelector('[data-f="quantity"]').title = opt.dataset.qty;
        tr.querySelector('[data-f="duration"]').title = opt.dataset.dur;
        tr.querySelector('.q-unit').textContent = opt.dataset.qty;
        tr.querySelector('.d-unit').textContent = opt.dataset.dur;
    }
    f.querySelectorAll('[data-add]').forEach(function (b) {
        b.addEventListener('click', function () {
            var box = document.createElement('tbody');
            box.innerHTML = tpl.innerHTML.replace(/__i__/g, next++);
            var tr = box.querySelector('tr');
            tr.querySelector('[data-f="category"]').value = b.dataset.add;
            rows.appendChild(tr);
            setType(tr);
            total();
            tr.querySelector('[data-f="description"]').focus();
        });
    });
    rows.addEventListener('click', function (e) {
        var del = e.target.closest('[data-remove]');
        if (del) { del.closest('tr').remove(); total(); }
    });
    rows.addEventListener('change', function (e) {
        if (e.target.matches('[data-f="category"]')) setType(e.target.closest('tr'));
    });
    rows.querySelectorAll('tr').forEach(setType);
    f.addEventListener('input', total);
    var consent = document.getElementById('invConsent'), go = document.getElementById('invSubmit');
    if (consent) { go.disabled = !consent.checked; consent.addEventListener('change', function () { go.disabled = !consent.checked; }); }
    f.addEventListener('submit', function () { go.disabled = true; });
    total();
});
</script>
