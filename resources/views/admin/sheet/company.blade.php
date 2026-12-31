@extends('layouts.admin')
@section('page-title', $company->name . ' · Statement')
@section('content')
@include('admin.sheet._ui')
@include('admin.sheet._company-ui')
@include('admin.invoices._ui')
@include('admin.bookings._email-composer-js')
@php
    $me = auth()->user();
    $sortLink = fn (string $key, string $label, array $f, array $natural, string $route, array $args = []) => \App\Support\SheetUi::sortLink($key, $label, $f, $natural, $route, $args);
    $dueColor = fn ($v) => \App\Support\SheetUi::dueColor((float) $v);
    $m = fn ($v) => number_format((float) $v, 2);
    $houseColor = fn (bool $in) => $in ? '#15803D' : '#B91C1C';   // in the stay list the Due colour says where the guest is: green in house, red checked out
    $k = fn ($v) => $currency . number_format((float) $v, 0);
    $canPay = $me->canRoute('admin.sheet.companies.payments.store');
    $canDelPay = $me->canRoute('admin.sheet.companies.payments.destroy');
    $canExport = $me->canRoute('admin.sheet.companies.csv');
    $canPrint = $me->canRoute('admin.sheet.companies.print');
    // Invoicing from the statement: the same collated invoice the Invoices menu makes, so its own permissions apply.
    $canInvoice = $me->canRoute('admin.invoices.collate') && $company->collates();
    $canInvView = $me->canRoute('admin.invoices.show');
    $canInvPdf = $me->canRoute('admin.invoices.pdf');
    $canInvDel = $me->canRoute('admin.invoices.destroy');
    $canInvEmail = $me->canRoute('admin.invoices.email-composer');
    $canNrm = $me->canRoute('admin.invoices.normalisee');
    $mailer = app(\App\Services\InvoiceMailer::class);
    $natural = \App\Http\Controllers\Admin\Sheet\CompanyStatementController::STAY_SORTS;
    $isToday = $asOf->isSameDay(today());
    $owed = round($owing->sum(fn ($r) => $r['fig']['due']), 2);
    $bucketNames = array_keys($buckets);
    $bucketTotal = array_sum($sum['buckets']);
    $keep = request()->except(['page', 'restore']);
    $tabUrl = fn ($s) => route('admin.sheet.companies.show', [$company] + array_merge($keep, ['status' => $s]));
    $filtered = $f['q'] !== '' || $f['building'] !== '' || $f['from'] !== '' || $f['to'] !== '' || $f['period'] !== '' || $f['status'] !== 'unsettled' || $picked !== null;
    $canPick = ($canPay || $canInvoice) && $isToday;
    $invColors = ['paid' => 'green', 'part' => 'amber', 'unpaid' => 'red'];
    $invLabels = ['paid' => 'Paid', 'part' => 'Part paid', 'unpaid' => 'Unpaid'];
    $maxCollected = max(1, collect($collected)->max('amount'));
    $pct = $sum['billed'] > 0 ? min(100, round($sum['paid'] / $sum['billed'] * 100)) : 0;
    $type = \App\Models\Company::INVOICE_TYPES[$company->invoice_type] ?? null;
@endphp
<div class="cs">
@section('page-heading')
    {{ $company->name }}
@endsection
@section('page-badges')
<div class="ph-scope cs">
    @if($type)<span class="cs-pill gold">{{ $type['short'] }}</span>@endif @if(!$company->is_active)<span class="cs-pill">Inactive</span>@endif
</div>
@endsection
@section('page-sub')
<div class="ph-scope cs">
    <div id="cpSub">Statement as of {{ $asOf->format('d F Y') }}@if($company->legal_name && $company->legal_name !== $company->name) · {{ $company->legal_name }}@endif
    @if($picked === null)<div class="cs-small cs-muted mt-1" title="Every guest is shown to their own end: left guests to their check-out, guests still in the house to their planned departure.">Each guest is counted to their own check-out; guests still in the house to their planned departure.</div>@endif</div>
</div>
@endsection
@section('page-actions')
<div class="ph-scope cs">
    @if($canExport)<a href="{{ route('admin.sheet.companies.csv', [$company] + $keep) }}" id="cpCsv" class="cs-btn"><i class="bi bi-filetype-csv"></i>CSV</a>@endif
    {{-- Always there while it can be used; hidden when nothing in the list below is left to invoice (the list changes in place, so it has to be able to come back) --}}
    @if($canInvoice && $isToday)<button type="button" class="cs-btn dark" id="cpInvAll" @if(!count($invoiceStayIds)) style="display:none" @endif data-collate data-company="{{ $company->id }}" data-company-name="{{ $company->name }}" data-stays='@json($invoiceStayIds)' title="Invoice the stays in the list below"><i class="bi bi-receipt"></i>Generate invoice</button>@endif
    @if($canPay && $isToday && $owed > 0.004)<button type="button" class="cs-btn gold" id="cpPayAll" data-bs-toggle="modal" data-bs-target="#paymentModal"><i class="bi bi-cash-coin"></i>Record payment</button>@endif
</div>
@endsection

    <div class="cs-card"><div class="cs-kpis k6" id="cpKpis">
        <div class="cs-kpi"><div class="l"><i class="bi bi-receipt"></i>Billed</div><div class="v">{{ $k($sum['billed']) }}</div><div class="t">Room {{ $k($sum['room']) }} · extras {{ $k($sum['extras']) }}</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-cash-coin"></i>Paid</div><div class="v">{{ $k($sum['paid']) }}</div><div class="t">{{ $pct }}% of billed</div></div>
        <div class="cs-kpi {{ $sum['outstanding'] > 0 ? 'warn' : '' }}"><div class="l"><i class="bi bi-hourglass-split"></i>Outstanding</div><div class="v">{{ $k($sum['outstanding']) }}</div><div class="t">{{ $sum['owing_stays'] }} {{ $sum['owing_stays'] === 1 ? 'stay' : 'stays' }}@if(abs($sum['due_sofar'] - $sum['outstanding']) > 0.004) · {{ $k($sum['due_sofar']) }} due so far @endif</div></div>
        <div class="cs-kpi {{ $sum['overdue'] > 0 ? 'bad' : '' }}"><div class="l"><i class="bi bi-exclamation-triangle"></i>Overdue</div><div class="v">{{ $k($sum['overdue']) }}</div><div class="t">@if($sum['oldest_age'])oldest left {{ $sum['oldest_age'] }} days ago @else nothing late @endif</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-door-open"></i>In house now</div><div class="v">{{ $sum['open'] }}</div><div class="t">{{ $sum['stays'] }} stays in all</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-calendar-check"></i>Last payment</div><div class="v" style="font-size:1.05rem">{{ $sum['last_paid']?->format('d M Y') ?? 'None yet' }}</div><div class="t">@if($sum['credit'] > 0.004){{ $k($sum['credit']) }} in credit @else {{ $paymentsTab['count'] }} payments recorded @endif</div></div>
    </div></div>

    <div class="ins mb-3" id="cpInsights">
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

    @if($canInvView && $invoices->isNotEmpty())
    <div class="cs-card" id="cpInvoices">
        <div class="cs-h"><h2><i class="bi bi-receipt"></i>Invoices to {{ $company->name }}</h2></div>
        <div style="overflow-x:auto;"><table class="cs-t2" style="min-width:980px;">
            <thead><tr><th>Invoice</th><th>Period</th><th class="c">Stays</th><th>Issued</th><th class="r">Total</th><th class="r">Paid</th><th class="r">Balance</th><th>Normalisée</th><th>Sent</th><th></th></tr></thead>
            <tbody>
            @foreach($invoices as $iv)
                @php $ps = $iv->paidSummary(); $why = $canInvEmail ? $mailer->blocker($iv) : 'You can\'t email invoices.'; @endphp
                <tr>
                    <td class="fw-semibold"><a href="{{ route('admin.invoices.show', $iv) }}" class="text-decoration-none">{{ $iv->number }}</a> <span class="cs-pill {{ $invColors[$ps['status']] }} ms-1">{{ $invLabels[$ps['status']] }}</span></td>
                    <td>{{ $iv->period_from?->format('M Y') }}{{ $iv->period_to && $iv->period_from && !$iv->period_to->isSameMonth($iv->period_from) ? ' – ' . $iv->period_to->format('M Y') : '' }}</td>
                    <td class="c">{{ $iv->stays_count + $iv->bookings_count }}</td>
                    <td>{{ $iv->issue_date?->format('d/m/Y') }}</td>
                    <td class="r">{{ $m($iv->total) }}</td><td class="r">{{ $m($ps['paid']) }}</td>
                    <td class="r fw-bold" style="color:{{ $dueColor($ps['balance']) }}">{{ $m($ps['balance']) }}</td>
                    <td>
                        @if($iv->normalisee_number)<span class="fw-semibold" style="color:#15803D;"><i class="bi bi-patch-check-fill me-1"></i>{{ $iv->normalisee_number }}</span>
                        @elseif($canNrm && !$iv->normaliseeBlocker())<button type="button" class="cs-btn sm" data-nrm data-action="{{ route('admin.invoices.normalisee', $iv) }}" data-title="Normalisée number for {{ $iv->number }}"><i class="bi bi-patch-check"></i>Send to Normalisée</button>
                        @elseif($canNrm)<span class="cs-small cs-muted" title="An invoice is sent to Normalisée only after a payment is recorded">Needs a payment first</span>
                        @else<span class="cs-muted">–</span>@endif
                    </td>
                    <td class="cs-small">@if($iv->emails->isNotEmpty())<button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" data-sent-toggle="{{ $iv->id }}"><i class="bi bi-envelope-check me-1"></i>{{ $iv->emails->count() }} sent</button>@else<span class="cs-muted">Not sent</span>@endif</td>
                    <td class="r text-nowrap">
                        <a href="{{ route('admin.invoices.show', $iv) }}" target="_blank" class="cs-btn sm icon" title="Open / print" aria-label="Open or print {{ $iv->number }}"><i class="bi bi-printer"></i></a>
                        @if($canInvPdf)<a href="{{ route('admin.invoices.pdf', $iv) }}" class="cs-btn sm icon" title="Download PDF" aria-label="Download PDF of {{ $iv->number }}"><i class="bi bi-file-earmark-pdf"></i></a>@endif
                        @if($canInvEmail)<button type="button" class="cs-btn sm icon" @if($why) disabled title="{{ $why }}" @else title="Email invoice" data-invoice-email="{{ route('admin.invoices.email-composer', $iv) }}" @endif aria-label="Email {{ $iv->number }}"><i class="bi bi-envelope-paper"></i></button>@endif
                        @if($canInvDel)
                            @if($iv->deleteBlockedByPayments($me))<button type="button" class="cs-btn sm icon danger" style="opacity:.55" data-inv-del-blocked="{{ $iv->displayNumber() }}" title="Has payments: delete them first" aria-label="Delete {{ $iv->number }}"><i class="bi bi-trash"></i></button>
                            @else<form method="POST" action="{{ route('admin.invoices.destroy', $iv) }}" class="d-inline" data-confirm="Delete {{ $iv->displayNumber() }}? Its {{ $iv->stays_count + $iv->bookings_count }} stays are unlocked and can be invoiced again. The number is never reused."><button class="cs-btn sm icon danger" title="Delete invoice" aria-label="Delete {{ $iv->number }}"><i class="bi bi-trash"></i></button>@csrf @method('DELETE')</form>@endif
                        @endif
                    </td>
                </tr>
                @if($iv->emails->isNotEmpty())
                <tr class="d-none" data-sent-row="{{ $iv->id }}"><td colspan="10" style="background:#F7F8FA;">
                    <div class="cs-small fw-semibold mb-1">What was sent for {{ $iv->number }}</div>
                    @foreach($iv->emails as $em)
                        <div class="cs-small d-flex flex-wrap gap-2 py-1"><span>{{ $em->created_at->format('d/m/Y H:i') }}</span><span>to <b>{{ \App\Support\Contact::email($em->to_address) }}</b></span><span class="cs-muted">by {{ $em->user?->name ?? 'unknown' }}</span><span class="cs-muted">“{{ \Illuminate\Support\Str::limit($em->subject, 60) }}”</span><a href="{{ route('admin.invoices.emails.show', [$iv, $em]) }}" target="_blank" rel="noopener">View email</a></div>
                    @endforeach
                </td></tr>
                @endif
            @endforeach
            </tbody>
        </table></div>
    </div>
    @endif

    {{-- Stays | Payments --}}
    <div data-full-load class="d-flex gap-2 mb-3 flex-wrap" id="cpMainTabs">
        <a href="{{ route('admin.sheet.companies.show', $company) }}" class="cp-tab {{ $tab === 'stays' ? 'on' : '' }}"><i class="bi bi-people"></i>Stays <b>{{ $counts['all'] }}</b></a>
        <a href="{{ route('admin.sheet.companies.show', [$company, 'view' => 'payments']) }}" class="cp-tab {{ $tab === 'payments' ? 'on' : '' }}"><i class="bi bi-cash-coin"></i>Payments <b>{{ $paymentsTab['count'] }}</b></a>
    </div>

    @if($tab === 'stays')
    <div class="cs-card" id="cpList">
        <div class="cp-top">
            <div class="cp-tabs" id="cpTabsBox">
                @foreach($statuses as $key => $label)<a href="{{ $tabUrl($key) }}" class="cp-tab {{ $f['status'] === $key ? 'on' : '' }}">{{ $label }} <b>{{ $counts[$key] }}</b></a>@endforeach
            </div>
            @if($canPrint)
            {{-- Print = the stays the filters below show (the address carries them), recorded first (who, when, filters, totals), then the saved page opens in a new tab and prints. The form's address follows the filters (_company-ajax-js). --}}
            <div class="cp-acts">
                <form method="POST" action="{{ route('admin.sheet.companies.print', [$company] + $keep) }}" target="_blank" id="cpPrintForm" class="m-0">@csrf
                    <button type="submit" class="cs-btn" id="cpPrint" @if($rows->isEmpty()) disabled title="Nothing to print: no stay matches the filters" @else title="Print the stays listed below, with the filters picked" @endif><i class="bi bi-printer"></i>Print</button>
                </form>
                <button type="button" class="cs-btn" id="cpPrintsBtn" data-bs-toggle="modal" data-bs-target="#cpPrintsModal" data-url="{{ route('admin.sheet.companies.prints.index', $company) }}" title="Who printed this statement, and when"><i class="bi bi-clock-history"></i>Printed <b id="cpPrintsN">{{ $printsCount }}</b></button>
            </div>
            @endif
        </div>
        <form method="GET" action="{{ route('admin.sheet.companies.show', $company) }}" class="cp-fil">
            <input type="hidden" name="status" value="{{ $f['status'] }}"><input type="hidden" name="sort" value="{{ $f['sort'] }}"><input type="hidden" name="dir" value="{{ $f['dir'] }}">
            <div style="flex:1 1 130px"><label for="cpQ">Search</label><input id="cpQ" name="q" value="{{ $f['q'] }}" class="form-control" placeholder="Guest, room or facture"></div>
            @php $submit = "this.form.requestSubmit ? this.form.requestSubmit() : this.form.submit()"; @endphp
            <div><label>Building</label><select name="building" class="form-select" onchange="{{ $submit }}"><option value="">All</option>@foreach($buildings as $b)<option value="{{ $b->id }}" @selected($f['building'] === (string) $b->id)>{{ $b->name }}</option>@endforeach</select></div>
            <div><label for="cpPeriod">Stays in</label><select id="cpPeriod" name="period" class="form-select" onchange="cpStaysIn(this)"><option value="">Any time</option>@foreach($periods as $pk => $pl)<option value="{{ $pk }}" @if(in_array($pk, $lengths, true)) data-len="1" @endif @selected($f['period'] === (string) $pk)>{{ $pl }}</option>@endforeach</select></div>
            {{-- Always there; open only while "Stays in" is a length (cpStaysIn in _company-ajax-js). --}}
            <div><label for="cpDays">Days</label><input type="number" id="cpDays" name="days" min="1" max="3650" step="1" value="{{ $f['days'] }}" class="form-control" style="width:80px" @disabled(!in_array($f['period'], $lengths, true)) onchange="{{ $submit }}"></div>
            <div><label>Arrived from</label><input type="date" name="from" value="{{ $f['from'] }}" class="form-control" onchange="{{ $submit }}"></div>
            <div><label>Arrived to</label><input type="date" name="to" value="{{ $f['to'] }}" class="form-control" onchange="{{ $submit }}"></div>
            <button class="cs-btn dark" style="height:34px"><i class="bi bi-search"></i>Apply</button>
            <a href="{{ route('admin.sheet.companies.show', $company) }}" id="cpClear" class="cs-btn" style="height:34px;{{ $filtered ? '' : 'display:none' }}">Clear</a>
        </form>

        @if($canPick)
        <div id="cpSelBar" class="d-none align-items-center justify-content-between gap-3 px-3 py-2" style="background:#FFFBEB;border-top:1px solid var(--line);border-bottom:1px solid var(--line);">
            <span class="cs-small"><b id="cpSelN">0</b> stays selected · owed <b id="cpSelDue">0.00</b></span>
            <span class="d-flex gap-2">
                @if($canInvoice)<button type="button" class="cs-btn dark sm" id="cpInvSel" data-collate data-company="{{ $company->id }}" data-company-name="{{ $company->name }}"><i class="bi bi-receipt"></i>Generate invoice for selected</button>@endif
                @if($canPay)<button type="button" class="cs-btn gold sm" id="cpPaySel"><i class="bi bi-cash-coin"></i>Record payment for selected</button>@endif
            </span>
        </div>
        @endif

        {{-- Everything below the filters is swapped in place when a filter changes (_company-ajax-js): no reload, the scroll stays where it is. --}}
        {{-- data-scope: what the payment dialog covers (the stays inside the building, period and arrival filters, as of today). When it changes the page is loaded again. --}}
        <div id="cpRows" data-scope="{{ $f['building'] }}|{{ $f['days'] === '' && in_array($f['period'], $lengths, true) ? '' : $f['period'] }}|{{ $f['days'] }}|{{ $f['from'] }}|{{ $f['to'] }}|{{ $isToday ? '' : $asOf->toDateString() }}">
        @if($win)
        <div class="cs-small px-3 py-2" style="background:#F5F8FF;border-top:1px solid var(--line);color:#1E3A8A;" id="cpWinNote"><i class="bi bi-calendar-range me-1"></i><b>{{ ($win['from'] ?? null) ? $win['from']->format('d/m/Y') . ' to ' . (($win['to'] ?? null) ?: $asOf)->format('d/m/Y') : 'Up to ' . $win['to']->format('d/m/Y') }}</b>: From, To, Days and Billed count only this period (extras charged inside it). Paid and Due are each stay's real balance, so Billed less Paid is not always Due.</div>
        @endif

        @if($rows->isEmpty())
            <div class="cs-empty"><div class="ic"><i class="bi bi-check2-circle"></i></div><h3>{{ $f['status'] === 'unsettled' && !$filtered ? 'Nothing outstanding' : 'No stays match' }}</h3><div>{{ $f['status'] === 'unsettled' ? 'Everything of ' . $company->name . ' is settled. Choose “All stays” to see them.' : 'Change the status or clear the filters.' }}</div></div>
        @else
        <div style="overflow-x:auto;"><table class="cs-t2">
            <thead><tr>
                @if($canPick)<th style="width:34px"><input type="checkbox" class="form-check-input" id="cpPickAll" aria-label="Select every stay on this page"></th>@endif
                <th>{!! $sortLink('guest', 'Guest', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th>{!! $sortLink('room', 'Room', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th>{!! $sortLink('from', 'From', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th>{!! $sortLink('to', 'To', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th class="c">{!! $sortLink('days', 'Days', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th class="r">{!! $sortLink('rate', 'Rate', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th class="r">{!! $sortLink('billed', 'Billed', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th class="r">{!! $sortLink('paid', 'Paid', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th class="r">{!! $sortLink('due', 'Due', $f, $natural, 'admin.sheet.companies.show', [$company]) !!}</th>
                <th>Factures</th>
            </tr></thead>
            <tbody>
            @foreach($rows as $r)
                @php $s = $r['stay']; $fg = $r['fig']; @endphp
                @php $sf = $r['sofar']; @endphp {{-- what is due for the nights up to today: the most a payment can cover --}}
                <tr data-stay="{{ $s->id }}" data-due="{{ $sf['due'] > 0.004 ? round($sf['due'], 2) : 0 }}" data-invoiced="{{ $r['billing'] === 'full' ? 1 : 0 }}">
                    @if($canPick)<td>@if(($canPay && $sf['due'] > 0.004) || ($canInvoice && $r['unbilled'] > 0.004))<input type="checkbox" class="form-check-input cp-pick" aria-label="Select {{ $s->guest_name }}">@endif</td>@endif
                    <td class="fw-semibold">{{ $s->guest_name }}@if($s->status === 'in_house')<span class="cs-pill green ms-2">In house</span>@endif
                        @if($r['invoices']->isNotEmpty())<div class="mt-1">
                            @foreach($r['invoices'] as $iv)@if($canInvView)<a href="{{ route('admin.invoices.show', $iv) }}" class="cs-pill navy text-decoration-none me-1" title="Billed on this invoice"><i class="bi bi-receipt"></i>Invoiced · {{ $iv->number }}</a>@else<span class="cs-pill navy me-1"><i class="bi bi-receipt"></i>Invoiced · {{ $iv->number }}</span>@endif @endforeach
                            @if($r['billing'] === 'part')<span class="cs-pill amber" title="Not billed on any invoice yet">Part invoiced · {{ $m($r['unbilled']) }} left</span>
                            @elseif(abs($r['invoiced_amount'] - $fg['total']) > 0.004)<span class="cs-small cs-muted ms-1" title="The amount changed after the invoice was issued">invoiced {{ $m($r['invoiced_amount']) }}</span>@endif</div>@endif</td>
                    <td>{{ $s->room->number }} <span class="cs-muted">{{ $s->room->building->tabLabel() }}</span></td>
                    @php $pp = $r['p']; @endphp
                    <td @if($pp['cut'] && !$pp['from']->isSameDay($s->arrival_date)) title="Arrived {{ $s->arrival_date->format('d/m/Y') }}" @endif>{{ $pp['from']->format('d/m/Y') }}</td><td>{{ $pp['to']->format('d/m/Y') }}@if($r['end'])<div class="cs-small cs-muted" title="Still in the house: counted to the planned departure">planned</div>@endif</td>
                    <td class="c">{{ $pp['days'] }}@if($r['end'] && !$pp['cut'])<div class="cs-small cs-muted" title="Days up to {{ $asOf->format('d/m/Y') }}">{{ $sf['days'] }} so far</div>@endif</td><td class="r">{{ $m($s->rate) }}</td>
                    <td class="r">{{ $m($pp['total']) }}@if($pp['charges'] > 0.004)<div class="cs-small cs-muted">incl. {{ $m($pp['charges']) }} extras</div>@endif</td>
                    <td class="r">{{ $m($fg['paid']) }}</td>
                    <td class="r fw-bold" style="color:{{ $houseColor($s->status === 'in_house') }}">{{ $m($fg['due']) }}@if($r['end'] && abs($sf['due'] - $fg['due']) > 0.004)<div class="cs-small cs-muted fw-normal" title="Due for the nights up to {{ $asOf->format('d/m/Y') }}; the rest is for nights still to come">{{ $m($sf['due']) }} so far</div>@endif</td>
                    <td class="cs-small">{{ $s->factures->pluck('number')->implode(' · ') }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot><tr><td colspan="{{ $canPick ? 7 : 6 }}" class="fw-semibold">{{ $shown['stays'] }} {{ $shown['stays'] === 1 ? 'stay' : 'stays' }} shown</td><td class="r fw-semibold">{{ $m($shown['billed']) }}</td><td class="r fw-semibold">{{ $m($shown['paid']) }}</td><td class="r fw-bold">{{ $m($shown['outstanding'] - $shown['credit']) }}</td><td></td></tr>
            @foreach(['in' => 'In house', 'out' => 'Checked out'] as $part => $name)
                <tr class="cp-split" data-split="{{ $part }}"><td colspan="{{ $canPick ? 7 : 6 }}">{{ $name }} · {{ $split[$part]['stays'] }}</td><td class="r">{{ $m($split[$part]['billed']) }}</td><td class="r">{{ $m($split[$part]['paid']) }}</td><td class="r fw-bold" style="color:{{ $houseColor($part === 'in') }}">{{ $m($split[$part]['outstanding'] - $split[$part]['credit']) }}</td><td></td></tr>
            @endforeach
            </tfoot>
        </table></div>
        @if($rows->hasPages())<div class="p-3" data-ajax-pager>{{ $rows->links() }}</div>@endif
        @endif
        </div>{{-- /#cpRows --}}
    </div>


    @else
    @include('admin.transactions._panel', [
        'f' => $paymentsTab['f'], 'rows' => $paymentsTab['rows'], 'summary' => $paymentsTab['summary'], 'applied' => $paymentsTab['applied'],
        'filtered' => $paymentsTab['filtered'], 'users' => $paymentsTab['users'], 'companies' => null, 'periods' => \App\Services\Transactions::PERIODS,
        'route' => 'admin.sheet.companies.show', 'routeArgs' => [$company], 'hidden' => ['view' => 'payments'], 'allowDelete' => true,
        'csvUrl' => $me->canRoute('admin.transactions.csv') ? route('admin.transactions.csv', ['company' => $company->id] + request()->except(['page', 'restore', 'view'])) : null,
    ])
    @endif
</div>
@if($canNrm)
@include('admin.invoices._nrm-modal')
@endif
@if($canPrint && $tab === 'stays')
<div class="modal fade" id="cpPrintsModal" tabindex="-1" aria-labelledby="cpPrintsTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="cpPrintsTitle"><i class="bi bi-clock-history me-2"></i>Printed statements · {{ $company->name }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body p-0" id="cpPrintsBody"><div class="cs-small cs-muted p-3">Loading…</div></div>
    </div></div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // The list is asked for each time the dialog opens, so a print made a moment ago in the other tab is there.
    var modal = document.getElementById('cpPrintsModal'), body = document.getElementById('cpPrintsBody'), btn = document.getElementById('cpPrintsBtn');
    if (!modal || !btn) return;
    modal.addEventListener('show.bs.modal', function () {
        body.innerHTML = '<div class="cs-small cs-muted p-3">Loading…</div>';
        fetch(btn.dataset.url, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' } })
            .then(function (r) { if (!r.ok) throw new Error('status ' + r.status); return r.text(); })
            .then(function (html) {
                body.innerHTML = html;
                var n = body.querySelector('[data-total]'); if (n) document.getElementById('cpPrintsN').textContent = n.dataset.total;
            })
            .catch(function () { body.innerHTML = '<div class="p-3 text-danger">The list could not be loaded. Close this window and try again.</div>'; });
    });
});
</script>
@endif
@if($canPay && $isToday && $owed > 0.004)
@include('admin.bookings._payment-modal', ['proofModule' => 'sheet', 'payAction' => route('admin.sheet.companies.payments.store', $company), 'payRef' => $company->name, 'payWhat' => 'everything due', 'balance' => $owed, 'currency' => $currency, 'payExtra' => 'admin.sheet._pay-spread', 'rows' => $owing, 'openInvoices' => $openInvoices, 'stayInvoice' => $stayInvoice])
@endif
<script>
document.addEventListener('DOMContentLoaded', function () {
    // The list under the filters is swapped in place when a filter changes (_company-ajax-js), so the ticks are looked up each time, not bound once.
    var bar = document.getElementById('cpSelBar');
    var invBtn = document.getElementById('cpInvSel');
    function livePicks() { return Array.prototype.slice.call(document.querySelectorAll('.cp-pick')); }
    function refresh() {
        var picks = livePicks();
        var on = picks.filter(function (c) { return c.checked; }), due = 0, ids = [];
        on.forEach(function (c) { var tr = c.closest('tr'); due += parseFloat(tr.dataset.due); ids.push(parseInt(tr.dataset.stay, 10)); tr.classList.add('sel'); });
        picks.forEach(function (c) { if (!c.checked) c.closest('tr').classList.remove('sel'); });
        if (invBtn) invBtn.dataset.stays = JSON.stringify(ids);   // read by the invoice dialog when it opens
        if (!bar) return;
        bar.classList.toggle('d-none', !on.length); bar.classList.toggle('d-flex', !!on.length);
        document.getElementById('cpSelN').textContent = on.length; document.getElementById('cpSelDue').textContent = due.toFixed(2);
    }
    // Header box: ticks / unticks every selectable stay on the page
    function syncAll() {
        var all = document.getElementById('cpPickAll');
        if (!all) return;
        var picks = livePicks(), n = picks.filter(function (c) { return c.checked; }).length;
        all.checked = picks.length > 0 && n === picks.length; all.indeterminate = n > 0 && n < picks.length; all.disabled = picks.length === 0;
    }
    document.addEventListener('change', function (e) {
        if (e.target.classList && e.target.classList.contains('cp-pick')) { refresh(); syncAll(); }
        else if (e.target.id === 'cpPickAll') { livePicks().forEach(function (c) { c.checked = e.target.checked; }); refresh(); syncAll(); }
    });
    window.cpAfterSwap = function () { refresh(); syncAll(); };
    syncAll();
    document.querySelectorAll('[data-inv-del-blocked]').forEach(function (b) {
        b.addEventListener('click', function () { appAlert('Invoice ' + b.dataset.invDelBlocked + ' has payments recorded against it. Delete those payments first (Payments tab), then delete the invoice.', 'info'); });
    });
    var btn = document.getElementById('cpPaySel');
    if (btn) btn.addEventListener('click', function () {
        var chosen = {}, total = 0;
        livePicks().forEach(function (c) { if (c.checked) { var tr = c.closest('tr'), d = parseFloat(tr.dataset.due); if (d > 0) { chosen[tr.dataset.stay] = d; total += d; } } });
        var modal = document.getElementById('paymentModal'), amount = document.getElementById('pmAmount');
        if (!modal) return;
        var sel = document.getElementById('spInvoice'); if (sel) { sel.value = ''; sel.dispatchEvent(new Event('change', {bubbles: true})); }
        modal.querySelectorAll('input[name^="apply["]').forEach(function (i) {
            var id = i.name.match(/\[(\d+)\]/)[1]; i.value = chosen[id] ? chosen[id].toFixed(2) : ''; i.dispatchEvent(new Event('input', {bubbles: true}));
        });
        amount.value = total.toFixed(2); amount.dispatchEvent(new Event('input', {bubbles: true}));
        bootstrap.Modal.getOrCreateInstance(modal).show();
    });
    document.querySelectorAll('[data-sent-toggle]').forEach(function (b) {
        b.addEventListener('click', function () { var r = document.querySelector('[data-sent-row="' + b.dataset.sentToggle + '"]'); if (r) r.classList.toggle('d-none'); });
    });
    document.querySelectorAll('[data-invoice-email]').forEach(function (b) { b.addEventListener('click', function () { bmOpenComposer(b.dataset.invoiceEmail, b); }); });
    // Arrived from a guest's panel ("Add to company invoice"): open the dialog for that stay, once.
    var one = document.getElementById('cpCollateStay');
    if (one) { setTimeout(function () { one.click(); }, 0); var u = new URL(location.href); u.searchParams.delete('collate_stay'); history.replaceState(null, '', u); }
    @if(session('open_invoice_email') && $canInvEmail)
    bmOpenComposer(@json(route('admin.invoices.email-composer', session('open_invoice_email'))));
    @endif
});
</script>
@if($tab === 'stays')@include('admin.sheet._company-ajax-js')@endif
@if($canInvoice)
@if($collateStay)<button type="button" hidden id="cpCollateStay" data-collate data-company="{{ $company->id }}" data-company-name="{{ $company->name }}" data-stays="[{{ $collateStay->id }}]"></button>@endif
@include('admin.invoices._collate-modal', ['lockCompany' => $company, 'collateCompany' => null])
@endif
@endsection
