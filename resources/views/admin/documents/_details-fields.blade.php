{{-- Title, description, category, lead (+ signer prefill when $withSigner). Expects $doc (nullable), $categories; $lead (create page, optional). --}}
@php
    $doc = $doc ?? null;
    $cats = $categories;
    if ($doc && $doc->category && !in_array($doc->category, $cats, true)) $cats[] = $doc->category;
    $leadId = old('lead_id', $doc?->lead_id ?? ($lead->id ?? null));
    // Only the chosen lead is in the HTML; the rest are searched as you type (DocumentLookupController).
    $chosenLead = !$leadId ? null : ((int) $leadId === (int) $doc?->lead_id
        ? \App\Models\Lead::find($leadId)                                  // its current lead, even one this user can't open
        : \App\Models\Lead::visibleTo(auth()->user())->find($leadId));
@endphp
@include('admin.documents._picker')
<div class="mb-3">
    <label class="form-label fw-semibold">Title</label>
    <input type="text" name="title" maxlength="150" required class="form-control @error('title') is-invalid @enderror" value="{{ old('title', $doc?->title) }}" placeholder="e.g. Conference hall hire contract – March">
    @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
<div class="mb-3">
    <label class="form-label fw-semibold">Short description <span class="text-muted fw-normal">(optional)</span></label>
    <textarea name="description" rows="2" maxlength="500" class="form-control @error('description') is-invalid @enderror" placeholder="What it covers, for the list">{{ old('description', $doc?->description) }}</textarea>
    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div>
<div class="row g-3 mb-3">
    <div class="col-md-6">
        <label class="form-label fw-semibold">Category</label>
        <select name="category" required class="form-select @error('category') is-invalid @enderror">
            <option value="">Choose…</option>
            @foreach($cats as $c)<option value="{{ $c }}" @selected(old('category', $doc?->category) === $c)>{{ $c }}</option>@endforeach
        </select>
        @error('category')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    @if($doc && ($doc->isCopy() || $doc->copies()->exists()))
    <div class="col-md-6">
        <label class="form-label fw-semibold">Lead</label>
        <div class="form-control-plaintext">{{ $doc->isCopy() ? ($chosenLead ? \App\Http\Controllers\Admin\Documents\DocumentLookupController::leadLabel($chosenLead) : '—') : 'Original: added to leads as separate copies' }}</div>
    </div>
    @else
    <div class="col-md-6">
        <label class="form-label fw-semibold">Lead <span class="text-muted fw-normal">(optional)</span></label>
        <select name="lead_id" class="form-select @error('lead_id') is-invalid @enderror" data-dx-picker data-dx-lead-picker
            data-url="{{ route('admin.documents.lead-search') }}" data-placeholder="Search lead number, name or organization">
            <option value="">Not linked</option>
            @if($chosenLead)<option value="{{ $chosenLead->id }}" selected>{{ \App\Http\Controllers\Admin\Documents\DocumentLookupController::leadLabel($chosenLead) }}</option>@endif
        </select>
        <div class="form-text">The signer's name, company and email are filled in from the lead.</div>
        @error('lead_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    @endif
</div>
@if(!empty($withSigner))
<h6 class="mt-4 mb-2">Signer</h6>
<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label">Name</label>
        <input type="text" name="signer_name" maxlength="120" class="form-control" value="{{ old('signer_name', $doc?->signer_name) }}">
    </div>
    <div class="col-md-6">
        <label class="form-label">Email</label>
        <input type="email" name="signer_email" class="form-control @error('signer_email') is-invalid @enderror"
            value="{{ \App\Support\Contact::inputValue(old('signer_email'), $doc?->signer_email) }}"
            placeholder="{{ \App\Support\Contact::placeholder($doc?->signer_email, 'name@company.com') }}">
        @error('signer_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label">Company</label>
        <input type="text" name="signer_company" maxlength="120" class="form-control" value="{{ old('signer_company', $doc?->signer_company) }}">
    </div>
    <div class="col-md-6">
        <label class="form-label">Title / position</label>
        <input type="text" name="signer_title" maxlength="120" class="form-control" value="{{ old('signer_title', $doc?->signer_title) }}">
    </div>
</div>
<div class="form-text">These fill in the email and the signing page. The signer can correct them when signing.</div>
@endif
