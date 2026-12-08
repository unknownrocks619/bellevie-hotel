{{-- Two-factor card on the staff edit form (left column). The button posts #staffTwoFactorForm (edit.blade.php). --}}
<div class="card mt-3">
    <div class="card-header py-3"><i class="bi bi-shield-lock me-1" style="color:#C9A227;"></i>Two-factor sign-in</div>
    <div class="card-body">
        @if($staff->hasTwoFactor())
            <p class="small mb-2"><span class="badge" style="background:#16a34a20;color:#15803d;border:1px solid #16a34a40;">Set up</span>
                <span class="text-muted ms-1">Authenticator app since {{ $staff->two_factor_confirmed_at->format('d M Y') }}</span></p>
            <p class="small text-muted">Lost phone? Reset it: their app and remembered devices stop working, and at the next sign-in they scan a new QR code.</p>
            <button type="submit" form="staffTwoFactorForm" class="btn btn-outline-dark w-100" data-confirm="Reset two-factor sign-in for {{ $staff->name }}?">Reset two-factor</button>
        @else
            <p class="small text-muted mb-0">Not set up yet.
                {{ app(\App\Services\TwoFactor::class)->enabled() ? 'They will be asked to scan a QR code at their next sign-in.' : 'Two-factor sign-in is off (Settings → Security).' }}</p>
        @endif
    </div>
</div>
