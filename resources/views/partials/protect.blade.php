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
<style data-pg-style>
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
@if($__blur)<div class="pg-shield" data-pg-shield role="button" tabindex="0" aria-label="Show the page"><div><i class="bi bi-eye-slash"></i><span data-pg-msg>Hidden while a screenshot shortcut is used.</span><br><span data-pg-hint style="color:#6B7280;font-size:13px;">Click to show the page.</span></div></div>@endif
<script>
(function () {
    var noCopy = @json($__noCopy), blur = @json($__blur), printable = @json($__printable);
    var editable = function (el) {
        el = el && el.nodeType === 3 ? el.parentElement : el;
        return !!(el && el.closest && el.closest('input, textarea, select, [contenteditable]:not([contenteditable="false"])'));
    };
    var set = function () {}, want = false; // want = the page should be blurred right now
    // Reload, but never twice within 15 s (a browser extension that keeps rewriting the page would loop):
    // then the page stays hidden with a "Reload" message instead.
    var reloadPage = function () {
        var last = +(sessionStorage.getItem('pg-reload') || 0);
        if (Date.now() - last < 15000) { set('changed', true); return; }
        sessionStorage.setItem('pg-reload', String(Date.now()));
        location.reload();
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
        // Why the page is hidden: 'key' (a screenshot shortcut or Alt: stays until clicked), 'away' (tab or window
        // not active: shows again when the user comes back) or 'tools' (developer tools open: until they close).
        var reasons = {}, shield = document.querySelector('[data-pg-shield]');
        var texts = {
            changed: ['This page was changed in the browser.', 'Click to reload it.'],
            tools: ['Close the developer tools to see this page.', 'Developer tools are turned off for your account.'],
            key: ['Hidden while a screenshot shortcut is used.', 'Click to show the page.'],
            away: ['Hidden while this page is in the background.', 'Click to show the page.']
        };
        var render = function () {
            var r = reasons.changed ? 'changed' : (reasons.tools ? 'tools' : (reasons.key ? 'key' : (reasons.away ? 'away' : null)));
            want = !!r;
            document.body.classList.toggle('pg-blur', want);
            if (r) { shield.querySelector('[data-pg-msg]').textContent = texts[r][0]; shield.querySelector('[data-pg-hint]').textContent = texts[r][1]; }
        };
        set = function (r, v) { if (!!reasons[r] !== v) { reasons[r] = v; render(); } };

        // 1. Screenshot shortcuts and Alt. Their modifiers reach the page before the operating system takes the
        // picture (Cmd+Shift on a Mac, the Windows key, Alt for Alt+PrintScreen). Stay blurred until clicked,
        // because with Cmd+Shift+4 the keys are released before the area is dragged. Another key reaching the
        // page means an ordinary shortcut (Cmd+Shift+T…), so the page shows again. Alt is ignored while typing
        // in a field (Option / AltGr characters such as @ or é).
        var isMac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);
        var isMod = function (k) { return k === 'Meta' || k === 'OS' || k === 'Shift' || k === 'Control' || k === 'Alt' || k === 'AltGraph'; };
        var devKey = function (e) {
            var k = (e.key || '').toLowerCase(), c = e.code || '';
            if (k === 'f12') return true;
            if (isMac) return e.metaKey && e.altKey && (c === 'KeyI' || c === 'KeyJ' || c === 'KeyC' || c === 'KeyU');
            return (e.ctrlKey && e.shiftKey && (c === 'KeyI' || c === 'KeyJ' || c === 'KeyC')) || (e.ctrlKey && c === 'KeyU');
        };
        document.addEventListener('keydown', function (e) {
            var k = e.key || '';
            if (devKey(e)) { e.preventDefault(); e.stopPropagation(); set('key', true); return; }
            var shot = isMac ? (e.metaKey && e.shiftKey) : (k === 'Meta' || k === 'OS');
            var alt = k === 'Alt' && !e.ctrlKey && !editable(e.target);
            if (k === 'PrintScreen' || (shot && isMod(k)) || alt) { set('key', true); return; }
            if (!isMod(k) && reasons.key) set('key', false);
        }, true);
        document.addEventListener('keyup', function (e) { if (e.key === 'PrintScreen') set('key', true); }, true);
        shield.addEventListener('click', function () { if (reasons.changed) { sessionStorage.removeItem('pg-reload'); location.reload(); return; } set('key', false); set('away', false); });
        shield.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); set('key', false); set('away', false); } });

        // 2. Tab or window not active (another tab, another app, a screenshot tool's overlay). Focus moving into
        // an iframe on the page (email previews) is not leaving it.
        document.addEventListener('visibilitychange', function () { if (document.hidden) set('away', true); });
        window.addEventListener('blur', function () {
            setTimeout(function () {
                var a = document.activeElement;
                if (!document.hasFocus() && !(a && a.tagName === 'IFRAME')) set('away', true);
            }, 0);
        });
        window.addEventListener('focus', function () { if (!document.hidden) set('away', false); });

        // 3. Developer tools (docked or in their own window). A `debugger` statement only pauses while the tools
        // are open, so a long pause means they are open; the page stays hidden until a check runs without one.
        // (Window-size checks are not used: Chrome's side panel and browser zoom look the same.)
        // When they close, the page reloads, so nothing edited while they were open stays on screen.
        // A single slow check can be the browser pausing the page (busy, or a background tab frozen), so the
        // tools only count as open after two slow checks in a row; a real pause lasts until the user resumes.
        var slow = 0;
        var check = function () {
            var t = performance.now();
            (function () {}).constructor('debugger')();
            slow = performance.now() - t > 300 ? slow + 1 : 0;
            var open = slow >= 2;
            if (reasons.tools && !open) { reloadPage(); return; }
            set('tools', open);
        };
        setInterval(check, 1500);
        check();
    }

    // 4. Changes made with Inspect element. Page scripts never edit text nodes in place (they replace them),
    // so an edited text node outside a form field means the Elements panel; so does removing or restyling
    // this protection (the shield, its styles, the body classes, a filter on the blurred page). Reload at once.
    var styleEl = document.querySelector('style[data-pg-style]'), shieldEl = document.querySelector('[data-pg-shield]');
    var ours = function (n) { return n === styleEl || n === shieldEl || (n && n.nodeType === 1 && n.closest && n.closest('[data-pg-shield]')); };
    var blurred = function () { return blur && document.body.classList.contains('pg-blur'); };
    // Watch only once the page has finished loading: while a long page is still arriving, the browser adds the next
    // piece of text to a text node it already started (a big inline script, a long paragraph), and that is reported
    // exactly like a text node edited in place. Watching from the start made every long staff page reload itself.
    var watch = function () { new MutationObserver(function (list) {
        for (var i = 0; i < list.length; i++) {
            var m = list[i], t = m.target;
            if (m.type === 'characterData') {
                if (t.parentNode === styleEl || !editable(t)) return reloadPage();
            } else if (m.type === 'childList') {
                for (var j = 0; j < m.removedNodes.length; j++) if (ours(m.removedNodes[j])) return reloadPage();
            } else if (t === document.body && m.attributeName === 'class') {
                if (noCopy && !document.body.classList.contains('pg-nocopy')) return reloadPage();
                if (blur && want && !blurred()) return reloadPage();
            } else if (ours(t) || t === styleEl) {
                return reloadPage();
            } else if (m.attributeName === 'style' && blurred() && t.parentNode === document.body && /filter/i.test(t.getAttribute('style') || '')) {
                return reloadPage();
            }
        }
    }).observe(document.documentElement, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['class', 'style', 'hidden', 'disabled', 'media'] }); };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', watch); else watch();
})();
</script>
@endif
