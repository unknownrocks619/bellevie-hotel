@extends('layouts.admin')
@section('page-title', 'Report a problem')
@section('content')
@include('admin.engineering._assets')
<div class="iv eng">
    <form method="POST" action="{{ route('admin.engineering.report.store') }}" enctype="multipart/form-data" class="iv-card eng-form" data-eng-once>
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
            <a class="iv-btn" href="{{ auth()->user()->canRoute('admin.engineering.work.index') ? route('admin.engineering.work.index') : auth()->user()->homeUrl() }}">Cancel</a>
            <button class="iv-btn iv-btn-gold" type="submit">Send to Engineering</button>
        </div>
    </form>
</div>
@endsection
