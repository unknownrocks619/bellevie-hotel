{{-- Breadcrumb, hero (title, status, labelled facts), actions (email icon, More menu, one primary button) and the display-only progress strip. --}}
@php
    $others = $people->count() - 1;
    $title = $others > 0 ? $name . ' and ' . $others . ' ' . ($others === 1 ? 'other' : 'others') : $name;
    $spanNights = (int) $booking->check_in->diffInDays($booking->check_out);
    $ci = $booking->check_in; $co = $booking->check_out;
    $stayText = $ci->isSameMonth($co) && $ci->year === $co->year ? $ci->format('j') . ' – ' . $co->format('j M Y')
        : ($ci->year === $co->year ? $ci->format('j M') . ' – ' . $co->format('j M Y') : $ci->format('j M Y') . ' – ' . $co->format('j M Y'));
    $roomCount = $people->pluck('room_id')->unique()->count();
    $billedTo = $company ? $company->name : $name;
    $primaryPerson = $people->firstWhere('is_primary', true) ?? $people->first();

    // The one primary button: whatever the next step is today (all use the existing handlers and confirmations).
    $primary = null;
    if (in_array($booking->status, ['pending', 'confirmed', 'checked_in'], true) && $canStatus) {
        if ($booking->status === 'pending') {
            $primary = ['status', 'confirmed', 'Confirm booking', 'bi-check2-circle', $ask('confirmed')];
        } elseif ($booking->status === 'confirmed') {
            $primary = $multi
                ? ($canCheck ? ['bulk-in', null, 'Check in all (' . max(1, $progress['waiting']) . ')', 'bi-box-arrow-in-right', null] : null)
                : ['status', 'checked_in', 'Check in', 'bi-box-arrow-in-right', null];
        } else {
            $primary = $multi
                ? ($canCheck ? ['bulk-out', null, 'Check out all (' . $progress['in'] . ')', 'bi-box-arrow-right',
                    'Check out everyone in house (' . $progress['in'] . ') and complete this stay' . ($progress['waiting'] > 0 ? ' (' . $progress['waiting'] . ' not arrived will be checked in and out too)' : '') . '?'] : null)
                : ['status', 'checked_out', 'Check out', 'bi-box-arrow-right', $ask('checked_out')];
        }
    } elseif ($booking->status === 'checked_out' && $canInvoice) {
        $primary = ['invoice', null, 'Generate invoice', 'bi-receipt', null];
    }
    $statusChoices = [
        ['pending', 'Pending', 'bi-hourglass-split', 'Waiting to be confirmed'],
        ['confirmed', 'Confirmed', 'bi-check2-circle', 'The booking is secured'],
        ['checked_in', 'Checked in', 'bi-box-arrow-in-right', 'The guest is in the hotel'],
        ['checked_out', 'Checked out', 'bi-box-arrow-right', 'Stay finished, ready to invoice'],
    ];
    if ($canNoShow) $statusChoices[] = ['no_show', 'No-show', 'bi-person-x', 'The guest never arrived'];
    if ($canCancel) $statusChoices[] = ['cancelled', 'Cancelled', 'bi-x-circle', 'The booking was called off'];
    $prevKey = ($at !== false && $at > 0) ? array_keys($steps)[$at - 1] : null;
    $canMoveBack = $canStatus && $prevKey;
    $canReopen = $canStatus && $closedOff;
    $showCancel = $canCancel && !in_array($booking->status, ['cancelled', 'checked_out'], true);
    $showNoShow = $canNoShow && $booking->status !== 'no_show';
    $showDelete = !$locked && $me->canRoute('admin.bookings.destroy');
    $hasMore = ($booking->guest_phone && $seeContacts) || $showDelete;

    // Progress strip: Confirmed / Checked in / Checked out change the status when clicked; Invoiced and Paid follow the invoice and the payments
    $stepsDone = [
        'confirmed' => in_array($booking->status, ['confirmed', 'checked_in', 'checked_out'], true),
        'in'        => in_array($booking->status, ['checked_in', 'checked_out'], true) && $progress['waiting'] === 0,
        'out'       => $booking->status === 'checked_out',
        'invoiced'  => $locked,
        'paid'      => $booking->payment_status === 'paid',
    ];
    $inNow = $progress['in'] + $progress['out'];
    $strip = [
        ['confirmed', 'Confirmed', $booking->status === 'pending' ? 'Waiting' : '', $stepsDone['confirmed']],
        ['in', 'Checked in', $multi && $inNow > 0 ? $inNow . ' of ' . $progress['total'] : '', $stepsDone['in']],
        ['out', 'Checked out', $multi && $progress['out'] > 0 ? $progress['out'] . ' of ' . $progress['total'] : '', $stepsDone['out']],
        ['invoiced', 'Invoiced', $locked ? ($lockInv->number ?? $lockInv->normalisee_number ?? '') : '', $stepsDone['invoiced']],
        ['paid', 'Paid', $booking->payment_status === 'partial' ? 'Part paid' : '', $stepsDone['paid']],
    ];
    $curIdx = collect($strip)->search(fn ($s) => !$s[3]);   // the first step that isn't done yet
@endphp
<div class="bk-crumb"><a href="{{ route('admin.bookings.open') }}">Bookings</a> <i class="bi bi-chevron-right" style="font-size:.6rem;"></i> {{ $booking->booking_reference }}</div>

<div class="bk-hero">
    <div class="bk-hero-top">
        <div style="min-width:0;">
            <div class="d-flex align-items-center gap-3 flex-wrap">
                <h1 class="bk-title">{{ $title }}</h1>
                <span class="bk-pill" style="background:{{ $st['bg'] }};color:{{ $st['fg'] }};"@if($locked) title="Locked by an invoice: delete the invoice to change the status" @endif><i class="d"></i>{{ \App\Models\Booking::STATUSES[$booking->status] ?? ucfirst($booking->status) }}@if($locked) <i class="bi bi-lock-fill" style="font-size:.65rem;"></i>@endif</span>
            </div>
        </div>
        <div class="bk-actions">
            <a href="{{ route('admin.bookings.open') }}" class="bk-btn" title="Back to the bookings list"><i class="bi bi-arrow-left"></i>Back</a>
            @if($canEmail)
                <button type="button" class="bk-btn icon" data-bs-toggle="modal" data-bs-target="#emailConfirmationModal" title="Email the guest" aria-label="Email the guest"><i class="bi bi-envelope"></i></button>
            @elseif($booking->guest_email && $seeContacts)
                <a href="mailto:{{ $booking->guest_email }}" class="bk-btn icon" title="Email {{ $booking->guest_email }}" aria-label="Email the guest"><i class="bi bi-envelope"></i></a>
            @endif
            @if($hasMore)
            <div class="dropdown">
                <button type="button" class="bk-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More actions"><i class="bi bi-three-dots"></i>More</button>
                <ul class="dropdown-menu dropdown-menu-end" style="border-radius:10px;font-size:.85rem;min-width:230px;">
                    @if($booking->guest_phone && $seeContacts)<li><a class="dropdown-item" href="tel:{{ $booking->guest_phone }}"><i class="bi bi-telephone me-2"></i>Call {{ $booking->guest_phone }}</a></li>@endif
                    @if(strlen($wa) >= 8)<li><a class="dropdown-item" href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener"><i class="bi bi-whatsapp me-2"></i>WhatsApp</a></li>@endif
                    @if($showDelete)
                        @if($booking->guest_phone && $seeContacts)<li><hr class="dropdown-divider"></li>@endif
                        <li><form action="{{ route('admin.bookings.destroy', $booking) }}" method="POST" data-confirm="Permanently delete booking {{ $booking->booking_reference }}? This cannot be undone.">@csrf @method('DELETE')
                            <button class="dropdown-item text-danger"><i class="bi bi-trash me-2"></i>Delete booking</button></form></li>
                    @endif
                </ul>
            </div>
            @endif
            @if($primary && $primary[0] === 'invoice')
                @include('admin.bookings.show._primary-btn', ['btnClass' => ''])
            @endif
            @if($canStatus)
            <div class="dropdown">
                <button type="button" class="bk-btn main" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-arrow-left-right"></i>Change status<i class="bi bi-chevron-down" style="font-size:.7rem;"></i></button>
                    <div class="dropdown-menu dropdown-menu-end bk-st-menu">
                        <div class="bk-st-h">Booking status</div>
                        @foreach($statusChoices as $i => [$key, $label, $icon, $hint])
                            @php $isNow = $booking->status === $key; $sc = \App\Models\Booking::STATUS_STYLES[$key]; @endphp
                            @if($key === 'no_show' || ($key === 'cancelled' && !collect($statusChoices)->contains(fn ($c) => $c[0] === 'no_show')))<div class="bk-st-sep">If it fell through</div>@endif
                            @if($isNow)
                                <div class="bk-st-opt is-now"><span class="ic" style="background:{{ $sc['bg'] }};color:{{ $sc['fg'] }};"><i class="bi {{ $icon }}"></i></span><span class="tx"><b>{{ $label }}</b><small>{{ $hint }}</small></span><i class="bi bi-check-lg ok"></i></div>
                            @elseif($key === 'no_show')
                                <button type="button" class="bk-st-opt" data-bs-toggle="modal" data-bs-target="#noShowModal"><span class="ic" style="background:{{ $sc['bg'] }};color:{{ $sc['fg'] }};"><i class="bi {{ $icon }}"></i></span><span class="tx"><b>{{ $label }}</b><small>{{ $hint }}</small></span></button>
                            @else
                                <form action="{{ route('admin.bookings.status', $booking) }}" method="POST" class="m-0" @if($ask($key)) data-confirm="{{ $ask($key) }}" @endif>@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $key }}">
                                    <button class="bk-st-opt"><span class="ic" style="background:{{ $sc['bg'] }};color:{{ $sc['fg'] }};"><i class="bi {{ $icon }}"></i></span><span class="tx"><b>{{ $label }}</b><small>{{ $hint }}</small></span></button></form>
                            @endif
                        @endforeach
                        <div class="bk-st-f"><i class="bi bi-info-circle"></i><span>Invoiced and Paid follow by themselves: when an invoice is issued and when payments are recorded.@if($multi) Checking in or out here moves everyone; for one guest use their own button on the Stay card.@endif</span></div>
                    </div>
            </div>
            @endif
        </div>
    </div>
</div>

<div class="bk-sum">
    <div class="bk-metas">
        <div class="bk-mb stay"><div class="k"><i class="bi bi-calendar3"></i>Stay</div><div class="v">{{ $stayText }}</div><div class="s">{{ $spanNights }} {{ \Illuminate\Support\Str::plural('night', $spanNights) }}</div></div>
        <div class="bk-mb"><div class="k"><i class="bi bi-door-open"></i>Rooms</div><div class="v">{{ $roomCount }} {{ \Illuminate\Support\Str::plural('room', $roomCount) }} · {{ $guests }} {{ \Illuminate\Support\Str::plural('guest', $guests) }}</div><div class="s">{{ $booking->roomsLabel(false) }}</div></div>
        <div class="bk-mb"><div class="k"><i class="bi bi-person-vcard"></i>Billed to</div><div class="v">{{ $billedTo }}</div><div class="s">{{ $company ? $company->typeLabel() : 'Guest, no company' }}</div></div>
        <div class="bk-mb"><div class="k"><i class="bi bi-clock-history"></i>Booked</div><div class="v">{{ $booking->created_at->format('j M Y') }}</div><div class="s">{{ $booking->source === 'admin' ? 'Front desk' : 'Website' }} · {{ $booking->created_at->format('H:i') }}</div></div>
    </div>

@if($canStatus)<form id="bkStripForm" method="POST" action="{{ route('admin.bookings.status', $booking) }}" class="m-0">@csrf @method('PATCH')</form>@endif
<div class="bk-prog {{ $closedOff ? 'closed' : '' }}" role="group" aria-label="Progress: {{ collect($strip)->map(fn ($s) => $s[1] . ($s[3] ? ' done' : ''))->join(', ') }}" @if($canStatus) title="Click Confirmed, Checked in or Checked out to change the status" @endif>
    @foreach($strip as $i => [$key, $label, $note, $done])
        @php
            $target = ['confirmed' => 'confirmed', 'in' => 'checked_in', 'out' => 'checked_out'][$key] ?? null;   // Invoiced / Paid are not statuses
            $isNow = $target && $booking->status === $target;
            $cls = $done ? 'done' : ($i === $curIdx && !$closedOff ? 'cur' : '');
            $tip = $note !== '' ? $label . ' · ' . $note . '. ' : '';
            $body = '<div class="dot">' . ($done ? '<i class="bi bi-check-lg"></i>' : '') . '</div><div class="l">' . e($label) . '</div>' . ($note !== '' ? '<div class="n">' . e($note) . '</div>' : '');
        @endphp
        @if($i > 0)<span class="bk-ln {{ $strip[$i - 1][3] || ($i - 1 === $curIdx && $done) ? 'on' : '' }}"></span>@endif
        @if(!$target)
            <div class="bk-ps {{ $cls }} is-off" title="{{ $tip }}{{ $key === 'invoiced' ? 'Follows by itself when an invoice is issued' : 'Follows by itself as payments are recorded' }}">{!! $body !!}</div>
        @elseif($isNow)
            <div class="bk-ps {{ $cls }}" title="{{ $tip }}Current status">{!! $body !!}</div>
        @elseif($canStatus)
            <button type="submit" name="status" value="{{ $target }}" form="bkStripForm" class="bk-ps {{ $cls }} is-click" title="{{ $tip }}Change the status to {{ $label }}{{ $multi && $target !== 'confirmed' ? ' (moves everyone)' : '' }}" @if($ask($target)) data-confirm="{{ $ask($target) }}" @endif>{!! $body !!}</button>
        @else
            <div class="bk-ps {{ $cls }} is-off" title="{{ $tip }}{{ $locked ? 'Locked by an invoice: delete the invoice to change the status' : 'You do not have permission to change the status' }}">{!! $body !!}</div>
        @endif
    @endforeach
</div>
</div>

@if($attention)
    <div class="bk-attn {{ $attention[0] }}" role="alert">
        <div class="ic"><i class="bi {{ $attention[1] }}"></i></div>
        <div class="t"><div class="h">{{ $attention[2] }}</div><div class="d">{{ $attention[3] }}</div></div>
        <div class="a">
            @include('admin.bookings.show._primary-btn', ['btnClass' => 'main'])
            @if($attention[4] && $showNoShow)<button type="button" class="bk-btn" data-bs-toggle="modal" data-bs-target="#noShowModal"><i class="bi bi-person-x"></i>Mark as no-show</button>@endif
        </div>
    </div>
@endif
