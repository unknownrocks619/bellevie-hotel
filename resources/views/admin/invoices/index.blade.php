@extends('layouts.admin')
@section('page-title', 'Invoices')
@section('content')
@include('admin.invoices._ui')
@include('admin.bookings._email-composer-js')
@include('admin.documents._picker')
@php
    use App\Models\Invoice;
    use App\Models\BookingPayment;
    use App\Models\Company;
    $me = auth()->user();
    $super = $me->isSuperAdmin();
    $fmt = fn ($v) => $currency . ' ' . number_format((float) $v, 2);
    $fmt0 = fn ($v) => $currency . ' ' . number_format((float) $v, 0);
    $view = (string) request('view');
    $filters = ['search', 'type', 'normalisee', 'company', 'method', 'from', 'to', 'created_by', 'deleted'];
    $hasFilters = collect(request()->only($filters))->filter()->isNotEmpty();
    $delta = $kpis['last_total'] > 0 ? round(($kpis['month_total'] - $kpis['last_total']) / $kpis['last_total'] * 100) : null;
    $canCollate = $me->canRoute('admin.invoices.collate');
    $canNrm = $me->canRoute('admin.invoices.normalisee');
    $canAmend = $super || $me->hasPermission('invoices', 'normalisee_amend');
    $q = fn (array $over) => route('admin.invoices.index', array_filter(array_merge(request()->only($filters), $over), fn ($v) => $v !== null && $v !== ''));
    $methods = BookingPayment::METHODS;
@endphp

<div class="fx">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div class="fx-sub">Every invoice: our own, Normalisée and collated, with what was paid.</div>
        <div class="d-flex gap-2 flex-wrap">
            @canroute('admin.companies.index')<a href="{{ route('admin.companies.index', ['restore' => 1]) }}" class="fx-btn"><i class="bi bi-buildings"></i>Companies</a>@endcanroute
            <a href="{{ $normaliseeUrl }}" target="_blank" rel="noopener" class="fx-btn" title="The DGI e-MCF site"><i class="bi bi-box-arrow-up-right"></i>Normalisée site</a>
            @canroute('admin.invoices.export')@unless(in_array($view, ['waiting', 'queued'], true))<a href="{{ route('admin.invoices.export', request()->only(array_merge($filters, ['view']))) }}" class="fx-btn"><i class="bi bi-download"></i>Export CSV</a>@endunless @endcanroute
            @if($canCollate)<button type="button" class="fx-btn gold" data-collate><i class="bi bi-collection"></i>Collate invoice</button>@endif
        </div>
    </div>

    {{-- Insights: each tile opens the matching list --}}
    <div class="fx-card fx-kpis">
        <a href="{{ route('admin.invoices.index', ['from' => today()->startOfMonth()->toDateString(), 'to' => today()->endOfMonth()->toDateString()]) }}" class="fx-kpi" title="Total of the invoices dated this month">
            <div class="l"><i class="bi bi-receipt"></i>Invoiced this month</div>
            <div class="v">{{ $fmt0($kpis['month_total']) }}</div>
            <div class="t">{{ $kpis['month_count'] }} {{ \Illuminate\Support\Str::plural('invoice', $kpis['month_count']) }}@if($delta !== null) · <span class="{{ $delta >= 0 ? 'fx-up' : 'fx-down' }}">{{ $delta >= 0 ? '↑' : '↓' }} {{ abs($delta) }}%</span> vs last month @endif</div>
        </a>
        <a href="{{ route('admin.invoices.index', ['view' => 'missing']) }}" class="fx-kpi {{ $kpis['missing'] ? 'warn' : '' }} {{ $view === 'missing' ? 'on' : '' }}" title="Invoices without an official Normalisée number">
            <div class="l"><i class="bi bi-patch-exclamation"></i>Missing Normalisée</div>
            <div class="v">{{ $kpis['missing'] }}</div>
            <div class="t">invoices without an official number</div>
        </a>
        <a href="{{ route('admin.invoices.index', ['view' => 'waiting']) }}" class="fx-kpi {{ $kpis['waiting'] ? 'warn' : '' }} {{ $view === 'waiting' ? 'on' : '' }}" title="Checked-out stays with no invoice and not queued for collation">
            <div class="l"><i class="bi bi-hourglass-split"></i>Not invoiced</div>
            <div class="v">{{ $kpis['waiting'] }}</div>
            <div class="t">checked-out stays waiting</div>
        </a>
        <a href="{{ route('admin.invoices.index', ['view' => 'queued']) }}" class="fx-kpi {{ $view === 'queued' ? 'on' : '' }}" title="Stays queued for their company's collated invoice">
            <div class="l"><i class="bi bi-inboxes"></i>Queued to collate</div>
            <div class="v">{{ $kpis['queued'] }}</div>
            <div class="t">stays for collated invoices</div>
        </a>
        <div class="fx-kpi {{ $kpis['balance'] > 0 ? 'bad' : '' }}" title="Invoiced amount minus payments recorded, on invoiced stays">
            <div class="l"><i class="bi bi-wallet2"></i>Balance due</div>
            <div class="v">{{ $fmt0($kpis['balance']) }}</div>
            <div class="t">on {{ $kpis['unpaid'] }} invoiced {{ \Illuminate\Support\Str::plural('stay', $kpis['unpaid']) }} not fully paid</div>
        </div>
    </div>

    @if($alerts->isNotEmpty())
        <div class="fx-alerts">
            @foreach($alerts as $a)
                @php $c = $a['company']; $s = $a['status']; @endphp
                <div class="fx-alert {{ $s['state'] }}">
                    <i class="bi {{ $s['state'] === 'overdue' ? 'bi-exclamation-octagon' : 'bi-calendar-event' }} i"></i>
                    <div style="flex:1;min-width:0;">
                        <b>{{ $c->name }}</b> · collated invoice {{ $s['state'] === 'overdue' ? 'overdue' : 'due' }}
                        <div class="fx-small">{{ $s['count'] }} {{ \Illuminate\Support\Str::plural('stay', $s['count']) }} up to {{ $s['to']->format('M Y') }}@if($s['due']) · {{ $s['state'] === 'overdue' ? 'was due' : 'due' }} {{ $s['due']->format('d M') }}@endif · last collated {{ $c->last_collated_until?->format('M Y') ?? 'never' }}</div>
                    </div>
                    @if($canCollate)<button type="button" class="fx-btn sm" data-collate data-company="{{ $c->id }}" data-company-name="{{ $c->name }} · {{ $c->typeLabel() }}" data-mode="{{ $c->defaultCollateMode() }}" data-from="{{ ($s['from'] ?? $s['to']->copy()->startOfMonth())->format('Y-m') }}" data-to="{{ $s['to']->format('Y-m') }}">Collate now</button>@endif
                </div>
            @endforeach
        </div>
    @endif

    <nav class="fx-tabs" aria-label="Invoice views">
        @foreach($tabs as $k => $label)
            <a href="{{ $q(['view' => $k ?: null]) }}" class="{{ $view === (string) $k ? 'on' : '' }}">{{ $label }}<span class="n {{ $k === 'missing' && $tabCounts[$k] ? 'red' : '' }}">{{ $tabCounts[$k] }}</span></a>
        @endforeach
        <a href="{{ route('admin.invoices.index', ['view' => 'waiting']) }}" class="{{ $view === 'waiting' ? 'on' : '' }}">Not invoiced<span class="n {{ $kpis['waiting'] ? 'red' : '' }}">{{ $kpis['waiting'] }}</span></a>
        <a href="{{ route('admin.invoices.index', ['view' => 'queued']) }}" class="{{ $view === 'queued' ? 'on' : '' }}">Queued<span class="n">{{ $kpis['queued'] }}</span></a>
    </nav>

    @if($waiting)
        {{-- Checked-out stays not invoiced (or queued) --}}
        <form method="GET" class="fx-filters">
            <input type="hidden" name="view" value="{{ $view }}">
            <div style="width:280px;"><select name="company" class="form-select form-select-sm" data-dx-picker data-url="{{ route('admin.companies.search') }}" data-placeholder="All companies" data-submit>@if($company)<option value="{{ $company->id }}" selected>{{ $company->name }}</option>@endif</select></div>
            @if($company)<a href="{{ route('admin.invoices.index', ['view' => $view]) }}" class="fx-btn sm">Clear</a>@endif
        </form>
        <div class="fx-card">
            <div class="table-responsive">
                <table class="fx-table">
                    <thead><tr><th>Booking</th><th>Company</th><th>Stay</th><th class="num">Amount due</th><th class="num">Paid</th><th>{{ $view === 'queued' ? 'Queued' : 'Next step' }}</th><th></th></tr></thead>
                    <tbody>
                    @forelse($waiting as $b)
                        <tr data-href="{{ route('admin.bookings.show', $b) }}#invoice">
                            <td><div class="fx-name">{{ $b->booking_reference }}</div><div class="fx-small fx-muted">{{ $b->guest_name }} · {{ $b->room->name ?? '' }}</div></td>
                            <td>{{ $b->company->name ?? '—' }}@if($b->company)<div class="fx-small fx-muted">{{ $b->company->typeLabel() }}</div>@endif</td>
                            <td>{{ $b->check_in->format('d M') }} – {{ $b->check_out->format('d M Y') }}<div class="fx-small fx-muted">checked out {{ $b->check_out->diffForHumans() }}</div></td>
                            <td class="num">{{ $fmt($b->due_amount) }}</td>
                            <td class="num">@if((float) $b->paid_amount + 0.009 >= (float) $b->due_amount)<span class="fx-up">Paid</span>@else{{ $fmt($b->paid_amount) }}@endif</td>
                            <td class="fx-small">
                                @if($view === 'queued'){{ $b->collate_queued_at?->format('d M Y') }}
                                @elseif($b->company?->invoice_type === 'collate')<span style="color:#B45309;">Add to queue</span>
                                @elseif($b->company?->collates())Invoice or queue
                                @else Generate invoice / Normalisée @endif
                            </td>
                            <td class="text-end">
                                @if($view === 'queued' && $canCollate && $b->company)<button type="button" class="fx-btn sm" data-collate data-company="{{ $b->company->id }}" data-company-name="{{ $b->company->name }} · {{ $b->company->typeLabel() }}" data-mode="B" data-from="{{ $b->check_out->format('Y-m') }}" data-to="{{ today()->format('Y-m') }}">Collate</button>
                                @else<a href="{{ route('admin.bookings.show', $b) }}#invoice" class="fx-btn sm">Open</a>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><div class="fx-empty"><i class="bi bi-check2-circle"></i>{{ $view === 'queued' ? 'Nothing is waiting in a collation queue.' : 'Every checked-out stay is invoiced or queued.' }}</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            @if($waiting->hasPages())<div class="fx-foot">{{ $waiting->links() }}</div>@endif
        </div>
    @else
        <form method="GET" class="fx-filters" id="ivFilters">
            @if($view)<input type="hidden" name="view" value="{{ $view }}">@endif
            <div class="fx-search"><i class="bi bi-search"></i><input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="INV / Normalisée number, booking, guest, company"></div>
            <select name="type" class="form-select {{ request('type') ? 'on' : '' }}" aria-label="Type" data-auto>
                <option value="">All types</option>
                <option value="internal" @selected(request('type') === 'internal')>Internal</option>
                <option value="lead" @selected(request('type') === 'lead')>Lead invoices</option>
                <option value="normalisee" @selected(request('type') === 'normalisee')>Normalisée only</option>
                <option value="collated" @selected(request('type') === 'collated')>Collated</option>
                <option value="stay" @selected(request('type') === 'stay')>Guest stays</option>
            </select>
            <select name="normalisee" class="form-select {{ request('normalisee') ? 'on' : '' }}" aria-label="Normalisée number" data-auto>
                <option value="">Normalisée: any</option>
                <option value="has" @selected(request('normalisee') === 'has')>Has a number</option>
                <option value="missing" @selected(request('normalisee') === 'missing')>Missing</option>
            </select>
            <select name="method" class="form-select {{ request('method') ? 'on' : '' }}" aria-label="Payment type" data-auto>
                <option value="">Any payment type</option>
                @foreach($methods as $k => $m)<option value="{{ $k }}" @selected(request('method') === $k)>{{ $m['label'] }}</option>@endforeach
            </select>
            <div style="width:220px;"><select name="company" class="form-select form-select-sm" data-dx-picker data-url="{{ route('admin.companies.search') }}" data-placeholder="Any company" data-submit>@if($company)<option value="{{ $company->id }}" selected>{{ $company->name }}</option>@endif</select></div>
            <input type="date" name="from" value="{{ request('from') }}" class="form-control {{ request('from') ? 'on' : '' }}" title="Invoice date from" aria-label="Invoice date from" data-auto>
            <input type="date" name="to" value="{{ request('to') }}" class="form-control {{ request('to') ? 'on' : '' }}" title="Invoice date to" aria-label="Invoice date to" data-auto>
            @if($super)
                <select name="created_by" class="form-select {{ request('created_by') ? 'on' : '' }}" aria-label="Created by" data-auto>
                    <option value="">Anyone</option>
                    @foreach($creators as $u)<option value="{{ $u->id }}" @selected((int) request('created_by') === $u->id)>{{ $u->name }}</option>@endforeach
                </select>
                <label class="fx-small d-inline-flex align-items-center gap-1 ms-1"><input type="checkbox" name="deleted" value="1" @checked(request('deleted')) data-auto> Deleted</label>
            @endif
            @if($hasFilters)<a href="{{ route('admin.invoices.index', array_filter(['view' => $view])) }}" class="fx-btn sm">Clear</a>@endif
        </form>

        <div class="fx-card">
            <div class="table-responsive">
                <table class="fx-table">
                    <thead><tr><th>Invoice</th><th>Normalisée</th><th>Booking</th><th>Company / client</th><th>Payment type</th><th>Payment date</th><th>Invoice date</th><th>Created</th><th class="num">{{ $tax }}</th><th class="num">Total</th><th></th></tr></thead>
                    <tbody>
                    @forelse($invoices as $inv)
                        @php
                            $ts = $inv->typeStyle();
                            $isLead = $inv->lead_id && !$inv->booking_id && $inv->type === 'internal';
                            $p = $payments[$inv->id] ?? ['methods' => [], 'last' => null, 'paid' => 0];
                            $guest = $inv->type === 'stay' ? ($inv->booking_snapshot['name'] ?? null) : null;
                            $client = $inv->company->name ?? $guest ?? $inv->booking?->company?->name ?? ($isLead ? ($inv->lead?->organization ?: $inv->lead?->contact_name) : $inv->booking?->guest_name);
                            $url = $inv->trashed() ? null : $inv->adminUrl();
                            $paidOff = $p['paid'] + 0.009 >= (float) $inv->total && $p['paid'] > 0;
                        @endphp
                        <tr @if($url) data-href="{{ $url }}" @endif class="{{ $inv->trashed() ? 'gone' : '' }}">
                            <td>
                                <div class="fx-name">{{ $inv->number ?? '—' }}</div>
                                <span class="fx-pill mt-1" style="background:{{ $isLead ? '#F3E8FF' : $ts['bg'] }};color:{{ $isLead ? '#6B21A8' : $ts['fg'] }};"><i class="bi {{ $isLead ? 'bi-funnel' : $ts['icon'] }}"></i>{{ $isLead ? 'Lead' : $ts['label'] }}</span>
                                @if($inv->trashed())<span class="fx-tag">Deleted</span>@endif
                            </td>
                            <td>
                                @if($inv->normalisee_number)
                                    <span class="fw-semibold" style="color:#15803D;"><i class="bi bi-patch-check-fill me-1"></i>{{ $inv->normalisee_number }}</span>
                                    <div class="fx-small fx-muted">{{ $inv->normalisee_date?->format('d M Y') }}</div>
                                @elseif($canNrm && !$inv->trashed() && !$inv->normaliseeBlocker())
                                    <button type="button" class="fx-missing" data-nrm data-action="{{ route('admin.invoices.normalisee', $inv) }}" data-title="Normalisée number for {{ $inv->displayNumber() }}"><i class="bi bi-plus-lg"></i>Missing · add</button>
                                @else
                                    <span class="fx-missing">Missing</span>
                                @endif
                            </td>
                            <td>
                                @if($inv->type === 'collated'){{ $inv->bookings_count + $inv->stays_count }} {{ \Illuminate\Support\Str::plural('stay', $inv->bookings_count + $inv->stays_count) }}<div class="fx-small fx-muted">{{ $inv->period_from?->format('M Y') }}{{ $inv->period_to && $inv->period_from && !$inv->period_to->isSameMonth($inv->period_from) ? ' – ' . $inv->period_to->format('M Y') : '' }}</div>
                                @elseif($inv->type === 'stay'){{ $inv->booking_snapshot['room'] ?? '—' }}<div class="fx-small fx-muted">Daily sheet</div>
                                @elseif($inv->booking)<a href="{{ route('admin.bookings.show', $inv->booking) }}" class="fx-name fw-normal">{{ $inv->booking->booking_reference }}</a>
                                @elseif($isLead && $inv->lead){{ $inv->lead->reference }}
                                @else<span class="fx-muted">—</span>@endif
                            </td>
                            <td style="max-width:220px;"><div class="text-truncate">{{ $client ?: '—' }}</div>@if($inv->type !== 'collated' && $inv->booking?->company)<div class="fx-small fx-muted text-truncate">{{ $inv->booking->guest_name }}</div>@elseif($inv->company && $guest)<div class="fx-small fx-muted text-truncate">{{ $guest }}</div>@endif</td>
                            <td>@if($p['methods'])<span class="fx-small">{{ count($p['methods']) > 2 ? 'Several' : implode(', ', $p['methods']) }}</span>@if($paidOff)<div class="fx-small fx-up">Paid</div>@elseif($p['paid'] > 0)<div class="fx-small" style="color:#B45309;">{{ $fmt($p['paid']) }} paid</div>@endif @else<span class="fx-muted fx-small">—</span>@endif</td>
                            <td class="fx-small">{{ $p['last'] ? \Illuminate\Support\Carbon::parse($p['last'])->format('d M Y') : '—' }}</td>
                            <td class="fx-small">{{ $inv->issue_date?->format('d M Y') }}</td>
                            <td class="fx-small">{{ $inv->created_at->format('d M Y') }}<div class="fx-muted">{{ $inv->creator->name ?? 'System' }}</div></td>
                            <td class="num">
                                @if($inv->tax_exempt)<span class="fx-muted fx-small">Exempt</span>
                                @else{{ $fmt($inv->tax) }}@if((float) $inv->tax_rate > 0)<div class="fx-small fx-muted">{{ rtrim(rtrim(number_format((float) $inv->tax_rate, 2), '0'), '.') }}%</div>@endif
                                @endif
                            </td>
                            <td class="num fw-semibold">{{ $fmt($inv->total) }}</td>
                            <td class="text-end">
                                <div class="dropdown">
                                    <button type="button" class="fx-menu" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Actions for {{ $inv->displayNumber() }}"><i class="bi bi-three-dots"></i></button>
                                    <ul class="dropdown-menu dropdown-menu-end fx-drop">
                                        @if($url)<li><a class="dropdown-item" href="{{ $url }}"><i class="bi bi-box-arrow-up-right me-2"></i>Open</a></li>@endif
                                        @if($inv->coversStays() && $me->canRoute('admin.invoices.pdf'))<li><a class="dropdown-item" href="{{ route('admin.invoices.pdf', $inv) }}"><i class="bi bi-file-earmark-pdf me-2"></i>Download PDF</a></li>@endif
                                        @if(!$inv->trashed() && in_array($inv->type, ['collated', 'stay', 'internal'], true) && $inv->number && $me->canRoute('admin.invoices.email-composer') && ($inv->coversStays() || $inv->booking_id))
                                            <li><button type="button" class="dropdown-item" data-invoice-email="{{ route('admin.invoices.email-composer', $inv) }}"><i class="bi bi-envelope-paper me-2"></i>Email invoice</button></li>
                                        @endif
                                        @if($canNrm && !$inv->trashed() && ($inv->normalisee_number ? $canAmend : !$inv->normaliseeBlocker()))
                                            <li><button type="button" class="dropdown-item" data-nrm data-action="{{ route('admin.invoices.normalisee', $inv) }}" data-number="{{ $inv->normalisee_number }}" data-date="{{ $inv->normalisee_date?->toDateString() }}" data-title="{{ $inv->normalisee_number ? 'Amend Normalisée number' : 'Normalisée number for ' . $inv->displayNumber() }}"><i class="bi bi-patch-check me-2"></i>{{ $inv->normalisee_number ? 'Amend Normalisée number' : 'Add Normalisée number' }}</button></li>
                                        @endif
                                        @if(!$inv->trashed() && $inv->number && $me->isSuperAdmin())
                                            <li><button type="button" class="dropdown-item" data-renumber data-action="{{ route('admin.invoices.number', $inv) }}" data-number="{{ $inv->number }}"><i class="bi bi-pencil me-2"></i>Edit invoice number</button></li>
                                        @endif
                                        @if(!$inv->trashed() && in_array($inv->type, ['collated', 'stay', 'normalisee'], true) && $me->canRoute('admin.invoices.destroy'))
                                            <li><hr class="dropdown-divider"></li>
                                            <li><form method="POST" action="{{ route('admin.invoices.destroy', $inv) }}" data-confirm="Delete {{ $inv->displayNumber() }}? {{ $inv->type === 'collated' ? 'Its stays are unlocked; queued ones go back to the queue.' : ($inv->type === 'stay' ? 'What it billed can be invoiced again.' : 'The booking is unlocked.') }} The number is never reused.">@csrf @method('DELETE')<button class="dropdown-item text-danger"><i class="bi bi-trash me-2"></i>Delete</button></form></li>
                                        @endif
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="11"><div class="fx-empty"><i class="bi bi-receipt"></i>{{ $hasFilters || $view ? 'No invoices match.' : 'No invoices yet.' }}</div></td></tr>
                    @endforelse
                    </tbody>
                    @if($totals && $totals['count'])
                        <tfoot>
                            @if($invoices->hasPages())
                                <tr class="fx-sum page"><td colspan="8">This page · {{ $invoices->count() }} {{ \Illuminate\Support\Str::plural('invoice', $invoices->count()) }}</td>
                                    <td class="num">{{ $fmt($totals['page_tax']) }}</td><td class="num">{{ $fmt($totals['page_total']) }}</td><td></td></tr>
                            @endif
                            <tr class="fx-sum"><td colspan="8"><b>Total</b> · {{ $totals['count'] }} {{ \Illuminate\Support\Str::plural('invoice', $totals['count']) }}{{ $hasFilters || $view ? ' matching the filters' : '' }}{{ request('deleted') ? ' (deleted)' : '' }}
                                    <span class="fx-muted fx-small ms-1">· before {{ $tax }} {{ $fmt($totals['total'] - $totals['tax']) }}</span></td>
                                <td class="num">{{ $fmt($totals['tax']) }}</td><td class="num">{{ $fmt($totals['total']) }}</td><td></td></tr>
                        </tfoot>
                    @endif
                </table>
            </div>
            @if($invoices->hasPages())<div class="fx-foot">{{ $invoices->links() }}</div>@endif
        </div>
    @endif
</div>

@include('admin.invoices._nrm-modal')

@if(auth()->user()->isSuperAdmin())
    <div class="modal fade" id="renumberModal" tabindex="-1" aria-labelledby="renumberTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content">
                @csrf @method('PATCH')
                <div class="modal-header"><h5 class="modal-title" id="renumberTitle">Edit invoice number</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    <label class="form-label" for="renumberNumber">Invoice number</label>
                    <input type="text" name="number" id="renumberNumber" class="form-control" maxlength="40" required autocomplete="off">
                    <div class="form-text">It must not be used by another invoice of the same year. A number written in your current format also moves the count: the next invoice follows the highest one. The PDF copy is made again; copies already sent keep the old number.</div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn text-white" style="background:#C9A227;">Save number</button></div>
            </form>
        </div>
    </div>
@endif

@if($canCollate)
    @include('admin.invoices._collate-modal')
@endif

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.fx-table tr[data-href]').forEach(tr => tr.addEventListener('click', e => {
        if (!e.target.closest('a,button,form,.dropdown-menu')) location.href = tr.dataset.href;
    }));
    // Filters apply as soon as they change.
    document.querySelectorAll('#ivFilters [data-auto]').forEach(el => el.addEventListener('change', () => el.form.requestSubmit()));

    document.querySelectorAll('[data-renumber]').forEach(b => b.addEventListener('click', () => {
        const m = document.getElementById('renumberModal');
        m.querySelector('form').action = b.dataset.action;
        m.querySelector('[name=number]').value = b.dataset.number;
        bootstrap.Modal.getOrCreateInstance(m).show();
    }));
    document.querySelectorAll('[data-invoice-email]').forEach(b => b.addEventListener('click', () => bmOpenComposer(b.dataset.invoiceEmail, b)));
    @if(session('open_invoice_email'))
    bmOpenComposer(@json(route('admin.invoices.email-composer', session('open_invoice_email'))));
    @endif


});
</script>
@endsection
