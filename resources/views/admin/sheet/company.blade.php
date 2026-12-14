@extends('layouts.admin')
@section('page-title', $company->name . ' · Statement')
@section('content')
@include('admin.sheet._ui')
@include('admin.sheet._company-ui')
@php
    $me = auth()->user();
    $sortLink = fn (string $key, string $label, array $f, array $natural, string $route, array $args = []) => \App\Support\SheetUi::sortLink($key, $label, $f, $natural, $route, $args);
    $dueColor = fn ($v) => \App\Support\SheetUi::dueColor((float) $v);
    $m = fn ($v) => number_format((float) $v, 2);
    $k = fn ($v) => $currency . number_format((float) $v, 0);
    $canPay = $me->canRoute('admin.sheet.companies.payments.store');
    $canDelPay = $me->canRoute('admin.sheet.companies.payments.destroy');
    $canExport = $me->canRoute('admin.sheet.companies.csv');
    $canPrint = $me->canRoute('admin.sheet.companies.print');
    $natural = \App\Http\Controllers\Admin\Sheet\CompanyStatementController::STAY_SORTS;
    $isToday = $asOf->isSameDay(today());
    $owed = round($owing->sum(fn ($r) => $r['fig']['due']), 2);
    $bucketNames = array_keys($buckets);
    $bucketTotal = array_sum($sum['buckets']);
    $keep = request()->except(['page', 'restore']);
    $tabUrl = fn ($s) => route('admin.sheet.companies.show', [$company] + array_merge($keep, ['status' => $s]));
    $filtered = $f['q'] !== '' || $f['building'] !== '' || $f['from'] !== '' || $f['to'] !== '' || $f['status'] !== 'unsettled' || !$isToday;
    $maxCollected = max(1, collect($collected)->max('amount'));
    $pct = $sum['billed'] > 0 ? min(100, round($sum['paid'] / $sum['billed'] * 100)) : 0;
    $type = \App\Models\Company::INVOICE_TYPES[$company->invoice_type] ?? null;
@endphp
<div class="cs">
    <div class="cs-crumb"><a href="{{ route('admin.sheet.index') }}">Daily Sheet</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><a href="{{ route('admin.sheet.companies.index') }}">Company statements</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><span>{{ $company->name }}</span></div>
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <h1 class="cs-title">{{ $company->name }}@if($type)<span class="cs-pill gold">{{ $type['short'] }}</span>@endif @if(!$company->is_active)<span class="cs-pill">Inactive</span>@endif</h1>
            <div class="cs-sub mt-1">Statement as of {{ $asOf->format('d F Y') }}@if($company->legal_name && $company->legal_name !== $company->name) · {{ $company->legal_name }}@endif</div>
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <a href="{{ route('admin.sheet.companies.index', ['restore' => 1]) }}" class="cs-btn"><i class="bi bi-arrow-left"></i>Back</a>
            @if($canExport)<a href="{{ route('admin.sheet.companies.csv', [$company] + $keep) }}" class="cs-btn"><i class="bi bi-filetype-csv"></i>CSV</a>@endif
            @if($canPrint)<a href="{{ route('admin.sheet.companies.print', [$company] + $keep) }}" target="_blank" class="cs-btn"><i class="bi bi-printer"></i>Print statement</a>@endif
            @if($canPay && $isToday && $owed > 0.004)<button type="button" class="cs-btn gold" id="cpPayAll" data-bs-toggle="modal" data-bs-target="#paymentModal"><i class="bi bi-cash-coin"></i>Record payment</button>@endif
        </div>
    </div>

    <div class="cs-card"><div class="cs-kpis k6">
        <div class="cs-kpi"><div class="l"><i class="bi bi-receipt"></i>Billed</div><div class="v">{{ $k($sum['billed']) }}</div><div class="t">Room {{ $k($sum['room']) }} · extras {{ $k($sum['extras']) }}</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-cash-coin"></i>Paid</div><div class="v">{{ $k($sum['paid']) }}</div><div class="t">{{ $pct }}% of billed</div></div>
        <div class="cs-kpi {{ $sum['outstanding'] > 0 ? 'warn' : '' }}"><div class="l"><i class="bi bi-hourglass-split"></i>Outstanding</div><div class="v">{{ $k($sum['outstanding']) }}</div><div class="t">{{ $sum['owing_stays'] }} {{ $sum['owing_stays'] === 1 ? 'stay' : 'stays' }}</div></div>
        <div class="cs-kpi {{ $sum['overdue'] > 0 ? 'bad' : '' }}"><div class="l"><i class="bi bi-exclamation-triangle"></i>Overdue</div><div class="v">{{ $k($sum['overdue']) }}</div><div class="t">@if($sum['oldest_age'])oldest left {{ $sum['oldest_age'] }} days ago @else nothing late @endif</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-door-open"></i>In house now</div><div class="v">{{ $sum['open'] }}</div><div class="t">{{ $sum['stays'] }} stays in all</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-calendar-check"></i>Last payment</div><div class="v" style="font-size:1.05rem">{{ $sum['last_paid']?->format('d M Y') ?? 'None yet' }}</div><div class="t">@if($sum['credit'] > 0.004){{ $k($sum['credit']) }} in credit @else {{ $payments->count() }} recorded @endif</div></div>
    </div></div>

    <div class="ins mb-3">
        <div class="cs-card"><div class="cs-h"><h2><i class="bi bi-person-lines-fill"></i>Company</h2></div><div class="ins-b"><dl class="kv">
            @if($company->contact_name)<dt>Contact</dt><dd>{{ $company->contact_name }}</dd>@endif
            @if($company->email)<dt>Email</dt><dd>{{ $company->email }}</dd>@endif
            @if($company->phone)<dt>Phone</dt><dd>{{ $company->phone }}</dd>@endif
            @if($company->tax_number)<dt>Tax number</dt><dd>{{ $company->tax_number }}</dd>@endif
            @if($company->address || $company->city)<dt>Address</dt><dd>{{ collect([$company->address, $company->city, $company->country])->filter()->implode(', ') }}</dd>@endif
            <dt>Invoicing</dt><dd>{{ $type['label'] ?? '–' }}@if($company->tax_exempt) · <span class="cs-pill blue">Tax exempt</span>@endif</dd>
            @if($company->contract_amount)<dt>Contract</dt><dd>{{ $currency }}{{ $m($company->contract_amount) }} <span class="cs-muted">({{ round($sum['billed'] / max(0.01, $company->contract_amount) * 100) }}% used)</span></dd>@endif
            @if($me->canRoute('admin.companies.edit'))<dt>Records</dt><dd><a href="{{ route('admin.companies.edit', $company) }}" class="text-decoration-none">Open company record</a></dd>@endif
        </dl></div></div>
        <div class="cs-card"><div class="cs-h"><h2><i class="bi bi-hourglass-split"></i>How old is what is owed</h2></div><div class="ins-b">
            @if($bucketTotal > 0.004)
                <div class="age">@foreach($bucketNames as $i => $b)@if($sum['buckets'][$b] > 0.004)<i class="age-{{ $i }}" style="width:{{ $sum['buckets'][$b] / $bucketTotal * 100 }}%" title="{{ $buckets[$b] }}: {{ $k($sum['buckets'][$b]) }}"></i>@endif @endforeach</div>
                <div class="age-key">@foreach($bucketNames as $i => $b)<span style="--c:{{ ['#60A5FA', '#FBBF24', '#FB923C', '#F87171', '#B91C1C'][$i] }}">{{ $buckets[$b] }} <b>{{ $k($sum['buckets'][$b]) }}</b></span>@endforeach</div>
            @else<div class="cs-muted">Nothing is owed{{ $sum['credit'] > 0.004 ? ', and ' . $k($sum['credit']) . ' is in credit' : '' }}.</div>@endif
        </div></div>
        <div class="cs-card"><div class="cs-h"><h2><i class="bi bi-graph-up"></i>Payments received, last 12 months</h2></div><div class="ins-b">
            <div class="mini">@foreach($collected as $c)<div title="{{ $c['month'] }}: {{ $k($c['amount']) }} in {{ $c['count'] }} payments"><i style="height:{{ $c['amount'] / $maxCollected * 70 }}px"></i>{{ mb_substr($c['label'], 0, 1) }}</div>@endforeach</div>
            <div class="cs-small cs-muted mt-2">Total {{ $k(collect($collected)->sum('amount')) }} in {{ collect($collected)->sum('count') }} payments.</div>
        </div></div>
    </div>

    <div class="cs-card">
        <div class="cp-tabs">
            @foreach($statuses as $key => $label)<a href="{{ $tabUrl($key) }}" class="cp-tab {{ $f['status'] === $key ? 'on' : '' }}">{{ $label }} <b>{{ $counts[$key] }}</b></a>@endforeach
        </div>
        <form method="GET" action="{{ route('admin.sheet.companies.show', $company) }}" class="cp-fil">
            <input type="hidden" name="status" value="{{ $f['status'] }}"><input type="hidden" name="sort" value="{{ $f['sort'] }}"><input type="hidden" name="dir" value="{{ $f['dir'] }}">
            <div style="flex:1 1 200px"><label for="cpQ">Search</label><input id="cpQ" name="q" value="{{ $f['q'] }}" class="form-control" placeholder="Guest, room or facture"></div>
            <div><label>Building</label><select name="building" class="form-select" onchange="this.form.submit()"><option value="">All</option>@foreach($buildings as $b)<option value="{{ $b->id }}" @selected($f['building'] === (string) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
            <div><label>Arrived from</label><input type="date" name="from" value="{{ $f['from'] }}" class="form-control" onchange="this.form.submit()"></div>
            <div><label>Arrived to</label><input type="date" name="to" value="{{ $f['to'] }}" class="form-control" onchange="this.form.submit()"></div>
            <div><label>As of</label><input type="date" name="date" value="{{ $asOf->toDateString() }}" max="{{ today()->toDateString() }}" class="form-control" onchange="this.form.submit()"></div>
            <button class="cs-btn dark" style="height:34px"><i class="bi bi-search"></i>Apply</button>
            @if($filtered)<a href="{{ route('admin.sheet.companies.show', $company) }}" class="cs-btn" style="height:34px">Clear</a>@endif
        </form>

        @if($canPay && $isToday)
        <div id="cpSelBar" class="d-none align-items-center justify-content-between gap-3 px-3 py-2" style="background:#FFFBEB;border-top:1px solid var(--line);border-bottom:1px solid var(--line);">
            <span class="cs-small"><b id="cpSelN">0</b> stays selected · owed <b id="cpSelDue">0.00</b></span>
            <button type="button" class="cs-btn gold sm" id="cpPaySel"><i class="bi bi-cash-coin"></i>Record payment for selected</button>
        </div>
        @endif

        @if($rows->isEmpty())
            <div class="cs-empty"><div class="ic"><i class="bi bi-check2-circle"></i></div><h3>{{ $f['status'] === 'unsettled' && !$filtered ? 'Nothing outstanding' : 'No stays match' }}</h3><div>{{ $f['status'] === 'unsettled' ? 'Everything of ' . $company->name . ' is settled. Choose “All stays” to see them.' : 'Change the status or clear the filters.' }}</div></div>
        @else
        <div style="overflow-x:auto;"><table class="cs-t2">
            <thead><tr>
                @if($canPay && $isToday)<th style="width:34px"></th>@endif
                <th>{!! $sortLink('guest', 'Guest', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th>{!! $sortLink('room', 'Room', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th>{!! $sortLink('from', 'From', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th>{!! $sortLink('to', 'To', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th class="c">{!! $sortLink('days', 'Days', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th class="r">{!! $sortLink('rate', 'Rate', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th class="r">{!! $sortLink('billed', 'Billed', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th class="r">{!! $sortLink('paid', 'Paid', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th class="r">{!! $sortLink('due', 'Due', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th>{!! $sortLink('age', 'Age', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th>Factures</th>
            </tr></thead>
            <tbody>
            @foreach($rows as $r)
                @php $s = $r['stay']; $fg = $r['fig']; @endphp
                <tr data-stay="{{ $s->id }}" data-due="{{ $fg['due'] > 0.004 ? round($fg['due'], 2) : 0 }}">
                    @if($canPay && $isToday)<td>@if($fg['due'] > 0.004)<input type="checkbox" class="form-check-input cp-pick" aria-label="Select {{ $s->guest_name }}">@endif</td>@endif
                    <td class="fw-semibold">{{ $s->guest_name }}@if($s->status === 'in_house')<span class="cs-pill green ms-2">In house</span>@endif</td>
                    <td>{{ $s->room->number }} <span class="cs-muted">{{ $s->room->building->tabLabel() }}</span></td>
                    <td>{{ $s->arrival_date->format('d/m/Y') }}</td><td>{{ $s->countedUntil($asOf)->format('d/m/Y') }}</td>
                    <td class="c">{{ $fg['days'] }}</td><td class="r">{{ $m($s->rate) }}</td>
                    <td class="r">{{ $m($fg['total']) }}@if($fg['charges'] > 0.004)<div class="cs-small cs-muted">incl. {{ $m($fg['charges']) }} extras</div>@endif</td>
                    <td class="r">{{ $m($fg['paid']) }}</td>
                    <td class="r fw-bold" style="color:{{ $dueColor($fg['due']) }}">{{ $m($fg['due']) }}</td>
                    <td class="cs-small">@if($r['state'] === 'overdue')<span class="cs-pill red">{{ $r['age'] }} days</span>@elseif($r['age'] !== null && $r['stay']->status !== 'in_house'){{ $r['age'] }} days @elseif($r['state'] === 'credit')<span class="cs-pill blue">Credit</span>@elseif($r['state'] === 'settled')<span class="cs-pill green">Settled</span>@else<span class="cs-muted">–</span>@endif</td>
                    <td class="cs-small">{{ $s->factures->pluck('number')->implode(' · ') }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot><tr><td colspan="{{ ($canPay && $isToday) ? 7 : 6 }}" class="fw-semibold">{{ $shown['stays'] }} {{ $shown['stays'] === 1 ? 'stay' : 'stays' }} shown</td><td class="r fw-semibold">{{ $m($shown['billed']) }}</td><td class="r fw-semibold">{{ $m($shown['paid']) }}</td><td class="r fw-bold">{{ $m($shown['outstanding'] - $shown['credit']) }}</td><td colspan="2"></td></tr></tfoot>
        </table></div>
        @if($rows->hasPages())<div class="p-3">{{ $rows->links() }}</div>@endif
        @endif
    </div>

    @if($payments->isNotEmpty())
    <div class="cs-card">
        <div class="cs-h"><h2><i class="bi bi-clock-history"></i>Payments received from {{ $company->name }}</h2></div>
        <div style="overflow-x:auto;"><table class="cs-t2" style="min-width:700px;">
            <thead><tr><th>Date</th><th>Method</th><th>Details</th><th>Settled stays</th><th class="r">Amount</th><th></th></tr></thead>
            <tbody>@foreach($payments as $p)
                <tr>
                    <td>{{ $p->paid_on->format('d/m/Y') }}</td><td>{{ $p->methodLabel() }}</td>
                    <td class="cs-small">{{ collect([$p->reference, $p->bank_name, $p->account_holder])->filter()->unique()->implode(' · ') }}@if($p->hasProof()) <a href="{{ route('admin.sheet.companies.payments.proof', [$company, $p]) }}" target="_blank" rel="noopener" class="ms-1"><i class="bi bi-paperclip"></i>Proof</a>@endif</td>
                    <td class="cs-small">@foreach($p->allocations as $a){{ $a->stay?->guest_name }} <span class="cs-muted">({{ $m($a->amount) }})</span>@if(!$loop->last) · @endif @endforeach</td>
                    <td class="r fw-semibold">{{ $m($p->amount) }}</td>
                    <td class="r">@if($canDelPay)<button type="submit" form="csDel{{ $p->id }}" class="cs-btn sm icon danger" aria-label="Remove payment"><i class="bi bi-trash"></i></button>@endif</td>
                </tr>
            @endforeach</tbody>
        </table></div>
    </div>
    @if($canDelPay)@foreach($payments as $p)
        <form method="POST" id="csDel{{ $p->id }}" action="{{ route('admin.sheet.companies.payments.destroy', [$company, $p]) }}" data-confirm="Remove this payment of {{ $currency }}{{ $m($p->amount) }}? It is taken off all {{ $p->allocations->count() }} stays it covered.">@csrf @method('DELETE')</form>
    @endforeach @endif
    @endif
</div>
@if($canPay && $isToday && $owed > 0.004)
@include('admin.bookings._payment-modal', ['payAction' => route('admin.sheet.companies.payments.store', $company), 'payRef' => $company->name, 'payWhat' => 'everything due', 'balance' => $owed, 'currency' => $currency, 'payExtra' => 'admin.sheet._pay-spread', 'rows' => $owing])
<script>
document.addEventListener('DOMContentLoaded', function () {
    var picks = Array.prototype.slice.call(document.querySelectorAll('.cp-pick')), bar = document.getElementById('cpSelBar');
    function refresh() {
        var on = picks.filter(function (c) { return c.checked; }), due = 0;
        on.forEach(function (c) { var tr = c.closest('tr'); due += parseFloat(tr.dataset.due); tr.classList.add('sel'); });
        picks.forEach(function (c) { if (!c.checked) c.closest('tr').classList.remove('sel'); });
        if (!bar) return;
        bar.classList.toggle('d-none', !on.length); bar.classList.toggle('d-flex', !!on.length);
        document.getElementById('cpSelN').textContent = on.length; document.getElementById('cpSelDue').textContent = due.toFixed(2);
    }
    picks.forEach(function (c) { c.addEventListener('change', refresh); });
    var btn = document.getElementById('cpPaySel');
    if (btn) btn.addEventListener('click', function () {
        var chosen = {}, total = 0;
        picks.forEach(function (c) { if (c.checked) { var tr = c.closest('tr'); chosen[tr.dataset.stay] = parseFloat(tr.dataset.due); total += parseFloat(tr.dataset.due); } });
        var modal = document.getElementById('paymentModal'), amount = document.getElementById('pmAmount');
        modal.querySelectorAll('input[name^="apply["]').forEach(function (i) {
            var id = i.name.match(/\[(\d+)\]/)[1]; i.value = chosen[id] ? chosen[id].toFixed(2) : ''; i.dispatchEvent(new Event('input', {bubbles: true}));
        });
        amount.value = total.toFixed(2); amount.dispatchEvent(new Event('input', {bubbles: true}));
        bootstrap.Modal.getOrCreateInstance(modal).show();
    });
});
</script>
@endif
@endsection
