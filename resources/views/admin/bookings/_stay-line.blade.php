{{-- One room line on the Payment card. The pencil turns the line into inputs right where it is (room, check-in, check-out, rate);
     Save posts to bookings.people.stay (JSON), Cancel / Esc puts it back. Needs $person, $multi; $editable (default $canStayEdit) = show the pencil / editor. --}}
@php
    $nightsTxt = $person->nights . ' ' . \Illuminate\Support\Str::plural('night', (int) $person->nights);
    $canR = $canRoom; $canD = $canDates; $canP = $canPrice; $editable = $editable ?? $canStayEdit;
@endphp
<tr data-stay-view="{{ $person->id }}">
    <td>
        @if($multi){{ $person->full_name }} <span class="bk-muted bk-small">· {{ $person->roomLabel() }}, {{ $person->check_in->format('d M') }} – {{ $person->check_out->format('d M') }}, {{ $nightsTxt }} × {{ $money($person->price_per_night) }}</span>
        @else{{ $nightsTxt }} × {{ $money($person->price_per_night) }}
        @endif
        @if($editable)<button type="button" class="bk-pencil" data-stay-edit="{{ $person->id }}" title="Edit this stay" aria-label="Edit {{ $person->full_name }}'s stay: room, dates and rate"><i class="bi bi-pencil"></i></button>@endif
    </td>
    <td>{{ $money($multi ? $person->subtotal : $booking->subtotal) }}</td>
</tr>
@if($editable)
<tr data-stay-form="{{ $person->id }}" data-url="{{ route('admin.bookings.people.stay', [$booking, $person]) }}" data-price-gate="{{ $canP ? 1 : 0 }}" hidden>
    <td colspan="2" class="bk-stay-edit">
        <div class="bk-small fw-semibold mb-2">{{ $person->full_name }}</div>
        <div class="row g-2 align-items-end">
            <div class="col-md-5">
                <label class="form-label bk-small bk-muted mb-1">Room</label>
                <select data-f="room_id" class="form-select form-select-sm" @disabled(!$canR)>
                    @unless($rooms->contains('id', (int) $person->room_id))<option value="{{ $person->room_id }}" data-price="{{ $person->price_per_night }}" selected>{{ $person->roomLabel() }}</option>@endunless
                    @foreach($rooms as $r)<option value="{{ $r->id }}" data-price="{{ $r->price_per_night }}" @selected($r->id === (int) $person->room_id)>{{ $r->name }}{{ $rooms->where('name', $r->name)->count() > 1 && $r->room_number ? ' (' . $r->room_number . ')' : '' }} — {{ $money($r->price_per_night) }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label bk-small bk-muted mb-1">Check-in</label>
                <input data-f="check_in" data-fp class="form-control form-control-sm" value="{{ $person->check_in->toDateString() }}" autocomplete="off" @readonly(!$canD)>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label bk-small bk-muted mb-1">Check-out</label>
                <input data-f="check_out" data-fp class="form-control form-control-sm" value="{{ $person->check_out->toDateString() }}" autocomplete="off" @readonly(!$canD)>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label bk-small bk-muted mb-1">Rate / night</label>
                <input data-f="price_per_night" type="number" step="0.01" min="0" class="form-control form-control-sm" value="{{ $person->price_per_night }}" @readonly(!$canP)>
            </div>
        </div>
        <div class="d-flex justify-content-between align-items-center mt-2 gap-2 flex-wrap">
            <div class="bk-small"><span data-live-nights>{{ $nightsTxt }}</span> × <span data-live-rate>{{ $money($person->price_per_night) }}</span> = <b data-live-amount>{{ $money($person->subtotal) }}</b>
                <span class="bk-muted"> · the room must be free; the super admin is told.</span></div>
            <div class="d-flex gap-1">
                <button type="button" class="bk-btn sm icon gold" data-stay-save title="Save (Enter)" aria-label="Save"><i class="bi bi-check-lg"></i></button>
                <button type="button" class="bk-btn sm icon" data-stay-cancel title="Cancel (Esc)" aria-label="Cancel"><i class="bi bi-x-lg"></i></button>
            </div>
        </div>
        <div class="text-danger bk-small mt-1" data-stay-errors role="alert"></div>
    </td>
</tr>
@endif
