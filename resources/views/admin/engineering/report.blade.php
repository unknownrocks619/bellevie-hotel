@extends('layouts.admin')
@section('page-title', 'Report a problem')
@section('content')
@include('admin.engineering._assets')
<div class="iv eng">
    <form method="POST" action="{{ route('admin.engineering.report.store') }}" enctype="multipart/form-data" class="iv-card eng-form" data-eng-once @if($bare) data-eng-popup @endif>
        @csrf
        <div class="iv-card-b d-flex flex-column gap-3">
            @include('admin.engineering._where', ['where' => $where])
            <div>
                <label class="l" for="asset_id">Machine</label>
                <select class="form-select @error('asset_id') is-invalid @enderror" id="asset_id" name="asset_id" data-eng-machines="{{ route('admin.engineering.report.machines') }}">
                    @foreach($machines as $id => $label)<option value="{{ $id }}" @selected($assetId === $id)>{{ $label }}</option>@endforeach
                    <option value="" @selected(!$machines->has($assetId))>Something not listed</option>
                </select>
                @error('asset_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            <div>
                <label class="l" for="fault">Kind of problem</label>
                <select class="form-select @error('fault') is-invalid @enderror" id="fault" name="fault" required>
                    <option value="">Choose…</option>
                    @foreach($faults as $fault)<option value="{{ $fault }}" @selected(old('fault') === $fault)>{{ $fault }}</option>@endforeach
                </select>
                @error('fault')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            <div>
                <label class="l" for="details">What is wrong?</label>
                <textarea class="form-control @error('details') is-invalid @enderror" id="details" name="details" rows="3" maxlength="2000" placeholder="What you see or what the guest said">{{ old('details') }}</textarea>
                @error('details')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            <div>
                <label class="l" for="noticed_by">Who noticed it?</label>
                <select class="form-select" id="noticed_by" name="noticed_by" required>
                    @foreach(\App\Models\Eng\Job::NOTICED_BY as $value => $label)<option value="{{ $value }}" @selected(old('noticed_by', 'guest') === $value)>{{ $label }}</option>@endforeach
                </select>
            </div>
            @include('admin.engineering._photos')
            <label class="eng-check" data-eng-block>
                <input type="checkbox" name="block_room" value="1" @checked(old('block_room'))>
                <span>The room cannot be sold until this is fixed (blocks it on the Daily Sheet, and frees it when the job is finished)</span>
            </label>
        </div>
        <div class="iv-sticky">
            @if($bare)
                <button class="iv-btn" type="button" data-eng-close>Cancel</button>
            @else
                <a class="iv-btn" href="{{ auth()->user()->canRoute('admin.engineering.work.index') ? route('admin.engineering.work.index') : auth()->user()->homeUrl() }}">Cancel</a>
            @endif
            <button class="iv-btn iv-btn-gold" type="submit">Send to Engineering</button>
        </div>
    </form>
</div>
@if($bare)
@push('page_script')
<script>
/* In the popup (_page-header) the form is sent without reloading the frame, so the browser's Back button stays the page's
   own and the photos are kept if something has to be put right. */
(function () {
    var form = document.querySelector('form[data-eng-popup]');
    var tell = function (message) { window.parent.postMessage(message, window.location.origin); };
    form.querySelector('[data-eng-close]').addEventListener('click', function () { tell({ type: 'eng:close' }); });
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (form.dataset.sent) return;   // on its way already: the forms' own guard (_assets) marks it
        var failed = function (text) {
            delete form.dataset.sent;
            form.querySelector('button[type="submit"]').classList.remove('disabled');
            appPopup({ icon: 'error', title: 'Not sent', text: text });
        };
        fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) {
                return r.json().then(function (data) {
                    if (r.ok) return tell({ type: 'eng:reported', message: data.message, trouble: data.trouble });
                    failed(r.status !== 422 ? 'It could not be sent. Close this, reload the page and try again.'
                        : (data.errors ? Object.values(data.errors).flat().join('\n') : data.message));
                });
            })
            .catch(function () { failed('It could not be sent. Check the connection and try again. Very large photos can also be the reason.'); });
    });
})();
</script>
@endpush
@endif
@endsection
