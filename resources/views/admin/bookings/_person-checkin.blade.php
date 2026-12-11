{{-- Where one person is in the stay (not arrived / in house / checked out) and their own Check in / Check out button. --}}
@php
    $state = $person->stayState();
    $pills = [
        'waiting' => ['#F3F4F6', '#4B5563', 'bi-hourglass-split', 'Not arrived'],
        'in'      => ['#ECFDF3', '#15803D', 'bi-door-open', 'In house'],
        'out'     => ['#F3F4F6', '#374151', 'bi-box-arrow-right', 'Checked out'],
    ];
    [$pbg, $pfg, $pic, $plabel] = $pills[$state];
    $goingOn = in_array($booking->status, ['confirmed', 'checked_in'], true);
    $lastIn = $state === 'in' && $people->where('checked_out_at', null)->count() === 1;
@endphp
<span class="d-inline-flex align-items-center gap-2 flex-wrap">
    <span class="bk-pill" style="background:{{ $pbg }};color:{{ $pfg }};" title="@if($person->checked_in_at)In {{ $person->checked_in_at->format('d M, H:i') }}{{ $person->checkedInBy ? ' by ' . $person->checkedInBy->name : '' }}@endif @if($person->checked_out_at)· Out {{ $person->checked_out_at->format('d M, H:i') }}{{ $person->checkedOutBy ? ' by ' . $person->checkedOutBy->name : '' }}@endif"><i class="bi {{ $pic }}"></i>{{ $plabel }}</span>
    @if($canCheck && $goingOn && $state === 'waiting')
        <form method="POST" action="{{ route('admin.bookings.people.check-in', [$booking, $person]) }}" class="m-0">@csrf @method('PATCH')
            <button class="bk-btn sm"><i class="bi bi-box-arrow-in-right"></i>Check in</button></form>
    @elseif($canCheck && $goingOn && $state === 'in')
        <form method="POST" action="{{ route('admin.bookings.people.check-out', [$booking, $person]) }}" class="m-0" data-confirm="{{ $lastIn ? 'Check out ' . $person->full_name . '? They are the last one in house, so this completes the stay.' : 'Check out ' . $person->full_name . '?' }}">@csrf @method('PATCH')
            <button class="bk-btn sm"><i class="bi bi-box-arrow-right"></i>Check out</button></form>
    @endif
</span>
