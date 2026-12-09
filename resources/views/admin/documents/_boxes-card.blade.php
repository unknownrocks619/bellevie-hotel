{{-- The current PDF with its signature boxes; staff who can edit add, move, resize and remove them. --}}
@php
    $cur = $document->currentVersion;
    $boxEditable = $cur && !$document->isLocked() && !$document->isCompleted() && auth()->user()->canRoute('admin.documents.fields');
@endphp
@if($cur)
<div class="dx-card dx-boxes" data-pdf="{{ route('admin.documents.versions.show', [$document, $cur]) }}"
    data-save="{{ route('admin.documents.fields', $document) }}" data-editable="{{ $boxEditable ? '1' : '0' }}"
    data-fields='@json($cur->boxes())'>
    <div class="dx-card-h">
        <h2><i class="bi bi-pen me-1"></i>Signature boxes <span class="dx-muted fw-normal dx-small ms-1 dx-box-count"></span></h2>
        @if($boxEditable)
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-sm btn-outline-secondary dx-box-add"><i class="bi bi-plus-lg me-1"></i>Add box</button>
            <button type="button" class="btn btn-sm dx-btn-gold dx-box-save" disabled><i class="bi bi-check2 me-1"></i>Save boxes</button>
        </div>
        @endif
    </div>
    <div class="dx-card-b">
        @if($boxEditable)
        <div class="dx-muted dx-small mb-2">Click <strong>Add box</strong>, then click on the page where the signature goes. Drag a box to move it, drag its corner to resize it. The signer's name, title, company and date print inside the box under the signature, so leave room for them.</div>
        @endif
        <div class="dx-pages dx-pages-fixed"></div>
    </div>
</div>
@endif

@once
@push('page_styles')<link rel="stylesheet" href="{{ asset('css/documents.css') }}?v={{ @filemtime(public_path('css/documents.css')) }}">@endpush
@push('page_script')
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf-lib/1.17.1/pdf-lib.min.js"></script>
<script src="{{ asset('js/documents.js') }}?v={{ @filemtime(public_path('js/documents.js')) }}"></script>
@endpush
@endonce
