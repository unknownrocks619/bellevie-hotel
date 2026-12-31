{{--
    Quote tab → "Payments": what the client has paid against the latest proforma (then the invoice) on a lead that has no
    booking. Same payments as on bookings (BookingPayment, `lead_id`). Inherits from leads/show: $lead, $money, $leadPayments,
    $payDue, $paidSum, $payBalance, $paidPct, $payBlocker, $canRecordPay, $canProof, $canDelPay, $canEditPay, $leadInvoice.
--}}
@once
<style>
    .ld-paybar { background:#FAFAFB; border:1px solid var(--lx-line); border-radius:10px; padding:12px 14px; margin-bottom:12px; }
    .ld-paybar .cap { font-size:.7rem; text-transform:uppercase; letter-spacing:.05em; color:var(--lx-ink3); font-weight:600; }
    .ld-paybar .fig { font-size:1.05rem; font-weight:600; }
    .ld-progress { height:6px; background:#E5E7EB; border-radius:99px; overflow:hidden; margin-top:10px; }
    .ld-progress span { display:block; height:100%; background:#16A34A; border-radius:99px; transition:width .3s; }
    .ld-pay { display:flex; gap:12px; align-items:flex-start; padding:11px 2px; border-top:1px solid var(--lx-line); }
    .ld-pay:first-of-type { border-top:0; }
    .ld-pay .ic { flex:none; width:34px; height:34px; border-radius:9px; background:var(--lx-gold50); color:var(--lx-gold700); display:flex; align-items:center; justify-content:center; }
</style>
@endonce
<div class="ld-card" id="lead-payments">
    <div class="ld-card-h"><h3><i class="bi bi-cash-stack"></i>Payments</h3>
        <div class="d-flex align-items-center gap-2">
            @if($payDue > 0 && $leadPayments->isNotEmpty())
                @php $full = $paidSum + 0.009 >= $payDue; @endphp
                <span class="lx-pill" style="background:{{ $full ? '#ECFDF3' : '#FEF5E7' }};color:{{ $full ? '#15803D' : '#B45309' }};"><i class="d"></i>{{ $full ? 'Paid' : 'Partial' }}</span>
            @endif
            @if($canRecordPay)<button type="button" class="lx-btn gold sm" data-bs-toggle="modal" data-bs-target="#paymentModal"><i class="bi bi-plus-lg"></i>Record payment</button>@endif
        </div>
    </div>
    <div class="ld-card-b">
    @if($payBlocker && $leadPayments->isEmpty())
        <div class="lx-muted lx-small">{{ $payBlocker }}</div>
    @else
        <div class="ld-paybar">
            <div class="d-flex justify-content-between flex-wrap gap-2 align-items-end">
                <div><div class="cap mb-1">{{ $leadInvoice ? 'Invoiced amount' : 'Proforma total' }}</div><div class="fig">{{ $money($payDue) }}</div></div>
                <div class="text-center"><div class="cap mb-1">Paid</div><div class="fig" style="color:#15803D;">{{ $money($paidSum) }}</div></div>
                <div class="text-end"><div class="cap mb-1">Balance</div><div class="fig" style="{{ $payBalance > 0 ? 'color:#B45309;' : '' }}">{{ $payBalance > 0 ? $money($payBalance) : 'Nothing due' }}</div></div>
            </div>
            <div class="ld-progress" role="progressbar" aria-valuenow="{{ $paidPct }}" aria-valuemin="0" aria-valuemax="100" aria-label="Paid {{ $paidPct }}%"><span style="width:{{ $paidPct }}%;"></span></div>
        </div>

        @forelse($leadPayments as $pm)
            <div class="ld-pay">
                <span class="ic"><i class="bi {{ $pm->methodIcon() }}"></i></span>
                <div style="min-width:0;flex:1;">
                    <div class="d-flex justify-content-between gap-2 flex-wrap">
                        <span class="fw-semibold">{{ $pm->methodLabel() }}@if($pm->reference) <span class="lx-muted fw-normal">· {{ $pm->reference }}</span>@endif</span>
                        <span class="fw-semibold" style="font-variant-numeric:tabular-nums;">{{ $money($pm->amount) }}</span>
                    </div>
                    <div class="lx-small lx-muted">{{ $pm->paid_at->format('d M Y') }}@foreach($pm->detailRows() as $k => $v)@if($v !== $pm->reference) · {{ $k }}: {{ $v }}@endif @endforeach</div>
                    <div class="lx-small lx-muted">Recorded by {{ $pm->creator->name ?? 'System' }}, {{ $pm->created_at->format('d M, H:i') }}</div>
                </div>
                <div class="d-flex gap-1 align-items-start">
                    @if($pm->proof_public_id)
                        @if($canProof)<a href="{{ route('admin.leads.payments.proof', [$lead, $pm]) }}" target="_blank" rel="noopener" class="lx-btn sm" title="{{ $pm->proof_name }}"><i class="bi {{ $pm->proof_format === 'pdf' ? 'bi-file-earmark-pdf' : 'bi-image' }}"></i>Proof</a>
                        @else<span class="lx-small lx-muted" title="Proof attached"><i class="bi bi-paperclip"></i></span>@endif
                    @endif
                    @if($canEditPay)<a href="{{ route('admin.leads.payments.edit', [$lead, $pm]) }}" class="lx-btn ghost icon sm" aria-label="Edit payment" title="Edit"><i class="bi bi-pencil"></i></a>@endif
                    @if($canDelPay)
                        <form method="POST" action="{{ route('admin.leads.payments.destroy', [$lead, $pm]) }}" class="m-0" data-confirm="Remove this {{ $pm->methodLabel() }} payment of {{ $money($pm->amount) }}? It stays in History.">@csrf @method('DELETE')
                            <button class="lx-btn ghost icon sm" style="color:#DC2626;" aria-label="Remove payment" title="Remove"><i class="bi bi-trash"></i></button></form>
                    @endif
                </div>
            </div>
        @empty
            <div class="lx-muted lx-small">No payment recorded yet.@if($canRecordPay) Use <b>Record payment</b> for a deposit or the full amount.@endif</div>
        @endforelse
        @if($payBlocker)<div class="lx-muted lx-small mt-2">{{ $payBlocker }}</div>@endif
    @endif
    </div>
</div>
