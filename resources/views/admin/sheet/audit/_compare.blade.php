@php
    $m = fn ($v) => number_format((float) $v, 2);
    $sm = fn ($v) => ((float) $v < 0 ? '−' : '') . $currency . number_format(abs((float) $v), 2);
    $drift = $drift ?? ['same' => true, 'totals' => [], 'guests' => [], 'guest_count' => 0];
@endphp
@if($drift['same'])
    <div class="au-result ok" style="border:1px solid #BBF7D0;border-radius:10px"><i class="bi bi-check-circle" style="font-size:1.2rem"></i><div><b>Nothing has changed.</b> The live data for {{ $close->business_date->format('d M Y') }} gives exactly the figures that were saved when the day closed.</div></div>
@else
    <div class="au-result bad mb-3" style="border:1px solid #FECACA;border-radius:10px"><i class="bi bi-exclamation-octagon" style="font-size:1.2rem"></i><div><b>This day has changed since it was closed.</b> The saved figures are what was reported; the live data now gives different ones. To accept the live figures, re-take the day.</div></div>
    @if($drift['totals'])
    <div class="au-wrap mb-3"><table class="au-table"><thead><tr><th>Figure</th><th class="r">Saved at close</th><th class="r">Live now</th><th class="r">Difference</th></tr></thead><tbody>
    @foreach($drift['totals'] as $label => [$then, $now, $isMoney])
        <tr><td>{{ $label }}</td><td class="r num">{{ $isMoney ? $sm($then) : (int) $then }}</td><td class="r num">{{ $isMoney ? $sm($now) : (int) $now }}</td><td class="r num au-diff-bad">{{ $now - $then >= 0 ? '+' : '−' }}{{ $isMoney ? $currency . $m(abs($now - $then)) : (int) abs($now - $then) }}</td></tr>
    @endforeach
    </tbody></table></div>
    @endif
    @if($drift['guests'])
    <div class="fw-semibold mb-2">{{ $drift['guest_count'] }} guest(s) differ @if($drift['guest_count'] > count($drift['guests'])) <span class="cs-muted fw-normal">(biggest {{ count($drift['guests']) }} shown)</span>@endif</div>
    <div class="au-wrap"><table class="au-table"><thead><tr><th>Room</th><th>Guest</th><th>What happened</th><th class="r">Balance saved</th><th class="r">Balance now</th></tr></thead><tbody>
    @foreach($drift['guests'] as $g)
        <tr><td class="num">{{ $g['room'] }}</td><td>{{ $g['guest'] }}</td>
            <td>@if($g['kind'] === 'added')<span class="cs-pill blue">Added after close</span>@elseif($g['kind'] === 'removed')<span class="cs-pill red">Removed after close</span>@else<span class="cs-pill amber">Changed after close</span>@endif</td>
            <td class="r num mute">{{ $sm($g['was']) }}</td><td class="r num">{{ $sm($g['now']) }}</td></tr>
    @endforeach
    </tbody></table></div>
    @endif
@endif
