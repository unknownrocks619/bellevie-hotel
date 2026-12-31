{{-- Finish a reported problem ($job), or mark a regular check as done ($job = null). --}}
@extends('layouts.admin')
@php
    use App\Models\Eng\Job;
    use App\Support\EngineeringUi as Ui;
    $isCheck = $job === null;
    $title = $isCheck ? 'Regular check done' : 'Finish the job';
    $action = $isCheck ? route('admin.engineering.machines.check', $asset) : route('admin.engineering.jobs.finish', $job);
    $where = $isCheck ? $asset->whereLabel() : Ui::jobWhere($job);
    $currency = \App\Services\Inventory\ExchangeRates::symbol();
@endphp
@section('page-title', $title)
@section('page-sub', ($asset?->type ?? 'Not listed') . ', ' . $where)
@section('content')
@include('admin.engineering._assets')
<div class="iv eng">
    @foreach($warnings as $w)
        <div class="eng-alert {{ $w['type'] === 'warranty' ? 'warn' : '' }}" role="alert"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ $w['text'] }}</div>
    @endforeach

    @if($job)
        <div class="iv-card eng-form">
            <div class="iv-card-h"><span>Reported</span></div>
            <div class="iv-card-b">
                <dl class="iv-dl">
                    <dt>Where</dt><dd>{{ $where }}</dd>
                    <dt>Machine</dt><dd>@if($asset && auth()->user()->canRoute('admin.engineering.machines.show'))<a href="{{ route('admin.engineering.machines.show', $asset) }}">{{ $asset->type }}</a>@else{{ $asset?->type ?? 'Not listed' }}@endif</dd>
                    <dt>Problem</dt><dd>{{ $job->fault }}@if($job->details && $job->details !== $job->fault)<div>{{ $job->details }}</div>@endif</dd>
                    <dt>Reported by</dt><dd>{{ Ui::reportedBy($job) }}, {{ Ui::since($job->reported_at) }}</dd>
                    @if($job->blocked_room)<dt>Room</dt><dd>Blocked on the Daily Sheet until this is finished.</dd>@endif
                </dl>
                @include('admin.engineering._thumbs', ['job' => $job, 'labelled' => false])
            </div>
        </div>
    @endif

    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="iv-card eng-form" data-eng-once>
        @csrf
        @if($isCheck)<input type="hidden" name="due" value="{{ $asset->next_check_on?->format('Y-m-d') }}">@endif
        <div class="iv-card-b d-flex flex-column gap-3">
            <div>
                <label class="l" for="done_note">What was done? @if($isCheck)<span class="muted" style="font-weight:400">optional</span>@endif</label>
                <textarea class="form-control @error('done_note') is-invalid @enderror" id="done_note" name="done_note" rows="3" maxlength="4000" @unless($isCheck) required @endunless>{{ old('done_note') }}</textarea>
                @error('done_note')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            @include('admin.engineering._photos')
            @unless($isCheck)
                <div>
                    <label class="l" for="part">Part used</label>
                    <select class="form-select" id="part" name="part" data-eng-part>
                        <option value="">None</option>
                        @foreach($pieces as $p)<option value="stock:{{ $p->id }}" @selected(old('part') === "stock:{$p->id}")>{{ $p->type }}, {{ $p->serial ? 'serial ' . $p->serial : 'no serial number, #' . $p->id }}</option>@endforeach
                        <option value="other" @selected(old('part') === 'other')>Something else…</option>
                    </select>
                    @if($pieces->isNotEmpty())<div class="hint">A piece from Engineering stock is taken out of stock when you save.</div>@endif
                    @if($waiting)
                        <div class="hint">{{ $waiting }} {{ $waiting === 1 ? 'piece in stock is' : 'pieces in stock are' }} not listed until the details are filled in.
                            @canroute('admin.engineering.details.index')<a href="{{ route('admin.engineering.details.index') }}">Needs details</a>@endcanroute</div>
                    @endif
                    <div class="iv-grid mt-2" data-eng-partfields @if(old('part') !== 'other') hidden @endif>
                        <div><label class="l" for="part_name">Part</label><input class="form-control @error('part_name') is-invalid @enderror" id="part_name" name="part_name" value="{{ old('part_name') }}" maxlength="255" placeholder="Fan motor">@error('part_name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
                        <div><label class="l" for="part_serial">Serial number</label><input class="form-control" id="part_serial" name="part_serial" value="{{ old('part_serial') }}" maxlength="120"></div>
                        <div><label class="l" for="part_warranty_months">Warranty (months)</label><input class="form-control" type="number" min="0" max="600" id="part_warranty_months" name="part_warranty_months" value="{{ old('part_warranty_months') }}"></div>
                    </div>
                </div>
            @endunless
            <div class="iv-grid">
                @if($seeCosts)<div><label class="l" for="cost">Cost ({{ trim($currency) }})</label><input class="form-control @error('cost') is-invalid @enderror" type="number" min="0" step="0.01" id="cost" name="cost" value="{{ old('cost') }}">@error('cost')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>@endif
                <div><label class="l" for="done_by_name">Done by</label><input class="form-control" id="done_by_name" name="done_by_name" value="{{ old('done_by_name', auth()->user()->name) }}" maxlength="120"></div>
                <div>
                    <label class="l" for="paid_by">Paid by</label>
                    <select class="form-select" id="paid_by" name="paid_by">
                        @foreach(Job::PAID_BY as $value => $label)<option value="{{ $value }}" @selected(old('paid_by', 'hotel') === $value)>{{ $label }}</option>@endforeach
                    </select>
                </div>
            </div>
        </div>
        <div class="iv-sticky">
            <a class="iv-btn" href="{{ $asset && auth()->user()->canRoute('admin.engineering.machines.show') ? route('admin.engineering.machines.show', $asset) : route('admin.engineering.work.index') }}">Cancel</a>
            <button class="iv-btn iv-btn-gold" type="submit">Save to history</button>
        </div>
    </form>

    @if($job && auth()->user()->canRoute('admin.engineering.jobs.cancel'))
        <p class="eng-form text-end"><button type="button" class="iv-btn iv-btn-danger" data-eng-cancel="{{ route('admin.engineering.jobs.cancel', $job) }}">Cancel the report</button></p>
        @include('admin.engineering._cancel-modal')
    @endif
</div>
@endsection
