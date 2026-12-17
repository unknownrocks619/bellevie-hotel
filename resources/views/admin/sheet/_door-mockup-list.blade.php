{{-- The List view of the Mockup: the rows of its table, fetched the first time "List" is pressed (DoorCardController@mockup ?part=list), so the page itself carries only the light grid. Needs: $m. --}}
@php
    use App\Services\Sheet\DoorCardCheck;
    $now = $m['now'];
    $verdicts = DoorCardCheck::VERDICTS;
    $stateChip = ['in_house' => ['green', 'In house'], 'arriving' => ['blue', 'Arriving'], 'left' => ['grey', 'Checked out'], 'empty' => ['grey', 'Empty']];
    $multi = $m['buildings']->count() > 1;
    $lastB = null;
@endphp
@foreach($m['rows'] as $r)
    @php
        $room = $r['room']; $stay = $r['stay']; $v = $verdicts[$r['verdict']];
        [$sTone, $sLabel] = $stateChip[$r['state']];
        $q = mb_strtolower($r['label'] . ' ' . $r['room']->number . ' ' . $r['inmates']->map(fn ($s) => $s->displayName())->implode(' ') . ' ' . ($stay?->displayName() ?? '') . ' ' . $r['cards']->pluck('card_no')->implode(' ') . ' ' . $r['doors']->map(fn ($d) => $d->label())->implode(' '));
    @endphp
    @if($multi && $lastB !== $room->building_id)
        <tr class="mk-b" data-bhead="{{ $room->building_id }}"><td colspan="4">{{ $room->building?->name }}</td></tr>
        @php $lastB = $room->building_id; @endphp
    @endif
    <tr class="mk-row" data-room="{{ $room->id }}" data-url="{{ route('admin.sheet.door-cards.mockup.room', $room) }}" data-b="{{ $room->building_id }}" data-q="{{ $q }}"
        data-house="{{ $r['state'] === 'in_house' ? 1 : 0 }}" data-withcard="{{ $r['state'] === 'in_house' && $r['cards']->isNotEmpty() ? 1 : 0 }}" data-soon="{{ $r['expiring'] ? 1 : 0 }}" data-check="{{ $r['verdict'] === 'check' ? 1 : 0 }}" data-nodoor="{{ $r['doors']->isEmpty() ? 1 : 0 }}" data-sugg="{{ $r['suggested'] ? 1 : 0 }}">
        <td><div class="mk-room">{{ $room->number }}</div></td>
        <td>
            <span class="cs-pill {{ $sTone === 'grey' ? 'mk-pill-grey' : $sTone }}">{{ $sLabel }}</span>
            @if($stay)
                <div class="fw-semibold mt-1">{{ $stay->displayName() }}</div>
                <div class="cs-small cs-muted">{{ $stay->arrival_date?->format('D d/m') }} → {{ $stay->status === 'checked_out' ? ($stay->checked_out_on?->format('D d/m') . ' (left)') : ($stay->planned_departure?->format('D d/m') ?: 'no planned departure') }}</div>
            @endif
        </td>
        <td>
            @if(!$m['started'])
                <span class="cs-muted">–</span>
            @elseif($r['doors']->isEmpty())
                <span class="cs-muted"><i class="bi bi-door-closed"></i> No BTLock door matched to this room</span>
            @else
                <div class="cs-small cs-muted mb-1"><i class="bi bi-door-closed"></i> door {{ $r['doors']->map(fn ($d) => $d->label())->implode(', ') }}@if($r['suggested']) · <span style="color:#7C3AED">not confirmed</span>@endif</div>
                @forelse($r['cards'] as $card)
                    <div class="mk-card"><i class="bi bi-credit-card-2-front" style="color:var(--gold7)"></i><span class="no">{{ $card->card_no }}</span><span>{{ DoorCardCheck::fmt($card->beginsAt()) }} → {{ DoorCardCheck::fmt($card->endsAt()) }}</span>
                        @if($card->end_at <= $now->copy()->addHours(DoorCardCheck::SOON_HOURS)->format('Y-m-d H:i:s'))<span class="cs-pill amber"><i class="bi bi-hourglass-split"></i>ends in {{ DoorCardCheck::span($card->endsAt(), $now) }}</span>@endif
                        @if($card->issuer_id)<span class="cs-small cs-muted">by {{ $card->issuer_id }}</span>@endif</div>
                @empty
                    <div class="cs-muted">No live card @if($r['last_end'])· the last one ended {{ DoorCardCheck::fmt(\Illuminate\Support\Carbon::parse($r['last_end'], \App\Services\Sheet\DoorCards::timezone())) }}@endif</div>
                @endforelse
            @endif
        </td>
        <td>
            <span class="cs-pill {{ $v['tone'] === 'grey' ? 'mk-pill-grey' : $v['tone'] }}">{{ $v['label'] }}</span>
            @foreach($r['findings'] as $f)<div class="mk-why"><strong>{{ $f['title'] }}.</strong> {{ $f['detail'] }}</div>@endforeach
        </td>
    </tr>
@endforeach
