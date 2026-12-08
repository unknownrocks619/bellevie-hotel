{{-- Who signed, how and when, with the signed copy. Shown once the document is signed. --}}
@php $sig = $document->signature; @endphp
@if($sig && $document->status === 'signed')
<div class="dx-card" style="border-color:#bbf7d0;">
    <div class="dx-card-h" style="background:#f0fdf4;">
        <h2 class="text-success"><i class="bi bi-patch-check-fill me-1"></i>Signed</h2>
        <div class="d-flex gap-2">
        @if(auth()->user()->isSuperAdmin() && $sig->record_public_id)
            <a href="{{ route('admin.documents.signing-record', $document) }}" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" title="Who signed, when, from where, the code check and fingerprints. Super admins only.">
                <i class="bi bi-shield-lock me-1"></i>Signing record</a>
        @endif
        @canroute('admin.documents.signed')
        @if($sig->signed_public_id)
            <a href="{{ route('admin.documents.signed', $document) }}" class="btn btn-sm text-white" style="background:#C9A227;border:none;" target="_blank" rel="noopener">
                <i class="bi bi-download me-1"></i>{{ $sig->signed_format === 'pdf' ? 'Signed PDF' : 'Signed copy (' . strtoupper($sig->signed_format) . ')' }}</a>
        @endif
        @endcanroute
        </div>
    </div>
    <div class="dx-card-b">
        <div class="row g-3 align-items-start">
            <div class="col-md">
                <dl class="dx-dl mb-0">
                    <dt>Name</dt><dd><strong>{{ $sig->signer_name }}</strong></dd>
                    <dt>Title</dt><dd>{{ $sig->signer_title }}</dd>
                    <dt>Company</dt><dd>{{ $sig->signer_company }}</dd>
                    <dt>Date</dt><dd>{{ $sig->signed_date?->format('d M Y') }}</dd>
                    <dt>How</dt><dd>{{ $sig->methodLabel() }}</dd>
                    @if($sig->method === 'online')
                        <dt>Email</dt><dd>@contactEmail($sig->signer_email) @if($sig->code_verified_at)<span class="dx-muted dx-small">· code checked {{ $sig->code_verified_at->format('d M, H:i') }}</span>@endif</dd>
                        <dt>Signed</dt><dd>{{ $sig->signed_at?->format('d M Y, H:i') }}@if($sig->ip && auth()->user()->isSuperAdmin())<span class="dx-muted dx-small"> · IP {{ $sig->ip }}</span>@endif</dd>
                    @else
                        <dt>Recorded</dt><dd>{{ $sig->created_at->format('d M Y, H:i') }}{{ $sig->recorder ? ' by ' . $sig->recorder->name : '' }}</dd>
                    @endif
                    @if($sig->version)<dt>Version</dt><dd>{{ $sig->version->version }} · {{ $sig->version->original_filename }}</dd>@endif
                </dl>
            </div>
            @if($sig->signature_png)
                <div class="col-md-auto text-center">
                    <div class="border rounded p-2 bg-white" style="width:220px;"><img src="data:image/png;base64,{{ $sig->signature_png }}" alt="Signature" style="max-width:100%;max-height:90px;"></div>
                    <div class="dx-muted dx-small mt-1">Signature</div>
                </div>
            @endif
        </div>
    </div>
</div>
@endif
