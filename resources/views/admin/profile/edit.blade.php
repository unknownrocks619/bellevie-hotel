@extends('layouts.admin')
@section('page-title', 'My Account')
@section('content')
@php use App\Support\Permissions; @endphp
<div class="row">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header py-3"><i class="bi bi-person-circle me-1" style="color:#C9A227;"></i>Profile</div>
            <div class="card-body">
                <form action="{{ route('admin.profile.update') }}" method="POST">
                    @csrf @method('PUT')
                    <div class="mb-3"><label class="form-label">Full name</label>
                        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $user->name) }}" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    @if($user->isUsernameAccount())
                    <div class="mb-3"><label class="form-label">Username (login)</label>
                        <input type="text" class="form-control" value="{{ $user->username }}" readonly disabled>
                        <div class="form-text">Only a super admin can change it.</div></div>
                    @endif
                    <div class="mb-3"><label class="form-label">{{ $user->isUsernameAccount() ? 'Contact email (optional)' : 'Email (login)' }}</label>
                        <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $user->email) }}" @required(!$user->isUsernameAccount())>
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="row">
                        <div class="col-md-6 mb-3"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control" value="{{ old('phone', $user->phone) }}"></div>
                        <div class="col-md-6 mb-3"><label class="form-label">Job title</label><input type="text" name="job_title" class="form-control" value="{{ old('job_title', $user->job_title) }}"></div>
                    </div>
                    <button class="btn text-white" style="background:#C9A227;border:none;">Save Profile</button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header py-3"><i class="bi bi-shield-check me-1" style="color:#C9A227;"></i>Your access</div>
            <div class="card-body">
                <div class="mb-2"><span class="badge" style="background:#0D1B2A;">{{ $user->role_label }}</span></div>
                @if($user->isSuperAdmin())
                    <div class="small text-muted">You have full access to every section, including Staffs.</div>
                @else
                    @php $perms = collect($user->permissions ?? []); @endphp
                    @if($perms->isEmpty())
                        <div class="small text-muted">You don't have access to any sections yet. Ask a super admin.</div>
                    @else
                        <table class="table table-sm small mb-0">
                            @foreach(Permissions::modules() as $key => $def)
                                @php $acts = collect($def['actions'])->filter(fn($a) => $perms->contains("$key.$a")); @endphp
                                @if($acts->isNotEmpty())
                                    <tr><td>{{ $def['label'] }}</td><td class="text-end">@foreach($acts as $a)<span class="badge" style="background:#C9A22720;color:#8a6d12;border:1px solid #C9A22740;">{{ Permissions::actionLabel($key, $a) }}</span> @endforeach</td></tr>
                                @endif
                            @endforeach
                        </table>
                    @endif
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card">
            <div class="card-header py-3"><i class="bi bi-key me-1" style="color:#C9A227;"></i>Change Password</div>
            <div class="card-body">
                <form action="{{ route('admin.profile.password') }}" method="POST" autocomplete="off">
                    @csrf @method('PUT')
                    <div class="mb-3"><label class="form-label">Current password</label>
                        <input type="password" name="current_password" class="form-control @error('current_password') is-invalid @enderror" autocomplete="current-password" required>
                        @error('current_password')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="mb-3"><label class="form-label">New password</label>
                        <input type="password" name="password" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password" required>
                        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">At least 8 characters, with letters and numbers.</div></div>
                    <div class="mb-3"><label class="form-label">Confirm new password</label>
                        <input type="password" name="password_confirmation" class="form-control" autocomplete="new-password" required></div>
                    <button class="btn btn-dark">Change Password</button>
                    <div class="form-text mt-2">You'll stay signed in here; other devices using your old password will be signed out.</div>
                </form>
            </div>
        </div>
        @if($user->isUsernameAccount())
        <div class="card">
            <div class="card-header py-3"><i class="bi bi-key me-1" style="color:#C9A227;"></i>Your 6-digit code</div>
            <div class="card-body small text-muted">You sign in with your username, your password and your 6-digit code. If you forgot the code, ask a super admin. A computer you haven't used before has to be approved by a super admin the first time.</div>
        </div>
        @else
        <div class="card">
            <div class="card-header py-3"><i class="bi bi-shield-lock me-1" style="color:#C9A227;"></i>Two-factor sign-in</div>
            <div class="card-body">
                @if($user->hasTwoFactor())
                    <p class="mb-1"><span class="badge" style="background:#16a34a20;color:#15803d;border:1px solid #16a34a40;"><i class="bi bi-check2-circle me-1"></i>On</span>
                        <span class="small text-muted ms-1">Authenticator app set up {{ $user->two_factor_confirmed_at->format('d M Y') }}</span></p>
                    <p class="small text-muted mb-3">Recovery codes left: <strong>{{ $twoFactor->recoveryCodesLeft($user) }}</strong> of {{ \App\Services\TwoFactor::RECOVERY_CODES }}.
                        @unless($twoFactor->enabled()) Two-factor sign-in is switched off for the hotel at the moment, so the code isn't asked. @endunless</p>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        @if($twoFactor->rememberDays() > 0)
                        <form action="{{ route('admin.profile.two-factor.forget') }}" method="POST" class="m-0">@csrf
                            <button class="btn btn-sm btn-outline-dark" data-confirm="Forget every remembered device? Each browser will ask for a code at the next sign-in."><i class="bi bi-laptop me-1"></i>Forget remembered devices</button>
                        </form>
                        @endif
                        <form action="{{ route('admin.profile.two-factor.codes') }}" method="POST" class="m-0">@csrf
                            <button class="btn btn-sm btn-outline-dark" data-confirm="Make new recovery codes? Your old codes stop working."><i class="bi bi-life-preserver me-1"></i>New recovery codes</button>
                        </form>
                    </div>
                    <details @if($errors->twoFactor->any()) open @endif>
                        <summary class="small fw-semibold" style="cursor:pointer;color:#8A6D12;">Got a new phone? Set up the app again</summary>
                        <form action="{{ route('admin.profile.two-factor.reset') }}" method="POST" class="mt-2" autocomplete="off">@csrf
                            <p class="small text-muted mb-2">Your current app stops working{{ $twoFactor->asks() ? ' and you scan a new QR code straight away' : '' }}.</p>
                            <div class="input-group input-group-sm">
                                <input type="password" name="current_password" class="form-control @error('current_password', 'twoFactor') is-invalid @enderror" placeholder="Your password" autocomplete="current-password" required>
                                <button class="btn btn-dark">Set up again</button>
                                @error('current_password', 'twoFactor')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        </form>
                    </details>
                @elseif($twoFactor->asks())
                    <p class="small text-muted mb-0">You'll be asked to set up an authenticator app at your next admin page.</p>
                @elseif($twoFactor->enabled())
                    <p class="small text-muted mb-0">Two-factor sign-in is on for the hotel. It isn't asked on a developer's own computer.</p>
                @else
                    <p class="small text-muted mb-0">Two-factor sign-in is off. A super admin can switch it on in Settings → Security.</p>
                @endif
            </div>
        </div>
        @endif
        <div class="text-muted small">Last login: {{ $user->last_login_at?->format('d M Y, H:i') ?? '—' }}</div>
    </div>
</div>
@endsection
