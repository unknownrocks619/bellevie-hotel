{{--
    Search-as-you-type picker (Select2 + AJAX) for <select data-dx-picker data-url="…">: leads on the document forms and the
    list filter, documents on the lead page. The endpoint answers {results: [{id, text}], more} (DocumentLookupController).
    Options: data-placeholder, data-extra="lead=12" (added to the query), data-submit (submit the form on change).
    Include once per page; works inside Bootstrap modals.
--}}
@once
@push('page_styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<style>
.select2-container--default .select2-selection--single.dx-s2 { height:38px; border:1px solid #dee2e6; border-radius:.375rem; display:flex; align-items:center; }
.select2-container--default .dx-s2.dx-s2-sm { height:31px; }
.select2-container--default .dx-s2 .select2-selection__rendered { line-height:36px; padding-left:12px; padding-right:44px; color:#212529; font-size:.9rem; }
.select2-container--default .dx-s2.dx-s2-sm .select2-selection__rendered { line-height:29px; font-size:.84rem; }
.select2-container--default .dx-s2 .select2-selection__placeholder { color:#8a929c; }
.select2-container--default .dx-s2 .select2-selection__arrow { height:36px; right:6px; }
.select2-container--default .dx-s2.dx-s2-sm .select2-selection__arrow { height:29px; }
.select2-container--default .dx-s2 { position:relative; }
.select2-container--default .dx-s2 .select2-selection__clear { position:absolute; right:26px; top:50%; transform:translateY(-50%); height:auto; margin:0; font-size:1.1rem; line-height:1; color:#8a929c; }
.select2-container--default.select2-container--focus .dx-s2, .select2-container--default.select2-container--open .dx-s2 { border-color:#C9A227; box-shadow:0 0 0 3px rgba(201,162,39,.22); }
.dx-s2-drop { border-color:#dee2e6 !important; border-radius:.5rem !important; box-shadow:0 8px 24px rgba(16,24,40,.12); overflow:hidden; }
.dx-s2-drop .select2-search--dropdown { padding:8px; }
.dx-s2-drop .select2-search__field { height:34px; border:1px solid #dee2e6 !important; border-radius:8px; padding:0 10px; outline:none; }
.dx-s2-drop .select2-search__field:focus { border-color:#C9A227 !important; }
.dx-s2-drop .select2-results__option { padding:8px 12px; font-size:.86rem; }
.dx-s2-drop .select2-results__option--highlighted.select2-results__option--selectable { background:#0D1B2A !important; }
.is-invalid + .select2-container .dx-s2 { border-color:#dc3545; }
</style>
@endpush
@push('page_script')
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
(function () {
    const $ = window.jQuery;
    if (!$ || !$.fn.select2) return;
    document.querySelectorAll('select[data-dx-picker]').forEach(sel => {
        const modal = sel.closest('.modal');
        const small = sel.classList.contains('form-select-sm');
        $(sel).select2({
            width: '100%',
            allowClear: true,
            placeholder: sel.dataset.placeholder || 'Search…',
            minimumInputLength: 0,
            dropdownParent: modal ? $(modal) : $(document.body),
            selectionCssClass: 'dx-s2' + (small ? ' dx-s2-sm' : ''),
            dropdownCssClass: 'dx-s2-drop',
            language: { searching: () => 'Searching…', noResults: () => 'Nothing found', loadingMore: () => 'Loading more…' },
            ajax: {
                url: sel.dataset.url,
                dataType: 'json',
                delay: 250,
                data: p => Object.assign({ q: p.term || '', page: p.page || 1 }, Object.fromEntries(new URLSearchParams(sel.dataset.extra || ''))),
                processResults: d => ({ results: d.results, pagination: { more: d.more } }),
            },
        });
        // Select2 events are jQuery-only: pass them on as a native change.
        $(sel).on('select2:select select2:clear', () => {
            sel.dispatchEvent(new Event('change', { bubbles: true }));
            if (sel.dataset.submit !== undefined && sel.form) sel.form.requestSubmit();
        });
    });
})();
</script>
@endpush
@endonce
