@extends('layouts.admin')
@section('page-title', 'Lead ' . $lead->reference)
@section('content')
@php
    use App\Models\Lead;
    use App\Models\LeadActivity;
    $money = fn($v) => $currency . ' ' . number_format((float) $v, 2);
    $money0 = fn($v) => $currency . ' ' . number_format((float) $v, 0);
    $stages = ['new', 'contacted', 'quoted', 'negotiation']; // progress steps; won / lost are the outcome
    $currentIdx = array_search($lead->status, $stages, true);
    $st = Lead::STAGE_STYLES[$lead->status] ?? Lead::STAGE_STYLES['new'];
    $prio = Lead::PRIORITIES[$lead->priority] ?? null;
    $vat = \App\Models\Setting::vatLabel();
    $invoiceNumbers = $lead->invoiceNumbers();
    $invoiced = $invoiceNumbers->isNotEmpty(); // invoiced → steps locked; an open lead can still be marked Confirmed / Lost
    $canStatusRoute = auth()->user()->canRoute('admin.leads.status');
    $canStatus = $canStatusRoute && !$invoiced;                                             // the stage steps
    $canOutcome = $canStatusRoute && (!$invoiced || $lead->invoicedStatusChoices());        // Confirmed / Lost buttons
    $leadInvoice = $lead->invoices()->with('creator:id,name')->first();
    $pastInvoices = $lead->invoices()->onlyTrashed()->with('deleter:id,name')->get();
    $invoiceBlocker = $lead->invoiceBlocker();
    $canInvoice = !$invoiceBlocker && auth()->user()->canRoute('admin.leads.invoices.store');
    $latestProforma = $lead->proformas->first();
    $me = auth()->user();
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
        'room'     => $lead->needsRoomBooking() && !$invoiceNumbers->isNotEmpty(), // invoiced leads never get a booking
        'booked'   => $leadBookings->pluck('booking_reference')->join(', '),
        'already'  => $lead->status === 'won',
    ] + $lead->wonDates();
    $canProforma = auth()->user()->canRoute('admin.leads.proformas.store') && !$lead->requirementsLockedFor(auth()->user());
    // At "Proforma Sent" the quote is what's being worked on, so that tab opens first (a #tab in the URL still wins).
    $openTab = $lead->status === 'quoted' ? 'quote' : 'overview';
    // Documents tab: only for users who can open documents.
    $canDocs = auth()->user()->canRoute('admin.documents.index');
    $leadDocs = $canDocs ? $lead->documents()->with('creator:id,name')->get() : collect();
    $roomItems = $lead->items->where('category', 'room');
    $roomCount = (float) $roomItems->sum('quantity');
    $waNumber = preg_replace('/\D+/', '', (string) $lead->phone);
    $tlColors = ['proforma' => 'gold', 'payment' => 'green', 'stay' => 'green', 'review' => 'green', 'status' => 'grey', 'system' => 'grey', 'change' => 'grey'];
    $fmtN = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
@endphp

@include('admin.leads._ui')
<style>
    .ld-head { display:flex; justify-content:space-between; align-items:flex-start; gap:16px; flex-wrap:wrap; }
    .ld-name { font-family:'Inter',sans-serif; font-size:1.4rem; font-weight:600; margin:0; letter-spacing:-.01em; }
    .ld-meta { display:flex; flex-wrap:wrap; gap:4px 14px; color:var(--lx-ink3); font-size:.76rem; margin-top:6px; }
    .ld-stages { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:14px; margin:18px 0 16px; align-items:end; }
    .ld-steps { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:6px; }
    .ld-cap { font-size:.68rem; color:var(--lx-ink3); text-transform:uppercase; letter-spacing:.05em; font-weight:600; margin-bottom:6px; display:flex; align-items:center; gap:6px; }
    .ld-outcome { display:flex; gap:6px; padding-left:14px; border-left:1px dashed var(--lx-line2); }
    .ld-out { height:36px; border-radius:8px; border:1px solid var(--lx-line2); background:#fff; color:var(--lx-ink2); padding:0 14px; display:inline-flex; align-items:center; gap:7px; font-size:.8rem; font-weight:500; white-space:nowrap; }
    .ld-out.win:hover { border-color:#86EFAC; color:#15803D; background:#F0FDF4; }
    .ld-out.lose:hover { border-color:#FCA5A5; color:#DC2626; background:#FEF2F2; }
    .ld-out.is-won { background:#16A34A; border-color:#16A34A; color:#fff; font-weight:600; }
    .ld-out.is-lost { background:#FEF2F2; border-color:#FECACA; color:#B91C1C; font-weight:600; }
    .ld-out.is-inv { background:#0D1B2A; border-color:#0D1B2A; color:#fff; font-weight:600; }
    .ld-inv-pdf { font-size:.72rem; }
    .ld-out.reopen { border-style:dashed; }
    .ld-steps.closed .ld-st:not(.done) { opacity:.75; }
    .ld-stages form { margin:0; }
    .ld-progress { display:flex; align-items:center; gap:12px; margin:-6px 0 16px; font-size:.8rem; color:var(--lx-sub, #6B7280); }
    .ld-progress .t { font-weight:600; color:#374151; }
    .ld-progress .track { flex:1; height:6px; background:#EEF0F3; border-radius:99px; overflow:hidden; }
    .ld-progress .fill { height:100%; background:#C9A227; border-radius:99px; transition:width .3s; }
    .ld-progress.is-won .fill { background:#16A34A; }
    .ld-progress.is-lost .fill { background:#DC2626; opacity:.55; }
    .ld-progress .v { white-space:nowrap; }
    .ld-progress .v b { color:#0D1B2A; }
    .ld-st { width:100%; height:36px; border-radius:8px; border:1px solid var(--lx-line2); background:#fff; color:var(--lx-ink2); display:flex; align-items:center; justify-content:center; gap:7px; font-weight:500; font-size:.8rem; white-space:nowrap; transition:border-color .12s, color .12s, background .12s; }
    .ld-st .bi-circle { font-size:.7rem; color:#C3C8CF; }
    .ld-st .go { display:none; }
    .ld-st:not(:disabled):not(.done):hover { border-color:var(--lx-gold); color:var(--lx-gold700); background:var(--lx-gold50); }
    .ld-st:not(:disabled):not(.done):hover .bi-circle { display:none; }
    .ld-st:not(:disabled):not(.done):hover .go { display:inline; }
    .ld-st.done { background:var(--lx-gold50); border-color:var(--lx-gold100); color:var(--lx-gold700); }
    .ld-st.done:not(:disabled):hover { border-color:var(--lx-gold); }
    .ld-st.cur { background:var(--lx-navy); border-color:var(--lx-navy); color:#fff; font-weight:600; }
    .ld-st.won { background:#16A34A; border-color:#16A34A; color:#fff; font-weight:600; }
    .ld-st:disabled { cursor:default; }
    .ld-lost { height:36px; border-radius:8px; border:1px solid var(--lx-line2); background:#fff; color:var(--lx-ink2); padding:0 12px; display:flex; align-items:center; gap:6px; font-size:.8rem; white-space:nowrap; }
    .ld-lost:hover { border-color:#FCA5A5; color:#DC2626; }
    .ld-lost.is-lost { background:#FEF2F2; border-color:#FECACA; color:#B91C1C; }
    .ld-grid { display:grid; grid-template-columns:minmax(0,1fr) 410px; gap:18px; align-items:start; }
    .ld-tabs { display:flex; gap:4px; padding:0 14px; border-bottom:1px solid var(--lx-line); overflow-x:auto; }
    .ld-tabs button { padding:12px 8px; color:var(--lx-ink2); font-weight:500; border:0; background:none; border-bottom:2px solid transparent; margin-bottom:-1px; white-space:nowrap; font-size:.86rem; }
    .ld-tabs button:hover { color:var(--lx-ink); }
    .ld-tabs button.active { color:var(--lx-ink); border-bottom-color:var(--lx-gold); }
    .ld-tabs .n { color:var(--lx-ink3); font-size:.74rem; margin-left:3px; }
    .ld-facts { display:grid; grid-template-columns:repeat(auto-fill, minmax(150px, 1fr)); gap:14px 18px; }
    .ld-fact .l { font-size:.72rem; color:var(--lx-ink3); }
    .ld-fact .v { font-weight:500; margin-top:3px; overflow-wrap:anywhere; }
    .ld-fact .v.big { font-size:1.05rem; font-weight:600; }
    .ld-rates { width:100%; border-collapse:collapse; }
    .ld-rates td { padding:10px 0; border-bottom:1px dashed var(--lx-line); vertical-align:top; }
    .ld-rates tr:last-child td { border-bottom:0; }
    .ld-rates td + td { padding-left:12px; }
    .ld-rates .num { text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; }
    .ld-pf { display:flex; align-items:center; gap:12px; padding:10px 12px; border:1px solid var(--lx-line); border-radius:10px; }
    .ld-pf .ic { width:34px; height:34px; border-radius:8px; background:var(--lx-gold50); color:var(--lx-gold700); display:flex; align-items:center; justify-content:center; flex:none; }
    .ld-pf.old { opacity:.7; }
    .ld-composer { border:1px solid var(--lx-line2); border-radius:10px; overflow:hidden; }
    .ld-composer .types { position:relative; display:flex; flex-wrap:wrap; gap:2px; padding:6px; border-bottom:1px solid var(--lx-line); background:#FCFCFD; }
    .ld-composer .types label { height:28px; padding:0 9px; border-radius:6px; color:var(--lx-ink2); display:flex; gap:5px; align-items:center; font-size:.78rem; cursor:pointer; margin:0; white-space:nowrap; }
    .ld-composer .types input:checked + label { background:#fff; color:var(--lx-ink); box-shadow:0 0 0 1px var(--lx-line2); font-weight:600; }
    .ld-composer .types input:focus-visible + label { box-shadow:0 0 0 3px rgba(201,162,39,.35); }
    .ld-composer textarea { width:100%; border:0; resize:vertical; padding:10px 12px; font:inherit; font-size:.86rem; min-height:72px; outline:none; display:block; }
    .ld-composer .bar { display:flex; align-items:center; gap:6px; padding:8px; border-top:1px solid var(--lx-line); flex-wrap:wrap; }
    .ld-composer .bar input[type=datetime-local] { height:28px; font-size:.76rem; border:1px solid var(--lx-line2); border-radius:6px; padding:0 6px; min-width:0; }
    .ld-tl { position:relative; padding-left:28px; margin-top:18px; }
    .ld-tl:before { content:''; position:absolute; left:10px; top:6px; bottom:6px; width:1px; background:var(--lx-line2); }
    .ld-composer .ld-files { display:flex; flex-wrap:wrap; gap:6px; padding:0 12px 8px; }
    .ld-composer .ld-files .f { display:inline-flex; align-items:center; gap:6px; font-size:.76rem; background:#F6F7F9; border:1px solid var(--lx-line2); border-radius:6px; padding:3px 4px 3px 8px; max-width:100%; }
    .ld-composer .ld-files .f span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; max-width:200px; }
    .ld-composer .ld-files .f button { border:0; background:none; color:var(--lx-ink3, #94A3B8); padding:0 4px; line-height:1; }
    .ld-att { display:flex; flex-wrap:wrap; gap:6px; margin-top:6px; }
    .ld-att a { display:inline-flex; align-items:center; gap:6px; font-size:.76rem; background:#F6F7F9; border:1px solid var(--lx-line2); border-radius:6px; padding:3px 8px; color:var(--lx-ink2); text-decoration:none; max-width:100%; }
    .ld-att a:hover { background:var(--lx-gold50); border-color:var(--lx-gold100); color:var(--lx-gold700); }
    .ld-att a em { font-style:normal; color:#94A3B8; }
    .ld-ti { position:relative; margin-bottom:16px; }
    .ld-ti .dot { position:absolute; left:-28px; top:0; width:21px; height:21px; border-radius:50%; background:#fff; border:1px solid var(--lx-line2); display:flex; align-items:center; justify-content:center; font-size:.62rem; color:var(--lx-ink2); }
    .ld-ti .dot.gold { background:var(--lx-gold50); border-color:var(--lx-gold100); color:var(--lx-gold700); }
    .ld-ti .dot.green { background:#ECFDF3; border-color:#BBF7D0; color:#16A34A; }
    .ld-ti .dot.grey { background:#F7F8FA; color:var(--lx-ink3); }
    .ld-ti .who { font-size:.8rem; }
    .ld-ti .when { color:var(--lx-ink3); font-size:.72rem; }
    .ld-ti .body { margin-top:3px; color:var(--lx-ink2); line-height:1.5; white-space:pre-line; font-size:.84rem; overflow-wrap:anywhere; }
    .ld-tl.collapsed .ld-ti.extra { display:none; }
    .ld-ti.flash { animation:ldFlash 2.4s ease-out; border-radius:8px; }
    @keyframes ldFlash { 0%, 40% { background:var(--lx-gold50); box-shadow:0 0 0 6px var(--lx-gold50); } 100% { background:transparent; box-shadow:0 0 0 6px transparent; } }
    .ld-ti .subj { font-weight:600; color:var(--lx-ink); margin-top:3px; font-size:.84rem; }
    .ld-ti .to { color:var(--lx-ink3); font-size:.72rem; }
    .ld-ti .acts { display:flex; gap:4px; margin-top:6px; }
    .ld-ti .acts .lx-btn { height:26px; font-size:.74rem; padding:0 8px; }
    .em-modal .modal-content { border-radius:14px; overflow:hidden; }
    .em-modal .em-grid { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr); min-height:560px; }
    .em-modal .em-form { padding:18px 20px; border-right:1px solid var(--lx-line); display:flex; flex-direction:column; gap:10px; }
    .em-modal .em-field { display:grid; grid-template-columns:62px minmax(0,1fr); align-items:center; gap:8px; }
    .em-modal .em-field > label { font-size:.78rem; color:var(--lx-ink3); margin:0; }
    .em-modal textarea { min-height:260px; flex:1; resize:vertical; }
    .em-modal .em-preview { background:#F4F4F4; display:flex; flex-direction:column; }
    .em-modal .em-preview .h { padding:10px 16px; font-size:.74rem; color:var(--lx-ink3); display:flex; justify-content:space-between; border-bottom:1px solid var(--lx-line); background:#fff; }
    .em-modal iframe { border:0; width:100%; flex:1; min-height:500px; background:#F4F4F4; }
    @media (max-width: 991px) { .em-modal .em-grid { grid-template-columns:1fr; } .em-modal .em-preview { display:none; } }
    @media (max-width: 1199px) { .ld-grid { grid-template-columns:minmax(0,1fr); } }
    @media (max-width: 991px) { .ld-stages { grid-template-columns:1fr; } .ld-outcome { padding-left:0; border-left:0; } }
    @media (max-width: 575px) { .ld-steps { grid-template-columns:repeat(2, minmax(0,1fr)); } }
</style>

<div class="lx">
    <div class="lx-crumb"><a href="{{ route('admin.leads.index', ['restore' => 1]) }}" class="lx-back"><i class="bi bi-arrow-left"></i>Back to leads</a><span><a href="{{ route('admin.leads.index', ['restore' => 1]) }}">Leads</a> <i class="bi bi-chevron-right" style="font-size:.6rem;"></i> {{ $lead->reference }}</span></div>

    {{-- Header --}}
    <div class="ld-head">
        <div class="d-flex gap-3 align-items-start" style="min-width:0;">
            <x-admin-avatar :name="$lead->contact_name" :seed="'lead' . $lead->id" size="lg" />
            <div style="min-width:0;">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h1 class="ld-name">{{ $lead->contact_name }}</h1>
                    <span class="lx-pill" style="background:{{ $st['bg'] }};color:{{ $st['fg'] }};"><i class="d"></i>{{ $lead->status_label }}@if($lead->status === 'lost' && $lead->lost_reason) · {{ Lead::LOST_REASONS[$lead->lost_reason] ?? '' }}@endif</span>
                    @if($prio)<span class="lx-pill" style="background:{{ $prio['color'] }}1a;color:{{ $prio['color'] }};"><i class="bi bi-flag"></i>{{ $prio['label'] }}</span>@endif
                </div>
                @if($lead->position || $lead->organization)
                    <div class="lx-sub mt-1">{{ collect([$lead->position, $lead->organization])->filter()->join(' · ') }}</div>
                @endif
                <div class="ld-meta">
                    <span>{{ $lead->reference }}</span>
                    <span><i class="bi bi-signpost-split me-1"></i>{{ Lead::SOURCES[$lead->source] ?? $lead->source }}@if($lead->visitorSession) · {{ $lead->visitorSession->source_label }}@endif</span>
                    <span>Created {{ $lead->created_at->format('d M Y') }}@if($lead->creator) by <b class="fw-semibold" style="color:var(--lx-ink2, #374151);">{{ $lead->creator->name }}</b>@endif</span>
                </div>
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @if($lead->phone && \App\Support\Contact::visible())<a href="tel:{{ $lead->phone }}" class="lx-btn icon" title="Call {{ $lead->phone }}" aria-label="Call"><i class="bi bi-telephone"></i></a>@endif
            @if($lead->email)
                @canroute('admin.leads.emails.store')
                    <button type="button" class="lx-btn" data-email-compose title="Write an email to @contactEmail($lead->email)"><i class="bi bi-envelope"></i>Email</button>
                @else
                    @contacts<a href="mailto:{{ $lead->email }}" class="lx-btn icon" title="Email {{ $lead->email }}" aria-label="Email"><i class="bi bi-envelope"></i></a>@endcontacts
                @endcanroute
            @endif
            @if(strlen($waNumber) >= 8 && \App\Support\Contact::visible())<a href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener" class="lx-btn icon" title="WhatsApp" aria-label="WhatsApp"><i class="bi bi-whatsapp"></i></a>@endif
            @canroute('admin.leads.edit')
            <a href="{{ route('admin.leads.edit', $lead) }}" class="lx-btn"><i class="bi bi-pencil"></i>Edit</a>
            @endcanroute
            @if($canProforma)
            <button type="button" class="lx-btn dark" id="newProformaBtn"><i class="bi bi-receipt"></i>New proforma</button>
            @endif
            @if(auth()->user()->canRoute('admin.leads.destroy') || (auth()->user()->canRoute('admin.leads.spam') && !$lead->isSpam() && !$lead->spamBlocker()))
            <div class="dropdown">
                <button type="button" class="lx-btn ghost icon" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More actions"><i class="bi bi-three-dots"></i></button>
                <ul class="dropdown-menu dropdown-menu-end" style="border-radius:10px;font-size:.85rem;">
                    @if(auth()->user()->canRoute('admin.leads.spam') && !$lead->isSpam() && !$lead->spamBlocker())
                    <li><form action="{{ route('admin.leads.spam', $lead) }}" method="POST" data-confirm="Move lead {{ $lead->reference }} to Spam? It leaves the pipeline, counts and reports.">@csrf
                        <button class="dropdown-item"><i class="bi bi-shield-exclamation me-2"></i>Mark as spam</button></form></li>
                    @endif
                    @canroute('admin.leads.destroy')
                    <li><form action="{{ route('admin.leads.destroy', $lead) }}" method="POST" data-confirm="Delete lead {{ $lead->reference }}? This cannot be undone.">@csrf @method('DELETE')
                        <button class="dropdown-item text-danger"><i class="bi bi-trash me-2"></i>Delete lead</button></form></li>
                    @endcanroute
                </ul>
            </div>
            @endif
        </div>
    </div>

    @if($lead->isSpam())
        <div class="lx-alert warn"><i class="bi bi-shield-exclamation"></i><div><b>This lead is filed as spam{{ $lead->spam_by ? '' : ' automatically' }}.</b> {{ $lead->spam_reason }} It sends no alerts and is left out of the pipeline, counts and reports.
            @canroute('admin.leads.spam.restore')<form action="{{ route('admin.leads.spam.restore', $lead) }}" method="POST" class="d-inline">@csrf @method('DELETE')<button class="btn btn-link p-0 align-baseline" style="font-size:inherit;">Not spam: restore it</button></form>@endcanroute</div></div>
    @endif

    {{-- Stage bar: the steps of working the enquiry, then the outcome (won or lost) kept apart --}}
    @php
        $closed = in_array($lead->status, ['won', 'lost'], true);
        // Where a closed lead got to before it was decided (for ticking the steps).
        $reachedIdx = $closed ? ($pg0 = $lead->progress)['step'] - 1 : $currentIdx;
        if ($lead->status === 'won') { $reachedIdx = count($stages); }
    @endphp
    <div class="ld-stages">
        <div>
            <div class="ld-cap"><i class="bi bi-signpost-2"></i>Stage</div>
            <div class="ld-steps {{ $closed ? 'closed' : '' }}">
                @foreach($stages as $i => $s)
                    @php $cls = $lead->status === $s ? 'cur' : ($reachedIdx !== false && $reachedIdx !== null && $i < $reachedIdx ? 'done' : ''); @endphp
                    <form action="{{ route('admin.leads.status', $lead) }}" method="POST">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="{{ $s }}">
                        <button type="submit" class="ld-st {{ $cls }}" @if($invoiced) title="Invoiced: these steps are locked{{ $lead->invoicedStatusChoices() ? ' (Confirmed or Lost can still be chosen)' : '' }}" @endif @if($closed && !$invoiced) data-confirm="Reopen this lead at “{{ Lead::STATUSES[$s]['label'] }}”?{{ $leadBookings->isNotEmpty() ? ' Booking ' . $wonInfo['booked'] . ' stays: cancel it on the booking page if the deal is off.' : '' }}" @endif @if($closed && !$invoiced) title="Reopen at this step" @endif @disabled(!$canStatus || $lead->status === $s)>
                            @if($cls === 'done')<i class="bi bi-check2"></i>@elseif($cls === '')<i class="bi bi-circle"></i><i class="bi bi-arrow-right-short go"></i>@endif{{ Lead::STATUSES[$s]['label'] }}
                        </button>
                    </form>
                @endforeach
            </div>
        </div>
        <div>
            <div class="ld-cap" style="padding-left:14px;"><i class="bi bi-flag"></i>Outcome</div>
            <div class="ld-outcome">
                @if($lead->status === 'won')
                    <span class="ld-out is-won"><i class="bi bi-trophy"></i>Confirmed{{ $lead->closed_at ? ' · ' . $lead->closed_at->format('d M Y') : '' }}</span>
                    @if($invoiced)
                        <span class="ld-out is-inv" title="Invoiced: the stage is locked. Delete the invoice to change it."><i class="bi bi-lock-fill"></i>Invoiced · {{ $invoiceNumbers->join(', ') }}</span>
                    @else
                        @if($canStatus && $wonInfo['room'] && $leadBookings->isEmpty() && auth()->user()->canRoute('admin.bookings.store'))
                            <button type="button" class="ld-out win" data-won><i class="bi bi-calendar-plus"></i>Create booking</button>
                        @endif
                        @if($canInvoice)
                            <button type="button" class="ld-out win" data-bs-toggle="modal" data-bs-target="#leadInvoiceModal"><i class="bi bi-receipt"></i>Generate invoice</button>
                        @endif
                        @if($canNrmSend)
                            <button type="button" class="ld-out win" data-bs-toggle="modal" data-bs-target="#normaliseeModal" data-open-dgi="lead-{{ $lead->id }}"><i class="bi bi-send"></i><span>Send to Normalisée</span></button>
                        @endif
                    @endif
                @elseif($lead->status === 'lost')
                    <span class="ld-out is-lost"><i class="bi bi-x-circle"></i>Lost{{ $lead->lost_reason ? ' · ' . (Lead::LOST_REASONS[$lead->lost_reason] ?? '') : '' }}</span>
                    @if($invoiced)<span class="ld-out is-inv" title="Invoiced: the stage is locked. Delete the invoice to change it."><i class="bi bi-lock-fill"></i>Invoiced · {{ $invoiceNumbers->join(', ') }}</span>@endif
                @else
                    @if($canOutcome)
                        <button type="button" class="ld-out win" data-won><i class="bi bi-check2-circle"></i>Confirmed</button>
                        <button type="button" class="ld-out lose" data-bs-toggle="modal" data-bs-target="#lostModal"><i class="bi bi-x-circle"></i>Lost</button>
                    @else
                        <span class="ld-out" style="color:var(--lx-ink3);">Open</span>
                    @endif
                    @if($invoiced)<span class="ld-out is-inv" title="Invoiced: only Confirmed or Lost can be chosen now. Delete the invoice to change the stage."><i class="bi bi-receipt"></i>Invoiced · {{ $invoiceNumbers->join(', ') }}</span>@endif
                @endif
            </div>
        </div>
    </div>
    @if($leadBookings->isNotEmpty())
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3 lx-small">
            <span class="lx-muted"><i class="bi bi-calendar-check me-1"></i>{{ \Illuminate\Support\Str::plural('Booking', $leadBookings->count()) }}</span>
            @foreach($leadBookings as $bk)
                @if(auth()->user()->canRoute('admin.bookings.show'))<a href="{{ route('admin.bookings.show', $bk) }}" class="lx-btn sm">@else<span class="lx-btn sm">@endif
                    <b>{{ $bk->booking_reference }}</b> · {{ $bk->room->name ?? 'Room' }}@if($bk->room?->room_number) #{{ $bk->room->room_number }}@endif · {{ $bk->check_in->format('d M') }} – {{ $bk->check_out->format('d M') }}
                @if(auth()->user()->canRoute('admin.bookings.show'))</a>@else</span>@endif
            @endforeach
        </div>
    @endif
    @php $pg = $lead->progress; @endphp
    <div class="ld-progress {{ $pg['lost'] ? 'is-lost' : ($pg['won'] ? 'is-won' : '') }}" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pg['pct'] }}" aria-label="Pipeline progress">
        <span class="t">Progress</span>
        <div class="track"><div class="fill" style="width:{{ $pg['pct'] }}%;"></div></div>
        <span class="v"><b>{{ $pg['pct'] }}%</b> · {{ $pg['label'] }}</span>
    </div>

    {{-- Alerts --}}
    @if($lead->is_decision_overdue)
        <div class="lx-alert danger"><i class="bi bi-exclamation-triangle"></i><div><b>Decision was due {{ $lead->expected_decision_date->format('d M Y') }}.</b> Call {{ \Illuminate\Support\Str::before($lead->contact_name, ' ') }}, then mark this lead confirmed or lost. @if(auth()->user()->canRoute('admin.leads.activity')) <a href="#" data-log="call">Log call</a>@endif</div></div>
    @elseif($lead->is_follow_up_overdue)
        <div class="lx-alert warn"><i class="bi bi-alarm"></i><div>Follow-up was due <b>{{ $lead->next_follow_up_at->format('d M Y, g:i A') }}</b> ({{ $lead->next_follow_up_at->diffForHumans() }}).@if(auth()->user()->canRoute('admin.leads.activity')) <a href="#" data-log="call">Log activity</a>@endif</div></div>
    @endif
    @if($lead->tax_exempt && !$lead->taxDocumentReady())
        @if($lead->taxDetailsMissing())
        <div class="lx-alert warn"><i class="bi bi-buildings"></i><div><b>{{ $vat }} exempt: fill in the {{ implode(' and ', $lead->taxDetailsMissing()) }}.</b>
            Only companies are exempt, not individuals. Until it is filled in and the exemption document is uploaded, this lead can't be quoted, confirmed, booked, invoiced or paid.</div></div>
        @else
        <div class="lx-alert warn"><i class="bi bi-file-earmark-lock"></i><div><b>{{ $vat }} exempt: the exemption document isn't uploaded.</b>
            {{ $lead->tax_exempt_document ? 'Needed: ' . $lead->tax_exempt_document . '. ' : '' }}Until it is, this lead can't be quoted, confirmed, booked, invoiced or paid.
            @if($canDocs)<a href="#documents" data-open-tab="documents">Upload it in the Documents tab</a>.@else Ask someone with Documents access to upload it.@endif</div></div>
        @endif
    @endif
    @error('proforma')<div class="lx-alert danger"><i class="bi bi-exclamation-circle"></i><div>{{ $message }}</div></div>@enderror

    <div class="ld-grid">
        {{-- Main --}}
        <div class="lx-card" style="min-width:0;">
            <div class="ld-tabs" role="tablist">
                <button type="button" class="{{ $openTab === 'overview' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-overview" role="tab" aria-controls="tab-overview" aria-selected="{{ $openTab === 'overview' ? 'true' : 'false' }}">Overview</button>
                <button type="button" class="{{ $openTab === 'quote' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-quote" role="tab" aria-controls="tab-quote" aria-selected="{{ $openTab === 'quote' ? 'true' : 'false' }}">Quote and proformas<span class="n">{{ $lead->proformas->count() ?: '' }}</span></button>
                @if($canDocs)<button type="button" data-bs-toggle="tab" data-bs-target="#tab-documents" role="tab" aria-controls="tab-documents" aria-selected="false">Documents<span class="n">{{ $leadDocs->count() ?: '' }}</span></button>@endif
                @if($stays->isNotEmpty())<button type="button" data-bs-toggle="tab" data-bs-target="#tab-stays" role="tab" aria-controls="tab-stays" aria-selected="false">Stays and reviews<span class="n">{{ $stays->count() }}</span></button>@endif
                @if($lead->visitorSession)<button type="button" data-bs-toggle="tab" data-bs-target="#tab-journey" role="tab" aria-controls="tab-journey" aria-selected="false">Website journey</button>@endif
            </div>
            <div class="tab-content">
                {{-- OVERVIEW --}}
                <div class="tab-pane fade {{ $openTab === 'overview' ? 'show active' : '' }}" id="tab-overview" role="tabpanel">
                    @include('admin.leads._overview')
                </div>

                {{-- QUOTE --}}
                <div class="tab-pane fade {{ $openTab === 'quote' ? 'show active' : '' }}" id="tab-quote" role="tabpanel">
                    <div class="ov" style="padding-bottom:0;">@include('admin.leads._rates-card', ['ctx' => 'qt'])</div>
                    <div class="lx-sec">
                        <div class="lx-sec-h"><div class="t">Proformas</div></div>
                        @if($lead->proformas->isNotEmpty())
                            <div class="row g-2">
                                @php $canPrint = auth()->user()->canRoute('admin.leads.proformas.show'); @endphp
                                @foreach($lead->proformas as $pf)
                                    @php $onlyOfCurrent = $pf->requirement_version === $lead->requirement_version && $lead->currentProformas()->count() === 1; @endphp
                                    <div class="col-md-6">
                                        <div class="ld-pf {{ $loop->first ? '' : 'old' }}">
                                            <span class="ic"><i class="bi bi-file-earmark-text"></i></span>
                                            <div style="flex:1;min-width:0;">
                                                @if($canPrint)<a href="{{ route('admin.leads.proformas.show', [$lead, $pf]) }}" target="_blank" class="fw-semibold text-reset text-decoration-none">{{ $pf->number }}</a>@else<span class="fw-semibold">{{ $pf->number }}</span>@endif
                                                @if($loop->first)<span class="lx-pill" style="background:var(--lx-gold50);color:var(--lx-gold700);height:18px;font-size:.66rem;">Latest</span>@endif
                                                <div class="lx-muted lx-small">Requirement v{{ $pf->requirement_version }} · {{ $pf->issue_date->format('d M') }}@if($pf->valid_until) · valid till {{ $pf->valid_until->format('d M') }}@endif</div>
                                            </div>
                                            <div class="fw-semibold text-nowrap">{{ $money0($pf->total) }}</div>
                                            @if($canPrint)<a href="{{ route('admin.leads.proformas.show', [$lead, $pf]) }}" target="_blank" class="lx-btn ghost icon sm" title="Print" aria-label="Print {{ $pf->number }}"><i class="bi bi-printer"></i></a>@endif
                                            @if(isset($attachableDocs['proforma:' . $pf->id]) && $lead->email && auth()->user()->canRoute('admin.leads.emails.store'))<button type="button" class="lx-btn ghost icon sm" data-email-doc="proforma:{{ $pf->id }}" title="Send {{ $pf->number }} by email" aria-label="Send {{ $pf->number }} by email" style="color:#8A6D12;"><i class="bi bi-envelope-paper"></i></button>@endif @if(isset($attachableDocs['proforma:' . $pf->id]) && !$lead->email && auth()->user()->canRoute('admin.leads.emails.store'))<span class="d-inline-block" title="This lead has no email address. Add one under Contact to send {{ $pf->number }} by email."><button type="button" class="lx-btn ghost icon sm" disabled style="opacity:.45;pointer-events:none;"><i class="bi bi-envelope-paper"></i></button></span>@endif
                                            @if($loop->first && $canInvoice)<button type="button" class="lx-btn ghost icon sm" data-bs-toggle="modal" data-bs-target="#leadInvoiceModal" title="Generate invoice from {{ $pf->number }}" aria-label="Generate invoice from {{ $pf->number }}" style="color:#8A6D12;"><i class="bi bi-receipt"></i></button>@endif
                                            @canroute('admin.leads.proformas.destroy')
                                            <form action="{{ route('admin.leads.proformas.destroy', [$lead, $pf]) }}" method="POST" data-confirm="{{ 'Delete proforma ' . $pf->number . '?' . ($onlyOfCurrent ? ' The requirements it locks become editable again.' : '') }}">@csrf @method('DELETE')
                                                <button class="lx-btn ghost icon sm" title="Delete" aria-label="Delete {{ $pf->number }}" style="color:#DC2626;"><i class="bi bi-trash"></i></button></form>
                                            @endcanroute
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="lx-muted lx-small">No proforma issued yet.@if($canProforma && $lead->items->isNotEmpty()) Use <b>Generate proforma</b> on the lines above.@endif</div>
                        @endif
                    </div>
                    @if($showPayments)@include('admin.leads._payments-card')@endif
                    <div class="lx-sec" id="lead-invoice">
                        <div class="lx-sec-h"><div class="t">Invoice</div>
                            <div class="d-flex gap-2">
                                @if($canNrmSend)<button type="button" class="lx-btn sm" style="color:#15803D;border-color:#BBE5C8;" data-bs-toggle="modal" data-bs-target="#normaliseeModal" data-open-dgi="lead-{{ $lead->id }}"><i class="bi bi-send"></i><span>Send to Normalisée</span></button>@endif
                                @if($canInvoice)<button type="button" class="lx-btn dark sm" data-bs-toggle="modal" data-bs-target="#leadInvoiceModal"><i class="bi bi-receipt"></i>Generate invoice</button>@endif
                            </div>
                        </div>
                        @if($leadInvoice)
                            @php $canOpenInv = auth()->user()->canRoute('admin.leads.invoices.show') && $leadInvoice->number; @endphp
                            <div class="ld-pf">
                                <span class="ic" style="background:{{ $normRecord ? '#15803D' : '#0D1B2A' }};color:#fff;"><i class="bi {{ $normRecord ? 'bi-patch-check' : 'bi-receipt' }}"></i></span>
                                <div style="flex:1;min-width:0;">
                                    @if($canOpenInv)<a href="{{ route('admin.leads.invoices.show', [$lead, $leadInvoice]) }}" target="_blank" class="fw-semibold text-reset text-decoration-none">{{ $leadInvoice->displayNumber() }}</a>@else<span class="fw-semibold">{{ $leadInvoice->displayNumber() }}</span>@endif
                                    <div class="lx-muted lx-small">{{ $leadInvoice->issue_date->format('d M Y') }} · from {{ $leadInvoice->lead_snapshot['proforma'] ?? 'proforma' }}@if($leadInvoice->creator) · by {{ $leadInvoice->creator->name }}@endif</div>
                                    @if($leadInvoice->normalisee_number)
                                        <div class="lx-small" style="color:#15803D;"><i class="bi bi-patch-check-fill"></i> Normalisée <b>{{ $leadInvoice->normalisee_number }}</b>@if($leadInvoice->normalisee_date) · {{ $leadInvoice->normalisee_date->format('d M Y') }}@endif
                                            @if($canNrmAmend)<button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline" style="font-size:.76rem;" data-nrm-edit data-action="{{ route('admin.invoices.normalisee', $leadInvoice) }}" data-title="Amend Normalisée number" data-number="{{ $leadInvoice->normalisee_number }}" data-date="{{ $leadInvoice->normalisee_date?->toDateString() }}">Amend</button>@endif</div>
                                    @elseif($canNrmRecord)
                                        <button type="button" class="btn btn-link btn-sm p-0 align-baseline" style="font-size:.76rem;color:#15803D;" data-nrm-edit data-action="{{ route('admin.invoices.normalisee', $leadInvoice) }}" data-title="Record Normalisée number" data-number="" data-date="{{ today()->toDateString() }}"><i class="bi bi-patch-plus"></i> Record Normalisée number</button>
                                    @endif
                                    @if($normRecord)<div class="lx-muted lx-small">Only the Normalisée number is recorded: generate our invoice to print it. It keeps this number.</div>
                                    @else
                                    <div class="ld-inv-pdf {{ $leadInvoice->pdf_public_id ? 'text-success' : 'text-danger' }}">
                                        @if($leadInvoice->pdf_public_id)<i class="bi bi-cloud-check"></i> PDF saved (private){{ $leadInvoice->pdf_stored_at ? ' · ' . $leadInvoice->pdf_stored_at->format('d M, H:i') : '' }}
                                        @else<i class="bi bi-cloud-slash"></i> PDF not saved yet{{ $leadInvoice->pdf_error ? ': ' . \Illuminate\Support\Str::limit($leadInvoice->pdf_error, 120) : '' }} — Download PDF tries again.@endif
                                    </div>
                                    @endif
                                </div>
                                <div class="fw-semibold text-nowrap">{{ $money($leadInvoice->total) }}</div>
                                @if($canOpenInv)
                                    <a href="{{ route('admin.leads.invoices.pdf', [$lead, $leadInvoice]) }}" class="lx-btn ghost icon sm" title="Download PDF" aria-label="Download {{ $leadInvoice->number }} as PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                                    <a href="{{ route('admin.leads.invoices.show', [$lead, $leadInvoice]) }}" target="_blank" class="lx-btn ghost icon sm" title="Open / print" aria-label="Open {{ $leadInvoice->number }}"><i class="bi bi-printer"></i></a>
                                @endif
                                @if(isset($attachableDocs['invoice:' . $leadInvoice->id]) && $lead->email && auth()->user()->canRoute('admin.leads.emails.store'))<button type="button" class="lx-btn ghost icon sm" data-email-doc="invoice:{{ $leadInvoice->id }}" title="Send {{ $leadInvoice->number }} by email" aria-label="Send {{ $leadInvoice->number }} by email" style="color:#8A6D12;"><i class="bi bi-envelope-paper"></i></button>@endif @if(isset($attachableDocs['invoice:' . $leadInvoice->id]) && !$lead->email && auth()->user()->canRoute('admin.leads.emails.store'))<span class="d-inline-block" title="This lead has no email address. Add one under Contact to send {{ $leadInvoice->number }} by email."><button type="button" class="lx-btn ghost icon sm" disabled style="opacity:.45;pointer-events:none;"><i class="bi bi-envelope-paper"></i></button></span>@endif
                                @canroute('admin.leads.invoices.destroy')
                                <form action="{{ route('admin.leads.invoices.destroy', [$lead, $leadInvoice]) }}" method="POST" data-confirm="Delete {{ $normRecord ? 'the Normalisée record ' . $leadInvoice->displayNumber() : 'invoice ' . $leadInvoice->number }}? {{ $normRecord ? 'The number can be used again.' : 'The number is not reused.' }} The lead's stage can be changed again.">@csrf @method('DELETE')
                                    <button class="lx-btn ghost icon sm" title="Delete" aria-label="Delete {{ $leadInvoice->displayNumber() }}" style="color:#DC2626;"><i class="bi bi-trash"></i></button></form>
                                @endcanroute
                            </div>
                        @elseif($leadBookings->isNotEmpty())
                            <div class="lx-muted lx-small">This lead has a booking ({{ $wonInfo['booked'] }}): it is invoiced from the booking page after check-out.</div>
                        @else
                            <div class="lx-muted lx-small">{{ $invoiceBlocker ?? 'No invoice yet.' }}</div>
                        @endif
                        @foreach($pastInvoices as $old)
                            <div class="lx-muted lx-small mt-1"><i class="bi bi-trash3"></i> {{ $old->displayNumber() }} ({{ $money($old->total) }}) deleted {{ $old->deleted_at->format('d M Y') }}@if($old->deleter) by {{ $old->deleter->name }}@endif</div>
                        @endforeach
                    </div>
                </div>

                {{-- DOCUMENTS --}}
                @if($canDocs)
                <div class="tab-pane fade" id="tab-documents" role="tabpanel">
                    @include('admin.leads._documents-tab', ['part' => 'pane'])
                </div>
                @endif

                {{-- STAYS --}}
                @if($stays->isNotEmpty())
                <div class="tab-pane fade" id="tab-stays" role="tabpanel">
                    <div class="lx-sec">
                        @foreach($stays as $stay)
                            <div class="d-flex justify-content-between align-items-start gap-3 {{ !$loop->last ? 'pb-3 mb-3' : '' }}" style="{{ !$loop->last ? 'border-bottom:1px solid var(--lx-line);' : '' }}">
                                <div>
                                    @canroute('admin.bookings.show')
                                        <a href="{{ route('admin.bookings.show', $stay) }}" class="fw-semibold text-reset">{{ $stay->booking_reference }}</a>
                                    @else
                                        <span class="fw-semibold">{{ $stay->booking_reference }}</span>
                                    @endcanroute
                                    <span class="lx-sub">· {{ $stay->room->name ?? 'Room' }}</span>
                                    <div class="lx-muted lx-small">{{ $stay->check_in?->format('d M') }} – {{ $stay->check_out?->format('d M Y') }} · {{ \App\Models\Booking::STATUSES[$stay->status] ?? $stay->status }}</div>
                                    @if($stay->review && $stay->review->comment)<div class="lx-sub mt-1" style="font-size:.84rem;">“{{ \Illuminate\Support\Str::limit($stay->review->comment, 160) }}”</div>@endif
                                </div>
                                <div class="text-end text-nowrap">
                                    @if($stay->review)
                                        <span style="color:#C9A227;" aria-label="{{ $stay->review->rating }} out of 5 stars">{{ $stay->review->stars }}</span>
                                    @elseif($stay->isComplete())
                                        <span class="lx-muted lx-small">{{ $stay->thank_you_sent_at ? 'Review requested ' . $stay->thank_you_sent_at->format('d M') : 'No review yet' }}</span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
                @endif

                {{-- JOURNEY --}}
                @if($lead->visitorSession)
                @php $vs = $lead->visitorSession; @endphp
                <div class="tab-pane fade" id="tab-journey" role="tabpanel">
                    <div class="lx-sec">
                        <div class="lx-sub mb-3">
                            Came from <b>{{ $vs->source_label }}</b>@if($vs->channel_detail !== '—') ({{ $vs->channel_detail }})@endif
                            on {{ $vs->device_type }} / {{ $vs->browser }} · {{ $vs->page_views }} pages · {{ $vs->duration_label }}
                            @canroute('admin.analytics.sessions.show')· <a href="{{ route('admin.analytics.sessions.show', $vs) }}" style="color:var(--lx-gold700);">Full session</a>@endcanroute
                        </div>
                        <ol class="mb-0 ps-3" style="font-size:.84rem;">
                            @foreach($vs->pageViews->take(15) as $pv)
                                <li class="mb-1"><code>{{ $pv->path }}</code> <span class="lx-muted lx-small">{{ $pv->viewed_at->format('H:i:s') }}</span></li>
                            @endforeach
                        </ol>
                    </div>
                </div>
                @endif
            </div>
        </div>

        {{-- Side --}}
        <div class="d-flex flex-column gap-3" style="min-width:0;">
            <div class="lx-card">
                <div class="lx-sec" style="padding:14px 18px;">
                    <div class="lx-kv align-items-center"><span class="k">Owner</span>
                        <span class="v">
                            @if(auth()->user()->canRoute('admin.leads.assign'))
                            <form action="{{ route('admin.leads.assign', $lead) }}" method="POST" class="d-flex align-items-center gap-2 justify-content-end">
                                @csrf
                                @if($lead->assignee)<x-admin-avatar :name="$lead->assignee->name" :seed="'user' . $lead->assignee->id" size="sm" />@endif
                                <select name="assigned_to" class="form-select form-select-sm" style="min-height:30px;width:auto;max-width:170px;border:0;padding-left:4px;background-color:transparent;" onchange="this.form.submit()" aria-label="Owner">
                                    <option value="">Unassigned</option>
                                    @foreach($users as $u)<option value="{{ $u->id }}" @selected($lead->assigned_to === $u->id)>{{ $u->name }}</option>@endforeach
                                </select>
                            </form>
                            @elseif(!$lead->assigned_to)
                            <form action="{{ route('admin.leads.claim', $lead) }}" method="POST" class="d-flex align-items-center gap-2 justify-content-end">
                                @csrf
                                <span class="lx-muted">Unassigned</span>
                                <button class="lx-btn gold sm"><i class="bi bi-person-plus"></i>Take this lead</button>
                            </form>
                            @else
                                <span class="d-inline-flex align-items-center gap-2"><x-admin-avatar :name="$lead->assignee->name ?? '?'" :seed="'user' . $lead->assigned_to" size="sm" />{{ $lead->assignee->name ?? 'Unassigned' }}</span>
                            @endif
                        </span></div>
                    <div class="lx-kv"><span class="k">Next follow-up</span><span class="v {{ $lead->is_follow_up_overdue ? 'lx-due-over' : '' }}">{{ $lead->next_follow_up_at ? ($lead->is_follow_up_overdue ? 'Overdue · ' : '') . $lead->next_follow_up_at->format('d M, g:i A') : 'Not scheduled' }}</span></div>
                    <div class="lx-kv"><span class="k">Last contacted</span><span class="v">{{ $lead->last_contacted_at?->diffForHumans() ?? 'Never' }}</span></div>
                    @if($lead->closed_at)<div class="lx-kv"><span class="k">Closed</span><span class="v">{{ $lead->closed_at->format('d M Y') }}</span></div>@endif
                    @if($lead->booking)<div class="lx-kv"><span class="k">Booking</span><span class="v">@canroute('admin.bookings.show')<a href="{{ route('admin.bookings.show', $lead->booking) }}" style="color:var(--lx-gold700);">{{ $lead->booking->booking_reference }}</a>@else{{ $lead->booking->booking_reference }}@endcanroute</span></div>@endif
                </div>
            </div>

            <div class="lx-card">
                <div class="lx-sec" style="padding:16px 18px;">
                    @canroute('admin.leads.activity')
                    <form action="{{ route('admin.leads.activity', $lead) }}" method="POST" class="ld-composer" id="ldComposer" enctype="multipart/form-data">
                        @csrf
                        <div class="types" role="radiogroup" aria-label="Activity type">
                            @foreach(LeadActivity::LOGGABLE as $t)
                                <input type="radio" class="lx-chip-radio" name="type" id="act_{{ $t }}" value="{{ $t }}" @checked($t === 'call')>
                                <label for="act_{{ $t }}"><i class="bi {{ LeadActivity::TYPES[$t]['icon'] }}"></i>{{ \Illuminate\Support\Str::before(LeadActivity::TYPES[$t]['label'], ' /') }}</label>
                            @endforeach
                        </div>
                        <textarea name="body" id="ldBody" placeholder="What was discussed? What did they decide?" required aria-label="Activity notes">{{ old('body') }}</textarea>
                        <div class="ld-files" id="ldFiles" hidden></div>
                        <div class="bar">
                            <input type="file" name="files[]" id="ldFileInput" multiple accept=".jpg,.jpeg,.png,.webp,.heic,.heif,.pdf,image/*,application/pdf" hidden>
                            <button type="button" class="lx-btn sm" id="ldAttach" title="Photos or PDFs, up to {{ \App\Services\LeadFiles::MAX_FILES }} files of {{ \App\Services\LeadFiles::MAX_KB / 1024 }} MB. Kept private."><i class="bi bi-paperclip"></i>Attach files</button>
                            @if($lead->isOpen())
                                <span class="lx-muted lx-small">Follow up</span>
                                @foreach(['Tomorrow' => now()->addDay()->setTime(10, 0), '3 days' => now()->addDays(3)->setTime(10, 0), '1 week' => now()->addWeek()->setTime(10, 0)] as $label => $when)
                                    <button type="button" class="lx-btn sm" data-follow="{{ $when->format('Y-m-d\TH:i') }}">{{ $label }}</button>
                                @endforeach
                                <input type="datetime-local" name="next_follow_up_at" id="nextFu" aria-label="Next follow-up" style="flex:1 1 150px;">
                            @endif
                            <button class="lx-btn sm gold ms-auto">Log</button>
                        </div>
                    </form>
                    @endcanroute

                    @php $acts = $lead->activities; $limit = 8; @endphp
                    <div class="ld-tl {{ $acts->count() > $limit ? 'collapsed' : '' }}" id="ldTimeline">
                        @forelse($acts as $a)
                            @php $sentEmail = $a->type === 'email' && !empty($a->meta['email_id']); @endphp
                            <div class="ld-ti {{ $loop->index >= $limit ? 'extra' : '' }}" id="activity-{{ $a->id }}">
                                <span class="dot {{ $sentEmail ? 'gold' : ($tlColors[$a->type] ?? '') }}"><i class="bi {{ $sentEmail ? 'bi-send' : $a->icon }}"></i></span>
                                <div class="who"><b class="fw-semibold">{{ $a->user->name ?? 'System' }}</b> <span class="lx-sub">· {{ $sentEmail ? 'Sent email' : $a->type_label }}</span> <span class="when" title="{{ $a->created_at->format('d M Y H:i') }}">· {{ $a->created_at->diffForHumans() }}</span></div>
                                @if($sentEmail)
                                    <div class="subj">{{ $a->meta['subject'] ?? '' }}</div>
                                    <div class="to">To @contactEmail($a->meta['to'] ?? '')@if(!empty($a->meta['cc'])) · Cc @contactEmail($a->meta['cc'])@endif @if(!empty($a->meta['from']))· from {{ $a->meta['from'] }}@endif</div>
                                    <div class="body">{{ \App\Support\Contact::text(\Illuminate\Support\Str::limit($a->body, 280)) }}</div>
                                @elseif($a->body)
                                    <div class="body">{{ \App\Support\Contact::text($a->body) }}</div>
                                @endif
                                @if($a->files->isNotEmpty())
                                <div class="ld-att">
                                    @foreach($a->files as $f)
                                        <a href="{{ route('admin.leads.activity-files.show', [$lead, $f]) }}" target="_blank" rel="noopener" class="lx-chip" title="{{ $f->name }} · opens a private link that expires in 5 minutes"><i class="bi {{ $f->isPdf() ? 'bi-file-earmark-pdf' : 'bi-file-earmark-image' }}"></i><span>{{ \Illuminate\Support\Str::limit($f->name, 32) }}</span><em>{{ $f->sizeLabel() }}</em></a>
                                    @endforeach
                                </div>
                                @endif
                                @if($sentEmail || ($lead->email && $replyable($a) && auth()->user()->canRoute('admin.leads.emails.store')))
                                <div class="acts">
                                    @if($sentEmail)<button type="button" class="lx-btn sm" data-email-view="{{ route('admin.leads.emails.show', [$lead, $a->meta['email_id']]) }}" data-email-title="{{ $a->meta['subject'] ?? 'Email' }}"><i class="bi bi-eye"></i>View email</button>@endif
                                    @if($lead->email && $replyable($a))
                                        @canroute('admin.leads.emails.store')<button type="button" class="lx-btn sm" data-email-compose data-reply-to="{{ $a->id }}" data-subject="{{ $replySubject($a) }}"><i class="bi bi-reply"></i>{{ $sentEmail ? 'Follow up' : 'Reply' }}</button>@endcanroute
                                    @endif
                                </div>
                                @endif
                            </div>
                        @empty
                            <div class="lx-muted lx-small">No activity yet.</div>
                        @endforelse
                    </div>
                    @if($acts->count() > $limit)
                        <button type="button" class="lx-btn ghost sm px-0" id="ldShowAll">Show all {{ $acts->count() }} activities</button>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>

@if($canOutcome)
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

@if($canRecordPay)
    @include('admin.bookings._payment-modal', ['balance' => $payBalance, 'payAction' => route('admin.leads.payments.store', $lead), 'payRef' => $lead->reference, 'payWhat' => $leadInvoice ? 'the invoice' : 'the proforma'])
@endif
@if($canNrmSend || $canNrmRecord || $canNrmAmend)
    @include('admin.bookings._normalisee-modal', ['normaliseeUrl' => $normaliseeUrl, 'nrmKind' => 'lead', 'nrmSubject' => 'lead', 'nrmAction' => route('admin.invoices.lead-normalisee', $lead), 'nrmTotal' => $latestProforma ? number_format((float) $latestProforma->total, 2, '.', '') : '0.00'])
@endif

@if($canDocs)@include('admin.leads._documents-tab', ['part' => 'modals'])@endif
<div class="modal fade" id="lostModal" tabindex="-1" aria-labelledby="lostModalTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content" style="border-radius:12px;">
    @canroute('admin.leads.status')
    <form action="{{ route('admin.leads.status', $lead) }}" method="POST">
        @csrf @method('PATCH')
        <input type="hidden" name="status" value="lost">
        <div class="modal-header"><h6 class="modal-title" id="lostModalTitle" style="font-family:Inter,sans-serif;font-weight:600;">Mark lead as lost</h6><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <label class="form-label" for="lostReason">Reason</label>
            <select name="lost_reason" id="lostReason" class="form-select mb-3" required>@foreach(Lead::LOST_REASONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
            <label class="form-label" for="lostNote">Note (optional)</label>
            <textarea name="note" id="lostNote" class="form-control" rows="2" placeholder="Went with another hotel at a lower rate"></textarea>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger">Mark lost</button></div>
    </form>
    @endcanroute
</div></div></div>
{{-- Email composer --}}
@if($lead->email)
@canroute('admin.leads.emails.store')
@php
    $emOld = old('_composer') ? true : false;
    $emReopen = $emOld || session('email_error');
    $emOpenDoc = session('open_email');   // "proforma:12" / "invoice:7": set after generating with "email it"
@endphp
<div class="modal fade em-modal lx" id="emailModal" tabindex="-1" aria-labelledby="emailModalTitle" aria-hidden="true" data-reopen="{{ $emReopen ? 1 : 0 }}" data-open-doc="{{ $emOpenDoc }}">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <form class="modal-content" method="POST" action="{{ route('admin.leads.emails.store', $lead) }}" id="emailForm" data-preview="{{ route('admin.leads.emails.preview', $lead) }}" data-default-subject="{{ $replySubject() }}">
            @csrf
            <input type="hidden" name="_composer" value="1">
            <input type="hidden" name="reply_to_activity_id" id="emReplyTo" value="{{ old('reply_to_activity_id') }}">
            <input type="hidden" name="next_follow_up_at" id="emFollow" value="{{ old('next_follow_up_at') }}">
            <div class="modal-header py-2 px-3">
                <h6 class="modal-title" id="emailModalTitle" style="font-family:Inter,sans-serif;font-weight:600;"><i class="bi bi-envelope me-2" style="color:var(--lx-gold700);"></i>Email {{ $lead->contact_name }}</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div class="em-grid">
                    <div class="em-form">
                        @if(session('email_error'))<div class="lx-alert danger mb-0"><i class="bi bi-exclamation-circle"></i><div>{{ session('email_error') }}</div></div>@endif
                        @if($errors->hasAny(['to', 'cc', 'subject', 'body']))<div class="lx-alert danger mb-0"><i class="bi bi-exclamation-circle"></i><div>{{ $errors->first('to') ?: $errors->first('cc') ?: $errors->first('subject') ?: $errors->first('body') }}</div></div>@endif
                        <div class="em-field"><label for="emFrom">From</label>
                            @if($mailAccounts->count() > 1)
                                <select name="mail_account_id" id="emFrom" class="form-select form-select-sm" data-em-preview>
                                    @foreach($mailAccounts as $acc)<option value="{{ $acc->id }}" @selected((int) old('mail_account_id', $mailAccount?->id) === $acc->id)>{{ $acc->from_name ? $acc->from_name . ' <' . $acc->from_address . '>' : $acc->from_address }} · {{ $acc->name }}</option>@endforeach
                                </select>
                            @else
                                <div id="emFrom" class="lx-sub" style="font-size:.84rem;">{{ $mailAccount ? ($mailAccount->from_name ? $mailAccount->from_name . ' <' . $mailAccount->from_address . '>' : $mailAccount->from_address) : config('mail.from.name') . ' <' . config('mail.from.address') . '>' }}
                                    @if($mailAccount)<input type="hidden" name="mail_account_id" value="{{ $mailAccount->id }}">@endif</div>
                            @endif
                        </div>
                        @contacts
                        <div class="em-field"><label for="emTo">To</label><input type="email" name="to" id="emTo" class="form-control form-control-sm" value="{{ old('to', $lead->email) }}" required></div>
                        @else
                        {{-- Without "See emails & phone numbers" the address stays hidden; the server sends to the lead's email. --}}
                        <div class="em-field"><label for="emTo">To</label><input type="text" id="emTo" class="form-control form-control-sm" value="@contactEmail($lead->email)" readonly disabled title="Sent to the lead's email address"></div>
                        @endcontacts
                        @php $__sysCc = \App\Support\MailCc::current($lead->email); @endphp
                        @if(auth()->user()->isSuperAdmin())
                        <div class="em-field"><label for="emCc">Cc</label><input type="text" name="cc" id="emCc" class="form-control form-control-sm" value="{{ old('cc', implode(', ', $__sysCc)) }}" placeholder="Add addresses, separated by commas" autocomplete="off" title="Only you (super admin) can change the Cc: the system Cc is prefilled and can be removed for this email."></div>
                        @else
                        <div class="em-field"><label for="emCc">Cc</label><input type="text" id="emCc" class="form-control form-control-sm" value="{{ implode(', ', $__sysCc) }}" placeholder="None — set “CC every outgoing email” in Settings → Email / SMTP" readonly disabled title="Set in Settings → Email / SMTP"></div>
                        @endif
                        @if($emailTemplates->isNotEmpty())
                        <div class="em-field"><label for="emTpl">Template</label>
                            <select id="emTpl" class="form-select form-select-sm">
                                <option value="">Start from a template…</option>
                                @foreach($emailTemplates as $t)<option value="{{ $t['id'] }}">{{ \Illuminate\Support\Str::after($t['name'], 'Lead: ') }}</option>@endforeach
                            </select>
                        </div>
                        @endif
                        @if(!empty($attachableDocs))
                        <div class="em-field"><label for="emAttach">Attach PDF</label>
                            <div class="d-flex align-items-center gap-2">
                                <select name="attach" id="emAttach" class="form-select form-select-sm" data-em-preview>
                                    <option value="">No attachment</option>
                                    @foreach($attachableDocs as $ref => $d)<option value="{{ $ref }}" @selected(old('attach') === $ref)>{{ $d['label'] }}</option>@endforeach
                                </select>
                                <a href="#" target="_blank" rel="noopener" id="emAttachView" class="lx-small text-nowrap" hidden><i class="bi bi-box-arrow-up-right"></i> View</a>
                            </div>
                        </div>
                        @endif
                        <div class="em-field"><label for="emSubject">Subject</label><input name="subject" id="emSubject" class="form-control form-control-sm" value="{{ old('subject') }}" required maxlength="255" data-em-preview></div>
                        <textarea name="body" id="emBody" class="form-control" required placeholder="Write your message…" data-em-preview>{{ old('body') }}</textarea>
                        <div class="d-flex flex-wrap align-items-center gap-2" id="emQuoteWrap" hidden>
                            <div class="form-check mb-0"><input class="form-check-input" type="checkbox" name="quote" value="1" id="emQuote" @checked(old('quote', true)) data-em-preview><label class="form-check-label lx-small" for="emQuote">Include their message below my reply</label></div>
                        </div>
                        @if($lead->isOpen())
                        <div class="d-flex flex-wrap align-items-center gap-1">
                            <span class="lx-muted lx-small me-1">Follow up</span>
                            @foreach(['' => 'No change', now()->addDays(2)->setTime(10, 0)->format('Y-m-d\TH:i') => 'In 2 days', now()->addDays(4)->setTime(10, 0)->format('Y-m-d\TH:i') => 'In 4 days', now()->addWeek()->setTime(10, 0)->format('Y-m-d\TH:i') => 'In 1 week'] as $val => $label)
                                <input type="radio" class="lx-chip-radio" name="_em_fu" id="emFu{{ $loop->index }}" value="{{ $val }}" @checked($loop->first)>
                                <label class="lx-chip" for="emFu{{ $loop->index }}" style="height:26px;font-size:.74rem;">{{ $label }}</label>
                            @endforeach
                        </div>
                        @endif
                    </div>
                    <div class="em-preview">
                        <div class="h"><span><i class="bi bi-eye me-1"></i>Preview — what {{ \Illuminate\Support\Str::before($lead->contact_name, ' ') ?: $lead->contact_name }} will see</span><span id="emPreviewState"></span></div>
                        <iframe id="emPreview" title="Email preview" sandbox="allow-same-origin"></iframe>
                    </div>
                </div>
            </div>
            <div class="modal-footer py-2 px-3">
                <span class="lx-muted lx-small me-auto">Sent emails are saved to the timeline and History.</span>
                <button type="button" class="lx-btn" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="lx-btn gold" id="emSend"><i class="bi bi-send"></i>Send email</button>
            </div>
        </form>
    </div>
</div>
<script type="application/json" id="emTemplates">@json($emailTemplates)</script>
<script type="application/json" id="emDocs">@json($docMessages ?? [])</script>
@endcanroute
@endif

{{-- Sent email viewer --}}
<div class="modal fade em-modal" id="emailViewModal" tabindex="-1" aria-labelledby="emailViewTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2 px-3"><h6 class="modal-title text-truncate" id="emailViewTitle" style="font-family:Inter,sans-serif;font-weight:600;">Email</h6>
                <a href="#" target="_blank" rel="noopener" class="lx-btn ghost sm ms-auto me-2" id="emailViewOpen" style="font-size:.78rem;"><i class="bi bi-box-arrow-up-right"></i>Open</a>
                <button type="button" class="btn-close ms-0" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body p-0" style="background:#F4F4F4;"><iframe id="emailViewFrame" title="Sent email" style="width:100%;height:70vh;border:0;" sandbox="allow-same-origin allow-popups"></iframe></div>
        </div>
    </div>
</div>
@endsection

@push('page_script')
<script>
(function () {
    // Open a tab from the URL hash (#quote, #documents, #stays, #journey) and keep the hash in step.
    const tabFor = h => document.querySelector(`.ld-tabs [data-bs-target="#tab-${h}"]`);
    const fromHash = () => { const t = tabFor((location.hash || '').slice(1)); if (t) bootstrap.Tab.getOrCreateInstance(t).show(); };
    fromHash();
    document.querySelectorAll('.ld-tabs [data-bs-toggle="tab"]').forEach(b => b.addEventListener('shown.bs.tab', () => {
        history.replaceState(null, '', '#' + b.dataset.bsTarget.replace('#tab-', ''));
    }));
    document.querySelectorAll('[data-open-tab]').forEach(a => a.addEventListener('click', e => {
        const t = tabFor(a.dataset.openTab);
        if (!t) return;
        e.preventDefault();
        bootstrap.Tab.getOrCreateInstance(t).show();
        document.querySelector('.ld-tabs').scrollIntoView({ behavior: 'smooth', block: 'start' });
    }));

    const pfBtn = document.getElementById('newProformaBtn');
    if (pfBtn) pfBtn.addEventListener('click', () => {
        bootstrap.Tab.getOrCreateInstance(tabFor('quote')).show();
        const f = document.getElementById('qt-pf');
        if (f) { bootstrap.Collapse.getOrCreateInstance(f, { toggle: false }).show(); setTimeout(() => f.scrollIntoView({ behavior: 'smooth', block: 'center' }), 200); }
        else setTimeout(() => openCard(document.getElementById('qt-rates')), 160); // no lines yet: add them first
    });

    document.querySelectorAll('[data-follow]').forEach(b => b.addEventListener('click', () => { document.getElementById('nextFu').value = b.dataset.follow; }));
    document.querySelectorAll('[data-log]').forEach(a => a.addEventListener('click', e => {
        e.preventDefault();
        const r = document.getElementById('act_' + a.dataset.log); if (r) r.checked = true;
        const body = document.getElementById('ldBody');
        if (body) { body.scrollIntoView({ behavior: 'smooth', block: 'center' }); body.focus({ preventScroll: true }); }
    }));

    // Activity composer: attach photos / PDFs (kept private). Text is only required when no file is attached.
    (function () {
        const input = document.getElementById('ldFileInput'), btn = document.getElementById('ldAttach'), list = document.getElementById('ldFiles'), body = document.getElementById('ldBody');
        if (!input || !btn) return;
        const MAX = {{ \App\Services\LeadFiles::MAX_FILES }}, MAX_BYTES = {{ \App\Services\LeadFiles::MAX_KB }} * 1024;
        let files = [];
        const size = b => b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
        const sync = () => {
            const dt = new DataTransfer(); files.forEach(f => dt.items.add(f)); input.files = dt.files;
            list.hidden = !files.length; list.innerHTML = '';
            files.forEach((f, i) => {
                const chip = document.createElement('span'); chip.className = 'f';
                const icon = document.createElement('i'); icon.className = 'bi ' + (f.type === 'application/pdf' ? 'bi-file-earmark-pdf' : 'bi-file-earmark-image');
                const name = document.createElement('span'); name.textContent = f.name; name.title = f.name;
                const sz = document.createElement('small'); sz.className = 'text-muted'; sz.textContent = size(f.size);
                const x = document.createElement('button'); x.type = 'button'; x.setAttribute('aria-label', 'Remove ' + f.name); x.innerHTML = '&times;';
                x.addEventListener('click', () => { files.splice(i, 1); sync(); });
                chip.append(icon, name, sz, x); list.append(chip);
            });
            if (body) body.required = !files.length;
            btn.innerHTML = '<i class="bi bi-paperclip"></i>' + (files.length ? 'Attach more (' + files.length + ')' : 'Attach files');
        };
        btn.addEventListener('click', () => input.click());
        input.addEventListener('change', async () => {
            const picked = Array.from(input.files); let note = '';
            for (const f of picked) {
                if (f.size > MAX_BYTES) { note = '“' + f.name + '” is over {{ \App\Services\LeadFiles::MAX_KB / 1024 }} MB and was skipped.'; continue; }
                if (files.length >= MAX) { note = 'Up to ' + MAX + ' files at a time.'; break; }
                files.push(f);
            }
            sync();
            if (note && window.appAlert) appAlert(note);
        });
    })();

    const all = document.getElementById('ldShowAll');
    if (all) all.addEventListener('click', () => { document.getElementById('ldTimeline').classList.remove('collapsed'); all.remove(); });

    // Jump to a timeline entry (#activity-12, e.g. right after sending an email).
    const actHash = (location.hash || '').match(/^#activity-(\d+)$/);
    if (actHash) {
        const el = document.getElementById('activity-' + actHash[1]);
        if (el) { document.getElementById('ldTimeline').classList.remove('collapsed'); el.classList.add('flash'); setTimeout(() => el.scrollIntoView({ block: 'center' }), 50); }
    }

    // ── Edit in place (overview cards) ─────────────────────────────
    const showOverview = () => { const t = tabFor('overview'); if (t) bootstrap.Tab.getOrCreateInstance(t).show(); };
    const clearErrors = form => {
        form.querySelectorAll('.is-invalid').forEach(i => i.classList.remove('is-invalid'));
        form.querySelectorAll('.ov-err').forEach(e => e.remove());
        const st = form.querySelector('.ov-status'); if (st) { st.textContent = ''; st.style.color = ''; }
    };
    const closeCard = card => {
        const form = card.querySelector('.ov-form');
        if (form) {
            form.reset();
            clearErrors(form);
            if (form.dataset.items !== undefined && form._original !== undefined) { form.querySelector('[data-items-body]').innerHTML = form._original; initItems(form); }
            form.querySelectorAll('[data-ov-toggle]').forEach(syncToggle);
        }
        card.classList.remove('editing');
    };
    const openCard = (card, field) => {
        if (!card || !card.querySelector('.ov-form')) return;
        document.querySelectorAll('.ov-card.editing').forEach(c => { if (c !== card) closeCard(c); });
        card.classList.add('editing');
        const form = card.querySelector('.ov-form');
        if (form.dataset.items !== undefined && !form.querySelector('[data-item-row]')) form.querySelector('[data-add-item]')?.click();
        const input = (field && form.querySelector(`[name="${field}"]`)) || form.querySelector('input:not([type=hidden]):not([type=checkbox]), select, textarea');
        const r = card.getBoundingClientRect();
        if (r.top < 70 || r.top > innerHeight - 120) card.scrollIntoView({ behavior: 'smooth', block: 'start' });
        if (input) setTimeout(() => input.focus({ preventScroll: true }), 30);
    };
    const syncToggle = cb => { const t = document.querySelector(cb.dataset.ovToggle); if (t) t.hidden = !cb.checked; };

    document.querySelectorAll('[data-ov-edit]').forEach(b => b.addEventListener('click', e => { e.preventDefault(); openCard(b.closest('.ov-card')); }));
    document.querySelectorAll('[data-ov-field]').forEach(row => row.addEventListener('click', e => {
        if (e.target.closest('a, button')) return;
        openCard(row.closest('.ov-card'), row.dataset.ovField);
    }));
    document.querySelectorAll('[data-ov-open]').forEach(a => a.addEventListener('click', e => {
        e.preventDefault(); showOverview();
        setTimeout(() => openCard(document.getElementById('ov-' + a.dataset.ovOpen)), 160);
    }));
    document.querySelectorAll('[data-ov-cancel]').forEach(b => b.addEventListener('click', () => closeCard(b.closest('.ov-card'))));
    document.querySelectorAll('[data-ov-toggle]').forEach(cb => cb.addEventListener('change', () => syncToggle(cb)));
    document.querySelectorAll('[data-ov-set]').forEach(b => b.addEventListener('click', () => {
        const i = b.closest('form').querySelector(`[name="${b.dataset.ovSet}"]`); if (i) i.value = b.dataset.value;
    }));

    document.querySelectorAll('.ov-form').forEach(form => {
        form.addEventListener('keydown', e => { if (e.key === 'Escape') { e.preventDefault(); closeCard(form.closest('.ov-card')); } });
        form.addEventListener('submit', async e => {
            e.preventDefault();
            clearErrors(form);
            const btn = form.querySelector('[type=submit]'); const st = form.querySelector('.ov-status');
            btn.disabled = true; st.textContent = 'Saving…';
            try {
                const res = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (res.ok) {
                    const pane = form.closest('.tab-pane');
                    const tab = pane ? pane.id.replace('tab-', '') : 'overview';
                    sessionStorage.setItem('ldReturn', JSON.stringify({ y: scrollY, card: form.closest('.ov-card').id, tab }));
                    location.hash = tab;
                    location.reload();
                    return;
                }
                const data = await res.json().catch(() => ({}));
                const other = [];
                Object.entries(data.errors || {}).forEach(([key, msgs]) => {
                    const name = key.replace(/\.(\w+)/g, '[$1]');
                    const input = form.querySelector(`[name="${name}"]`);
                    if (input && input.type !== 'hidden') {
                        input.classList.add('is-invalid');
                        const d = document.createElement('div'); d.className = 'invalid-feedback d-block ov-err'; d.textContent = msgs[0];
                        (input.closest('.d-flex') && input.closest('td') ? input.closest('td') : input.parentElement).appendChild(d);
                    } else other.push(msgs[0]);
                });
                st.textContent = other.length ? other.join(' ') : (data.errors ? 'Please fix the highlighted fields.' : (data.message || 'Could not save.'));
                st.style.color = '#DC2626';
                form.querySelector('.is-invalid')?.focus();
            } catch (err) {
                st.textContent = 'Could not save. Check your connection and try again.'; st.style.color = '#DC2626';
            }
            btn.disabled = false;
        });
    });

    // Come back to the same place after an in-place save.
    try {
        const back = JSON.parse(sessionStorage.getItem('ldReturn') || 'null');
        sessionStorage.removeItem('ldReturn');
        if (back) {
            const t = tabFor(back.tab || 'overview'); if (t) bootstrap.Tab.getOrCreateInstance(t).show();
            requestAnimationFrame(() => scrollTo(0, back.y));
            const card = document.getElementById(back.card || ('ov-' + back.section));
            if (card) { card.classList.add('ld-ti', 'flash'); setTimeout(() => card.classList.remove('ld-ti', 'flash'), 2500); }
        }
    } catch (e) {}

    // ── Rates editor ────────────────────────────────────────────────
    const nightsBetween = (a, b) => a && b ? Math.round((new Date(b) - new Date(a)) / 86400000) : null;
    const stayNights = form => nightsBetween(form.querySelector('[name="check_in"]').value, form.querySelector('[name="check_out"]').value);
    const nightsText = n => n > 0 ? n + (n === 1 ? ' night' : ' nights') : (n !== null ? 'Check-out must be after check-in.' : '');
    const stayRow = r => r.nextElementSibling; // the line's own-dates row
    const hasOwnDates = r => !!(stayRow(r).querySelector('[data-line-in]').value || stayRow(r).querySelector('[data-line-out]').value);
    function initItems(form) {
        const body = form.querySelector('[data-items-body]');
        const cur = form.dataset.currency || '';
        const fmt = v => cur + ' ' + v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const recalc = () => {
            let total = 0;
            body.querySelectorAll('[data-item-row]').forEach(r => {
                // A room with its own dates takes its nights from them.
                const box = stayRow(r);
                const own = nightsBetween(box.querySelector('[data-line-in]').value, box.querySelector('[data-line-out]').value);
                const dur = r.querySelector('[name$="[duration]"]');
                dur.readOnly = own > 0;
                if (own > 0) dur.value = own;
                box.querySelector('[data-line-note]').textContent = own === null && hasOwnDates(r) ? 'Add both dates.' : nightsText(own);
                const [q, d, p] = [...r.querySelectorAll('[data-item-calc]')].map(i => parseFloat(i.value) || 0);
                total += q * d * p;
                r.querySelector('[data-item-amount]').textContent = fmt(q * d * p);
            });
            form.querySelector('[data-items-total]').textContent = fmt(total);
            const stay = form.querySelector('[data-stay]');
            stay.hidden = ![...body.querySelectorAll('[data-item-cat]')].some(c => c.value === 'room');
            const n = stayNights(form);
            stay.querySelector('[data-stay-nights]').textContent = n > 0 ? nightsText(n) + '.' : nightsText(n);
        };
        const wire = r => {
            const cat = r.querySelector('[data-item-cat]'), room = r.querySelector('[data-item-room]');
            const rid = r.querySelector('[data-item-room-id]'), tid = r.querySelector('[data-item-type-id]');
            const desc = r.querySelector('[name$="[description]"]'), price = r.querySelector('[name$="[unit_price]"]');
            const box = stayRow(r), openBtn = box.querySelector('[data-stay-open]'), fields = box.querySelector('[data-stay-fields]');
            const lineIn = box.querySelector('[data-line-in]'), lineOut = box.querySelector('[data-line-out]');
            const ownDates = on => {
                fields.hidden = !on; openBtn.hidden = on;
                lineIn.value = on ? form.querySelector('[name="check_in"]').value : '';
                lineOut.value = on ? form.querySelector('[name="check_out"]').value : '';
            };
            openBtn.addEventListener('click', () => { ownDates(true); recalc(); lineIn.focus(); });
            box.querySelector('[data-stay-clear]').addEventListener('click', () => {
                ownDates(false);
                if (stayNights(form) > 0) r.querySelector('[name$="[duration]"]').value = stayNights(form);
                recalc();
            });
            [lineIn, lineOut].forEach(i => i.addEventListener('input', recalc));
            cat.addEventListener('change', () => {
                const isRoom = cat.value === 'room';
                box.hidden = !isRoom;
                if (!isRoom) ownDates(false);
                room.style.display = isRoom ? '' : 'none';
                if (!isRoom) { room.value = ''; rid.value = ''; tid.value = ''; }
                recalc();
            });
            room.addEventListener('change', () => {
                const o = room.selectedOptions[0];
                rid.value = room.value; tid.value = o?.dataset.type || '';
                if (room.value) { desc.value = o.dataset.name; if (!price.value || price.dataset.fromRoom) { price.value = o.dataset.rate; price.dataset.fromRoom = 1; } }
                recalc();
            });
            price.addEventListener('input', () => delete price.dataset.fromRoom);
            r.querySelectorAll('[data-item-calc]').forEach(i => i.addEventListener('input', recalc));
            r.querySelector('[data-item-remove]').addEventListener('click', () => { box.remove(); r.remove(); recalc(); });
        };
        body.querySelectorAll('[data-item-row]').forEach(wire);
        form._wire = wire; form._recalc = recalc;
        recalc();
    }
    document.querySelectorAll('.ov-form[data-items]').forEach(form => {
        form._original = form.querySelector('[data-items-body]').innerHTML;
        initItems(form);
        // Picking both dates sets the nights of every room line (still editable afterwards).
        form.querySelectorAll('[data-stay-date]').forEach(i => i.addEventListener('change', () => {
            const nights = stayNights(form);
            if (nights > 0) form.querySelectorAll('[data-item-row]').forEach(r => {
                if (r.querySelector('[data-item-cat]').value === 'room' && !hasOwnDates(r)) r.querySelector('[name$="[duration]"]').value = nights;
            });
            form._recalc();
        }));
        let n = 1000;
        const tpl = form.querySelector('[data-item-template]');
        form.querySelectorAll('[data-add-item]').forEach(b => b.addEventListener('click', () => {
            const holder = document.createElement('tbody');
            holder.innerHTML = tpl.innerHTML.replaceAll('__I__', n++);
            const row = holder.firstElementChild;
            form.querySelector('[data-items-body]').append(...holder.children);
            const cat = row.querySelector('[data-item-cat]'); cat.value = b.dataset.addItem;
            if (b.dataset.addItem === 'room' && stayNights(form) > 0) row.querySelector('[name$="[duration]"]').value = stayNights(form);
            form._wire(row); cat.dispatchEvent(new Event('change')); form._recalc();
            (b.dataset.addItem === 'room' ? row.querySelector('[data-item-room]') : row.querySelector('[name$="[description]"]')).focus();
        }));
    });

    // ── Email composer ──────────────────────────────────────────────
    const emEl = document.getElementById('emailModal');
    if (emEl) {
        const emModal = new bootstrap.Modal(emEl);
        const form = document.getElementById('emailForm');
        const subject = document.getElementById('emSubject'), body = document.getElementById('emBody');
        const replyTo = document.getElementById('emReplyTo'), quoteWrap = document.getElementById('emQuoteWrap');
        const frame = document.getElementById('emPreview'), state = document.getElementById('emPreviewState');
        const templates = JSON.parse(document.getElementById('emTemplates').textContent || '[]');
        const docs = JSON.parse(document.getElementById('emDocs')?.textContent || '{}');
        const attach = document.getElementById('emAttach'), attachView = document.getElementById('emAttachView');
        const syncAttach = () => { const d = attach && docs[attach.value]; if (attachView) { attachView.hidden = !d; if (d) attachView.href = d.print; } };
        if (attach) attach.addEventListener('change', syncAttach);
        let timer = null, seq = 0;

        const preview = async () => {
            const my = ++seq; state.textContent = 'Updating…';
            const fd = new FormData(form); fd.delete('_method');
            try {
                const res = await fetch(form.dataset.preview, { method: 'POST', body: fd, headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' } });
                if (my !== seq) return;
                if (res.ok) { frame.srcdoc = await res.text(); state.textContent = ''; } else state.textContent = 'Preview unavailable';
            } catch (e) { state.textContent = 'Preview unavailable'; }
        };
        const queuePreview = () => { clearTimeout(timer); timer = setTimeout(preview, 450); };
        form.querySelectorAll('[data-em-preview]').forEach(i => i.addEventListener(i.tagName === 'SELECT' || i.type === 'checkbox' ? 'change' : 'input', queuePreview));
        form.querySelectorAll('[name="_em_fu"]').forEach(r => r.addEventListener('change', () => { document.getElementById('emFollow').value = r.value; }));

        const tplSel = document.getElementById('emTpl');
        if (tplSel) tplSel.addEventListener('change', async () => {
            const t = templates.find(x => String(x.id) === tplSel.value);
            if (!t) return;
            if (body.value.trim() && body.dataset.dirty && !(await appConfirm('Replace your message with this template?'))) { tplSel.value = ''; return; }
            if (!replyTo.value || !subject.value) subject.value = t.subject;
            body.value = t.body; body.dataset.dirty = '';
            if (attach && t.attach) { attach.value = t.attach; syncAttach(); }   // "Send proforma" brings the latest proforma along
            queuePreview(); body.focus(); body.setSelectionRange(0, 0);
        });
        body.addEventListener('input', () => { body.dataset.dirty = 1; });

        const openComposer = (opts = {}) => {
            if (!opts.keep) {
                replyTo.value = opts.replyTo || '';
                subject.value = opts.subject || form.dataset.defaultSubject;
                if (!body.dataset.dirty) body.value = '';
                if (tplSel) tplSel.value = '';
            }
            quoteWrap.hidden = !replyTo.value;
            emModal.show();
            preview();
        };
        // Open with a proforma / invoice attached and its standard text (after generating it, or from its "Send by email" button).
        const openForDoc = ref => {
            const d = docs[ref];
            if (!d) { openComposer(); return; }
            openComposer();
            subject.value = d.subject; body.value = d.body; body.dataset.dirty = '';
            if (attach) { attach.value = ref; syncAttach(); }
            if (tplSel) tplSel.value = '';
            preview();
        };
        document.querySelectorAll('[data-email-doc]').forEach(b => b.addEventListener('click', e => { e.preventDefault(); openForDoc(b.dataset.emailDoc); }));
        if (emEl.dataset.openDoc) openForDoc(emEl.dataset.openDoc);
        emEl.addEventListener('shown.bs.modal', () => { body.focus(); });
        document.querySelectorAll('[data-email-compose]').forEach(b => b.addEventListener('click', e => {
            e.preventDefault();
            openComposer({ replyTo: b.dataset.replyTo, subject: b.dataset.subject });
        }));
        form.addEventListener('submit', () => { const s = document.getElementById('emSend'); s.disabled = true; s.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Sending…'; });
        if (emEl.dataset.reopen === '1') { body.dataset.dirty = 1; syncAttach(); openComposer({ keep: true }); }
    }

    // ── Sent email viewer ───────────────────────────────────────────
    const viewEl = document.getElementById('emailViewModal');
    const viewModal = viewEl ? new bootstrap.Modal(viewEl) : null;
    document.querySelectorAll('[data-email-view]').forEach(b => b.addEventListener('click', () => {
        document.getElementById('emailViewFrame').src = b.dataset.emailView;
        document.getElementById('emailViewOpen').href = b.dataset.emailView;
        document.getElementById('emailViewTitle').textContent = b.dataset.emailTitle;
        viewModal.show();
    }));
})();
</script>
@endpush
