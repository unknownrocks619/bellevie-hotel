{{-- Stay card: one block per person (own room and dates). The check-in / check-out tiles are date pickers that save as soon as a date is chosen. --}}
@php
    $multi = $people->count() > 1;
    $plural = fn ($n, $w) => $n . ' ' . \Illuminate\Support\Str::plural($w, (int) $n);
@endphp
<section class="bk-card" id="stay">
    <div class="bk-h">
        <h2><i class="bi bi-moon-stars"></i>Stay</h2>
        <span class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
        @if($multi && $canCheck && in_array($booking->status, ['confirmed', 'checked_in'], true))
            @if($progress['waiting'] > 0)
            <form method="POST" action="{{ route('admin.bookings.check-in-all', $booking) }}" class="m-0">@csrf @method('PATCH')<button class="bk-btn sm"><i class="bi bi-box-arrow-in-right"></i>Check in all ({{ $progress['waiting'] }})</button></form>
            @endif
            @if($progress['in'] > 0)
            <form method="POST" action="{{ route('admin.bookings.check-out-all', $booking) }}" class="m-0" data-confirm="Check out everyone in house ({{ $progress['in'] }}) and complete this stay{{ $progress['waiting'] > 0 ? ' (' . $progress['waiting'] . ' not arrived will be checked in and out too)' : '' }}?">@csrf @method('PATCH')<button class="bk-btn sm"><i class="bi bi-box-arrow-right"></i>Check out all ({{ $progress['in'] }})</button></form>
            @endif
        @endif
        <span class="bk-small bk-muted">{{ $plural($booking->adults, 'adult') }}@if($booking->children), {{ $plural($booking->children, 'child') }}@endif @if($multi) · {{ $plural($people->count(), 'person') }}@endif</span>
        </span>
    </div>
    <div class="bk-b">
        @foreach($people as $person)
            @php $pr = $person->room; @endphp
            <div class="bk-person {{ $multi ? 'multi' : '' }}" id="person-{{ $person->id }}">
                @if($multi)
                    <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                        <div class="fw-semibold">{{ $person->full_name }} @if($person->is_primary)<span class="bk-pill ms-1" style="background:#FBF6E6;color:var(--gold7);">Primary</span>@endif</div>
                        <span class="d-flex align-items-center gap-2">@include('admin.bookings._person-checkin')<span class="bk-small bk-muted">{{ $money($person->subtotal) }}</span></span>
                    </div>
                @endif
                <form method="POST" action="{{ route('admin.bookings.people.dates', [$booking, $person]) }}" data-date-form class="m-0">
                    @csrf @method('PATCH')
                    <div class="bk-dates">
                        @foreach(['check_in' => ['Check-in', $person->check_in, 'left'], 'check_out' => ['Check-out', $person->check_out, 'right']] as $field => [$label, $date, $align])
                            @if($field === 'check_out')
                                <div class="bk-nights"><b>{{ $person->nights }}</b><span class="bk-small bk-sub">{{ \Illuminate\Support\Str::plural('night', (int) $person->nights) }}</span><div class="bk-line"></div></div>
                            @endif
                            <div class="{{ $align === 'right' ? 'text-end' : '' }}">
                                @if($canDates)
                                    <button type="button" class="bk-tile {{ $align === 'right' ? 'text-end' : '' }}" data-date-tile="{{ $field }}" title="Click to change the {{ strtolower($label) }} date" aria-label="{{ $label }}: {{ $date->format('d M Y') }}. Click to change">
                                        <span class="k">{{ $label }} <i class="bi bi-calendar-event"></i></span><span class="v d-block">{{ $date->format('d M') }}</span><span class="bk-small bk-sub d-block">{{ $date->format('l, Y') }}</span>
                                    </button>
                                    <input type="text" class="bk-fp" name="{{ $field }}" value="{{ $date->toDateString() }}" data-original="{{ $date->toDateString() }}" tabindex="-1" aria-hidden="true" autocomplete="off">
                                @else
                                    <div class="k">{{ $label }}</div><div class="v">{{ $date->format('d M') }}</div><div class="bk-small bk-sub">{{ $date->format('l, Y') }}</div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </form>
                @if($canDates)<div class="bk-small bk-muted mt-1">Click a date to change it: it is saved straight away, the room must be free and the total is recalculated at {{ $money($person->price_per_night) }} a night. The super admin is told.</div>@endif
                @error('check_in')<div class="text-danger bk-small mt-1">{{ $message }}</div>@enderror
                <div class="bk-room">
                    @if($pr?->featured_image)<img src="{{ $pr->featured_image }}" alt="{{ $pr->name }}">@else<span class="ph"><i class="bi bi-door-closed"></i></span>@endif
                    <div style="min-width:0;flex:1;">
                        <div class="fw-semibold" style="font-size:.95rem;">{{ $pr->name ?? 'Room removed' }}</div>
                        @if($pr)<div class="bk-small bk-muted">{{ collect([$pr->room_number ? '#' . $pr->room_number : null, $pr->roomType->name ?? null, $pr->bed_type ? $pr->bed_type . ' bed' : null, $pr->view_type ? $pr->view_type . ' view' : null])->filter()->join(' · ') }}</div>@endif
                    </div>
                    <div class="d-flex flex-column gap-1 align-items-stretch">
                        @if($canStayEdit)<button type="button" class="bk-btn sm" data-stay-edit="{{ $person->id }}" title="Edit this stay in the Payment card" aria-label="Change room, dates or rate for {{ $person->full_name }}"><i class="bi bi-pencil"></i>Change room</button>@endif
                        @if($pr && $me->canRoute('admin.rooms.show'))<a href="{{ route('admin.rooms.show', $pr) }}" class="bk-btn sm">View room</a>@endif
                    </div>
                </div>
            </div>
        @endforeach
        @error('room_id')<div class="text-danger bk-small mt-1">{{ $message }}</div>@enderror
        @if($booking->special_requests)<div class="bk-note"><span class="k"><i class="bi bi-chat-left-text me-1"></i>Special requests</span>{{ $booking->special_requests }}</div>@endif
        @if($booking->internal_notes)<div class="bk-note staff"><span class="k"><i class="bi bi-lock me-1"></i>Staff notes (guest can't see these)</span>{{ $booking->internal_notes }}</div>@endif
    </div>
</section>
