@once
@push('page_script')
<script>
/* Ticking items in the list to set their departments at once. Listens on the document: the list is redrawn when it is filtered. */
(function () {
    function rows() { return Array.prototype.slice.call(document.querySelectorAll('[data-pick]')); }
    function picked() { return rows().filter(function (b) { return b.checked; }); }
    function sync() {
        var bar = document.getElementById('pickBar'), form = document.getElementById('itemDepartments');
        if (!bar || !form) { return; }
        var n = picked().length, words = n + (n === 1 ? ' item' : ' items');
        bar.hidden = !n;
        document.getElementById('pickCount').textContent = words + ' selected';
        var all = document.querySelector('[data-pick-all]');
        if (all) { all.checked = n > 0 && n === rows().length; }
        // Nothing ticked takes the departments off: ask first (the confirm dialog reads data-confirm).
        if (bar.querySelector('input:checked')) { form.removeAttribute('data-confirm'); }
        else { form.setAttribute('data-confirm', 'Take all departments off ' + words + '? Staff limited to their departments will no longer see them.'); }
    }
    document.addEventListener('change', function (e) {
        if (e.target.matches('[data-pick-all]')) { rows().forEach(function (b) { b.checked = e.target.checked; }); }
        if (e.target.matches('[data-pick], [data-pick-all]') || e.target.closest('#pickBar')) { sync(); }
    });
    document.addEventListener('lists:updated', sync);
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (form.id !== 'itemDepartments') { return; }
        form.querySelectorAll('input[name="item_ids[]"]').forEach(function (i) { i.remove(); });
        picked().forEach(function (b) {
            var h = document.createElement('input');
            h.type = 'hidden'; h.name = 'item_ids[]'; h.value = b.value;
            form.appendChild(h);
        });
    }, true);
})();
</script>
@endpush
@endonce
