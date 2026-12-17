{{-- A slice of one room's cards in the Mockup drawer. Needs: $r (room detail row), $now, $offset, $limit. When more are left it ends with a button
     that fetches the next slice (data-mk-more), so no call carries the whole list. --}}
@php
    use App\Services\Sheet\DoorCardCheck;
    use App\Services\Sheet\DoorCards;
    $nowSql = $now->format('Y-m-d H:i:s');
    $soonSql = $now->copy()->addHours(DoorCardCheck::SOON_HOURS)->format('Y-m-d H:i:s');
    $tone = fn ($t) => $t === 'grey' ? 'mk-pill-grey' : $t;
    $shared = DoorCards::sharedIssuers();   // BTLock logins several people use: the card says so, as in the Live cards table
    $all = $r['all_cards'];
    $slice = $all->slice($offset, $limit);
    $left = max(0, $all->count() - $offset - $slice->count());
@endphp
@foreach($slice as $c)
    @php
        [$cl, $ct] = match (true) {
            $c->disabled_at !== null => ['Disabled', 'red'],
            $c->end_at !== null && $c->end_at <= $nowSql => ['Ended', 'grey'],
            $c->begin_at !== null && $c->begin_at > $nowSql => ['Not started yet', 'blue'],
            default => ['Live', 'green'],
        };
    @endphp
    <div class="mk-d-card">
        <div class="d-flex align-items-center gap-2 flex-wrap"><span class="mk-d-no">{{ $c->card_no }}</span><span class="cs-pill {{ $tone($ct) }}">{{ $cl }}</span>
            @if($cl === 'Live' && $c->end_at <= $soonSql)<span class="cs-pill amber"><i class="bi bi-hourglass-split"></i>ends in {{ DoorCardCheck::span($c->endsAt(), $now) }}</span>@endif
            @if($c->issuer_id && in_array(mb_strtolower($c->issuer_id), $shared, true))<span class="cs-pill blue"><i class="bi bi-people"></i>Shared login</span>@endif</div>
        @if($c->card_type)<div class="mk-d-row"><span>Type</span><b>{{ $c->card_type }}</b></div>@endif
        <div class="mk-d-row"><span>Valid</span><b>{{ DoorCardCheck::fmt($c->beginsAt()) }} → {{ DoorCardCheck::fmt($c->endsAt()) }}</b></div>
        <div class="mk-d-row"><span>Issued</span><b>{{ $c->issuedAt() ? DoorCardCheck::fmt($c->issuedAt()) : 'time not recorded' }}</b></div>
        <div class="mk-d-row"><span>Issued by</span><b>{{ $c->issuer_id ?: 'unknown' }}</b>@unless($c->issuer_id) <span class="cs-small cs-muted">(BTLock stored no operator name with this card)</span>@endunless</div>
        @if($c->disabled_at)<div class="mk-d-row"><span>Disabled</span><b>{{ DoorCardCheck::fmt(\Illuminate\Support\Carbon::parse($c->disabled_at, DoorCards::timezone())) }}{{ $c->disabler_id ? ' by ' . $c->disabler_id : '' }}</b></div>@endif
    </div>
@endforeach
@if($left > 0)
    <div class="mk-more"><button type="button" class="cs-btn sm" data-mk-more="{{ route($roomRoute ?? 'admin.sheet.door-cards.mockup.room', ['room' => $r['room']->id, 'part' => 'cards', 'offset' => $offset + $limit]) }}"><i class="bi bi-chevron-down"></i>Show {{ min($left, $limit) }} more ({{ $left }} older)</button></div>
@endif
