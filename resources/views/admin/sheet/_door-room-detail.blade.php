{{-- The detail drawer of one room on the Door cards Mockup (super admin): sheet, door, cards, result and the card history. Read only.
     Fetched when the room is clicked (DoorCardController@mockupRoom). Cards and history come a few at a time: see _door-room-cards / _door-room-history.
     Needs: $r (the room's row of DoorCardCheck::mockupRoom()), $now, $started, $canSettings. --}}
@php
    use App\Http\Controllers\Admin\Sheet\DoorCardController;
    use App\Services\Sheet\DoorCardCheck;
    $verdicts = DoorCardCheck::VERDICTS;
    $stateChip = ['in_house' => ['green', 'In house'], 'arriving' => ['blue', 'Arriving'], 'left' => ['grey', 'Checked out'], 'empty' => ['grey', 'Empty']];
    $v = $verdicts[$r['verdict']];
    [$sTone, $sLabel] = $stateChip[$r['state']];
    $tone = fn ($t) => $t === 'grey' ? 'mk-pill-grey' : $t;
    $started = $started ?? true;
@endphp
<div class="mk-d-head">
    <div>
        <div class="cs-small cs-muted">{{ $r['room']->building?->name }}</div>
        <div class="mk-d-room">Room {{ $r['room']->number }}</div>
    </div>
    <span class="cs-pill {{ $tone($v['tone']) }}">{{ $v['label'] }}</span>
    <button type="button" class="mk-d-x" data-mk-close aria-label="Close"><i class="bi bi-x-lg"></i></button>
</div>

<section class="mk-d-sec">
    <h4><i class="bi bi-journal-text"></i>What the Daily Sheet says</h4>
    <span class="cs-pill {{ $tone($sTone) }}">{{ $sLabel }}</span>
    @if($r['inmates']->count() > 1)
        @foreach($r['inmates'] as $s)<div class="mt-2"><div class="fw-semibold">{{ $s->displayName() }}</div><div class="cs-small cs-muted">{{ $s->arrival_date?->format('D d/m') }} → {{ $s->planned_departure?->format('D d/m') ?: 'no planned departure' }}</div></div>@endforeach
    @elseif($r['stay'])
        @php $s = $r['stay']; @endphp
        <div class="fw-semibold mt-2">{{ $s->displayName() }}@if($s->company) <span class="cs-muted fw-normal">· {{ $s->company->name }}</span>@endif</div>
        <div class="cs-small cs-muted">{{ $s->arrival_date?->format('D d/m') }} → {{ $s->status === 'checked_out' ? ($s->checked_out_on?->format('D d/m') . ' (left)') : ($s->planned_departure?->format('D d/m') ?: 'no planned departure') }}@if($s->pax) · {{ $s->pax }} {{ $s->pax === 1 ? 'guest' : 'guests' }}@endif</div>
    @else
        <div class="cs-muted mt-2">Nobody in this room or arriving.</div>
    @endif
</section>

<section class="mk-d-sec">
    <h4><i class="bi bi-door-closed"></i>BTLock door</h4>
    @forelse($r['doors'] as $d)
        <div class="mk-d-door">
            <div><span class="fw-semibold">door {{ $d->label() }}</span> <span class="cs-small cs-muted">id {{ $d->door_id }}</span></div>
            @if($d->isConfirmed())
                <span class="cs-pill green"><i class="bi bi-check-circle"></i>{{ $d->mapped_by === 'manual' ? 'matched by hand' : 'confirmed' }}</span>
            @else
                <span class="cs-pill amber"><i class="bi bi-question-circle"></i>suggested by name, not confirmed</span>
            @endif
        </div>
    @empty
        @if(!$started)
            <div class="cs-muted"><i class="bi bi-pause-circle"></i> Integration is not started, so no BTLock door is known yet.</div>
        @else
            <div class="cs-muted"><i class="bi bi-door-closed"></i> No BTLock door is matched to this room.@if($canSettings) <a href="{{ route('admin.sheet.door-cards.index', ['tab' => 'setup']) }}#doors">Match it in Set up</a>.@endif</div>
        @endif
    @endforelse
    @if($r['suggested'])<div class="cs-small cs-muted mt-1">This is only a suggestion until a person confirms it in Set up. Check that this really is the door of room {{ $r['room']->number }}.</div>@endif
</section>

<section class="mk-d-sec">
    <h4><i class="bi bi-credit-card-2-front"></i>Cards ({{ $r['cards']->count() }} live{{ $r['all_cards']->count() > $r['cards']->count() ? ', ' . $r['all_cards']->count() . ' in all' : '' }})</h4>
    @if($r['all_cards']->isEmpty())
        <div class="cs-muted">{{ !$started ? 'Not started: no card data is accepted yet.' : ($r['doors']->isEmpty() ? 'No door, so no cards can be shown.' : 'BTLock has reported no card for this door.') }}</div>
    @else
        @include('admin.sheet._door-room-cards', ['offset' => 0, 'limit' => DoorCardController::ROOM_CARDS_PAGE])
    @endif
</section>

<section class="mk-d-sec">
    <h4><i class="bi bi-clipboard2-check"></i>Result</h4>
    <span class="cs-pill {{ $tone($v['tone']) }}">{{ $v['label'] }}</span>
    @foreach($r['findings'] as $f)<div class="mk-why"><strong>{{ $f['title'] }}.</strong> {{ $f['detail'] }}</div>@endforeach
    @if($r['findings']->isEmpty())
        @php
            $why = ['ok' => 'The guest has a card that lasts to their planned departure.', 'ready' => 'A card is already made for the guest who arrives.',
                'waiting' => $r['state'] === 'arriving' ? 'No card yet for the guest who arrives.' : 'No live card yet.', 'no_door' => 'Match a BTLock door to this room to compare its cards.',
                'pending' => 'Integration has not been started, so nothing is compared yet.'][$r['verdict']] ?? null;
        @endphp
        @if($why)<div class="mk-why">{{ $why }}</div>@endif
    @endif
</section>

<section class="mk-d-sec">
    <h4><i class="bi bi-clock-history"></i>Card history <span class="cs-small cs-muted fw-normal">({{ $r['timeline']->count() }})</span></h4>
    @if($r['timeline']->isEmpty())
        <div class="cs-muted">Nothing recorded yet. History starts when the reader starts: BTLock keeps no log of its own.</div>
    @else
        @include('admin.sheet._door-room-history', ['offset' => 0, 'limit' => DoorCardController::ROOM_HISTORY_PAGE])
    @endif
</section>
