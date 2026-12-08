@extends('frontend.documents.layout')
@section('title', 'Link not available')
@section('content')
<div class="sg-card text-center" style="max-width:560px;margin:40px auto;">
    <i class="bi bi-file-earmark-lock" style="font-size:2.6rem;color:var(--gold);"></i>
    <h1 class="sg-title mt-2 mb-2">{{ $doc?->title ?? 'Document' }}</h1>
    @if(session('error') && session('error') !== $message)
        <p class="mb-2">{{ session('error') }}</p>
    @endif
    <p class="sg-muted mb-0">{{ $message }}</p>
</div>
@endsection
