/*
 * Documents: shared PDF rendering (pdf.js), PDF clean-up before upload (pdf-lib) and the signature box editor.
 * Used by the admin document page; dxRenderPdf is also used by the public signing page.
 * Needs pdf.js 3.11.174 (window.pdfjsLib); the upload needs pdf-lib 1.17.1 (window.PDFLib).
 */
(function () {
    'use strict';

    var WORKER = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

    function clamp(v, lo, hi) { return Math.max(lo, Math.min(hi, v)); }

    /** Render every page of the PDF at `url` into `container`. Resolves to [{n, wrap, overlay, w, h}]. */
    async function dxRenderPdf(container, url, opts) {
        opts = opts || {};
        if (!window.pdfjsLib) throw new Error('pdf.js is not loaded');
        if (!window.pdfjsLib.GlobalWorkerOptions.workerSrc) window.pdfjsLib.GlobalWorkerOptions.workerSrc = WORKER;

        container.innerHTML = '<div class="text-muted small p-3 text-center">Loading the document…</div>';
        var pdf = await window.pdfjsLib.getDocument({ url: url, withCredentials: true }).promise;
        container.innerHTML = '';
        var avail = Math.max(280, (container.clientWidth || 800) - 16);
        var width = Math.min(avail, opts.maxWidth || 900);
        var ratio = window.devicePixelRatio || 1;
        var pages = [];
        for (var n = 1; n <= pdf.numPages; n++) {
            var page = await pdf.getPage(n);
            var base = page.getViewport({ scale: 1 });
            var vp = page.getViewport({ scale: width / base.width });

            var label = document.createElement('div');
            label.className = 'dx-page-no';
            label.textContent = 'Page ' + n + ' of ' + pdf.numPages;
            var wrap = document.createElement('div');
            wrap.className = 'dx-page';
            wrap.dataset.page = n;
            wrap.style.width = vp.width + 'px';
            wrap.style.height = vp.height + 'px';
            var canvas = document.createElement('canvas');
            canvas.width = Math.floor(vp.width * ratio);
            canvas.height = Math.floor(vp.height * ratio);
            canvas.style.width = vp.width + 'px';
            canvas.style.height = vp.height + 'px';
            var overlay = document.createElement('div');
            overlay.className = 'dx-overlay';
            wrap.appendChild(canvas);
            wrap.appendChild(overlay);
            container.appendChild(label);
            container.appendChild(wrap);
            await page.render({ canvasContext: canvas.getContext('2d'), viewport: vp, transform: ratio !== 1 ? [ratio, 0, 0, ratio, 0, 0] : null }).promise;
            pages.push({ n: n, wrap: wrap, overlay: overlay, w: vp.width, h: vp.height });
        }
        return pages;
    }

    /** Place an element over a box given as page fractions. */
    function dxPlace(el, f) {
        el.style.left = (f.x * 100) + '%';
        el.style.top = (f.y * 100) + '%';
        el.style.width = (f.w * 100) + '%';
        el.style.height = (f.h * 100) + '%';
    }

    /** Re-save a PDF without object streams so the server (FPDI) can read it. Throws on encrypted / broken files. */
    // pdf-lib comes from a CDN; if the first one is blocked or slow, try a second before giving up.
    function dxLoadPdfLib() {
        if (window.PDFLib) return Promise.resolve();
        return new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = 'https://cdn.jsdelivr.net/npm/pdf-lib@1.17.1/dist/pdf-lib.min.js';
            s.onload = resolve;
            s.onerror = function () { reject(new Error('pdf-lib could not be loaded')); };
            document.head.appendChild(s);
        });
    }

    async function dxNormalisePdf(file) {
        await dxLoadPdfLib();
        if (!window.PDFLib) throw new Error('pdf-lib is not loaded');
        var doc = await window.PDFLib.PDFDocument.load(await file.arrayBuffer());
        var out = await doc.save({ useObjectStreams: false });
        return new File([out], file.name, { type: 'application/pdf' });
    }

    function csrf() {
        var m = document.querySelector('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    }

    function initUpload(form) {
        var input = form.querySelector('input[type=file]');
        var err = form.querySelector('.dx-upload-error');
        var btn = form.querySelector('button[type=submit]');
        var label = btn.innerHTML;
        function fail(msg) { err.textContent = msg; btn.disabled = false; btn.innerHTML = label; }

        form.addEventListener('submit', async function (e) {
            e.preventDefault();
            err.textContent = '';
            var file = input.files[0];
            if (!file) return fail('Choose a PDF first.');
            if (file.size > 20 * 1024 * 1024) return fail('The PDF can be up to 20 MB.');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Preparing…';
            var clean;
            // Preparing the file (so the server can stamp it later) is a convenience: when the browser can't do it,
            // upload the original and let the server's own check decide, instead of stopping here.
            try { clean = await dxNormalisePdf(file); } catch (x) { console.warn('PDF preparation skipped:', x); clean = file; }
            if (clean.size > 20 * 1024 * 1024) return fail('After preparing it, the PDF is over 20 MB. Please make it smaller.');

            var fd = new FormData();
            fd.append('_token', csrf());
            fd.append('file', clean, file.name);
            fd.append('original_filename', file.name);
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Uploading…';
            try {
                var res = await fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (res.ok) return window.location.reload();
                var j = {};
                try { j = await res.json(); } catch (x) { /* not JSON */ }
                fail((j.errors && j.errors.file && j.errors.file[0]) || j.message || 'The upload failed. Please try again.');
            } catch (x) {
                fail('The upload failed. Check the connection and try again.');
            }
        });
    }

    function initBoxes(root) {
        var editable = root.dataset.editable === '1';
        var fields = JSON.parse(root.dataset.fields || '[]');
        var container = root.querySelector('.dx-pages');
        var count = root.querySelector('.dx-box-count');
        var saveBtn = root.querySelector('.dx-box-save');
        var addBtn = root.querySelector('.dx-box-add');
        var pages = [];
        var adding = false;
        var dirty = false;

        function setDirty(d) {
            dirty = d;
            if (saveBtn) saveBtn.disabled = !d;
        }
        function setCount() {
            if (count) count.textContent = fields.length === 1 ? '1 box' : fields.length + ' boxes';
        }
        function setAdding(on) {
            adding = on;
            pages.forEach(function (p) { p.overlay.classList.toggle('dx-adding', on); });
            if (addBtn) addBtn.classList.toggle('active', on);
        }

        function draw() {
            pages.forEach(function (p) { p.overlay.innerHTML = ''; });
            fields.forEach(function (f) {
                var p = pages[f.page - 1];
                if (p) p.overlay.appendChild(boxEl(f, p));
            });
            setCount();
        }

        function boxEl(f, p) {
            var el = document.createElement('div');
            el.className = 'dx-box' + (editable ? ' dx-editable' : '');
            el.innerHTML = '<span class="dx-box-label">Signature</span><small>Name, title, company and date print here</small>';
            dxPlace(el, f);
            if (!editable) return el;

            var del = document.createElement('button');
            del.type = 'button';
            del.className = 'dx-box-del';
            del.title = 'Remove this box';
            del.innerHTML = '&times;';
            del.addEventListener('click', function (e) {
                e.stopPropagation();
                fields.splice(fields.indexOf(f), 1);
                setDirty(true);
                draw();
            });
            var size = document.createElement('div');
            size.className = 'dx-box-size';
            el.appendChild(del);
            el.appendChild(size);

            el.addEventListener('pointerdown', function (e) {
                if (e.target === del) return;
                e.preventDefault();
                e.stopPropagation();
                var resizing = e.target === size;
                var sx = e.clientX, sy = e.clientY, start = { x: f.x, y: f.y, w: f.w, h: f.h };
                el.setPointerCapture(e.pointerId);
                function move(ev) {
                    var dx = (ev.clientX - sx) / p.w, dy = (ev.clientY - sy) / p.h;
                    if (resizing) {
                        f.w = clamp(start.w + dx, 0.05, 1 - f.x);
                        f.h = clamp(start.h + dy, 0.03, 1 - f.y);
                    } else {
                        f.x = clamp(start.x + dx, 0, 1 - f.w);
                        f.y = clamp(start.y + dy, 0, 1 - f.h);
                    }
                    dxPlace(el, f);
                }
                function up() {
                    el.removeEventListener('pointermove', move);
                    el.removeEventListener('pointerup', up);
                    el.removeEventListener('pointercancel', up);
                    if (f.x !== start.x || f.y !== start.y || f.w !== start.w || f.h !== start.h) setDirty(true);
                }
                el.addEventListener('pointermove', move);
                el.addEventListener('pointerup', up);
                el.addEventListener('pointercancel', up);
            });
            return el;
        }

        function bindPage(p) {
            p.overlay.addEventListener('click', function (e) {
                if (!adding || e.target !== p.overlay) return;
                var r = p.overlay.getBoundingClientRect();
                var w = 0.34, h = Math.min(0.14, 95 / p.h);
                var f = {
                    id: Math.random().toString(36).slice(2, 10), page: p.n, w: w, h: h,
                    x: clamp((e.clientX - r.left) / p.w - w / 2, 0, 1 - w),
                    y: clamp((e.clientY - r.top) / p.h - h / 2, 0, 1 - h),
                };
                fields.push(f);
                setAdding(false);
                setDirty(true);
                draw();
            });
        }

        dxRenderPdf(container, root.dataset.pdf).then(function (p) {
            pages = p;
            draw();
            if (editable) pages.forEach(bindPage);
        }).catch(function () {
            container.innerHTML = '<div class="text-danger small p-3 text-center">The PDF could not be shown. Reload the page to try again.</div>';
        });

        if (!editable) return;
        addBtn.addEventListener('click', function () { setAdding(!adding); });
        saveBtn.addEventListener('click', async function () {
            saveBtn.disabled = true;
            try {
                var res = await fetch(root.dataset.save, {
                    method: 'PUT', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ fields: fields }),
                });
                var j = await res.json().catch(function () { return {}; });
                if (!res.ok) {
                    var first = j.errors ? Object.values(j.errors)[0][0] : (j.message || 'The boxes could not be saved.');
                    saveBtn.disabled = false;
                    return window.appAlert ? window.appAlert(first, 'error') : window.alert(first);
                }
                fields = j.fields;
                setDirty(false);
                document.dispatchEvent(new CustomEvent('dx:boxes-saved', { detail: { count: fields.length } }));
                draw();
                if (window.appToast) window.appToast(j.message || 'Saved.');
            } catch (x) {
                saveBtn.disabled = false;
                if (window.appAlert) window.appAlert('The boxes could not be saved. Check the connection and try again.', 'error');
            }
        });
        window.addEventListener('beforeunload', function (e) {
            if (dirty) { e.preventDefault(); e.returnValue = ''; }
        });
    }

    window.dxRenderPdf = dxRenderPdf;
    window.dxPlace = dxPlace;

    // The "Send signing link" button follows the saved boxes without a reload.
    document.addEventListener('dx:boxes-saved', function (e) {
        var none = !e.detail.count;
        document.querySelectorAll('[data-dx-needs-boxes]').forEach(function (b) { b.disabled = none; });
        document.querySelectorAll('[data-dx-no-boxes]').forEach(function (n) { n.hidden = !none; });
    });

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('form.dx-upload').forEach(initUpload);
        document.querySelectorAll('.dx-boxes').forEach(initBoxes);
    });
})();
