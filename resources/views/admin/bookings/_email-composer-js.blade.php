{{-- Styles + script for the booking email composer (admin/bookings/_email-composer). Include once per page. --}}
@once
<style>
    .bm-field { display:grid; grid-template-columns:44px 1fr; align-items:center; gap:8px; margin-bottom:6px; }
    .bm-field label { font-size:.8rem; color:#6b7280; margin:0; }
    .bm-field input:disabled { background:#f8f9fa; color:#374151; }
    .bm-preview { width:100%; height:62vh; min-height:420px; border:1px solid #e5e7eb; border-radius:8px; background:#f4f4f4; display:block; }
</style>
<script>
/** Wire one composer form: live preview (debounced) and a "Sending…" state. Safe to call twice. */
window.bmInitComposer = function (form) {
    if (form._bmReady) return;
    form._bmReady = true;
    var frame = form.querySelector('.bm-preview'), status = form.querySelector('.bm-status'), timer, seq = 0;
    var refresh = function () {
        if (form.dataset.previewOff === '1') return;
        var my = ++seq, fd = new FormData(form);
        fd.append('kind', form.dataset.kind);
        status.textContent = 'Updating…';
        fetch(form.dataset.preview, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
            .then(function (html) { if (my === seq) { frame.srcdoc = html; status.textContent = ''; } })
            .catch(function () { if (my === seq) status.textContent = 'Preview unavailable'; });
    };
    form.querySelectorAll('[data-bm-preview]').forEach(function (el) {
        el.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(refresh, 400); });
    });
    form.closest('.modal').addEventListener('shown.bs.modal', refresh);
    form.addEventListener('submit', function () {
        var b = form.querySelector('[type=submit]'); b.disabled = true;
        b.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>' + (b.dataset.busy || 'Sending…');
    });
};

/** Load a booking's composer modal from the server (row menus on list pages) and open it. */
window.bmOpenComposer = function (url, trigger) {
    if (trigger) trigger.classList.add('disabled');
    fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) {
            if (r.ok) return r.text();
            // a refusal (422) carries the reason, e.g. "The company has no email address"
            return r.json().catch(function () { return {}; }).then(function (j) { var e = new Error(r.status); e.reason = r.status === 422 ? j.message : ''; throw e; });
        })
        .then(function (html) {
            var holder = document.getElementById('bmComposerHolder');
            if (!holder) { holder = document.createElement('div'); holder.id = 'bmComposerHolder'; document.body.appendChild(holder); }
            var old = holder.querySelector('.modal');
            if (old) { var inst = bootstrap.Modal.getInstance(old); if (inst) inst.dispose(); }
            holder.innerHTML = html;
            var modal = holder.querySelector('.modal');
            window.bmInitComposer(modal.querySelector('.bm-form'));
            bootstrap.Modal.getOrCreateInstance(modal).show();
        })
        .catch(function (e) { appAlert((e && e.reason) || 'Could not open the email composer. Please try again.'); })
        .finally(function () { if (trigger) trigger.classList.remove('disabled'); });
};
</script>
@endonce
