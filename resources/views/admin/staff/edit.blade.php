@extends('layouts.admin')
@section('page-title', 'Edit Staff — ' . $staff->name)
@section('content')
@error('staff')<div class="alert alert-danger">{{ $message }}</div>@enderror
<form action="{{ route('admin.staff.update', $staff) }}" method="POST" autocomplete="off">
    @csrf
    @method('PUT')
    @include('admin.staff._form', ['withReset' => true])
</form>

{{-- The Reset Password card sits in the form's left column; its fields post this form. --}}
<form action="{{ route('admin.staff.reset-password', $staff) }}" method="POST" id="staffResetForm" autocomplete="off">@csrf</form>
<form action="{{ route('admin.staff.two-factor-reset', $staff) }}" method="POST" id="staffTwoFactorForm">@csrf</form>
@if($staff->isUsernameAccount())
<form action="{{ route('admin.staff.login-code.regenerate', $staff) }}" method="POST" id="staffRegenForm">@csrf</form>
<form action="{{ route('admin.staff.unblock', $staff) }}" method="POST" id="staffUnblockForm">@csrf</form>
<form action="{{ route('admin.staff.devices.revoke-all', $staff) }}" method="POST" id="staffRevokeAllForm">@csrf</form>
@foreach($staff->devices()->where('status', 'approved')->get() as $__d)
<form action="{{ route('admin.staff.devices.revoke', [$staff, $__d]) }}" method="POST" id="staffRevoke{{ $__d->id }}">@csrf</form>
@endforeach
@endif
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
