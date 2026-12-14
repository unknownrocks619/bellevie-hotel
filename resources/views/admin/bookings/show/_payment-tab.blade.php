{{-- Payment and invoice tab: itemised lines (pencil = inline editing), discount, tax, total, payments, refund toggle, then the invoice card. --}}
<section class="bk-card" id="payments">
    <div class="bk-h"><h2><i class="bi bi-receipt"></i>Payment</h2>
        <div class="d-flex align-items-center gap-2">
            @if($pay)<span class="bk-pill" style="background:{{ $pay['fg'] }}17;color:{{ $pay['fg'] === '#9CA3AF' ? '#4B5563' : $pay['fg'] }};"><i class="d"></i>{{ $pay['label'] }}</span>@endif
            @if($canRecordPay)<button type="button" class="bk-btn sm gold" data-bs-toggle="modal" data-bs-target="#paymentModal"><i class="bi bi-plus-lg"></i>Record payment</button>@endif
        </div>
    </div>
    <div class="bk-b">
        <table class="bk-rows">
            @foreach($people as $person)
                @include('admin.bookings._stay-line', ['editable' => $canStayEdit])
            @endforeach
            @if((float) $booking->discount_amount > 0)<tr><td class="bk-sub">Discount</td><td>− {{ $money($booking->discount_amount) }}</td></tr>@endif
            <tr><td class="bk-sub">{{ $taxLabel }}</td><td>{{ $money($booking->tax_amount) }}</td></tr>
            <tr class="total"><td>Total</td><td>{{ $money($booking->total_amount) }}</td></tr>
        </table>
        @include('admin.bookings.show._paybar')
        @include('admin.bookings.show._payments-list')
    </div>
</section>

@if($booking->isComplete() || $locked || $booking->collate_queued_at)
@php $liveInvoices = $invoices->sortBy(fn ($i) => $i->type === 'collated' ? 1 : 0); @endphp
<section class="bk-card" id="invoice">
    <div class="bk-h"><h2><i class="bi bi-file-earmark-text"></i>Invoice</h2>
        <div class="d-flex gap-2 align-items-center">
            @if($company)<span class="bk-pill" style="background:#F3F4F6;color:#4B5563;" title="{{ \App\Models\Company::INVOICE_TYPES[$company->invoice_type]['hint'] ?? '' }}"><i class="bi bi-buildings"></i>{{ $company->typeLabel() }}</span>@endif
            @if($locked)<span class="bk-pill" style="background:#EFF4FF;color:#1D4ED8;"><i class="bi bi-lock-fill"></i>Booking locked</span>
            @elseif($booking->collate_queued_at)<span class="bk-pill" style="background:#FBF6E6;color:var(--gold7);"><i class="bi bi-inboxes"></i>In collation queue</span>@endif
        </div>
    </div>
    <div class="bk-b">
        @include('admin.bookings.show._inv-rows')
        @include('admin.bookings.show._inv-actions')
    </div>
</section>
@else
<section class="bk-card" id="invoice"><div class="bk-b bk-small bk-muted">Invoicing opens once every guest has checked out.</div></section>
@endif
