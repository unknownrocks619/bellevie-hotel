{{--
    The one page header of the admin (included by layouts/admin, so no page draws its own): Back and the breadcrumb on a row
    that stays on screen, then the title, a short description and the page's actions. What it shows comes from
    App\Support\PageHeader (by route). A page overrides with these sections, anywhere in the view, also inside 'content':
      page-heading  the title, when it differs from page-title        page-sub      the description
      page-badges   pills beside the title                            page-actions  buttons on the right (never a Back)
      page-here     the last breadcrumb, when shorter than the title  page-back     another address for Back
    page-actions / page-badges wrap their content in <div class="ph-scope xx"> to keep the page's own scoped styles.
--}}
@php
    $__s = fn (string $name) => trim(\Illuminate\Support\Facades\View::yieldContent($name));
    $__user = auth()->user();
    $__route = \Illuminate\Support\Facades\Route::currentRouteName();
    $__ph = $__user ? App\Support\PageHeader::for($__user, $__route, request()->route()?->parameters() ?? []) : ['crumbs' => [], 'back' => null, 'icon' => null, 'sub' => null];
    $__title = $__s('page-title') ?: 'Dashboard';   // sections arrive escaped
    $__heading = $__s('page-heading') ?: $__title;
    $__here = $__s('page-here') ?: (strcasecmp($__heading, $__title) === 0 ? $__heading : $__title);
    $__sub = $__s('page-sub') ?: e((string) $__ph['sub']);
    $__back = $__ph['back'];
    if ($__s('page-back') !== '') {
        $__back = ['url' => html_entity_decode($__s('page-back'), ENT_QUOTES), 'label' => html_entity_decode($__s('page-back-label'), ENT_QUOTES) ?: ($__back['label'] ?? 'the previous page')];
    }
    $__actions = $__s('page-actions');
    $__help = $__user ? App\Support\Docs::forPage($__user, $__route) : null;   // the article about this screen, if they may read it
    // "Report a problem" (Engineering) beside Help on every screen, for whoever holds that tick; not on the form itself.
    $__report = $__user?->canRoute('admin.engineering.report.create') && !request()->routeIs('admin.engineering.report.*');
    // the pages a new job shows on are loaded again after reporting from the popup; no other page is, to keep what is typed
    $__reportAgain = request()->routeIs('admin.engineering.work.index', 'admin.engineering.machines.index', 'admin.engineering.machines.show');
    $__hasActions = trim(strip_tags($__actions, '<a><button><input><select><form><span><img>')) !== '';
@endphp
<style>
    :root { --ph-nav-h:65px; }
    html { scroll-padding-top:calc(var(--topbar-h) + var(--ph-nav-h) + 8px); }
    .ph-nav { position:sticky; top:var(--topbar-h); z-index:450; display:flex; align-items:center; gap:18px; height:var(--ph-nav-h); margin:-2rem -2rem 0; padding:0 2rem; background:#fff; border-bottom:1px solid #DDE2E8; box-shadow:0 2px 6px rgba(13,27,42,.05); }
    .ph-back { display:inline-flex; align-items:center; gap:8px; height:40px; padding:0 16px 0 13px; border-radius:9px; border:1.5px solid #0D1B2A; background:#fff; color:#0D1B2A; font-size:14px; font-weight:600; text-decoration:none; white-space:nowrap; flex:none; }
    .ph-back i { font-size:17px; }
    .ph-back:hover, .ph-back:focus-visible { background:#0D1B2A; color:#fff; }
    .ph-sep { width:1px; height:24px; background:#DDE2E8; flex:none; }
    .ph-crumbs { display:flex; align-items:center; gap:10px; min-width:0; overflow:hidden; white-space:nowrap; font-size:13.5px; line-height:1.5; color:#6B7280; }
    .ph-crumbs a { color:#4B5563; text-decoration:underline; text-decoration-color:#C9CFD8; text-underline-offset:3px; }
    .ph-crumbs a:hover { color:#0D1B2A; }
    .ph-crumbs i { font-size:11px; color:#9CA3AF; }
    .ph-crumbs .here { color:#111827; font-weight:600; overflow:hidden; text-overflow:ellipsis; }
    .ph-tools { display:flex; align-items:center; gap:10px; margin-left:auto; flex:none; }
    .ph-help, .ph-report { display:inline-flex; align-items:center; gap:7px; height:36px; padding:0 13px; border-radius:18px; border:1.5px solid #CBD2DA; color:#4B5563; font-size:13.5px; font-weight:600; text-decoration:none; white-space:nowrap; flex:none; }
    .ph-help i, .ph-report i { font-size:16px; color:var(--admin-gold); }
    .ph-help:hover, .ph-help:focus-visible, .ph-report:hover, .ph-report:focus-visible { border-color:var(--admin-gold); color:#0D1B2A; }
    .ph-head { display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:16px 32px; padding:24px 0 22px; }
    .ph-head-t { flex:1 1 360px; min-width:0; }
    .ph-title { display:flex; align-items:center; flex-wrap:wrap; gap:8px 12px; margin:0; font-family:'Playfair Display', Georgia, serif; font-size:30px; font-weight:700; line-height:1.2; color:#0D1B2A; overflow-wrap:anywhere; }
    .ph-title > i { font-size:26px; color:var(--admin-gold); }
    .ph-title .ph-scope > * { font-family:'Inter', sans-serif; }
    .ph-sub { margin-top:8px; max-width:78ch; font-size:14.5px; line-height:1.55; color:#4B5563; }
    .ph-sub a { color:#8A6D12; }
    .ph-actions { display:flex; align-items:center; justify-content:flex-end; flex-wrap:wrap; gap:10px; margin-left:auto; max-width:100%; }
    .ph-actions form { margin:0; }
    .ph-actions .d-inline-flex, .ph-actions .d-flex { flex-wrap:wrap; justify-content:flex-end; max-width:100%; }
    .ph-actions :is(.btn, .cs-btn, .lx-btn, .bk-btn, .bx-btn, .bc-btn, .fx-btn, .iv-btn, .ax-btn, .iv-in, .form-control, .form-select) { min-height:40px; }
    .ph-actions :is(.cs-btn, .lx-btn, .bk-btn, .fx-btn).icon { min-width:40px; }
    .ph-actions .btn { display:inline-flex; align-items:center; justify-content:center; gap:6px; }
    .ph-scope { display:contents; }
    .ph-sub .ph-scope { font-size:inherit; color:inherit; }
    @media (max-width: 1199px) {   /* the icon alone: the words would push the breadcrumb off the row */
        .ph-report span { display:none; }
        .ph-report { padding:0 10px; }
    }
    @media (max-width: 768px) {
        .ph-nav { gap:12px; padding:0 14px; }
    }
    @media (max-width: 560px) {
        .ph-sep, .ph-crumbs .sect, .ph-help span { display:none; }
        .ph-help { padding:0 10px; }
        .ph-title { font-size:24px; }
        .ph-title > i { font-size:22px; }
        .ph-head { padding:18px 0; }
        .ph-head-t { flex-basis:100%; }
        .ph-actions { margin-left:0; width:100%; justify-content:flex-start; }
    }
    @media print { .ph-nav, .ph-actions, .ph-tools { display:none !important; } .ph-head { padding-top:0; } }
</style>
<div class="ph-nav">
    @if($__back)
        <a href="{{ $__back['url'] }}" class="ph-back" title="Back to {{ $__back['label'] }}" aria-label="Back to {{ $__back['label'] }}"><i class="bi bi-arrow-left" aria-hidden="true"></i>Back</a>
        <span class="ph-sep" aria-hidden="true"></span>
    @endif
    <nav class="ph-crumbs" aria-label="Breadcrumb">
        @foreach($__ph['crumbs'] as [$label, $url])
            @php $__cls = $loop->first && !$url ? 'sect' : ''; @endphp
            @if($url)<a href="{{ $url }}">{{ $label }}</a>@else<span class="{{ $__cls }}">{{ $label }}</span>@endif
            <i class="bi bi-chevron-right {{ $__cls }}" aria-hidden="true"></i>
        @endforeach
        <span class="here" aria-current="page">{!! $__here !!}</span>
    </nav>
    @if($__report || $__help)
        {{-- Neither leaves the page, so a half-filled form on it isn't lost: the report opens in a popup, help in a new tab. --}}
        <div class="ph-tools">
            @if($__report)<a href="{{ route('admin.engineering.report.create') }}" class="ph-report" data-report-src="{{ route('admin.engineering.report.create', ['embed' => 1]) }}" title="Tell Engineering about a problem" aria-label="Report a problem"><i class="bi bi-tools" aria-hidden="true"></i><span>Report a problem</span></a>@endif
            @if($__help)<a href="{{ route('admin.docs.show', $__help['slug']) }}" class="ph-help" target="_blank" rel="noopener" title="Help: {{ $__help['title'] }} (opens in a new tab)" aria-label="Help for this page"><i class="bi bi-question-circle" aria-hidden="true"></i><span>Help</span></a>@endif
        </div>
    @endif
</div>
<div class="ph-head">
    <div class="ph-head-t">
        <h1 class="ph-title">@if($__ph['icon'])<i class="bi {{ $__ph['icon'] }}" aria-hidden="true"></i>@endif<span>{!! $__heading !!}</span>@yield('page-badges')</h1>
        @if($__sub !== '')<div class="ph-sub">{!! $__sub !!}</div>@endif
    </div>
    @if($__hasActions)<div class="ph-actions">{!! $__actions !!}</div>@endif
</div>
@if($__report)
    @push('modals')
    <style>
        #phReport iframe { display:block; width:100%; height:min(76vh, 820px); border:0; }
        @media (max-width: 575.98px) { #phReport iframe { flex:1 1 auto; height:auto; } }
    </style>
    <div class="modal fade" id="phReport" tabindex="-1" aria-labelledby="phReportTitle" aria-hidden="true" data-bs-backdrop="static" @if($__reportAgain) data-report-reload @endif>
        <div class="modal-dialog modal-lg modal-dialog-centered modal-fullscreen-sm-down">
            <div class="modal-content overflow-hidden">
                <div class="modal-header py-2">
                    <h2 class="modal-title fs-5" id="phReportTitle">Report a problem</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
            </div>
        </div>
    </div>
    <script>
    // Every "Report a problem" (a[data-report-src]) opens over the page. The form is a page of its own in a frame, which says
    // when it has been sent or cancelled. The frame is made anew each time and removed, so the Back button is left alone.
    (function () {
        var modal = document.getElementById('phReport'), frame = null;
        var box = function () { return bootstrap.Modal.getOrCreateInstance(modal); };
        var say = function (data) {
            if (data.trouble) appPopup({ icon: 'warning', title: data.message, text: data.trouble });
            else appToast(data.message);
        };
        // the page was loaded again to show the new job: the notice is given now
        var kept = sessionStorage.getItem('phReported');
        if (kept) { sessionStorage.removeItem('phReported'); say(JSON.parse(kept)); }
        document.addEventListener('click', function (e) {
            var link = e.target.closest('a[data-report-src]');
            if (!link || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;   // "open in a new tab" still works
            e.preventDefault();
            if (frame) frame.remove();
            frame = document.createElement('iframe');
            frame.title = 'Report a problem';
            frame.src = link.dataset.reportSrc;
            modal.querySelector('.modal-content').appendChild(frame);
            box().show();
        });
        modal.addEventListener('hidden.bs.modal', function () { if (frame) { frame.remove(); frame = null; } });
        window.addEventListener('message', function (e) {
            if (!frame || e.source !== frame.contentWindow || e.origin !== window.location.origin || !e.data) return;
            if (e.data.type !== 'eng:reported' && e.data.type !== 'eng:close') return;
            box().hide();
            if (e.data.type === 'eng:close') return;
            if (modal.dataset.reportReload === undefined) return say(e.data);
            sessionStorage.setItem('phReported', JSON.stringify({ message: e.data.message, trouble: e.data.trouble }));
            location.reload();
        });
    })();
    </script>
    @endpush
@endif
