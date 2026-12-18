<script>
(function () {
    const page = document.getElementById('leadPage');
    const LEAD = page.dataset.lead;
    const tabFor = h => document.querySelector(`.ld-tabs [data-bs-target="#tab-${h}"]`);
    let current = ((document.querySelector('.ld-tabs .active') || {}).dataset || {}).bsTarget;
    current = (current || '#tab-overview').replace('#tab-', '');

    // ── Lazy tabs: Activity, Stays and Website journey load the first time they are opened ──
    function load(pane) {
        const box = pane && pane.querySelector('[data-lazy-url]');
        if (!box || box.dataset.state === 'loading' || box.dataset.state === 'done') return Promise.resolve();
        box.dataset.state = 'loading';
        return fetch(box.dataset.lazyUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(r => { if (!r.ok) throw new Error(r.status); return r.text(); })
            .then(html => { box.innerHTML = html; box.dataset.state = 'done'; initLoaded(box); })
            .catch(() => {
                box.dataset.state = '';
                box.innerHTML = '<div class="ld-lazy"><div class="mb-2">Could not load this section.</div><button type="button" class="lx-btn sm" data-retry><i class="bi bi-arrow-clockwise"></i>Try again</button></div>';
                box.querySelector('[data-retry]').addEventListener('click', () => { box.innerHTML = '<div class="ld-lazy"><span class="spinner-border"></span></div>'; load(pane); });
            });
    }

    // Scroll to (and flash) an element inside a tab, e.g. #activity-12 right after an email was sent.
    function jump(anchor) {
        const el = document.getElementById(anchor);
        if (!el) return;
        const tl = el.closest('.ld-tl'); if (tl) tl.classList.remove('collapsed');
        el.classList.add('flash');
        setTimeout(() => el.scrollIntoView({ block: 'center' }), 220);
        setTimeout(() => el.classList.remove('flash'), 2800);
    }

    // Open a tab (loading it when it is a lazy one). Resolves once its content is there.
    function go(tab, anchor) {
        const btn = tabFor(tab);
        if (!btn) return Promise.resolve();
        if (!btn.classList.contains('active')) bootstrap.Tab.getOrCreateInstance(btn).show();
        current = tab;
        return load(document.querySelector(btn.dataset.bsTarget)).then(() => { if (anchor) jump(anchor); });
    }

    // #quote, #documents, #stays, #journey, #activity, #activity-12, or any element id inside a tab (#lead-invoice, #ov-contact…)
    function resolve(h) {
        h = (h || '').replace(/^#/, '');
        if (!h) return null;
        if (tabFor(h)) return { tab: h };
        if (/^activity-\d+$/.test(h)) return { tab: 'activity', anchor: h };
        const el = document.getElementById(h), pane = el && el.closest('.tab-pane');
        return pane ? { tab: pane.id.replace('tab-', ''), anchor: h } : null;
    }

    document.querySelectorAll('.ld-tabs [data-bs-toggle="tab"]').forEach(b => b.addEventListener('shown.bs.tab', () => {
        current = b.dataset.bsTarget.replace('#tab-', '');
        history.replaceState(null, '', '#' + current);
        load(document.querySelector(b.dataset.bsTarget));
    }));
    window.addEventListener('hashchange', () => { const r = resolve(location.hash); if (r) go(r.tab, r.anchor); });

    // A form on this page sent us away and back: return to the same tab (a hash in the address wins; stage changes follow the stage rule).
    document.addEventListener('submit', e => {
        const f = e.target;
        if (/\/status$/.test(f.getAttribute('action') || '')) return;
        try { sessionStorage.setItem('ldTab-' + LEAD, JSON.stringify({ tab: current, t: Date.now() })); } catch (err) {}
    }, true);

    // ── Delegated buttons (work for the lazy tabs too) ──
    document.addEventListener('click', e => {
        let t;
        if ((t = e.target.closest('[data-open-tab]'))) {
            if (tabFor(t.dataset.openTab)) { e.preventDefault(); go(t.dataset.openTab); document.querySelector('.ld-tabs').scrollIntoView({ behavior: 'smooth', block: 'start' }); }
            return;
        }
        if ((t = e.target.closest('[data-new-proforma]'))) {
            go('quote').then(() => {
                const f = document.getElementById('qt-pf');
                if (f) { bootstrap.Collapse.getOrCreateInstance(f, { toggle: false }).show(); setTimeout(() => f.scrollIntoView({ behavior: 'smooth', block: 'center' }), 200); }
                else setTimeout(() => openCard(document.getElementById('qt-rates')), 160); // no lines yet: add them first
            });
            return;
        }
        if ((t = e.target.closest('[data-ov-open]'))) {
            e.preventDefault(); go('overview');
            setTimeout(() => openCard(document.getElementById('ov-' + t.dataset.ovOpen)), 260);
            return;
        }
        if ((t = e.target.closest('[data-log]'))) {
            e.preventDefault();
            go('overview').then(() => {
                const r = document.getElementById('act_' + t.dataset.log); if (r) r.checked = true;
                const body = document.getElementById('ldBody');
                if (body) { setTimeout(() => { body.scrollIntoView({ behavior: 'smooth', block: 'center' }); body.focus({ preventScroll: true }); }, 220); }
            });
            return;
        }
        if ((t = e.target.closest('[data-follow]'))) { const f = document.getElementById('nextFu'); if (f) f.value = t.dataset.follow; return; }
        if ((t = e.target.closest('#ldShowAll'))) { const tl = document.getElementById('ldTimeline'); if (tl) tl.classList.remove('collapsed'); t.remove(); return; }
        if ((t = e.target.closest('[data-email-compose]'))) {
            if (window.ldEmail) { e.preventDefault(); ldEmail.open({ replyTo: t.dataset.replyTo, subject: t.dataset.subject }); }
            return;
        }
        if ((t = e.target.closest('[data-email-doc]'))) {
            if (window.ldEmail) { e.preventDefault(); ldEmail.doc(t.dataset.emailDoc, t.dataset.emailBack); }   // data-email-back="proposal": sending returns to the Proposal tab
            return;
        }
        if ((t = e.target.closest('[data-email-view]'))) {
            const viewEl = document.getElementById('emailViewModal'); if (!viewEl) return;
            document.getElementById('emailViewFrame').src = t.dataset.emailView;
            document.getElementById('emailViewOpen').href = t.dataset.emailView;
            document.getElementById('emailViewTitle').textContent = t.dataset.emailTitle;
            bootstrap.Modal.getOrCreateInstance(viewEl).show();
        }
    });

    // Wiring for content that arrives with a lazy tab.
    function initLoaded(root) {
        // Activity composer: attach photos / PDFs (kept private). Text is only required when no file is attached.
        const form = root.querySelector('#ldComposer');
        if (!form) return;
        const input = document.getElementById('ldFileInput'), btn = document.getElementById('ldAttach'), list = document.getElementById('ldFiles'), body = document.getElementById('ldBody');
        if (!input || !btn) return;
        const MAX = parseInt(form.dataset.maxFiles, 10) || 10, MAX_MB = parseInt(form.dataset.maxMb, 10) || 10, MAX_BYTES = MAX_MB * 1048576;
        let files = [];
        const size = b => b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
        const sync = () => {
            const dt = new DataTransfer(); files.forEach(f => dt.items.add(f)); input.files = dt.files;
            list.hidden = !files.length; list.innerHTML = '';
            files.forEach((f, i) => {
                const chip = document.createElement('span'); chip.className = 'f';
                const icon = document.createElement('i'); icon.className = 'bi ' + (f.type === 'application/pdf' ? 'bi-file-earmark-pdf' : 'bi-file-earmark-image');
                const name = document.createElement('span'); name.textContent = f.name; name.title = f.name;
                const sz = document.createElement('small'); sz.className = 'text-muted'; sz.textContent = size(f.size);
                const x = document.createElement('button'); x.type = 'button'; x.setAttribute('aria-label', 'Remove ' + f.name); x.innerHTML = '&times;';
                x.addEventListener('click', () => { files.splice(i, 1); sync(); });
                chip.append(icon, name, sz, x); list.append(chip);
            });
            if (body) body.required = !files.length;
            btn.innerHTML = '<i class="bi bi-paperclip"></i>' + (files.length ? 'Attach more (' + files.length + ')' : 'Attach files');
        };
        btn.addEventListener('click', () => input.click());
        input.addEventListener('change', () => {
            const picked = Array.from(input.files); let note = '';
            for (const f of picked) {
                if (f.size > MAX_BYTES) { note = '“' + f.name + '” is over ' + MAX_MB + ' MB and was skipped.'; continue; }
                if (files.length >= MAX) { note = 'Up to ' + MAX + ' files at a time.'; break; }
                files.push(f);
            }
            sync();
            if (note && window.appAlert) appAlert(note);
        });
    }

    initLoaded(document);   // the composer is part of the Overview page now

    // ── Edit in place (overview cards) ─────────────────────────────
    const clearErrors = form => {
        form.querySelectorAll('.is-invalid').forEach(i => i.classList.remove('is-invalid'));
        form.querySelectorAll('.ov-err').forEach(e => e.remove());
        const st = form.querySelector('.ov-status'); if (st) { st.textContent = ''; st.style.color = ''; }
    };
    const closeCard = card => {
        const form = card.querySelector('.ov-form');
        if (form) {
            form.reset();
            clearErrors(form);
            if (form.dataset.items !== undefined && form._original !== undefined) { form.querySelector('[data-items-body]').innerHTML = form._original; initItems(form); }
            form.querySelectorAll('[data-ov-toggle]').forEach(syncToggle);
        }
        card.classList.remove('editing');
    };
    const openCard = (card, field) => {
        if (!card || !card.querySelector('.ov-form')) return;
        document.querySelectorAll('.ov-card.editing').forEach(c => { if (c !== card) closeCard(c); });
        card.classList.add('editing');
        const form = card.querySelector('.ov-form');
        if (form.dataset.items !== undefined && !form.querySelector('[data-item-row]')) form.querySelector('[data-add-item]')?.click();
        const input = (field && form.querySelector(`input:not([type=hidden])[name="${field}"], select[name="${field}"], textarea[name="${field}"]`)) || form.querySelector('input:not([type=hidden]):not([type=checkbox]), select, textarea');
        const r = card.getBoundingClientRect();
        if (r.top < 70 || r.top > innerHeight - 120) card.scrollIntoView({ behavior: 'smooth', block: 'start' });
        if (input) setTimeout(() => input.focus({ preventScroll: true }), 30);
    };
    const syncToggle = cb => { const t = document.querySelector(cb.dataset.ovToggle); if (t) t.hidden = !cb.checked; };

    document.querySelectorAll('[data-ov-edit]').forEach(b => b.addEventListener('click', e => { e.preventDefault(); openCard(b.closest('.ov-card')); }));
    document.querySelectorAll('[data-ov-field]').forEach(row => row.addEventListener('click', e => {
        if (e.target.closest('a, button')) return;
        openCard(row.closest('.ov-card'), row.dataset.ovField);
    }));
    document.querySelectorAll('[data-ov-cancel]').forEach(b => b.addEventListener('click', () => closeCard(b.closest('.ov-card'))));
    document.querySelectorAll('[data-ov-toggle]').forEach(cb => cb.addEventListener('change', () => syncToggle(cb)));
    document.querySelectorAll('[data-ov-set]').forEach(b => b.addEventListener('click', () => {
        const i = b.closest('form').querySelector(`[name="${b.dataset.ovSet}"]`); if (i) i.value = b.dataset.value;
    }));

    document.querySelectorAll('.ov-form').forEach(form => {
        form.addEventListener('keydown', e => { if (e.key === 'Escape') { e.preventDefault(); closeCard(form.closest('.ov-card')); } });
        form.addEventListener('submit', async e => {
            e.preventDefault();
            clearErrors(form);
            const btn = form.querySelector('[type=submit]'); const st = form.querySelector('.ov-status');
            btn.disabled = true; st.textContent = 'Saving…';
            try {
                const res = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (res.ok) {
                    const pane = form.closest('.tab-pane');
                    const tab = pane ? pane.id.replace('tab-', '') : 'overview';
                    sessionStorage.setItem('ldReturn', JSON.stringify({ y: scrollY, card: form.closest('.ov-card').id, tab }));
                    location.hash = tab;
                    location.reload();
                    return;
                }
                const data = await res.json().catch(() => ({}));
                const other = [];
                Object.entries(data.errors || {}).forEach(([key, msgs]) => {
                    const name = key.replace(/\.(\w+)/g, '[$1]');
                    const input = form.querySelector(`[name="${name}"]`);
                    if (input && input.type !== 'hidden') {
                        input.classList.add('is-invalid');
                        const d = document.createElement('div'); d.className = 'invalid-feedback d-block ov-err'; d.textContent = msgs[0];
                        (input.closest('.d-flex') && input.closest('td') ? input.closest('td') : input.parentElement).appendChild(d);
                    } else other.push(msgs[0]);
                });
                st.textContent = other.length ? other.join(' ') : (data.errors ? 'Please fix the highlighted fields.' : (data.message || 'Could not save.'));
                st.style.color = '#DC2626';
                form.querySelector('.is-invalid')?.focus();
            } catch (err) {
                st.textContent = 'Could not save. Check your connection and try again.'; st.style.color = '#DC2626';
            }
            btn.disabled = false;
        });
    });

    // Come back to the same place after an in-place save.
    try {
        const back = JSON.parse(sessionStorage.getItem('ldReturn') || 'null');
        sessionStorage.removeItem('ldReturn');
        if (back) {
            go(back.tab || 'overview');
            requestAnimationFrame(() => scrollTo(0, back.y));
            const card = document.getElementById(back.card || ('ov-' + back.section));
            if (card) { card.classList.add('flash'); setTimeout(() => card.classList.remove('flash'), 2500); }
        }
    } catch (e) {}

    // ── Rates editor ────────────────────────────────────────────────
    const nightsBetween = (a, b) => a && b ? Math.round((new Date(b) - new Date(a)) / 86400000) : null;
    const stayNights = form => nightsBetween(form.querySelector('[name="check_in"]').value, form.querySelector('[name="check_out"]').value);
    const nightsText = n => n > 0 ? n + (n === 1 ? ' night' : ' nights') : (n !== null ? 'Check-out must be after check-in.' : '');
    const stayRow = r => r.nextElementSibling; // the line's own-dates row
    const hasOwnDates = r => !!(stayRow(r).querySelector('[data-line-in]').value || stayRow(r).querySelector('[data-line-out]').value);
    function initItems(form) {
        const body = form.querySelector('[data-items-body]');
        const cur = form.dataset.currency || '';
        const fmt = v => cur + ' ' + v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const recalc = () => {
            let total = 0;
            body.querySelectorAll('[data-item-row]').forEach(r => {
                // A room with its own dates takes its nights from them.
                const box = stayRow(r);
                const own = nightsBetween(box.querySelector('[data-line-in]').value, box.querySelector('[data-line-out]').value);
                const dur = r.querySelector('[name$="[duration]"]');
                dur.readOnly = own > 0;
                if (own > 0) dur.value = own;
                box.querySelector('[data-line-note]').textContent = own === null && hasOwnDates(r) ? 'Add both dates.' : nightsText(own);
                const [q, d, p] = [...r.querySelectorAll('[data-item-calc]')].map(i => parseFloat(i.value) || 0);
                total += q * d * p;
                r.querySelector('[data-item-amount]').textContent = fmt(q * d * p);
            });
            form.querySelector('[data-items-total]').textContent = fmt(total);
            const stay = form.querySelector('[data-stay]');
            stay.hidden = ![...body.querySelectorAll('[data-item-cat]')].some(c => c.value === 'room');
            const n = stayNights(form);
            stay.querySelector('[data-stay-nights]').textContent = n > 0 ? nightsText(n) + '.' : nightsText(n);
        };
        const wire = r => {
            const cat = r.querySelector('[data-item-cat]'), room = r.querySelector('[data-item-room]');
            const rid = r.querySelector('[data-item-room-id]'), tid = r.querySelector('[data-item-type-id]');
            const desc = r.querySelector('[name$="[description]"]'), price = r.querySelector('[name$="[unit_price]"]');
            const box = stayRow(r), openBtn = box.querySelector('[data-stay-open]'), fields = box.querySelector('[data-stay-fields]');
            const lineIn = box.querySelector('[data-line-in]'), lineOut = box.querySelector('[data-line-out]');
            const ownDates = on => {
                fields.hidden = !on; openBtn.hidden = on;
                lineIn.value = on ? form.querySelector('[name="check_in"]').value : '';
                lineOut.value = on ? form.querySelector('[name="check_out"]').value : '';
            };
            openBtn.addEventListener('click', () => { ownDates(true); recalc(); lineIn.focus(); });
            box.querySelector('[data-stay-clear]').addEventListener('click', () => {
                ownDates(false);
                if (stayNights(form) > 0) r.querySelector('[name$="[duration]"]').value = stayNights(form);
                recalc();
            });
            [lineIn, lineOut].forEach(i => i.addEventListener('input', recalc));
            cat.addEventListener('change', () => {
                const isRoom = cat.value === 'room';
                box.hidden = !isRoom;
                if (!isRoom) ownDates(false);
                room.style.display = isRoom ? '' : 'none';
                if (!isRoom) { room.value = ''; rid.value = ''; tid.value = ''; }
                recalc();
            });
            room.addEventListener('change', () => {
                const o = room.selectedOptions[0];
                rid.value = room.value; tid.value = o?.dataset.type || '';
                if (room.value) { desc.value = o.dataset.name; if (!price.value || price.dataset.fromRoom) { price.value = o.dataset.rate; price.dataset.fromRoom = 1; } }
                recalc();
            });
            price.addEventListener('input', () => delete price.dataset.fromRoom);
            r.querySelectorAll('[data-item-calc]').forEach(i => i.addEventListener('input', recalc));
            r.querySelector('[data-item-remove]').addEventListener('click', () => { box.remove(); r.remove(); recalc(); });
        };
        body.querySelectorAll('[data-item-row]').forEach(wire);
        form._wire = wire; form._recalc = recalc;
        recalc();
    }
    document.querySelectorAll('.ov-form[data-items]').forEach(form => {
        form._original = form.querySelector('[data-items-body]').innerHTML;
        initItems(form);
        // Picking both dates sets the nights of every room line (still editable afterwards).
        form.querySelectorAll('[data-stay-date]').forEach(i => i.addEventListener('change', () => {
            const nights = stayNights(form);
            if (nights > 0) form.querySelectorAll('[data-item-row]').forEach(r => {
                if (r.querySelector('[data-item-cat]').value === 'room' && !hasOwnDates(r)) r.querySelector('[name$="[duration]"]').value = nights;
            });
            form._recalc();
        }));
        let n = 1000;
        const tpl = form.querySelector('[data-item-template]');
        form.querySelectorAll('[data-add-item]').forEach(b => b.addEventListener('click', () => {
            const holder = document.createElement('tbody');
            holder.innerHTML = tpl.innerHTML.replaceAll('__I__', n++);
            const row = holder.firstElementChild;
            form.querySelector('[data-items-body]').append(...holder.children);
            const cat = row.querySelector('[data-item-cat]'); cat.value = b.dataset.addItem;
            if (b.dataset.addItem === 'room' && stayNights(form) > 0) row.querySelector('[name$="[duration]"]').value = stayNights(form);
            form._wire(row); cat.dispatchEvent(new Event('change')); form._recalc();
            (b.dataset.addItem === 'room' ? row.querySelector('[data-item-room]') : row.querySelector('[name$="[description]"]')).focus();
        }));
    });

    // ── Email composer ──────────────────────────────────────────────
    const emEl = document.getElementById('emailModal');
    if (emEl) {
        const emModal = new bootstrap.Modal(emEl);
        const form = document.getElementById('emailForm');
        const subject = document.getElementById('emSubject'), body = document.getElementById('emBody');
        const replyTo = document.getElementById('emReplyTo'), quoteWrap = document.getElementById('emQuoteWrap');
        const frame = document.getElementById('emPreview'), state = document.getElementById('emPreviewState');
        const templates = JSON.parse(document.getElementById('emTemplates').textContent || '[]');
        const docs = JSON.parse(document.getElementById('emDocs')?.textContent || '{}');
        const attach = document.getElementById('emAttach'), attachView = document.getElementById('emAttachView');
        const syncAttach = () => { const d = attach && docs[attach.value]; if (attachView) { attachView.hidden = !d; if (d) attachView.href = d.print; } };
        if (attach) attach.addEventListener('change', syncAttach);
        let timer = null, seq = 0;

        const preview = async () => {
            const my = ++seq; state.textContent = 'Updating…';
            const fd = new FormData(form); fd.delete('_method');
            try {
                const res = await fetch(form.dataset.preview, { method: 'POST', body: fd, headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' } });
                if (my !== seq) return;
                if (res.ok) { frame.srcdoc = await res.text(); state.textContent = ''; } else state.textContent = 'Preview unavailable';
            } catch (e) { state.textContent = 'Preview unavailable'; }
        };
        const queuePreview = () => { clearTimeout(timer); timer = setTimeout(preview, 450); };
        form.querySelectorAll('[data-em-preview]').forEach(i => i.addEventListener(i.tagName === 'SELECT' || i.type === 'checkbox' ? 'change' : 'input', queuePreview));
        form.querySelectorAll('[name="_em_fu"]').forEach(r => r.addEventListener('change', () => { document.getElementById('emFollow').value = r.value; }));

        const tplSel = document.getElementById('emTpl');
        if (tplSel) tplSel.addEventListener('change', async () => {
            const t = templates.find(x => String(x.id) === tplSel.value);
            if (!t) return;
            if (body.value.trim() && body.dataset.dirty && !(await appConfirm('Replace your message with this template?'))) { tplSel.value = ''; return; }
            if (!replyTo.value || !subject.value) subject.value = t.subject;
            body.value = t.body; body.dataset.dirty = '';
            if (attach && t.attach) { attach.value = t.attach; syncAttach(); }   // "Send proforma" brings the latest proforma along
            queuePreview(); body.focus(); body.setSelectionRange(0, 0);
        });
        body.addEventListener('input', () => { body.dataset.dirty = 1; });

        const openComposer = (opts = {}) => {
            if (!opts.keep) {
                replyTo.value = opts.replyTo || '';
                subject.value = opts.subject || form.dataset.defaultSubject;
                if (!body.dataset.dirty) body.value = '';
                if (tplSel) tplSel.value = '';
            }
            quoteWrap.hidden = !replyTo.value;
            emModal.show();
            preview();
        };
        // Open with a proforma / invoice attached and its standard text (after generating it, or from its "Send by email" button).
        const openForDoc = (ref, back) => {
            const d = docs[ref];
            const backEl = document.getElementById('emBack'); if (backEl) backEl.value = back || '';
            if (!d) { openComposer(); return; }
            openComposer();
            subject.value = d.subject; body.value = d.body; body.dataset.dirty = '';
            if (attach) { attach.value = ref; syncAttach(); }
            if (tplSel) tplSel.value = '';
            preview();
        };
        window.ldEmail = { open: openComposer, doc: openForDoc };   // used by the delegated click handler (buttons also arrive with the lazy Activity tab)
        if (emEl.dataset.openDoc) openForDoc(emEl.dataset.openDoc);
        emEl.addEventListener('shown.bs.modal', () => { body.focus(); });
        emEl.addEventListener('hidden.bs.modal', () => { const b = document.getElementById('emBack'); if (b) b.value = ''; });
        form.addEventListener('submit', () => { const s = document.getElementById('emSend'); s.disabled = true; s.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Sending…'; });
        if (emEl.dataset.reopen === '1') { body.dataset.dirty = 1; syncAttach(); openComposer({ keep: true }); }
    }

    // ── Sent email viewer: opened by [data-email-view] buttons (delegated above) ──


    // ── Proforma form: a rate type with a percentage sets the discount itself (worked out from the lines when the proforma is created) ──
    function syncRate(sel) {
        const d = document.getElementById(sel.dataset.pfRate);
        if (!d) return;
        const pct = parseFloat((sel.selectedOptions[0] || {}).dataset?.pct || 0);
        if (pct > 0) { d.value = ''; d.disabled = true; d.placeholder = (+pct.toFixed(2)) + '% of the lines'; }
        else { d.disabled = false; d.placeholder = '0'; if (d.value === '') d.value = '0'; }
    }
    document.addEventListener('change', e => { const s = e.target.closest('[data-pf-rate]'); if (s) syncRate(s); });
    document.querySelectorAll('[data-pf-rate]').forEach(syncRate);

    // ── Start on the right tab: the address hash, else the tab a form sent us back from, else the default ──
    let backTab = null;
    try { const raw = JSON.parse(sessionStorage.getItem('ldTab-' + LEAD) || 'null'); sessionStorage.removeItem('ldTab-' + LEAD); if (raw && Date.now() - raw.t < 20000) backTab = raw.tab; } catch (err) {}
    const start = resolve(location.hash);
    if (start) go(start.tab, start.anchor);
    else if (backTab && tabFor(backTab)) go(backTab);
})();
</script>
