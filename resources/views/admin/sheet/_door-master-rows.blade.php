{{-- Rows of the Master cards tab, one page at a time (DoorCardController@master). Needs: $cards (DoorCard page), $doorNames (door_id => name), $roomDoorIds, $modes, $nowSql. --}}
@php use App\Services\Sheet\DoorCardCheck; @endphp
@foreach($cards as $c)
    @php
        $reasons = $c->masterReasons($roomDoorIds, $modes);
        $own = $c->door_id !== null && $c->door_id !== '';
        $disabled = $c->disabled_at !== null;
        $ended = !$disabled && $c->end_at !== null && $c->end_at <= $nowSql;
        $open = !$disabled && $c->end_at === null;
    @endphp
    <tr data-card="{{ $c->card_no }}">
        <td class="num fw-semibold">{{ $c->card_no }}<div class="cs-small cs-muted">{{ $c->card_type !== null && $c->card_type !== '' ? 'type ' . $c->card_type : 'no type' }}</div></td>
        <td>@forelse($reasons as $why)<span class="cs-pill blue">{{ $why }}</span> @empty<span class="cs-muted">—</span>@endforelse</td>
        <td style="white-space:nowrap">
            @if($own)<div>{{ $doorNames[$c->door_id] ?? $c->door_id }}</div>@else<div class="cs-muted">none</div>@endif
            @if((int) $c->door_count >= 2)<div class="cs-small cs-sub">{{ (int) $c->door_count }} doors in all</div>@endif
            @if($c->inner_doors || $c->common_doors)<div class="cs-small cs-muted" title="BTLock's own lists of the other doors this card opens">also: {{ trim(($c->inner_doors ?: '') . ' ' . ($c->common_doors ?: '')) }}</div>@endif
        </td>
        <td class="num">{{ DoorCardCheck::fmt($c->beginsAt()) }}<span class="cs-muted"> → </span>{{ $c->end_at ? DoorCardCheck::fmt($c->endsAt()) : 'no end time' }}</td>
        <td>
            @if($disabled)<span class="cs-pill red">Disabled</span>
            @elseif($ended)<span class="cs-pill">Ended</span>
            @elseif($open)<span class="cs-pill amber" title="BTLock gives this card no end time">Live · no end time</span>
            @else<span class="cs-pill green">Live</span>@endif
        </td>
        <td>{{ $c->issuer_id ?: '—' }}@if($c->issuedAt())<div class="cs-small cs-muted">{{ DoorCardCheck::fmt($c->issuedAt()) }}</div>@endif</td>
        <td>@if($disabled){{ $c->disabler_id ?: 'unknown' }}<div class="cs-small cs-muted">{{ DoorCardCheck::fmt(\Illuminate\Support\Carbon::parse($c->disabled_at, \App\Services\Sheet\DoorCards::timezone())) }}</div>@else<span class="cs-muted">—</span>@endif</td>
    </tr>
@endforeach
