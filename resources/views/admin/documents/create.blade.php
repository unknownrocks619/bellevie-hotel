@extends('layouts.admin')
@section('page-title', 'New document')
@section('content')
@include('admin.documents._ui')
<div class="dx">
    <div class="dx-head">
        <div>
            <h1>New document</h1>
            <div class="dx-sub"><a href="{{ route('admin.documents.index') }}" class="text-decoration-none">Documents</a> › New</div>
        </div>
    </div>
    <div class="dx-card" style="max-width:820px;">
        <div class="dx-card-b">
            <form method="POST" action="{{ route('admin.documents.store') }}">
                @csrf
                @include('admin.documents._details-fields', ['doc' => null])
                <div class="d-flex gap-2 mt-4">
                    <button type="submit" class="btn dx-btn-gold">Add document</button>
                    <a href="{{ route('admin.documents.index') }}" class="btn btn-outline-secondary">Cancel</a>
                </div>
                <div class="form-text mt-2">Next you upload the PDF and mark where the signature goes.</div>
            </form>
        </div>
    </div>
</div>
@endsection
