{{-- The colour key of the room grid. Shared by the Mockup and the Live cards tab. --}}
@php use App\Services\Sheet\DoorCardCheck; @endphp
<div class="mk-legend">
    @foreach([['#ECFDF3', '#86D6A4', 'Matches'], ['#FFF3D6', '#F2B544', 'Check'], ['#EAF3FF', '#9CC4F7', 'Card made ahead / no card yet'], ['#F3F4F6', '#E3E6EA', 'Empty / not started'], ['#fff', '#BFC6CE', 'No door matched']] as [$bg, $bd, $t])<span><i class="sw" style="background:{{ $bg }};border-color:{{ $bd }}"></i>{{ $t }}</span>@endforeach
    <span><i class="bi bi-hourglass-split" style="color:#D97706"></i> a card ends within {{ DoorCardCheck::SOON_HOURS }} h</span>
    <span><i class="bi bi-question-circle-fill" style="color:#7C3AED"></i> door match not confirmed</span>
</div>
