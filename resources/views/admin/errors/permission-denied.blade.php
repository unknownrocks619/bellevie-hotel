@extends('layouts.admin')
@section('page-title', 'Permission Denied')
@section('content')
<div class="d-flex align-items-center justify-content-center" style="min-height:60vh;">
    <div class="text-center" style="max-width:460px;">
        <div class="mx-auto mb-4 d-flex align-items-center justify-content-center"
             style="width:88px;height:88px;border-radius:50%;background:#C9A2271a;">
            <i class="bi bi-shield-lock" style="font-size:2.4rem;color:#C9A227;"></i>
        </div>
        <h2 class="mb-2" style="color:#0D1B2A;">Permission denied</h2>
        <p class="text-muted mb-1">You don't have permission to open this page or perform this action.</p>
        <p class="small mb-4" style="color:#8a6d12;">Required: <strong>{{ $needed }}</strong></p>
        <p class="small text-muted mb-4">If you need access, ask a super admin to update your permissions under <em>Staffs</em>.</p>
        <div class="d-flex gap-2 justify-content-center">
            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : auth()->user()->homeUrl() }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Go back</a>
            <a href="{{ auth()->user()->homeUrl() }}" class="btn text-white" style="background:#C9A227;border:none;">My start page</a>
        </div>
    </div>
</div>
@endsection
