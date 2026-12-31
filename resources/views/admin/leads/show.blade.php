@extends('layouts.admin')
@section('page-title', 'Lead ' . $lead->reference)
@section('content')
{{--
    Lead page. Shell: variables, hero + facts card (show/_hero), alert banners (show/_alerts), tabs, modals.
    Overview, Quote and Documents render with the page; Activity, Stays and Website journey are fetched the first time
    their tab is opened (admin.leads.tab-activity|tab-stays|tab-journey), so the timeline and emails are not queried here.
--}}
@php
    use App\Models\Lead;
    $money = fn($v) => $currency . ' ' . number_format((float) $v, 2);
    $money0 = fn($v) => $currency . ' ' . number_format((float) $v, 0);
    $st = Lead::stageStyle($lead->status); // ['bg' => tint, 'fg' => colour] of its status (Settings → Statuses)
    $prio = Lead::PRIORITIES[$lead->priority] ?? null;
    $vat = \App\Models\Setting::vatLabel();
    $me = auth()->user();
    $invoiceNumbers = $lead->invoiceNumbers();
    $invoiced = $invoiceNumbers->isNotEmpty(); // invoiced → steps locked; an open lead can still be marked Confirmed / Lost
    $canStatusRoute = $me->canRoute('admin.leads.status');
    $canStatus = $canStatusRoute && !$invoiced;                                             // the stage steps
    $canOutcome = $canStatusRoute && (!$invoiced || $lead->invoicedStatusChoices());        // Confirmed / Lost buttons
    $leadInvoice = $lead->invoices()->with('creator:id,name')->first();
    $pastInvoices = $lead->invoices()->onlyTrashed()->with('deleter:id,name')->get();
    $invoiceBlocker = $lead->invoiceBlocker();
    $canInvoice = !$invoiceBlocker && $me->canRoute('admin.leads.invoices.store');
    $latestProforma = $lead->proformas->first();
    // Payments (a lead with no booking is paid against its proforma, then its invoice) and Normalisée
    $leadPayments = $lead->payments()->with('creator:id,name')->get();
    $payDue = $lead->amountDue();
    $paidSum = $lead->amountPaid();
    $payBalance = $lead->balance();
    $paidPct = $payDue > 0 ? (int) min(100, round($paidSum / $payDue * 100)) : 0;
    $payBlocker = $lead->paymentBlocker();
    $showPayments = $lead->activeBookings()->doesntExist() && ($lead->proformas->isNotEmpty() || $leadPayments->isNotEmpty());
    $canRecordPay = !$payBlocker && $payBalance > 0 && $me->canRoute('admin.leads.payments.store');
    $canProof = $me->canRoute('admin.leads.payments.proof');
    $canDelPay = $me->canRoute('admin.leads.payments.destroy') && (!$invoiced || $me->isSuperAdmin());
    $canEditPay = $me->canRoute('admin.leads.payments.edit') && (!$invoiced || $me->isSuperAdmin());
    $normRecord = $leadInvoice && $leadInvoice->type === 'normalisee' ? $leadInvoice : null;
    $nrmPaid = $lead->payments()->exists();   // Send to Normalisée only after a payment is recorded
    $canNrmSend = $canInvoice && !$leadInvoice && $nrmPaid && $me->canRoute('admin.invoices.lead-normalisee');
    $canNrmRecord = $leadInvoice && !$leadInvoice->normalisee_number && $nrmPaid && $me->canRoute('admin.invoices.normalisee');
    $canNrmAmend = $leadInvoice && $leadInvoice->normalisee_number && $me->canRoute('admin.invoices.normalisee') && ($me->isSuperAdmin() || $me->hasPermission('invoices', 'normalisee_amend'));
    $canNrmField = $canInvoice && $nrmPaid && $me->canRoute('admin.invoices.lead-normalisee') && !$normRecord;
    $normaliseeUrl = \App\Http\Controllers\Admin\InvoiceController::normaliseeUrl();
    $leadBookings = $lead->activeBookings()->with('room:id,name,room_number')->orderBy('id')->get();
    $wonInfo = [
        'name'     => $lead->contact_name,
        'room'     => $lead->needsRoomBooking(),
        'invoice'  => $lead->invoices()->get()->map->displayNumber()->join(', '), // invoiced already: the booking is a record, the invoice is attached to it
        'booked'   => $leadBookings->pluck('booking_reference')->join(', '),
        'already'  => $lead->status === 'won',
    ] + $lead->wonDates();
    $canWonFlow = $canOutcome || ($canStatusRoute && $lead->status === 'won' && $wonInfo['room']); // an invoiced, confirmed lead can still get its booking
    $canProforma = $me->canRoute('admin.leads.proformas.store') && !$lead->requirementsLockedFor($me);
    // At "Proforma Sent" the quote is what's being worked on, so that tab opens first (a #tab in the URL still wins).
    $openTab = $lead->status === 'quoted' ? 'quote' : 'overview';
    // Documents tab: only for users who can open documents.
    $canDocs = $me->canRoute('admin.documents.index');
    $leadDocs = $canDocs ? $lead->documents()->with('creator:id,name')->get() : collect();
    $roomItems = $lead->items->where('category', 'room');
    $roomCount = (float) $roomItems->sum('quantity');
    $waNumber = preg_replace('/\D+/', '', (string) $lead->phone);
    $fmtN = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $firstName = \Illuminate\Support\Str::before($lead->contact_name, ' ') ?: $lead->contact_name;
@endphp

@include('admin.leads._ui')
@include('admin.leads.show._styles')

<div class="lx" id="leadPage" data-lead="{{ $lead->id }}" data-open-tab-default="{{ $openTab }}">
    @include('admin.leads.show._hero')
    @include('admin.leads.show._alerts')

    <div class="ld-tabs" role="tablist" aria-label="Lead sections">
        <button type="button" class="{{ $openTab === 'overview' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-overview" role="tab" aria-controls="tab-overview" aria-selected="{{ $openTab === 'overview' ? 'true' : 'false' }}">Overview</button>
        <button type="button" class="{{ $openTab === 'quote' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-quote" role="tab" aria-controls="tab-quote" aria-selected="{{ $openTab === 'quote' ? 'true' : 'false' }}">Quote and payments<span class="n">{{ $lead->proformas->count() ?: '' }}</span></button>
        <button type="button" data-bs-toggle="tab" data-bs-target="#tab-proposal" role="tab" aria-controls="tab-proposal" aria-selected="false">Proposal<span class="n">{{ $lead->proposals()->count() ?: '' }}</span></button>
        @if($canDocs)<button type="button" data-bs-toggle="tab" data-bs-target="#tab-documents" role="tab" aria-controls="tab-documents" aria-selected="false">Documents<span class="n">{{ $leadDocs->count() ?: '' }}</span></button>@endif
        <button type="button" data-bs-toggle="tab" data-bs-target="#tab-activity" role="tab" aria-controls="tab-activity" aria-selected="false">Activity<span class="n">{{ $activityCount ?: '' }}</span></button>
        @if($staysCount > 0)<button type="button" data-bs-toggle="tab" data-bs-target="#tab-stays" role="tab" aria-controls="tab-stays" aria-selected="false">Stays and reviews<span class="n">{{ $staysCount }}</span></button>@endif
        @if($lead->visitorSession)<button type="button" data-bs-toggle="tab" data-bs-target="#tab-journey" role="tab" aria-controls="tab-journey" aria-selected="false">Website journey</button>@endif
    </div>

    <div class="tab-content">
        <div class="tab-pane fade {{ $openTab === 'overview' ? 'show active' : '' }}" id="tab-overview" role="tabpanel">@include('admin.leads._overview')</div>
        <div class="tab-pane fade {{ $openTab === 'quote' ? 'show active' : '' }}" id="tab-quote" role="tabpanel">@include('admin.leads._quote-tab')</div>
        <div class="tab-pane fade" id="tab-proposal" role="tabpanel">@include('admin.leads._proposal-tab')</div>
        @if($canDocs)
        <div class="tab-pane fade" id="tab-documents" role="tabpanel">@include('admin.leads._documents-tab', ['part' => 'pane'])</div>
        @endif
        <div class="tab-pane fade" id="tab-activity" role="tabpanel">
            <div data-lazy-url="{{ route('admin.leads.tab-activity', $lead) }}"><div class="ld-lazy"><span class="spinner-border" role="status"></span><div class="ld-sm mt-2">Loading activity…</div></div></div>
        </div>
        @if($staysCount > 0)
        <div class="tab-pane fade" id="tab-stays" role="tabpanel">
            <div data-lazy-url="{{ route('admin.leads.tab-stays', $lead) }}"><div class="ld-lazy"><span class="spinner-border" role="status"></span><div class="ld-sm mt-2">Loading stays…</div></div></div>
        </div>
        @endif
        @if($lead->visitorSession)
        <div class="tab-pane fade" id="tab-journey" role="tabpanel">
            <div data-lazy-url="{{ route('admin.leads.tab-journey', $lead) }}"><div class="ld-lazy"><span class="spinner-border" role="status"></span><div class="ld-sm mt-2">Loading the website journey…</div></div></div>
        </div>
        @endif
    </div>

@if($canWonFlow)
@include('admin.leads._won-flow')
<script>
document.querySelectorAll('[data-won]').forEach(function (btn) {
    btn.addEventListener('click', async function () {
        var choice = await leadWonAsk(@json($wonInfo));
        if (choice) leadWonSend(@json(route('admin.leads.status', $lead)), choice);
    });
});
</script>
@endif

@include('admin.leads.show._modal-invoice')

@if($canRecordPay)
    @include('admin.bookings._payment-modal', ['proofModule' => 'leads', 'balance' => $payBalance, 'payAction' => route('admin.leads.payments.store', $lead), 'payRef' => $lead->reference, 'payWhat' => $leadInvoice ? 'the invoice' : 'the proforma'])
@endif
@if($canNrmSend || $canNrmRecord || $canNrmAmend)
    @include('admin.bookings._normalisee-modal', ['normaliseeUrl' => $normaliseeUrl, 'nrmKind' => 'lead', 'nrmSubject' => 'lead', 'nrmAction' => route('admin.invoices.lead-normalisee', $lead), 'nrmConsent' => $lead->needsExemptionConsent(), 'nrmTotal' => $latestProforma ? number_format((float) $latestProforma->total, 2, '.', '') : '0.00'])
@endif

@if($canDocs)@include('admin.leads._documents-tab', ['part' => 'modals'])@endif
@include('admin.leads.show._modal-lost')
@include('admin.leads.show._modal-email')
</div>
@endsection

@push('page_script')
@include('admin.leads.show._script')
@endpush
