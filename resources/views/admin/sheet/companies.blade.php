@extends('layouts.admin')
@section('page-title', 'Company statements')
@section('content')
@include('admin.sheet._ui')
@php $m = fn ($v) => number_format((float) $v, 2); @endphp
<div class="cs">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <div class="cs-crumb"><a href="{{ route('admin.sheet.index') }}">Daily Sheet</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><span>Company statements</span></div>
            <h1 class="cs-title"><i class="bi bi-buildings" style="color:var(--gold)"></i>Company statements</h1>
            <div class="cs-sub mt-1">What each company owes across all its guests, ready for month-end settlement.</div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.sheet.index') }}" class="cs-btn"><i class="bi bi-arrow-left"></i>Back to sheet</a>
            <a href="{{ route('admin.sheet.companies.index', request('balance') ? [] : ['balance' => 1]) }}" class="cs-btn {{ request('balance') ? 'dark' : '' }}"><i class="bi bi-funnel"></i>Only with a balance</a>
        </div>
    </div>

    <div class="cs-card"><div class="cs-kpis" style="grid-template-columns:repeat(3,minmax(0,1fr));">
        <div class="cs-kpi"><div class="l"><i class="bi bi-receipt"></i>Billed</div><div class="v">{{ $currency }}{{ number_format($totals['billed'], 0) }}</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-cash-coin"></i>Paid</div><div class="v">{{ $currency }}{{ number_format($totals['paid'], 0) }}</div></div>
        <div class="cs-kpi {{ $totals['outstanding'] > 0 ? 'warn' : '' }}"><div class="l"><i class="bi bi-hourglass-split"></i>Outstanding</div><div class="v">{{ $currency }}{{ number_format($totals['outstanding'], 0) }}</div></div>
    </div></div>

    <div class="cs-card">
        @if($rows->isEmpty())
            <div class="cs-empty"><div class="ic"><i class="bi bi-buildings"></i></div><h3>No company stays yet</h3><div>Check in a guest with a company on the Daily Sheet and it appears here.</div></div>
        @else
        <div class="cs-tw" style="overflow-x:auto;"><table class="cs-t2">
            <thead><tr><th>Company</th><th class="c">In house</th><th class="c">Stays</th><th class="r">Billed</th><th class="r">Paid</th><th class="r">Outstanding</th><th>Oldest unpaid</th><th>Last payment</th><th></th></tr></thead>
            <tbody>
            @foreach($rows as $r)
                <tr>
                    <td class="fw-semibold">{{ $r['company']->name }}@if($r['company']->invoice_type !== 'individual')<span class="cs-pill gold ms-2">Collated</span>@endif</td>
                    <td class="c">{{ $r['open'] }}</td><td class="c">{{ $r['stays'] }}</td>
                    <td class="r">{{ $m($r['billed']) }}</td><td class="r">{{ $m($r['paid']) }}</td>
                    <td class="r fw-bold" style="color:{{ $r['outstanding'] > 0 ? '#B91C1C' : '#15803D' }};">{{ $m($r['outstanding']) }}</td>
                    <td>{{ $r['oldest']?->format('d/m/Y') ?? '—' }}</td><td>{{ $r['last_paid']?->format('d/m/Y') ?? '—' }}</td>
                    <td class="r"><a href="{{ route('admin.sheet.companies.show', $r['company']) }}" class="cs-btn sm">Open statement</a></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </div>
</div>
<style>
    .cs-t2 { width:100%; min-width:900px; font-size:.84rem; border-collapse:collapse; }
    .cs-t2 th { font-size:.68rem; text-transform:uppercase; letter-spacing:.05em; color:var(--ink3); font-weight:700; padding:10px 14px; border-bottom:1px solid var(--line); background:#FAFBFC; white-space:nowrap; }
    .cs-t2 td { padding:11px 14px; border-bottom:1px solid #F1F3F5; } .cs-t2 .r { text-align:right; font-variant-numeric:tabular-nums; } .cs-t2 .c { text-align:center; }
</style>
@endsection
