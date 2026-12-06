{{--
    Supplier bills / receipts on a purchase entry. Files are private Cloudinary assets: the links go
    to AttachmentController@show, which redirects to a signed link that expires after a few minutes.
--}}
@php $canAdd = $u->canRoute('admin.inventory.purchases.attachments.store'); $canDelete = $u->canRoute('admin.inventory.purchases.attachments.destroy'); @endphp
<div class="iv-card" id="receipts-card">
    <div class="iv-card-h">Bill and receipts <span class="muted">{{ $doc->attachments->count() ?: '' }}</span></div>
    @if($doc->attachments->isEmpty())
        <div class="iv-card-b muted">No bill attached yet.</div>
    @else
        <ul class="list-unstyled m-0">
        @foreach($doc->attachments as $a)
            <li class="d-flex align-items-center gap-2 px-3 py-2" style="border-top:1px solid #F1F1F1">
                <i class="bi {{ $a->isPdf() ? 'bi-file-earmark-pdf' : 'bi-file-earmark-image' }}" style="font-size:1.25rem;color:#64748b" aria-hidden="true"></i>
                <div class="flex-grow-1" style="min-width:0">
                    <a href="{{ route('admin.inventory.purchases.attachments.show', [$doc, $a]) }}" target="_blank" rel="noopener" class="d-block text-truncate" style="font-weight:600">{{ $a->original_name }}</a>
                    <div class="muted" style="font-size:.8rem">{{ $a->sizeText() }} · {{ $a->created_at->format('j M, g:i A') }}@if($a->uploader) · {{ $a->uploader->name }}@endif</div>
                </div>
                <a class="iv-btn iv-btn-sm" href="{{ route('admin.inventory.purchases.attachments.show', [$doc, $a]) }}?download=1" aria-label="Download {{ $a->original_name }}" title="Download"><i class="bi bi-download"></i></a>
                @if($canDelete)
                    <form method="POST" action="{{ route('admin.inventory.purchases.attachments.destroy', [$doc, $a]) }}" data-confirm="Remove {{ $a->original_name }}? The file is deleted from storage.">@csrf @method('DELETE')
                        <button class="iv-btn iv-btn-sm" aria-label="Remove {{ $a->original_name }}" title="Remove"><i class="bi bi-trash"></i></button></form>
                @endif
            </li>
        @endforeach
        </ul>
    @endif
    @if($canAdd)
        <form method="POST" action="{{ route('admin.inventory.purchases.attachments.store', $doc) }}" enctype="multipart/form-data" class="iv-card-b" style="border-top:1px solid #F1F1F1">@csrf
            <label class="l" for="more-receipts">Add files</label>
            <input class="form-control form-control-sm" type="file" id="more-receipts" name="receipts[]" multiple accept="image/jpeg,image/png,image/webp,image/heic,application/pdf" required>
            <div class="hint">Photos or PDF, up to {{ App\Services\Inventory\ReceiptStore::MAX_KB / 1024 }} MB each. Links open for {{ App\Services\Inventory\ReceiptStore::LINK_SECONDS / 60 }} minutes.</div>
            <button class="iv-btn iv-btn-sm mt-2"><i class="bi bi-paperclip"></i> Attach</button>
        </form>
    @endif
</div>
