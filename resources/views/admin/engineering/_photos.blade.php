{{-- Photos of a report or of a finished job: drag and drop, several at once (input photos[]). Needs a multipart form. --}}
@php $ps = App\Services\Engineering\PhotoStore::class; @endphp
<div data-eng-photos data-max="{{ $ps::MAX_FILES }}" data-mb="{{ $ps::MAX_KB / 1024 }}">
    <label class="l" for="photos">Photos <span class="muted" style="font-weight:400">optional</span></label>
    <input class="form-control" type="file" id="photos" name="photos[]" multiple accept="image/jpeg,image/png,image/webp,image/heic,.heic">
    <div class="eng-drop" tabindex="0" role="button" hidden><i class="bi bi-images" aria-hidden="true"></i> Drag photos here, or <u>choose files</u>. You can add several.</div>
    <div class="eng-thumbs"></div>
    <div class="hint">JPG, PNG, WebP or HEIC, up to {{ $ps::MAX_KB / 1024 }} MB each, {{ $ps::MAX_FILES }} at a time. Stored privately.</div>
    @error('photos')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    @foreach($errors->get('photos.*') as $msgs)<div class="invalid-feedback d-block">{{ $msgs[0] }}</div>@endforeach
</div>
