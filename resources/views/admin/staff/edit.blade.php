@extends('layouts.admin')
@section('page-title', 'Edit Staff — ' . $staff->name)
@section('content')
@error('staff')<div class="alert alert-danger">{{ $message }}</div>@enderror
<form action="{{ route('admin.staff.update', $staff) }}" method="POST" autocomplete="off">
    @csrf
    @method('PUT')
    @include('admin.staff._form')
</form>

<div class="row">
    <div class="col-lg-4">
        <div class="card border-warning-subtle">
            <div class="card-header py-3"><i class="bi bi-key me-1" style="color:#C9A227;"></i>Reset Password</div>
            <div class="card-body">
                <p class="small text-muted">Set a new password for {{ $staff->name }} (e.g. if they forgot it). Their "remember me" logins will stop working.</p>
                <form action="{{ route('admin.staff.reset-password', $staff) }}" method="POST" autocomplete="off">
                    @csrf
                    <div class="input-group mb-2">
                        <input type="text" name="password" id="rpw" class="form-control @error('password') is-invalid @enderror" placeholder="New password" autocomplete="new-password" required>
                        <button type="button" class="btn btn-outline-secondary" id="rGen" title="Generate"><i class="bi bi-magic"></i></button>
                        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <input type="text" name="password_confirmation" id="rpw2" class="form-control mb-2" placeholder="Confirm new password" autocomplete="new-password" required>
                    <button class="btn btn-outline-dark w-100" onclick="return confirm('Reset the password for {{ addslashes($staff->name) }}?')">Reset Password</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('page_script')
<script>
document.getElementById('rGen').addEventListener('click', () => {
    const chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    const arr = new Uint32Array(12); crypto.getRandomValues(arr);
    let pw = [...arr].map(n => chars[n % chars.length]).join('');
    if (!/\d/.test(pw)) pw = pw.slice(0, -1) + '7';
    document.getElementById('rpw').value = pw; document.getElementById('rpw2').value = pw;
});
</script>
@endpush
