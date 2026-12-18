{{-- Timeline tab: everything with this client, newest first (App\Services\CompanyTimeline). Needs $timeline, $timelineCounts, $timelineTypes, $timelineType. --}}
@php
    use App\Services\CompanyTimeline;
    $types = CompanyTimeline::TYPES;
    $chipUrl = fn ($t) => route('admin.companies.edit', array_filter(['company' => $company, 'tab' => 'timeline', 'type' => $t]));
    $last = null;
    $capped = collect($timelineCounts)->contains(fn ($n) => $n >= CompanyTimeline::PER_KIND);
@endphp
<section class="fx-card">
    <div class="fx-h"><h2><i class="bi bi-clock-history"></i>Everything with this client</h2><span class="fx-small fx-muted">Newest first. A line opens the record when you may see it.</span></div>
    @if(empty($timelineTypes))
        <div class="fx-empty"><i class="bi bi-lock"></i>Your permissions do not include any of the parts shown here (leads, stays, invoices, payments, documents).</div>
    @else
        <div class="ac-chips">
            <a href="{{ $chipUrl(null) }}" class="ac-chip {{ !$timelineType ? 'on' : '' }}">All</a>
            @foreach($timelineTypes as $t)
                <a href="{{ $chipUrl($t) }}" class="ac-chip {{ $timelineType === $t ? 'on' : '' }}">{{ $types[$t][0] }} <span class="c">{{ $timelineCounts[$t] ?? 0 }}{{ ($timelineCounts[$t] ?? 0) >= CompanyTimeline::PER_KIND ? '+' : '' }}</span></a>
            @endforeach
        </div>
        @forelse($timeline as $r)
            @php $m = $r['at']->format('F Y'); [$tLabel, $tIcon, $tBg, $tFg] = $types[$r['type']]; @endphp
            @if($m !== $last)<div class="ac-month">{{ $m }}</div>@php $last = $m; @endphp@endif
            <div class="ac-tl">
                <div class="ac-dot" style="background:{{ $tBg }};color:{{ $tFg }};" title="{{ $tLabel }}"><i class="bi {{ $tIcon }}"></i></div>
                <div class="body">
                    <div class="top">
                        @if($r['url'])<a href="{{ $r['url'] }}" class="t">{{ $r['title'] }}</a>@else<span class="t">{{ $r['title'] }}</span>@endif
                        @if($r['pill'])<span class="fx-pill" style="background:{{ $r['pill'][2] }};color:{{ $r['pill'][1] }};">{{ $r['pill'][0] }}</span>@endif
                        @if($r['amount'] !== null)<span class="amt">{{ $fmt($r['amount']) }}</span>@endif
                    </div>
                    <div class="fx-small fx-muted">{{ $r['at']->format('d M Y') }}@if($r['detail']) · {{ $r['detail'] }}@endif</div>
                </div>
            </div>
        @empty
            <div class="fx-empty"><i class="bi bi-inbox"></i>Nothing of this kind yet.</div>
        @endforelse
        @if($timeline->count() >= CompanyTimeline::SHOWN || $capped)
            <div class="fx-foot fx-small fx-muted">Showing the newest {{ CompanyTimeline::SHOWN }} lines (at most {{ CompanyTimeline::PER_KIND }} of each kind). Use the filters above to see one kind.</div>
        @endif
    @endif
</section>
