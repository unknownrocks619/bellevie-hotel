{{--
    The admin menu: collapsible groups and a search box. What is in it comes from App\Support\AdminNav::menu(), which only
    returns pages the user may open, so the search can never find anything else. Classes are .am-* (the layout's .nav-link
    rules belong to tabs inside pages).
--}}
@php
    $__u = Auth::user();
    $__menu = App\Support\AdminNav::menu($__u);
    $__allOpen = !$__u->isSuperAdmin();   // staff see every group open; a super admin only the current one
@endphp
<style>
    .am-top { padding: 14px 14px 10px; flex: none; }
    .am-brand { font-family: 'Playfair Display', serif; font-size: 1.3rem; font-weight: 700; line-height: 1.1; }
    .am-brand span { color: var(--admin-gold); }
    .am-head-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .am-head-row .am-brand { margin-right: auto; }
    .am-search { position: relative; margin-top: 10px; }
    .am-search input { width: 100%; background: #16283c; border: 1px solid #243a52; border-radius: 8px; color: #fff; font-size: .84rem; padding: 6px 28px 6px 30px; }
    .am-search input::placeholder { color: #8a99ab; }
    .am-search input:focus { outline: none; border-color: var(--admin-gold); }
    .am-search i { position: absolute; left: 10px; top: 50%; transform: translateY(-50%); color: #8a99ab; font-size: .8rem; }
    .am-search kbd { position: absolute; right: 7px; top: 50%; transform: translateY(-50%); background: #243a52; color: #aab6c4; font-size: .68rem; padding: 1px 6px; }
    .am-nav { flex: 1; min-height: 0; overflow-y: auto; padding: 0 8px 10px; scrollbar-width: thin; scrollbar-color: #2b4059 transparent; }
    .am-group { border-top: 1px solid #1b2d42; }
    .am-head { display: flex; align-items: center; gap: 8px; width: 100%; background: none; border: 0; color: #8a99ab; font-size: .7rem; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; padding: 9px 8px; text-align: left; }
    .am-head:hover { color: #fff; }
    .am-head .chev { margin-left: auto; font-size: .65rem; transition: transform .15s; }
    .am-group.open .am-head .chev { transform: rotate(90deg); }
    .am-group.open .am-head { color: var(--admin-gold); }
    .am-head .am-badge { margin-left: auto; } .am-head .am-badge + .chev { margin-left: 0; }
    .am-group.open .am-head .am-badge { display: none; } .am-group.open .am-head .chev { margin-left: auto; }
    .am-list { display: none; padding-bottom: 6px; }
    .am-group.open .am-list { display: block; }
    .am-link { display: flex; align-items: center; gap: 9px; padding: 5px 8px; border-radius: 7px; color: #c3ccd6; text-decoration: none; font-size: .84rem; line-height: 1.3; }
    .am-link i { width: 16px; text-align: center; color: #7f90a3; flex: none; }
    .am-link:hover, .am-link.sel { background: #172a40; color: #fff; }
    .am-link.sel { box-shadow: inset 0 0 0 1px var(--admin-gold); }
    .am-link.active { background: #1c314a; color: var(--admin-gold); font-weight: 600; }
    .am-link.active i { color: var(--admin-gold); }
    .am-badge { font-size: .66rem; font-weight: 700; line-height: 1; padding: 3px 6px; border-radius: 99px; color: #fff; }
    .am-link .am-badge { margin-left: auto; }
    .am-none { display: none; color: #8a99ab; font-size: .82rem; padding: 10px 8px; }
    .am-nav.searching .am-head { pointer-events: none; }
    .am-foot { flex: none; border-top: 1px solid #243a52; padding: 10px 14px 12px; display: flex; align-items: center; gap: 6px; }
    .am-who { min-width: 0; margin-right: auto; line-height: 1.25; }
    .am-who b { display: block; font-size: .82rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .am-who small { color: var(--admin-gold); font-size: .7rem; }
    .am-btn { display: inline-flex; align-items: center; justify-content: center; width: 30px; height: 30px; flex: none; border-radius: 7px; border: 1px solid #243a52; background: none; color: #c3ccd6; text-decoration: none; }
    .am-btn:hover, .am-btn.active { color: #fff; border-color: var(--admin-gold); }
    .am-btn.out:hover { border-color: #dc3545; color: #ff8a94; }
</style>

<div class="sidebar" id="sidebar">
    <div class="am-top">
        <div class="am-head-row">
            <div class="am-brand">Bellevie<span>.</span></div>
            <a href="{{ route('admin.docs.home') }}" class="am-btn am-docs {{ request()->routeIs('admin.docs.*') ? 'active' : '' }}" title="Help &amp; docs" aria-label="Help and docs"><i class="bi bi-book" aria-hidden="true"></i></a>
            <a href="{{ route('home') }}" class="am-btn am-site" target="_blank" rel="noopener" title="View Website" aria-label="View Website"><i class="bi bi-globe"></i></a>
        </div>
        <div class="am-search">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input type="search" id="amSearch" placeholder="Search menu" aria-label="Search the menu" autocomplete="off">
            <kbd title="Press / to search">/</kbd>
        </div>
    </div>

    <nav class="am-nav" id="amNav" aria-label="Menu" data-default="{{ $__allOpen ? 'open' : 'closed' }}">
        @if($__u->canRoute('admin.dashboard'))
            <a href="{{ route('admin.dashboard') }}" class="am-link am-solo mb-1 {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" data-s="dashboard home main">
                <i class="bi bi-speedometer2"></i>Dashboard
            </a>
        @endif

        @foreach($__menu as $__group => $__links)
            @php
                $__here = collect($__links)->contains('active', true);
                $__total = collect($__links)->sum('badge');
                $__open = $__allOpen || $__here;
            @endphp
            <div class="am-group{{ $__open ? ' open' : '' }}{{ $__here ? ' here' : '' }}" data-group="{{ $__group }}">
                <button type="button" class="am-head" aria-expanded="{{ $__open ? 'true' : 'false' }}">
                    {{ $__group }}
                    @if($__total)<span class="am-badge" style="background:#dc3545">{{ $__total }}</span>@endif
                    <i class="bi bi-chevron-right chev" aria-hidden="true"></i>
                </button>
                <div class="am-list">
                    @foreach($__links as $__l)
                        <a href="{{ $__l['url'] }}" class="am-link {{ $__l['active'] ? 'active' : '' }}" title="{{ $__l['title'] }}" data-s="{{ mb_strtolower($__l['label'] . ' ' . $__l['title'] . ' ' . $__group) }}" @if($__l['active']) aria-current="page" @endif>
                            <i class="bi {{ $__l['icon'] }}" aria-hidden="true"></i>{{ $__l['label'] }}
                            @if($__l['route'] === 'admin.device-approvals.index')
                                <span class="am-badge" style="background:{{ $__l['badge_color'] ?: '#dc3545' }}" data-da-badge @if(!$__l['badge']) hidden @endif>{{ $__l['badge'] }}</span>
                            @elseif($__l['badge'])
                                <span class="am-badge" style="background:{{ $__l['badge_color'] }};{{ $__l['badge_color'] === '#ffc107' ? 'color:#000' : '' }}" title="{{ $__l['badge_title'] }}">{{ $__l['badge'] }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            </div>
        @endforeach

        <div class="am-none" id="amNone">Nothing in the menu matches.</div>
    </nav>

    <div class="am-foot">
        <div class="am-who"><b title="{{ $__u->name }}">{{ $__u->name }}</b><small>{{ $__u->role_label }}</small></div>
        <a href="{{ route('admin.profile.edit') }}" class="am-btn {{ request()->routeIs('admin.profile.*') ? 'active' : '' }}" title="My Account" aria-label="My Account"><i class="bi bi-person-gear"></i></a>
        <form action="{{ route('admin.logout') }}" method="POST" class="m-0">
            @csrf
            <button type="submit" class="am-btn out" title="Logout" aria-label="Logout"><i class="bi bi-box-arrow-right"></i></button>
        </form>
    </div>
</div>

<script>
(function () {
    var nav = document.getElementById('amNav'), box = document.getElementById('amSearch'), none = document.getElementById('amNone');
    var allOpen = nav.dataset.default === 'open';
    var KEY = allOpen ? 'adminMenuClosed' : 'adminMenuOpen';   // the groups the person changed from the default
    var groups = Array.prototype.slice.call(nav.querySelectorAll('.am-group'));
    var saved = [];
    try { saved = JSON.parse(localStorage.getItem(KEY) || '[]'); } catch (e) {}

    function setOpen(g, open) { g.classList.toggle('open', open); g.querySelector('.am-head').setAttribute('aria-expanded', open); }
    // The group of the current page is always open; the others as the person left them.
    groups.forEach(function (g) { if (saved.indexOf(g.dataset.group) !== -1 && !g.classList.contains('here')) setOpen(g, !allOpen); });
    var active = nav.querySelector('.am-link.active');
    if (active) active.scrollIntoView({ block: 'nearest' });

    nav.addEventListener('click', function (e) {
        var head = e.target.closest('.am-head');
        if (!head) return;
        var g = head.parentElement, open = !g.classList.contains('open');
        setOpen(g, open);
        saved = saved.filter(function (n) { return n !== g.dataset.group; });
        if (open !== allOpen) saved.push(g.dataset.group);
        try { localStorage.setItem(KEY, JSON.stringify(saved)); } catch (err) {}
    });

    var before = null, hits = [], at = 0;
    function select(i) {
        hits.forEach(function (a) { a.classList.remove('sel'); });
        if (!hits.length) return;
        at = (i + hits.length) % hits.length;
        hits[at].classList.add('sel');
        hits[at].scrollIntoView({ block: 'nearest' });
    }
    function search() {
        var words = box.value.toLowerCase().split(/\s+/).filter(Boolean);
        if (words.length && !before) before = groups.map(function (g) { return g.classList.contains('open'); });
        nav.classList.toggle('searching', words.length > 0);
        hits = [];
        nav.querySelectorAll('.am-link').forEach(function (a) {
            a.classList.remove('sel');
            var ok = words.every(function (w) { return a.dataset.s.indexOf(w) !== -1; });
            a.style.display = ok ? '' : 'none';
            if (ok && words.length) hits.push(a);
        });
        groups.forEach(function (g, i) {
            var any = Array.prototype.some.call(g.querySelectorAll('.am-link'), function (a) { return a.style.display !== 'none'; });
            g.style.display = any ? '' : 'none';
            if (words.length) setOpen(g, true);
            else if (before) setOpen(g, before[i]);
        });
        if (!words.length) before = null;
        none.style.display = words.length && !hits.length ? 'block' : 'none';
        select(0);
    }
    box.addEventListener('input', search);
    box.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown') { e.preventDefault(); select(at + 1); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); select(at - 1); }
        else if (e.key === 'Enter' && hits.length) { e.preventDefault(); hits[at].click(); }
        else if (e.key === 'Escape') { box.value = ''; search(); box.blur(); }
    });
    document.addEventListener('keydown', function (e) {
        var typing = e.target.closest && e.target.closest('input, textarea, select, [contenteditable="true"]');
        var k = (e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k';
        if (!k && !(e.key === '/' && !typing && !e.metaKey && !e.ctrlKey && !e.altKey)) return;
        e.preventDefault();
        var side = document.getElementById('sidebar');
        var hidden = window.matchMedia('(max-width: 768px)').matches ? !side.classList.contains('show') : document.documentElement.classList.contains('sb-collapsed');
        if (hidden) document.getElementById('toggleSidebar').click();
        setTimeout(function () { box.focus(); box.select(); }, hidden ? 250 : 0);
    });
})();
</script>
