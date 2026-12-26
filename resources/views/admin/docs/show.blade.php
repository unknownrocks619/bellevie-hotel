@extends('layouts.admin')
@section('page-title', $article['title'])
@section('page-sub', $article['summary'])

@if($open)
    @section('page-actions')
        <a href="{{ $open }}" class="btn btn-outline-dark"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> Open this page</a>
    @endsection
@endif

@section('content')
@include('admin.docs._styles')

<div class="hd-wrap">
    <aside class="hd-side">
        @if($doc['toc'])
            <section>
                <h3>On this page</h3>
                @foreach($doc['toc'] as $t)
                    <a href="#{{ $t['id'] }}"><span>{{ $t['label'] }}</span>@if($t['locked'])<i class="bi bi-lock" title="Not on your account"></i>@endif</a>
                @endforeach
            </section>
        @endif
        @if($siblings->isNotEmpty())
            <section class="hd-also">
                <h3>Also in {{ $article['group'] }}</h3>
                @foreach($siblings as $s)
                    <a href="{{ route('admin.docs.show', $s['slug']) }}"><span>{{ $s['title'] }}</span></a>
                @endforeach
            </section>
        @endif
    </aside>
    <article class="hd-body">{!! $doc['html'] !!}</article>
</div>
@endsection
