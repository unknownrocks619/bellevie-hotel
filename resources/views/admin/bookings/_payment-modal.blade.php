{{--
    "Record payment" on the booking page: pick a method (cards), fill only that method's fields (BookingPayment::METHODS),
    attach the proof. Posts to admin.bookings.payments.store; errors come back in the "payment" bag and reopen the modal.
    Vars: $booking, $balance, $currency. On a lead page (no booking): $payAction (store route url), $payRef (its reference) and $payWhat
    ("the proforma" / "the invoice") are given instead of $booking. $proofModule ('bookings' default, 'leads' or 'sheet') says whose
    "Require proof of payment" tick makes the proof required here.
    Client Sheet: the same dialog is configured from the page (form event "pm:configure": action, ref, balance, what, cap) and may carry
    an extra block after the date row ($payExtra = view name, e.g. admin.sheet._pay-spread).
    $payTop (view name, optional): a block above everything else in the dialog (Daily Sheet → Quick Pay room picker).
--}}
@php
    use App\Models\BookingPayment;
    $pe = $errors->payment;
    $banks = BookingPayment::banks();
    $method = old('method', array_key_first(BookingPayment::METHODS));
    $canSettings = auth()->user()->canRoute('admin.settings.index');
    // The proof is required only for a person who has "Require proof of payment" ticked in this dialog's module (any method); otherwise optional.
    $proofRequired = auth()->user()->mustAttachProof($proofModule ?? 'bookings');
@endphp
<div class="modal fade" id="paymentModal" tabindex="-1" aria-labelledby="paymentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" method="POST" action="{{ $payAction ?? route('admin.bookings.payments.store', $booking) }}" enctype="multipart/form-data" id="payForm">
            @csrf
            @isset($payHidden)@foreach($payHidden as $hk => $hv)<input type="hidden" name="{{ $hk }}" value="{{ old($hk, $hv) }}">@endforeach @endisset
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="paymentModalLabel">Record payment</h5>
                    <div class="small text-muted"><span id="pmRef">{{ $payRef ?? $booking->booking_reference }}</span> · <span id="pmBalLabel">balance due</span> <b id="pmBal">{{ $currency }} {{ number_format($balance, 2) }}</b></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pm">
                @isset($payTop)@include($payTop)@endisset
                <div class="pm-head first"><span class="pm-head-i"><i class="bi bi-wallet2"></i></span><div><div class="pm-head-t">How was it paid?</div></div></div>
                <div class="pm-methods" role="radiogroup" aria-label="Payment method">
                    @foreach(BookingPayment::METHODS as $k => $m)
                        <label class="pm-method"><input type="radio" name="method" value="{{ $k }}" @checked($method === $k)>
                            <span><i class="bi {{ $m['icon'] }}"></i>{{ $m['label'] }}</span></label>
                    @endforeach
                </div>
                @if($pe->has('method'))<div class="text-danger small mt-1">{{ $pe->first('method') }}</div>@endif

                <div class="row g-3 mt-1">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold" for="pmAmount">Amount ({{ $currency }}) <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="number" id="pmAmount" name="amount" step="0.01" min="0.01" max="{{ $balance > 0 ? $balance : '' }}" required class="form-control {{ $pe->has('amount') ? 'is-invalid' : '' }}" value="{{ old('amount', $balance > 0 ? number_format($balance, 2, '.', '') : '') }}">
                            <button type="button" class="btn btn-outline-secondary" data-pm-full="{{ number_format($balance, 2, '.', '') }}" @if($balance <= 0) hidden @endif>Full balance</button>
                        </div>
                        @if($pe->has('amount'))<div class="text-danger small mt-1">{{ $pe->first('amount') }}</div>@endif
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold" for="pmDate">Payment date <span class="text-danger">*</span></label>
                        <input type="date" id="pmDate" name="paid_at" required max="{{ now()->toDateString() }}" class="form-control {{ $pe->has('paid_at') ? 'is-invalid' : '' }}" value="{{ old('paid_at', now()->toDateString()) }}">
                        @if($pe->has('paid_at'))<div class="invalid-feedback">{{ $pe->first('paid_at') }}</div>@endif
                    </div>
                </div>

                @isset($payExtra)@include($payExtra)@endisset

                @foreach(BookingPayment::METHODS as $k => $m)
                    <fieldset class="pm-section" data-method="{{ $k }}" aria-labelledby="pmHead_{{ $k }}" @if($method !== $k) hidden disabled @endif>
                        <div class="pm-head"><span class="pm-head-i"><i class="bi {{ $m['icon'] }}"></i></span>
                            <div><div class="pm-head-t" id="pmHead_{{ $k }}">{{ $m['label'] }} details</div>@if(!empty($m['hint']))<div class="pm-head-s">{{ $m['hint'] }}</div>@endif</div></div>
                        <div class="row g-3">
                            @foreach($m['fields'] as $key => $f)
                                @php $err = $pe->first("details.$key"); $id = 'pm_' . $k . '_' . $key; $val = $method === $k ? old("details.$key") : null; @endphp
                                <div class="{{ $f['type'] === 'textarea' ? 'col-12' : 'col-md-6' }}">
                                    <label class="form-label small fw-semibold" for="{{ $id }}">{{ $f['label'] }}@if($f['required']) <span class="text-danger">*</span>@else <span class="text-muted fw-normal">· optional</span>@endif</label>
                                    @if($f['type'] === 'bank')
                                        @if($banks)
                                            <select id="{{ $id }}" name="details[{{ $key }}]" class="form-select {{ $err ? 'is-invalid' : '' }}" @if($f['required']) required @endif>
                                                <option value="">Choose…</option>
                                                @foreach($banks as $bk)@php $lbl = BookingPayment::bankLabel($bk); @endphp<option value="{{ $lbl }}" @selected($val === $lbl)>{{ $lbl }}</option>@endforeach
                                            </select>
                                        @else
                                            <div class="pm-nobank"><i class="bi bi-exclamation-triangle me-1"></i>No banks set up yet.@if($canSettings) <a href="{{ route('admin.settings.index') }}#payments" target="_blank">Add them in Settings → Payments</a>.@else Ask an administrator to add them in Settings → Payments.@endif</div>
                                            <input type="hidden" name="details[{{ $key }}]" value="">
                                        @endif
                                    @elseif($f['type'] === 'textarea')
                                        <textarea id="{{ $id }}" name="details[{{ $key }}]" rows="2" maxlength="1000" class="form-control {{ $err ? 'is-invalid' : '' }}" @if($f['required']) required @endif>{{ $val }}</textarea>
                                    @elseif($f['type'] === 'date')
                                        <input type="date" id="{{ $id }}" name="details[{{ $key }}]" class="form-control {{ $err ? 'is-invalid' : '' }}" value="{{ $val ?? now()->toDateString() }}" @if($f['required']) required @endif>
                                    @elseif($f['type'] === 'last4')
                                        <input id="{{ $id }}" name="details[{{ $key }}]" inputmode="numeric" pattern="\d{4}" maxlength="4" placeholder="1234" class="form-control {{ $err ? 'is-invalid' : '' }}" value="{{ $val }}">
                                    @else
                                        <input id="{{ $id }}" name="details[{{ $key }}]" maxlength="120" class="form-control {{ $err ? 'is-invalid' : '' }}" value="{{ $val }}" @if($f['required']) required @endif>
                                    @endif
                                    @if($err)<div class="text-danger small mt-1">{{ $err }}</div>@endif
                                </div>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach

                <div class="pm-head"><span class="pm-head-i"><i class="bi bi-paperclip"></i></span>
                    <div class="flex-grow-1"><div class="pm-head-t">Proof of payment</div><div class="pm-head-s">Receipt, cheque, card slip or transfer slip.</div></div>
                    <span class="pm-tag req" id="pmProofStar">Required</span><span class="pm-tag" id="pmProofOpt">Optional</span></div>
                <label class="pm-drop {{ $pe->has('proof') ? 'bad' : '' }}" for="pmProof">
                    <i class="bi bi-cloud-arrow-up"></i>
                    <span id="pmProofName">Drop a file here or click to choose: PDF or photo, up to {{ BookingPayment::PROOF_MAX_KB / 1024 }} MB</span>
                    <input type="file" id="pmProof" name="proof" accept=".pdf,.jpg,.jpeg,.png,.webp,.heic,application/pdf,image/*">
                </label>
                @if($pe->has('proof'))<div class="text-danger small mt-1">{{ $pe->first('proof') }}</div>@endif
                <div class="small text-muted mt-1"><i class="bi bi-shield-lock me-1"></i>Stored privately: only staff allowed to open payment proofs can see it.</div>
            </div>
            <div class="modal-footer">
                <span class="me-auto small text-muted" id="pmAfter"></span>
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn text-white" style="background:#C9A227;" id="pmSubmit"><i class="bi bi-check2 me-1"></i>Record payment</button>
            </div>
        </form>
    </div>
</div>
<style>
    .pm-head { display:flex; align-items:center; gap:12px; margin:24px 0 14px; padding-top:20px; border-top:1px solid #EEF0F2; }
    .pm-head.first { margin-top:0; padding-top:0; border-top:0; }
    .pm-head-i { flex:none; width:34px; height:34px; border-radius:9px; display:flex; align-items:center; justify-content:center; background:#FBF6E6; color:#8A6D12; font-size:1rem; }
    .pm-head-t { font-size:.98rem; font-weight:600; color:#111827; line-height:1.3; }
    .pm-head-s { font-size:.8rem; color:#6B7280; margin-top:2px; }
    .pm-tag { flex:none; font-size:.72rem; font-weight:600; padding:3px 10px; border-radius:999px; background:#F3F4F6; color:#4B5563; }
    .pm-tag.req { background:#FEF2F2; color:#B91C1C; }
    .pm-section { min-width:0; margin:0; padding:0; border:0; }
    .pm-methods { display:grid; grid-template-columns:repeat(auto-fit, minmax(118px, 1fr)); gap:8px; }
    .pm-method { position:relative; margin:0; cursor:pointer; }
    .pm-method input { position:absolute; opacity:0; pointer-events:none; }
    .pm-method span { display:flex; flex-direction:column; align-items:center; gap:6px; padding:12px 8px; border:1px solid #E3E6EA; border-radius:10px; font-size:.82rem; font-weight:500; color:#4B5563; background:#fff; transition:all .15s; text-align:center; }
    .pm-method span i { font-size:1.25rem; color:#9CA3AF; }
    .pm-method:hover span { border-color:#cfd4da; }
    .pm-method input:checked + span { border-color:#C9A227; background:#FFFDF5; color:#111827; box-shadow:0 0 0 3px rgba(201,162,39,.15); }
    .pm-method input:checked + span i { color:#8A6D12; }
    .pm-method input:focus-visible + span { outline:2px solid #C9A227; outline-offset:2px; }
    .pm-drop { display:flex; align-items:center; gap:10px; border:1.5px dashed #D1D5DB; border-radius:10px; padding:14px 16px; cursor:pointer; color:#4B5563; font-size:.84rem; background:#FAFAFB; transition:all .15s; margin:0; }
    .pm-drop:hover, .pm-drop.over { border-color:#C9A227; background:#FFFDF5; }
    .pm-drop.has { border-style:solid; border-color:#16A34A; background:#F0FDF4; color:#166534; }
    .pm-drop.bad { border-color:#DC2626; }
    .pm-drop i { font-size:1.3rem; }
    .pm-drop input { position:absolute; width:1px; height:1px; opacity:0; }
    .pm-nobank { font-size:.8rem; color:#92400E; background:#FEF5E7; border-radius:8px; padding:8px 10px; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('payForm');
    if (!form) return;
    const proofRequired = @json($proofRequired);   // the person's "Require proof of payment" tick, the same for every method
    const proof = document.getElementById('pmProof');
    const drop = proof.closest('.pm-drop');
    const nameEl = document.getElementById('pmProofName');
    const defaultName = nameEl.textContent;
    let balance = {{ json_encode(round($balance, 2)) }}, what = @json($payWhat ?? 'the booking');
    const cur = @json($currency);
    const amount = document.getElementById('pmAmount');
    const after = document.getElementById('pmAfter');

    function sync() {
        const m = (form.querySelector('input[name=method]:checked') || {}).value;
        form.querySelectorAll('.pm-section').forEach(fs => { const on = fs.dataset.method === m; fs.hidden = !on; fs.disabled = !on; });
        const req = !!proofRequired;
        proof.required = req;
        document.getElementById('pmProofStar').hidden = !req;
        document.getElementById('pmProofOpt').hidden = req;
    }
    function left() {
        const v = parseFloat(amount.value || '0');
        if (!balance) { after.textContent = ''; return; }
        const rest = Math.max(0, balance - v);
        after.textContent = v > balance + 0.005 && amount.max !== '' ? 'More than the balance due' : (rest < 0.005 ? 'Pays ' + what + ' in full' : 'Leaves ' + cur + ' ' + rest.toFixed(2) + ' due');
        after.style.color = v > balance + 0.005 && amount.max !== '' ? '#B91C1C' : '';
    }
    // Other pages (Client Sheet) point this one dialog at different records: detail = {action, ref, balance, what, cap, amount, label}
    form.addEventListener('pm:configure', e => {
        const d = e.detail || {};
        form.action = d.action; balance = +d.balance || 0; what = d.what || 'the payment';
        document.getElementById('pmRef').textContent = d.ref || '';
        document.getElementById('pmBalLabel').textContent = d.label || 'balance due';
        document.getElementById('pmBal').textContent = cur + ' ' + balance.toFixed(2);
        const full = form.querySelector('[data-pm-full]');
        full.dataset.pmFull = balance.toFixed(2); full.hidden = balance <= 0;
        amount.max = d.cap === false || balance <= 0 ? '' : balance;
        amount.value = d.amount !== undefined ? d.amount : (balance > 0 ? balance.toFixed(2) : '');
        form.querySelectorAll('[name="_stay"]').forEach(i => i.value = d.stay || '');
        left();
        amount.dispatchEvent(new Event('input'));
    });
    form.querySelectorAll('input[name=method]').forEach(r => r.addEventListener('change', sync));
    amount.addEventListener('input', left);
    form.querySelector('[data-pm-full]')?.addEventListener('click', e => { amount.value = e.currentTarget.dataset.pmFull; left(); amount.dispatchEvent(new Event('input')); });
    proof.addEventListener('change', () => {
        const f = proof.files[0];
        nameEl.textContent = f ? f.name + ' · ' + (f.size / 1048576).toFixed(1) + ' MB' : defaultName;
        drop.classList.toggle('has', !!f);
    });
    ['dragenter', 'dragover'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('over'); }));
    ['dragleave', 'drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('over'); }));
    drop.addEventListener('drop', e => { if (e.dataTransfer.files.length) { proof.files = e.dataTransfer.files; proof.dispatchEvent(new Event('change')); } });
    form.addEventListener('submit', () => { const b = document.getElementById('pmSubmit'); b.disabled = true; b.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving…'; });
    sync(); left();
    @if($pe->any())
    bootstrap.Modal.getOrCreateInstance(document.getElementById('paymentModal')).show();
    @endif
});
</script>
