{{-- The script of the Live cards tab's two views (Grid | Table) and of the room grid itself. Included after the page's own script, which defines
     window.dcTable (the table). Needs the markup of the Live cards section of door-cards.blade.php. --}}
<script>
(function () {
    var wrap = document.getElementById('dcLive');
    if (!wrap) return;
    var KEY = 'bellevie.doorcards.view';
    var gridUrl = wrap.getAttribute('data-grid-url');
    var gridBox = document.getElementById('dcGrid'), info = document.getElementById('dcGridInfo'), none = document.getElementById('dcGridNone'), fail = document.getElementById('dcGridFail');
    var unm = document.getElementById('dcUnmatched'), box = document.getElementById('dcFilter'), drawer = document.getElementById('dcDrawer');
    var tiles = [], byRoom = {}, cache = {}, state = '', total = 0, shown = 0, failed = false, view = '', hashRoom = (location.hash.match(/^#room-(\d+)$/) || [])[1] || null;
    var closeBtn = '<button type="button" class="mk-d-x mk-d-x-abs" data-mk-close aria-label="Close"><i class="bi bi-x-lg"></i></button>';

    function pref() { try { var v = localStorage.getItem(KEY); return v === 'grid' || v === 'table' ? v : null; } catch (e) { return null; } }
    function remember(v) { try { localStorage.setItem(KEY, v); } catch (e) {} }
    function get(url) {
        return fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); });
    }

    // ---- the two views --------------------------------------------------------------------------------------------------------------------------
    // ?view=grid|table in the URL wins for this visit; otherwise the choice this browser made last time; otherwise the grid.
    function setView(v, byHand) {
        view = v;
        document.getElementById('dcGridView').classList.toggle('mk-hide', v !== 'grid');
        document.getElementById('dcTableView').classList.toggle('mk-hide', v !== 'table');
        unm.classList.toggle('mk-hide', v !== 'grid');
        document.querySelectorAll('#dcView button').forEach(function (b) { var on = b.getAttribute('data-v') === v; b.classList.toggle('on', on); b.setAttribute('aria-pressed', on ? 'true' : 'false'); });
        if (v === 'grid') { if (window.dcTable) window.dcTable.hide(); showGrid(); }
        else if (window.dcTable) window.dcTable.show();
        if (byHand) {
            remember(v); closeDrawer();
            var u = new URL(location.href); u.searchParams.set('view', v); u.hash = '';
            history.replaceState(null, '', u.pathname + u.search);
            var r = document.querySelector('[data-dc-refresh]'); if (r) r.setAttribute('href', location.href);
        }
    }
    document.getElementById('dcView').addEventListener('click', function (e) { var b = e.target.closest('button'); if (b && b.getAttribute('data-v') !== view) setView(b.getAttribute('data-v'), true); });

    // ---- the room grid --------------------------------------------------------------------------------------------------------------------------
    function showGrid() { if (!state) loadPage(shown); else applyFilter(); }
    function esc(t) { return String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;'); }

    // The rooms come GRID_PAGE at a time and the page keeps asking until all are in, so the first tiles show at once and no call is big.
    function loadPage(offset) {
        state = 'loading'; failed = false; fail.classList.add('mk-hide'); applyFilter();
        fetch(gridUrl + '?offset=' + offset, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (d) {
                if (offset === 0 && d.unmatched) unm.innerHTML = d.unmatched;
                d.sections.forEach(addSection);
                total = d.total; shown = d.shown;
                tiles = [].slice.call(gridBox.querySelectorAll('.mk-tile'));
                tiles.forEach(function (t) { byRoom[t.getAttribute('data-room')] = t; });
                if (d.left > 0) { applyFilter(); loadPage(d.shown); return; }
                state = 'done'; applyFilter();
                if (hashRoom && byRoom[hashRoom]) { var id = hashRoom; hashRoom = null; openRoom(id); }
            })
            .catch(function () { state = ''; failed = true; fail.classList.remove('mk-hide'); applyFilter(); });
    }
    function addSection(s) {
        var sec = gridBox.querySelector('.mk-bsec[data-bsec="' + s.id + '"]');
        if (!sec) {
            sec = document.createElement('div'); sec.className = 'mk-bsec'; sec.setAttribute('data-bsec', s.id);
            sec.innerHTML = '<div class="mk-bhead"></div><div class="mk-grid"></div>';
            gridBox.appendChild(sec);
        }
        sec.querySelector('.mk-bhead').innerHTML = esc(s.name || '') + ' <span>' + s.rooms + ' rooms · ' + s.in_house + ' in house</span>';
        sec.querySelector('.mk-grid').insertAdjacentHTML('beforeend', s.html);
    }
    // The search runs on the tiles that are in (each carries room, guests, doors, live card numbers and issuers) and again as more arrive.
    function applyFilter() {
        var q = box ? box.value.trim().toLowerCase() : '', n = 0;
        tiles.forEach(function (t) { var ok = !q || t.getAttribute('data-q').indexOf(q) > -1; t.classList.toggle('mk-hide', !ok); if (ok) n++; });
        [].forEach.call(gridBox.querySelectorAll('.mk-bsec'), function (s) { s.classList.toggle('mk-hide', !s.querySelector('.mk-tile:not(.mk-hide)')); });
        var done = state === 'done';
        none.classList.toggle('mk-hide', !(done && total > 0 && n === 0));
        if (state === 'loading') info.textContent = 'Loading the rooms…' + (total ? ' ' + shown + ' of ' + total : '');
        else if (failed) info.textContent = tiles.length ? 'Only ' + tiles.length + ' of ' + total + ' rooms could be loaded.' : '';
        else if (!total) info.textContent = 'There are no rooms to show.';
        else if (q) info.textContent = 'Showing ' + n + ' of ' + total + ' rooms matching "' + box.value.trim() + '".';
        else info.textContent = 'Showing all ' + total + ' rooms.';
    }
    if (box) box.addEventListener('input', function () { if (view === 'grid') applyFilter(); });
    document.getElementById('dcGridRetry').addEventListener('click', function () { loadPage(shown); });

    // ---- a room's drawer (the same one as the Mockup's) ------------------------------------------------------------------------------------------
    function show(html) {
        drawer.innerHTML = html;
        var nav = document.createElement('div'); nav.className = 'mk-d-nav';
        nav.innerHTML = '<button type="button" data-mk-prev aria-label="Previous room"><i class="bi bi-chevron-up"></i></button><button type="button" data-mk-next aria-label="Next room"><i class="bi bi-chevron-down"></i></button>';
        var head = drawer.querySelector('.mk-d-head'); if (head) head.insertBefore(nav, head.querySelector('.mk-d-x'));
        drawer.scrollTop = 0;
    }
    function openRoom(id) {
        id = String(id);
        var t = byRoom[id]; if (!t) return;
        tiles.forEach(function (x) { x.classList.toggle('sel', x === t); });
        drawer.setAttribute('data-room', id); drawer.setAttribute('aria-hidden', 'false');
        document.body.classList.add('mk-open'); history.replaceState(null, '', location.pathname + location.search + '#room-' + id);
        if (cache[id]) { show(cache[id]); return; }
        drawer.innerHTML = '<div class="mk-d-load"><div class="mk-spin"></div><div>Loading room ' + esc(t.querySelector('.no').textContent) + '…</div></div>' + closeBtn; drawer.scrollTop = 0;
        get(t.getAttribute('data-url'))
            .then(function (html) { cache[id] = html; if (drawer.getAttribute('data-room') === id) show(html); })
            .catch(function () { if (drawer.getAttribute('data-room') === id) drawer.innerHTML = '<div class="mk-d-load"><div>This room could not be loaded.</div><button type="button" class="cs-btn mt-2" data-mk-retry>Try again</button></div>' + closeBtn; });
    }
    function closeDrawer() {
        if (!document.body.classList.contains('mk-open')) return;
        document.body.classList.remove('mk-open'); drawer.setAttribute('aria-hidden', 'true');
        tiles.forEach(function (x) { x.classList.remove('sel'); });
        history.replaceState(null, '', location.pathname + location.search);
    }
    function step(d) {
        var vis = tiles.filter(function (t) { return !t.classList.contains('mk-hide') && !t.closest('.mk-hide'); });
        var i = vis.findIndex(function (t) { return t.getAttribute('data-room') === drawer.getAttribute('data-room'); }); if (i < 0) return;
        var n = vis[(i + d + vis.length) % vis.length]; openRoom(n.getAttribute('data-room')); n.scrollIntoView({ block: 'nearest' });
    }
    document.addEventListener('click', function (e) {
        var t = e.target.closest('#dcGrid .mk-tile'); if (t) { openRoom(t.getAttribute('data-room')); return; }
        if (e.target.closest('[data-mk-close]') || e.target === document.getElementById('dcVeil')) closeDrawer();
        if (e.target.closest('[data-mk-prev]')) step(-1);
        if (e.target.closest('[data-mk-next]')) step(1);
        if (e.target.closest('[data-mk-retry]')) { var cid = drawer.getAttribute('data-room'); delete cache[cid]; openRoom(cid); }
        var more = e.target.closest('[data-mk-more]');
        if (more && drawer.contains(more)) {
            var holder = more.closest('.mk-more'); more.disabled = true; more.textContent = 'Loading…';
            get(more.getAttribute('data-mk-more')).then(function (html) { holder.outerHTML = html; }).catch(function () { more.disabled = false; more.textContent = 'Could not load. Try again'; });
        }
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeDrawer(); });

    setView(wrap.getAttribute('data-explicit') === '1' ? wrap.getAttribute('data-view') : (pref() || 'grid'), false);
})();
</script>
