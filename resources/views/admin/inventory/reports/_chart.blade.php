{{-- One report chart: card title, canvas drawn by ivChart, and the same numbers as a table. --}}
@php
    $unit = $chart['unit'] ?? '';
    $fmtCell = fn ($v) => $v === null ? '—' : ($unit === 'money' ? number_format((float) $v, 2) : rtrim(rtrim(number_format((float) $v, 1), '0'), '.'));
    $empty = !collect($chart['series'])->flatMap(fn ($s) => $s['data'])->filter(fn ($v) => (float) $v != 0)->count();
@endphp
<div class="iv-card mb-3">
    <div class="iv-card-h"><span>{{ $title }} @isset($sub)<span class="iv-card-sub">· {{ $sub }}</span>@endisset</span></div>
    @if($empty)
        <div class="iv-empty">{{ $emptyText ?? 'Nothing to chart yet.' }}</div>
    @else
        <div class="iv-chart {{ $tall ?? false ? 'tall' : '' }}"><canvas data-iv-chart='@json($chart)' role="img" aria-label="{{ $title }}"></canvas></div>
        <details class="px-3 pb-2"><summary class="muted" style="cursor:pointer">Show as table</summary>
            <div class="iv-scroll"><table class="iv-t"><thead><tr><th></th>@foreach($chart['series'] as $s)<th class="n">{{ $s['label'] }}</th>@endforeach</tr></thead>
                <tbody>@foreach($chart['labels'] as $i => $label)<tr><td>{{ $label }}</td>@foreach($chart['series'] as $s)<td class="n">{{ $fmtCell($s['data'][$i] ?? null) }}</td>@endforeach</tr>@endforeach</tbody>
            </table></div>
        </details>
    @endif
</div>
