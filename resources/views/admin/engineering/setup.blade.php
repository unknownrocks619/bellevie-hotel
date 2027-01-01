@extends('layouts.admin')
@section('page-title', 'Engineering setup')
@section('content')
@include('admin.engineering._assets')
<div class="iv eng">
    <form method="POST" action="{{ route('admin.engineering.setup.update') }}" class="iv-card eng-form">
        @csrf @method('PUT')
        <div class="iv-card-h"><span>Kinds of problem<span class="iv-card-sub">The list people choose from when they report a problem. One per line.</span></span></div>
        <div class="iv-card-b">
            <textarea class="form-control @error('faults') is-invalid @enderror" name="faults" rows="10" aria-label="Kinds of problem, one per line" required>{{ old('faults', implode("\n", $faults)) }}</textarea>
            @error('faults')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            <div class="hint">“Other” never counts as the same problem coming back.</div>
        </div>
        <div class="iv-card-h" style="border-top:1px solid var(--iv-line-2)"><span>How early to warn</span></div>
        <div class="iv-card-b">
            <div class="iv-grid">
                <div>
                    <label class="l" for="warranty_notice_days">Warranty ending (days before)</label>
                    <input class="form-control @error('warranty_notice_days') is-invalid @enderror" type="number" min="0" max="365" id="warranty_notice_days" name="warranty_notice_days" value="{{ old('warranty_notice_days', $warrantyDays) }}" required>
                    @error('warranty_notice_days')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div>
                    <label class="l" for="check_notice_days">Regular check due (days before)</label>
                    <input class="form-control @error('check_notice_days') is-invalid @enderror" type="number" min="0" max="90" id="check_notice_days" name="check_notice_days" value="{{ old('check_notice_days', $checkDays) }}" required>
                    @error('check_notice_days')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>
        <div class="iv-card-h" style="border-top:1px solid var(--iv-line-2)"><span>Email about new problems</span></div>
        <div class="iv-card-b">
            <div class="iv-grid">
                <div>
                    <label class="l" for="report_email">Email each new problem to</label>
                    <input class="form-control @error('report_email') is-invalid @enderror" type="email" maxlength="190" id="report_email" name="report_email" value="{{ old('report_email', $reportEmail) }}" autocomplete="off">
                    @error('report_email')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="hint">For whoever is responsible for repairs. Leave it empty to send nothing.</div>
        </div>
        <div class="iv-sticky"><button class="iv-btn iv-btn-gold" type="submit">Save</button></div>
    </form>
</div>
@endsection
