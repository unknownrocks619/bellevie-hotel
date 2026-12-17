{{-- "Doors with live cards that belong to no room": the cards the room grid cannot place. Shared by the Mockup and the Live cards grid. Needs: $unmatched (DoorCardCheck::mockup()['unmatched']), $canSettings. --}}
@if($unmatched->isNotEmpty())
    <div class="cs-card"><div class="cs-h"><h2><i class="bi bi-door-closed"></i>Doors with live cards that belong to no room</h2>@if($canSettings)<a href="{{ route('admin.sheet.door-cards.index', ['tab' => 'setup']) }}#doors" class="cs-btn sm"><i class="bi bi-link-45deg"></i>Match them</a>@endif</div>
        <div class="cs-b d-flex gap-2 flex-wrap">
            @foreach($unmatched as $u)<span class="cs-chip"><i class="bi bi-door-closed"></i><strong>{{ $u['door']->label() }}</strong> {{ $u['cards']->count() }} live card{{ $u['cards']->count() === 1 ? '' : 's' }}</span>@endforeach
        </div>
    </div>
@endif
