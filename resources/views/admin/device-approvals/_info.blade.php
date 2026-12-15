{{-- Everything we know about one device request. $d = UserDevice --}}
@php $i = $d->info ?? []; $c = $i['client'] ?? []; @endphp
<table class="table table-sm small mb-0 da-info">
    <tr><th>Person</th><td><strong>{{ $d->user->name }}</strong> <span class="text-muted">&#64;{{ $d->user->username }}</span>@if($d->user->job_title) <span class="text-muted">· {{ $d->user->job_title }}</span>@endif</td></tr>
    <tr><th>Asked</th><td>{{ $d->requested_at?->format('d M Y H:i:s') }} <span class="text-muted">({{ $d->requested_at?->diffForHumans() }})</span>@if($d->requests > 1) · asked {{ $d->requests }} times @endif</td></tr>
    <tr><th>Public IP</th><td>{{ $i['ip'] ?? $d->last_ip ?? '—' }} <span class="text-muted">(seen by the server)</span></td></tr>
    <tr><th>Browser</th><td>{{ $i['browser'] ?? '—' }} on {{ $i['os'] ?? '—' }} <span class="text-muted">· {{ $i['kind'] ?? 'Computer' }}</span></td></tr>
    <tr><th>User agent</th><td class="text-break text-muted">{{ $i['user_agent'] ?? '—' }}</td></tr>
    <tr><th>Reported by the browser</th><td>
        @if($c)
            @foreach([
                'timezone' => 'Timezone', 'screen' => 'Screen', 'pixel_ratio' => 'Pixel ratio', 'platform' => 'Platform', 'language' => 'Language',
                'cores' => 'CPU cores', 'memory_gb' => 'Memory (GB, approx.)',
            ] as $k => $label)
                @if(isset($c[$k]))<span class="da-chip">{{ $label }}: <strong>{{ $c[$k] }}</strong></span>@endif
            @endforeach
            <span class="da-chip">Internal IP:
                @if(!empty($c['local_ips']))
                    <strong>{{ implode(', ', $c['local_ips']) }}</strong>
                @else <em>hidden by the browser</em> @endif
            </span>
        @else
            <span class="text-muted">Nothing (the page's script did not run).</span>
        @endif
        <div class="text-muted mt-1">The computer's name is never available to a web page. These details come from the browser and can be faked; the IP and user agent come from the server.</div>
    </td></tr>
    @php $others = \App\Models\UserDevice::where('device_hash', $d->device_hash)->where('user_id', '!=', $d->user_id)->where('status', 'approved')->with('user')->get(); @endphp
    @if($others->isNotEmpty())
        <tr><th>Same browser</th><td>Already approved for {{ $others->pluck('user.name')->join(', ') }}.</td></tr>
    @endif
    @php $known = \App\Models\UserDevice::where('user_id', $d->user_id)->where('status', 'approved')->count(); @endphp
    <tr><th>Their devices</th><td>{{ $known }} approved already</td></tr>
</table>
