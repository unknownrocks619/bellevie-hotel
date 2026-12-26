{{-- Account page: the name, badges and buttons go to the page header; the five figures stay here. Needs $company, $i (insights), $fmt, $me, $tabUrl. --}}
@php
    [$finLabel, $finFg, $finBg] = $company->financialStyle();
    $where = collect([$company->city, $company->country])->filter()->join(', ');
    $contact = collect([$company->contact_name ? 'Contact: ' . $company->contact_name : null, $company->phone])->filter()->join(' · ');
@endphp
<section class="fx-card">
    @section('page-heading', $company->name)
@section('page-sub')
    {{ collect([$where, $contact])->filter()->join(' · ') ?: ($company->legal_name ?: 'No address or contact yet') }}
@endsection
@section('page-badges')
<div class="ph-scope fx">
    @if($company->is_active)<span class="fx-pill" style="background:#ECFDF3;color:#15803D;"><i class="d"></i>Active account</span>
    @else<span class="fx-pill" style="background:#F3F4F6;color:#4B5563;"><i class="d"></i>Inactive</span>@endif
    <span class="fx-pill" style="background:{{ $finBg }};color:{{ $finFg }};" title="Client financial status"><i class="d"></i>{{ $finLabel }}</span>
    @if($company->tax_exempt)<span class="fx-tag"><i class="bi bi-patch-check"></i>{{ $taxLabel }} exempt</span>@endif
    @if($company->organizationTypeLabel())<span class="fx-tag" title="Organization type"><i class="bi bi-diagram-3"></i>{{ $company->organizationTypeLabel() }}</span>@endif
    <span class="fx-tag"><i class="bi bi-collection"></i>{{ $company->typeLabel() }}@if($company->collates() && $company->collate_day) · due day {{ $company->collate_day }}@endif</span>
</div>
@endsection
@section('page-actions')
<div class="ph-scope fx">
    @canroute('admin.leads.create')<a href="{{ route('admin.leads.create', ['company' => $company->id]) }}" class="fx-btn"><i class="bi bi-person-plus"></i>New lead</a>@endcanroute
    <a href="{{ $tabUrl('details') }}" class="fx-btn gold"><i class="bi bi-pencil"></i>Edit details</a>
</div>
@endsection
    <div class="fx-kpis">
        <div class="fx-kpi"><div class="l"><i class="bi bi-cash-coin"></i>Revenue this year</div><div class="v">{{ $fmt($i['revenue_year']) }}</div><div class="t">checked-out stays</div></div>
        <div class="fx-kpi {{ $i['balance'] > 0 ? 'warn' : '' }}"><div class="l"><i class="bi bi-wallet2"></i>Balance due</div><div class="v">{{ $fmt($i['balance']) }}</div><div class="t">{{ $i['unpaid_stays'] }} {{ \Illuminate\Support\Str::plural('stay', $i['unpaid_stays']) }} not fully paid</div></div>
        <div class="fx-kpi"><div class="l"><i class="bi bi-calendar-check"></i>Stays</div><div class="v">{{ $i['stays_month'] }}</div><div class="t">this month · {{ $i['stays_year'] }} this year</div></div>
        <div class="fx-kpi {{ $i['not_invoiced'] ? 'warn' : '' }}"><div class="l"><i class="bi bi-inboxes"></i>Waiting</div><div class="v">{{ $i['queued']->count() }}</div><div class="t">queued · {{ $i['not_invoiced'] }} checked out, not invoiced or queued</div></div>
        <div class="fx-kpi"><div class="l"><i class="bi bi-clock-history"></i>Last stay</div><div class="v">{{ $i['last_stay'] ? $i['last_stay']->diffForHumans() : '—' }}</div><div class="t">{{ $i['last_stay'] ? $i['last_stay']->format('d M Y') : 'no stay yet' }}</div></div>
    </div>
</section>
