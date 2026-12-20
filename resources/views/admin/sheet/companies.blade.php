@extends('layouts.admin')
@section('page-title', 'Company statements')
@section('content')
@include('admin.sheet._ui')
@include('admin.sheet._company-ui')
@php
    $sortLink = fn (string $key, string $label, array $f, array $natural, string $route, array $args = []) => \App\Support\SheetUi::sortLink($key, $label, $f, $natural, $route, $args);
    $dueColor = fn ($v) => \App\Support\SheetUi::dueColor((float) $v);
    $m = fn ($v) => number_format((float) $v, 2);
    $k = fn ($v) => $currency . number_format((float) $v, 0);
    $natural = \App\Http\Controllers\Admin\Sheet\CompanyStatementController::SORTS;
    $canExport = auth()->user()->canRoute('admin.sheet.companies.export');
    $bucketTotal = array_sum($buckets);
    $bucketNames = array_keys(\App\Services\Sheet\CompanyStatements::BUCKETS);
    $keep = request()->except(['page', 'restore']);
    $statusUrl = fn ($s) => route('admin.sheet.companies.index', array_filter(array_merge($keep, ['status' => $s]), fn ($v) => $v !== '' && $v !== null));
    $filtered = $f['q'] !== '' || $f['status'] !== '' || $f['type'] !== '' || $f['building'] !== '' || $picked !== null;
    $maxCollected = max(1, collect($collected)->max('amount'));
@endphp
<div class="cs">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <div class="cs-crumb"><a href="{{ route('admin.sheet.index') }}">Daily Sheet</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><span>Company statements</span></div>
            <h1 class="cs-title"><i class="bi bi-buildings" style="color:var(--gold)"></i>Company statements</h1>
            <div class="cs-sub mt-1">What each company owes across all its guests, as of {{ $asOf->format('d F Y') }}.@if($picked === null) <span class="cs-muted">Guests still in the house are counted to their planned departure.</span>@endif</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('admin.sheet.index') }}" class="cs-btn"><i class="bi bi-arrow-left"></i>Back to sheet</a>
            @if($canExport)<a href="{{ route('admin.sheet.companies.export', $keep) }}" class="cs-btn"><i class="bi bi-filetype-csv"></i>Export CSV</a>@endif
        </div>
    </div>

    <div class="cs-card"><div class="cs-kpis k6">
        <div class="cs-kpi"><div class="l"><i class="bi bi-buildings"></i>Companies</div><div class="v">{{ $totals['companies'] }}</div><div class="t">{{ $totals['owing'] }} owe money</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-receipt"></i>Billed</div><div class="v">{{ $k($totals['billed']) }}</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-cash-coin"></i>Paid</div><div class="v">{{ $k($totals['paid']) }}</div><div class="t">{{ $totals['billed'] > 0 ? round($totals['paid'] / $totals['billed'] * 100) : 0 }}% of billed</div></div>
        <div class="cs-kpi {{ $totals['outstanding'] > 0 ? 'warn' : '' }}"><div class="l"><i class="bi bi-hourglass-split"></i>Outstanding</div><div class="v">{{ $k($totals['outstanding']) }}</div></div>
        <div class="cs-kpi {{ $totals['overdue'] > 0 ? 'bad' : '' }}"><div class="l"><i class="bi bi-exclamation-triangle"></i>Overdue</div><div class="v">{{ $k($totals['overdue']) }}</div><div class="t">left more than {{ \App\Services\Sheet\CompanyStatements::OVERDUE_DAYS }} days ago</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-door-open"></i>In house now</div><div class="v">{{ $totals['open'] }}</div><div class="t">@if($totals['credit'] > 0.004){{ $k($totals['credit']) }} in credit @else guests of companies @endif</div></div>
    </div></div>

    @if($totals['outstanding'] > 0.004 || collect($collected)->sum('amount') > 0)
    <div class="ins mb-3">
        <div class="cs-card"><div class="cs-h"><h2><i class="bi bi-hourglass-split"></i>How old is what is owed</h2></div><div class="ins-b">
            @if($bucketTotal > 0.004)
                <div class="age">@foreach($bucketNames as $i => $b)@if($buckets[$b] > 0.004)<i class="age-{{ $i }}" style="width:{{ $buckets[$b] / $bucketTotal * 100 }}%" title="{{ \App\Services\Sheet\CompanyStatements::BUCKETS[$b] }}: {{ $k($buckets[$b]) }}"></i>@endif @endforeach</div>
                <div class="age-key">@foreach($bucketNames as $i => $b)<span style="--c:{{ ['#60A5FA', '#FBBF24', '#FB923C', '#F87171', '#B91C1C'][$i] }}">{{ \App\Services\Sheet\CompanyStatements::BUCKETS[$b] }} <b>{{ $k($buckets[$b]) }}</b></span>@endforeach</div>
                <div class="cs-small cs-muted mt-2">Counted from the day the guest left. Guests still in the house are not late yet.</div>
            @else<div class="cs-muted">Nothing is owed.</div>@endif
        </div></div>
        <div class="cs-card"><div class="cs-h"><h2><i class="bi bi-trophy"></i>Who owes the most</h2></div><div class="ins-b">
            @forelse($top as $t)
                <div class="d-flex justify-content-between cs-small mb-1"><a href="{{ route('admin.sheet.companies.show', $t['company']) }}" class="fw-semibold text-decoration-none" style="color:var(--ink)">{{ $t['company']->name }}</a><span>{{ $k($t['sum']['outstanding']) }} · {{ round($t['sum']['outstanding'] / max(0.01, $totals['outstanding']) * 100) }}%</span></div>
                <div class="hbar mb-2"><i style="width:{{ $t['sum']['outstanding'] / max(0.01, $top->first()['sum']['outstanding']) * 100 }}%"></i></div>
            @empty<div class="cs-muted">No company has a balance.</div>@endforelse
        </div></div>
        <div class="cs-card"><div class="cs-h"><h2><i class="bi bi-graph-up"></i>Payments received, last 6 months</h2></div><div class="ins-b">
            <div class="mini">@foreach($collected as $c)<div title="{{ $c['month'] }}: {{ $k($c['amount']) }} in {{ $c['count'] }} payments"><i style="height:{{ $c['amount'] / $maxCollected * 70 }}px"></i>{{ $c['label'] }}</div>@endforeach</div>
            <div class="cs-small cs-muted mt-2">Total {{ $k(collect($collected)->sum('amount')) }} in {{ collect($collected)->sum('count') }} payments.</div>
        </div></div>
    </div>
    @endif

    <div class="cs-card">
        <div class="cp-tabs">
            <a href="{{ $statusUrl('') }}" class="cp-tab {{ $f['status'] === '' ? 'on' : '' }}">All <b>{{ $counts[''] }}</b></a>
            @foreach(\App\Http\Controllers\Admin\Sheet\CompanyStatementController::STATUSES as $key => $label)
                <a href="{{ $statusUrl($key) }}" class="cp-tab {{ $f['status'] === $key ? 'on' : '' }}">{{ $label }} <b>{{ $counts[$key] }}</b></a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('admin.sheet.companies.index') }}" class="cp-fil" id="cpFilters">
            <input type="hidden" name="status" value="{{ $f['status'] }}"><input type="hidden" name="sort" value="{{ $f['sort'] }}"><input type="hidden" name="dir" value="{{ $f['dir'] }}">
            <div style="flex:1 1 220px"><label for="cpQ">Search</label><input id="cpQ" name="q" value="{{ $f['q'] }}" class="form-control" placeholder="Company or contact name"></div>
            <div><label>Invoicing</label><select name="type" class="form-select" onchange="this.form.submit()"><option value="">All types</option>@foreach($types as $key => $t)<option value="{{ $key }}" @selected($f['type'] === $key)>{{ $t['short'] }}</option>@endforeach</select></div>
            <div><label>Building</label><select name="building" class="form-select" onchange="this.form.submit()"><option value="">All buildings</option>@foreach($buildings as $b)<option value="{{ $b->id }}" @selected($f['building'] === (string) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
            <div><label title="Leave empty to count every guest to their own check-out, or planned departure while they are still here">As of</label><input type="date" name="date" value="{{ $picked?->toDateString() }}" class="form-control" onchange="this.form.submit()" title="Leave empty to count every guest to their own check-out, or planned departure while they are still here"></div>
            <button class="cs-btn dark" style="height:34px"><i class="bi bi-search"></i>Apply</button>
            @if($filtered)<a href="{{ route('admin.sheet.companies.index') }}" class="cs-btn" style="height:34px">Clear</a>@endif
        </form>

        @if($rows->isEmpty())
            <div class="cs-empty"><div class="ic"><i class="bi bi-buildings"></i></div><h3>{{ $filtered ? 'No company matches' : 'No company stays yet' }}</h3><div>{{ $filtered ? 'Change or clear the filters to see more.' : 'Check in a guest with a company on the Daily Sheet and it appears here.' }}</div></div>
        @else
        <div style="overflow-x:auto;"><table class="cs-t2">
            <thead><tr>
                <th>{!! $sortLink('company', 'Company', $f, $natural, 'admin.sheet.companies.index') !!}</th>
                <th class="c">{!! $sortLink('open', 'In house', $f, $natural, 'admin.sheet.companies.index') !!}</th>
                <th class="c">{!! $sortLink('stays', 'Stays', $f, $natural, 'admin.sheet.companies.index') !!}</th>
                <th class="r">{!! $sortLink('billed', 'Billed', $f, $natural, 'admin.sheet.companies.index') !!}</th>
                <th style="min-width:130px">{!! $sortLink('paid', 'Paid', $f, $natural, 'admin.sheet.companies.index') !!}</th>
                <th class="r">{!! $sortLink('outstanding', 'Outstanding', $f, $natural, 'admin.sheet.companies.index') !!}</th>
                <th>{!! $sortLink('oldest', 'Oldest unpaid', $f, $natural, 'admin.sheet.companies.index') !!}</th>
                <th>{!! $sortLink('last_paid', 'Last payment', $f, $natural, 'admin.sheet.companies.index') !!}</th>
                <th></th>
            </tr></thead>
            <tbody>
            @foreach($rows as $r)
                @php $c = $r['company']; $s = $r['sum']; $pct = $s['billed'] > 0 ? min(100, round($s['paid'] / $s['billed'] * 100)) : 0; @endphp
                <tr>
                    <td><a href="{{ route('admin.sheet.companies.show', $c) }}" class="fw-semibold text-decoration-none" style="color:var(--ink)">{{ $c->name }}</a>
                        <div class="cs-small cs-muted">{{ $types[$c->invoice_type]['short'] ?? '' }}@if($c->contact_name) · {{ $c->contact_name }}@endif</div></td>
                    <td class="c">@if($s['open'])<span class="cs-pill green">{{ $s['open'] }}</span>@else<span class="cs-muted">–</span>@endif</td>
                    <td class="c">{{ $s['stays'] }}</td>
                    <td class="r">{{ $m($s['billed']) }}</td>
                    <td><div class="d-flex justify-content-between cs-small"><span>{{ $m($s['paid']) }}</span><span class="cs-muted">{{ $pct }}%</span></div><div class="hbar mt-1"><i style="width:{{ $pct }}%"></i></div></td>
                    <td class="r fw-bold" style="color:{{ $dueColor($s['outstanding']) }}">{{ $s['outstanding'] > 0.004 ? $m($s['outstanding']) : ($s['credit'] > 0.004 ? '+' . $m($s['credit']) . ' credit' : 'Settled') }}
                        @if($s['overdue'] > 0.004)<div class="cs-small" style="color:#B91C1C;font-weight:500">{{ $m($s['overdue']) }} overdue</div>@endif</td>
                    <td class="cs-small">@if($s['outstanding'] > 0.004 && $s['oldest_from']){{ $s['oldest_from']->format('d/m/Y') }}@if($s['oldest_age'])<span class="cs-muted"> · {{ $s['oldest_age'] }} days ago</span>@else<span class="cs-muted"> · in house</span>@endif @else<span class="cs-muted">–</span>@endif</td>
                    <td class="cs-small">{{ $s['last_paid']?->format('d/m/Y') ?? '–' }}</td>
                    <td class="r"><a href="{{ route('admin.sheet.companies.show', $c) }}" class="cs-btn sm">Statement</a></td>
                </tr>
            @endforeach
            </tbody>
            <tfoot><tr><td class="fw-semibold">{{ $totals['companies'] }} {{ $totals['companies'] === 1 ? 'company' : 'companies' }}</td><td class="c fw-semibold">{{ $totals['open'] }}</td><td></td><td class="r fw-semibold">{{ $m($totals['billed']) }}</td><td class="fw-semibold">{{ $m($totals['paid']) }}</td><td class="r fw-bold">{{ $m($totals['outstanding']) }}</td><td colspan="3"></td></tr></tfoot>
        </table></div>
        @if($rows->hasPages())<div class="p-3">{{ $rows->links() }}</div>@endif
        @endif
    </div>
</div>
@endsection
