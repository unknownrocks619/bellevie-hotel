{{-- EMPTY / BLOCK pill of a room with no guest; EMPTY opens a one-item menu to check someone in. Needs $room, $canCreate, $isToday. --}}
@php
    $kk = \App\Models\Sheet\Status::key('room', $room->isBlocked() ? 'block' : 'empty');
    $in = \App\Models\Sheet\Status::key('room', 'checkin');
    $menu = ['kind' => 'room', 'title' => 'Room ' . $room->number, 'stay' => 0, 'foot' => 'The room has no guest. Block or unblock rooms under Buildings & rooms.', 'items' => [
        ['id' => 0, 'name' => 'Check in a guest', 'color' => $in->color, 'hint' => 'Open the check-in form for this room', 'state' => ($canCreate && $isToday) ? 'ok' : 'off', 'why' => $isToday ? 'You cannot check guests in' : 'Only for today', 'confirm' => '', 'act' => 'newstay', 'room' => $room->id],
    ]];
@endphp
@if(!$room->isBlocked() && $canCreate && $isToday)
    <button type="button" class="rs rs-btn" style="{{ $kk->style() }}" data-st-menu="{{ json_encode($menu) }}">{{ $kk->name }}<i class="bi bi-chevron-down"></i></button>
@else
    <span class="rs" style="{{ $kk->style() }}">{{ $kk->name }}</span>
@endif
