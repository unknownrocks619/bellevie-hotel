@extends('layouts.admin')
@section('page-title', 'Help & docs')
@section('page-sub', 'What each screen does, how to use it, and how to fix common problems. You see the articles for the screens you can open.')

@section('content')
@include('admin.docs._styles')

<form class="hd-search" id="hdForm" method="GET" action="{{ route('admin.docs.home') }}" role="search">
    <i class="bi bi-search" aria-hidden="true"></i>
    <input type="search" name="q" value="{{ $q }}" maxlength="80" autocomplete="off" autofocus
           placeholder="Search the help: check-out, refund, why is a room occupied…" aria-label="Search the help">
</form>

<div id="hdOut">
@if($q !== '')
    @if($results)
        <div class="hd-results">
            @foreach($results as $r)
                <a class="hd-item" href="{{ route('admin.docs.show', $r['article']['slug']) }}">
                    <i class="bi {{ $r['article']['icon'] }}" aria-hidden="true"></i>
                    <div>
                        <span class="where">{{ $r['article']['group'] }}</span>
                        <b>{{ $r['article']['title'] }}</b>
                        <span>{!! $r['snippet'] !!}</span>
                    </div>
                </a>
            @endforeach
        </div>
    @else
        <p class="hd-none">Nothing in the help you can open matches “{{ $q }}”. Try another word.</p>
    @endif
@else
    <div class="hd-groups">
        @foreach($groups as $group => $articles)
            <div class="hd-group" id="{{ \Illuminate\Support\Str::slug($group) }}">
                <h2>{{ $group }}</h2>
                @foreach($articles as $a)
                    <a class="hd-item" href="{{ route('admin.docs.show', $a['slug']) }}">
                        <i class="bi {{ $a['icon'] }}" aria-hidden="true"></i>
                        <div><b>{{ $a['title'] }}</b><span>{{ $a['summary'] }}</span></div>
                    </a>
                @endforeach
            </div>
        @endforeach
    </div>
@endif
</div>
@endsection

@push('page_script')
<script>
(function () {
    var form = document.getElementById('hdForm'), box = form.querySelector('input[name=q]'), timer = null, ctl = null;
    box.setSelectionRange(box.value.length, box.value.length);
    // Results appear while typing. Whole elements are swapped, never text edited in place: the staff screenshot
    // protection (partials/protect) reads that as tampering and reloads the page.
    function load() {
        var url = form.action + (box.value.trim() ? '?q=' + encodeURIComponent(box.value) : '');
        if (ctl) { ctl.abort(); }
        ctl = new AbortController();
        fetch(url, { credentials: 'same-origin', signal: ctl.signal, headers: { 'Accept': 'text/html' } })
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.text(); })
            .then(function (html) {
                var next = new DOMParser().parseFromString(html, 'text/html').getElementById('hdOut');
                if (!next) { throw new Error('another page'); }
                document.getElementById('hdOut').replaceWith(document.adoptNode(next));
                history.replaceState(history.state, '', url);
            })
            .catch(function (e) { if (e.name !== 'AbortError') { window.location = url; } });
    }
    box.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(load, 300); });
})();
</script>
@endpush
