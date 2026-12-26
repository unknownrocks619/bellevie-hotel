{{-- Payment lines of a shift (open or frozen). Needs $lines, $methods, $currency, $timezone. --}}
<div class="au-wrap au-scroll"><table class="au-table">
    <thead><tr><th>Recorded</th><th>Room</th><th>Guest / company</th><th>Method</th><th>Reference</th><th>Recorded by</th><th class="r">Amount</th></tr></thead>
    <tbody>
    @foreach($lines as $l)
        <tr>
            <td class="cs-small">{{ $l['at'] ? \Illuminate\Support\Carbon::parse($l['at'], 'UTC')->setTimezone($timezone)->format('d M H:i') : '–' }}</td>
            <td>{{ $l['room'] }}</td><td>{{ $l['guest'] }}</td><td>{{ $methods[$l['method']] ?? ucfirst($l['method']) }}</td>
            <td class="mute">{{ $l['reference'] }}</td><td>{{ $l['by'] ?? 'Unknown' }}</td>
            <td class="r num">{{ $l['amount'] < 0 ? '−' : '' }}{{ $currency }}{{ number_format(abs($l['amount']), 2) }}</td>
        </tr>
    @endforeach
    </tbody>
</table></div>
