@extends('admin.auth.two-factor._layout')
@section('title', 'Enter your code')
@section('content')
<div class="tf-icon"><i class="bi bi-key"></i></div>
<div class="tf-title">Enter your 6-digit code</div>
<div class="tf-lead">Type the code a super admin gave you. If you don't have it, ask them.</div>

<form action="{{ route('admin.login-code.verify') }}" method="POST" autocomplete="off" id="ulCodeForm">
    @csrf
    <input type="text" name="code" class="form-control tf-code @error('code') is-invalid @enderror"
           inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="off" placeholder="000000"
           aria-label="6-digit code" required autofocus>
    @error('code')<div class="invalid-feedback d-block text-center">{{ $message }}</div>@enderror

    {{-- What this browser can say about itself, shown to the super admin who approves a new device. Reported by the browser, so not proof. --}}
    @foreach(['timezone', 'screen', 'pixel_ratio', 'platform', 'language', 'cores', 'memory', 'local_ips'] as $f)
        <input type="hidden" name="client[{{ $f }}]" data-client="{{ $f }}">
    @endforeach

    <button type="submit" class="btn btn-gold w-100 mt-3">Continue</button>
</form>
@endsection

@push('scripts')
<script>
(function () {
    const set = (k, v) => { const el = document.querySelector('[data-client="' + k + '"]'); if (el && v !== undefined && v !== null) el.value = v; };
    try {
        set('timezone', Intl.DateTimeFormat().resolvedOptions().timeZone);
        set('screen', screen.width + 'x' + screen.height);
        set('pixel_ratio', window.devicePixelRatio);
        set('platform', (navigator.userAgentData && navigator.userAgentData.platform) || navigator.platform);
        set('language', navigator.language);
        set('cores', navigator.hardwareConcurrency);
        set('memory', navigator.deviceMemory);
    } catch (e) {}
    // Local network address: browsers normally hide it behind a random "xxxx.local" name, so this often stays empty.
    try {
        const found = new Set();
        const pc = new RTCPeerConnection({iceServers: []});
        pc.createDataChannel('x');
        pc.onicecandidate = e => {
            if (!e.candidate) return;
            const m = e.candidate.candidate.match(/(?:\d{1,3}\.){3}\d{1,3}|[A-Za-z0-9-]+\.local/);
            if (m) { found.add(m[0]); set('local_ips', [...found].join(',')); }
        };
        pc.createOffer().then(o => pc.setLocalDescription(o)).catch(() => {});
        setTimeout(() => { try { pc.close(); } catch (e) {} }, 3000);
    } catch (e) {}
})();
</script>
@endpush
