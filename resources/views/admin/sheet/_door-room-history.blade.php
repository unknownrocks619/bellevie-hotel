{{-- A slice of one room's card history in the Mockup drawer. Needs: $r (room detail row), $offset, $limit. Ends with a "show more" button when lines are left. --}}
@php
    use App\Services\Sheet\DoorCardCheck;
    $all = $r['timeline'];
    $slice = $all->slice($offset, $limit);
    $left = max(0, $all->count() - $offset - $slice->count());
@endphp
@foreach($slice as $e)
    <div class="mk-tl {{ $e['tone'] }}">
        <span class="dot"><i class="bi {{ $e['icon'] }}"></i></span>
        <div class="body">
            <div class="fw-semibold">{{ $e['label'] }} <span class="cs-muted fw-normal">· card {{ $e['card_no'] }}</span>
                @if($e['late'])<span class="cs-pill amber">added later</span>@endif @if($e['ahead'])<span class="cs-pill blue">made ahead</span>@endif</div>
            <div class="cs-small cs-sub">{{ $e['exact'] ? '' : 'noticed ' }}{{ DoorCardCheck::fmt($e['when']) }}@if($e['who']) · by {{ $e['who'] }}@elseif(in_array($e['kind'], ['extended', 'shortened', 'moved', 'start_changed', 'enabled'], true)) · BTLock does not say who @endif @if($e['guest']) · for {{ $e['guest'] }}@endif</div>
            @if($e['detail'])<div class="cs-small cs-muted">{{ $e['detail'] }}</div>@endif
        </div>
    </div>
@endforeach
@if($left > 0)
    <div class="mk-more"><button type="button" class="cs-btn sm" data-mk-more="{{ route($roomRoute ?? 'admin.sheet.door-cards.mockup.room', ['room' => $r['room']->id, 'part' => 'history', 'offset' => $offset + $limit]) }}"><i class="bi bi-chevron-down"></i>Show {{ min($left, $limit) }} more ({{ $left }} older)</button></div>
@endif
