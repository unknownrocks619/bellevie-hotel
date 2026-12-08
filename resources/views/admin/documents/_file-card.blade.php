{{-- PDF versions: current one, upload a new one, older ones (super admin can open them). --}}
@php
    $cur = $document->currentVersion;
    $older = $document->versions->where('id', '!=', $cur?->id);
    $canUpload = !$document->isLocked() && auth()->user()->canRoute('admin.documents.versions.store');
@endphp
<div class="dx-card">
    <div class="dx-card-h">
        <h2><i class="bi bi-file-earmark-pdf me-1"></i>PDF</h2>
        @if($cur)<a href="{{ route('admin.documents.versions.show', [$document, $cur]) }}" target="_blank" class="btn btn-sm btn-link text-decoration-none p-0"><i class="bi bi-box-arrow-up-right"></i> Open</a>@endif
    </div>
    <div class="dx-card-b">
        @if($cur)
            <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
                <span class="dx-chip">Version {{ $cur->version }}</span>
                <strong class="text-break">{{ $cur->original_filename }}</strong>
            </div>
            <div class="dx-muted dx-small">
                {{ $cur->pageCount() }} {{ Str::plural('page', $cur->pageCount()) }} · {{ number_format($cur->bytes / 1024, 0) }} KB ·
                uploaded {{ $cur->created_at->format('d M Y, H:i') }}{{ $cur->uploader ? ' by ' . $cur->uploader->name : '' }}
            </div>
        @else
            <div class="dx-muted">No PDF yet.</div>
        @endif

        @if($canUpload)
        <form class="dx-upload mt-3" method="POST" action="{{ route('admin.documents.versions.store', $document) }}" enctype="multipart/form-data"
            data-invalid="{{ \App\Services\Documents\InvalidPdf::MESSAGE }}">
            @csrf
            <div class="input-group input-group-sm">
                <input type="file" name="file" accept="application/pdf,.pdf" class="form-control" required>
                <button type="submit" class="btn dx-btn-gold">{{ $cur ? 'Upload new version' : 'Upload PDF' }}</button>
            </div>
            <div class="dx-upload-error text-danger small mt-1"></div>
            @error('file')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
            <div class="form-text">PDF, up to 20 MB.@if($cur) A new version replaces this one: any signing link already sent stops working and the document has to be sent again.@endif</div>
        </form>
        @endif

        @if($older->isNotEmpty())
        <div class="mt-3">
            <div class="dx-muted dx-small fw-semibold mb-1">Earlier versions</div>
            <ul class="dx-list dx-small">
                @foreach($older as $v)
                <li class="d-flex justify-content-between gap-2">
                    <span>v{{ $v->version }} · {{ $v->original_filename }} · {{ $v->created_at->format('d M Y') }}{{ $v->uploader ? ' · ' . $v->uploader->name : '' }}</span>
                    @if(auth()->user()->isSuperAdmin())<a href="{{ route('admin.documents.versions.show', [$document, $v]) }}" target="_blank" class="text-decoration-none">Open</a>@endif
                </li>
                @endforeach
            </ul>
        </div>
        @endif
    </div>
</div>
