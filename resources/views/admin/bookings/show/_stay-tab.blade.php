{{-- Stay and guests tab: date tiles + check in / out per person (or all), every person's details, and the rooms and rates editor (pencil = inline). --}}
@include('admin.bookings._stay-card')

<section class="bk-card" id="guests">
    <div class="bk-h">
        <h2><i class="bi bi-people"></i>{{ $multi ? 'Guests' : 'Guest' }}</h2>
        @if($canPeople)<button type="button" class="bk-btn sm" data-bs-toggle="modal" data-bs-target="#addPersonModal"><i class="bi bi-person-plus"></i>Add person</button>@endif
    </div>
    <div class="bk-b">
        @include('admin.bookings._people-list')
        @if($otherStays->isNotEmpty())
            <div class="mt-3 pt-3" style="border-top:1px solid var(--line);">
                <div class="bk-small bk-muted mb-1">Other bookings by {{ $guest ? 'this guest' : 'the primary contact' }}</div>
                @foreach($otherStays as $o)
                    @php $os = \App\Models\Booking::STATUS_STYLES[$o->status] ?? ["bg" => "#F3F4F6", "fg" => "#4B5563"]; @endphp
                    <a href="{{ route('admin.bookings.show', $o) }}" class="d-flex justify-content-between align-items-center gap-2 py-1 text-decoration-none text-reset">
                        <span>{{ $o->check_in->format('d M Y') }} <span class="bk-muted bk-small">· {{ $o->room->name ?? 'room' }}</span></span>
                        <span class="bk-pill" style="background:{{ $os['bg'] }};color:{{ $os['fg'] }};">{{ \App\Models\Booking::STATUSES[$o->status] ?? $o->status }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</section>

<section class="bk-card">
    <div class="bk-h"><h2><i class="bi bi-door-open"></i>Rooms and rates</h2><span class="bk-small bk-muted">Pencil: change room, dates or rate right here</span></div>
    <div class="bk-b">
        <table class="bk-rows">
            @foreach($people as $person)
                @include('admin.bookings._stay-line', ['editable' => $canStayEdit])
            @endforeach
            <tr class="total"><td>Room total</td><td>{{ $money($booking->subtotal) }}</td></tr>
        </table>
    </div>
</section>
