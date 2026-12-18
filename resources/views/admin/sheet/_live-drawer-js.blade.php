{{-- The open guest panel (the drawer) follows what colleagues do, see App\Services\Sheet\ChangeFeed and AGENTS.md "Daily Sheet: live updates".

     window.csxPanel.refreshLive(changes)   called by the page's poll (index.blade.php) when something changed: it fetches the panel again (the same GET the panel
                                            uses, so it is drawn for whoever is looking), merges it into the panel on screen with sxMorph and says what happened (banners).
     window.sxMorph(live, next, {base})     a three-way merge: `base` is the html the panel on screen was built from, `next` the html it should be now.
                                            Only what differs between those two is written to the panel on screen, so everything the person did there since (the tab, the
                                            sections opened, the form above the bar, what they typed, what the page's scripts filled in) is still there. A field they typed
                                            in is only replaced when the colleague changed that same field (the typed value is then kept in a banner with a Put it back button).
     Rows are matched by their data-key (or id); the parts the page's scripts fill (data-live-skip: the move form's selects, the key-card box, the check-out list) are not entered. --}}
<style>
@keyframes lvglow{0%{box-shadow:inset 0 0 0 3px #F4C84A}100%{box-shadow:inset 0 0 0 3px rgba(244,200,74,0)}}
.lv-flash{animation:lvglow 2.6s ease-out;}
.lv-note{display:inline-flex;align-items:center;gap:6px;font-size:.76rem;font-weight:700;color:#14532D;background:#ECFDF3;border:1px solid #9FD9B5;border-radius:999px;padding:2px 10px;margin-right:10px;animation:lvfade 9s forwards;}
@keyframes lvfade{0%,80%{opacity:1}100%{opacity:0}}
.lv-banner{display:flex;gap:11px;align-items:flex-start;padding:12px 18px;border-bottom:1px solid #B8C0CA;font-size:.88rem;line-height:1.45;color:#0D1B2A;}
.lv-banner>i{font-size:1.15rem;margin-top:1px;flex:none;} .lv-banner b{font-weight:700;} .lv-banner .acts{display:flex;gap:8px;margin-top:8px;flex-wrap:wrap;}
.lv-banner .x{margin-left:auto;background:none;border:0;font-size:1rem;color:#374151;cursor:pointer;padding:0 2px;flex:none;}
.lv-banner.warn{background:#FFF6E5;border-bottom-color:#F0C27A;} .lv-banner.warn>i{color:#B45309;}
.lv-banner.warn.pulse{animation:lvborder 1s ease-in-out 4;}
@keyframes lvborder{0%,100%{box-shadow:inset 0 0 0 0 #D97706}50%{box-shadow:inset 0 0 0 4px #D97706}}
.lv-banner.info{background:#EFF6FF;border-bottom-color:#B3CBF6;} .lv-banner.info>i{color:#1D4ED8;}
.lv-banner.danger{background:#FEF2F2;border-bottom-color:#F2B4B4;} .lv-banner.danger>i{color:#B91C1C;}
.lv-btn{border:1px solid #8A94A3;background:#fff;color:#0D1B2A;border-radius:8px;font-weight:700;font-size:.8rem;padding:4px 11px;cursor:pointer;} .lv-btn.dark{background:#0D1B2A;color:#fff;border-color:#0D1B2A;}
.lv-gone .dx>*:not(.dx-head):not(.lv-banner){opacity:.45;pointer-events:none;filter:grayscale(.6);}
.lv-changed-field{box-shadow:0 0 0 3px #F4C84A !important;border-color:#B45309 !important;}
@media (prefers-reduced-motion: reduce){.lv-flash,.lv-note,.lv-banner.warn.pulse{animation:none;}}
</style>
<script>
(function () {
    'use strict';
    // The page's own script (which makes window.csxPanel) runs on DOMContentLoaded and is written after this include: start once all of those have run.
    function start() { setTimeout(init, 0); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();

    function init() {
    var P = window.csxPanel, L = P && P.live;
    if (!L) return;
    var $ = function (s, r) { return (r || document).querySelector(s); };
    var $$ = function (s, r) { return [].slice.call((r || document).querySelectorAll(s)); };
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var short = function (s, n) { s = String(s == null ? '' : s); return s.length > (n || 28) ? s.slice(0, (n || 28) - 1) + '…' : s; };

    // ================================================================ the merge
    var INJECTED = '.lv-banner, .lv-note, .lv-tag, .csx-err, .csx-sum, [data-live-keep]';   // added by scripts, never by the server: never matched, never removed
    var SKIP = '[data-live-skip], .gp-prompt';                                              // filled by scripts: not entered
    var NOT_TEXT = /^(file|submit|button|reset|image)$/;

    function managed(n) {
        if (n.nodeType === 3) return /\S/.test(n.nodeValue);
        return n.nodeType === 1 && !n.matches(INJECTED);
    }
    function kids(el) { return [].filter.call(el.childNodes, managed); }
    function keyOf(n) {
        if (n.nodeType !== 1) return null;
        var k = n.getAttribute('data-key'); if (k) return 'k:' + k;
        return n.id ? 'i:' + n.id : null;
    }
    function after(node) { var x = node ? node.nextSibling : null; while (x && !managed(x)) x = x.nextSibling; return x; }
    function parse(html) { return new DOMParser().parseFromString('<!doctype html><html><body>' + html + '</body></html>', 'text/html').body; }

    /** What makes two unkeyed elements "the same one": the element name, the first class and the attributes that name a part of the panel or a field. */
    var SIG_ATTRS = ['data-dx-panel', 'data-dx-pane', 'data-dx-tab', 'data-focus', 'name', 'type'];
    var SIG_CTL = /^(INPUT|SELECT|TEXTAREA|BUTTON)$/, sigs = new WeakMap();   // sigs is emptied at the start of every merge: the live DOM changes between merges
    function sig(n) {
        if (n.nodeType !== 1) return '#text';
        var s = sigs.get(n);
        if (s === undefined) {
            // a field wrapper (div.cp-f ...) is told apart by the one field inside it: otherwise all of them look alike and a wrapper that appears or
            // disappears above shifts every later one by one place, and what was typed into them is thrown away. A container with several
            // different fields (the form, a section) has no such name, so it stays the same element when one of its fields comes or goes.
            var f = '';
            if (!SIG_CTL.test(n.nodeName)) {
                var names = [].map.call(n.querySelectorAll('[name]'), function (x) { return x.getAttribute('name'); });
                if (names.length && names.every(function (x) { return x === names[0]; })) f = names[0];
            }
            s = n.nodeName + '|' + ((n.getAttribute('class') || '').split(/\s+/)[0] || '') + '|' + SIG_ATTRS.map(function (a) { return n.getAttribute(a) || ''; }).join('|') + '|' + f;
            sigs.set(n, s);
        }
        return s;
    }

    /** For every node of B: the index of its counterpart in A, or -1. Keyed nodes by their key, the others in order, by sig(). */
    function match(A, B) {
        var byKey = {}, used = [], out = [], ptr = 0;
        A.forEach(function (a, i) { var k = keyOf(a); if (k && !(k in byKey)) byKey[k] = i; });
        B.forEach(function (b) {
            var k = keyOf(b), hit = -1;
            if (k) { if (k in byKey && !used[byKey[k]]) hit = byKey[k]; }
            else {
                for (var i = ptr; i < A.length; i++) { if (!used[i] && !keyOf(A[i]) && sig(A[i]) === sig(b)) { hit = i; ptr = i + 1; break; } }
            }
            if (hit >= 0) used[hit] = true;
            out.push(hit);
        });
        return out;
    }

    function labelOf(el) {
        var lab = el.id && $('label[for="' + (window.CSS && CSS.escape ? CSS.escape(el.id) : el.id) + '"]');
        if (!lab) { var host = el.closest('.cp-f, .dx-f, .mb-3, .col, .form-group'); lab = host && $('label', host); }
        var t = lab ? lab.textContent.replace(/\(optional\)/ig, '').replace(/\s+/g, ' ').trim() : '';
        return t || el.getAttribute('aria-label') || el.name || 'a field';
    }
    function shown(el) {
        if (el.tagName === 'SELECT') { var o = el.options[el.selectedIndex]; return o ? o.text.trim() : ''; }
        if (el.type === 'checkbox' || el.type === 'radio') return el.checked ? 'ticked' : 'not ticked';
        return el.value;
    }

    function syncAttrs(l, b, n, ctx) {
        var names = {}, tag = n.nodeName, ctl = tag === 'INPUT' && !NOT_TEXT.test((n.getAttribute('type') || 'text').toLowerCase());
        [].forEach.call(b.attributes, function (a) { names[a.name] = 1; });
        [].forEach.call(n.attributes, function (a) { names[a.name] = 1; });
        Object.keys(names).forEach(function (name) {
            if (ctl && (name === 'value' || name === 'checked')) return;       // the control's own logic, below
            if (tag === 'OPTION' && name === 'selected') return;               // the select's
            var bv = b.getAttribute(name), nv = n.getAttribute(name);
            if (bv === nv) return;                                             // the server did not change it: whatever the page did to it stays
            if (name === 'class') {
                var bt = (bv || '').split(/\s+/).filter(Boolean), nt = (nv || '').split(/\s+/).filter(Boolean);
                bt.forEach(function (t) { if (nt.indexOf(t) < 0) l.classList.remove(t); });
                nt.forEach(function (t) { if (bt.indexOf(t) < 0) l.classList.add(t); });
            } else if (nv === null) l.removeAttribute(name);
            else l.setAttribute(name, nv);
            ctx.changed++; ctx.touch(l);
        });
    }

    /** A form control whose default (what the server drew) changed. Typed in it since? Then it is a conflict, and the colleague's value wins. */
    function mergeControl(l, b, n, ctx) {
        var tag = n.nodeName, type = (n.getAttribute('type') || 'text').toLowerCase();
        if (tag === 'INPUT' && NOT_TEXT.test(type)) return;
        if (tag === 'INPUT' && (type === 'checkbox' || type === 'radio')) {
            var bc = b.hasAttribute('checked'), nc = n.hasAttribute('checked');
            if (b.getAttribute('value') !== n.getAttribute('value') && n.hasAttribute('value')) l.setAttribute('value', n.getAttribute('value'));
            if (bc === nc) return;
            var mineC = l.checked, dirtyC = mineC !== bc;
            if (nc) l.setAttribute('checked', ''); else l.removeAttribute('checked');
            l.checked = nc;
            if (dirtyC && mineC !== nc && type === 'checkbox') ctx.conflict(l, shown({ type: 'checkbox', checked: mineC }), shown(l), mineC);
            ctx.changed++; ctx.touch(l);
            return;
        }
        var bv = b.value, nv = n.value;
        if (bv === nv) return;
        var mine = l.value, dirty = mine !== bv;
        if (tag === 'TEXTAREA') l.defaultValue = n.defaultValue; else l.setAttribute('value', n.getAttribute('value') == null ? '' : n.getAttribute('value'));
        l.value = nv;
        if (dirty && mine !== nv) ctx.conflict(l, mine, nv, mine);
        ctx.changed++; ctx.touch(l);
    }

    function mergeSelect(l, b, n, ctx) {
        var mine = l.value, mineText = shown(l);
        mergeKids(l, b, n, ctx);
        var bv = b.value, nv = n.value;
        if (bv !== nv) {
            l.value = nv;
            if (mine !== bv && mine !== nv) ctx.conflict(l, mineText, shown(l), mine);
            ctx.changed++; ctx.touch(l);
        } else if (l.value !== mine && [].some.call(l.options, function (o) { return o.value === mine; })) l.value = mine;   // the options were redrawn: keep the choice
    }

    function removeNode(el, ctx) {
        var par = el.parentNode;
        if (el.nodeType === 1) {
            (el.matches('[data-dx-panel]') ? [el] : $$('[data-dx-panel]', el)).forEach(function (p) { if (!p.hidden && ctx.closed.indexOf(p.dataset.dxPanel) < 0) ctx.closed.push(p.dataset.dxPanel); });
        }
        el.remove(); ctx.changed++; ctx.touch(par);
    }

    function mergeEl(l, b, n, ctx) {
        syncAttrs(l, b, n, ctx);
        if (l.matches(SKIP) || n.matches(SKIP)) return;
        if (n.nodeName === 'INPUT' || n.nodeName === 'TEXTAREA') { mergeControl(l, b, n, ctx); return; }
        if (n.nodeName === 'SELECT') { mergeSelect(l, b, n, ctx); return; }
        mergeKids(l, b, n, ctx);
    }

    function mergeKids(l, b, n, ctx) {
        var LK = kids(l), BK = kids(b), NK = kids(n);
        var lb = match(LK, BK), bn = match(BK, NK);
        var live = BK.map(function (x, i) { return lb[i] >= 0 ? LK[lb[i]] : null; });
        var kept = [], ref = LK.length ? LK[0] : null;
        NK.forEach(function (nk, j) {
            var bi = bn[j], lk = bi >= 0 ? live[bi] : null, bk = bi >= 0 ? BK[bi] : null;
            if (bi >= 0) kept[bi] = true;
            if (lk && lk.nodeName !== nk.nodeName) { if (lk === ref) ref = after(lk); removeNode(lk, ctx); lk = null; }
            if (!lk) { l.insertBefore(document.importNode(nk, true), ref); ctx.changed++; ctx.touch(l); return; }
            if (lk === ref) ref = after(lk); else l.insertBefore(lk, ref);
            // a text node is REPLACED, never edited in place: the staff "Protect" watch (partials/protect) reads an edited text node as Inspect element and reloads the page
            if (lk.nodeType === 3) { if (bk.nodeValue !== nk.nodeValue) { l.replaceChild(document.createTextNode(nk.nodeValue), lk); ctx.changed++; ctx.touch(l); } }
            else mergeEl(lk, bk, nk, ctx);
        });
        BK.forEach(function (bk, i) { if (!kept[i] && live[i]) removeNode(live[i], ctx); });
    }

    /**
     * Merge `next` (the panel as it should be now) into `live` (the panel on screen) using `opts.base` (what the panel on screen was built from).
     * Returns an object: changed (how many writes), conflicts (a list of label, mine, theirs, name), closedForms (names of the forms that were open and are gone), touched (elements).
     */
    function sxMorph(live, next, opts) {
        var base = opts && opts.base, ctx = { changed: 0, conflicts: [], closed: [], touched: [] };
        ctx.touch = function (el) { if (el && el.nodeType === 1 && ctx.touched.indexOf(el) < 0) ctx.touched.push(el); };
        ctx.conflict = function (el, mine, theirs, raw) {
            el.classList.add('lv-changed-field');
            ctx.conflicts.push({ label: labelOf(el), mine: mine, theirs: theirs, name: el.name || '', el: el, raw: raw });
        };
        if (!base) return { changed: 0, conflicts: [], closedForms: [], touched: [], skipped: true };
        sigs = new WeakMap();
        mergeKids(live, base, next, ctx);
        if (ctx.changed) {   // what the page's scripts work out from the form: once more, with what the server now says
            $$('form[data-dx-out]', live).forEach(function (f) { var d = f.elements.date; if (d) d.dispatchEvent(new Event('input', { bubbles: true })); });
            $$('form.cp-inv', live).forEach(function (f) { f.dispatchEvent(new Event('change', { bubbles: true })); });
        }
        return { changed: ctx.changed, conflicts: ctx.conflicts, closedForms: ctx.closed, touched: ctx.touched };
    }
    window.sxMorph = sxMorph;

    // ================================================================ banners, the note, the glow
    var S = { id: null, banners: [], conflicts: [], running: null, queue: [], again: false, retries: 0 };
    function reset() { S.id = null; S.banners = []; S.conflicts = []; L.el.classList.remove('lv-gone'); }
    function forget(id) { if (S.id !== id) { reset(); S.id = id; } }

    function banner(key, kind, icon, html, acts, pulse) {
        S.banners = S.banners.filter(function (x) { return x.key !== key; });
        S.banners.push({ key: key, kind: kind, icon: icon, html: html, acts: acts || '', pulse: !!pulse });
    }
    function unbanner() { var keys = [].slice.call(arguments); S.banners = S.banners.filter(function (x) { return keys.indexOf(x.key) < 0; }); }
    function paintBanners() {
        var root = $('[data-dx]', L.body), at = root && $('.dx-head', root); if (!at) return;
        $$('.lv-banner', root).forEach(function (n) { n.remove(); });
        S.banners.forEach(function (x) {
            var n = document.createElement('div'); n.className = 'lv-banner ' + x.kind + (x.pulse ? ' pulse' : ''); n.dataset.key = x.key; n.setAttribute('role', 'status');
            n.innerHTML = '<i class="bi bi-' + x.icon + '"></i><div>' + x.html + (x.acts ? '<div class="acts">' + x.acts + '</div>' : '') + '</div><button type="button" class="x" data-lv-act="dismiss" aria-label="Dismiss"><i class="bi bi-x-lg"></i></button>';
            at.insertAdjacentElement('afterend', n); at = n;
        });
    }
    // the panel is redrawn by the person's own saves: the banners go back on it; another guest in it: they go away
    new MutationObserver(function () {
        var root = $('[data-dx]', L.body);
        if (root && S.id && root.dataset.stay !== S.id) reset();
        else if (root && S.banners.length && !$('.lv-banner', L.body)) paintBanners();
    }).observe(L.body, { childList: true });
    L.el.addEventListener('hidden.bs.offcanvas', reset);

    function headNote(by, at) {
        var c = $('.dx-crumb', L.body); if (!c) return;
        $$('.lv-note', c).forEach(function (x) { x.remove(); });
        var n = document.createElement('span'); n.className = 'lv-note'; n.innerHTML = '<i class="bi bi-arrow-repeat"></i>Updated by ' + esc(by) + (at ? ' · ' + esc(at) : '');
        c.insertBefore(n, c.lastElementChild);
        setTimeout(function () { n.remove(); }, 9500);
    }
    var CARDS = ['.dx-head .dx-chips', '.dx-head .dx-id', '.dx-stay', '.dx-bill', '.dx-bar', '.dx-dock'];
    function glow(touched) {
        var root = $('[data-dx]', L.body); if (!root) return;
        CARDS.forEach(function (sel) {
            var el = $(sel, root); if (!el || !touched.some(function (t) { return t === el || el.contains(t); })) return;
            el.classList.remove('lv-flash'); void el.offsetWidth; el.classList.add('lv-flash');
            setTimeout(function () { el.classList.remove('lv-flash'); }, 2800);
        });
    }

    document.addEventListener('click', function (e) {
        var t = e.target.closest && e.target.closest('[data-lv-act]'); if (!t || !L.el.contains(t)) return;
        var act = t.dataset.lvAct;
        e.preventDefault(); e.stopPropagation();
        if (act === 'dismiss') {
            var bn = t.closest('.lv-banner'), key = bn && bn.dataset.key;
            S.banners = S.banners.filter(function (x) { return x.key !== key; });
            if (key === 'conflict') { S.conflicts.forEach(function (c) { c.el.classList.remove('lv-changed-field'); }); S.conflicts = []; }
            if (bn) bn.remove();
        } else if (act === 'putback') {
            var restored = [];
            S.conflicts.forEach(function (c) {
                if (!c.el.isConnected) return;
                if (c.el.type === 'checkbox' || c.el.type === 'radio') c.el.checked = !!c.raw; else c.el.value = c.raw;
                c.el.classList.remove('lv-changed-field'); restored.push(c.el);
            });
            S.conflicts = []; unbanner('conflict'); paintBanners();
            if (restored[0]) restored[0].focus();
            if (window.sxLive && sxLive.toast) sxLive.toast('<b>' + (restored.length === 1 ? 'Your value is' : 'Your values are') + ' back in the form</b>', 'Press Save to overwrite what your colleague entered', 'pencil');
        } else if (act === 'open') {
            var to = t.dataset.id; reset(); P.open(to);
        } else if (act === 'close') { P.close(); }
    }, true);
    // typing in a field that was just replaced: it is yours again, the highlight goes
    document.addEventListener('input', function (e) { if (e.target.classList && e.target.classList.contains('lv-changed-field') && L.el.contains(e.target)) e.target.classList.remove('lv-changed-field'); });

    // ================================================================ refreshLive
    function uniq(list) { return list.filter(function (x, i) { return x && list.indexOf(x) === i; }); }
    function lastOf(list, kind) { for (var i = list.length - 1; i >= 0; i--) if (list[i].kind === kind) return list[i]; return null; }
    var FORM_NAMES = { out: 'check-out form', charge: 'add-charge form' };

    function conflictBanner(by, at, conflicts) {
        var one = conflicts.length === 1, c = conflicts[0];
        var head = one
            ? '<b>' + esc(by) + ' changed ' + esc(c.label) + ' to ' + esc(short(c.theirs)) + (at ? ' at ' + esc(at) : '') + ' while you were editing it.</b> What you typed (' + esc(short(c.mine)) + ') was replaced. Your other changes are still there.'
            : '<b>' + esc(by) + ' changed ' + conflicts.length + ' of the things you were editing' + (at ? ' at ' + esc(at) : '') + '.</b> What you typed in ' + esc(conflicts.map(function (x) { return x.label; }).join(', ')) + ' was replaced. Your other changes are still there.';
        var acts = '<button type="button" class="lv-btn dark" data-lv-act="putback">' + (one ? 'Put my ' + esc(short(c.mine, 20)) + ' back' : 'Put my values back') + '</button><button type="button" class="lv-btn" data-lv-act="dismiss">' + (one ? 'Keep ' + esc(short(c.theirs, 20)) : 'Keep ' + esc(by) + '\'s') + '</button>';
        banner('conflict', 'warn', 'exclamation-triangle-fill', head, acts, true);
    }

    function apply(id, html, rel) {
        var base = L.html();
        if (base == null) return P.refresh();                              // no record of what the panel was built from: the plain refresh
        var res = sxMorph(L.body, parse(html), { base: parse(base) });
        L.built(html);
        L.el.classList.remove('lv-gone'); unbanner('gone', 'merge');
        if (!res.changed) return;
        var mine = rel.filter(function (c) { return String(c.stay) === id; }), last = mine[mine.length - 1] || rel[rel.length - 1] || null;
        var by = uniq(mine.map(function (c) { return c.by; })).join(', ') || (last && last.by) || 'a colleague', at = last && last.at || '';
        var out = lastOf(mine, 'check_out'), back = lastOf(mine, 'reopen'), moved = lastOf(mine, 'move');
        var closed = res.closedForms.map(function (n) { return FORM_NAMES[n] || 'form'; });
        if (out) {
            unbanner('reopen');
            banner('out', 'danger', 'box-arrow-right', '<b>This stay was checked out by ' + esc(out.by || by) + (out.at ? ' at ' + esc(out.at) : '') + '.</b>' + (closed.length ? ' The ' + esc(closed.join(' and ')) + ' you had open was closed; nothing of yours was saved.' : '') + ' The room is now empty.');
        } else if (back) {
            unbanner('out');
            banner('reopen', 'info', 'arrow-counterclockwise', '<b>' + esc(back.by || by) + ' undid the check-out' + (back.at ? ' at ' + esc(back.at) : '') + '.</b> The guest is back in the house.');
        } else if (closed.length) {
            banner('closed', 'warn', 'exclamation-triangle-fill', '<b>The ' + esc(closed.join(' and ')) + ' you had open was closed' + (at ? ' at ' + esc(at) : '') + ', it does not apply any more.</b> Nothing of yours was saved.');
        }
        if (moved) {
            var m = /^moved from room (.+?) to room (.+)$/.exec(moved.text || '');
            banner('move', 'info', 'arrow-left-right', '<b>' + esc(moved.by || by) + (m ? ' moved this guest from room ' + esc(m[1]) + ' to room ' + esc(m[2]) : ' moved this guest to another room') + (moved.at ? ' at ' + esc(moved.at) : '') + '.</b> Everything on this panel (bill, payments, guests) is the same stay, it just has a new room.');
        }
        if (res.conflicts.length) { S.conflicts = res.conflicts; conflictBanner(by, at, res.conflicts); }
        paintBanners();
        if (mine.length || !rel.length) headNote(by, at);
        glow(res.touched);
        if (mine.length && document.querySelector('.modal.show') && window.sxLive && sxLive.toast) sxLive.toast('<b>' + esc(by) + '</b> changed this room while this dialog was open', 'Check the amounts before saving', 'exclamation-triangle');
    }

    function gone(id, rel) {
        var root = $('[data-dx]', L.body); if (!root) return;
        var mine = rel.filter(function (c) { return String(c.stay) === id; }), merge = lastOf(mine, 'merge'), removed = lastOf(mine, 'removed'), any = merge || removed || mine[mine.length - 1] || {};
        var by = any.by || 'a colleague', at = any.at ? ' at ' + esc(any.at) : '';
        if (merge && merge.into) {
            unbanner('gone');
            banner('merge', 'info', 'sign-merge-right', '<b>' + esc(by) + ' ' + esc(merge.text || 'merged this record into another one') + at + '.</b> The guest is still here, in that record; the charges and payments were carried over. This record no longer exists.', '<button type="button" class="lv-btn dark" data-lv-act="open" data-id="' + esc(merge.into) + '">Open that record</button>');
        } else if (!S.banners.some(function (x) { return x.key === 'merge'; })) {
            banner('gone', 'danger', 'trash3-fill', '<b>This guest record was removed by ' + esc(by) + at + '.</b> The room no longer has it. Nothing here can be saved any more.', '<button type="button" class="lv-btn dark" data-lv-act="close">Close this panel</button>');
        }
        L.el.classList.add('lv-gone'); paintBanners(); headNote(by, any.at || '');
    }

    function go(id, rel) {
        var seq = L.seq();
        var run = L.get(id).then(function (r) {
            if (r.status === 404) return { gone: true };
            if (r.redirected || !r.ok) throw new Error('status ' + r.status);   // redirected = signed out: the login page must never be merged into the drawer
            return r.text().then(function (h) { return { html: h }; });
        }).then(function (res) {
            if (P.id() !== id) return;
            if (L.seq() !== seq) { S.again = true; return; }                // the panel was redrawn (one of the person's own saves) while we asked: ask again
            forget(id);
            if (res.gone) gone(id, rel); else apply(id, res.html, rel);
            S.retries = 0;
        }).catch(function () {
            if (S.retries++ < 3) setTimeout(function () { if (P.id() === id) P.refreshLive([]); }, 3000);   // it was only the panel's own request that failed: try again
        }).then(function () {
            S.running = null;
            if (S.again && P.id() === id) { var q = S.queue; S.queue = []; S.again = false; return go(id, q); }
            S.queue = []; S.again = false;
        });
        S.running = run;
        return run;
    }

    /** `changes` are the poll's entries (empty: something unknown changed, or the page was away: fetch the panel anyway). */
    P.refreshLive = function (changes) {
        var id = P.id();
        if (id == null || !L.el.classList.contains('show') || L.html() == null) return Promise.resolve();   // closed, or still loading (that fetch is the newest anyway)
        var list = changes || [], root = $('[data-dx]', L.body), room = root ? String(root.dataset.room || '') : '';
        var rel = list.filter(function (c) { return !c.stay || String(c.stay) === id || String(c.into) === id || (room && (String(c.room) === room || String(c.prev_room) === room)); });
        if (list.length && !rel.length) return Promise.resolve();            // other rooms only
        if (S.running) { S.queue = S.queue.concat(rel); S.again = true; return S.running; }
        return go(id, rel);
    };
    }
})();
</script>
