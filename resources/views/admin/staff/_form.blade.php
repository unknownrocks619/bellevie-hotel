@php
    use App\Support\Permissions;
    $isEdit = $staff->exists;
    $granted = collect(old('permissions', $staff->permissions ?? []));
    $role = old('role', $staff->role === 'super_admin' ? 'super_admin' : 'staff');
@endphp
<style>
    .perm-table th, .perm-table td { vertical-align:middle; text-align:center; }
    .perm-table th:first-child, .perm-table td:first-child { text-align:left; }
    .perm-table .group-row td { background:#f8f9fa; font-size:.72rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#8a6d12; }
    .perm-table .form-check-input { width:1.15rem; height:1.15rem; cursor:pointer; }
    .perm-table .form-check-input:checked { background-color:#C9A227; border-color:#C9A227; }
    .perm-table .na { color:#d1d5db; }
    .perm-table tbody tr:not(.group-row):hover td { background:#fffdf5; }
    .role-card { border:2px solid #eee; border-radius:10px; padding:.9rem 1rem; cursor:pointer; display:block; height:100%; }
    .role-card:has(input:checked) { border-color:#C9A227; background:#fffbeb; }
</style>

<div class="row">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header py-3">Account</div>
            <div class="card-body">
                <div class="mb-3"><label class="form-label">Full name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $staff->name) }}" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="mb-3"><label class="form-label">Email (login) <span class="text-danger">*</span></label>
                    <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $staff->email) }}" required>
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="mb-3"><label class="form-label">Phone</label>
                    <input type="text" name="phone" class="form-control" value="{{ old('phone', $staff->phone) }}"></div>
                <div class="mb-3"><label class="form-label">Job title</label>
                    <input type="text" name="job_title" class="form-control" value="{{ old('job_title', $staff->job_title) }}" placeholder="e.g. Front Office Manager"></div>

                @unless($isEdit)
                <hr>
                <div class="mb-3"><label class="form-label">Password <span class="text-danger">*</span></label>
                    <div class="input-group">
                        <input type="text" name="password" id="pw" class="form-control @error('password') is-invalid @enderror" autocomplete="new-password" required>
                        <button type="button" class="btn btn-outline-secondary" id="genPw" title="Generate"><i class="bi bi-magic"></i></button>
                        @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="form-text">At least 8 characters with letters and numbers.</div></div>
                <div class="mb-3"><label class="form-label">Confirm password <span class="text-danger">*</span></label>
                    <input type="text" name="password_confirmation" id="pw2" class="form-control" autocomplete="new-password" required></div>
                @endunless

                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="is_active" value="1" id="isActive" @checked(old('is_active', $staff->is_active ?? true)) @disabled($isEdit && $staff->id === auth()->id())>
                    <label class="form-check-label" for="isActive">Account active (can sign in)</label>
                    @if($isEdit && $staff->id === auth()->id())<input type="hidden" name="is_active" value="1">@endif
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card">
            <div class="card-header py-3">Role</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="role-card">
                            <input type="radio" name="role" value="staff" class="form-check-input me-2" @checked($role === 'staff') @disabled($isEdit && $staff->id === auth()->id())>
                            <strong>Staff</strong>
                            <div class="small text-muted mt-1">Only sees the menus and actions you tick below.</div>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <label class="role-card">
                            <input type="radio" name="role" value="super_admin" class="form-check-input me-2" @checked($role === 'super_admin')>
                            <strong>Super Admin</strong>
                            <div class="small text-muted mt-1">Full access, including managing staff and permissions.</div>
                        </label>
                    </div>
                </div>
                @if($isEdit && $staff->id === auth()->id())<input type="hidden" name="role" value="super_admin">@endif
            </div>
        </div>

        <div class="card" id="permCard">
            <div class="card-header py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span>Permissions</span>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="view">View everything</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="all">Select all</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="none">Clear</button>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="px-3 py-2 small text-muted border-bottom">A menu is hidden when none of its boxes are ticked. Ticking Create, Edit or Delete also grants View.</div>
                <div class="table-responsive">
                <table class="table perm-table mb-0">
                    <thead>
                        <tr>
                            <th>Section</th>
                            @foreach(Permissions::ACTIONS as $a => $label)
                                <th style="width:90px;">
                                    <div>{{ $label }}</div>
                                    <input type="checkbox" class="form-check-input col-toggle mt-1" data-action="{{ $a }}" title="Toggle {{ $label }} for all">
                                </th>
                            @endforeach
                            <th style="width:70px;">All</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach(Permissions::MODULES as $group => $mods)
                        <tr class="group-row"><td colspan="{{ count(Permissions::ACTIONS) + 2 }}">{{ $group }}</td></tr>
                        @foreach($mods as $key => $def)
                            <tr data-module="{{ $key }}">
                                <td>{{ $def['label'] }}</td>
                                @foreach(Permissions::ACTIONS as $a => $label)
                                    <td>
                                        @if(in_array($a, $def['actions'], true))
                                            <input type="checkbox" class="form-check-input perm" name="permissions[]" value="{{ $key }}.{{ $a }}" data-action="{{ $a }}" @checked($granted->contains("$key.$a")) aria-label="{{ $label }} {{ $def['label'] }}">
                                        @else
                                            <span class="na" title="Not applicable">—</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td><input type="checkbox" class="form-check-input row-toggle" aria-label="All {{ $def['label'] }}"></td>
                            </tr>
                        @endforeach
                    @endforeach
                    </tbody>
                </table>
                </div>
            </div>
        </div>
        <div class="card d-none" id="superNote"><div class="card-body text-muted"><i class="bi bi-shield-check me-1" style="color:#C9A227;"></i>Super admins have every permission — no need to tick anything.</div></div>

        <div class="d-flex gap-2 mb-4">
            <button type="submit" class="btn text-white" style="background:#C9A227;border:none;"><i class="bi bi-check-lg me-1"></i>{{ $isEdit ? 'Save Changes' : 'Create Staff Account' }}</button>
            <a href="{{ route('admin.staff.index') }}" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </div>
</div>

@push('page_script')
<script>
(function () {
    const rows = [...document.querySelectorAll('tr[data-module]')];
    const perms = () => [...document.querySelectorAll('.perm')];

    function sync() {
        rows.forEach(r => {
            const boxes = [...r.querySelectorAll('.perm')];
            r.querySelector('.row-toggle').checked = boxes.length && boxes.every(b => b.checked);
        });
        document.querySelectorAll('.col-toggle').forEach(c => {
            const boxes = perms().filter(b => b.dataset.action === c.dataset.action);
            c.checked = boxes.length && boxes.every(b => b.checked);
        });
    }

    document.addEventListener('change', e => {
        const t = e.target;
        if (t.classList.contains('perm')) {
            const view = t.closest('tr').querySelector('.perm[data-action=view]');
            if (t.checked && t.dataset.action !== 'view' && view) view.checked = true;     // any action implies view
            if (!t.checked && t.dataset.action === 'view') t.closest('tr').querySelectorAll('.perm').forEach(b => b.checked = false); // no view = no access
        }
        if (t.classList.contains('row-toggle')) t.closest('tr').querySelectorAll('.perm').forEach(b => b.checked = t.checked);
        if (t.classList.contains('col-toggle')) {
            perms().filter(b => b.dataset.action === t.dataset.action).forEach(b => {
                b.checked = t.checked;
                const view = b.closest('tr').querySelector('.perm[data-action=view]');
                if (t.checked && view) view.checked = true;
                if (!t.checked && t.dataset.action === 'view') b.closest('tr').querySelectorAll('.perm').forEach(x => x.checked = false);
            });
        }
        if (t.name === 'role') roleChanged();
        sync();
    });

    document.querySelectorAll('[data-preset]').forEach(btn => btn.addEventListener('click', () => {
        const p = btn.dataset.preset;
        perms().forEach(b => b.checked = p === 'all' || (p === 'view' && b.dataset.action === 'view'));
        sync();
    }));

    function roleChanged() {
        const sa = document.querySelector('input[name=role][value=super_admin]').checked;
        document.getElementById('permCard').classList.toggle('d-none', sa);
        document.getElementById('superNote').classList.toggle('d-none', !sa);
    }
    roleChanged();
    sync();

    const gen = document.getElementById('genPw');
    if (gen) gen.addEventListener('click', () => {
        const chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        const arr = new Uint32Array(12); crypto.getRandomValues(arr);
        let pw = [...arr].map(n => chars[n % chars.length]).join('');
        if (!/\d/.test(pw)) pw = pw.slice(0, -1) + '7';
        document.getElementById('pw').value = pw; document.getElementById('pw2').value = pw;
    });
})();
</script>
@endpush
