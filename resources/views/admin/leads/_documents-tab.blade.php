{{--
    Lead page → Documents tab (only for users who can open documents). $part = 'pane' (the list) | 'modals' (New document,
    Add existing). Buttons follow the documents permissions: create → New document, attach → Add existing, detach → Remove from lead (×),
    delete → Delete (a signed document: super admin only). Expects $lead, $leadDocs.
--}}
@php
    $__u = auth()->user();
    $__canCreate = $__u->canRoute('admin.documents.store');
    $__canAttach = $__u->canRoute('admin.documents.attach');
    $__canDetach = $__u->canRoute('admin.documents.detach');
    $__canDelete = $__u->canRoute('admin.documents.destroy');
@endphp
@if(($part ?? 'pane') === 'pane')
<div class="lx-sec">
    <div class="lx-sec-h">
        <div class="t">Documents <span class="lx-muted lx-small fw-normal">· contracts and agreements for this lead</span></div>
        <div class="d-flex gap-2">
            @if($__canAttach)<button type="button" class="lx-btn sm" data-bs-toggle="modal" data-bs-target="#leadDocAttachModal"><i class="bi bi-link-45deg"></i>Add existing</button>@endif
            @if($__canCreate)<button type="button" class="lx-btn gold sm" data-bs-toggle="modal" data-bs-target="#leadDocCreateModal"><i class="bi bi-plus-lg"></i>New document</button>@endif
        </div>
    </div>
    @forelse($leadDocs as $doc)
        @php [$stLabel, $stFg, $stBg] = $doc->statusStyle(); @endphp
        <div class="ld-pf mb-2 ld-doc">
            <span class="ic"><i class="bi bi-file-earmark-text"></i></span>
            <div style="flex:1;min-width:0;">
                <a href="{{ route('admin.documents.show', $doc) }}" class="fw-semibold text-reset text-decoration-none">{{ $doc->title }}</a>
                <div class="lx-muted lx-small">{{ $doc->category }} · created {{ $doc->created_at->format('d M Y') }}@if($doc->creator) by {{ $doc->creator->name }}@endif · updated {{ $doc->updated_at->format('d M Y') }}@if($doc->signed_at) · signed {{ $doc->signed_at->format('d M Y') }}@endif</div>
            </div>
            <span class="lx-pill" style="color:{{ $stFg }};background:{{ $stBg }};"><i class="d"></i>{{ $stLabel }}</span>
            <a href="{{ route('admin.documents.show', $doc) }}" class="lx-btn ghost icon sm" title="Open" aria-label="Open {{ $doc->title }}"><i class="bi bi-box-arrow-up-right"></i></a>
            @if($__canDetach)
            <form action="{{ route('admin.documents.detach', $doc) }}" method="POST" data-confirm="Remove “{{ $doc->title }}” from this lead? The document itself is kept under Documents.">@csrf @method('DELETE')
                <button class="lx-btn ghost icon sm" title="Remove from this lead" aria-label="Remove {{ $doc->title }} from this lead"><i class="bi bi-x-lg"></i></button></form>
            @endif
            @if($__canDelete && (!$doc->isLocked() || $__u->isSuperAdmin()))
            <form action="{{ route('admin.documents.destroy', $doc) }}" method="POST" data-confirm="Delete “{{ $doc->title }}”?{{ $doc->status === 'sent' ? ' Its signing link stops working.' : '' }}">@csrf @method('DELETE')
                <input type="hidden" name="back_to_lead" value="1">
                <button class="lx-btn ghost icon sm" title="Delete" aria-label="Delete {{ $doc->title }}" style="color:#DC2626;"><i class="bi bi-trash"></i></button></form>
            @endif
        </div>
    @empty
        <div class="lx-muted lx-small">No documents for this lead yet.@if($__canCreate) Use <b>New document</b> to add a contract and get it signed.@endif</div>
    @endforelse
</div>
@else
@if($__canCreate)
<div class="modal fade" id="leadDocCreateModal" tabindex="-1" aria-labelledby="leadDocCreateTitle" aria-hidden="true"
     data-reopen="{{ old('_from') === 'lead-doc' && $errors->any() ? 1 : 0 }}"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content" style="border-radius:12px;">
    <form method="POST" action="{{ route('admin.documents.store') }}">
        @csrf
        <input type="hidden" name="_from" value="lead-doc">
        <input type="hidden" name="lead_id" value="{{ $lead->id }}">
        <div class="modal-header"><h5 class="modal-title" id="leadDocCreateTitle"><i class="bi bi-file-earmark-plus me-2"></i>New document for {{ $lead->reference }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <div class="mb-3"><label class="form-label fw-semibold" for="ldTitle">Title</label>
                <input type="text" name="title" id="ldTitle" maxlength="150" required class="form-control @error('title') is-invalid @enderror" value="{{ old('_from') === 'lead-doc' ? old('title') : '' }}" placeholder="e.g. Conference hall hire contract – March">
                @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="mb-3"><label class="form-label fw-semibold" for="ldDesc">Short description <span class="text-muted fw-normal">(optional)</span></label>
                <textarea name="description" id="ldDesc" rows="2" maxlength="500" class="form-control">{{ old('_from') === 'lead-doc' ? old('description') : '' }}</textarea></div>
            <div class="mb-2"><label class="form-label fw-semibold" for="ldCat">Category</label>
                <select name="category" id="ldCat" required class="form-select @error('category') is-invalid @enderror">
                    <option value="">Choose…</option>
                    @foreach(\App\Models\Document::categories() as $c)<option value="{{ $c }}" @selected(old('_from') === 'lead-doc' && old('category') === $c)>{{ $c }}</option>@endforeach
                </select>
                @error('category')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="lx-muted lx-small">The signer is filled in from the lead ({{ $lead->contact_name }}{{ $lead->organization ? ', ' . $lead->organization : '' }}). Next you upload the PDF and mark where the signature goes.</div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn text-white" style="background:#C9A227;"><i class="bi bi-plus-lg me-1"></i>Add document</button></div>
    </form>
</div></div></div>
@endif
@if($__canAttach)
@include('admin.documents._picker')
<div class="modal fade" id="leadDocAttachModal" tabindex="-1" aria-labelledby="leadDocAttachTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content" style="border-radius:12px;">
    <form method="POST" action="#" id="leadDocAttachForm" data-action="{{ route('admin.documents.attach', ['document' => '__ID__']) }}">
        @csrf @method('PATCH')
        <input type="hidden" name="lead_id" value="{{ $lead->id }}">
        <div class="modal-header"><h5 class="modal-title" id="leadDocAttachTitle"><i class="bi bi-link-45deg me-2"></i>Add an existing document</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <label class="form-label fw-semibold" for="ldDocPick">Document</label>
            <select id="ldDocPick" class="form-select" data-dx-picker data-url="{{ route('admin.documents.search') }}" data-extra="lead={{ $lead->id }}" data-placeholder="Search by title">
                <option value=""></option>
            </select>
            <div class="lx-muted lx-small mt-2">@if($__canDetach)A document already on another lead moves to this one.@else Only documents not on any lead are listed.@endif</div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn text-white" style="background:#C9A227;" id="leadDocAttachBtn" disabled><i class="bi bi-link-45deg me-1"></i>Add to {{ $lead->reference }}</button></div>
    </form>
</div></div></div>
@endif
@push('page_script')
<script>
(function () {
    const create = document.getElementById('leadDocCreateModal');
    if (create && create.dataset.reopen === '1') bootstrap.Modal.getOrCreateInstance(create).show();
    const form = document.getElementById('leadDocAttachForm');
    if (!form) return;
    const pick = document.getElementById('ldDocPick'), btn = document.getElementById('leadDocAttachBtn');
    pick.addEventListener('change', () => {
        form.action = pick.value ? form.dataset.action.replace('__ID__', pick.value) : '#';
        btn.disabled = !pick.value;
    });
})();
</script>
@endpush
@endif
