{{-- File input for supplier bills / receipts (several at once). Needs a multipart form. --}}
@php $rs = App\Services\Inventory\ReceiptStore::class; @endphp
<div style="grid-column:1/-1">
    <label class="l" for="receipts">Supplier bill / receipts <span class="muted" style="font-weight:400">optional, up to {{ $rs::MAX_FILES }} files</span></label>
    <input class="form-control @error('receipts') is-invalid @enderror @error('receipts.*') is-invalid @enderror" type="file" id="receipts" name="receipts[]" multiple
           accept="image/jpeg,image/png,image/webp,image/heic,application/pdf">
    <div class="hint">Photos (JPG, PNG, WebP, HEIC) or PDF, up to {{ $rs::MAX_KB / 1024 }} MB each. Stored privately: only staff who can see purchases can open them.</div>
    @error('receipts')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    @foreach($errors->get('receipts.*') as $msgs)<div class="invalid-feedback d-block">{{ $msgs[0] }}</div>@endforeach
</div>
