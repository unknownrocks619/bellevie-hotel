@php
    use App\Support\Permissions;
    $isEdit = $staff->exists;
    $granted = collect(old('permissions', $staff->permissions ?? []));
    $role = old('role', $staff->role === 'super_admin' ? 'super_admin' : 'staff');
@endphp
<style>
    .role-card { border:2px solid #eee; border-radius:10px; padding:.9rem 1rem; cursor:pointer; display:block; height:100%; }
    .role-card:has(input:checked) { border-color:#C9A227; background:#fffbeb; }
    /* Permission editor */
    .pm-group { border-top:1px solid #eef0f3; }
    .pm-group:first-child { border-top:0; }
    .pm-group-h { display:flex; align-items:center; justify-content:space-between; padding:.7rem 1.1rem; background:#fafbfc; }
    .pm-group-h h6 { margin:0; font-size:.72rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#8a6d12; }
    .pm-group-h button { font-size:.75rem; color:#6b7280; background:none; border:0; padding:0; }
    .pm-group-h button:hover { color:#0D1B2A; text-decoration:underline; }
    .pm-row { display:grid; grid-template-columns:minmax(180px, 1fr) auto; gap:.5rem 1rem; align-items:center; padding:.75rem 1.1rem; border-top:1px solid #f3f4f6; }
    .pm-row.off .pm-name { color:#9ca3af; }
    /* Settings tree: a row under another needs the row above it (View, or Edit for the cards of Statuses) */
    .pm-row.lvl-1 { padding-left:2.2rem; }
    .pm-row.lvl-2 { padding-left:3.5rem; }
    .pm-row.lvl-1 .pm-name::before, .pm-row.lvl-2 .pm-name::before { content:"\21B3\00a0"; color:#b8923a; font-weight:400; }
    .pm-name { font-weight:600; font-size:.9rem; color:#0D1B2A; }
    .pm-hint { font-size:.75rem; color:#6b7280; font-weight:400; }
    .pm-acts { display:flex; flex-wrap:wrap; gap:.35rem; justify-content:flex-end; align-items:center; }
    .pm-sep { width:1px; height:22px; background:#e5e7eb; margin:0 .25rem; }
    .pchip { position:relative; margin:0; }
    .pchip input { position:absolute; opacity:0; pointer-events:none; }
    .pchip span { display:inline-flex; align-items:center; gap:.35rem; height:30px; padding:0 .7rem; border:1px solid #e5e7eb; border-radius:999px; font-size:.8rem; color:#4b5563; background:#fff; cursor:pointer; user-select:none; transition:background .12s, border-color .12s; }
    .pchip span:hover { border-color:#C9A227; }
    .pchip input:checked + span { background:#C9A227; border-color:#C9A227; color:#fff; }
    .pchip input:focus-visible + span { outline:2px solid #0D1B2A; outline-offset:2px; }
    .pchip.hist input:checked + span { background:#0D1B2A; border-color:#0D1B2A; }
    .pm-extras { grid-column:1 / -1; display:flex; flex-wrap:wrap; gap:.5rem 1rem; padding:.55rem .75rem; background:#fffbeb; border:1px dashed #ecd9a0; border-radius:8px; }
    .pm-extra { display:flex; align-items:flex-start; gap:.5rem; font-size:.82rem; margin:0; cursor:pointer; flex:1 1 260px; }
    .pm-extra .form-check-input { margin-top:.15rem; flex:none; }
    .pm-extra .form-check-input:checked { background-color:#C9A227; border-color:#C9A227; }
    .pm-full { font-size:.75rem; color:#6b7280; display:flex; align-items:center; gap:.35rem; margin:0 0 0 .25rem; white-space:nowrap; cursor:pointer; }
    .pm-full .form-check-input:checked { background-color:#C9A227; border-color:#C9A227; }
    .pm-legend { display:flex; flex-wrap:wrap; gap:.4rem 1rem; font-size:.78rem; color:#6b7280; }
    @media (max-width: 767px) { .pm-row { grid-template-columns:1fr; } .pm-acts { justify-content:flex-start; } }
</style>

<div class="row">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header py-3">Account</div>
            <div class="card-body">
                <div class="mb-3"><label class="form-label">Full name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $staff->name) }}" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                @php $loginType = old('login_type', $staff->login_type ?: 'email'); @endphp
                <div class="mb-3" id="loginTypeBox"><label class="form-label">Sign in with</label>
                    <div class="row g-2">
                        <div class="col-6"><label class="role-card py-2 mb-0"><input type="radio" name="login_type" value="email" class="form-check-input me-1" @checked($loginType === 'email')> <strong>Email</strong><div class="small text-muted">Password, plus the authenticator app when two-factor is on.</div></label></div>
                        <div class="col-6"><label class="role-card py-2 mb-0" id="usernameCard"><input type="radio" name="login_type" value="username" class="form-check-input me-1" @checked($loginType === 'username')> <strong>Username</strong><div class="small text-muted">No email needed. A 6-digit code you tell them, and each new computer needs your approval.</div></label></div>
                    </div>
                    @error('login_type')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3" id="usernameBox"><label class="form-label">Username <span class="text-danger">*</span></label>
                    <input type="text" name="username" class="form-control @error('username') is-invalid @enderror" value="{{ old('username', $staff->username) }}" maxlength="30" autocapitalize="off" spellcheck="false" placeholder="e.g. rita.k">
                    @error('username')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">3 to 30 letters, numbers, dots, dashes or underscores. Not case sensitive.</div></div>
                <div class="mb-3" id="emailBox"><label class="form-label"><span id="emailLabel">Email (login)</span> <span class="text-danger" id="emailStar">*</span></label>
                    <input type="email" name="email" id="emailInput" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $staff->email) }}" @required($loginType !== 'username')>
                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text" id="emailHint" hidden>Optional contact address. It is not used to sign in.</div></div>
                <div class="mb-3"><label class="form-label">Phone</label>
                    <input type="text" name="phone" class="form-control" value="{{ old('phone', $staff->phone) }}"></div>
                <div class="mb-3"><label class="form-label">Job title</label>
                    <input type="text" name="job_title" class="form-control" value="{{ old('job_title', $staff->job_title) }}" placeholder="e.g. Front Office Manager"></div>
                @php $__accounts = \App\Models\MailAccount::orderByDesc('is_default')->orderBy('name')->get(); $__default = $__accounts->firstWhere('is_default', true); @endphp
                <div class="mb-3"><label class="form-label" for="mailAccount">Send emails from</label>
                    <select name="mail_account_id" id="mailAccount" class="form-select @error('mail_account_id') is-invalid @enderror">
                        <option value="">Default account{{ $__default ? ' (' . $__default->from_address . ')' : '' }}</option>
                        @foreach($__accounts as $acc)
                            <option value="{{ $acc->id }}" @selected((string) old('mail_account_id', $staff->mail_account_id) === (string) $acc->id) @disabled(!$acc->is_active)>{{ $acc->name }} — {{ $acc->from_address }}{{ $acc->is_active ? '' : ' (off)' }}</option>
                        @endforeach
                    </select>
                    @error('mail_account_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Used when they email a lead or guest from the admin. @if($__accounts->isEmpty())<a href="{{ route('admin.settings.index') }}#email">Add mail accounts</a> in Settings.@endif</div></div>

                @php $__landing = Permissions::landingPages(); @endphp
                <div class="mb-3"><label class="form-label" for="homeRoute">Start page after login</label>
                    <select name="home_route" id="homeRoute" class="form-select @error('home_route') is-invalid @enderror">
                        <option value="">Automatic (Dashboard, or the first section they can open)</option>
                        @foreach($__landing as $r => $label)
                            <option value="{{ $r }}" data-module="{{ Permissions::forRoute($r)[0] ?? '' }}" @selected(old('home_route', $staff->home_route) === $r)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('home_route')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text" id="homeHint">Only sections they can view are offered.</div></div>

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
        @if(!empty($withReset))@include('admin.staff._reset-password')@if($staff->isUsernameAccount())@include('admin.staff._username-login')@else @include('admin.staff._two-factor')@endif @endif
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

        @php $__icons = ['view' => 'bi-eye', 'create' => 'bi-plus-lg', 'edit' => 'bi-pencil', 'delete' => 'bi-trash', 'history' => 'bi-clock-history']; $__all = Permissions::modules(); @endphp
        <div class="card" id="permCard">
            <div class="card-header py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span>Permissions</span>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="view">View only, everywhere</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="all">Everything</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="none">Clear</button>
                </div>
            </div>
            <div class="px-3 py-2 border-bottom">
                <div class="small text-muted mb-1">Tick what this person can do in each section. A section with nothing ticked is hidden from their menu. Create, Edit and Delete include View.</div>
                <div class="pm-legend">
                    <span><i class="bi bi-eye me-1"></i>View: open the list and records</span>
                    <span><i class="bi bi-plus-lg me-1"></i>Create: add new</span>
                    <span><i class="bi bi-pencil me-1"></i>Edit: change</span>
                    <span><i class="bi bi-trash me-1"></i>Delete: remove</span>
                    <span><i class="bi bi-clock-history me-1"></i>History: see who changed what (read-only)</span>
                </div>
            </div>
            <div class="card-body p-0">
                @foreach(Permissions::MODULES as $group => $mods)
                    <div class="pm-group" data-group>
                        <div class="pm-group-h"><h6>{{ $group }}</h6><button type="button" data-group-all>Select all in this group</button></div>
                        @foreach($mods as $key => $def)
                            @php $full = $__all[$key]; $std = array_values(array_intersect(array_keys(Permissions::ACTIONS), $full['actions'])); @endphp
                            <div class="pm-row {{ !empty($def['level']) ? 'lvl-' . $def['level'] : '' }}" data-module="{{ $key }}" @if(!empty($def['parent'])) data-parent="{{ $def['parent'] }}" @endif @if(!empty($def['ceiling'])) data-ceiling @endif>
                                <div>
                                    <div class="pm-name">{{ $def['label'] }}</div>
                                    @if(!empty($def['hint']))<div class="pm-hint">{{ $def['hint'] }}</div>@endif
                                    @if(!empty($def['history_hint']))<div class="pm-hint"><i class="bi bi-clock-history"></i> History {{ $def['history_hint'] }}.</div>@endif
                                </div>
                                <div class="pm-acts">
                                    @foreach($std as $a)
                                        @if($a === Permissions::HISTORY)<span class="pm-sep" aria-hidden="true"></span>@endif
                                        <label class="pchip {{ $a === Permissions::HISTORY ? 'hist' : '' }}">
                                            <input type="checkbox" class="perm" name="permissions[]" value="{{ $key }}.{{ $a }}" data-action="{{ $a }}" @checked($granted->contains("$key.$a")) aria-label="{{ Permissions::ACTIONS[$a] }} {{ $def['label'] }}">
                                            <span><i class="bi {{ $__icons[$a] }}"></i>{{ Permissions::ACTIONS[$a] }}</span>
                                        </label>
                                    @endforeach
                                    @if(count($full['actions']) > 1)
                                    <label class="pm-full"><input type="checkbox" class="form-check-input row-toggle m-0" aria-label="Full access to {{ $def['label'] }}">Full</label>
                                    @endif
                                </div>
                                @if($full['extras'])
                                    <div class="pm-extras">
                                        @foreach($full['extras'] as $a => $x)
                                            <label class="pm-extra">
                                                <input type="checkbox" class="form-check-input perm" name="permissions[]" value="{{ $key }}.{{ $a }}" data-action="{{ $a }}" data-extra @if($key === 'settings_sections') data-viewish @endif @if($need = \App\Support\Permissions::EXTRA_NEEDS["$key.$a"] ?? null) data-needs="{{ implode('.', $need) }}" @endif @if(in_array("$key.$a", \App\Support\Permissions::STANDALONE, true)) data-alone @endif @checked($granted->contains("$key.$a"))>
                                                <span><strong>{{ $x['label'] }}</strong><br><span class="pm-hint">{{ $x['hint'] }}</span></span>
                                            </label>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endforeach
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
    // "Sign in with": username accounts have a username and an optional contact email; super admins are email-only.
    const typeRadios = [...document.querySelectorAll('input[name=login_type]')];
    const roleRadios = [...document.querySelectorAll('input[name=role]')];
    function syncType() {
        const superAdmin = roleRadios.some(r => r.checked && r.value === 'super_admin');
        const usernameRadio = typeRadios.find(r => r.value === 'username');
        if (superAdmin) { typeRadios.find(r => r.value === 'email').checked = true; }
        usernameRadio.disabled = superAdmin;
        document.getElementById('usernameCard').style.opacity = superAdmin ? .5 : 1;
        const byUsername = !superAdmin && usernameRadio.checked;
        document.getElementById('usernameBox').hidden = !byUsername;
        document.getElementById('emailLabel').textContent = byUsername ? 'Contact email (optional)' : 'Email (login)';
        document.getElementById('emailStar').hidden = byUsername;
        document.getElementById('emailHint').hidden = !byUsername;
        document.getElementById('emailInput').required = !byUsername;
    }
    typeRadios.concat(roleRadios).forEach(r => r.addEventListener('change', syncType));
    syncType();

    const rows = [...document.querySelectorAll('.pm-row[data-module]')];
    const perms = () => [...document.querySelectorAll('.perm')];
    const home = document.getElementById('homeRoute');

    function sync() {
        rows.forEach(r => {
            const boxes = [...r.querySelectorAll('.perm')];
            const t = r.querySelector('.row-toggle'); if (t) t.checked = boxes.length && boxes.every(b => b.checked);
            r.classList.toggle('off', !boxes.some(b => b.checked));
        });
        // Start page: only sections they can view.
        if (home) {
            [...home.options].forEach(o => {
                if (!o.dataset.module) return;
                const v = document.querySelector(`.perm[value="${o.dataset.module}.view"]`);
                o.disabled = !!v && !v.checked;
            });
            if (home.selectedOptions[0]?.disabled) home.value = '';
        }
    }
    const setRow = (r, on) => r.querySelectorAll('.perm').forEach(b => b.checked = on);

    // The Settings tree (rows with data-parent): ticking something ticks what it needs above it; unticking takes away what no longer has support.
    const rowOf = k => document.querySelector('.pm-row[data-module="' + k + '"]');
    const own = (r, a) => r.querySelector('.perm[data-action="' + a + '"]');
    function ensureAbove(row) {
        const pk = row.dataset.parent; const parent = pk && rowOf(pk); if (!parent) return;
        const ticked = [...row.querySelectorAll('.perm:checked')].filter(b => b.dataset.action !== 'history');
        if (!ticked.length) return;
        const changes = row.hasAttribute('data-ceiling') && ticked.some(b => b.dataset.action !== 'view');
        const need = own(parent, changes ? 'edit' : 'view'), pview = own(parent, 'view');
        if (need) need.checked = true;
        if (pview) pview.checked = true;
        ensureAbove(parent);
    }
    // A box with data-needs only counts with another row's permission (a "New: …" stock entry needs that section's Create).
    function box(value) { return perms().find(b => b.value === value); }
    function ensureNeeds() {
        document.querySelectorAll('.perm[data-needs]:checked').forEach(b => {
            const need = box(b.dataset.needs); if (!need) return;
            need.checked = true;
            const view = need.closest('.pm-row').querySelector('.perm[data-action=view]'); if (view) view.checked = true;
        });
    }
    function enforce() {
        perms().filter(b => b.dataset.needs && b.checked).forEach(b => { const need = box(b.dataset.needs); if (need && !need.checked) b.checked = false; });
        rows.forEach(r => {
            const p = r.dataset.parent && rowOf(r.dataset.parent); if (!p) return;
            const pv = own(p, 'view'), pe = own(p, 'edit');
            const noView = pv && !pv.checked, noEdit = r.hasAttribute('data-ceiling') && pe && !pe.checked;
            r.querySelectorAll('.perm').forEach(b => { if (b.dataset.action !== 'history' && (noView || (noEdit && b.dataset.action !== 'view'))) b.checked = false; });
        });
    }

    document.addEventListener('change', e => {
        const t = e.target;
        if (t.classList.contains('perm')) {
            const row = t.closest('.pm-row');
            const view = row.querySelector('.perm[data-action=view]');
            if (t.checked && !t.dataset.needs && !('alone' in t.dataset) && !['view', 'history'].includes(t.dataset.action) && view) view.checked = true;        // anything else includes View, unless it stands alone
            if (!t.checked && t.dataset.action === 'view') row.querySelectorAll('.perm:not([data-action=history])').forEach(b => { if (!b.dataset.needs && !('alone' in b.dataset)) b.checked = false; }); // no View = no access (History and stand-alone ticks stay)
            if (t.checked) { ensureAbove(row); ensureNeeds(); } else enforce();
        }
        if (t.classList.contains('row-toggle')) { const r = t.closest('.pm-row'); setRow(r, t.checked); if (t.checked) { ensureAbove(r); ensureNeeds(); } else enforce(); }
        if (t.name === 'role') roleChanged();
        sync();
    });
    document.querySelectorAll('[data-group-all]').forEach(b => b.addEventListener('click', () => {
        const rs = [...b.closest('[data-group]').querySelectorAll('.pm-row')];
        const on = !rs.every(r => [...r.querySelectorAll('.perm')].every(x => x.checked));
        rs.forEach(r => setRow(r, on)); if (on) { rs.forEach(ensureAbove); ensureNeeds(); } else enforce(); sync();
    }));

    document.querySelectorAll('[data-preset]').forEach(btn => btn.addEventListener('click', () => {
        const p = btn.dataset.preset;
        perms().forEach(b => b.checked = p === 'all' || (p === 'view' && (b.dataset.action === 'view' || b.hasAttribute('data-viewish'))));   // section ticks are views of Settings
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
