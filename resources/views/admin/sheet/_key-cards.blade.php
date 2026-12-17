{{-- "Card issued" in a guest's panel on the Daily Sheet: fetched when the button is pressed (DoorCardController@keyCards). Needs: $keyCards (DoorCardHistory::cardsForStay) or null. --}}
@if($keyCards === null)
    <div class="cs-small cs-muted">No BTLock door of this room has been confirmed yet, so no card can be shown.</div>
@else
    @forelse($keyCards['cards'] as $kc)
        @php $card = $kc['card']; @endphp
        <div class="cp-kc">
            <div class="d-flex align-items-center gap-2 flex-wrap"><b>Card {{ $card->card_no }}</b><span class="cs-pill {{ $kc['tone'] === 'grey' ? '' : $kc['tone'] }}">{{ $kc['status'] }}</span><span class="cs-small cs-muted">door {{ $keyCards['doors']->firstWhere('door_id', $card->door_id)?->label() ?? $card->door_id }}</span></div>
            <div class="cs-small"><span class="cs-muted">Issued</span> <b>{{ $card->issuedAt() ? $card->issuedAt()->format('D d/m/Y H:i') : 'time not recorded' }}</b> <span class="cs-muted">by</span> <b>{{ $card->issuer_id ?: 'unknown' }}</b>@unless($card->issuer_id) <span class="cs-muted">(BTLock stored no operator name with this card)</span>@endunless</div>
            <div class="cs-small"><span class="cs-muted">Valid</span> {{ $card->beginsAt() ? $card->beginsAt()->format('D d/m H:i') : '—' }} → {{ $card->endsAt() ? $card->endsAt()->format('D d/m H:i') : '—' }}</div>
            @if($card->disabled_at)<div class="cs-small"><span class="cs-muted">Disabled</span> {{ \Illuminate\Support\Carbon::parse($card->disabled_at)->format('D d/m H:i') }}{{ $card->disabler_id ? ' by ' . $card->disabler_id : '' }}</div>@endif
        </div>
    @empty
        <div class="cs-small cs-muted">BTLock has no card for this room since the guest arrived.</div>
    @endforelse
@endif
