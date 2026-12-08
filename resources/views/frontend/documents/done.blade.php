@extends('frontend.documents.layout')
@section('title', 'Signed')
@section('content')
<div class="sg-card text-center" style="max-width:600px;margin:40px auto;">
    <i class="bi bi-check-circle-fill" style="font-size:2.8rem;color:#16a34a;"></i>
    <h1 class="sg-title mt-2 mb-2">Signed. Thank you.</h1>
    <p class="sg-muted">You have signed <strong>{{ $doc->title }}</strong>. {{ $brand['name'] }} has your signed copy, and a copy is on its way to your email.</p>
    <a href="{{ route('documents.sign.download', request()->route('token')) }}" class="btn btn-gold px-4 mt-2"><i class="bi bi-download me-1"></i>Download your signed copy</a>
</div>
@endsection
