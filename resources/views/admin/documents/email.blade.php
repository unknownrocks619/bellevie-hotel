@extends('layouts.admin')
@section('page-title', 'Email · ' . $document->title)
@section('content')
@include('admin.documents._ui')
<div class="dx">
    <div class="dx-head">
        <div>
            <div class="dx-sub mb-1"><a href="{{ route('admin.documents.index') }}" class="text-decoration-none">Documents</a> ›
                <a href="{{ route('admin.documents.show', $document) }}" class="text-decoration-none">{{ $document->title }}</a> › {{ $email->kindLabel() }}</div>
            <h1>{{ $email->subject }}</h1>
        </div>
        <a href="{{ route('admin.documents.show', $document) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Back</a>
    </div>
    <div class="dx-card">
        <div class="dx-card-b">
            <dl class="dx-dl mb-3">
                <dt>From</dt><dd>{{ $email->from_label }}</dd>
                <dt>To</dt><dd>@contactEmail($email->to_address)</dd>
                @if($email->cc)<dt>Cc</dt><dd>{{ \App\Support\Contact::text($email->cc) }}</dd>@endif
                <dt>Sent</dt><dd>{{ $email->created_at->format('d M Y, H:i') }}{{ $email->user ? ' by ' . $email->user->name : '' }}</dd>
            </dl>
            @if(in_array($email->kind, ['sign_link', 'sign_code'], true))
                <div class="dx-muted dx-small mb-2"><i class="bi bi-shield-lock"></i> The signing link and code are hidden in the copy the hotel keeps.</div>
            @endif
            <iframe title="Email" sandbox="allow-same-origin" srcdoc="{{ $email->html }}" style="width:100%;height:720px;border:1px solid #e6e8ec;border-radius:8px;background:#fff;"></iframe>
        </div>
    </div>
</div>
@endsection
