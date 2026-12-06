@extends('layouts.admin')
@section('page-title', 'Start a Stock Count')
@section('content')
@include('admin.inventory._assets')
<div class="iv" style="max-width:720px">
    <div class="iv-head has-ic"><div>@include('admin.inventory._head-icon')<div class="iv-crumb"><a href="{{ route('admin.inventory.counts.index') }}">Stock counts</a></div><h1 class="iv-title">Start a count</h1>
        <div class="iv-sub">A count sheet lists the items of one location. Type what you find; blank lines are left as they are.</div></div></div>
    <form method="POST" action="{{ route('admin.inventory.counts.store') }}" class="iv-card">@csrf
        <div class="iv-card-b iv-grid">
            <div><label class="l" for="location_id">Location</label>
                <select class="form-select" id="location_id" name="location_id" required>@foreach($locations as $l)<option value="{{ $l->id }}" @selected(old('location_id') == $l->id)>{{ $l->name }}</option>@endforeach</select></div>
            <div><label class="l" for="doc_date">Count date</label><input class="form-control" type="date" id="doc_date" name="doc_date" value="{{ old('doc_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required></div>
            <div style="grid-column:1/-1"><span class="l">What to count</span>
                <div class="d-flex flex-wrap gap-2">
                    <label class="iv-check"><input type="radio" name="scope" value="all" @checked(old('scope', 'all') === 'all')> Everything there</label>
                    <label class="iv-check"><input type="radio" name="scope" value="key" @checked(old('scope') === 'key')> Key items only</label>
                    <label class="iv-check"><input type="radio" name="scope" value="category" @checked(old('scope') === 'category')> One category</label>
                    <select class="iv-in" name="category_id" aria-label="Category"><option value="">Category…</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected(old('category_id') == $c->id)>{{ $c->name }}</option>@endforeach</select>
                </div>@error('category_id')<div class="text-danger small">{{ $message }}</div>@enderror</div>
            <div style="grid-column:1/-1"><label class="l" for="notes">Notes</label><input class="form-control" id="notes" name="notes" value="{{ old('notes') }}"></div>
        </div>
        <div class="iv-sticky"><a class="iv-btn" href="{{ route('admin.inventory.counts.index') }}">Cancel</a><button class="iv-btn iv-btn-gold">Create count sheet</button></div>
    </form>
</div>
@endsection
