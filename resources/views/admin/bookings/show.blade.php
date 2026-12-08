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
    $invoice = $booking->invoice;
    $locked = (bool) $invoice; // an invoiced booking is frozen until the invoice is deleted
    $canStatus = $me->canRoute('admin.bookings.status') && !$locked;
    $canPayment = $me->canRoute('admin.bookings.payment') && !$locked;
    $canPrice = $me->canRoute('admin.bookings.price') && !$locked;
    $canDates = $me->canRoute('admin.bookings.dates') && !$locked;
    $canInvoice = !$locked && $booking->isComplete() && $me->canRoute('admin.bookings.invoice.store');
    $canEmail = $me->canRoute('admin.bookings.send-confirmation-email') && $booking->guest_email;
    $canCancel = $canStatus && $me->hasPermission('bookings', 'cancel');
    $canNoShow = $me->canRoute('admin.bookings.no-show') && !$locked;

    $steps = ['pending' => 'Pending', 'confirmed' => 'Confirmed', 'checked_in' => 'Checked in', 'checked_out' => 'Checked out'];
    $at = array_search($booking->status, array_keys($steps), true); // false when cancelled / no show
    $closedOff = in_array($booking->status, ['cancelled', 'no_show'], true);
    $next = ['pending' => ['confirmed', 'Confirm booking', 'bi-check2-circle'], 'confirmed' => ['checked_in', 'Check in', 'bi-box-arrow-in-right'], 'checked_in' => ['checked_out', 'Check out', 'bi-box-arrow-right']][$booking->status] ?? null;

    // What the browser asks before changing status (null = no question).
    $ask = function (string $to) use ($booking, $steps, $at, $closedOff) {
        $i = array_search($to, array_keys($steps), true);
        if ($to === 'checked_out') return 'Check out ' . $booking->guest_first_name . ' and complete this stay?';
        if ($to === 'cancelled') return 'Cancel booking ' . $booking->booking_reference . '?';
        if ($to === 'no_show') return 'Mark ' . $booking->guest_first_name . ' as a no-show?';
        if ($closedOff) return 'Reopen this booking as ' . $steps[$to] . '?';
        if ($at !== false && $i !== false && $i < $at) return 'Move this booking back to ' . $steps[$to] . '?';
        return null;
    };

    // One line about where the stay is today.
    $today = today();
    $notice = null;
    if (in_array($booking->status, ['pending', 'confirmed'], true)) {
        if ($booking->check_in->isSameDay($today)) $notice = ['warn', 'bi-box-arrow-in-right', 'Arrives today.'];
        elseif ($booking->check_in->lt($today)) $notice = ['danger', 'bi-exclamation-triangle', 'Arrival date was ' . $booking->check_in->format('d M Y') . ' and the guest is not checked in. Check in, or mark as no-show.'];
        else $notice = ['info', 'bi-calendar-event', 'Arrives in ' . $booking->check_in->diffForHumans($today, true) . '.' . ($booking->status === 'pending' ? ' Still waiting to be confirmed.' : '')];
    } elseif ($booking->status === 'checked_in') {
        if ($booking->check_out->isSameDay($today)) $notice = ['warn', 'bi-box-arrow-right', 'Leaves today.'];
        elseif ($booking->check_out->lt($today)) $notice = ['danger', 'bi-exclamation-triangle', 'Check-out was due ' . $booking->check_out->format('d M Y') . '.'];
        else $notice = ['info', 'bi-house-door', 'In house · night ' . ((int) $booking->check_in->diffInDays($today) + 1) . ' of ' . $nights . '.'];
    } elseif ($booking->status === 'no_show') {
        $notice = ['danger', 'bi-person-x', 'No-show' . ($booking->no_show_at ? ' · marked ' . $booking->no_show_at->format('d M Y') : '') . ($booking->noShowUser ? ' by ' . $booking->noShowUser->name : '') . ($booking->no_show_reason ? ' · ' . $booking->no_show_reason : '') . '.'];
    } elseif ($booking->status === 'cancelled') {
        $notice = ['danger', 'bi-x-circle', 'Cancelled' . ($booking->cancelled_at ? ' on ' . $booking->cancelled_at->format('d M Y') : '') . ($booking->cancellation_reason ? ' · ' . $booking->cancellation_reason : '') . '.'];
    }
@endphp

<style>
    .bk { --line:#ECEEF1; --line2:#E3E6EA; --ink2:#4B5563; --ink3:#9CA3AF; --gold:#C9A227; --gold7:#8A6D12; font-size:.86rem; }
    .bk-card { background:#fff; border:1px solid var(--line); border-radius:12px; margin-bottom:16px; }
    .bk-h { display:flex; justify-content:space-between; align-items:center; gap:10px; padding:13px 18px; border-bottom:1px solid var(--line); }
    .bk-h h2 { font-family:'Inter',sans-serif; font-size:.74rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase; color:var(--gold7); margin:0; display:flex; align-items:center; gap:8px; }
    .bk-b { padding:16px 18px; }
    .bk-btn { display:inline-flex; align-items:center; justify-content:center; gap:6px; height:34px; padding:0 13px; border-radius:8px; border:1px solid var(--line2); background:#fff; color:#111827; font-weight:500; font-size:.84rem; text-decoration:none; white-space:nowrap; }
    .bk-btn:hover { border-color:#cfd4da; color:#111827; background:#FCFCFD; }
    .bk-btn.icon { width:34px; padding:0; }
    .bk-btn.gold { background:var(--gold); border-color:var(--gold); color:#fff; }
    .bk-btn.gold:hover { background:#b8931f; color:#fff; }
    .bk-btn.dark { background:#0D1B2A; border-color:#0D1B2A; color:#fff; }
    .bk-btn.dark:hover { background:#17293d; color:#fff; }
    .bk-btn.sm { height:30px; padding:0 10px; font-size:.78rem; }
    .bk-muted { color:var(--ink3); } .bk-sub { color:var(--ink2); } .bk-small { font-size:.76rem; }
    .bk-crumb { font-size:.78rem; color:var(--ink3); margin-bottom:10px; }
    .bk-crumb a { color:var(--ink2); text-decoration:none; }
    .bk-name { font-family:'Inter',sans-serif; font-size:1.4rem; font-weight:600; margin:0; letter-spacing:-.01em; color:#111827; }
    .bk-pill { display:inline-flex; align-items:center; gap:6px; height:22px; padding:0 9px; border-radius:999px; font-size:.72rem; font-weight:600; white-space:nowrap; }
    .bk-pill i.d { width:6px; height:6px; border-radius:50%; background:currentColor; display:inline-block; }
    .bk-meta { display:flex; flex-wrap:wrap; gap:4px 14px; color:var(--ink3); font-size:.76rem; margin-top:6px; }

    /* Status flow + outcome */
    .bk-flow { display:grid; grid-template-columns:minmax(0,1fr) auto; gap:14px; align-items:end; margin:18px 0 14px; }
    .bk-cap { font-size:.68rem; color:var(--ink3); text-transform:uppercase; letter-spacing:.05em; font-weight:600; margin-bottom:6px; }
    .bk-steps { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:6px; }
    .bk-flow form { margin:0; }
    .bk-step { width:100%; height:36px; border-radius:8px; border:1px solid var(--line2); background:#fff; color:var(--ink2); display:flex; align-items:center; justify-content:center; gap:7px; font-weight:500; font-size:.8rem; white-space:nowrap; }
    .bk-step:not(:disabled):hover { border-color:var(--gold); color:var(--gold7); background:#FBF6E6; }
    .bk-step.done { background:#FBF6E6; border-color:#F0E4BC; color:var(--gold7); }
    .bk-step.cur { background:#0D1B2A; border-color:#0D1B2A; color:#fff; font-weight:600; }
    .bk-step:disabled { cursor:default; }
    .bk-out .bk-step:disabled:not(.is) { opacity:.45; }
    .bk-out { display:flex; gap:6px; padding-left:14px; border-left:1px dashed var(--line2); }
    .bk-out .bk-step { padding:0 14px; width:auto; }
    .bk-out .bk-step.bad:not(:disabled):hover { border-color:#FCA5A5; color:#DC2626; background:#FEF2F2; }
    .bk-out .bk-step.is { background:#FEF2F2; border-color:#FECACA; color:#B91C1C; font-weight:600; }
    @media (max-width:991px) { .bk-flow { grid-template-columns:1fr; } .bk-out { border-left:0; padding-left:0; } }
    @media (max-width:575px) { .bk-steps { grid-template-columns:repeat(2, minmax(0,1fr)); } }

    .bk-alert { display:flex; gap:10px; align-items:flex-start; border-radius:10px; padding:10px 14px; margin-bottom:16px; font-size:.84rem; }
    .bk-alert.warn { background:#FEF5E7; color:#92400E; } .bk-alert.danger { background:#FEF2F2; color:#991B1B; } .bk-alert.info { background:#EFF6FF; color:#1E40AF; }

    .bk-grid { display:grid; grid-template-columns:minmax(0,1fr) 380px; gap:18px; align-items:start; }
    @media (max-width:1199px) { .bk-grid { grid-template-columns:minmax(0,1fr); } }

    /* Stay */
    .bk-dates { display:grid; grid-template-columns:minmax(0,1fr) auto minmax(0,1fr); align-items:center; gap:14px; background:#F7F8FA; border-radius:12px; padding:18px 20px; }
    .bk-dates .k { font-size:.7rem; color:var(--ink3); text-transform:uppercase; letter-spacing:.05em; }
    .bk-dates .v { font-family:Georgia,'Times New Roman',serif; font-size:1.45rem; font-weight:600; color:#0D1B2A; line-height:1.2; margin-top:4px; }
    .bk-nights { text-align:center; min-width:110px; }
    .bk-nights b { display:block; font-size:1.2rem; color:#111827; }
    .bk-line { height:2px; background:linear-gradient(90deg, transparent, var(--gold), transparent); margin-top:6px; }
    .bk-room { display:flex; gap:14px; align-items:center; margin-top:16px; }
    .bk-room img, .bk-room .ph { width:96px; height:72px; border-radius:10px; object-fit:cover; flex:none; background:#F3F4F6; display:flex; align-items:center; justify-content:center; color:var(--ink3); font-size:1.3rem; }
    @media (max-width:575px) { .bk-dates { padding:14px; gap:8px; } .bk-dates .v { font-size:1.1rem; white-space:nowrap; } .bk-nights { min-width:56px; } .bk-room { flex-wrap:wrap; } }
    .bk-note { border:1px solid var(--line); border-radius:10px; padding:10px 14px; margin-top:12px; white-space:pre-line; overflow-wrap:anywhere; }
    .bk-note .k { font-size:.72rem; color:var(--ink3); display:block; margin-bottom:2px; white-space:normal; }
    .bk-note.staff { background:#FFFDF5; border-color:#F0E4BC; }

    .bk-rows { width:100%; }
    .bk-rows td { padding:7px 0; vertical-align:top; }
    .bk-rows td:last-child { text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; }
    .bk-rows tr.total td { border-top:1px solid var(--line); padding-top:12px; font-weight:700; font-size:1rem; color:#111827; }

    .bk-dl { display:grid; grid-template-columns:96px minmax(0,1fr); gap:8px 12px; margin:0; }
    .bk-dl dt { font-weight:400; color:var(--ink3); font-size:.8rem; }
    .bk-dl dd { margin:0; overflow-wrap:anywhere; }
    .bk-dl a { color:#111827; }

    .bk-mail { padding:11px 18px; border-bottom:1px solid var(--line); }
    .bk-mail:last-child { border-bottom:0; }
    .bk-tl { list-style:none; margin:0; padding:0; }
    .bk-tl li { position:relative; padding:0 0 12px 20px; }
    .bk-tl li:last-child { padding-bottom:0; }
    .bk-tl li::before { content:''; position:absolute; left:3px; top:5px; width:8px; height:8px; border-radius:50%; background:var(--gold); }
    .bk-tl li:not(:last-child)::after { content:''; position:absolute; left:6.5px; top:16px; bottom:2px; width:1px; background:var(--line2); }
</style>

<div class="bk">
    <div class="bk-crumb"><a href="{{ route('admin.bookings.open') }}">Bookings</a> <i class="bi bi-chevron-right" style="font-size:.6rem;"></i> {{ $booking->booking_reference }}</div>

    {{-- Header --}}
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
        <div class="d-flex gap-3 align-items-start" style="min-width:0;">
            <x-admin-avatar :name="$name" :seed="'b' . $booking->id" size="lg" />
            <div style="min-width:0;">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h1 class="bk-name">{{ $name }}</h1>
                    <span class="bk-pill" style="background:{{ $st['bg'] }};color:{{ $st['fg'] }};"><i class="d"></i>{{ Booking::STATUSES[$booking->status] ?? ucfirst($booking->status) }}</span>
                    @if($pay)<span class="bk-pill" style="background:{{ $pay['fg'] }}17;color:{{ $pay['fg'] === '#9CA3AF' ? '#4B5563' : $pay['fg'] }};"><i class="bi bi-wallet2"></i>{{ $pay['label'] }}</span>@endif
                </div>
                <div class="bk-meta">
                    <span class="fw-semibold" style="color:var(--gold7);">{{ $booking->booking_reference }}</span>
                    <span><i class="bi {{ $booking->source === 'admin' ? 'bi-person-workspace' : 'bi-globe2' }} me-1"></i>{{ $booking->source === 'admin' ? 'Front desk' : 'Website' }}</span>
                    <span>Booked {{ $booking->created_at->format('d M Y, H:i') }}</span>
                </div>
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @if($booking->guest_phone && $seeContacts)<a href="tel:{{ $booking->guest_phone }}" class="bk-btn icon" title="Call {{ $booking->guest_phone }}" aria-label="Call"><i class="bi bi-telephone"></i></a>@endif
            @if(strlen($wa) >= 8)<a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" class="bk-btn icon" title="WhatsApp" aria-label="WhatsApp"><i class="bi bi-whatsapp"></i></a>@endif
            @if($canEmail)
                <button type="button" class="bk-btn" data-bs-toggle="modal" data-bs-target="#emailConfirmationModal"><i class="bi bi-envelope-check"></i>Email confirmation</button>
            @elseif($booking->guest_email && $seeContacts)
                <a href="mailto:{{ $booking->guest_email }}" class="bk-btn icon" title="Email {{ $booking->guest_email }}" aria-label="Email"><i class="bi bi-envelope"></i></a>
            @endif
            @if($canStatus && $next)
                <form action="{{ route('admin.bookings.status', $booking) }}" method="POST" class="m-0" @if($ask($next[0])) data-confirm="{{ $ask($next[0]) }}" @endif>
                    @csrf @method('PATCH')<input type="hidden" name="status" value="{{ $next[0] }}">
                    <button class="bk-btn gold"><i class="bi {{ $next[2] }}"></i>{{ $next[1] }}</button>
                </form>
            @endif
            @if(!$locked && $me->canRoute('admin.bookings.destroy'))
            <div class="dropdown">
                <button type="button" class="bk-btn icon" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More actions"><i class="bi bi-three-dots"></i></button>
                <ul class="dropdown-menu dropdown-menu-end" style="border-radius:10px;font-size:.85rem;">
                    <li><form action="{{ route('admin.bookings.destroy', $booking) }}" method="POST" data-confirm="Permanently delete booking {{ $booking->booking_reference }}? This cannot be undone.">@csrf @method('DELETE')
                        <button class="dropdown-item text-danger"><i class="bi bi-trash me-2"></i>Delete booking</button></form></li>
                </ul>
            </div>
            @endif
        </div>
    </div>

    {{-- Status: the stay's steps, and the two ways it can fall through --}}
    <div class="bk-flow">
        <div>
            <div class="bk-cap">Stay status</div>
            <div class="bk-steps">
                @foreach($steps as $k => $label)
                    @php $i = array_search($k, array_keys($steps), true); $cls = $booking->status === $k ? 'cur' : ($at !== false && $i < $at ? 'done' : ''); @endphp
                    <form action="{{ route('admin.bookings.status', $booking) }}" method="POST" @if($ask($k)) data-confirm="{{ $ask($k) }}" @endif>
                        @csrf @method('PATCH')<input type="hidden" name="status" value="{{ $k }}">
                        <button class="bk-step {{ $cls }}" @disabled(!$canStatus || $booking->status === $k)>@if($cls === 'done')<i class="bi bi-check2"></i>@endif{{ $label }}</button>
                    </form>
                @endforeach
            </div>
        </div>
        <div>
            <div class="bk-cap" style="padding-left:14px;">Fell through</div>
            <div class="bk-out">
                @if($canCancel || $booking->status === 'cancelled')
                    <form action="{{ route('admin.bookings.status', $booking) }}" method="POST" data-confirm="{{ $ask('cancelled') }}">
                        @csrf @method('PATCH')<input type="hidden" name="status" value="cancelled">
                        <button class="bk-step bad {{ $booking->status === 'cancelled' ? 'is' : '' }}" @disabled(!$canCancel || in_array($booking->status, ['cancelled', 'checked_out'], true))><i class="bi bi-x-circle"></i>{{ $booking->status === 'cancelled' ? 'Cancelled' : 'Cancel' }}</button>
                    </form>
                @endif
                <button type="button" class="bk-step bad {{ $booking->status === 'no_show' ? 'is' : '' }}" data-bs-toggle="modal" data-bs-target="#noShowModal" @disabled(!$canNoShow || in_array($booking->status, ['no_show', 'checked_out'], true))><i class="bi bi-person-x"></i>No show</button>
            </div>
        </div>
    </div>

    @if($alerts->isNotEmpty())
        <div class="bk-alert danger align-items-center">
            <i class="bi bi-broadcast-pin"></i>
            <div style="flex:1;min-width:0;"><b>Amount changes to review.</b>
                @foreach($alerts as $al)
                    <div class="bk-small">{{ \App\Models\BookingAlert::EVENTS[$al->event]['label'] ?? $al->event }} · @foreach($al->changes ?? [] as $field => [$from, $to]){{ $field }}: {{ $from ?? '—' }} → {{ $to ?? '—' }}{{ $loop->last ? '' : ', ' }}@endforeach · {{ $al->user->name ?? 'Website / system' }}, {{ $al->created_at->format('d M, H:i') }}</div>
                @endforeach
            </div>
            <form method="POST" action="{{ route('admin.amount-alerts.review') }}" class="m-0">@csrf<input type="hidden" name="booking_id" value="{{ $booking->id }}"><button class="bk-btn sm"><i class="bi bi-check2"></i>Mark reviewed</button></form>
        </div>
    @endif
    @if($locked)
        <div class="bk-alert info"><i class="bi bi-lock-fill"></i><div><b>Locked by invoice {{ $invoice->number }}.</b> Status, payment and the booking itself can't be changed. Delete the invoice first to make a change.</div></div>
    @endif
    @if($notice)<div class="bk-alert {{ $notice[0] }}"><i class="bi {{ $notice[1] }}"></i><div>{{ $notice[2] }}</div></div>@endif

    <div class="bk-grid">
        <div style="min-width:0;">
            {{-- Stay --}}
            <section class="bk-card">
                <div class="bk-h"><h2><i class="bi bi-moon-stars"></i>Stay</h2><div class="d-flex align-items-center gap-3"><span class="bk-small bk-muted">{{ $booking->adults }} {{ \Illuminate\Support\Str::plural('adult', (int) $booking->adults) }}@if($booking->children), {{ $booking->children }} {{ \Illuminate\Support\Str::plural('child', (int) $booking->children) }}@endif</span>@if($canDates)<button type="button" class="bk-btn sm" data-bs-toggle="collapse" data-bs-target="#bkStayEdit" aria-expanded="false" aria-controls="bkStayEdit"><i class="bi bi-pencil"></i>Edit dates</button>@endif</div></div>
                <div class="bk-b">
                    <div class="bk-dates">
                        <div><div class="k">Check-in</div><div class="v">{{ $booking->check_in->format('d M') }}</div><div class="bk-small bk-sub">{{ $booking->check_in->format('l, Y') }}</div></div>
                        <div class="bk-nights"><b>{{ $nights }}</b><span class="bk-small bk-sub">{{ \Illuminate\Support\Str::plural('night', $nights) }}</span><div class="bk-line"></div></div>
                        <div class="text-end"><div class="k">Check-out</div><div class="v">{{ $booking->check_out->format('d M') }}</div><div class="bk-small bk-sub">{{ $booking->check_out->format('l, Y') }}</div></div>
                    </div>
                    @if($canDates)
                        <div class="collapse {{ $errors->hasAny(['check_in', 'check_out']) ? 'show' : '' }}" id="bkStayEdit">
                            <form method="POST" action="{{ route('admin.bookings.dates', $booking) }}" class="row g-2 align-items-end mt-1">
                                @csrf @method('PATCH')
                                <div class="col-sm-4"><label class="form-label bk-small" for="bkIn">Check-in</label><input type="date" id="bkIn" name="check_in" required class="form-control form-control-sm" value="{{ old('check_in', $booking->check_in->toDateString()) }}"></div>
                                <div class="col-sm-4"><label class="form-label bk-small" for="bkOut">Check-out</label><input type="date" id="bkOut" name="check_out" required class="form-control form-control-sm" value="{{ old('check_out', $booking->check_out->toDateString()) }}"></div>
                                <div class="col-sm-4"><button class="bk-btn sm w-100"><i class="bi bi-check2"></i>Save dates</button></div>
                                <div class="col-12 bk-small bk-muted">Nights and the total are recalculated at {{ $money($booking->price_per_night) }} a night, after checking the room is free. The super admin is told.</div>
                            </form>
                        </div>
                    @endif
                    <div class="bk-room">
                        @if($room?->featured_image)<img src="{{ $room->featured_image }}" alt="{{ $room->name }}">@else<span class="ph"><i class="bi bi-door-closed"></i></span>@endif
                        <div style="min-width:0;flex:1;">
                            <div class="fw-semibold" style="font-size:.95rem;">{{ $room->name ?? 'Room removed' }}</div>
                            @if($room)<div class="bk-small bk-muted">{{ collect([$room->room_number ? '#' . $room->room_number : null, $room->roomType->name ?? null, $room->bed_type ? $room->bed_type . ' bed' : null, $room->view_type ? $room->view_type . ' view' : null])->filter()->join(' · ') }}</div>@endif
                        </div>
                        @if($room && $me->canRoute('admin.rooms.show'))<a href="{{ route('admin.rooms.show', $room) }}" class="bk-btn sm">View room</a>@endif
                    </div>
                    @if($booking->special_requests)<div class="bk-note"><span class="k"><i class="bi bi-chat-left-text me-1"></i>Special requests</span>{{ $booking->special_requests }}</div>@endif
                    @if($booking->internal_notes)<div class="bk-note staff"><span class="k"><i class="bi bi-lock me-1"></i>Staff notes (guest can't see these)</span>{{ $booking->internal_notes }}</div>@endif
                </div>
            </section>

            {{-- Payment --}}
            <section class="bk-card">
                <div class="bk-h"><h2><i class="bi bi-receipt"></i>Payment</h2>@if($pay)<span class="bk-small fw-semibold" style="color:{{ $pay['fg'] }};">{{ $pay['label'] }}@if($booking->payment_method) · {{ Booking::PAYMENT_METHODS[$booking->payment_method] ?? \Illuminate\Support\Str::headline($booking->payment_method) }}@endif</span>@endif</div>
                <div class="bk-b">
                    <table class="bk-rows">
                        <tr><td>{{ $nights }} {{ \Illuminate\Support\Str::plural('night', $nights) }} × {{ $money($booking->price_per_night) }}@if($canPrice) <button type="button" class="bk-btn sm ms-2" data-bs-toggle="collapse" data-bs-target="#bkPrice" aria-expanded="false" aria-controls="bkPrice"><i class="bi bi-pencil"></i>Change price</button>@endif</td><td>{{ $money($booking->subtotal) }}</td></tr>
                        @if((float) $booking->discount_amount > 0)<tr><td class="bk-sub">Discount</td><td>− {{ $money($booking->discount_amount) }}</td></tr>@endif
                        <tr><td class="bk-sub">{{ \App\Models\Setting::vatLabel() }}</td><td>{{ $money($booking->tax_amount) }}</td></tr>
                        <tr class="total"><td>Total</td><td>{{ $money($booking->total_amount) }}</td></tr>
                    </table>
                    @if($canPrice)
                        <div class="collapse {{ $errors->has('price_per_night') ? 'show' : '' }}" id="bkPrice">
                            <form method="POST" action="{{ route('admin.bookings.price', $booking) }}" class="row g-2 align-items-end mt-2 pt-3" style="border-top:1px dashed var(--line2);">
                                @csrf @method('PATCH')
                                <div class="col-sm-4">
                                    <label class="form-label bk-small bk-muted mb-1" for="bkPriceInput">Price per night ({{ $currency }})</label>
                                    <input type="number" id="bkPriceInput" name="price_per_night" step="0.01" min="0" required class="form-control form-control-sm" value="{{ old('price_per_night', $booking->price_per_night) }}">
                                </div>
                                <div class="col-sm-5 bk-small bk-muted">Subtotal and total are recalculated. The super admin is told.</div>
                                <div class="col-sm-3"><button class="bk-btn sm w-100"><i class="bi bi-check2"></i>Save price</button></div>
                            </form>
                        </div>
                    @endif
                    @if($canPayment)
                        <form method="POST" action="{{ route('admin.bookings.payment', $booking) }}" class="row g-2 align-items-end mt-2 pt-3" style="border-top:1px dashed var(--line2);">
                            @csrf @method('PATCH')
                            <div class="col-sm-4">
                                <label class="form-label bk-small bk-muted mb-1" for="bkPayStatus">Payment status</label>
                                <select id="bkPayStatus" name="payment_status" class="form-select form-select-sm">
                                    @foreach(Booking::PAYMENT_STYLES as $k => $p)<option value="{{ $k }}" @selected($booking->payment_status === $k)>{{ $p['label'] }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col-sm-5">
                                <label class="form-label bk-small bk-muted mb-1" for="bkPayMethod">Method</label>
                                <select id="bkPayMethod" name="payment_method" class="form-select form-select-sm">
                                    <option value="">Not recorded</option>
                                    @if($booking->payment_method && !isset(Booking::PAYMENT_METHODS[$booking->payment_method]))<option value="" selected>{{ \Illuminate\Support\Str::headline($booking->payment_method) }}</option>@endif
                                    @foreach(Booking::PAYMENT_METHODS as $k => $label)<option value="{{ $k }}" @selected($booking->payment_method === $k)>{{ $label }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col-sm-3"><button class="bk-btn sm w-100"><i class="bi bi-check2"></i>Save payment</button></div>
                        </form>
                    @endif
                </div>
            </section>

            {{-- Invoice (after check-out) --}}
            @if($booking->isComplete() || $locked)
            <section class="bk-card" id="invoice">
                <div class="bk-h"><h2><i class="bi bi-file-earmark-text"></i>Invoice</h2>@if($locked)<span class="bk-pill" style="background:#EFF4FF;color:#1D4ED8;"><i class="bi bi-lock-fill"></i>Booking locked</span>@endif</div>
                <div class="bk-b d-flex align-items-center gap-3 flex-wrap">
                    @if($locked)
                        <div style="flex:1;min-width:200px;">
                            <div class="fw-semibold">{{ $invoice->number }} <span class="fw-bold ms-2">{{ $money($invoice->total) }}</span></div>
                            <div class="bk-small bk-muted">Issued {{ $invoice->issue_date->format('d M Y') }} by {{ $invoice->creator->name ?? 'System' }}@if(abs((float) $invoice->total - (float) $booking->total_amount) >= 0.01) · booking total {{ $money($booking->total_amount) }}@endif</div>
                        </div>
                        @if($me->canRoute('admin.bookings.invoice.show'))<a href="{{ route('admin.bookings.invoice.show', $booking) }}" target="_blank" class="bk-btn dark"><i class="bi bi-printer"></i>Open / print</a>@endif
                        @canroute('admin.bookings.invoice.destroy')
                        <form method="POST" action="{{ route('admin.bookings.invoice.destroy', $booking) }}" class="m-0" data-confirm="{{ 'Delete invoice ' . $invoice->number . '? The booking is unlocked and the super admin is told.' }}">@csrf @method('DELETE')
                            <button class="bk-btn" style="color:#B91C1C;"><i class="bi bi-trash"></i>Delete invoice</button></form>
                        @endcanroute
                    @else
                        <div style="flex:1;min-width:200px;" class="bk-small bk-sub">No invoice yet. Check the payment status first: once the invoice is generated nothing on this booking can change.</div>
                        @if($canInvoice)<button type="button" class="bk-btn gold" data-bs-toggle="modal" data-bs-target="#invoiceModal"><i class="bi bi-receipt"></i>Generate invoice</button>@endif
                    @endif
                </div>
            </section>
            @endif

            {{-- Emails sent to the guest --}}
            <section class="bk-card" id="booking-emails">
                <div class="bk-h"><h2><i class="bi bi-envelope-paper"></i>Emails sent</h2><span class="bk-small bk-muted">{{ $booking->emails->count() }}</span></div>
                @forelse($booking->emails as $em)
                    <div class="bk-mail d-flex align-items-center gap-3">
                        <i class="bi {{ \App\Models\BookingEmail::KINDS[$em->kind]['icon'] ?? 'bi-envelope' }}" style="color:var(--gold);font-size:1.1rem;"></i>
                        <div style="min-width:0;flex:1;">
                            <div class="fw-semibold text-truncate">{{ $em->subject }}</div>
                            <div class="bk-small bk-muted text-truncate">{{ $em->kind_label }} · to @contactEmail($em->to_address)@if($em->cc) · cc @contactEmail($em->cc) @endif · by {{ $em->user->name ?? 'System' }} · <span title="{{ $em->created_at->format('d M Y, H:i') }}">{{ $em->created_at->diffForHumans() }}</span></div>
                        </div>
                        <button type="button" class="bk-btn sm" data-bm-view="{{ route('admin.bookings.emails.show', [$booking, $em]) }}" data-bm-title="{{ $em->subject }}" data-bm-meta="To {{ \App\Support\Contact::email($em->to_address) }}{{ $em->cc ? ' · Cc ' . \App\Support\Contact::email($em->cc) : '' }} · {{ $em->created_at->format('d M Y, H:i') }} · by {{ $em->user->name ?? 'System' }}"><i class="bi bi-eye"></i>View</button>
                    </div>
                @empty
                    <div class="bk-b bk-small bk-muted">No emails sent from this booking yet.</div>
                @endforelse
            </section>
        </div>

        <div style="min-width:0;">
            {{-- Guest review (completed stays) --}}
            @if($booking->isComplete())
            @php $rv = $booking->review; @endphp
            <section class="bk-card" style="border-top:3px solid var(--gold);">
                <div class="bk-h">
                    <h2><i class="bi bi-star"></i>Guest review</h2>
                    @if($rv)
                        <span class="bk-pill" style="background:{{ \App\Models\Review::STATUSES[$rv->status]['color'] }}20;color:{{ \App\Models\Review::STATUSES[$rv->status]['color'] }};">{{ \App\Models\Review::STATUSES[$rv->status]['label'] }}</span>
                    @else
                        <span class="bk-small bk-muted">Awaiting review</span>
                    @endif
                </div>
                <div class="bk-b">
                    @if($rv)
                        <div style="color:var(--gold);font-size:1.25rem;letter-spacing:.05em;" aria-label="{{ $rv->rating }} out of 5 stars">{{ $rv->stars }}</div>
                        @if($rv->title)<div class="fw-semibold">{{ $rv->title }}</div>@endif
                        @if($rv->comment)<p class="bk-small bk-sub mb-2" style="white-space:pre-line;">{{ \Illuminate\Support\Str::limit($rv->comment, 220) }}</p>@endif
                        <div class="bk-small bk-muted mb-3">{{ $rv->guest_name }} · {{ $rv->created_at->format('d M Y') }} · via {{ \App\Models\Review::VIA[$rv->via] ?? 'link' }}</div>
                        @canroute('admin.reviews.index')
                        <a href="{{ route('admin.reviews.index', ['search' => $booking->booking_reference]) }}" class="bk-btn w-100 mb-2"><i class="bi bi-box-arrow-up-right"></i>Manage review</a>
                        @endcanroute
                    @else
                        <p class="bk-small bk-sub">Ask {{ $booking->guest_first_name }} to rate the {{ $room->name ?? 'room' }}: show the QR code at the desk or email a link.</p>
                    @endif
                    <div class="d-grid gap-2">
                        <button type="button" class="bk-btn dark" data-bs-toggle="modal" data-bs-target="#reviewQrModal"><i class="bi bi-qr-code"></i>Show review QR to guest</button>
                        @canroute('admin.bookings.send-complete-email')
                        <button type="button" class="bk-btn gold" data-bs-toggle="modal" data-bs-target="#completeEmailModal"><i class="bi bi-envelope-heart"></i>Send thank-you &amp; review email</button>
                        @endcanroute
                        <button type="button" class="bk-btn js-copy-review"><i class="bi bi-link-45deg"></i><span>Copy review link</span></button>
                    </div>
                    @if($booking->thank_you_sent_at)<div class="bk-small bk-muted mt-2"><i class="bi bi-check2 me-1"></i>Thank-you email sent {{ $booking->thank_you_sent_at->format('d M Y, H:i') }}</div>@endif
                </div>
            </section>
            @endif

            {{-- Guest --}}
            <section class="bk-card">
                <div class="bk-h">
                    <h2><i class="bi bi-person"></i>Guest</h2>
                    @if($guest && $me->canRoute('admin.guests.show'))<a href="{{ route('admin.guests.show', $guest) }}" class="bk-btn sm">Profile</a>@endif
                </div>
                <div class="bk-b">
                    @if($guest && (($guest->vip_status ?? 'regular') !== 'regular' || $guest->is_blacklisted))
                        <div class="d-flex gap-2 mb-2">
                            @if(($guest->vip_status ?? 'regular') !== 'regular')<span class="bk-pill" style="background:#FBF6E6;color:var(--gold7);"><i class="bi bi-gem"></i>{{ ucfirst($guest->vip_status) }} guest</span>@endif
                            @if($guest->is_blacklisted)<span class="bk-pill" style="background:#FEF2F2;color:#B91C1C;"><i class="bi bi-slash-circle"></i>Blacklisted</span>@endif
                        </div>
                    @endif
                    <dl class="bk-dl">
                        <dt>Name</dt><dd>{{ $name }}</dd>
                        <dt>Email</dt><dd>@if($booking->guest_email && $seeContacts)<a href="mailto:{{ $booking->guest_email }}">{{ $booking->guest_email }}</a>@elseif($booking->guest_email) @contactEmail($booking->guest_email) @else—@endif</dd>
                        <dt>Phone</dt><dd>@if($booking->guest_phone && $seeContacts)<a href="tel:{{ $booking->guest_phone }}">{{ $booking->guest_phone }}</a>@elseif($booking->guest_phone) @contactPhone($booking->guest_phone) @else—@endif</dd>
                        @if($guest)<dt>Past stays</dt><dd>{{ (int) $guest->total_stays }}@if((float) $guest->total_spent > 0) <span class="bk-muted">· {{ $money($guest->total_spent) }} spent</span>@endif</dd>@endif
                    </dl>
                    @if($otherStays->isNotEmpty())
                        <div class="mt-3 pt-3" style="border-top:1px solid var(--line);">
                            <div class="bk-small bk-muted mb-1">Other bookings</div>
                            @foreach($otherStays as $o)
                                @php $os = Booking::STATUS_STYLES[$o->status] ?? ['bg' => '#F3F4F6', 'fg' => '#4B5563']; @endphp
                                <a href="{{ route('admin.bookings.show', $o) }}" class="d-flex justify-content-between align-items-center gap-2 py-1 text-decoration-none text-reset">
                                    <span>{{ $o->check_in->format('d M Y') }} <span class="bk-muted bk-small">· {{ $o->room->name ?? 'room' }}</span></span>
                                    <span class="bk-pill" style="background:{{ $os['bg'] }};color:{{ $os['fg'] }};">{{ Booking::STATUSES[$o->status] ?? $o->status }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            </section>

            {{-- Timeline --}}
            <section class="bk-card">
                <div class="bk-h"><h2><i class="bi bi-clock-history"></i>Timeline</h2></div>
                <div class="bk-b">
                    @php
                        $events = collect([
                            [$booking->created_at, 'Booking made'],
                            [$booking->completed_at, 'Checked out'],
                            [$booking->cancelled_at, 'Cancelled'],
                            [$booking->no_show_at, 'Marked as no-show' . ($booking->noShowUser ? ' by ' . $booking->noShowUser->name : '')],
                            [$booking->thank_you_sent_at, 'Thank-you email sent'],
                            [$booking->review?->created_at, 'Review received'],
                            [$booking->updated_at->gt($booking->created_at->copy()->addMinute()) ? $booking->updated_at : null, 'Last updated'],
                        ])->merge($invoices->flatMap(fn ($i) => [
                            [$i->created_at, 'Invoice ' . $i->number . ' generated' . ($i->creator ? ' by ' . $i->creator->name : '')],
                            [$i->deleted_at, 'Invoice ' . $i->number . ' deleted' . ($i->deleter ? ' by ' . $i->deleter->name : '')],
                        ]))->filter(fn ($e) => $e[0])->sortByDesc(fn ($e) => $e[0]->timestamp);
                    @endphp
                    <ul class="bk-tl">
                        @foreach($events as [$when, $what])
                            <li><div class="fw-semibold">{{ $what }}</div><div class="bk-small bk-muted">{{ $when->format('d M Y, H:i') }}</div></li>
                        @endforeach
                    </ul>
                </div>
            </section>
        </div>
    </div>
</div>

@if($canInvoice)
    @include('admin.bookings._invoice-modal')
@endif

{{-- Email Confirmation Modal --}}
@canroute('admin.bookings.send-confirmation-email')
@include('admin.bookings._email-composer', $composers['confirmation'])
@endcanroute

@if($canNoShow && !in_array($booking->status, ['no_show', 'checked_out'], true))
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
                <p class="text-muted small mb-4">{{ $booking->guest_name }} has checked out of {{ $booking->room->name ?? 'their room' }}. Ask them to rate their stay:</p>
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
                <p class="mb-4" style="color:#ffffffb3;">Scan with your phone camera to rate your stay in the {{ $booking->room->name ?? 'room' }}</p>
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
<script>
document.addEventListener('DOMContentLoaded', function () {
    var reviewUrl = @json($booking->reviewUrl('link'));
    document.querySelectorAll('.js-copy-review').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var label = btn.querySelector('span');
            var done = function () { label.textContent = 'Link copied!'; setTimeout(function () { label.textContent = 'Copy review link'; }, 2000); };
            var manual = function () { appPopup({ title: 'Copy this link', input: 'text', inputValue: reviewUrl, confirmButtonText: 'Close' }); };
            if (navigator.clipboard) { navigator.clipboard.writeText(reviewUrl).then(done, manual); }
            else { manual(); }
        });
    });
    // Option buttons in the "stay complete" prompt open the next modal.
    document.querySelectorAll('#completeModal [data-next]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var current = bootstrap.Modal.getInstance(document.getElementById('completeModal'));
            var next = document.querySelector(btn.dataset.next);
            document.getElementById('completeModal').addEventListener('hidden.bs.modal', function () {
                bootstrap.Modal.getOrCreateInstance(next).show();
            }, { once: true });
            current.hide();
        });
    });
    @if(session('open_complete_modal'))
    bootstrap.Modal.getOrCreateInstance(document.getElementById('completeModal')).show();
    @endif
});
</script>
@endif

@if(session('open_email_modal'))
<script>
document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('emailConfirmationModal');
    if (el) new bootstrap.Modal(el).show();
});
</script>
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

@include('admin.bookings._email-composer-js')
<style>
    #bmViewFrame { height:70vh; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.bm-form').forEach(window.bmInitComposer);

    // Viewer for sent emails.
    var vm = document.getElementById('bmViewModal');
    document.querySelectorAll('[data-bm-view]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('bmViewTitle').textContent = btn.dataset.bmTitle;
            document.getElementById('bmViewMeta').textContent = btn.dataset.bmMeta;
            document.getElementById('bmViewFrame').src = btn.dataset.bmView;
            bootstrap.Modal.getOrCreateInstance(vm).show();
        });
    });
    if (location.hash === '#booking-emails') {
        var c = document.getElementById('booking-emails');
        if (c) { c.scrollIntoView({ block: 'center' }); c.style.transition = 'box-shadow .3s'; c.style.boxShadow = '0 0 0 3px #C9A22766'; setTimeout(function () { c.style.boxShadow = ''; }, 2200); }
    }
});
</script>

@endsection
