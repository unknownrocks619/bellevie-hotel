{{--
    Copy block and screenshot blur for staff (App\Support\Protect). Include once, right after <body>.
    $printable = true on proforma / invoice pages: printing stays allowed.
--}}
@php
    $__pu = auth()->user();
    $__noCopy = $__pu && \App\Support\Protect::blocksCopy($__pu);
    $__blur = $__pu && \App\Support\Protect::blursScreenshots($__pu);
    $__printable = $printable ?? false;
@endphp
@if($__noCopy || $__blur)
<style>
    @if($__noCopy)
    body.pg-nocopy, body.pg-nocopy *:not(input):not(textarea):not(select):not([contenteditable]):not([contenteditable] *) { -webkit-user-select:none !important; user-select:none !important; -webkit-touch-callout:none; }
    body.pg-nocopy input, body.pg-nocopy textarea, body.pg-nocopy [contenteditable], body.pg-nocopy [contenteditable] * { -webkit-user-select:text !important; user-select:text !important; }
    @unless($__printable)
    @media print {
        body.pg-nocopy > *:not(.pg-print-note) { display:none !important; }
        body.pg-nocopy > .pg-print-note { display:block !important; font:16px Arial, sans-serif; padding:40px; }
    }
    @endunless
    @endif
    .pg-print-note, .pg-shield { display:none; }
    @if($__blur)
    body.pg-blur > *:not(.pg-shield) { filter:blur(18px) !important; }
    body.pg-blur > .pg-shield { display:flex; position:fixed; inset:0; z-index:2147483000; align-items:center; justify-content:center; background:rgba(13,27,42,.35); cursor:pointer; }
    .pg-shield div { background:#fff; color:#0D1B2A; border-radius:12px; padding:18px 24px; font:500 15px/1.4 Inter, Arial, sans-serif; box-shadow:0 10px 30px rgba(0,0,0,.25); text-align:center; max-width:340px; }
    .pg-shield i { color:#C9A227; font-size:28px; display:block; margin-bottom:6px; }
    @endif
</style>
@if($__noCopy && !$__printable)<div class="pg-print-note">Printing admin pages is turned off for your account.</div>@endif
@if($__blur)<div class="pg-shield" data-pg-shield role="button" tabindex="0" aria-label="Show the page"><div><i class="bi bi-eye-slash"></i>Hidden while a screenshot shortcut is used.<br><span style="color:#6B7280;font-size:13px;">Click to show the page.</span></div></div>@endif
<script>
(function () {
    var noCopy = @json($__noCopy), blur = @json($__blur), printable = @json($__printable);
    var editable = function (el) {
        el = el && el.nodeType === 3 ? el.parentElement : el;
        return !!(el && el.closest && el.closest('input, textarea, select, [contenteditable]:not([contenteditable="false"])'));
    };
    if (noCopy) {
        var say = function () { if (window.appToast) appToast('Copying is turned off for your account.', 'info'); };
        document.body.classList.add('pg-nocopy');
        ['copy', 'cut'].forEach(function (t) {
            document.addEventListener(t, function (e) { if (!editable(e.target)) { e.preventDefault(); say(); } }, true);
        });
        ['contextmenu', 'dragstart', 'selectstart'].forEach(function (t) {
            document.addEventListener(t, function (e) { if (!editable(e.target)) e.preventDefault(); }, true);
        });
        document.addEventListener('keydown', function (e) {
            var k = (e.key || '').toLowerCase(), mod = e.ctrlKey || e.metaKey;
            if (mod && k === 's') { e.preventDefault(); }
            if (mod && k === 'p' && !printable) { e.preventDefault(); if (window.appToast) appToast('Printing is turned off for your account.', 'info'); }
            if (mod && k === 'a' && !editable(e.target)) { e.preventDefault(); }
        }, true);
    }
    if (blur) {
        // Screenshot shortcuts start with modifiers the page does see (Cmd+Shift on a Mac, the Windows key),
        // before the operating system takes the picture. Blur at once and stay blurred until the page is
        // clicked, because with Cmd+Shift+4 the keys are released before the area is dragged. If another key
        // reaches the page, it was an ordinary shortcut (Cmd+Shift+T…), so the page shows again at once.
        var isMac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);
        var isMod = function (k) { return k === 'Meta' || k === 'OS' || k === 'Shift' || k === 'Control' || k === 'Alt'; };
        var on = function () { document.body.classList.add('pg-blur'); };
        var off = function () { document.body.classList.remove('pg-blur'); };
        document.addEventListener('keydown', function (e) {
            var k = e.key || '';
            var trigger = isMac ? (e.metaKey && e.shiftKey) : (k === 'Meta' || k === 'OS');
            if (k === 'PrintScreen' || (trigger && isMod(k))) { on(); return; }
            if (!isMod(k) && document.body.classList.contains('pg-blur')) off();
        }, true);
        document.addEventListener('keyup', function (e) { if (e.key === 'PrintScreen') on(); }, true);
        var shield = document.querySelector('[data-pg-shield]');
        shield.addEventListener('click', off);
        shield.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); off(); } });
    }
})();
</script>
@endif
