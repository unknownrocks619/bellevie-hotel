@extends('layouts.admin')
@section('page-title', 'Staffs')
@section('page-actions')
    <a href="{{ route('admin.staff.create') }}" class="btn text-white" style="background:#C9A227;border:none;"><i class="bi bi-person-plus me-1"></i>Add Staff</a>
@endsection
@section('content')
<style>
    .avatar { width:40px; height:40px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:600; font-size:.85rem; flex:0 0 40px; }
    .perm-pill { display:inline-block; font-size:.72rem; padding:.12rem .5rem; border-radius:20px; background:#f3f4f6; color:#374151; margin:0 .2rem .2rem 0; }
</style>

@error('staff')<div class="alert alert-danger">{{ $message }}</div>@enderror

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <form data-ajax-list class="d-flex gap-2" method="GET">
        <input type="text" name="search" class="form-control form-control-sm" placeholder="Search name, email or username…" value="{{ request('search') }}" style="width:240px;">
        <select name="status" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
            <option value="">All</option>
            <option value="active" @selected(request('status') === 'active')>Active</option>
            <option value="inactive" @selected(request('status') === 'inactive')>Deactivated</option>
        </select>
        <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i></button>
    </form>
</div>

<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>Staff member</th><th>Role</th><th>Access</th><th>Last login</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
            @forelse($staff as $u)
                @php
                    $mods = collect($u->permissions ?? [])->map(fn($p) => explode('.', $p)[0])->unique();
                    $labels = $mods->map(fn($m) => \App\Support\Permissions::modules()[$m]['label'] ?? $m);
                @endphp
                <tr class="{{ $u->is_active ? '' : 'opacity-50' }}">
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <div class="avatar" style="background:{{ $u->isSuperAdmin() ? '#0D1B2A' : '#C9A2271f' }};color:{{ $u->isSuperAdmin() ? '#C9A227' : '#8a6d12' }};">{{ $u->initials }}</div>
                            <div>
                                <div class="fw-semibold">{{ $u->name }} @if($u->id === auth()->id())<span class="badge bg-light text-dark border ms-1">You</span>@endif</div>
                                <div class="small text-muted">@if($u->isUsernameAccount())<span class="badge bg-light text-dark border">Username</span> {{ $u->username }}@else{{ $u->email }}@endif{{ $u->job_title ? ' · ' . $u->job_title : '' }}</div>
                            </div>
                        </div>
                    </td>
                    <td>
                        @if($u->isSuperAdmin())
                            <span class="badge" style="background:#0D1B2A;"><i class="bi bi-shield-check me-1"></i>Super Admin</span>
                        @else
                            <span class="badge" style="background:#C9A22720;color:#8a6d12;border:1px solid #C9A22740;">{{ $u->role_label }}</span>
                        @endif
                    </td>
                    <td style="max-width:360px;">
                        @if($u->isSuperAdmin())
                            <span class="small text-muted">Full access to everything</span>
                        @elseif($labels->isEmpty())
                            <span class="small text-danger"><i class="bi bi-exclamation-circle"></i> No permissions — sees only the dashboard</span>
                        @else
                            <div class="small text-muted mb-1">{{ $mods->count() }} of {{ $moduleCount }} sections</div>
                            @foreach($labels->take(5) as $l)<span class="perm-pill">{{ $l }}</span>@endforeach
                            @if($labels->count() > 5)<span class="perm-pill">+{{ $labels->count() - 5 }} more</span>@endif
                        @endif
                    </td>
                    <td class="small text-muted">{{ $u->last_login_at?->diffForHumans() ?? 'Never' }}</td>
                    <td>
                        @if($u->isBlocked())<span class="badge bg-danger">Blocked</span>@elseif($u->is_active)<span class="badge bg-success-subtle text-success-emphasis">Active</span>@else<span class="badge bg-secondary">Deactivated</span>@endif
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('admin.staff.edit', $u) }}" class="btn btn-sm btn-outline-secondary" title="Edit & permissions"><i class="bi bi-pencil"></i></a>
                        @if($u->id !== auth()->id())
                            <form action="{{ route('admin.staff.toggle', $u) }}" method="POST" class="d-inline">@csrf
                                <button class="btn btn-sm btn-outline-secondary" title="{{ $u->is_active ? 'Deactivate' : 'Activate' }}"><i class="bi {{ $u->is_active ? 'bi-pause-circle' : 'bi-play-circle' }}"></i></button>
                            </form>
                            <form action="{{ route('admin.staff.destroy', $u) }}" method="POST" class="d-inline" data-confirm="Remove {{ $u->name }}? Their leads will become unassigned.">@csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" title="Remove"><i class="bi bi-trash"></i></button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-muted py-5">No staff found.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div>
</div>
@endsection
