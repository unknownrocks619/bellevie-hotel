@extends('admin.auth.two-factor._layout')
@section('title', 'Set up two-factor sign-in')
@section('width', '520px')
@section('content')
<div class="tf-icon"><i class="bi bi-shield-lock"></i></div>
<div class="tf-title">Set up two-factor sign-in</div>
<div class="tf-lead">To keep the admin panel safe, signing in now needs your password and a code from an app on your phone. This takes about a minute.</div>

<div class="tf-step">
    <div class="tf-step-n">1</div>
    <div>
        <h6>Get an authenticator app</h6>
        <p>Google Authenticator, Microsoft Authenticator or any similar app, free from the App Store or Google Play.</p>
    </div>
</div>

<div class="tf-step">
    <div class="tf-step-n">2</div>
    <div class="flex-grow-1">
        <h6>Scan this code with the app</h6>
        <p class="mb-2">In the app, tap <strong>+</strong> and choose to scan a QR code.</p>
        <div class="tf-qr mb-2">{!! $qr !!}</div>
        <details class="small">
            <summary class="tf-link" style="cursor:pointer;">Can't scan it? Type this key instead</summary>
            <div class="tf-key mt-2">{{ $key }}</div>
            <div class="text-muted mt-1">Account: {{ $user->email }} · Type: time-based</div>
        </details>
    </div>
</div>

<div class="tf-step mb-0">
    <div class="tf-step-n">3</div>
    <div class="flex-grow-1">
        <h6>Type the 6-digit code the app shows</h6>
        <form action="{{ route('admin.two-factor.confirm') }}" method="POST" autocomplete="off" class="mt-2">
            @csrf
            <input type="text" name="code" class="form-control tf-code @error('code') is-invalid @enderror"
                   inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" placeholder="000000"
                   aria-label="6-digit code" required>
            @error('code')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror

            @if($rememberDays > 0)
                <div class="form-check mt-3">
                    <input class="form-check-input" type="checkbox" name="remember_device" value="1" id="remember_device">
                    <label class="form-check-label" for="remember_device">Remember this device for {{ $rememberDays }} {{ \Illuminate\Support\Str::plural('day', $rememberDays) }}</label>
                    <div class="form-text">Only on a computer that is yours.</div>
                </div>
            @endif

            <button type="submit" class="btn btn-gold w-100 mt-3">Turn on two-factor sign-in</button>
        </form>
    </div>
</div>
@endsection
