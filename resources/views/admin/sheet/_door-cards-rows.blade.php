{{-- Rows of the Live cards tab, one page at a time (DoorCardController@cards). Needs: $rows (DoorCardCheck::run()['cards'] slice), $flagLabels. --}}
@php use App\Services\Sheet\DoorCardCheck; @endphp
@foreach($rows as $r)
    @php $c = $r['card']; $stay = $r['stay']; @endphp
    <tr data-card="{{ $c->card_no }}">
        <td class="num fw-semibold">{{ $r['room_label'] ?: '—' }}</td>
        <td class="num">{{ $r['door']?->door_name ?: ($c->door_id ?: '—') }}</td>
        <td class="num">{{ $c->card_no }}@if($c->card_type)<div class="cs-small cs-muted">{{ $c->card_type }}</div>@endif</td>
        <td class="num">{{ DoorCardCheck::fmt($c->beginsAt()) }}<span class="cs-muted"> → </span>{{ DoorCardCheck::fmt($c->endsAt()) }}</td>
        <td>@if($stay){{ $stay->displayName() }}<div class="cs-small cs-muted">{{ $stay->planned_departure ? 'leaves ' . $stay->planned_departure->format('D d/m') : 'no planned departure' }}</div>@else<span class="cs-muted">—</span>@endif</td>
        <td>{{ $c->issuer_id ?: '—' }}@if($c->issuedAt())<div class="cs-small cs-muted">{{ DoorCardCheck::fmt($c->issuedAt()) }}</div>@endif</td>
        <td>@foreach($r['flags'] as $flag)<span class="cs-pill {{ $flag === 'shared_issuer' ? 'blue' : 'amber' }}">{{ $flagLabels[$flag] ?? $flag }}</span> @endforeach</td>
    </tr>
@endforeach
