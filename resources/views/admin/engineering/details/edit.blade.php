@extends('layouts.admin')
@php
    use App\Support\EngineeringUi as Ui;
    $first = $pieces->first();
    $count = $pieces->count();
@endphp
@section('page-title', $first->type . ', ' . $count . ' ' . ($count === 1 ? 'piece' : 'pieces'))
@section('content')
@include('admin.engineering._assets')
<div class="iv eng">
    @if($errors->any())<div class="eng-alert" role="alert">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('admin.engineering.details.update', $asset) }}" class="iv-card eng-form" data-eng-once>
        @csrf @method('PUT')
        <div class="iv-card-h"><span>{{ $first->document?->number ?? 'In stock' }}<span class="iv-card-sub">@if($first->document)Received {{ Ui::date($first->document->doc_date) }}@endif{{ $first->supplier ? ' from ' . $first->supplier->name : '' }}. Save what you have now: the rest can follow.</span></span></div>
        <div class="iv-card-b d-flex flex-column gap-3">
            <div class="iv-grid">
                <div><label class="l" for="make">Make</label><input class="form-control" id="make" name="make" value="{{ old('make', $shared['make']) }}" maxlength="120"></div>
                <div><label class="l" for="model">Model</label><input class="form-control" id="model" name="model" value="{{ old('model', $shared['model']) }}" maxlength="120"></div>
                <div><label class="l" for="warranty_months">Warranty (months, 0 for none)</label><input class="form-control" type="number" min="0" max="600" id="warranty_months" name="warranty_months" value="{{ old('warranty_months', $shared['warranty_months']) }}"></div>
                <div><label class="l" for="warranty_starts_on">Warranty starts</label><input class="form-control" type="date" id="warranty_starts_on" name="warranty_starts_on" value="{{ old('warranty_starts_on', $shared['warranty_starts_on']) }}"></div>
            </div>
            @if($differ)<div class="hint m-0">The pieces differ in some of these. A box left blank keeps what each piece has.</div>@endif

            @foreach($pieces as $n => $p)
                <div>
                    <label class="l" for="serial{{ $p->id }}">Serial number{{ $count > 1 ? ', piece ' . ($n + 1) : '' }}</label>
                    <div class="d-flex gap-3 align-items-center flex-wrap">
                        <input class="form-control" style="max-width:360px" id="serial{{ $p->id }}" name="pieces[{{ $p->id }}][serial]" value="{{ old("pieces.{$p->id}.serial", $p->serial) }}" maxlength="120">
                        <label class="eng-check m-0"><input type="checkbox" name="pieces[{{ $p->id }}][no_serial]" value="1" @checked(old("pieces.{$p->id}.no_serial", $p->no_serial))> No serial number</label>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="iv-sticky">
            <a class="iv-btn" href="{{ route('admin.engineering.details.index') }}">Later</a>
            <button class="iv-btn iv-btn-gold" type="submit">Save</button>
        </div>
    </form>
</div>
@endsection
