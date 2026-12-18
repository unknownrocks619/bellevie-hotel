@extends('layouts.admin')
@section('page-title', $company->exists ? $company->name : 'New company')
@section('content')
@include('admin.invoices._ui')
@include('admin.companies._account-ui')
@php
    $me = auth()->user();
    $editing = $company->exists;
    $canSave = $editing ? $me->canRoute('admin.companies.update') : $me->canRoute('admin.companies.store');
    $hasCollated = $editing && $company->invoices()->where('type', 'collated')->exists();
    $lastEditable = !$hasCollated || $me->isSuperAdmin();
    $taxLabel = \App\Models\Setting::vatLabel();
    $i = $insights ?? null;
    $fmt = fn ($v) => ($i['currency'] ?? '$') . ' ' . number_format((float) $v, 2);
    $tab = $editing ? ($tab ?? 'overview') : 'details';
    $tabUrl = fn ($t) => $editing ? route('admin.companies.edit', ['company' => $company, 'tab' => $t]) : '#';
@endphp

{{-- An existing company opens on its account page: header, then Overview / Timeline / Leads / Details. A new company is just the form. --}}
<div class="fx">
    <div class="fx-crumb"><a href="{{ route('admin.companies.index', ['restore' => 1]) }}">Companies</a> <i class="bi bi-chevron-right" style="font-size:.6rem;"></i> {{ $editing ? $company->name : 'New company' }}</div>

    @if($editing)
        @include('admin.companies.account._header')

        <div class="fx-tabs">
            <a href="{{ $tabUrl('overview') }}" class="{{ $tab === 'overview' ? 'on' : '' }}"><i class="bi bi-speedometer2"></i>Overview</a>
            <a href="{{ $tabUrl('timeline') }}" class="{{ $tab === 'timeline' ? 'on' : '' }}"><i class="bi bi-clock-history"></i>Timeline</a>
            @if($leadCount !== null)<a href="{{ $tabUrl('leads') }}" class="{{ $tab === 'leads' ? 'on' : '' }}"><i class="bi bi-funnel"></i>Leads <span class="n">{{ $leadCount }}</span></a>@endif
            <a href="{{ $tabUrl('details') }}" class="{{ $tab === 'details' ? 'on' : '' }}"><i class="bi bi-buildings"></i>Details</a>
        </div>
    @endif

    @include($tab === 'details' ? 'admin.companies._details' : 'admin.companies.account._' . $tab)
</div>
@endsection
