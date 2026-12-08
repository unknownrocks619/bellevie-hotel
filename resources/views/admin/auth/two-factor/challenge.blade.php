@extends('admin.auth.two-factor._layout')
@section('title', 'Enter your code')
@section('content')
@php $useRecovery = $errors->has('recovery_code'); @endphp

<div id="tfApp" @if($useRecovery) hidden @endif>
    <div class="tf-icon"><i class="bi bi-phone"></i></div>
    <div class="tf-title">Enter the code from your app</div>
    <div class="tf-lead">Open your authenticator app and type the 6-digit code shown for {{ \App\Models\Setting::get('hotel_name', 'Bellevie') ?: 'Bellevie' }}.</div>

    <form action="{{ route('admin.two-factor.verify') }}" method="POST" autocomplete="off">
        @csrf
        <input type="text" name="code" class="form-control tf-code @error('code') is-invalid @enderror"
               inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" placeholder="000000"
               aria-label="6-digit code" required autofocus>
        @error('code')<div class="invalid-feedback d-block text-center">{{ $message }}</div>@enderror

        @if($rememberDays > 0)
            <div class="form-check mt-3">
                <input class="form-check-input" type="checkbox" name="remember_device" value="1" id="remember_device" @checked(old('remember_device'))>
                <label class="form-check-label" for="remember_device">Remember this device for {{ $rememberDays }} {{ \Illuminate\Support\Str::plural('day', $rememberDays) }}</label>
                <div class="form-text">Only on a computer that is yours. Don't tick it on a shared computer.</div>
            </div>
        @endif

        <button type="submit" class="btn btn-gold w-100 mt-3">Continue</button>
    </form>

    <div class="text-center mt-3">
        <button type="button" class="tf-link" data-tf-switch>Lost your phone? Use a recovery code</button>
    </div>
</div>

<div id="tfRecovery" @unless($useRecovery) hidden @endunless>
    <div class="tf-icon"><i class="bi bi-life-preserver"></i></div>
    <div class="tf-title">Use a recovery code</div>
    <div class="tf-lead">Type one of the recovery codes you saved when you set up the app. Each code works once.
        @if($codesLeft === 0)<br><strong class="text-danger">You have no recovery codes left. Ask a super admin to reset your two-factor sign-in.</strong>@endif
    </div>

    <form action="{{ route('admin.two-factor.recovery') }}" method="POST" autocomplete="off">
        @csrf
        <input type="text" name="recovery_code" class="form-control text-center @error('recovery_code') is-invalid @enderror"
               placeholder="xxxxx-xxxxx" aria-label="Recovery code" autocapitalize="off" spellcheck="false" style="font-family:ui-monospace,Menlo,monospace;font-size:1.1rem;">
        @error('recovery_code')<div class="invalid-feedback d-block text-center">{{ $message }}</div>@enderror

        @if($rememberDays > 0)
            <div class="form-check mt-3">
                <input class="form-check-input" type="checkbox" name="remember_device" value="1" id="remember_device_r">
                <label class="form-check-label" for="remember_device_r">Remember this device for {{ $rememberDays }} {{ \Illuminate\Support\Str::plural('day', $rememberDays) }}</label>
            </div>
        @endif

        <button type="submit" class="btn btn-gold w-100 mt-3">Continue</button>
    </form>

    <div class="text-center mt-3">
        <button type="button" class="tf-link" data-tf-switch>Use the code from my app instead</button>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('[data-tf-switch]').forEach(b => b.addEventListener('click', () => {
    const app = document.getElementById('tfApp'), rec = document.getElementById('tfRecovery');
    app.hidden = !app.hidden; rec.hidden = !rec.hidden;
    (app.hidden ? rec : app).querySelector('input[type=text]').focus();
}));
</script>
@endpush
