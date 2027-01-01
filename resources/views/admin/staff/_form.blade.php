@php
    use App\Support\Permissions;
    use Illuminate\Support\Str;
    $isEdit = $staff->exists;
    $granted = collect(old('permissions', $staff->permissions ?? []));
    $role = old('role', $staff->role === 'super_admin' ? 'super_admin' : 'staff');
    $__all = Permissions::modules();
    $__icons = ['view' => 'bi-eye', 'create' => 'bi-plus-lg', 'edit' => 'bi-pencil', 'delete' => 'bi-trash', 'history' => 'bi-clock-history'];
    $__deptGroup = $__all['inventory_stock']['group'];
    $__mine = collect(old('departments', $isEdit ? $staff->departments->modelKeys() : []))->map(fn ($v) => (int) $v);
    // Which tab and which area to open on: wherever the thing to look at is.
    $__permErrors = collect($errors->keys())->filter(fn ($k) => preg_match('/^(departments|permissions|role)(\.|$)/', $k));
    $__acctErrors = collect($errors->keys())->diff($__permErrors)->reject(fn ($k) => $k === 'staff');
    $__tab = $__acctErrors->isNotEmpty() ? 'account'
        : ($__permErrors->isNotEmpty() ? 'permissions' : (session('success') || !$isEdit ? 'account' : 'permissions'));
    $__area = $errors->has('departments') || $errors->has('departments.*') ? $__deptGroup : array_key_first(Permissions::MODULES);
@endphp
<style>
    .role-card { border:2px solid #eee; border-radius:10px; padding:.9rem 1rem; cursor:pointer; display:block; height:100%; }
    .role-card:has(input:checked) { border-color:#C9A227; background:#fffbeb; }
    .pm-wrap { padding-bottom:80px; }
    /* Tabs */
    .pm-tabs { display:flex; flex-wrap:wrap; gap:4px; border-bottom:1px solid #DDE2E8; margin:0 0 20px; }
    .pm-tab { border:0; background:none; padding:10px 18px; font-weight:600; font-size:.9rem; color:#4B5563; border-bottom:3px solid transparent; margin-bottom:-1px; }
    .pm-tab.on { color:#0D1B2A; border-bottom-color:#C9A227; }
    .pm-tab .pm-err { display:inline-block; width:8px; height:8px; border-radius:50%; background:#dc3545; margin-left:6px; vertical-align:middle; }
    .pm-sidecards > .card:first-child { margin-top:0 !important; }
    /* Toolbar */
    .pm-tools { display:flex; flex-wrap:wrap; gap:10px 14px; align-items:center; padding:14px 16px; border-bottom:1px solid #e9ecef; }
    .pm-search { position:relative; flex:1 1 260px; max-width:420px; }
    .pm-search i { position:absolute; left:11px; top:50%; transform:translateY(-50%); color:#9ca3af; }
    .pm-search input { width:100%; border:1.5px solid #CBD2DA; border-radius:9px; padding:8px 12px 8px 34px; font-size:.9rem; }
    .pm-search input:focus { outline:none; border-color:#C9A227; }
    .pm-onlybox { font-size:.82rem; color:#4B5563; display:flex; align-items:center; gap:6px; margin:0; cursor:pointer; }
    .pm-presets { margin-left:auto; display:flex; gap:6px; flex-wrap:wrap; }
    .pm-intro { padding:8px 16px; font-size:.8rem; color:#6b7280; border-bottom:1px solid #e9ecef; }
    /* Side list + areas */
    .pm-layout { display:grid; grid-template-columns:210px minmax(0, 1fr); min-height:420px; }
    .pm-areas { border-right:1px solid #e9ecef; padding:10px 8px; background:#fafbfc; }
    .pm-areas-in { position:sticky; top:76px; }
    .pm-areabtn { display:flex; width:100%; align-items:center; gap:8px; border:0; background:none; text-align:left; padding:9px 10px; border-radius:8px; font-size:.88rem; font-weight:600; color:#374151; }
    .pm-areabtn:hover { background:#f1f3f5; }
    .pm-areabtn.on { background:#0D1B2A; color:#fff; }
    .pm-count { margin-left:auto; font-size:.68rem; font-weight:700; border-radius:99px; padding:2px 7px; background:#e9ecef; color:#6b7280; white-space:nowrap; }
    .pm-count.has { background:#f6ecc8; color:#6f5608; }
    .pm-areabtn.on .pm-count.has { background:#C9A227; color:#fff; }
    .pm-areahead { display:flex; align-items:center; justify-content:space-between; gap:10px; padding:10px 18px; background:#fafbfc; border-bottom:1px solid #eef0f3; }
    .pm-areahead h6 { margin:0; font-size:.72rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#8a6d12; }
    .pm-areahead button { border:0; background:none; font-size:.78rem; color:#6b7280; text-decoration:underline; }
    .pm-empty { padding:3rem 1rem; text-align:center; color:#6b7280; }
    /* One section */
    .pm-row { padding:.75rem 1.1rem; border-bottom:1px solid #f3f4f6; }
    .pm-row.off .pm-name { color:#9ca3af; }
    /* Settings tree: a row under another needs the row above it (View, or Edit for the cards of Statuses) */
    .pm-row.lvl-1 { padding-left:2.4rem; }
    .pm-row.lvl-2 { padding-left:3.7rem; }
    .pm-row.lvl-1 .pm-name::before, .pm-row.lvl-2 .pm-name::before { content:"\21B3\00a0"; color:#b8923a; font-weight:400; }
    .pm-top { display:flex; flex-wrap:wrap; gap:.5rem 1rem; align-items:center; justify-content:space-between; }
    .pm-about { flex:1 1 220px; }
    .pm-name { font-weight:600; font-size:.9rem; color:#0D1B2A; }
    .pm-hint { font-size:.75rem; color:#6b7280; font-weight:400; }
    .pm-acts { display:flex; flex-wrap:wrap; gap:.35rem; align-items:center; }
    .pm-sep { width:1px; height:22px; background:#e5e7eb; margin:0 .25rem; }
    .pchip { position:relative; margin:0; }
    .pchip input { position:absolute; opacity:0; pointer-events:none; }
    .pchip span { display:inline-flex; align-items:center; gap:.35rem; height:30px; padding:0 .7rem; border:1px solid #e5e7eb; border-radius:999px; font-size:.8rem; color:#4b5563; background:#fff; cursor:pointer; user-select:none; transition:background .12s, border-color .12s; }
    .pchip span:hover { border-color:#C9A227; }
    .pchip input:checked + span { background:#C9A227; border-color:#C9A227; color:#fff; }
    .pchip input:focus-visible + span { outline:2px solid #0D1B2A; outline-offset:2px; }
    .pchip.hist input:checked + span { background:#0D1B2A; border-color:#0D1B2A; }
    .pm-full { font-size:.75rem; color:#6b7280; display:flex; align-items:center; gap:.35rem; margin:0 0 0 .25rem; white-space:nowrap; cursor:pointer; }
    .pm-full .form-check-input:checked, .pm-extra .form-check-input:checked, .pm-dept .form-check-input:checked { background-color:#C9A227; border-color:#C9A227; }
    .pm-more { border:1px dashed #ddc87f; background:#fffdf5; color:#6f5608; border-radius:8px; font-size:.78rem; font-weight:600; padding:5px 11px; margin-top:8px; }
    .pm-more i { display:inline-block; transition:transform .15s; }
    .pm-more.open i { transform:rotate(90deg); }
    .pm-extras { display:grid; grid-template-columns:repeat(auto-fill, minmax(260px, 1fr)); gap:.5rem 1rem; margin-top:8px; padding:.55rem .75rem; background:#fffbeb; border:1px dashed #ecd9a0; border-radius:8px; }
    .pm-extra { display:flex; align-items:flex-start; gap:.5rem; font-size:.82rem; margin:0; cursor:pointer; }
    .pm-extra .form-check-input { margin-top:.15rem; flex:none; }
    .pm-extras[hidden], .pm-extra[hidden] { display:none; }
    /* Departments */
    .pm-dept { margin:14px 18px; border:1.5px solid #C9A227; background:#fffbeb; border-radius:10px; padding:14px 16px; }
    .pm-dept .form-check-label { font-weight:700; font-size:.9rem; color:#0D1B2A; }
    .pm-depts { display:flex; flex-wrap:wrap; gap:8px; margin-top:10px; }
    .pm-dept.off .pm-depts, .pm-dept.off .pm-deptnote { opacity:.45; pointer-events:none; }
    mark.pm-mark, .pm-hl mark { background:#ffe89a; padding:0; color:inherit; }
    /* Save bar, always in reach */
    .pm-save { position:fixed; left:var(--sidebar-width); right:0; bottom:0; z-index:450; display:flex; flex-wrap:wrap; gap:8px 12px; align-items:center; padding:12px 2rem; background:#fff; border-top:1px solid #DDE2E8; box-shadow:0 -4px 14px rgba(13,27,42,.07); }
    html.sb-collapsed .pm-save { left:0; }
    @media (max-width: 991px) {
        .pm-layout { grid-template-columns:minmax(0, 1fr); }
        .pm-areas { border-right:0; border-bottom:1px solid #e9ecef; }
        .pm-areas-in { position:static; display:flex; flex-wrap:wrap; gap:6px; }
        .pm-areabtn { width:auto; border:1px solid #e5e7eb; background:#fff; border-radius:99px; padding:5px 11px; font-size:.8rem; }
        .pm-presets { margin-left:0; }
    }
    @media (max-width: 768px) { .pm-save { left:0; padding:10px 1rem; } }
</style>

<div class="pm-wrap" id="staffEditor" data-start-tab="{{ $__tab }}">
    <div class="pm-tabs">
        <button type="button" class="pm-tab {{ $__tab === 'account' ? 'on' : '' }}" data-tab="account">Account &amp; sign-in @if($__acctErrors->isNotEmpty())<span class="pm-err" title="Something here needs fixing"></span>@endif</button>
        <button type="button" class="pm-tab {{ $__tab === 'permissions' ? 'on' : '' }}" data-tab="permissions">Role &amp; permissions @if($__permErrors->isNotEmpty())<span class="pm-err" title="Something here needs fixing"></span>@endif</button>
    </div>

    <div data-pane="account" @if($__tab !== 'account') hidden @endif>
        <div class="row">
            <div class="col-lg-7 col-xxl-6">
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
            </div>
            @if(!empty($withReset))
            <div class="col-lg-5 col-xxl-4 pm-sidecards">
                @include('admin.staff._reset-password')@if($staff->isUsernameAccount())@include('admin.staff._username-login')@else @include('admin.staff._two-factor')@endif
            </div>
            @endif
        </div>
    </div>

    <div data-pane="permissions" @if($__tab !== 'permissions') hidden @endif>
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
            <div class="pm-tools">
                <div class="pm-search"><i class="bi bi-search"></i><input type="search" id="permSearch" placeholder="Find a permission, e.g. refund, invoice, stock" aria-label="Find a permission" autocomplete="off"></div>
                <label class="pm-onlybox"><input type="checkbox" class="form-check-input m-0" id="permOnly"> Show only what is ticked</label>
                <div class="pm-presets">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="view">View only, everywhere</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="all">Everything</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-preset="none">Clear</button>
                </div>
            </div>
            <div class="pm-intro">Tick what this person can do in each section. A section with nothing ticked is hidden from their menu. Create, Edit and Delete include View.</div>
            <div class="pm-layout">
                <nav class="pm-areas" aria-label="Areas">
                    <div class="pm-areas-in">
                        @foreach(Permissions::MODULES as $group => $mods)
                            <button type="button" class="pm-areabtn {{ $group === $__area ? 'on' : '' }}" data-area-button="{{ $group }}">{{ $group }}<span class="pm-count">0 / {{ count($mods) }}</span></button>
                        @endforeach
                    </div>
                </nav>
                <div>
                    @foreach(Permissions::MODULES as $group => $mods)
                        <section class="pm-area" data-area="{{ $group }}" @if($group !== $__area) hidden @endif>
                            <div class="pm-areahead"><h6>{{ $group }}</h6><button type="button" data-area-all>Select all in {{ $group }}</button></div>
                            @if($group === $__deptGroup)
                                @php $__limit = $__all['inventory_stock']['extras']['own_departments']; @endphp
                                <div class="pm-dept" id="deptBox" data-search="{{ Str::lower($__limit['label'] . ' ' . $__limit['hint'] . ' ' . $departments->pluck('name')->implode(' ')) }}">
                                    <div class="form-check form-switch">
                                        <input type="checkbox" class="form-check-input" id="ownDepts" name="permissions[]" value="inventory_stock.own_departments" data-restriction @checked($granted->contains('inventory_stock.own_departments'))>
                                        <label class="form-check-label pm-hl" for="ownDepts">{{ $__limit['label'] }}</label>
                                    </div>
                                    <div class="pm-hint pm-hl">{{ $__limit['hint'] }}</div>
                                    <input type="hidden" name="departments[]" value="">
                                    <div class="pm-depts">
                                        @forelse($departments as $dept)
                                            <label class="pchip"><input type="checkbox" name="departments[]" value="{{ $dept->id }}" @checked($__mine->contains($dept->id))><span><i class="bi bi-diagram-3"></i>{{ $dept->name }}{{ $dept->is_active ? '' : ' (off)' }}</span></label>
                                        @empty
                                            <span class="pm-hint">There are no departments yet. Add them under Inventory → Setup.</span>
                                        @endforelse
                                    </div>
                                    <div class="pm-hint pm-deptnote mt-2">A person can be in several departments.</div>
                                    @error('departments')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                                </div>
                            @endif
                            @foreach($mods as $key => $def)
                                @php
                                    $full = $__all[$key];
                                    $std = array_values(array_intersect(array_keys(Permissions::ACTIONS), $full['actions']));
                                    $extras = array_diff_key($full['extras'], $key === 'inventory_stock' ? ['own_departments' => true] : []);
                                    $words = [$def['label'], $def['hint'] ?? '', isset($def['history_hint']) ? 'History ' . $def['history_hint'] : ''];
                                    foreach ($extras as $x) { array_push($words, $x['label'], $x['hint']); }
                                    $on = collect(array_keys($extras))->filter(fn ($a) => $granted->contains("$key.$a"))->count();
                                @endphp
                                <div class="pm-row {{ !empty($def['level']) ? 'lvl-' . $def['level'] : '' }}" data-module="{{ $key }}" data-search="{{ Str::lower(implode(' ', $words)) }}" @if(!empty($def['parent'])) data-parent="{{ $def['parent'] }}" @endif @if(!empty($def['ceiling'])) data-ceiling @endif>
                                    <div class="pm-top">
                                        <div class="pm-about">
                                            <div class="pm-name pm-hl">{{ $def['label'] }}</div>
                                            @if(!empty($def['hint']))<div class="pm-hint pm-hl">{{ $def['hint'] }}</div>@endif
                                            @if(!empty($def['history_hint']))<div class="pm-hint"><i class="bi bi-clock-history"></i> <span class="pm-hl">History {{ $def['history_hint'] }}.</span></div>@endif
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
                                    </div>
                                    @if($extras)
                                        <button type="button" class="pm-more" aria-expanded="false"><i class="bi bi-chevron-right"></i> <span>{{ count($extras) }} more {{ Str::plural('option', count($extras)) }} · {{ $on }} ticked</span></button>
                                        <div class="pm-extras" hidden>
                                            @foreach($extras as $a => $x)
                                                <label class="pm-extra" data-search="{{ Str::lower($x['label'] . ' ' . $x['hint']) }}">
                                                    <input type="checkbox" class="form-check-input perm" name="permissions[]" value="{{ $key }}.{{ $a }}" data-action="{{ $a }}" data-extra @if($key === 'settings_sections') data-viewish @endif @if($need = Permissions::EXTRA_NEEDS["$key.$a"] ?? null) data-needs="{{ implode('.', $need) }}" @endif @if(in_array("$key.$a", Permissions::STANDALONE, true)) data-alone @endif @if(in_array($a, Permissions::RESTRICTIONS, true)) data-restriction @endif @checked($granted->contains("$key.$a"))>
                                                    <span><strong class="pm-hl">{{ $x['label'] }}</strong><br><span class="pm-hint pm-hl">{{ $x['hint'] }}</span></span>
                                                </label>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </section>
                    @endforeach
                    <div class="pm-empty" id="permEmpty" hidden>Nothing matches.</div>
                </div>
            </div>
        </div>
        <div class="card d-none" id="superNote"><div class="card-body text-muted"><i class="bi bi-shield-check me-1" style="color:#C9A227;"></i>Super admins have every permission — no need to tick anything.</div></div>
    </div>

    <div class="pm-save">
        <button type="submit" class="btn text-white" style="background:#C9A227;border:none;"><i class="bi bi-check-lg me-1"></i>{{ $isEdit ? 'Save Changes' : 'Create Staff Account' }}</button>
        <a href="{{ route('admin.staff.index') }}" class="btn btn-outline-secondary">Cancel</a>
        <span class="text-muted small" id="permTotal"></span>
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

    // ── Tabs ───
    const editor = document.getElementById('staffEditor');
    const panes = [...editor.querySelectorAll('[data-pane]')], tabs = [...editor.querySelectorAll('[data-tab]')];
    const total = document.getElementById('permTotal');
    const isSuper = () => document.querySelector('input[name=role][value=super_admin]').checked;
    function showTab(name) {
        tabs.forEach(t => t.classList.toggle('on', t.dataset.tab === name));
        panes.forEach(p => p.hidden = p.dataset.pane !== name);
        total.hidden = name !== 'permissions' || isSuper();
    }
    tabs.forEach(t => t.addEventListener('click', () => showTab(t.dataset.tab)));
    // A field the browser refuses may be on the tab that is not open: open it, or nothing seems to happen.
    let opening = false;
    editor.closest('form').addEventListener('invalid', e => {
        const pane = e.target.closest('[data-pane]');
        if (!pane || opening) return;
        opening = true;
        showTab(pane.dataset.pane);
        setTimeout(() => opening = false);
    }, true);

    // ── Permissions ───
    const rows = [...editor.querySelectorAll('.pm-row[data-module]')];
    const areas = [...editor.querySelectorAll('.pm-area')];
    const areaButtons = new Map([...editor.querySelectorAll('[data-area-button]')].map(b => [b.dataset.areaButton, b]));
    const perms = () => [...editor.querySelectorAll('.perm')];
    const grantable = r => [...r.querySelectorAll('.perm:not([data-restriction])')];
    const home = document.getElementById('homeRoute');
    const search = document.getElementById('permSearch'), only = document.getElementById('permOnly');
    const ownDepts = document.getElementById('ownDepts'), deptBox = document.getElementById('deptBox');
    const highlighted = [...editor.querySelectorAll('.pm-hl')];
    highlighted.forEach(el => el.dataset.text = el.textContent);
    let area = (editor.querySelector('.pm-areabtn.on') || editor.querySelector('[data-area-button]')).dataset.areaButton;

    function highlight(q) {
        highlighted.forEach(el => {
            const text = el.dataset.text, at = q ? text.toLowerCase().indexOf(q) : -1;
            if (at < 0) { el.textContent = text; return; }
            const mark = document.createElement('mark');
            mark.textContent = text.slice(at, at + q.length);
            el.replaceChildren(text.slice(0, at), mark, text.slice(at + q.length));
        });
    }

    /** What is on show: one area, or every match while searching or showing only the ticked ones. */
    function draw() {
        const q = search.value.trim().toLowerCase(), filtering = q !== '' || only.checked;
        areas.forEach(section => {
            let shown = 0;
            section.querySelectorAll('.pm-row').forEach(row => {
                row.hidden = !row.dataset.search.includes(q) || (only.checked && !row.querySelector('.perm:checked'));
                if (!row.hidden) shown++;
                const box = row.querySelector('.pm-extras');
                if (!box) return;
                const extras = [...box.querySelectorAll('.pm-extra')];
                const hits = q ? extras.filter(x => x.dataset.search.includes(q)) : [];
                extras.forEach(x => x.hidden = hits.length > 0 && !hits.includes(x));
                const open = hits.length > 0 || row.classList.contains('open');
                box.hidden = !open;
                const more = row.querySelector('.pm-more');
                more.classList.toggle('open', open);
                more.setAttribute('aria-expanded', open);
            });
            const dept = section.querySelector('.pm-dept');
            if (dept) {
                dept.hidden = !dept.dataset.search.includes(q) || (only.checked && !ownDepts.checked);
                if (!dept.hidden) shown++;
            }
            section.hidden = filtering ? !shown : section.dataset.area !== area;
        });
        areaButtons.forEach((b, name) => b.classList.toggle('on', !filtering && name === area));
        document.getElementById('permEmpty').hidden = areas.some(s => !s.hidden);
        highlight(q);
    }

    /** Ticks changed: counts, "Full" boxes, greyed names, the department box and the start page list. */
    function sync() {
        let used = 0;
        areas.forEach(section => {
            const list = [...section.querySelectorAll('.pm-row')];
            const on = list.filter(r => r.querySelector('.perm:checked')).length;
            used += on;
            const badge = areaButtons.get(section.dataset.area).querySelector('.pm-count');
            badge.textContent = on + ' / ' + list.length;
            badge.classList.toggle('has', on > 0);
        });
        total.textContent = used + ' of ' + rows.length + ' sections have something ticked';
        rows.forEach(r => {
            const boxes = grantable(r);
            const t = r.querySelector('.row-toggle'); if (t) t.checked = boxes.length && boxes.every(b => b.checked);
            r.classList.toggle('off', !r.querySelector('.perm:checked'));
            const extras = [...r.querySelectorAll('.pm-extra .perm')];
            if (extras.length) r.querySelector('.pm-more span').textContent = extras.length + ' more option' + (extras.length > 1 ? 's' : '') + ' · ' + extras.filter(b => b.checked).length + ' ticked';
        });
        const none = !deptBox.querySelector('input[name="departments[]"]:checked');
        const note = deptBox.querySelector('.pm-deptnote');
        deptBox.classList.toggle('off', !ownDepts.checked);
        note.textContent = ownDepts.checked && none ? 'Choose at least one department.' : 'A person can be in several departments.';
        note.classList.toggle('text-danger', ownDepts.checked && none);
        // Start page: only sections they can view.
        if (home) {
            [...home.options].forEach(o => {
                if (!o.dataset.module) return;
                const v = editor.querySelector(`.perm[value="${o.dataset.module}.view"]`);
                o.disabled = !!v && !v.checked;
            });
            if (home.selectedOptions[0]?.disabled) home.value = '';
        }
    }
    const setRow = (r, on) => grantable(r).forEach(b => b.checked = on);

    // The Settings tree (rows with data-parent): ticking something ticks what it needs above it; unticking takes away what no longer has support.
    const rowOf = k => editor.querySelector('.pm-row[data-module="' + k + '"]');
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
        editor.querySelectorAll('.perm[data-needs]:checked').forEach(b => {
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

    editor.addEventListener('change', e => {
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
        if (t === only) draw();
    });
    editor.addEventListener('click', e => {
        const b = e.target.closest('button');
        if (!b) return;
        if (b.dataset.areaButton) { area = b.dataset.areaButton; search.value = ''; only.checked = false; draw(); }
        if (b.classList.contains('pm-more')) { b.closest('.pm-row').classList.toggle('open'); draw(); }
        if (b.hasAttribute('data-area-all')) {
            const list = [...b.closest('.pm-area').querySelectorAll('.pm-row')];
            const on = !list.every(r => grantable(r).every(x => x.checked));
            list.forEach(r => setRow(r, on)); if (on) { list.forEach(ensureAbove); ensureNeeds(); } else enforce();
            sync();
        }
        if (b.dataset.preset) {
            const p = b.dataset.preset;
            // "View only" and "Everything" give; they never switch on something that takes away. "Clear" clears it all.
            perms().filter(x => p === 'none' || !('restriction' in x.dataset))
                .forEach(x => x.checked = p === 'all' || (p === 'view' && (x.dataset.action === 'view' || x.hasAttribute('data-viewish'))));   // section ticks are views of Settings
            if (p === 'none') ownDepts.checked = false;
            sync();
        }
    });
    search.addEventListener('input', draw);
    search.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });   // Enter must not save the account

    function roleChanged() {
        const sa = isSuper();
        document.getElementById('permCard').classList.toggle('d-none', sa);
        document.getElementById('superNote').classList.toggle('d-none', !sa);
        total.hidden = sa || document.querySelector('[data-pane="permissions"]').hidden;
    }
    sync();
    draw();
    showTab(editor.dataset.startTab);
    roleChanged();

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
