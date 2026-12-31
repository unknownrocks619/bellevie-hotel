@extends('layouts.admin')
@section('page-title', 'Booking ' . $booking->booking_reference)

@section('content')
@php
    use App\Models\Booking;
    $me = auth()->user();
    $money = fn ($v) => $currency . ' ' . number_format((float) $v, 2);
    $name = trim($booking->guest_first_name . ' ' . $booking->guest_last_name);
    $st = Booking::STATUS_STYLES[$booking->status] ?? ['bg' => '#F3F4F6', 'fg' => '#4B5563'];
    $pay = Booking::PAYMENT_STYLES[$booking->payment_status] ?? null;
    $nights = (int) $booking->nights;
    $guests = (int) $booking->adults + (int) $booking->children;
    $room = $booking->room;
    $guest = $booking->guest;
    $seeContacts = \App\Support\Contact::visible();
    $wa = $seeContacts ? preg_replace('/\D+/', '', (string) $booking->guest_phone) : '';
    $invoice = $booking->invoice;            // its own invoice (internal or Normalisée-only)
    $lockInv = $booking->lockingInvoice();   // own invoice, else a collated one
    $locked = (bool) $lockInv; // an invoiced booking is frozen until the invoice is deleted
    [$allowIndividual, $allowQueue] = $booking->invoiceModes();
    $company = $booking->company;
    $canStatus = $me->canRoute('admin.bookings.status') && !$locked;
    // Payments can still be recorded on an invoiced booking (companies often pay after the invoice).
    $canRecordPay = $me->canRoute('admin.bookings.payments.store') && $booking->payment_status !== 'refunded';
    $canRefund = $me->canRoute('admin.bookings.payment');
    $canDelPay = $me->canRoute('admin.bookings.payments.destroy') && (!$locked || $me->isSuperAdmin());
    $canEditPay = $me->canRoute('admin.bookings.payments.edit') && (!$locked || $me->isSuperAdmin());
    $canProof = $me->canRoute('admin.bookings.payments.proof');
    $due = $booking->amountDue();
    $paidSum = round((float) $booking->payments->sum('amount'), 2);
    $balance = round(max(0, $due - $paidSum), 2);
    $paidPct = $due > 0 ? min(100, round($paidSum / $due * 100)) : 0;
    // Marked paid before payments were recorded (the deleted-payments lookup only runs in that rare case)
    $legacyPay = $booking->payments->isEmpty() && in_array($booking->payment_status, ['paid', 'partial'], true) && !$booking->payments()->onlyTrashed()->exists();
    $upgradable = $invoice && $invoice->type === 'normalisee' && $lockInv?->is($invoice);
    $canNormalisee = $me->canRoute('admin.invoices.booking-normalisee');
    $nrmPaid = $booking->payments->isNotEmpty();   // Send to Normalisée only after a payment is recorded
    $canAmendNormalisee = $me->isSuperAdmin() || $me->hasPermission('invoices', 'normalisee_amend');
    $canQueue = $me->canRoute('admin.bookings.queue');
    $canCompany = $me->canRoute('admin.bookings.company') && !$locked;
    $canPrice = $me->canRoute('admin.bookings.price') && !$locked;
    $canTaxExempt = $me->canRoute('admin.bookings.tax-exempt') && !$locked;
    $taxLabel = \App\Models\Setting::vatLabel();
    $canDates = $me->canRoute('admin.bookings.dates') && !$locked;
    $canRoom = $me->canRoute('admin.bookings.people.room') && !$locked;
    $canPeople = $me->canRoute('admin.bookings.people.store') && !$locked;
    $canStayEdit = ($canDates || $canRoom || $canPrice) && $me->canRoute('admin.bookings.people.stay');
    $canCheck = $me->canRoute('admin.bookings.people.check-in') && !$locked;
    $people = $booking->people;   // everyone on the booking, primary contact first
    $multi = $people->count() > 1;
    $progress = $booking->stayProgress();   // who is waiting / in house / out
    $spanNights = (int) $booking->check_in->diffInDays($booking->check_out);
    $canInvoice = (!$locked || $upgradable) && $allowIndividual && $booking->isComplete() && $me->canRoute('admin.bookings.invoice.store');
    $canEmail = $me->canRoute('admin.bookings.send-confirmation-email') && $booking->guest_email;
    $canCancel = $canStatus && $me->hasPermission('bookings', 'cancel');
    $canNoShow = $me->canRoute('admin.bookings.no-show') && !$locked;

    $steps = ['pending' => 'Pending', 'confirmed' => 'Confirmed', 'checked_in' => 'Checked in', 'checked_out' => 'Checked out'];
    $at = array_search($booking->status, array_keys($steps), true); // false when cancelled / no show
    $closedOff = in_array($booking->status, ['cancelled', 'no_show'], true);
    $next = ['pending' => ['confirmed', 'Confirm booking', 'bi-check2-circle'], 'confirmed' => ['checked_in', $multi ? 'Check in all' : 'Check in', 'bi-box-arrow-in-right'], 'checked_in' => ['checked_out', $multi ? 'Check out all' : 'Check out', 'bi-box-arrow-right']][$booking->status] ?? null;

    // What the browser asks before changing status (null = no question).
    $ask = function (string $to) use ($booking, $steps, $at, $closedOff, $multi, $people) {
        $i = array_search($to, array_keys($steps), true);
        if ($to === 'checked_out') return $multi ? 'Check out everyone (' . $people->count() . ' people) and complete this stay?' : 'Check out ' . $booking->guest_first_name . ' and complete this stay?';
        if ($to === 'cancelled') return 'Cancel booking ' . $booking->booking_reference . '?';
        if ($to === 'no_show') return 'Mark ' . $booking->guest_first_name . ' as a no-show?';
        return null;
    };

    // One line about where the stay is today.
    $today = today();
    $notice = null;   // [tone, icon, heading, text]
    $attention = null;   // [tone, icon, heading, text, offer no-show] : shown under the summary on every tab, with the fix as a button
    if (in_array($booking->status, ['pending', 'confirmed'], true)) {
        $late = (int) abs($booking->check_in->diffInDays($today));
        $ago = $late . ' ' . \Illuminate\Support\Str::plural('day', $late) . ' ago';
        if ($booking->check_in->isSameDay($today)) $attention = ['warn', 'bi-box-arrow-in-right', 'Arriving today', ($booking->status === 'pending' ? 'Still waiting to be confirmed. ' : '') . 'Check the guest in when they arrive.', false];
        elseif ($booking->check_in->lt($today)) $attention = ['danger', 'bi-exclamation-triangle-fill', ($multi ? 'Nobody has arrived' : 'The guest has not arrived'), 'Arrival was due on ' . $booking->check_in->format('j M Y') . ' (' . $ago . '). Check ' . ($multi ? 'them' : 'the guest') . ' in, or mark the booking as a no-show.', true];
        else $notice = ['info', 'bi-calendar-event', 'Arrives in ' . $booking->check_in->diffForHumans($today, true) . '.', $booking->status === 'pending' ? 'Still waiting to be confirmed.' : 'Arrival ' . $booking->check_in->format('l, j M Y') . '.'];
    } elseif ($booking->status === 'checked_in') {
        if ($booking->check_out->isSameDay($today)) $attention = ['warn', 'bi-box-arrow-right', 'Leaving today', 'Check out is due today.', false];
        elseif ($booking->check_out->lt($today)) $attention = ['danger', 'bi-exclamation-triangle-fill', 'Check-out is overdue', 'Check-out was due on ' . $booking->check_out->format('j M Y') . ' (' . (int) abs($booking->check_out->diffInDays($today)) . ' day(s) ago).', false];
        else $notice = ['info', 'bi-house-door', 'In house · night ' . ((int) $booking->check_in->diffInDays($today) + 1) . ' of ' . $spanNights . '.', 'Check-out ' . $booking->check_out->format('l, j M Y') . '.'];
    } elseif ($booking->status === 'no_show') {
        $notice = ['danger', 'bi-person-x', 'The guest did not show up.', trim(($booking->no_show_at ? 'Marked as no-show on ' . $booking->no_show_at->format('d M Y') : 'Marked as no-show') . ($booking->noShowUser ? ' by ' . $booking->noShowUser->name : '') . '.' . ($booking->no_show_reason ? ' Reason: ' . $booking->no_show_reason . '.' : ''))];
    } elseif ($booking->status === 'cancelled') {
        $notice = ['danger', 'bi-x-circle', 'This booking was cancelled.', trim(($booking->cancelled_at ? 'Cancelled on ' . $booking->cancelled_at->format('d M Y') . '.' : '') . ($booking->cancellation_reason ? ' Reason: ' . $booking->cancellation_reason . '.' : ''))];
    }
@endphp

@include('admin.bookings.show._styles')

<div class="bk">
    @include('admin.bookings.show._hero')

    <div class="bk-tabs" role="tablist" aria-label="Booking sections">
        <button type="button" class="bk-tab" role="tab" id="tab-overview" data-tab="overview" aria-controls="pane-overview" aria-selected="false">Overview</button>
        <button type="button" class="bk-tab" role="tab" id="tab-stay" data-tab="stay" aria-controls="pane-stay" aria-selected="false">Stay and guests</button>
        <button type="button" class="bk-tab" role="tab" id="tab-payment" data-tab="payment" aria-controls="pane-payment" aria-selected="false">Payment and invoice</button>
        <button type="button" class="bk-tab" role="tab" id="tab-emails" data-tab="emails" aria-controls="pane-emails" aria-selected="false">Emails</button>
        <button type="button" class="bk-tab" role="tab" id="tab-history" data-tab="history" aria-controls="pane-history" aria-selected="false">History</button>
    </div>

    <section class="bk-pane" id="pane-overview" data-pane="overview" role="tabpanel" aria-labelledby="tab-overview">@include('admin.bookings.show._overview')</section>
    <section class="bk-pane" id="pane-stay" data-pane="stay" role="tabpanel" aria-labelledby="tab-stay" hidden>@include('admin.bookings.show._stay-tab')</section>
    <section class="bk-pane" id="pane-payment" data-pane="payment" role="tabpanel" aria-labelledby="tab-payment" hidden>@include('admin.bookings.show._payment-tab')</section>
    <section class="bk-pane" id="pane-emails" data-pane="emails" role="tabpanel" aria-labelledby="tab-emails" hidden>
        <div data-lazy-url="{{ route('admin.bookings.tab-emails', $booking) }}"><div class="bk-lazy"><span class="spinner-border" role="status"></span><div class="bk-small mt-2">Loading emails…</div></div></div>
    </section>
    <section class="bk-pane" id="pane-history" data-pane="history" role="tabpanel" aria-labelledby="tab-history" hidden>
        <div data-lazy-url="{{ route('admin.bookings.tab-history', $booking) }}"><div class="bk-lazy"><span class="spinner-border" role="status"></span><div class="bk-small mt-2">Loading history…</div></div></div>
    </section>
</div>

@if($canInvoice)
    @include('admin.bookings._invoice-modal')
@endif
@if($canRecordPay)
    @include('admin.bookings._payment-modal')
@endif
@if($canNormalisee && ($booking->isComplete() || $locked))
    @include('admin.bookings._normalisee-modal', ['normaliseeUrl' => \App\Http\Controllers\Admin\InvoiceController::normaliseeUrl(), 'nrmConsent' => $booking->needsExemptionConsent()])
@endif

{{-- Email Confirmation Modal --}}
@canroute('admin.bookings.send-confirmation-email')
@include('admin.bookings._email-composer', $composers['confirmation'])
@endcanroute

@if($canNoShow && $booking->status !== 'no_show')
    @include('admin.bookings._no-show-modal', $composers['no_show'])
@endif

@if($booking->isComplete())
@php $deskUrl = $booking->reviewUrl('desk'); @endphp

{{-- "Stay complete — what next?" prompt shown right after checking the guest out --}}
<div class="modal fade" id="completeModal" tabindex="-1" aria-labelledby="completeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body p-4 text-center">
                <div class="mb-2" style="font-size:2.4rem;color:#16a34a;"><i class="bi bi-check-circle"></i></div>
                <h5 class="mb-1" id="completeModalLabel">Stay complete</h5>
                <p class="text-muted small mb-4">{{ $booking->guest_name }} has checked out of {{ $booking->roomsLabel() }}. Ask them to rate their stay:</p>
                <div class="d-grid gap-2">
                    <button type="button" class="btn text-white py-2" style="background:#0D1B2A;" data-next="#reviewQrModal">
                        <i class="bi bi-qr-code me-1"></i> Show QR code on screen
                        <div class="small opacity-75 fw-normal">Guest scans it with their phone now</div>
                    </button>
                    @canroute('admin.bookings.send-complete-email')
                    <button type="button" class="btn text-white py-2" style="background:#C9A227;" data-next="#completeEmailModal">
                        <i class="bi bi-envelope-heart me-1"></i> Send thank-you &amp; review email
                        <div class="small opacity-75 fw-normal">To @contactEmail($booking->guest_email)</div>
                    </button>
                    @endcanroute
                    <button type="button" class="btn btn-outline-secondary js-copy-review"><i class="bi bi-link-45deg me-1"></i><span>Copy review link</span></button>
                    @if($canInvoice)<button type="button" class="btn btn-outline-dark" data-next="#invoiceModal"><i class="bi bi-receipt me-1"></i>Generate invoice</button>@endif
                    <button type="button" class="btn btn-link text-muted btn-sm" data-bs-dismiss="modal">Not now</button>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Full-screen QR to turn the monitor/tablet towards the guest --}}
<div class="modal fade" id="reviewQrModal" tabindex="-1" aria-labelledby="reviewQrLabel" aria-hidden="true">
    <div class="modal-dialog modal-fullscreen">
        <div class="modal-content" style="background:#0D1B2A;">
            <div class="modal-body d-flex flex-column align-items-center justify-content-center text-center p-4">
                <button type="button" class="btn-close btn-close-white position-absolute top-0 end-0 m-4" data-bs-dismiss="modal" aria-label="Close"></button>
                <div class="text-uppercase fw-bold small mb-2" style="letter-spacing:.25em;color:#C9A227;">{{ \App\Models\Setting::get('hotel_name', 'Bellevie Hotel') }}</div>
                <h2 class="text-white mb-1" id="reviewQrLabel" style="font-family:Georgia,serif;">Thank you, {{ $booking->guest_first_name }}!</h2>
                <p class="mb-4" style="color:#ffffffb3;">Scan with your phone camera to rate your stay in the {{ $booking->roomsLabel() }}</p>
                <div class="bg-white p-3 rounded-4 shadow" style="width:min(70vmin,420px);">
                    <div class="review-qr">{!! \App\Services\QrCode::svg($deskUrl) !!}</div>
                </div>
                <div class="mt-4" style="color:#C9A227;font-size:1.6rem;letter-spacing:.2em;" aria-hidden="true">★★★★★</div>
                <div class="small mt-2" style="color:#ffffff80;">Booking {{ $booking->booking_reference }}</div>
            </div>
        </div>
    </div>
</div>

@canroute('admin.bookings.send-complete-email')
@include('admin.bookings._email-composer', $composers['thank_you'])
@endcanroute

<style>.review-qr svg { width:100%; height:auto; display:block; }</style>
@endif

{{-- Viewer for a sent email --}}
<div class="modal fade" id="bmViewModal" tabindex="-1" aria-labelledby="bmViewTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header d-block">
                <div class="d-flex justify-content-between align-items-start">
                    <h5 class="modal-title" id="bmViewTitle"></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="small text-muted mt-1" id="bmViewMeta"></div>
            </div>
            <div class="modal-body p-0"><iframe id="bmViewFrame" class="bm-preview border-0 rounded-0" title="Sent email" sandbox="allow-same-origin"></iframe></div>
        </div>
    </div>
</div>


@include('admin.bookings._people-modals')
@include('admin.bookings._email-composer-js')
<style>
    #bmViewFrame { height:70vh; }
</style>
<script>
(function () {
    var BOOKING = {{ $booking->id }};
    var TABS = ['overview', 'stay', 'payment', 'emails', 'history'];
    var ALIAS = { guests: 'stay', payments: 'payment', invoice: 'payment', 'booking-emails': 'emails', notes: 'overview', billing: 'overview' };   // old anchors still work
    var current = null;

    function resolve(h) {
        h = (h || '').replace(/^#/, '');
        if (!h) return null;
        if (TABS.indexOf(h) > -1) return { tab: h };
        if (ALIAS[h]) return { tab: ALIAS[h], anchor: h };
        var el = document.getElementById(h), pane = el && el.closest('[data-pane]');
        return pane ? { tab: pane.dataset.pane, anchor: h } : null;
    }

    function load(tab) {
        var box = document.querySelector('#pane-' + tab + ' [data-lazy-url]');
        if (!box || box.dataset.state === 'loading' || box.dataset.state === 'done') return Promise.resolve();
        box.dataset.state = 'loading';
        return fetch(box.dataset.lazyUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
            .then(function (html) { box.innerHTML = html; box.dataset.state = 'done'; })
            .catch(function () {
                box.dataset.state = '';
                box.innerHTML = '<div class="bk-lazy"><div class="mb-2">Could not load this section.</div><button type="button" class="bk-btn sm" data-retry><i class="bi bi-arrow-clockwise"></i>Try again</button></div>';
                box.querySelector('[data-retry]').addEventListener('click', function () { box.innerHTML = '<div class="bk-lazy"><span class="spinner-border"></span></div>'; load(tab); });
            });
    }

    function show(tab, anchor, keepHash) {
        if (TABS.indexOf(tab) < 0) tab = 'overview';
        current = tab;
        document.querySelectorAll('.bk-tab').forEach(function (b) { var on = b.dataset.tab === tab; b.classList.toggle('on', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
        document.querySelectorAll('.bk-pane').forEach(function (p) { p.hidden = p.dataset.pane !== tab; });
        if (!keepHash) history.replaceState(null, '', '#' + (anchor || tab));
        var tabBtn = document.getElementById('tab-' + tab); if (tabBtn && tabBtn.scrollIntoView) tabBtn.scrollIntoView({ block: 'nearest', inline: 'center' });
        load(tab).then(function () {
            var el = anchor && document.getElementById(anchor);
            if (el) { el.scrollIntoView({ block: 'center' }); el.style.transition = 'box-shadow .3s'; el.style.boxShadow = '0 0 0 3px #C9A22766'; setTimeout(function () { el.style.boxShadow = ''; }, 2000); }
        });
    }
    window.bkShowTab = function (t) { show(t); };

    document.querySelectorAll('.bk-tab').forEach(function (b) { b.addEventListener('click', function () { show(b.dataset.tab); }); });
    document.addEventListener('click', function (e) {
        var o = e.target.closest('[data-open-tab]'); if (o) { e.preventDefault(); show(o.dataset.openTab); window.scrollTo({ top: 0, behavior: 'smooth' }); }
        var p = e.target.closest('[data-person-email]'); if (p) { bmOpenComposer(p.dataset.personEmail, p); }
        var iv = e.target.closest('[data-invoice-email]'); if (iv) { bmOpenComposer(iv.dataset.invoiceEmail, iv); }
        var v = e.target.closest('[data-bm-view]');
        if (v) {
            document.getElementById('bmViewTitle').textContent = v.dataset.bmTitle;
            document.getElementById('bmViewMeta').textContent = v.dataset.bmMeta;
            document.getElementById('bmViewFrame').src = v.dataset.bmView;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('bmViewModal')).show();
        }
        var c = e.target.closest('.js-copy-review');
        if (c) {
            var reviewUrl = c.dataset.reviewUrl || @json($booking->isComplete() ? $booking->reviewUrl('link') : '');
            var label = c.querySelector('span');
            var done = function () { if (label) { var t = label.textContent; label.textContent = 'Link copied!'; setTimeout(function () { label.textContent = t; }, 2000); } };
            var manual = function () { appPopup({ title: 'Copy this link', input: 'text', inputValue: reviewUrl, confirmButtonText: 'Close' }); };
            if (navigator.clipboard) { navigator.clipboard.writeText(reviewUrl).then(done, manual); } else { manual(); }
        }
        var nt = e.target.closest('[data-notes-toggle]');
        if (nt) { var f = document.querySelector('[data-notes-form]'), vw = document.querySelector('[data-notes-view]'); if (f) { f.hidden = !f.hidden; vw.hidden = !f.hidden; if (!f.hidden) f.querySelector('textarea').focus(); } }
    });
    window.addEventListener('hashchange', function () { var r = resolve(location.hash); if (r) show(r.tab, r.anchor, true); });

    // A form on this page sent us away and back: come back to the same tab (a hash in the address wins).
    document.addEventListener('submit', function () { try { sessionStorage.setItem('bkTab-' + BOOKING, current || 'overview'); } catch (e) {} }, true);
    var start = resolve(location.hash), back = null;
    try { back = sessionStorage.getItem('bkTab-' + BOOKING); sessionStorage.removeItem('bkTab-' + BOOKING); } catch (e) {}
    if (start) show(start.tab, start.anchor, true);
    else if (back && TABS.indexOf(back) > -1) show(back);
    else show('overview', null, true);
})();

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.bm-form').forEach(window.bmInitComposer);
    @if(session('open_invoice_email'))
    bmOpenComposer(@json(route('admin.invoices.email-composer', session('open_invoice_email'))));   // "Email it after generating" was ticked
    @endif
    @if($booking->isComplete())
    // Option buttons in the "stay complete" prompt open the next modal.
    document.querySelectorAll('#completeModal [data-next]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var current = bootstrap.Modal.getInstance(document.getElementById('completeModal'));
            var next = document.querySelector(btn.dataset.next);
            document.getElementById('completeModal').addEventListener('hidden.bs.modal', function () { bootstrap.Modal.getOrCreateInstance(next).show(); }, { once: true });
            current.hide();
        });
    });
    @if(session('open_complete_modal'))
    bootstrap.Modal.getOrCreateInstance(document.getElementById('completeModal')).show();
    @endif
    @endif
    @if(session('open_email_modal'))
    var em = document.getElementById('emailConfirmationModal'); if (em) bootstrap.Modal.getOrCreateInstance(em).show();
    @endif
});
</script>

@endsection
