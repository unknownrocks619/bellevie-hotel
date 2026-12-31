{{--
    One list of payments with totals, filters, sorting and paging. Used by the Transactions menu and by the Payments tab of a
    company statement. Needs the `cs` styles (admin.sheet._ui and _company-ui) on the page.
    Vars: $f, $rows (paginator of App\Services\Transactions rows), $summary, $applied, $currency, $methods, $periods, $filtered,
          $route + $routeArgs (this page), $hidden (name => value inputs kept by the filter form),
          $companies / $users (filter lists; $companies is null when the company is fixed), $allowDelete, $csvUrl (or null).
--}}
@php
    $me = auth()->user();
    $m = fn ($v) => number_format((float) $v, 2);
    $k = fn ($v) => $currency . number_format((float) $v, 0);
    $natural = collect(\App\Services\Transactions::SORTS)->map(fn ($s) => $s[1])->all();
    $sortLink = fn (string $key, string $label) => \App\Support\SheetUi::sortLink($key, $label, $f, $natural, $route, $routeArgs);
    $src = \App\Services\Transactions::SOURCES;
    $maxMonth = max(1, $summary['months']->max('total') ?? 1);
    $maxMethod = max(1, $summary['methods']->max('total') ?? 1);
    $maxSource = max(1, $summary['sources']->max('total') ?? 1);
    $icons = collect(\App\Models\BookingPayment::METHODS)->map(fn ($x) => $x['icon']);
    $withProof = $summary['n'] - $summary['no_proof'];
@endphp

<div class="cs-card"><div class="cs-kpis k5">
    <div class="cs-kpi"><div class="l"><i class="bi bi-cash-coin"></i>Received</div><div class="v">{{ $currency }}{{ $m($summary['total']) }}</div><div class="t">{{ $filtered ? 'in the list below' : 'all payments recorded' }}</div></div>
    <div class="cs-kpi"><div class="l"><i class="bi bi-receipt-cutoff"></i>Payments</div><div class="v">{{ number_format($summary['n']) }}</div><div class="t">transactions</div></div>
    <div class="cs-kpi"><div class="l"><i class="bi bi-calculator"></i>Average</div><div class="v">{{ $currency }}{{ $m($summary['average']) }}</div><div class="t">per payment</div></div>
    <div class="cs-kpi"><div class="l"><i class="bi bi-arrow-up-right-circle"></i>Largest</div><div class="v">{{ $currency }}{{ $m($summary['largest']) }}</div><div class="t">single payment</div></div>
    <div class="cs-kpi {{ $summary['no_proof'] > 0 ? 'warn' : '' }}"><div class="l"><i class="bi bi-paperclip"></i>Without proof</div><div class="v">{{ number_format($summary['no_proof']) }}</div><div class="t">{{ $summary['n'] ? round($withProof / $summary['n'] * 100) : 0 }}% have a file attached</div></div>
</div></div>

@if($summary['n'] > 0)
<div class="ins mb-3">
    <div class="cs-card"><div class="cs-h"><h2><i class="bi bi-wallet2"></i>By method</h2></div><div class="ins-b">
        @foreach($summary['methods'] as $x)
            <a href="{{ route($route, $routeArgs + array_merge(request()->except(['page', 'restore']), ['method' => $x['key']])) }}" class="d-block text-decoration-none mb-2" style="color:inherit" title="Show only {{ \App\Services\Transactions::methodLabel($x['key']) }}">
                <div class="d-flex justify-content-between cs-small"><span><i class="bi {{ $icons[$x['key']] ?? 'bi-wallet2' }} me-1"></i>{{ \App\Services\Transactions::methodLabel($x['key']) }} <span class="cs-muted">· {{ $x['n'] }}</span></span><b>{{ $k($x['total']) }}</b></div>
                <div class="hbar mt-1"><i style="width:{{ $x['total'] / $maxMethod * 100 }}%"></i></div>
            </a>
        @endforeach
    </div></div>
    <div class="cs-card"><div class="cs-h"><h2><i class="bi bi-diagram-3"></i>Where it was recorded</h2></div><div class="ins-b">
        @foreach($summary['sources'] as $x)
            <a href="{{ route($route, $routeArgs + array_merge(request()->except(['page', 'restore']), ['source' => $x['key']])) }}" class="d-block text-decoration-none mb-2" style="color:inherit" title="Show only {{ \App\Services\Transactions::sourceLabel($x['key']) }}">
                <div class="d-flex justify-content-between cs-small"><span><i class="bi {{ $src[$x['key']]['icon'] ?? 'bi-dot' }} me-1" style="color:{{ $src[$x['key']]['color'] ?? '#6B7280' }}"></i>{{ \App\Services\Transactions::sourceLabel($x['key']) }} <span class="cs-muted">· {{ $x['n'] }}</span></span><b>{{ $k($x['total']) }}</b></div>
                <div class="hbar mt-1"><i style="width:{{ $x['total'] / $maxSource * 100 }}%;background:{{ $src[$x['key']]['color'] ?? 'var(--gold)' }}"></i></div>
            </a>
        @endforeach
    </div></div>
    <div class="cs-card"><div class="cs-h"><h2><i class="bi bi-graph-up"></i>By month</h2></div><div class="ins-b">
        <div class="mini">@foreach($summary['months'] as $x)<div title="{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $x['key'])->format('F Y') }}: {{ $k($x['total']) }} in {{ $x['n'] }} payments"><i style="height:{{ $x['total'] / $maxMonth * 70 }}px"></i>{{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $x['key'])->format('M') }}</div>@endforeach</div>
        <div class="cs-small cs-muted mt-2">Last {{ $summary['months']->count() }} {{ $summary['months']->count() === 1 ? 'month' : 'months' }} with payments in this list.</div>
    </div></div>
</div>
@endif

<div class="cs-card">
    <div class="cp-tabs">
        @php $quick = ['' => 'All', 'booking' => 'Bookings', 'lead' => 'Leads', 'sheet_guest' => 'Sheet guests', 'sheet_company' => 'Sheet companies']; @endphp
        @foreach($quick as $key => $label)
            <a href="{{ route($route, $routeArgs + array_merge(request()->except(['page', 'restore', 'source']), $key === '' ? [] : ['source' => $key])) }}" class="cp-tab {{ $f['source'] === $key ? 'on' : '' }}">{{ $label }}</a>
        @endforeach
        <span class="ms-auto d-flex gap-2">
            @if($csvUrl ?? null)<a href="{{ $csvUrl }}" class="cs-btn sm" style="height:30px"><i class="bi bi-filetype-csv"></i>CSV</a>@endif
        </span>
    </div>
    <form data-ajax-list method="GET" action="{{ route($route, $routeArgs) }}" class="cp-fil">
        @foreach($hidden ?? [] as $hk => $hv)<input type="hidden" name="{{ $hk }}" value="{{ $hv }}">@endforeach
        <input type="hidden" name="source" value="{{ $f['source'] }}"><input type="hidden" name="sort" value="{{ $f['sort'] }}"><input type="hidden" name="dir" value="{{ $f['dir'] }}">
        <div style="flex:1 1 220px"><label for="txQ">Search</label><input id="txQ" name="q" value="{{ $f['q'] }}" class="form-control" placeholder="Reference, name, booking, company, invoice…"></div>
        <div><label>Method</label><select name="method" class="form-select" onchange="this.form.submit()"><option value="">All</option>@foreach($methods as $mk => $ml)<option value="{{ $mk }}" @selected($f['method'] === $mk)>{{ $ml }}</option>@endforeach</select></div>
        <div><label>Received</label><select name="period" class="form-select" onchange="this.form.submit()"><option value="">Any time</option>@foreach($periods as $pk => $pl)<option value="{{ $pk }}" @selected($f['period'] === (string) $pk)>{{ $pl }}</option>@endforeach</select></div>
        <div><label>From</label><input type="date" name="from" value="{{ $f['from'] }}" class="form-control" onchange="this.form.submit()"></div>
        <div><label>To</label><input type="date" name="to" value="{{ $f['to'] }}" class="form-control" onchange="this.form.submit()"></div>
        @if($companies ?? null)<div><label>Company</label><select name="company" class="form-select" onchange="this.form.submit()"><option value="">All</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected($f['company'] === (string) $c->id)>{{ $c->name }}</option>@endforeach</select></div>@endif
        <div><label>Min</label><input type="number" step="0.01" min="0" name="min" value="{{ $f['min'] }}" class="form-control" style="width:96px"></div>
        <div><label>Max</label><input type="number" step="0.01" min="0" name="max" value="{{ $f['max'] }}" class="form-control" style="width:96px"></div>
        <div><label>Proof</label><select name="proof" class="form-select" onchange="this.form.submit()"><option value="">Any</option><option value="has" @selected($f['proof'] === 'has')>Has a file</option><option value="missing" @selected($f['proof'] === 'missing')>No file</option></select></div>
        <div><label>Invoice</label><select name="invoice" class="form-select" onchange="this.form.submit()"><option value="">Any</option><option value="against" @selected($f['invoice'] === 'against')>Against an invoice</option><option value="general" @selected($f['invoice'] === 'general')>Not against one (sheet)</option></select></div>
        @if(($users ?? collect())->isNotEmpty())<div><label>Recorded by</label><select name="by" class="form-select" onchange="this.form.submit()"><option value="">Anyone</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected($f['by'] === (string) $u->id)>{{ $u->name }}</option>@endforeach</select></div>@endif
        <button class="cs-btn dark" style="height:34px"><i class="bi bi-search"></i>Apply</button>
        @if($filtered)<a href="{{ route($route, $routeArgs) }}" class="cs-btn" style="height:34px">Clear</a>@endif
    </form>

    @if($rows->isEmpty())
        <div class="cs-empty"><div class="ic"><i class="bi bi-cash-coin"></i></div><h3>{{ $filtered ? 'No payments match these filters' : 'No payments recorded yet' }}</h3><div>{{ $filtered ? 'Change or clear the filters to see more.' : 'Payments recorded on bookings, leads and the daily sheet appear here.' }}</div></div>
    @else
    <div style="overflow-x:auto;"><table class="cs-t2" style="min-width:1100px;">
        <thead><tr>
            <th>{!! $sortLink('date', 'Date') !!}</th><th>{!! $sortLink('source', 'Recorded on') !!}</th><th>{!! $sortLink('party', 'Who') !!}</th>
            @if($companies ?? null)<th>{!! $sortLink('company', 'Company') !!}</th>@endif
            <th>{!! $sortLink('method', 'Method') !!}</th><th>{!! $sortLink('reference', 'Reference') !!}</th><th>Invoice</th>
            <th class="r">{!! $sortLink('amount', 'Amount') !!}</th><th>{!! $sortLink('by', 'Recorded by') !!}</th><th class="r"></th>
        </tr></thead>
        <tbody>
        @foreach($rows as $r)
            @php
                [$url, $perm] = \App\Services\Transactions::origin($r);
                $linked = $url !== '#' && $me->canRoute($perm);
                $proof = \App\Services\Transactions::proof($r);
                $del = ($allowDelete ?? false) ? \App\Services\Transactions::deleteTarget($r) : null;
                $edit = ($allowDelete ?? false) && $r->amount > 0 ? \App\Services\Transactions::editTarget($r) : null;   // a refund is not edited
                $names = $applied[$r->id] ?? [];
                $s = $src[$r->kind] ?? ['label' => $r->kind, 'icon' => 'bi-dot', 'color' => '#6B7280'];
            @endphp
            <tr>
                <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($r->paid_on)->format('d/m/Y') }}</td>
                <td><span class="cs-small fw-semibold" style="color:{{ $s['color'] }}"><i class="bi {{ $s['icon'] }} me-1"></i>{{ $s['label'] }}</span>
                    @if($r->from_sheet)<span class="cs-pill ms-1" title="Brought in by the Google Sheet sync">Google Sheet</span>@endif</td>
                <td>@if($linked)<a href="{{ $url }}" class="fw-semibold text-decoration-none" style="color:var(--ink)">{{ $r->party ?: '—' }}</a>@else<span class="fw-semibold">{{ $r->party ?: '—' }}</span>@endif
                    <div class="cs-small cs-muted">{{ $r->party_ref }}</div>
                    @if($names)<div class="cs-small cs-muted" title="{{ collect($names)->map(fn ($n) => $n['name'] . ' (' . number_format($n['amount'], 2) . ')')->implode(', ') }}">for {{ collect($names)->pluck('name')->take(3)->implode(', ') }}@if(count($names) > 3) +{{ count($names) - 3 }}@endif</div>@endif</td>
                @if($companies ?? null)<td>@if($r->company_name)@if($me->canRoute('admin.sheet.companies.show'))<a href="{{ route('admin.sheet.companies.show', $r->company_id) }}" class="text-decoration-none" style="color:var(--ink2)">{{ $r->company_name }}</a>@else{{ $r->company_name }}@endif @else<span class="cs-muted">–</span>@endif</td>@endif
                @php $last4 = $r->method === 'card' ? (json_decode((string) ($r->details ?? ''), true)['last4'] ?? null) : null; @endphp
                <td class="text-nowrap"><i class="bi {{ $icons[$r->method] ?? 'bi-wallet2' }} me-1 cs-muted"></i>{{ \App\Services\Transactions::methodLabel($r->method) }}@if(is_string($last4) && preg_match('/^\d{4}$/', $last4)) <span class="cs-muted" title="Last 4 digits of the card">•••• {{ $last4 }}</span>@endif</td>
                <td>{{ $r->reference ?: '–' }}@if($r->bank_name || $r->account_holder)<div class="cs-small cs-muted">{{ collect([$r->bank_name, $r->account_holder])->filter()->implode(' · ') }}</div>@endif</td>
                <td>@if($r->invoice_number)<span class="cs-pill navy"><i class="bi bi-receipt"></i>{{ $r->invoice_number }}</span>@else<span class="cs-muted">–</span>@endif</td>
                <td class="r fw-bold" style="color:#15803D">{{ $currency }}{{ $m($r->amount) }}</td>
                <td class="cs-small">{{ $r->by_name ?? ($r->from_sheet ? 'Google Sheet' : '—') }}<div class="cs-muted">{{ $r->created_at ? \Illuminate\Support\Carbon::parse($r->created_at)->format('d/m/Y H:i') : '' }}</div></td>
                <td class="r text-nowrap">
                    @if($proof && $me->canRoute($proof[1]))<a href="{{ $proof[0] }}" target="_blank" class="cs-btn sm icon" title="Open the proof" aria-label="Open the proof"><i class="bi bi-paperclip"></i></a>
                    @elseif(!$r->has_proof)<span class="cs-muted cs-small" title="No file attached">no file</span>@endif
                    @if($edit && $me->canRoute($edit[1]))<a href="{{ $edit[0] }}" class="cs-btn sm icon" title="Edit payment" aria-label="Edit payment"><i class="bi bi-pencil"></i></a>@endif
                    @if($del && $me->canRoute($del[1]))
                        <form method="POST" action="{{ $del[0] }}" class="d-inline" data-confirm="Remove this {{ $currency }}{{ $m($r->amount) }} payment{{ $r->invoice_number ? ' recorded against ' . $r->invoice_number : '' }}? The amount is taken back off what has been paid."><button class="cs-btn sm icon danger" title="Remove payment" aria-label="Remove payment"><i class="bi bi-trash"></i></button>@csrf @method('DELETE')</form>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr><td colspan="{{ ($companies ?? null) ? 7 : 6 }}" class="fw-semibold">{{ number_format($summary['n']) }} {{ $summary['n'] === 1 ? 'payment' : 'payments' }}@if($rows->total() > $rows->count()) <span class="cs-muted fw-normal">· {{ $rows->count() }} on this page</span>@endif</td><td class="r fw-bold">{{ $currency }}{{ $m($summary['total']) }}</td><td colspan="2"></td></tr></tfoot>
    </table></div>
    @if($rows->hasPages())<div class="p-3">{{ $rows->links() }}</div>@endif
    @endif
</div>
