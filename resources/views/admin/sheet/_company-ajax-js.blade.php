{{--
    The guest list of a company statement filters in place: a tab, a filter box, a sort, a page or the search box asks the same page for its
    new state, and only what the filters change is swapped (the header line, the figures, the ageing card, the tabs and the table), so the page
    does not reload and the scroll stays where it is. The filter form itself is never replaced, so typing in Search keeps its focus.
    Anything this script cannot do falls back to a normal page load that puts the scroll back: the session ended, an error, a change that switches
    the header buttons on or off, or a change of the building, "Stays in", days or arrival filters,
    which decide which stays the Record payment dialog lists, and that dialog is part of the page, not of what is swapped.
--}}
<script>
// "Stays in": only a length ("At least", "At most", "Exactly") takes a number of days. Picking one opens the Days box and
// waits for the number: nothing is filtered until there is one.
function cpStaysIn(select) {
    var form = select.form, days = form.elements['days'], length = !!select.options[select.selectedIndex].dataset.len;
    days.disabled = !length;
    if (!length) days.value = '';
    if (length && !days.value) { days.focus(); return; }
    form.requestSubmit ? form.requestSubmit() : form.submit();
}

(function () {
    var form = document.querySelector('form.cp-fil'), rows = document.getElementById('cpRows');
    if (!form || !rows || !window.fetch || !window.URL || !window.DOMParser) return;

    // Back after a normal load that was caused by a filter: the scroll goes back where it was.
    try { var keep = sessionStorage.getItem('cpScroll'); if (keep !== null) { sessionStorage.removeItem('cpScroll'); window.scrollTo(0, parseInt(keep, 10) || 0); } } catch (e) {}

    var SWAP = ['cpSub', 'cpKpis', 'cpInsights', 'cpMainTabs', 'cpTabsBox', 'cpRows'];   // replaced as they come
    var PRESENT = ['#cpInvAll', '#cpPayAll', '#cpSelBar', '#paymentModal'];              // if one of these appears or goes, the page is loaded again
    var ctl = null, seq = 0, timer = null;

    function formUrl() {
        var u = new URL(form.action, location.href);
        u.search = '';
        new FormData(form).forEach(function (v, k) { if (String(v).trim() !== '') u.searchParams.set(k, v); });
        return u.toString();
    }
    function signature(root) { return PRESENT.map(function (s) { return root.querySelector(s) ? 1 : 0; }).join(''); }
    function whole(url) { try { sessionStorage.setItem('cpScroll', String(window.scrollY)); } catch (e) {} location.href = url; }

    function load(url, how) {
        if (ctl) ctl.abort();
        ctl = new AbortController();
        var mine = ++seq;
        if (how === 'push' && url === location.href) how = 'replace';   // Apply pressed again: no new history step
        rows.setAttribute('aria-busy', 'true'); rows.style.opacity = '.5';
        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' }, credentials: 'same-origin', cache: 'no-store', signal: ctl.signal })
            .then(function (r) { if (!r.ok) throw new Error('status ' + r.status); return r.text(); })
            .then(function (html) {
                if (mine !== seq) return;   // a newer filter is already on its way
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var fresh = doc.getElementById('cpRows');
                // The page is loaded again when the answer is not this page, or when it changes what the payment dialog covers.
                if (!fresh || signature(doc) !== signature(document) || fresh.dataset.scope !== rows.dataset.scope) { whole(url); return; }
                swap(doc);
                if (how === 'push') history.pushState({ cp: 1 }, '', url); else if (how === 'replace') history.replaceState({ cp: 1 }, '', url);
                rows.removeAttribute('aria-busy'); rows.style.opacity = '';
            })
            .catch(function (e) { if (e && e.name === 'AbortError') return; if (mine === seq) whole(url); });
    }

    function swap(doc) {
        SWAP.forEach(function (id) { var n = doc.getElementById(id), o = document.getElementById(id); if (n && o) o.innerHTML = n.innerHTML; });
        var nc = doc.getElementById('cpCsv'), oc = document.getElementById('cpCsv'); if (nc && oc) oc.href = nc.href;                                   // the CSV link and the Print form carry the filters
        var npf = doc.getElementById('cpPrintForm'), opf = document.getElementById('cpPrintForm'); if (npf && opf) opf.action = npf.action;
        var npb = doc.getElementById('cpPrint'), opb = document.getElementById('cpPrint'); if (npb && opb) { opb.disabled = npb.disabled; opb.title = npb.title; }   // nothing to print when no stay matches
        var ni = doc.getElementById('cpInvAll'), oi = document.getElementById('cpInvAll');                                                          // "Generate invoice": the stays it covers, and whether anything is left to invoice
        if (ni && oi) { oi.dataset.stays = ni.dataset.stays; oi.style.display = ni.style.display; }
        // The boxes follow the page (Clear, back and forward change them), except the one being typed in.
        Array.prototype.forEach.call(doc.querySelectorAll('form.cp-fil [name]'), function (n) {
            var o = form.elements[n.name];
            if (o && o !== document.activeElement && o.value !== n.value) o.value = n.value;
            if (o && n.name === 'days') o.disabled = n.disabled;
        });
        var nc = doc.getElementById('cpClear'), oc = document.getElementById('cpClear'); if (nc && oc) oc.style.display = nc.style.display;
        if (window.cpAfterSwap) window.cpAfterSwap();   // the ticks of the old rows are gone
    }

    form.addEventListener('submit', function (e) { e.preventDefault(); clearTimeout(timer); load(formUrl(), 'push'); });
    var q = form.elements['q'];
    if (q) q.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { load(formUrl(), 'replace'); }, 300); });

    // Tabs, column headings, pages and "Clear" are links: ask for them in place.
    var list = document.getElementById('cpList');
    if (list) list.addEventListener('click', function (e) {
        var a = e.target.closest ? e.target.closest('a[href]') : null;
        if (!a || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || a.target === '_blank') return;
        if (!a.closest('.cp-tabs, thead, [data-ajax-pager], #cpClear')) return;
        e.preventDefault();
        load(a.href, 'push');
    });
    window.addEventListener('popstate', function () { load(location.href, 'none'); });
})();
</script>
