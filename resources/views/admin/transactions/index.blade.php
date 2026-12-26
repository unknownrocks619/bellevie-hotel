@extends('layouts.admin')
@section('page-title', 'Transactions')
@section('content')
@include('admin.sheet._ui')
@include('admin.sheet._company-ui')
@php $me = auth()->user(); @endphp
<div class="cs">
@section('page-sub')
<div class="ph-scope cs">
    Every payment recorded in the system: bookings, leads, and the daily sheet's guests and companies.
</div>
@endsection

    @include('admin.transactions._panel', [
        'route' => 'admin.transactions.index', 'routeArgs' => [], 'hidden' => [], 'allowDelete' => false,
        'csvUrl' => $me->canRoute('admin.transactions.csv') ? route('admin.transactions.csv', request()->except(['page', 'restore'])) : null,
    ])
</div>
@endsection
