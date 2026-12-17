{{-- Door cards: the checklist that has to be done before Door cards goes live, and the Go live / Take offline button.
     Needs: $ready (DoorCards::readiness()), $live, $liveSince, $canSettings, $isBoss, $stage. On the Needs attention / Live cards tabs ($compact) it only explains and links to Set up. --}}
@php $compact = $compact ?? false; @endphp
<div class="cs-card" id="{{ $compact ? 'gate' : 'golive' }}">
    <div class="cs-h"><h2>@unless($compact)<span class="dc-step"><span class="no">4</span></span>@endunless<i class="bi bi-rocket-takeoff"></i>{{ $live ? 'Door cards are live' : 'Before Door cards goes live' }}</h2>
        @if($live)<span class="cs-pill green"><i class="bi bi-check-circle"></i>live since {{ $liveSince?->format('D d/m H:i') }}</span>@else<span class="cs-pill amber"><i class="bi bi-hourglass-split"></i>not live yet</span>@endif
    </div>
    <div class="cs-b">
        @if(!$live)
            <div class="cs-sub mb-3">Nothing the reader sends is compared, shown to staff or counted on the Daily Sheet until every step below is done and someone presses <strong>Go live</strong>. Until then the super admin can look at the <strong>Mockup</strong> to check, room by room, that each door is bound to the right room.</div>
        @else
            <div class="cs-sub mb-3">Staff with the "See Door cards" permission see the warnings, the count on the Daily Sheet button and "Card issued" in a guest's panel. Taking it offline hides all three; the reader keeps reporting.</div>
        @endif
        <ol class="dc-checks">
            @foreach($ready['checks'] as $c)
                <li class="{{ $c['ok'] ? 'ok' : 'todo' }}"><span class="mark"><i class="bi {{ $c['ok'] ? 'bi-check-lg' : 'bi-circle' }}"></i></span><div><div class="fw-semibold">{{ $c['label'] }}</div>@unless($c['ok'])<div class="cs-small cs-muted">{{ $c['hint'] }}</div>@endunless</div></li>
            @endforeach
        </ol>
        <div class="d-flex gap-2 flex-wrap align-items-center mt-3">
            @if($compact)
                @if($canSettings)<a href="{{ route('admin.sheet.door-cards.index', ['tab' => 'setup']) }}#golive" class="cs-btn gold"><i class="bi bi-gear"></i>Go to Set up</a>@else<span class="cs-small cs-muted">The people who set up Door cards will switch it on after checking it.</span>@endif
                @if($isBoss)<a href="{{ route('admin.sheet.door-cards.mockup') }}" class="cs-btn dark"><i class="bi bi-grid-3x3-gap"></i>Open the Mockup</a>@endif
            @elseif($live)
                <form method="POST" action="{{ route('admin.sheet.door-cards.live') }}" onsubmit="return confirm('Take Door cards offline? Staff will no longer see the warnings or &quot;Card issued&quot;.')">@csrf<input type="hidden" name="state" value="off"><button class="cs-btn"><i class="bi bi-power"></i>Take offline</button></form>
            @else
                <form method="POST" action="{{ route('admin.sheet.door-cards.live') }}" onsubmit="return confirm('Go live? From now staff with the &quot;See Door cards&quot; permission see the warnings, the count on the Daily Sheet and &quot;Card issued&quot;. You have checked the door matches in the Mockup.')">@csrf<input type="hidden" name="state" value="on"><button class="cs-btn gold" @disabled(!$ready['ready'])><i class="bi bi-rocket-takeoff"></i>Go live</button></form>
                @if($isBoss)<a href="{{ route('admin.sheet.door-cards.mockup') }}" class="cs-btn dark"><i class="bi bi-grid-3x3-gap"></i>Check it in the Mockup first</a>@endif
                @unless($ready['ready'])<span class="cs-small cs-muted">Go live is available when every step above is done.</span>@endunless
            @endif
        </div>
    </div>
</div>
