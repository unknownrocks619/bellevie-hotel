{{-- On an original: the leads it was added to (each lead has its own copy, status and signature). --}}
@php $__copies = $document->isCopy() ? collect() : $document->copies()->with('lead:id,reference,contact_name,organization')->latest('id')->get(); @endphp
@if($__copies->isNotEmpty())
<div class="dx-card">
    <div class="dx-card-h"><h2><i class="bi bi-files me-1"></i>Added to leads</h2><span class="dx-muted dx-small">{{ $__copies->count() }}</span></div>
    <div class="dx-card-b">
        <div class="dx-muted dx-small mb-2">Each lead has its own copy. Sending, signing and completing happen per lead; a new file here reaches copies that follow this original and are still drafts.</div>
        @foreach($__copies as $c)
            @php [$cl, $cf, $cb] = $c->statusStyle(); @endphp
            <div class="d-flex align-items-center justify-content-between gap-2 py-2" style="border-top:1px solid #eef0f3;">
                <div style="min-width:0;">
                    <a href="{{ route('admin.documents.show', $c) }}" class="text-decoration-none fw-semibold">{{ $c->lead?->contact_name ?? 'Lead' }}</a>
                    <div class="dx-muted dx-small">{{ $c->lead?->reference }}{{ $c->lead?->organization ? ' · ' . $c->lead->organization : '' }}@if(!$c->follows_master) · own file @endif</div>
                </div>
                <span class="dx-pill" style="color:{{ $cf }};background:{{ $cb }};">{{ $cl }}</span>
            </div>
        @endforeach
    </div>
</div>
@endif
