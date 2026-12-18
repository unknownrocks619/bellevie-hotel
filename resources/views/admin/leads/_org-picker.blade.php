{{--
    Organization field: type a new name, or search the companies list and pick one. The name is saved as plain text in
    leads.organization; picking a company also posts its id (`company_id`), which links the lead to that company. Select2 with
    tags over admin.companies.search?names=1.
    A picked company also fills the form's `organization_type` select with the company's type (a copy, see App\Services\LeadCompany::copyType).
    Vars: $orgId (element id), $orgValue (current name), $orgPlaceholder (optional), $orgCompany (the linked Company, optional),
    $orgCreate (true on the full lead form: offers "Also add as a company" for a name that is not a company yet).
--}}
@include('admin.documents._picker')
<select name="organization" id="{{ $orgId }}" class="form-select" data-org-picker data-url="{{ route('admin.companies.search', ['names' => 1]) }}"
        data-placeholder="{{ $orgPlaceholder ?? 'Type a name or pick a company…' }}">
    <option value=""></option>
    @if(filled($orgValue))<option value="{{ $orgValue }}" selected>{{ $orgValue }}</option>@endif
</select>
@php $orgCompany = $orgCompany ?? null; $coId = old('company_id', $orgCompany?->id); @endphp
<input type="hidden" name="company_id" value="{{ $coId }}" data-org-company>
<div class="small mt-1" data-org-link data-url="{{ route('admin.companies.edit', ['company' => '__ID__']) }}" data-can-open="{{ auth()->user()->canRoute('admin.companies.edit') ? 1 : 0 }}" @if(!$coId) hidden @endif style="color:#166534;">
    <i class="bi bi-link-45deg"></i> Linked company: <b data-org-link-name>{{ $orgCompany?->name }}</b>
    <a href="{{ $coId ? route('admin.companies.edit', ['company' => $coId]) : '#' }}" target="_blank" rel="noopener" data-org-link-open style="color:inherit;" @if(!auth()->user()->canRoute('admin.companies.edit')) hidden @endif>· Open account</a>
</div>
@if(!empty($orgCreate) && auth()->user()->canRoute('admin.companies.store'))
{{-- The wrapper carries `hidden` (a flex label would ignore it: Bootstrap's d-flex wins). --}}
<div class="small mt-1" data-org-create @if($coId || blank($orgValue)) hidden @endif>
    <label class="d-flex gap-2 align-items-start m-0">
        <input type="checkbox" name="create_company" value="1" class="form-check-input mt-1" @checked(old('create_company'))>
        <span>Also add <b data-org-create-name>{{ $orgValue }}</b> as a company <span class="text-muted">(copies its name, contact, phone, email and address)</span></span>
    </label>
</div>
@endif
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
                const el = document.createElement('span');
                if (d.isNew) { el.textContent = 'Use “' + d.text + '” as a new organization'; return el; }
                if (!d.company_id) { el.textContent = d.text; return el; }
                const b = document.createElement('b'); b.textContent = d.text; el.appendChild(b);
                if (d.hint) { const s = document.createElement('small'); s.className = 'd-block text-muted'; s.textContent = d.hint; el.appendChild(s); }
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
        // A picked company links the lead to it; a typed name or an empty field does not.
        const box = sel.parentElement;
        const hidden = box.querySelector('[data-org-company]');
        const link = box.querySelector('[data-org-link]');
        const create = box.querySelector('[data-org-create]');
        const show = (id, name) => {
            if (hidden) hidden.value = id || '';
            if (link) {
                link.hidden = !id;
                if (id) {
                    link.querySelector('[data-org-link-name]').textContent = name;
                    const open = link.querySelector('[data-org-link-open]');
                    open.href = link.dataset.url.replace('__ID__', id);
                    open.hidden = link.dataset.canOpen !== '1';
                }
            }
            if (create) {
                create.hidden = !!id || !name;
                const n = create.querySelector('[data-org-create-name]'); if (n) n.textContent = name || '';
            }
        };
        // A picked company also fills the form's Organization type with the company's own, as a copy (the lead keeps it when the
        // company changes later). Skipped when the company has none, or when staff already chose a type by hand on this form.
        const form = sel.closest('form');
        const typeSel = form && form.querySelector('select[name="organization_type"]');
        const typeNote = form && form.querySelector('[data-org-type-note]');
        if (typeSel) typeSel.addEventListener('change', () => { typeSel.dataset.touched = '1'; if (typeNote) typeNote.hidden = true; });
        const typeOrig = typeSel ? typeSel.value : '';
        let typeAuto = false;   // the select holds a type this script filled in (not one staff chose), so the next pick may replace it
        const pullType = d => {
            if (!typeSel || typeSel.dataset.touched === '1') return;
            if (typeAuto) { typeSel.value = typeOrig; typeAuto = false; if (typeNote) typeNote.hidden = true; }
            if (!d.company_id || !d.organization_type || ![...typeSel.options].some(o => o.value === d.organization_type)) return;
            typeSel.value = d.organization_type;
            typeAuto = true;
            if (typeNote) typeNote.hidden = false;
        };
        $(sel).on('select2:select', e => { const d = e.params.data || {}; show(d.company_id, d.text); pullType(d); });
        $(sel).on('select2:clear', () => { show('', ''); pullType({}); });
        $(sel).on('select2:select select2:clear', () => sel.dispatchEvent(new Event('change', { bubbles: true })));
    });
})();
</script>
@endpush
@endonce
