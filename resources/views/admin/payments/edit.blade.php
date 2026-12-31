{{-- Correct a recorded payment ("Edit payments"): one page for a booking, a lead, a guest on the Daily Sheet and a company.
     $payment, $paidOn, $who, $action, $back, $proofUrl, $module; $lines = how a sheet payment is spread (null = it follows the amount). --}}
@extends('layouts.admin')
@php
    use App\Models\BookingPayment;
    $title = 'Edit payment';
    $currency = \App\Models\Setting::get('currency_symbol', '$');
    $money = fn ($v) => $currency . number_format((float) $v, 2);
    $lines = $lines ?? null;
    $method = old('method', isset(BookingPayment::METHODS[$payment->method]) ? $payment->method : 'other');
    $banks = array_map(BookingPayment::bankLabel(...), BookingPayment::banks());
    $mustProve = !$payment->proof_public_id && auth()->user()->mustAttachProof($module);
    $errs = $errors->getBag('payment');
@endphp
@section('page-title', $title)
@section('page-sub', $who)
@section('content')
@include('admin.inventory._assets')
<div class="iv">
    @if($errs->any())
        <div class="alert alert-danger" role="alert">@foreach($errs->all() as $message)<div>{{ $message }}</div>@endforeach</div>
    @endif

    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="iv-card" style="max-width:860px;" id="payEdit">
        @csrf @method('PUT')
        @foreach($hidden ?? [] as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ old($name, $value) }}">@endforeach
        <div class="iv-card-b d-flex flex-column gap-3">
            <div class="iv-grid">
                <div>
                    <label class="l" for="method">Method</label>
                    <select class="form-select @if($errs->has('method')) is-invalid @endif" id="method" name="method">
                        @foreach(BookingPayment::METHODS as $key => $def)<option value="{{ $key }}" @selected($method === $key)>{{ $def['label'] }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="l" for="amount">Amount ({{ trim($currency) }})</label>
                    <input class="form-control @if($errs->has('amount')) is-invalid @endif" type="number" step="0.01" min="0.01" id="amount" name="amount" value="{{ old('amount', number_format((float) $payment->amount, 2, '.', '')) }}" required>
                </div>
                <div>
                    <label class="l" for="paid_at">Paid on</label>
                    <input class="form-control @if($errs->has('paid_at')) is-invalid @endif" type="date" id="paid_at" name="paid_at" max="{{ today()->toDateString() }}" value="{{ old('paid_at', $paidOn?->format('Y-m-d')) }}" required>
                </div>
            </div>

            @foreach(BookingPayment::METHODS as $key => $def)
                <fieldset class="iv-grid" data-method="{{ $key }}" @if($method !== $key) hidden disabled @endif>
                    @foreach($def['fields'] as $name => $f)
                        @php
                            $id = "d_{$key}_{$name}";
                            $value = old("details.$name", $payment->method === $key ? ($payment->details[$name] ?? '') : '');
                            $bad = $errs->has("details.$name") ? 'is-invalid' : '';
                        @endphp
                        <div @if($f['type'] === 'textarea') style="grid-column:1/-1;" @endif>
                            <label class="l" for="{{ $id }}">{{ $f['label'] }}</label>
                            @if($f['type'] === 'bank')
                                <select class="form-select {{ $bad }}" id="{{ $id }}" name="details[{{ $name }}]">
                                    <option value="">Pick a bank</option>
                                    @foreach(array_unique(array_merge($banks, $value !== '' ? [$value] : [])) as $bank)<option value="{{ $bank }}" @selected($value === $bank)>{{ $bank }}</option>@endforeach
                                </select>
                            @elseif($f['type'] === 'textarea')
                                <textarea class="form-control {{ $bad }}" id="{{ $id }}" name="details[{{ $name }}]" rows="2" maxlength="1000">{{ $value }}</textarea>
                            @else
                                <input class="form-control {{ $bad }}" type="{{ $f['type'] === 'date' ? 'date' : 'text' }}" id="{{ $id }}" name="details[{{ $name }}]" value="{{ $value }}" @if($f['type'] === 'last4') inputmode="numeric" maxlength="4" @else maxlength="120" @endif>
                            @endif
                        </div>
                    @endforeach
                </fieldset>
            @endforeach

            <div>
                <label class="l" for="proof">{{ $payment->proof_public_id ? 'Replace the proof' : 'Proof of payment' }} <span class="muted" style="font-weight:400">{{ $mustProve ? 'required' : 'optional' }}</span></label>
                <input class="form-control @if($errs->has('proof')) is-invalid @endif" type="file" id="proof" name="proof" accept=".jpg,.jpeg,.png,.webp,.heic,.pdf" @required($mustProve)>
                <div class="hint">
                    @if($payment->proof_public_id)
                        Attached now: @if($proofUrl)<a href="{{ $proofUrl }}" target="_blank" rel="noopener">{{ $payment->proof_name ?: 'open the proof' }}</a>@else{{ $payment->proof_name ?: 'a file' }}@endif. Leave this empty to keep it.
                    @else
                        A photo or PDF, up to {{ BookingPayment::PROOF_MAX_KB / 1024 }} MB.
                    @endif
                </div>
            </div>

            @if($lines)
                <div>
                    <span class="l d-block">How much of it goes to each stay</span>
                    <div style="overflow-x:auto;">
                        <table class="table table-sm align-middle mb-1">
                            <thead><tr><th>Guest</th><th>Room</th><th class="d-none d-md-table-cell">Arrived</th><th class="text-end d-none d-md-table-cell">Most it can take</th><th style="width:11rem;min-width:6.5rem;">Amount</th></tr></thead>
                            <tbody>
                            @foreach($lines as $id => $line)
                                <tr>
                                    <td>{{ $line['stay']->displayName() }}<div class="hint d-md-none">Arrived {{ $line['stay']->arrival_date?->format('d/m') }}@if($line['max'] !== null), at most {{ $money($line['max']) }}@endif</div>@if($line['refunded'] > 0)<div class="hint">{{ $money($line['refunded']) }} refunded from this payment</div>@endif</td>
                                    <td>{{ $line['stay']->room->number ?? '?' }}</td>
                                    <td class="d-none d-md-table-cell">{{ $line['stay']->arrival_date?->format('d/m/Y') }}</td>
                                    <td class="text-end d-none d-md-table-cell">{{ $line['max'] === null ? 'No limit' : $money($line['max']) }}</td>
                                    <td><input class="form-control form-control-sm text-end" type="number" step="0.01" min="0" name="apply[{{ $id }}]" data-apply value="{{ old("apply.$id", $line['amount'] > 0 ? number_format($line['amount'], 2, '.', '') : '') }}" aria-label="Amount for {{ $line['stay']->displayName() }}"></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="hint">The amounts must add up to the payment: <b id="applySum"></b></div>
                </div>
            @endif

            <div class="hint">History keeps what it was before and who changed it.</div>
        </div>
        <div class="iv-sticky">
            <a class="iv-btn" href="{{ $back }}">Cancel</a>
            <button class="iv-btn iv-btn-gold" type="submit">Save changes</button>
        </div>
    </form>
</div>
@endsection
@push('page_script')
<script>
(function () {
    const form = document.getElementById('payEdit');
    const method = form.querySelector('#method');
    // only the chosen method's fields are shown and sent
    method.addEventListener('change', () => form.querySelectorAll('fieldset[data-method]').forEach(set => {
        set.hidden = set.disabled = set.dataset.method !== method.value;
    }));

    const shares = [...form.querySelectorAll('[data-apply]')];
    const sum = document.getElementById('applySum');
    const amount = form.querySelector('#amount');
    function total() {
        const added = shares.reduce((t, i) => t + (parseFloat(i.value) || 0), 0);
        const want = parseFloat(amount.value) || 0;
        sum.textContent = added.toFixed(2) + ' of ' + want.toFixed(2);
        sum.style.color = Math.abs(added - want) < 0.005 ? '' : '#B91C1C';
    }
    if (sum) { [...shares, amount].forEach(i => i.addEventListener('input', total)); total(); }

    form.addEventListener('submit', () => form.querySelector('button[type="submit"]').disabled = true);
})();
</script>
@endpush
