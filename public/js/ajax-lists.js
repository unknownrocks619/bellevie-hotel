/*
 * List filters that update in place. Add data-ajax-list to a list page's GET filter form: searching, filtering,
 * and links back to the same page (tabs, chips, sort, pager, Clear) then redraw the page without reloading it.
 *
 * The page is fetched as usual and .main-content is patched: what is unchanged stays the same element, so the search box
 * keeps the cursor. New rows are new elements, so page scripts must listen on the document, not on each row (or re-run
 * on the "lists:updated" event). A link that needs a whole page load (another view with its own scripts): data-full-load.
 */
(function () {
    'use strict';

    var main = document.querySelector('.main-content');
    if (!main || !main.querySelector('form[data-ajax-list]')) { return; }

    var timer = null, inflight = null;

    /* ---------- patching ---------- */

    function ignored(n) {
        return n.nodeType === 1 && (n.nodeName === 'SCRIPT' || n.nodeName === 'STYLE' || n.classList.contains('select2-container'));
    }
    function key(n) {
        if (n.nodeType !== 1) { return '#' + n.nodeType; }
        var cls = (n.getAttribute('class') || '').split(/\s+/).filter(function (c) { return c && c !== 'select2-hidden-accessible' && c !== 'flatpickr-input'; })[0] || '';
        return [n.nodeName, n.id, n.getAttribute('name') || '', cls].join('|');
    }
    function attributes(from, to) {
        Array.prototype.slice.call(from.attributes).forEach(function (a) { if (!to.hasAttribute(a.name)) { from.removeAttribute(a.name); } });
        Array.prototype.forEach.call(to.attributes, function (a) { if (from.getAttribute(a.name) !== a.value) { from.setAttribute(a.name, a.value); } });
    }
    function element(from, to, keep) {
        // A Select2 box draws itself: only carry the chosen value over.
        if (from.classList.contains('select2-hidden-accessible')) {
            var values = Array.prototype.filter.call(to.options, function (o) { return o.hasAttribute('selected'); }).map(function (o) { return o.value; });
            values.forEach(function (v) {
                if (!Array.prototype.some.call(from.options, function (o) { return o.value === v; })) {
                    var o = Array.prototype.filter.call(to.options, function (x) { return x.value === v; })[0];
                    from.appendChild(document.importNode(o, true));
                }
            });
            Array.prototype.forEach.call(from.options, function (o) { o.selected = values.indexOf(o.value) > -1; });
            window.jQuery(from).trigger('change.select2');
            return;
        }
        attributes(from, to);
        if (from.nodeName === 'INPUT' || from.nodeName === 'TEXTAREA') {
            if (!(keep && from === document.activeElement) && from.type !== 'file') {
                from.value = from.nodeName === 'TEXTAREA' ? to.value : (to.getAttribute('value') || ((from.type === 'checkbox' || from.type === 'radio') ? 'on' : ''));
                from.checked = to.hasAttribute('checked');
            }
            if (from.nodeName === 'INPUT') { return; }
        }
        children(from, to, keep);
        if (from.nodeName === 'SELECT') {
            var chosen = Array.prototype.filter.call(from.options, function (o) { return o.hasAttribute('selected'); })[0];
            from.value = chosen ? chosen.value : (from.options[0] ? from.options[0].value : '');
        }
    }
    function children(from, to, keep) {
        var cursor = from.firstChild;
        function skip() { while (cursor && ignored(cursor)) { cursor = cursor.nextSibling; } }
        Array.prototype.slice.call(to.childNodes).forEach(function (next) {
            if (ignored(next)) { return; }
            skip();
            var match = cursor;
            while (match && (ignored(match) || key(match) !== key(next))) { match = match.nextSibling; }
            if (!match) {
                from.insertBefore(document.importNode(next, true), cursor);
                return;
            }
            while (cursor !== match) {
                var gone = cursor;
                cursor = cursor.nextSibling;
                if (!ignored(gone)) { from.removeChild(gone); }
            }
            if (match.nodeType === 1) { element(match, next, keep); }
            else if (match.nodeValue !== next.nodeValue) { match.nodeValue = next.nodeValue; }
            cursor = match.nextSibling;
        });
        skip();
        while (cursor) {
            var rest = cursor;
            cursor = cursor.nextSibling;
            if (!ignored(rest)) { from.removeChild(rest); }
        }
    }

    /* ---------- loading ---------- */

    // keep = the person is typing: leave the focused box as it is.
    function load(url, keep) {
        clearTimeout(timer);
        if (inflight) { inflight.abort(); }
        var mine = inflight = new AbortController();
        main.style.cursor = 'progress';
        main.setAttribute('aria-busy', 'true');
        fetch(url, { credentials: 'same-origin', signal: mine.signal, headers: { 'Accept': 'text/html' } })
            .then(function (r) {
                if (!r.ok) { throw new Error(r.status); }
                return r.text().then(function (html) { return { html: html, url: r.url || url }; });
            })
            .then(function (res) {
                var next = new DOMParser().parseFromString(res.html, 'text/html').querySelector('.main-content');
                if (!next || !next.querySelector('form[data-ajax-list]')) { throw new Error('another page'); }
                children(main, next, keep);
                main.style.cursor = '';
                main.removeAttribute('aria-busy');
                inflight = null;
                history.replaceState(history.state, '', res.url);
                ready();
                document.dispatchEvent(new CustomEvent('lists:updated'));
            })
            .catch(function (e) { if (e.name !== 'AbortError') { window.location = url; } });
    }

    function urlOf(form, submitter) {
        var url = new URL(form.getAttribute('action') || window.location.pathname, window.location.href);
        var data = new FormData(form);
        if (submitter && submitter.name) { data.append(submitter.name, submitter.value); }
        url.search = new URLSearchParams(data).toString();
        return url.href;
    }

    // Selects written as onchange="this.form.submit()" go through the submit event too.
    function ready() {
        main.querySelectorAll('form[data-ajax-list]').forEach(function (form) {
            form.submit = function () { form.requestSubmit(); };
        });
    }
    ready();

    document.addEventListener('submit', function (e) {
        var form = e.target.closest('form[data-ajax-list]');
        if (!form || e.defaultPrevented) { return; }
        e.preventDefault();
        load(urlOf(form, e.submitter), form.contains(document.activeElement) && /^(search|text)$/.test(document.activeElement.type));
    });

    document.addEventListener('input', function (e) {
        var box = e.target, form = box.closest && box.closest('form[data-ajax-list]');
        if (!form || !/^(search|text)$/.test(box.type) || box.classList.contains('select2-search__field') || box.classList.contains('flatpickr-input')) { return; }
        clearTimeout(timer);
        timer = setTimeout(function () { load(urlOf(form), true); }, 350);
    });

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
        var a = e.target.closest('a[href]');
        if (!a || !main.contains(a) || a.target || a.hasAttribute('download') || a.hasAttribute('data-bs-toggle') || a.closest('[data-full-load], .ph-nav')) { return; }
        if (a.getAttribute('href').charAt(0) === '#') { return; }
        var url = new URL(a.href, window.location.href);
        if (url.origin !== window.location.origin || url.pathname !== window.location.pathname) { return; }
        e.preventDefault();
        load(url.href, false);
    });
})();
