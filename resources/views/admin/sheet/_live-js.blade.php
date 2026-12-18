{{-- Daily Sheet live updates between staff (see App\Services\Sheet\ChangeFeed and AGENTS.md "Daily Sheet: live updates").
     This file holds the page's side of it: the tab's id, the poll timing and back-off, the Live pill, the "Room 216 updated by Rita" toast, and the
     header that tells the server which tab made a change. The poll itself (and what the page does with it) is the quiet-refresh block in index.blade.php. --}}
<style>
.lv-pill{display:inline-flex;align-items:center;gap:7px;height:26px;padding:0 11px;border-radius:999px;font-size:.78rem;font-weight:700;border:1px solid #9FD9B5;background:#ECFDF3;color:#14532D;cursor:pointer;vertical-align:middle;margin-left:10px;letter-spacing:0;position:relative;user-select:none;}
.lv-pill .lv-dot{width:9px;height:9px;border-radius:50%;background:#16A34A;box-shadow:0 0 0 0 rgba(22,163,74,.55);animation:lvpulse 2.4s infinite;}
@keyframes lvpulse{0%{box-shadow:0 0 0 0 rgba(22,163,74,.55)}70%{box-shadow:0 0 0 7px rgba(22,163,74,0)}100%{box-shadow:0 0 0 0 rgba(22,163,74,0)}}
.lv-pill.reconnecting{background:#FFF6E5;border-color:#F0C27A;color:#7C2D12;} .lv-pill.reconnecting .lv-dot{background:#D97706;animation:lvblink 1s infinite;}
.lv-pill.signedout{background:#FEF2F2;border-color:#F2B4B4;color:#7F1D1D;} .lv-pill.signedout .lv-dot{background:#B91C1C;animation:none;}
@keyframes lvblink{50%{opacity:.25}}
.lv-pop{position:absolute;top:32px;left:0;z-index:2500;width:310px;background:#fff;border:1px solid #B8C0CA;border-radius:12px;box-shadow:0 12px 34px rgba(13,27,42,.22);padding:12px 14px;font-weight:500;font-size:.83rem;color:#374151;line-height:1.45;cursor:default;display:none;text-align:left;}
.lv-pill.open .lv-pop{display:block;} .lv-pop b{color:#0D1B2A;} .lv-pop a{color:#1D4ED8;font-weight:700;}
.lv-pop .row2{display:flex;justify-content:space-between;border-top:1px solid #DDE2E8;margin-top:8px;padding-top:7px;color:#556070;font-size:.78rem;}
.lv-toasts{position:fixed;top:70px;right:18px;z-index:3100;display:flex;flex-direction:column;gap:8px;width:340px;max-width:calc(100vw - 36px);pointer-events:none;}
.lv-toast{pointer-events:auto;background:#0D1B2A;color:#fff;border-radius:12px;padding:10px 14px 10px 12px;box-shadow:0 10px 28px rgba(0,0,0,.3);display:flex;gap:10px;align-items:flex-start;font-size:.86rem;animation:lvin .25s ease-out;border-left:5px solid #C9A227;}
.lv-toast i.ic{font-size:1.05rem;color:#C9A227;margin-top:1px;} .lv-toast b{font-weight:700;} .lv-toast small{display:block;color:#C8D1DC;font-size:.78rem;margin-top:1px;}
.lv-toast.out{opacity:0;transform:translateX(20px);transition:.4s;} @keyframes lvin{from{opacity:0;transform:translateX(24px)}to{opacity:1;transform:none}}
@media (prefers-reduced-motion: reduce){.lv-pill .lv-dot{animation:none;}.lv-toast{animation:none;}}
</style>
<script>
(function () {
    'use strict';
    var page = document.getElementById('sxPage');
    if (!page) return;
    var on = page.dataset.liveOn === '1';
    if (!on) { window.sxLive = { on: false }; return; }   // switched off at the server (SHEET_LIVE_ENABLED=false): the page behaves as it did before live updates

    var loginUrl = @json(route('admin.login'));
    var poll = Math.max(1, parseInt(page.dataset.livePoll, 10) || 3) * 1000;
    var STEPS = [1, 2, 4, 10];   // after a failed check: wait 1×, 2×, 4×, 10× the interval (3 → 6 → 12 → 30 s)
    var fails = 0, state = 'live', lastCheck = 0, hiddenAt = 0;
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var rand = function () { var a = new Uint8Array(9), s = ''; (window.crypto || window.msCrypto).getRandomValues(a); a.forEach(function (b) { s += (b % 36).toString(36); }); return s; };

    var L = window.sxLive = {
        on: true,
        clientId: rand(),                                             // this tab: the server leaves a tab's own changes out of its poll
        version: parseInt(page.dataset.liveVersion, 10) || 0,         // the newest change this page knows about (read by the server before it drew the page)
        jitter: parseInt(page.dataset.liveJitter, 10) || 0,
        get state() { return state; },

        /** The query for the next poll. A tab that was hidden for more than ten minutes sends no version, so the server tells it to refetch everything. */
        query: function () {
            var stale = hiddenAt && Date.now() - hiddenAt > 600000; hiddenAt = 0;
            return '?client=' + encodeURIComponent(L.clientId) + (stale ? '' : '&since=' + L.version);
        },
        /** Milliseconds until the next check: the interval ±15 %, longer while checks are failing (and every 30 s once signed out). */
        nextDelay: function () {
            var step = state === 'signedout' ? 10 : STEPS[Math.min(fails, STEPS.length - 1)];
            return Math.round(poll * step * (0.85 + Math.random() * 0.3));
        },
        /** A poll came back: remember the version, say Live. Returns what the page should do with it. */
        onPulse: function (j) {
            var recovered = state !== 'live';
            fails = 0; lastCheck = Date.now(); setState('live');
            var lv = j && j.live, out = { refresh: false, reset: false, changes: [] };
            if (!lv) return out;
            if (typeof lv.v === 'number') L.version = lv.v;
            if (lv.reset) { out.refresh = out.reset = true; return out; }
            if (lv.changes && lv.changes.length) { out.refresh = true; out.changes = lv.changes; }
            if (recovered && !out.refresh) out.refresh = true;   // we may have missed something while the checks were failing
            return out;
        },
        /** A poll failed: 'auth' = signed out (or no longer allowed), 'network' = could not reach the server. */
        onError: function (kind) {
            if (kind === 'auth') { fails = 0; setState('signedout'); return; }
            fails++;
            if (fails >= 2) setState('reconnecting');
        },
        /** Put the pill back as it should look (the title is replaced whenever the page redraws itself). */
        paint: paint,
        /** "Room 216 updated by Rita": one toast per refresh, however many changes it covers. */
        announce: announce,
        toast: toast,
        hide: function () { hiddenAt = hiddenAt || Date.now(); }
    };
    document.addEventListener('visibilitychange', function () { if (document.hidden) L.hide(); });

    // ---- every save the page makes says which tab made it, so that tab does not get its own change back as news
    var plain = window.fetch.bind(window);
    window.fetch = function (input, init) {
        try {
            var url = typeof input === 'string' ? input : (input && input.url) || '', method = String((init && init.method) || (input && input.method) || 'GET').toUpperCase();
            if (method !== 'GET' && method !== 'HEAD' && (url.charAt(0) === '/' || url.indexOf(location.origin) === 0)) {
                var h = new Headers((init && init.headers) || (input && input.headers) || {}); h.set('X-Live-Client', L.clientId);
                init = Object.assign({}, init || {}, { headers: h });
            }
        } catch (e) { /* never let the extra header break a save */ }
        return plain(input, init);
    };

    // ---- the Live pill
    function pillHtml() {
        var label = { live: 'Live', reconnecting: 'Reconnecting…', signedout: 'Signed out' }[state];
        var every = (poll / 1000) + ' s';
        var more = state === 'live' ? '<b>Live.</b> This sheet checks for changes every ' + every + ' while the tab is on screen, and updates itself, quietly. Nothing to refresh.'
            : state === 'reconnecting' ? '<b>Reconnecting…</b> The last check did not get through (wifi? server?). What you see may be a few seconds behind. It keeps trying (a little less often the longer it lasts) and catches up as soon as it is back.'
            : '<b>You were signed out.</b> The sheet cannot update any more. <a href="' + esc(loginUrl) + '">Sign in again</a>, then come back to this tab.';
        var at = lastCheck ? new Date(lastCheck).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' }) : '—';
        return '<i class="lv-dot"></i><span>' + label + '</span><div class="lv-pop">' + more + '<div class="row2"><span>Last check ' + esc(at) + '</span><span>updates every ' + every + '</span></div></div>';
    }
    function paint() {
        var p = document.getElementById('sxLive'); if (!p) return;
        var open = p.classList.contains('open');
        p.className = 'lv-pill ' + state + (open ? ' open' : ''); p.innerHTML = pillHtml();
    }
    function setState(s) { state = s; paint(); }
    document.addEventListener('click', function (e) {
        var p = document.getElementById('sxLive'); if (!p) return;
        if (e.target.closest && e.target.closest('#sxLive') && !e.target.closest('.lv-pop a')) p.classList.toggle('open'); else p.classList.remove('open');
    });
    document.addEventListener('keydown', function (e) { if ((e.key === 'Enter' || e.key === ' ') && e.target && e.target.id === 'sxLive') { e.preventDefault(); e.target.classList.toggle('open'); } else if (e.key === 'Escape') { var p = document.getElementById('sxLive'); if (p) p.classList.remove('open'); } });
    paint();

    // ---- the toast
    var ICONS = { check_out: 'box-arrow-right', check_in: 'box-arrow-in-right', reopen: 'arrow-counterclockwise', payment: 'cash-coin', refund: 'cash-coin', move: 'arrow-left-right', merge: 'sign-merge-right', removed: 'trash3', charge: 'receipt', edit: 'pencil-square', status: 'tag', people: 'people', invoice: 'file-earmark-text', facture: 'file-earmark-text' };
    function announce(changes) {
        if (!changes || !changes.length) return;
        var rooms = [], who = [], seen = {}, texts = [];
        changes.forEach(function (c) {
            if (c.room_no && !seen['r' + c.room_no]) { seen['r' + c.room_no] = 1; rooms.push(c.room_no); }
            if (c.by && !seen['w' + c.by]) { seen['w' + c.by] = 1; who.push(c.by); }
            if (c.text && texts.indexOf(c.text) < 0) texts.push(c.text);
        });
        var by = who.join(', ') || 'Someone', title, sub = '', last = changes[changes.length - 1];
        if (rooms.length === 0) title = 'The sheet was updated by <b>' + esc(by) + '</b>';
        else if (rooms.length === 1) { title = '<b>Room ' + esc(rooms[0]) + '</b> updated by ' + esc(by); sub = texts.join(', ') + (last.at ? ' · ' + last.at : ''); }
        else { title = '<b>' + rooms.length + ' rooms</b> updated by ' + esc(by); sub = rooms.slice(0, 4).join(', ') + (rooms.length > 4 ? ' and ' + (rooms.length - 4) + ' more' : ''); }
        sub = sub.charAt(0).toUpperCase() + sub.slice(1);
        toast(title, sub, ICONS[last.kind]);
    }
    /** One toast: titleHtml is html (the caller escapes what it puts in), sub is plain text. At most three at a time. */
    function toast(titleHtml, sub, icon) {
        var box = document.querySelector('.lv-toasts');
        if (!box) { box = document.createElement('div'); box.className = 'lv-toasts'; box.setAttribute('aria-live', 'polite'); document.body.appendChild(box); }
        var t = document.createElement('div'); t.className = 'lv-toast';
        t.innerHTML = '<i class="ic bi bi-' + (icon || 'arrow-repeat') + '"></i><div>' + titleHtml + (sub ? '<small>' + esc(sub) + '</small>' : '') + '</div>';
        while (box.children.length >= 3) box.firstChild.remove();
        box.appendChild(t);
        setTimeout(function () { t.classList.add('out'); setTimeout(function () { t.remove(); }, 450); }, 5200);
    }
})();
</script>
