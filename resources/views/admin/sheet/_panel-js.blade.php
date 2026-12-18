{{--
    The guest panel's behaviour (the panel itself is fetched into the page and cannot carry scripts): the tabs, the forms that open above the
    bar at the bottom (Add charge, Check out), the "+" next to a bill line, and the check-out form that re-works what it will do when the date
    is changed. Nothing here talks to the server: every save is a normal form post that _inplace-js sends without leaving the page.
    window.csxTab(idOrElement) opens a tab (or the tab that holds an element); window.csxTabNow() says which one is open.
--}}
<script>
(function () {
    var body = document.getElementById('csPanelBody'), panelEl = document.getElementById('csPanel');
    if (!body) return;
    function root() { return body.querySelector('[data-dx]'); }
    function $$(sel, ctx) { return [].slice.call((ctx || root() || document).querySelectorAll(sel)); }

    // ---- tabs
    function tabNow() { var t = root() && root().querySelector('.dx-tab.on'); return t ? t.dataset.dxTab : null; }
    function tab(which) {
        var r = root(); if (!r || !which) return;
        var id = which;
        if (which.nodeType) { var p = which.closest('[data-dx-pane]'); id = p ? p.dataset.dxPane : null; }
        if (!id || !r.querySelector('[data-dx-pane="' + id + '"]')) return;
        $$('[data-dx-pane]', r).forEach(function (p) { p.hidden = p.dataset.dxPane !== id; });
        $$('.dx-tab', r).forEach(function (t) { var on = t.dataset.dxTab === id; t.classList.toggle('on', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); });
    }
    window.csxTab = tab; window.csxTabNow = tabNow;

    // ---- the forms that open above the bar
    function panelOpen() { return root() && root().querySelector('.dx-panel:not([hidden])'); }
    function closePanels() { $$('.dx-panel').forEach(function (p) { p.hidden = true; }); }
    function openPanel(name, focus) {
        var r = root(), p = r && r.querySelector('[data-dx-panel="' + name + '"]');
        if (!p) return null;
        var was = !p.hidden;
        closePanels();
        if (was && !focus) return null;   // pressing the same button again closes it
        p.hidden = false;
        var first = p.querySelector('input:not([type=hidden]):not([type=radio]):not([type=date]),select');
        if (first && focus !== false) { try { first.focus({ preventScroll: true }); } catch (e) { first.focus(); } }
        p.scrollIntoView({ block: 'nearest' });
        return p;
    }

    // ---- the check-out form: what it will do, worked out again when the date is changed
    function money(cur, v) { var n = Math.abs(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); return (v < 0 ? '−' : '') + cur + n; }
    function plural(n, one) { return n + ' ' + one + (n === 1 ? '' : 's'); }
    function dm(iso) { return iso.slice(8, 10) + '/' + iso.slice(5, 7); }
    function recompute(f) {
        var legs = JSON.parse(f.dataset.legs || '{}'), date = f.elements.date.value, leg = legs[date], cur = f.dataset.currency;
        var late = f.dataset.late === '1' && date === f.dataset.today;
        var badge = f.querySelector('[data-late-now]'); if (badge) badge.style.display = late ? '' : 'none';
        var ul = f.querySelector('[data-dx-will]'), btn = f.querySelector('[data-dx-confirm]');
        if (!leg) { if (btn) btn.disabled = true; return; }
        if (btn) btn.disabled = false;
        var nowDays = +f.dataset.daysNow, nowRoom = +f.dataset.roomNow;
        var h = '<li><i class="bi bi-moon-stars"></i><div>Charged as <b>' + plural(leg.d, 'night') + '</b> (' + f.dataset.arrivalLabel + ' → ' + dm(date) + '). The check-out day is not charged'
            + (date === f.dataset.today && nowDays !== leg.d ? ', so the room line moves from ' + plural(nowDays, 'day') + ' to ' + plural(leg.d, 'night') : '') + '.</div>'
            + '<span class="fig">' + (date === f.dataset.today && nowRoom !== leg.room ? money(cur, nowRoom) + ' → ' : '') + money(cur, leg.room) + '</span></li>';
        if (late) h += '<li class="warn"><i class="bi bi-alarm-fill"></i><div>Recorded as a <b>late check-out</b>: it is ' + f.dataset.hotelNow + ', after the ' + f.dataset.limit + ' check-out time. Nothing extra is charged.</div></li>';
        var due = +leg.due;
        if (due > 0.004) h += '<li class="bad"><i class="bi bi-exclamation-octagon-fill"></i><div><b>' + money(cur, due) + ' is still due</b> after they leave. Record the payment first if they are paying now.</div><span class="fig" style="color:var(--red)">' + money(cur, due) + '</span></li>';
        else if (due < -0.004) h += '<li class="good"><i class="bi bi-check-circle-fill"></i><div>Nothing due. They will be <b>in credit by ' + money(cur, Math.abs(due)) + '</b> (they paid ahead of the nights now billed).</div><span class="fig" style="color:var(--blu)">' + money(cur, Math.abs(due)) + '</span></li>';
        else h += '<li class="good"><i class="bi bi-check-circle-fill"></i><div>Everything is paid. Nothing due.</div></li>';
        h += '<li><i class="bi bi-door-open"></i><div>Room ' + f.dataset.room + ' becomes empty and the guest is listed under <b>Check-out</b> on that day.</div></li>';
        ul.innerHTML = h;
        if (btn) {
            btn.classList.toggle('red', due > 0.004); btn.classList.toggle('dark', !(due > 0.004));
            btn.querySelector('span').textContent = due > 0.004 ? 'Check out with ' + money(cur, due) + ' unpaid' : 'Confirm check-out';
        }
    }

    document.addEventListener('input', function (e) { var f = e.target.closest && e.target.closest('form[data-dx-out]'); if (f && e.target.name === 'date') recompute(f); });
    document.addEventListener('change', function (e) { var f = e.target.closest && e.target.closest('form[data-dx-out]'); if (f && e.target.name === 'date') recompute(f); });

    document.addEventListener('click', function (e) {
        if (!e.target.closest || !e.target.closest('#csPanelBody')) return;
        var t = e.target.closest('[data-dx-tab]');
        if (t) { tab(t.dataset.dxTab); var tabs = t.closest('.dx-tabs'); if (tabs) { var sc = body.scrollTop, top = tabs.offsetTop; if (sc > top) body.scrollTop = top; } return; }
        var c = e.target.closest('[data-dx-charge]');
        if (c) {   // the "+" next to Restaurant, Laundry or Other on the bill: the charge form with that type chosen
            var p = openPanel('charge', true);
            if (p) { var rd = p.querySelector('input[name=kind][value="' + c.dataset.dxCharge + '"]'); if (rd) rd.checked = true; var a = p.querySelector('input[name=amount]'); if (a) a.focus({ preventScroll: true }); }
            return;
        }
        var o = e.target.closest('[data-dx-open]');
        if (o) { openPanel(o.dataset.dxOpen); return; }
        if (e.target.closest('[data-dx-close]')) { closePanels(); return; }
        var g = e.target.closest('[data-dx-goto]');
        if (g) {   // a link to a part of another tab, e.g. "Manage → Edit stay details": open the tab and the row, and bring it into view
            tab(g.dataset.dxGoto);
            var d = g.dataset.dxSub && document.getElementById(g.dataset.dxSub);
            if (d && d.tagName === 'DETAILS') d.open = true;
            if (d) d.scrollIntoView({ block: 'start', behavior: 'smooth' });
        }
    });

    // Escape closes the form above the bar first; only a second press closes the panel
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape' || !panelEl || !panelEl.classList.contains('show')) return;
        if (document.querySelector('.modal.show, .swal2-container') || !panelOpen()) return;
        closePanels(); e.stopPropagation(); e.preventDefault();
    }, true);

    // opened from a link that names a section (?open=…&focus=charge): the charge form is what that section is about now
    var origTab = window.csxTab;
    window.csxTab = function (which) {
        origTab(which);
        if (which && which.nodeType && which.dataset && which.dataset.focus === 'charge') openPanel('charge', true);
    };
})();
</script>
