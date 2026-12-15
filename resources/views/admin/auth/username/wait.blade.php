@extends('admin.auth.two-factor._layout')
@section('title', 'Waiting for approval')
@section('content')
@php $info = $device?->info ?? []; @endphp
@if($state === 'pending')
    <noscript><meta http-equiv="refresh" content="5"></noscript>
@endif

<div id="ulWait" @if($state !== 'pending') hidden @endif>
    <div class="tf-icon"><i class="bi bi-hourglass-split"></i></div>
    <div class="tf-title">Please wait, your login is being approved</div>
    <div class="tf-lead">This is the first time you sign in from this computer. An administrator has to approve it before you can continue. This page moves on by itself.</div>
    <div class="d-flex justify-content-center mb-3"><div class="spinner-border" style="color:#C9A227;" role="status"><span class="visually-hidden">Waiting</span></div></div>
    @if($device)
        <div class="small text-muted text-center">{{ $info['browser'] ?? 'Browser' }} on {{ $info['os'] ?? 'unknown system' }}<br>Asked at {{ $device->requested_at?->format('H:i') }} · the request stays open until {{ $device->expires_at?->format('H:i') }}</div>
    @endif
</div>

<div id="ulExpired" @if($state === 'pending') hidden @endif>
    <div class="tf-icon"><i class="bi bi-clock-history"></i></div>
    <div class="tf-title">The request ran out</div>
    <div class="tf-lead">Nobody approved it in time. You can ask again.</div>
    <form action="{{ route('admin.login-code.retry') }}" method="POST">@csrf
        <button type="submit" class="btn btn-gold w-100">Ask again</button>
    </form>
</div>

<div id="ulBlocked" hidden>
    <div class="tf-icon" style="background:#dc262618;color:#dc2626;"><i class="bi bi-slash-circle"></i></div>
    <div class="tf-title">Your account is blocked</div>
    <div class="tf-lead">Please contact the administrator.</div>
    <a href="{{ route('admin.login') }}" class="btn btn-gold w-100">Back to sign in</a>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const pending = document.getElementById('ulWait'), expired = document.getElementById('ulExpired'), blocked = document.getElementById('ulBlocked');
    const show = el => { [pending, expired, blocked].forEach(x => x.hidden = x !== el); };
    let timer = null;
    async function poll() {
        try {
            const r = await fetch(@json(route('admin.login-code.status')), {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'});
            const d = await r.json();
            if (d.state === 'approved' && d.redirect) { clearInterval(timer); location.href = d.redirect; return; }
            if (d.state === 'blocked') { clearInterval(timer); show(blocked); return; }
            if (d.state === 'signed_out') { clearInterval(timer); location.href = d.redirect || @json(route('admin.login')); return; }
            if (d.state === 'expired') { clearInterval(timer); show(expired); }
        } catch (e) { /* network hiccup: try again at the next tick */ }
    }
    @if($state === 'pending')
    timer = setInterval(poll, 3000);
    @endif
})();
</script>
@endpush
