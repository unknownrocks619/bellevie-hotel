{{-- Documents for this lead (Overview). Only for users who can open documents. --}}
@php
    $__docUser = auth()->user();
    $__docs = $__docUser->canRoute('admin.documents.index') ? $lead->documents : collect();
@endphp
@if($__docs->isNotEmpty() || $__docUser->canRoute('admin.documents.create'))
<div class="ov-card wide" id="ov-documents">
    <div class="ov-card-h">
        <h3><i class="bi bi-file-earmark-text"></i>Documents</h3>
        @canroute('admin.documents.create')
            <a href="{{ route('admin.documents.create', ['lead' => $lead->id]) }}" class="lx-btn ghost sm"><i class="bi bi-plus-lg"></i>New document</a>
        @endcanroute
    </div>
    @if($__docs->isEmpty())
        <div class="ov-none">No documents yet.</div>
    @else
        @foreach($__docs as $doc)
            @php [$stLabel, $stFg, $stBg] = $doc->statusStyle(); @endphp
            <div class="ov-row" style="grid-template-columns:1fr auto;align-items:center;">
                <span class="v">
                    <a href="{{ route('admin.documents.show', $doc) }}" class="text-decoration-none fw-semibold">{{ $doc->title }}</a>
                    <span class="lx-muted lx-small d-block">{{ $doc->category }} · created {{ $doc->created_at->format('d M Y') }}@if($doc->signed_at) · signed {{ $doc->signed_at->format('d M Y') }}@endif</span>
                </span>
                <span style="color:{{ $stFg }};background:{{ $stBg }};border-radius:999px;padding:2px 10px;font-size:.75rem;font-weight:600;white-space:nowrap;">{{ $stLabel }}</span>
            </div>
        @endforeach
    @endif
</div>
@endif
