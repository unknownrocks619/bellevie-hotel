{{-- Engineering pages: the inventory module's look (.iv) plus what only Engineering needs. Include once per page. --}}
@include('admin.inventory._assets')
@once
@push('page_styles')
<style>
    .eng .iv-card-h .iv-card-sub { display:block; margin-top:2px; }
    /* the searchable "Room or place" box is as tall as the other boxes of these forms */
    .eng .select2-container--default .select2-selection--single.iv-s2 { height:38px; }
    .eng .select2-container--default .iv-s2 .select2-selection__rendered { line-height:36px; }
    .eng .select2-container--default .iv-s2 .select2-selection__arrow { height:36px; }
    .eng .is-invalid + .select2-container .iv-s2 { border-color:#DC2626 !important; }
    .eng-two { display:grid; grid-template-columns:repeat(auto-fit, minmax(min(420px, 100%), 1fr)); gap:0 18px; align-items:start; }
    .eng-two > * { min-width:0; }
    .eng-two > .eng-wide { grid-column:1 / -1; }
    .eng-seg { display:inline-flex; background:#fff; border:1px solid var(--iv-line); border-radius:10px; padding:3px; }
    .eng-seg button { border:0; background:none; padding:.3rem .75rem; font-size:.8rem; font-weight:500; color:var(--iv-muted); border-radius:7px; }
    .eng-seg button.on { background:var(--iv-gold-soft); color:var(--iv-gold-ink); font-weight:600; }
    .eng tr[data-href] { cursor:pointer; }
    .eng-form { max-width:760px; }
    .eng-check { display:flex; gap:.55rem; align-items:flex-start; font-size:13px; }
    .eng-check input { margin-top:3px; }
    .eng-drop { border:1.5px dashed #CBD2DA; border-radius:12px; padding:1.1rem; text-align:center; font-weight:500; font-size:13px; cursor:pointer; }
    .eng-drop.over { border-color:var(--iv-gold); background:var(--iv-gold-soft); color:var(--iv-gold-ink); }
    .eng-thumbs { display:flex; flex-wrap:wrap; gap:.5rem; margin-top:.5rem; }
    .eng-thumbs:empty { display:none; }
    .eng-th { position:relative; width:82px; height:82px; border-radius:10px; overflow:hidden; border:1px solid #DDE2E8; background:#F1F5F9;
        display:flex; align-items:center; justify-content:center; text-align:center; font-size:.68rem; color:var(--iv-muted); overflow-wrap:anywhere; }
    .eng-th img { width:100%; height:100%; object-fit:cover; }
    .eng-th button { position:absolute; top:3px; right:3px; width:22px; height:22px; border:0; border-radius:50%; background:rgba(13,27,42,.75); color:#fff; line-height:1; padding:0; }
    .eng-pics { display:flex; flex-wrap:wrap; gap:.35rem; margin-top:.35rem; }
    .eng-pics figure { margin:0; text-align:center; }
    .eng-pics figcaption { font-size:.65rem; color:var(--iv-faint); }
    .eng-pics .eng-th { width:56px; height:46px; }
    /* in a table the photos stay side by side (four to a line) instead of squeezing the column to one */
    .eng td .eng-pics { flex-wrap:wrap; width:max-content; max-width:250px; }
    /* and the work list still fits a 1280 px screen: a narrower first column, a warning that may take two lines */
    .eng .iv-t td.eng-c-where { min-width:105px; }
    .eng td.eng-c-warn .iv-pill { white-space:normal; min-width:130px; }
    .eng-tl { list-style:none; margin:0; padding:0; }
    .eng-tl li { position:relative; border-left:2px solid #E5E7EB; padding:0 0 1rem 1rem; }
    .eng-tl li:last-child { padding-bottom:0; }
    .eng-tl li::before { content:''; position:absolute; left:-6px; top:4px; width:10px; height:10px; border-radius:50%; background:var(--iv-gold); }
    .eng-tl li.open::before { background:#DC2626; }
    .eng-tl li.cancelled::before { background:#CBD2DB; }
    .eng-tl small { display:block; color:var(--iv-muted); font-size:12px; }
    .eng-alert { background:#FEF2F2; border:1px solid #FECACA; color:#991B1B; border-radius:12px; padding:.8rem 1rem; font-size:.88rem; margin-bottom:18px; }
    .eng-alert.warn { background:#FFFBEB; border-color:#FDE68A; color:#92400E; }
    /* The work list on a phone or a narrow tablet: a row is a block, so Finish and Done are on the screen without
       scrolling sideways. The first line of a row is where it is and, on the right, since or until when. */
    @media (max-width: 991.98px) {
        .eng-stack .iv-card-h { flex-wrap:wrap; }
        .eng-stack table, .eng-stack tbody { display:block; }
        .eng-stack thead { display:none; }
        .eng-stack tr { display:grid; grid-template-columns:minmax(0, 1fr) auto; gap:4px 12px; padding:14px 16px; border-bottom:1px solid var(--iv-line-2); }
        .eng-stack tr[hidden] { display:none; }
        .eng-stack tr:last-child { border-bottom:0; }
        .eng-stack .iv-t tr > td { display:block; grid-column:1 / -1; min-width:0; padding:0; border:0; background:none; text-align:left !important; white-space:normal !important; }
        .eng-stack .iv-t tr > td.eng-c-where { grid-area:1 / 1; }
        .eng-stack .iv-t tr > td.eng-c-when { grid-area:1 / 2; }
        .eng-stack .iv-t tr > td.eng-c-by { color:var(--iv-muted); font-size:12px; }
        .eng-stack .iv-t tr > td.eng-c-act { display:flex; gap:8px; margin-top:6px; }
        .eng-stack .iv-t tr > td.eng-c-act > .iv-btn { height:38px; min-width:88px; }
        .eng-stack .iv-t tr > td.iv-empty { padding:44px 0 24px !important; text-align:center !important; }
    }
</style>
@endpush
@push('page_script')
<script>
/* Engineering: the work-list filter, clickable rows, the "Room or place" picker, the photo drop zone and the small form helpers.
   Everything listens on the document, so lists redrawn in place (ajax-lists.js) keep working. */
(function () {
    document.addEventListener('click', function (e) {
        var f = e.target.closest('[data-eng-filter] button');
        if (f) {
            f.parentNode.querySelectorAll('button').forEach(function (b) { b.classList.toggle('on', b === f); b.setAttribute('aria-pressed', b === f); });
            document.querySelectorAll('tr[data-kind]').forEach(function (r) { r.hidden = f.dataset.f !== 'all' && r.dataset.kind !== f.dataset.f; });
            return;
        }
        var cancel = e.target.closest('[data-eng-cancel]');
        if (cancel) {
            var modal = document.getElementById('engCancel');
            modal.querySelector('form').action = cancel.dataset.engCancel;
            bootstrap.Modal.getOrCreateInstance(modal).show();
            return;
        }
        var row = e.target.closest('tr[data-href]');
        if (row && !e.target.closest('a, button, input, select, label') && !window.getSelection().toString()) { window.location = row.dataset.href; }
    });

    // "Room or place" → "Somewhere else…" asks for the name
    function placeBox(select) {
        var box = select.form.querySelector('[data-eng-newplace]');
        if (box) { box.hidden = select.value !== 'new'; box.querySelector('input').required = select.value === 'new'; }
    }

    // Report a problem: the machines of the chosen room, and "cannot be sold" only for a room
    function reportFields(select, refill) {
        var form = select.form, block = form.querySelector('[data-eng-block]');
        if (block) { block.hidden = select.value.indexOf('room:') !== 0; }
        var machine = form.querySelector('select[data-eng-machines]');
        if (!machine || !refill) { return; }
        var wanted = select.value, had = machine.value;
        for (var i = machine.options.length - 1; i >= 0; i--) { if (machine.options[i].value !== '') { machine.remove(i); } }   // "Something not listed" stays
        if (!wanted) { return; }
        fetch(machine.dataset.engMachines + '?where=' + encodeURIComponent(wanted), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : []; })
            .then(function (list) {
                if (select.value !== wanted) { return; }
                list.forEach(function (m) { machine.add(new Option(m.label, m.id), machine.options[machine.length - 1]); });
                // a machine with no place stays chosen (they came from its page, or picked it) but is never picked for them
                if (list.some(function (m) { return m.anywhere && String(m.id) === had; })) { machine.value = had; return; }
                machine.selectedIndex = list.some(function (m) { return !m.anywhere; }) ? 0 : machine.length - 1;
            })
            .catch(function () {});
    }

    document.addEventListener('change', function (e) {
        if (e.target.matches('select[data-eng-where]')) { placeBox(e.target); reportFields(e.target, true); }
        if (e.target.matches('select[data-eng-part]')) { e.target.form.querySelector('[data-eng-partfields]').hidden = e.target.value !== 'other'; }
    });
    document.querySelectorAll('select[data-eng-where]').forEach(function (s) { placeBox(s); reportFields(s, false); });

    // "Room or place" is searchable. Select2 fires jQuery events only, so the choice is passed on as a normal change.
    var $ = window.jQuery;
    if ($ && $.fn && $.fn.select2) {
        var match = $.fn.select2.defaults.defaults.matcher;
        $('select[data-eng-where]').each(function () {
            var select = this, modal = $(select).closest('.modal-content');
            $(select).select2({
                width: '100%',
                selectionCssClass: 'iv-s2',
                dropdownCssClass: 'iv-s2-drop',
                dropdownParent: modal.length ? modal : $(document.body),   // inside a dialog the search box must be in it
                // "Somewhere else…" stays on the list whatever is typed
                matcher: function (params, data) { return data.id === 'new' ? data : match(params, data); }
            }).on('select2:select', function () { select.dispatchEvent(new Event('change', { bubbles: true })); });
        });
    }
    document.querySelectorAll('select[data-eng-part]').forEach(function (s) { s.form.querySelector('[data-eng-partfields]').hidden = s.value !== 'other'; });

    // uploading takes a moment: one click is enough
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.matches('form[data-eng-once]')) { return; }
        if (form.dataset.sent) { e.preventDefault(); return; }
        form.dataset.sent = '1';
        form.querySelectorAll('button[type="submit"]').forEach(function (b) { b.classList.add('disabled'); });
    });
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('form[data-eng-once]').forEach(function (f) {
            delete f.dataset.sent;
            f.querySelectorAll('button[type="submit"]').forEach(function (b) { b.classList.remove('disabled'); });
        });
    });

    // Photos: drag and drop or choose, several times over, with thumbnails and remove
    document.querySelectorAll('[data-eng-photos]').forEach(function (wrap) {
        var input = wrap.querySelector('input[type="file"]'), zone = wrap.querySelector('.eng-drop'), thumbs = wrap.querySelector('.eng-thumbs');
        if (typeof DataTransfer === 'undefined') { return; }   // an old browser keeps the plain file box
        var max = +wrap.dataset.max, mb = +wrap.dataset.mb, files = [];
        input.classList.add('visually-hidden');
        input.tabIndex = -1;
        zone.hidden = false;

        function sync() {
            var dt = new DataTransfer();
            files.forEach(function (f) { dt.items.add(f); });
            input.files = dt.files;
            thumbs.querySelectorAll('img').forEach(function (i) { URL.revokeObjectURL(i.src); });
            thumbs.textContent = '';
            files.forEach(function (f, n) {
                var box = document.createElement('div'), x = document.createElement('button');
                box.className = 'eng-th';
                box.title = f.name;
                if (/^image\/(jpeg|png|webp)$/.test(f.type)) {
                    var img = document.createElement('img');
                    img.src = URL.createObjectURL(f);
                    img.alt = f.name;
                    box.appendChild(img);
                } else {
                    box.appendChild(document.createTextNode(f.name));
                }
                x.type = 'button';
                x.textContent = '×';
                x.title = 'Remove';
                x.setAttribute('aria-label', 'Remove ' + f.name);
                x.addEventListener('click', function () { files.splice(n, 1); sync(); });
                box.appendChild(x);
                thumbs.appendChild(box);
            });
        }
        function add(list) {
            var problems = [];
            Array.prototype.forEach.call(list, function (f) {
                if (!/\.(jpe?g|png|webp|heic)$/i.test(f.name) && !/^image\/(jpeg|png|webp|heic)$/.test(f.type)) { problems.push(f.name + ' is not a photo (JPG, PNG, WebP or HEIC).'); }
                else if (f.size > mb * 1048576) { problems.push(f.name + ' is larger than ' + mb + ' MB.'); }
                else if (files.length >= max) { if (problems.indexOf('Up to ' + max + ' photos at a time.') < 0) { problems.push('Up to ' + max + ' photos at a time.'); } }
                else if (!files.some(function (o) { return o.name === f.name && o.size === f.size && o.lastModified === f.lastModified; })) { files.push(f); }
            });
            sync();
            if (problems.length) { window.appAlert ? appAlert(problems.join('\n')) : alert(problems.join('\n')); }
        }

        input.addEventListener('change', function () { add(input.files); });
        zone.addEventListener('click', function () { input.click(); });
        zone.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); } });
        ['dragenter', 'dragover'].forEach(function (n) { zone.addEventListener(n, function (e) { e.preventDefault(); zone.classList.add('over'); }); });
        zone.addEventListener('dragleave', function () { zone.classList.remove('over'); });
        zone.addEventListener('drop', function (e) { e.preventDefault(); zone.classList.remove('over'); add(e.dataTransfer.files); });
    });
    // a photo dropped beside the zone must not make the browser leave the form
    if (document.querySelector('[data-eng-photos]')) {
        ['dragover', 'drop'].forEach(function (n) {
            window.addEventListener(n, function (e) { if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types, 'Files') > -1) { e.preventDefault(); } });
        });
    }
})();
</script>
@endpush
@endonce
