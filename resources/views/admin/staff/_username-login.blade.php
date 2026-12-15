{{-- Sign-in card for a username account on the staff edit form (left column). Buttons post the hidden forms in edit.blade.php. --}}
@php $devices = $staff->devices()->whereIn('status', ['approved', 'pending'])->orderByDesc('last_seen_at')->get(); @endphp
<div class="card mt-3">
    <div class="card-header py-3"><i class="bi bi-key me-1" style="color:#C9A227;"></i>Sign-in code and devices</div>
    <div class="card-body">
        @if($staff->isBlocked())
            <div class="alert alert-danger py-2 small">
                <strong><i class="bi bi-slash-circle me-1"></i>Blocked</strong> {{ $staff->blocked_at->diffForHumans() }}<br>{{ $staff->blocked_reason }}
                <button type="submit" form="staffUnblockForm" class="btn btn-sm btn-danger w-100 mt-2" data-confirm="Unblock {{ $staff->name }}? A new device still needs your approval.">Unblock {{ $staff->username }}</button>
            </div>
        @endif

        <div class="small text-muted mb-1">6-digit code <span class="text-muted">· set {{ $staff->login_code_set_at?->format('d M Y') ?? '—' }}</span></div>
        <div class="d-flex align-items-center gap-2 mb-2">
            <code class="fs-4 fw-bold px-3 py-1 bg-light border rounded" id="loginCodeOut" style="letter-spacing:.3em;">••••••</code>
            <button type="button" class="btn btn-outline-dark btn-sm" id="loginCodeShow"><i class="bi bi-eye me-1"></i>Show code</button>
        </div>
        <p class="small text-muted">Only super admins can see it. It is asked at every sign-in, so read it out to {{ $staff->name }}; don't send it in writing.</p>
        <button type="submit" form="staffRegenForm" class="btn btn-outline-secondary btn-sm" data-confirm="Make a new code for {{ $staff->name }}? The old one stops working at once.">Make a new code</button>

        <hr>
        <div class="d-flex justify-content-between align-items-center mb-2">
            <div class="fw-semibold small">Devices</div>
            @if($devices->where('status', 'approved')->count() > 0)
                <button type="submit" form="staffRevokeAllForm" class="btn btn-link btn-sm text-danger p-0" data-confirm="Revoke every approved device of {{ $staff->name }}? They need approval again on each one.">Revoke all</button>
            @endif
        </div>
        @forelse($devices as $d)
            <div class="border rounded p-2 mb-2 small">
                <div class="d-flex justify-content-between gap-2">
                    <div>
                        <strong>{{ $d->displayName() }}</strong>
                        @if($d->status === 'pending')<span class="badge bg-warning-subtle text-warning-emphasis">Waiting</span>@endif
                        <div class="text-muted">{{ $d->info['browser'] ?? '' }}{{ $d->label ? ' on ' . ($d->info['os'] ?? '') : '' }} · {{ $d->last_ip }}<br>Last seen {{ $d->last_seen_at?->diffForHumans() ?? '—' }}</div>
                    </div>
                    @if($d->status === 'approved')
                        <button type="submit" form="staffRevoke{{ $d->id }}" class="btn btn-sm btn-outline-danger align-self-start" title="Revoke" data-confirm="Revoke this device? {{ $staff->name }} needs approval again to use it."><i class="bi bi-x-lg"></i></button>
                    @endif
                </div>
            </div>
        @empty
            <p class="small text-muted mb-0">No approved devices yet. The first sign-in from a computer asks for your approval under Device approvals.</p>
        @endforelse
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const btn = document.getElementById('loginCodeShow'), out = document.getElementById('loginCodeOut');
    let hideTimer = null;
    btn.addEventListener('click', async () => {
        if (btn.dataset.shown) { out.textContent = '••••••'; delete btn.dataset.shown; btn.innerHTML = '<i class="bi bi-eye me-1"></i>Show code'; return; }
        btn.disabled = true;
        try {
            const r = await fetch(@json(route('admin.staff.login-code.show', $staff)), {method: 'POST', headers: {'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || @json(csrf_token()), 'Accept': 'application/json'}, credentials: 'same-origin'});
            if (!r.ok) throw new Error();
            out.textContent = (await r.json()).code;
            btn.dataset.shown = '1'; btn.innerHTML = '<i class="bi bi-eye-slash me-1"></i>Hide';
            clearTimeout(hideTimer);
            hideTimer = setTimeout(() => { out.textContent = '••••••'; delete btn.dataset.shown; btn.innerHTML = '<i class="bi bi-eye me-1"></i>Show code'; }, 30000);
        } catch (e) { out.textContent = 'Could not load'; }
        btn.disabled = false;
    });
});
</script>
