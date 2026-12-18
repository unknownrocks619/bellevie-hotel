@extends('layouts.admin')
@section('page-title', 'Companies')
@section('content')
@include('admin.invoices._ui')
@php
    use App\Models\Company;
    $me = auth()->user();
    $fmt = fn ($v) => $currency . ' ' . number_format((float) $v, 2);
    $type = request('type');
    $status = request('status');
@endphp

<div class="fx">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div class="fx-sub">Client companies stays are billed to, and how each one is invoiced.</div>
        <div class="d-flex gap-2">
            @canroute('admin.invoices.index')<a href="{{ route('admin.invoices.index', ['restore' => 1]) }}" class="fx-btn"><i class="bi bi-receipt"></i>Invoices</a>@endcanroute
            @canroute('admin.companies.create')<a href="{{ route('admin.companies.create') }}" class="fx-btn gold"><i class="bi bi-plus-lg"></i>New company</a>@endcanroute
        </div>
    </div>

    @if($alerts->isNotEmpty())
        <div class="fx-alerts">
            @foreach($alerts as $a)
                @php $c = $a['company']; $s = $a['status']; @endphp
                <div class="fx-alert {{ $s['state'] }}">
                    <i class="bi {{ $s['state'] === 'overdue' ? 'bi-exclamation-octagon' : 'bi-hourglass-split' }} i"></i>
                    <div style="flex:1;min-width:0;">
                        <b>{{ $c->name }}</b> · collated invoice {{ $s['state'] === 'overdue' ? 'overdue' : 'due' }}
                        <div class="fx-small">{{ $s['count'] }} {{ \Illuminate\Support\Str::plural('stay', $s['count']) }} up to {{ $s['to']->format('M Y') }} not collated yet @if($s['due']) · due {{ $s['due']->format('d M') }}@endif</div>
                    </div>
                    @canroute('admin.invoices.collate')<a href="{{ route('admin.invoices.index', ['collate' => $c->id]) }}" class="fx-btn sm">Collate now</a>@endcanroute
                </div>
            @endforeach
        </div>
    @endif

    <nav class="fx-tabs" aria-label="Company views">
        <a href="{{ route('admin.companies.index', array_filter(['search' => request('search'), 'status' => $status])) }}" class="{{ !$type ? 'on' : '' }}">All<span class="n">{{ $totals['all'] }}</span></a>
        @foreach(Company::INVOICE_TYPES as $k => $t)
            <a href="{{ route('admin.companies.index', array_filter(['type' => $k, 'search' => request('search'), 'status' => $status])) }}" class="{{ $type === $k ? 'on' : '' }}">{{ $t['short'] }}</a>
        @endforeach
    </nav>

    <form method="GET" class="fx-filters">
        @if($type)<input type="hidden" name="type" value="{{ $type }}">@endif
        <div class="fx-search"><i class="bi bi-search"></i><input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Name, legal name or tax number"></div>
        <select name="status" class="form-select {{ $status ? 'on' : '' }}" onchange="this.form.submit()" aria-label="Status">
            <option value="">Active</option>
            <option value="inactive" @selected($status === 'inactive')>Inactive</option>
            <option value="all" @selected($status === 'all')>All</option>
        </select>
        @if(request()->hasAny(['search', 'status', 'type']))<a href="{{ route('admin.companies.index') }}" class="fx-btn sm">Clear</a>@endif
    </form>

    <div class="fx-card">
        <div class="table-responsive">
            <table class="fx-table">
                <thead><tr><th>Company</th><th>Invoicing</th><th class="num">Stays this month</th><th class="num">Balance due</th><th>Collation</th><th></th></tr></thead>
                <tbody>
                @forelse($companies as $c)
                    @php $s = $statuses[$c->id] ?? null; $bal = $balances[$c->id] ?? 0; @endphp
                    <tr @canroute('admin.companies.edit') data-href="{{ route('admin.companies.edit', $c) }}" @endcanroute class="{{ $c->is_active ? '' : 'gone' }}">
                        <td>
                            <div class="fx-name">{{ $c->name }}@if($c->financial_status !== 'ok') @php [$finL, $finF, $finB] = $c->financialStyle(); @endphp <span class="fx-pill ms-1" style="background:{{ $finB }};color:{{ $finF }};" title="Client financial status">{{ $finL }}</span>@endif</div>
                            <div class="fx-small fx-muted">{{ collect([$c->legal_name !== $c->name ? $c->legal_name : null, $c->tax_number ? \App\Models\Setting::vatLabel() . ' ' . $c->tax_number : null, $c->city])->filter()->join(' · ') ?: '—' }}</div>
                        </td>
                        <td><span class="fx-pill" style="background:{{ $c->collates() ? '#FBF6E6' : '#F3F4F6' }};color:{{ $c->collates() ? '#8A6D12' : '#4B5563' }};">{{ $c->typeLabel() }}</span>@unless($c->is_active)<span class="fx-tag ms-1">Inactive</span>@endunless</td>
                        <td class="num">{{ $c->month_bookings }}</td>
                        <td class="num {{ $bal > 0 ? 'fw-semibold' : 'fx-muted' }}" @if($bal > 0) style="color:#B45309;" @endif>{{ $bal > 0 ? $fmt($bal) : '—' }}</td>
                        <td>
                            @if(!$s)<span class="fx-muted fx-small">Not collated</span>
                            @else
                                @php $col = ['ok' => ['#ECFDF3', '#15803D', 'Up to date'], 'due' => ['#FEF5E7', '#B45309', 'Due'], 'overdue' => ['#FEF2F2', '#B91C1C', 'Overdue']][$s['state']]; @endphp
                                <span class="fx-pill" style="background:{{ $col[0] }};color:{{ $col[1] }};"><i class="d"></i>{{ $col[2] }}</span>
                                <div class="fx-small fx-muted mt-1">{{ $c->last_collated_until ? 'Collated to ' . $c->last_collated_until->format('M Y') : 'Never collated' }}@if($c->collate_day) · due by day {{ $c->collate_day }}@endif</div>
                            @endif
                        </td>
                        <td class="text-end" onclick="event.stopPropagation()">
                            @canroute('admin.companies.edit')<a href="{{ route('admin.companies.edit', $c) }}" class="fx-btn sm">Open</a>@endcanroute
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="fx-empty"><i class="bi bi-buildings"></i>No companies yet.@canroute('admin.companies.create') <a href="{{ route('admin.companies.create') }}">Add the first one</a>.@endcanroute</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($companies->hasPages())<div class="fx-foot">{{ $companies->links() }}</div>@endif
    </div>
</div>
<script>
document.querySelectorAll('.fx-table tr[data-href]').forEach(tr => tr.addEventListener('click', e => { if (!e.target.closest('a,button,form')) location.href = tr.dataset.href; }));
</script>
@endsection
