@extends('layouts.admin')
@section('page-title', 'Add a machine')
@section('content')
@include('admin.engineering._assets')
<div class="iv eng">
    <form method="POST" action="{{ route('admin.engineering.machines.store') }}" class="iv-card eng-form" data-eng-once>
        @csrf
        <div class="iv-card-h"><span>Where it is</span></div>
        <div class="iv-card-b">@include('admin.engineering._where', ['where' => $where, 'optional' => true])</div>
        <div class="iv-card-h" style="border-top:1px solid var(--iv-line-2)"><span>About this machine</span></div>
        <div class="iv-card-b">@include('admin.engineering.machines._about-fields', ['asset' => null])</div>
        <div class="iv-card-h" style="border-top:1px solid var(--iv-line-2)"><span>Regular check<span class="iv-card-sub">For machines that must be looked at without anyone reporting, such as a water filter.</span></span></div>
        <div class="iv-card-b"><div class="iv-grid">@include('admin.engineering.machines._check-fields', ['asset' => null])</div></div>
        <div class="iv-sticky">
            <a class="iv-btn" href="{{ route('admin.engineering.machines.index') }}">Cancel</a>
            <button class="iv-btn iv-btn-gold" type="submit">Add the machine</button>
        </div>
    </form>
</div>
@endsection
