@extends('layouts.admin')
@section('page-title', $company->name . ' · Statement')
@section('content')
@include('admin.sheet._ui')
@php
    $m = fn ($v) => number_format((float) $v, 2);
    $canPay = auth()->user()->canRoute('admin.sheet.companies.payments.store');
    $tot = ['total' => $rows->sum(fn ($r) => $r['fig']['total']), 'paid' => $rows->sum(fn ($r) => $r['fig']['paid']), 'due' => $rows->sum(fn ($r) => max(0, $r['fig']['due']))];
@endphp
<div class="cs">
    <div class="cs-crumb"><a href="{{ route('admin.sheet.index') }}">Daily Sheet</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><a href="{{ route('admin.sheet.companies.index') }}">Company statements</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><span>{{ $company->name }}</span></div>
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <h1 class="cs-title">{{ $company->name }}@if($company->invoice_type !== 'individual')<span class="cs-pill gold">Collated invoicing</span>@endif</h1>
            <div class="cs-sub mt-1">Statement as of {{ $asOf->format('d F Y') }}@if($company->contact_name) · {{ $company->contact_name }}@endif</div>
        </div>
        <form method="GET" class="d-flex gap-2 align-items-center flex-wrap">
            <a href="{{ route('admin.sheet.companies.index') }}" class="cs-btn"><i class="bi bi-arrow-left"></i>Back</a>
            <input type="date" name="date" value="{{ $asOf->toDateString() }}" class="form-control" style="height:34px;width:150px;" onchange="this.form.submit()" aria-label="As of">
            @if($canPay && $asOf->isSameDay(today()) && $tot['due'] > 0.004)<button type="button" class="cs-btn gold" data-bs-toggle="modal" data-bs-target="#paymentModal"><i class="bi bi-cash-coin"></i>Record payment</button>@endif
            <label class="cs-btn" style="cursor:pointer;"><input type="checkbox" name="all" value="1" class="me-1" @checked($all) onchange="this.form.submit()">Include settled stays</label>
        </form>
    </div>

    <div class="cs-card"><div class="cs-kpis" style="grid-template-columns:repeat(3,minmax(0,1fr));">
        <div class="cs-kpi"><div class="l"><i class="bi bi-receipt"></i>Billed</div><div class="v">{{ $currency }}{{ $m($tot['total']) }}</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-cash-coin"></i>Paid</div><div class="v">{{ $currency }}{{ $m($tot['paid']) }}</div></div>
        <div class="cs-kpi {{ $tot['due'] > 0 ? 'warn' : '' }}"><div class="l"><i class="bi bi-hourglass-split"></i>Outstanding</div><div class="v">{{ $currency }}{{ $m($tot['due']) }}</div></div>
    </div></div>

    <div>
        <div>
            <div class="cs-card">
                @if($rows->isEmpty())
                    <div class="cs-empty"><div class="ic"><i class="bi bi-check2-circle"></i></div><h3>Nothing outstanding</h3><div>All of {{ $company->name }}'s stays are settled. Tick “Include settled stays” to see them.</div></div>
                @else
                <div style="overflow-x:auto;"><table class="cs-t2">
                    <thead><tr><th>Guest</th><th>Room</th><th>From</th><th>To</th><th class="c">Days</th><th class="r">Rate</th><th class="r">Billed</th><th class="r">Paid</th><th class="r">Due</th><th>Factures</th></tr></thead>
                    <tbody>
                    @foreach($rows as $r)
                        @php $s = $r['stay']; $f = $r['fig']; @endphp
                        <tr>
                            <td class="fw-semibold">{{ $s->guest_name }}@if($s->status === 'in_house')<span class="cs-pill green ms-2">In house</span>@endif</td>
                            <td>{{ $s->room->number }} <span class="cs-muted">{{ $s->room->building->tabLabel() }}</span></td>
                            <td>{{ $s->arrival_date->format('d/m/Y') }}</td><td>{{ $s->countedUntil($asOf)->format('d/m/Y') }}</td>
                            <td class="c">{{ $f['days'] }}</td><td class="r">{{ $m($s->rate) }}</td>
                            <td class="r">{{ $m($f['total']) }}</td><td class="r">{{ $m($f['paid']) }}</td>
                            <td class="r fw-bold" style="color:{{ $f['due'] > 0.004 ? '#B91C1C' : ($f['due'] < -0.004 ? '#1D4ED8' : '#15803D') }};">{{ $m($f['due']) }}</td>
                            <td class="cs-small">{{ $s->factures->pluck('number')->implode(' · ') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr><td colspan="6" class="fw-semibold">Total</td><td class="r fw-semibold">{{ $m($tot['total']) }}</td><td class="r fw-semibold">{{ $m($tot['paid']) }}</td><td class="r fw-bold">{{ $m($tot['due']) }}</td><td></td></tr></tfoot>
                </table></div>
                @endif
            </div>

            @if($payments->isNotEmpty())
            <div class="cs-card">
                <div class="cs-h"><h2><i class="bi bi-clock-history"></i>Payments received from {{ $company->name }}</h2></div>
                <div style="overflow-x:auto;"><table class="cs-t2" style="min-width:600px;">
                    <thead><tr><th>Date</th><th>Method</th><th>Details</th><th class="c">Stays</th><th class="r">Amount</th><th></th></tr></thead>
                    <tbody>@foreach($payments as $p)
                        <tr><td>{{ $p->paid_on->format('d/m/Y') }}</td><td>{{ $p->methodLabel() }}</td><td class="cs-small">{{ collect([$p->reference, $p->bank_name, $p->account_holder])->filter()->unique()->implode(' · ') }}@if($p->hasProof()) <a href="{{ route('admin.sheet.payments.proof', $p) }}" target="_blank" rel="noopener" class="ms-1"><i class="bi bi-paperclip"></i>Proof</a>@endif</td><td class="c">{{ $p->allocations->count() }}</td><td class="r fw-semibold">{{ $m($p->amount) }}</td>
                        <td class="r">@canroute('admin.sheet.payments.destroy')<button type="submit" form="csDel{{ $p->id }}" class="cs-btn sm icon danger" aria-label="Remove payment"><i class="bi bi-trash"></i></button>@endcanroute</td></tr>
                    @endforeach</tbody>
                </table></div>
            </div>
            @endif
        </div>

    </div>
    @foreach($payments as $p)
        @canroute('admin.sheet.payments.destroy')<form method="POST" id="csDel{{ $p->id }}" action="{{ route('admin.sheet.payments.destroy', $p) }}" data-confirm="Remove this payment of {{ $currency }}{{ $m($p->amount) }}? It is taken off all {{ $p->allocations->count() }} stays it covered.">@csrf @method('DELETE')<input type="hidden" name="_back" value="/admin/sheet/companies/{{ $company->id }}"></form>@endcanroute
    @endforeach
</div>
@if($canPay && $asOf->isSameDay(today()) && $tot['due'] > 0.004)
@include('admin.bookings._payment-modal', ['payAction' => route('admin.sheet.companies.payments.store', $company), 'payRef' => $company->name, 'payWhat' => 'everything due', 'balance' => round($tot['due'], 2), 'currency' => $currency, 'payExtra' => 'admin.sheet._pay-spread'])
@endif
<style>
    .cs-t2 { width:100%; min-width:860px; font-size:.83rem; border-collapse:collapse; }
    .cs-t2 th { font-size:.68rem; text-transform:uppercase; letter-spacing:.05em; color:var(--ink3); font-weight:700; padding:10px 12px; border-bottom:1px solid var(--line); background:#FAFBFC; white-space:nowrap; }
    .cs-t2 td { padding:9px 12px; border-bottom:1px solid #F1F3F5; vertical-align:middle; } .cs-t2 .r { text-align:right; font-variant-numeric:tabular-nums; } .cs-t2 .c { text-align:center; }
    .cs-t2 tfoot td { background:#FAFBFC; border-top:1px solid var(--line); }
</style>
@endsection
