{{-- Reset password card, shown in the left column of the edit form. Its fields belong to #staffResetForm
     (outside the main form, see edit.blade.php) through the form attribute, so the two never mix. --}}
<div class="card border-warning-subtle mt-3">
    <div class="card-header py-3"><i class="bi bi-key me-1" style="color:#C9A227;"></i>Reset Password</div>
    <div class="card-body">
        <p class="small text-muted">Set a new password for {{ $staff->name }} (e.g. if they forgot it). Their "remember me" logins will stop working.</p>
        <div class="input-group mb-2">
            <input type="text" name="password" id="rpw" form="staffResetForm" class="form-control @error('password') is-invalid @enderror" placeholder="New password" autocomplete="new-password" required>
            <button type="button" class="btn btn-outline-secondary" id="rGen" title="Generate"><i class="bi bi-magic"></i></button>
            @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <input type="text" name="password_confirmation" id="rpw2" form="staffResetForm" class="form-control mb-2" placeholder="Confirm new password" autocomplete="new-password" required>
        <button type="submit" form="staffResetForm" class="btn btn-outline-dark w-100" data-confirm="Reset the password for {{ $staff->name }}?">Reset Password</button>
    </div>
</div>
