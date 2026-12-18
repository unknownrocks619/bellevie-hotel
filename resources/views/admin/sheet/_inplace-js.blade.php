{{--
    The guest panel and the dialogs opened from it (Record payment, Refund, Split a payment, Email an invoice) save WITHOUT leaving the page:
    the form is posted with fetch (the controllers answer JSON through Sheet\SheetReply), a refusal is written into the dialog that is still
    open, and a save closes the dialog, toasts the message and just re-fetches the panel (window.csxPanel.refresh) and the rows behind it.
    A dialog opens over the panel; nothing closes the panel first. Include once on the Daily Sheet, after the page script's csxPanel.

    Which forms: any form inside the panel that carries a _back field, and any form of a dialog while the panel is open under it.
    Everything else (Quick Pay from the page, the row menus) keeps posting normally and reloading.
--}}
<style>
    .csx-err { color:#B91C1C; font-size:.78rem; font-weight:600; margin-top:3px; }
    .csx-sum { background:#FEF2F2; border:1px solid #FCA5A5; color:#991B1B; border-radius:10px; padding:9px 12px; font-size:.85rem; margin:0 0 14px; }
    .csx-sum ul { margin:0; padding-left:18px; } .csx-sum b { font-weight:700; }
    form.csx-busy { opacity:.75; pointer-events:none; }
</style>
<script>
(function () {
    var panelEl = document.getElementById('csPanel');
    if (!panelEl) return;
    var composerTpl = @json(route('admin.invoices.email-composer', 0));
    var drawerOpen = function () { return panelEl.classList.contains('show'); };
    var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
    var SUBMITS = 'button:not([type]), button[type=submit]';   // a <button> with no type submits too (the payment dialog's does that)

    // ---- A dialog over the open panel: the panel's focus trap steps aside while the dialog is up (it would pull the cursor back out of
    // the dialog's fields), and takes the focus again when the last dialog closes. The dialogs sit above the panel (z-index) already.
    function trap(on) {
        var inst = bootstrap.Offcanvas.getInstance(panelEl), t = inst && inst._focustrap;
        if (!t) return;
        try { on ? t.activate() : t.deactivate(); } catch (e) { /* a Bootstrap without the trap: nothing to move */ }
    }
    document.addEventListener('show.bs.modal', function () { if (drawerOpen()) trap(false); });
    document.addEventListener('hidden.bs.modal', function () {
        if (drawerOpen() && !document.querySelector('.modal.show')) trap(true);
    });

    // ---- errors, written where they belong
    function fieldFor(form, key) {
        var parts = key.split('.'), name = parts[0] + parts.slice(1).map(function (p) { return '[' + p + ']'; }).join('');
        var tries = ['[name="' + name + '"]', '[name="' + name + '[]"]', '[name="' + parts[0] + '[]"]', '[name="' + parts[0] + '"]'];
        for (var i = 0; i < tries.length; i++) { var el = form.querySelector(tries[i]); if (el && el.type !== 'hidden') return el; }
        return null;
    }
    function clearErrors(form) {
        $$('.csx-err, .csx-sum', form).forEach(function (n) { n.remove(); });
        $$('.is-invalid', form).forEach(function (n) { n.classList.remove('is-invalid'); });
    }
    function showErrors(form, errors, message) {
        clearErrors(form);
        var all = [];
        Object.keys(errors || {}).forEach(function (k) {
            var msgs = [].concat(errors[k]).filter(Boolean); if (!msgs.length) return;
            msgs.forEach(function (m) { if (all.indexOf(m) < 0) all.push(m); });
            var el = fieldFor(form, k);
            if (el && el.offsetParent !== null) {
                el.classList.add('is-invalid');
                var d = document.createElement('div'); d.className = 'csx-err'; d.textContent = msgs[0];
                var host = el.closest('.input-group') || el; host.insertAdjacentElement('afterend', d);
            }
        });
        if (!all.length && message) all.push(message);
        if (!all.length) return;
        var s = document.createElement('div'); s.className = 'csx-sum'; s.setAttribute('role', 'alert');
        s.innerHTML = '<b><i class="bi bi-exclamation-triangle me-1"></i>It was not saved.</b>' + (all.length === 1 ? ' ' : '<ul>') + all.slice(0, 6).map(function (m) {
            var t = document.createElement('div'); t.textContent = m; return all.length === 1 ? t.innerHTML : '<li>' + t.innerHTML + '</li>';
        }).join('') + (all.length === 1 ? '' : '</ul>');
        var modal = form.closest('.modal'), host = modal ? (modal.querySelector('.modal-body') || form) : form;
        host.insertBefore(s, host.firstChild);
        if (modal && modal.querySelector('.modal-body')) modal.querySelector('.modal-body').scrollTop = 0; else s.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    // ---- posting
    function post(form, submitter) {
        var fd; try { fd = new FormData(form, submitter || undefined); } catch (e) { fd = new FormData(form); }
        return fetch(form.getAttribute('action') || location.href, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.text().then(function (t) { var j = {}; try { j = JSON.parse(t) || {}; } catch (e) { /* an error page */ } return { ok: r.ok, status: r.status, data: j }; }); });
    }
    function restore(form) {
        form.classList.remove('csx-busy'); form._csxBusy = false;
        $$(SUBMITS, form).forEach(function (b) { if (b._csxHtml != null) { b.innerHTML = b._csxHtml; b.disabled = false; b._csxHtml = null; } });
    }
    function say(msg, icon) { if (window.appToast) appToast(msg, icon || 'success'); }

    function saved(form, d) {
        var modal = form.closest('.modal'), P = window.csxPanel, next = d.flash && d.flash.open_invoice_email;
        say(d.message || 'Saved.', 'success');
        if (modal) { var inst = bootstrap.Modal.getInstance(modal); if (inst) inst.hide(); }
        if (P) {
            if (d.stay != null && P.id() != null && String(d.stay) !== String(P.id())) P.open(d.stay, d.focus); else P.refresh();
        }
        if (window.sxQuietRefresh) window.sxQuietRefresh(true);
        if (next && window.bmOpenComposer) {
            var url = composerTpl.replace('/0/', '/' + next + '/');
            if (modal) { modal.addEventListener('hidden.bs.modal', function () { window.bmOpenComposer(url); }, { once: true }); } else window.bmOpenComposer(url);
        }
    }

    function failed(form, res) {
        var d = res.data || {};
        restore(form);
        if (res.status === 419) { say('Your session has expired. Reload the page and sign in again.', 'error'); return; }
        if (res.status === 422 || (d.errors && Object.keys(d.errors).length)) { showErrors(form, d.errors, d.message); return; }
        if (res.status === 403) { say(d.message && d.message !== 'Forbidden' ? d.message : 'You are not allowed to do that.', 'error'); return; }
        showErrors(form, {}, d.message || 'Something went wrong on the server. Nothing was saved. Try again.');
    }

    // The button's own words, kept from before a form's own "Saving…" handler changes them, so a refusal can put them back.
    document.addEventListener('submit', function (e) {
        $$(SUBMITS, e.target).forEach(function (b) { if (b._csxHtml == null) b._csxHtml = b.innerHTML; });
    }, true);

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (e.defaultPrevented || !(form instanceof HTMLFormElement) || String(form.getAttribute('method') || '').toLowerCase() !== 'post') return;   // getAttribute: the payment form has a field called "method"
        var inModal = form.closest('.modal'), inPanel = panelEl.contains(form);
        var inplace = (inPanel && form.querySelector('input[name="_back"]')) || (inModal && drawerOpen());
        if (!inplace) return;
        e.preventDefault();
        if (form._csxBusy) return;
        form._csxBusy = true; clearErrors(form);
        form.classList.add('csx-busy');
        post(form, e.submitter).then(function (res) {
            if (res.ok && res.data && res.data.ok !== false) { restore(form); saved(form, res.data); }
            else failed(form, res);
        }).catch(function () { restore(form); showErrors(form, {}, 'The server could not be reached. Nothing was saved. Check the connection and try again.'); });
    });

    window.csx = { post: post, showErrors: showErrors, clearErrors: clearErrors, drawerOpen: drawerOpen };
})();
</script>
