@extends('layouts.admin')
@section('page-title', 'Device approvals')
@section('content')
<style>
    .da-card { border-left:4px solid #C9A227; }
    .da-info th { width:170px; color:#6b7280; font-weight:600; white-space:nowrap; vertical-align:top; }
    .da-chip { display:inline-block; background:#f3f4f6; border-radius:999px; padding:.1rem .6rem; margin:0 .3rem .3rem 0; }
</style>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <p class="text-muted mb-0">Staff with a username sign in from a new computer or browser: approve it once and they can sign in from it from then on.</p>
    <span class="small text-muted" id="daLive"><i class="bi bi-arrow-repeat me-1"></i>Checks for new requests every 10 seconds</span>
</div>

@forelse($waiting as $d)
    <div class="card da-card mb-3">
        <div class="card-header py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span><i class="bi bi-hourglass-split me-1" style="color:#C9A227;"></i><strong>{{ $d->user->name }}</strong> is waiting</span>
            <span class="small text-muted">Runs out {{ $d->expires_at->diffForHumans() }}</span>
        </div>
        <div class="card-body">
            @include('admin.device-approvals._info', ['d' => $d])
            <div class="row g-2 mt-3">
                <div class="col-lg-6">
                    <form action="{{ route('admin.device-approvals.approve', $d) }}" method="POST" class="d-flex gap-2">@csrf
                        <input type="text" name="label" class="form-control" maxlength="100" placeholder="Name this computer, e.g. Front desk PC 2 (optional)">
                        <button class="btn text-white flex-shrink-0" style="background:#16a34a;border:none;"><i class="bi bi-check-lg me-1"></i>Approve</button>
                    </form>
                </div>
                <div class="col-lg-6">
                    <form action="{{ route('admin.device-approvals.reject', $d) }}" method="POST" class="d-flex gap-2" data-confirm="Reject this device? {{ $d->user->name }} will be blocked until you unblock them.">@csrf
                        <input type="text" name="note" class="form-control" maxlength="250" placeholder="Reason (optional)">
                        <button class="btn btn-outline-danger flex-shrink-0"><i class="bi bi-x-lg me-1"></i>Reject &amp; block</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@empty
    <div class="card mb-3"><div class="card-body text-center text-muted py-5"><i class="bi bi-shield-check fs-2 d-block mb-2" style="color:#C9A227;"></i>No device is waiting for approval.</div></div>
@endforelse

@if($expired->isNotEmpty())
    <div class="card mb-3">
        <div class="card-header py-3">Ran out in the last day</div>
        <div class="card-body">
            <p class="small text-muted">The person has to sign in again to ask again. Approving one of these still works if they asked again meanwhile.</p>
            @foreach($expired as $d)
                <div class="d-flex justify-content-between align-items-center border-top py-2 small">
                    <span><strong>{{ $d->user->name }}</strong> · {{ $d->info['browser'] ?? 'Browser' }} on {{ $d->info['os'] ?? '—' }} · {{ $d->info['ip'] ?? $d->last_ip }} · asked {{ $d->requested_at?->diffForHumans() }}</span>
                </div>
            @endforeach
        </div>
    </div>
@endif

@if($recent->isNotEmpty())
    <div class="card">
        <div class="card-header py-3">Recent decisions</div>
        <div class="table-responsive"><table class="table table-sm mb-0 align-middle">
            <thead><tr><th>Person</th><th>Computer</th><th>IP</th><th>Decision</th><th>By</th><th>When</th></tr></thead>
            <tbody>
            @foreach($recent as $d)
                <tr>
                    <td>{{ $d->user->name }}</td>
                    <td>{{ $d->displayName() }}</td>
                    <td class="text-muted">{{ $d->last_ip }}</td>
                    <td>@if($d->status === 'approved')<span class="badge bg-success-subtle text-success-emphasis">Approved</span>@elseif($d->status === 'rejected')<span class="badge bg-danger-subtle text-danger-emphasis">Rejected</span>@else<span class="badge bg-secondary">Revoked</span>@endif</td>
                    <td>{{ $d->decider?->name ?? '—' }}</td>
                    <td class="text-muted">{{ $d->decided_at?->diffForHumans() }}</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
    </div>
@endif
@endsection

@push('page_script')
<script>
(function () {
    const shown = {{ $waiting->count() }};
    setInterval(async () => {
        if (document.hidden || document.querySelector('input:focus')) return;
        try {
            const r = await fetch(@json(route('admin.device-approvals.count')), {headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
            const d = await r.json();
            if (d.count !== shown) location.reload();
        } catch (e) {}
    }, 10000);
})();
</script>
@endpush
