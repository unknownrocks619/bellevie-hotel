{{-- Date range control for analytics pages --}}
<form method="GET" class="ax-range">
    @foreach(request()->except(['range','from','to','page']) as $k => $v)
        @if(is_string($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
    @endforeach
    <div class="ax-seg">
        @foreach([1 => 'Today', 7 => '7D', 30 => '30D', 90 => '90D', 365 => '12M'] as $d => $label)
            @php $active = !request('from') && (int) request('range', 30) === $d; @endphp
            <a href="{{ request()->fullUrlWithQuery(['range' => $d, 'from' => null, 'to' => null, 'page' => null]) }}" class="{{ $active ? 'on' : '' }}">{{ $label }}</a>
        @endforeach
    </div>
    <input type="date" name="from" value="{{ request('from', $from->toDateString()) }}" aria-label="From">
    <span style="color:var(--faint);font-size:.8rem;">→</span>
    <input type="date" name="to" value="{{ request('to', $to->toDateString()) }}" aria-label="To">
    <button class="ax-btn">Apply</button>
</form>
