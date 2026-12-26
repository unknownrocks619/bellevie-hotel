@once
@push('page_script')
<script>
/* Unit inputs in the items lists (the confirm dialog comes from data-confirm, see partials/swal). Listens on the document: the list is redrawn when it is searched. */
(function () {
    var same = { g: ['g'], kg: ['kg'], ml: ['ml'], l: ['l', 'litre'], pcs: ['pcs', 'piece'], packet: ['packet', 'pkt'], box: ['box'], ctn: ['ctn', 'carton'],
        btl: ['btl', 'bottle'], can: ['can'], bag: ['bag'], tray: ['tray'], bunch: ['bunch'], roll: ['roll'] };
    var edits = {}, saving = false; // item id => {input name: value}; kept while the list is searched or paged

    function fields(row) { return Array.prototype.slice.call(row.querySelectorAll('select[name], input[name]')); }
    function original(el) {
        if (el.nodeName !== 'SELECT') { return el.defaultValue; }
        var o = Array.prototype.filter.call(el.options, function (x) { return x.defaultSelected; })[0] || el.options[0];
        return o ? o.value : '';
    }
    function id(row) { return row.getAttribute('data-unit-row'); }
    function bar() {
        var box = document.getElementById('unitBar');
        if (!box) { return; }
        var n = Object.keys(edits).length;
        box.hidden = !n;
        document.getElementById('unitCount').textContent = n + (n === 1 ? ' item changed' : ' items changed');
        var converting = Object.keys(edits).filter(function (k) { return edits[k].__convert; }).length;
        var form = box.closest('form');
        if (converting) {
            form.setAttribute('data-confirm', 'Convert the base unit of ' + converting + (converting === 1 ? ' item' : ' items')
                + '? Every recorded quantity and cost of it is restated, including posted entries. Stock value stays the same.');
        } else { form.removeAttribute('data-confirm'); }
    }
    function record(row) {
        var changed = fields(row).some(function (el) { return el.value !== original(el); });
        if (!changed) { delete edits[id(row)]; }
        else {
            edits[id(row)] = {};
            fields(row).forEach(function (el) { if (!el.disabled) { edits[id(row)][el.name] = el.value; } });
            var base = row.querySelector('[data-base]');
            if (base.selectedOptions[0] && base.selectedOptions[0].hasAttribute('data-scale')) {
                // Not a field name, so it is never put back into an input or posted.
                Object.defineProperty(edits[id(row)], '__convert', { value: true });
            }
        }
        bar();
    }

    document.addEventListener('input', function (e) {
        var row = e.target.closest && e.target.closest('[data-unit-row]');
        if (row) { record(row); }
    });
    document.addEventListener('change', function (e) {
        var row = e.target.closest && e.target.closest('[data-unit-row]');
        if (!row) { return; }
        // Converting: show the sizes as they will be, restated in the new unit.
        if (e.target.matches('[data-base]')) {
            var scale = parseFloat(e.target.selectedOptions[0].getAttribute('data-scale'));
            row.querySelectorAll('[data-size]').forEach(function (size) {
                var was = parseFloat(size.defaultValue);
                if (scale) { size.value = was === 1 ? 1 : Math.round(was / scale * 1000) / 1000 || 1; }
                else if (row.getAttribute('data-converting')) { size.value = size.defaultValue; }
            });
            if (scale) { row.setAttribute('data-converting', '1'); } else { row.removeAttribute('data-converting'); }
        }
        // "kg" for an item kept in grams is 1000; a unit with the base unit's own name is 1.
        if (e.target.matches('[data-name]')) {
            var base = row.querySelector('[data-base]').value, v = e.target.value.trim().toLowerCase();
            var size = e.target.parentElement.querySelector('[data-size]');
            if (!size.readOnly) {
                if ((same[base] || []).indexOf(v) > -1) { size.value = 1; }
                else if ((base === 'g' && v === 'kg') || (base === 'ml' && (v === 'litre' || v === 'l'))) { size.value = 1000; }
            }
        }
        record(row);
    });
    // The redrawn list shows what is saved: put unsaved changes back.
    document.addEventListener('lists:updated', function () {
        document.querySelectorAll('[data-unit-row]').forEach(function (row) {
            var kept = edits[id(row)];
            if (kept) { fields(row).forEach(function (el) { if (el.name in kept) { el.value = kept[el.name]; } }); }
        });
        bar();
    });
    document.addEventListener('click', function (e) {
        if (!e.target.closest('[data-unit-discard]')) { return; }
        edits = {};
        document.querySelectorAll('[data-unit-row]').forEach(function (row) { fields(row).forEach(function (el) { el.value = original(el); }); });
        bar();
    });
    document.addEventListener('submit', function (e) {
        var form = e.target.closest('form[data-unit-form]');
        if (!form) { return; }
        saving = true;
        if (!document.getElementById('unitBar')) { return; }
        // Send only what changed, including rows a search has since hidden, as one field.
        var changes = {};
        Object.keys(edits).forEach(function (item) {
            changes[item] = {};
            Object.keys(edits[item]).forEach(function (name) { changes[item][name.slice(name.lastIndexOf('[') + 1, -1)] = edits[item][name]; });
        });
        form.querySelectorAll('[data-unit-row]').forEach(function (row) { fields(row).forEach(function (el) { el.disabled = true; }); });
        var h = document.createElement('input');
        h.type = 'hidden'; h.name = 'items_json'; h.value = JSON.stringify(changes);
        form.appendChild(h);
    });
    window.addEventListener('beforeunload', function (e) {
        if (!saving && Object.keys(edits).length) { e.preventDefault(); e.returnValue = ''; }
    });
})();
</script>
@endpush
@endonce
