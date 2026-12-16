@extends('layouts.admin')
@section('page-title', 'Transactions')
@section('content')
@include('admin.sheet._ui')
@include('admin.sheet._company-ui')
@php $me = auth()->user(); @endphp
<div class="cs">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <h1 class="cs-title">Transactions</h1>
            <div class="cs-sub mt-1">Every payment recorded in the system: bookings, leads, and the daily sheet's guests and companies.</div>
        </div>
    </div>

    @include('admin.transactions._panel', [
        'route' => 'admin.transactions.index', 'routeArgs' => [], 'hidden' => [], 'allowDelete' => false,
        'csvUrl' => $me->canRoute('admin.transactions.csv') ? route('admin.transactions.csv', request()->except(['page', 'restore'])) : null,
    ])
</div>
@endsection
