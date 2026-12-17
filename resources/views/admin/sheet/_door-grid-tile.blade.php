{{-- One room's tile of the room grid. Shared by the super admin's Mockup and the Live cards tab (the same look in both).
     Needs: $r (a row of DoorCardCheck::mockup()['rows']), $roomRoute (the route that returns this room's detail drawer). --}}
@php
    use App\Services\Sheet\DoorCardCheck;
    $stay = $r['stay'];
    $who = match ($r['state']) { 'in_house' => $stay?->displayName(), 'arriving' => $stay ? '→ ' . $stay->displayName() : null, 'left' => $stay ? 'left: ' . $stay->displayName() : null, default => 'Empty' };
    $q = mb_strtolower($r['label'] . ' ' . $r['room']->number . ' ' . $r['inmates']->map(fn ($s) => $s->displayName())->implode(' ') . ' ' . ($stay?->displayName() ?? '') . ' ' . $r['cards']->pluck('card_no')->implode(' ') . ' ' . $r['doors']->map(fn ($d) => $d->label())->implode(' ') . ' ' . $r['cards']->pluck('issuer_id')->filter()->unique()->implode(' '));
@endphp
<button type="button" class="mk-tile v-{{ $r['verdict'] }}" data-room="{{ $r['room']->id }}" data-url="{{ route($roomRoute, $r['room']) }}" data-b="{{ $r['room']->building_id }}" data-q="{{ $q }}"
    data-house="{{ $r['state'] === 'in_house' ? 1 : 0 }}" data-withcard="{{ $r['state'] === 'in_house' && $r['cards']->isNotEmpty() ? 1 : 0 }}" data-soon="{{ $r['expiring'] ? 1 : 0 }}" data-check="{{ $r['verdict'] === 'check' ? 1 : 0 }}" data-nodoor="{{ $r['doors']->isEmpty() ? 1 : 0 }}" data-sugg="{{ $r['suggested'] ? 1 : 0 }}"
    title="Room {{ $r['room']->number }}: {{ DoorCardCheck::VERDICTS[$r['verdict']]['label'] }}">
    <span class="no">{{ $r['room']->number }}</span>
    <span class="who">{{ $who }}</span>
    <span class="ft">@if($r['cards']->isNotEmpty())<span><i class="bi bi-credit-card-2-front"></i> {{ $r['cards']->count() }}</span>@endif @if($r['verdict'] === 'check')<span style="color:#B45309"><i class="bi bi-exclamation-triangle-fill"></i></span>@endif</span>
    @if($r['suggested'])<span class="badge-q" title="Door match not confirmed">?</span>@endif
    @if($r['expiring'])<span class="badge-t" title="A card ends within {{ DoorCardCheck::SOON_HOURS }} h"><i class="bi bi-hourglass-split"></i></span>@endif
</button>
