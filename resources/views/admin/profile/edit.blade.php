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
                    <div class="mb-3"><label class="form-label">Email (login)</label>
                        <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $user->email) }}" required>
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
        <div class="text-muted small">Last login: {{ $user->last_login_at?->format('d M Y, H:i') ?? '—' }}</div>
    </div>
</div>
@endsection
