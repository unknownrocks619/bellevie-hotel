@extends('admin.auth.two-factor._layout')
@section('title', 'Your recovery codes')
@section('width', '480px')
@section('content')
<div class="tf-icon"><i class="bi bi-life-preserver"></i></div>
<div class="tf-title">Save your recovery codes</div>
<div class="tf-lead">If you lose your phone, each of these codes lets you sign in once. Keep them somewhere safe, away from your phone. <strong>They are shown only now.</strong></div>

<div class="tf-codes" id="tfCodes">
    @foreach($codes as $c)<div>{{ $c }}</div>@endforeach
</div>

<div class="d-flex gap-2 mt-3">
    <button type="button" class="btn btn-outline-secondary flex-fill" id="tfCopy"><i class="bi bi-clipboard me-1"></i>Copy</button>
    <button type="button" class="btn btn-outline-secondary flex-fill" id="tfDownload"><i class="bi bi-download me-1"></i>Download</button>
</div>

<a href="{{ $next }}" class="btn btn-gold w-100 mt-3">I've saved them, continue</a>
@endsection

@push('scripts')
<script>
(() => {
    @php $__text = "Bellevie admin recovery codes ({$user->email})\nEach code works once.\n\n" . implode("\n", $codes) . "\n"; @endphp
    const text = @json($__text);
    const copy = document.getElementById('tfCopy');
    copy.addEventListener('click', async () => {
        try { await navigator.clipboard.writeText(text); copy.innerHTML = '<i class="bi bi-check2 me-1"></i>Copied'; }
        catch (e) { copy.textContent = 'Select and copy the codes above'; }
    });
    document.getElementById('tfDownload').addEventListener('click', () => {
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([text], {type: 'text/plain'}));
        a.download = 'bellevie-recovery-codes.txt';
        a.click(); URL.revokeObjectURL(a.href);
    });
})();
</script>
@endpush
