{{--
    Organization field: type a new name, or search the companies list and pick one. Both are saved as plain text in
    leads.organization. Select2 with tags over admin.companies.search?names=1.
    Vars: $orgId (element id), $orgValue (current name), $orgPlaceholder (optional). Posts as `organization`.
--}}
@include('admin.documents._picker')
<select name="organization" id="{{ $orgId }}" class="form-select" data-org-picker data-url="{{ route('admin.companies.search', ['names' => 1]) }}"
        data-placeholder="{{ $orgPlaceholder ?? 'Type a name or pick a company…' }}">
    <option value=""></option>
    @if(filled($orgValue))<option value="{{ $orgValue }}" selected>{{ $orgValue }}</option>@endif
</select>
@once
@push('page_script')
<script>
(function () {
    const $ = window.jQuery;
    if (!$ || !$.fn.select2) return;
    document.querySelectorAll('select[data-org-picker]').forEach(sel => {
        $(sel).select2({
            width: '100%',
            allowClear: true,
            tags: true,
            placeholder: sel.dataset.placeholder,
            selectionCssClass: 'dx-s2',
            dropdownCssClass: 'dx-s2-drop',
            dropdownParent: $(sel.closest('.modal') || document.body),
            language: { searching: () => 'Searching…', noResults: () => 'Type a name to add it', loadingMore: () => 'Loading more…', inputTooShort: () => '' },
            createTag: p => { const t = (p.term || '').trim(); return t ? { id: t, text: t, isNew: true } : null; },
            templateResult: d => {
                if (!d.isNew) return d.text;
                const el = document.createElement('span');
                el.textContent = 'Use “' + d.text + '” as a new organization';
                return el;
            },
            ajax: {
                url: sel.dataset.url, dataType: 'json', delay: 250,
                data: p => ({ q: p.term || '', page: p.page || 1 }),
                processResults: d => ({ results: d.results, pagination: { more: d.more } }),
            },
        });
        // Focus the search box when it opens, so the user can type straight away.
        $(sel).on('select2:open', () => setTimeout(() => document.querySelector('.select2-container--open .select2-search__field')?.focus(), 0));
        $(sel).on('select2:select select2:clear', () => sel.dispatchEvent(new Event('change', { bubbles: true })));
    });
})();
</script>
@endpush
@endonce
