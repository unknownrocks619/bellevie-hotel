{{-- The one next-step button (also offered inside the needs-attention banner). Needs $primary and $btnClass. --}}
@if($primary)
    @if($primary[0] === 'status')
        <form action="{{ route('admin.bookings.status', $booking) }}" method="POST" class="m-0" @if($primary[4]) data-confirm="{{ $primary[4] }}" @endif>@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $primary[1] }}">
            <button class="bk-btn {{ $btnClass }}"><i class="bi {{ $primary[3] }}"></i>{{ $primary[2] }}</button></form>
    @elseif($primary[0] === 'bulk-in')
        <form action="{{ route('admin.bookings.check-in-all', $booking) }}" method="POST" class="m-0">@csrf @method('PATCH')<button class="bk-btn {{ $btnClass }}"><i class="bi {{ $primary[3] }}"></i>{{ $primary[2] }}</button></form>
    @elseif($primary[0] === 'bulk-out')
        <form action="{{ route('admin.bookings.check-out-all', $booking) }}" method="POST" class="m-0" data-confirm="{{ $primary[4] }}">@csrf @method('PATCH')<button class="bk-btn {{ $btnClass }}"><i class="bi {{ $primary[3] }}"></i>{{ $primary[2] }}</button></form>
    @else
        <button type="button" class="bk-btn {{ $btnClass }}" data-bs-toggle="modal" data-bs-target="#invoiceModal"><i class="bi {{ $primary[3] }}"></i>{{ $primary[2] }}</button>
    @endif
@endif
