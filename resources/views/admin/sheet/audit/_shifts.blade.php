{{-- The shift closes of the same business date, on a closed day. Needs $shiftDay (ShiftCloser::days), $currency, $close. --}}
@php $sm = fn ($v) => ((float) $v < 0 ? '−' : '') . $currency . number_format(abs((float) $v), 2); @endphp
<div class="cs-card">
    <div class="cs-h"><h2><i class="bi bi-people"></i>Collected by shift</h2><span class="cs-muted cs-small">by handover, so it can differ from "Collected that day", which goes by payment date</span></div>
    <table class="au-table"><tbody>
        @foreach($shiftDay['shifts'] as $name => $c)
            <tr><td><a class="au-link" href="{{ route('admin.sheet-shifts.show', $c) }}">{{ $name }}</a></td><td class="mute">{{ $c->closed_by_name }}</td><td class="r num">{{ $sm($c->net) }}</td></tr>
        @endforeach
        <tr><td><strong>All shifts</strong></td><td></td><td class="r num"><strong>{{ $sm($shiftDay['net']) }}</strong></td></tr>
    </tbody></table>
</div>
