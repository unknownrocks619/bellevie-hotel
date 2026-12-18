{{--
    "Record payment" for one guest stay on the Daily Sheet: the same dialog as bookings and leads (admin/bookings/_payment-modal),
    pointed at a stay by any button with data-pay='{"action","ref","balance","stay"}'. Include once per page. Opened from the guest
    panel it opens OVER the panel, which stays; the payment is then posted without leaving the page (_inplace-js): a refusal is written in
    the dialog, a save closes it and refreshes the panel. Opened from the page (Quick Pay) a refused payment reloads with the dialog open again.
--}}
@php
    $reStay = old('_stay') ? \App\Models\Sheet\Stay::with(['room', 'charges', 'allocations.payment', 'invoices'])->find(old('_stay')) : null;
    $reDue = $reStay ? max(0, $reStay->figures(today())['due']) : 0;
@endphp
@canroute('admin.sheet.payments.store')
@include('admin.bookings._payment-modal', [
    'proofModule' => 'sheet',
    'payAction' => $reStay ? route('admin.sheet.payments.store', $reStay) : '#',
    'payRef'    => $reStay ? $reStay->guest_name . ' · room ' . $reStay->room->number : '',
    'payWhat'   => 'what is due',
    'balance'   => round($reDue, 2),
    'currency'  => \App\Models\Setting::get('currency_symbol', '$'),
    'payHidden' => ['_stay' => '', '_back' => request()->getRequestUri(), 'pay_status' => ''],   // pay_status: the payment status the dialogue was opened under (the menu)
    'payExtra'  => 'admin.sheet._pay-extra',   // Against invoice, and (opt-in) Share with other rooms
    'payTop'    => 'admin.sheet._quickpay-pick',   // Quick Pay: pick the room first (shown only when opened from the Quick Pay button)
])
<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('payForm'), modalEl = document.getElementById('paymentModal');
    if (!form || !modalEl) return;
    @if($reStay)
    form.dispatchEvent(new CustomEvent('pm:configure', { detail: { action: @json(route('admin.sheet.payments.store', $reStay)), ref: @json($reStay->guest_name . ' · room ' . $reStay->room->number), balance: {{ round($reDue, 2) }}, label: 'due now', what: 'what is due', cap: false, amount: @json(old('amount')), stay: {{ $reStay->id }}, invoices: @json(app(\App\Services\StayBilling::class)->openInvoices($reStay)->all()), invoice: @json(old('invoice_id')) } }));
    @endif
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-pay]'); if (!b) return;
        e.preventDefault();
        var d = JSON.parse(b.dataset.pay); d.cap = false; d.label = 'due now'; d.what = 'what is due';
        var ps = form.querySelector('[name=pay_status]'); if (ps) ps.value = b.dataset.payStatus || '';
        // From the guest panel the dialog simply opens over it (the panel stays; a save refreshes it, see _inplace-js).
        form.dispatchEvent(new CustomEvent('pm:configure', { detail: d })); bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });
});
</script>
@endcanroute
