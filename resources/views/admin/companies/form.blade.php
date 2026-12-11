@extends('layouts.admin')
@section('page-title', $company->exists ? $company->name : 'New company')
@section('content')
@include('admin.invoices._ui')
@php
    use App\Models\Company;
    use App\Support\Contact;
    $me = auth()->user();
    $editing = $company->exists;
    $canSave = $editing ? $me->canRoute('admin.companies.update') : $me->canRoute('admin.companies.store');
    $hasCollated = $editing && $company->invoices()->where('type', 'collated')->exists();
    $lastEditable = !$hasCollated || $me->isSuperAdmin();
    $taxLabel = \App\Models\Setting::vatLabel();
    $i = $insights;
    $fmt = fn ($v) => ($i['currency'] ?? '$') . ' ' . number_format((float) $v, 2);
@endphp

<div class="fx">
    <div class="fx-crumb"><a href="{{ route('admin.companies.index', ['restore' => 1]) }}">Companies</a> <i class="bi bi-chevron-right" style="font-size:.6rem;"></i> {{ $editing ? $company->name : 'New company' }}</div>

    <div class="{{ $editing ? 'fx-grid' : '' }}">
        <div style="min-width:0;">
            <form method="POST" action="{{ $editing ? route('admin.companies.update', $company) : route('admin.companies.store') }}" id="coForm">
                @csrf @if($editing) @method('PUT') @endif
                <fieldset @disabled(!$canSave)>
                <section class="fx-card">
                    <div class="fx-h"><h2><i class="bi bi-buildings"></i>Company</h2>
                        <div class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" role="switch" id="coActive" name="is_active" value="1" @checked(old('is_active', $company->is_active))><label class="form-check-label fx-small" for="coActive">Active</label></div>
                    </div>
                    <div class="fx-b row g-3">
                        <div class="col-md-6"><label class="form-label fw-semibold" for="coName">Name <span class="text-danger">*</span></label>
                            <input id="coName" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $company->name) }}" required maxlength="160">
                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div class="col-md-6"><label class="form-label fw-semibold" for="coLegal">Legal name</label>
                            <input id="coLegal" name="legal_name" class="form-control" value="{{ old('legal_name', $company->legal_name) }}" maxlength="200" placeholder="As printed on invoices"></div>
                        <div class="col-md-4"><label class="form-label fw-semibold" for="coTax">{{ $taxLabel }} / tax number</label>
                            <input id="coTax" name="tax_number" class="form-control" value="{{ old('tax_number', $company->tax_number) }}" maxlength="60"></div>
                        <div class="col-md-4"><label class="form-label fw-semibold" for="coRccm">RCCM</label>
                            <input id="coRccm" name="rccm" class="form-control" value="{{ old('rccm', $company->rccm) }}" maxlength="60"></div>
                        <div class="col-md-4"><label class="form-label fw-semibold" for="coIdNat">ID Nat.</label>
                            <input id="coIdNat" name="id_nat" class="form-control" value="{{ old('id_nat', $company->id_nat) }}" maxlength="60"></div>
                        <div class="col-md-6"><label class="form-label fw-semibold" for="coAddr">Address</label>
                            <input id="coAddr" name="address" class="form-control" value="{{ old('address', $company->address) }}" maxlength="255"></div>
                        <div class="col-md-3"><label class="form-label fw-semibold" for="coCity">City</label>
                            <input id="coCity" name="city" class="form-control" value="{{ old('city', $company->city) }}" maxlength="100"></div>
                        <div class="col-md-3"><label class="form-label fw-semibold" for="coCountry">Country</label>
                            <input id="coCountry" name="country" class="form-control" value="{{ old('country', $company->country) }}" maxlength="100"></div>
                    </div>
                </section>

                <section class="fx-card">
                    <div class="fx-h"><h2><i class="bi bi-person-lines-fill"></i>Billing contact</h2></div>
                    <div class="fx-b row g-3">
                        <div class="col-md-4"><label class="form-label fw-semibold" for="coContact">Contact person</label>
                            <input id="coContact" name="contact_name" class="form-control" value="{{ old('contact_name', $company->contact_name) }}" maxlength="120"></div>
                        <div class="col-md-4"><label class="form-label fw-semibold" for="coEmail">Email</label>
                            <input id="coEmail" type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ Contact::inputValue(old('email'), $company->email) }}" placeholder="{{ Contact::placeholder($company->email) }}" maxlength="160">
                            @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div class="col-md-4"><label class="form-label fw-semibold" for="coPhone">Phone</label>
                            <input id="coPhone" name="phone" class="form-control" value="{{ Contact::inputValue(old('phone'), $company->phone) }}" placeholder="{{ Contact::placeholder($company->phone) }}" maxlength="60"></div>
                        <div class="col-12"><label class="form-label fw-semibold" for="coNotes">Notes</label>
                            <textarea id="coNotes" name="notes" rows="2" class="form-control" maxlength="3000" placeholder="Billing instructions, PO numbers to quote…">{{ old('notes', $company->notes) }}</textarea></div>
                    </div>
                </section>

                <section class="fx-card">
                    <div class="fx-h"><h2><i class="bi bi-receipt"></i>Invoicing</h2></div>
                    <div class="fx-b">
                        <div class="fx-choices mb-3" role="radiogroup" aria-label="Invoice type">
                            @foreach(Company::INVOICE_TYPES as $k => $t)
                                <label class="fx-choice"><input type="radio" name="invoice_type" value="{{ $k }}" @checked(old('invoice_type', $company->invoice_type) === $k)>
                                    <span class="c"><i class="bi {{ ['individual' => 'bi-file-earmark-text', 'collate' => 'bi-collection', 'collate_individual' => 'bi-layers'][$k] }}"></i><span><b>{{ $t['label'] }}</b><span>{{ $t['hint'] }}</span></span></span></label>
                            @endforeach
                        </div>
                        @error('invoice_type')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                        <div class="row g-3 mb-3">
                            <div class="col-md-5"><label class="form-label fw-semibold" for="coContract">Contractual amount</label>
                                <div class="input-group"><span class="input-group-text">{{ \App\Models\Setting::get('currency_symbol', '$') }}</span>
                                    <input id="coContract" type="number" step="0.01" min="0" name="contract_amount" class="form-control @error('contract_amount') is-invalid @enderror" value="{{ old('contract_amount', $company->contract_amount) }}" placeholder="0.00"></div>
                                @error('contract_amount')<div class="text-danger small">{{ $message }}</div>@enderror
                                <div class="form-text">The amount agreed in this company's contract. Leave empty if there is none.</div></div>
                        </div>
                        <div class="row g-3" id="coCollate">
                            <div class="col-md-5"><label class="form-label fw-semibold" for="coDay">Collated invoice due by</label>
                                <div class="input-group"><span class="input-group-text">day</span>
                                    <input id="coDay" type="number" name="collate_day" min="1" max="28" class="form-control @error('collate_day') is-invalid @enderror" value="{{ old('collate_day', $company->collate_day) }}">
                                    <span class="input-group-text">of the month</span></div>
                                @error('collate_day')<div class="text-danger small">{{ $message }}</div>@enderror
                                <div class="form-text">E.g. 5: November's collated invoice is due by 5 December. Shown as "due" from the 1st and "overdue" after this day.</div></div>
                            <div class="col-md-5"><label class="form-label fw-semibold" for="coLast">Last collated up to</label>
                                <input id="coLast" type="month" name="last_collated_until" class="form-control @error('last_collated_until') is-invalid @enderror" value="{{ old('last_collated_until', $company->last_collated_until?->format('Y-m')) }}" @disabled(!$lastEditable)>
                                @error('last_collated_until')<div class="text-danger small">{{ $message }}</div>@enderror
                                <div class="form-text">{{ $hasCollated ? 'Kept by the system from the collated invoices.' . ($me->isSuperAdmin() ? ' You can correct it as super admin.' : '') : 'Only if the company was already billed outside the system; otherwise leave empty.' }}</div></div>
                        </div>
                    </div>
                </section>

                <section class="fx-card">
                    <div class="fx-h"><h2><i class="bi bi-patch-check"></i>{{ $taxLabel }} exemption</h2>
                        <div class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" role="switch" id="coExempt" name="tax_exempt" value="1" @checked(old('tax_exempt', $company->tax_exempt))><label class="form-check-label fx-small" for="coExempt">Exempt</label></div>
                    </div>
                    <div class="fx-b">
                        <div class="fx-small fx-muted">Only companies can be exempt, not individuals. Switching it on needs the exemption certificate uploaded (save the company first, then add it here); legal name, tax number and address are optional but print on the invoice when filled in. Stays billed to this company can then be marked {{ $taxLabel }} exempt: they are invoiced without tax.</div>
                        @foreach(['legal_name', 'tax_number', 'address'] as $f)@error($f)<div class="text-danger small mt-1">{{ $message }}</div>@enderror @endforeach
                    </div>
                </section>
                </fieldset>

                <div class="d-flex gap-2 align-items-center mb-4">
                    @if($canSave)<button class="fx-btn gold"><i class="bi bi-check2"></i>{{ $editing ? 'Save company' : 'Add company' }}</button>@endif
                    <a href="{{ route('admin.companies.index', ['restore' => 1]) }}" class="fx-btn">Back</a>
                </div>
            </form>
            @if($editing)
                @canroute('admin.companies.destroy')
                <form method="POST" action="{{ route('admin.companies.destroy', $company) }}" data-confirm="Delete {{ $company->name }}? Its bookings and invoices keep the name; its queued stays go back to individual billing.">@csrf @method('DELETE')
                    <button class="fx-btn sm danger"><i class="bi bi-trash"></i>Delete company</button></form>
                @endcanroute
            @endif
        </div>

        @if($editing && $i)
        <div style="min-width:0;">
            @php
                $certs = $company->documents()->reorder()->latest('id')->get();
                $cert = $company->taxDocument();
                $block = $company->tax_exempt ? $company->taxExemptionBlocker() : null;
            @endphp
            <section class="fx-card">
                <div class="fx-h"><h2><i class="bi bi-patch-check"></i>{{ $taxLabel }} exemption certificate</h2>
                    @if($company->tax_exempt && !$block)<span class="fx-small" style="color:#15803D;"><i class="bi bi-check-circle-fill"></i> In order</span>
                    @elseif($company->tax_exempt)<span class="fx-small" style="color:#B45309;"><i class="bi bi-exclamation-triangle-fill"></i> Not yet usable</span>
                    @else<span class="fx-small fx-muted">Not exempt</span>@endif
                </div>
                <div class="fx-b">
                    @if($block)<div class="fx-small mb-2" style="color:#B45309;">{{ $block }}</div>@endif
                    @forelse($certs as $d)
                        @php [$dl, $df, $db] = $d->statusStyle(); @endphp
                        <div class="d-flex align-items-center justify-content-between gap-2 py-1">
                            @if($me->canRoute('admin.documents.show'))<a href="{{ route('admin.documents.show', $d) }}" class="text-decoration-none fw-semibold fx-small">{{ $d->title }}</a>@else<span class="fx-small fw-semibold">{{ $d->title }}</span>@endif
                            <span class="fx-small" style="color:{{ $df }};background:{{ $db }};border-radius:20px;padding:1px 8px;">{{ $d->current_version_id ? $dl : 'No PDF yet' }}</span>
                        </div>
                    @empty
                        <div class="fx-small fx-muted">No certificate yet.</div>
                    @endforelse
                    @if(!$cert && $me->canRoute('admin.companies.tax-document') && $me->canRoute('admin.documents.store'))
                        <form method="POST" action="{{ route('admin.companies.tax-document', $company) }}" class="mt-2">@csrf
                            <button class="fx-btn sm gold"><i class="bi bi-upload"></i>Add the certificate</button>
                            <div class="fx-small fx-muted mt-1">Creates the document; then upload its PDF on the next page.</div></form>
                    @endif
                </div>
            </section>
            @php $s = $i['status']; @endphp
            @if($s)
                @php $map = ['ok' => ['ok', 'bi-check-circle', 'Collation up to date'], 'due' => ['due', 'bi-hourglass-split', 'Collated invoice due'], 'overdue' => ['overdue', 'bi-exclamation-octagon', 'Collated invoice overdue']][$s['state']]; @endphp
                <div class="fx-alert {{ $map[0] }} mb-3">
                    <i class="bi {{ $map[1] }} i"></i>
                    <div style="flex:1;min-width:0;"><b>{{ $map[2] }}</b>
                        <div class="fx-small">@if($s['count']){{ $s['count'] }} {{ \Illuminate\Support\Str::plural('stay', $s['count']) }} up to {{ $s['to']->format('M Y') }} not collated @if($s['due']) · due {{ $s['due']->format('d M Y') }}@endif @else Nothing waiting up to {{ $s['to']->format('M Y') }}.@endif</div>
                        @if($i['last_collated'])<div class="fx-small mt-1">Last: {{ $i['last_collated']->number }} ({{ $i['last_collated']->period_from?->format('M Y') }}–{{ $i['last_collated']->period_to?->format('M Y') }})@if($i['last_collated']->normalisee_number) · Normalisée {{ $i['last_collated']->normalisee_number }}@endif</div>@endif
                    </div>
                    @if($s['count'])@canroute('admin.invoices.collate')<a href="{{ route('admin.invoices.index', ['collate' => $company->id]) }}" class="fx-btn sm">Collate now</a>@endcanroute @endif
                </div>
            @endif

            <section class="fx-card">
                <div class="fx-h"><h2><i class="bi bi-graph-up"></i>Insights</h2><span class="fx-small fx-muted">{{ now()->format('Y') }}</span></div>
                <div class="fx-kpis k4" style="grid-template-columns:repeat(2, minmax(0,1fr));">
                    <a class="fx-kpi" href="{{ route('admin.invoices.index', ['company' => $company->id]) }}" style="border-bottom:1px solid var(--line);"><div class="l"><i class="bi bi-cash-coin"></i>Revenue this year</div><div class="v">{{ $fmt($i['revenue_year']) }}</div><div class="t">checked-out stays</div></a>
                    <div class="fx-kpi {{ $i['balance'] > 0 ? 'warn' : '' }}" style="border-bottom:1px solid var(--line);border-right:0;"><div class="l"><i class="bi bi-wallet2"></i>Balance due</div><div class="v">{{ $fmt($i['balance']) }}</div><div class="t">{{ $i['unpaid_stays'] }} {{ \Illuminate\Support\Str::plural('stay', $i['unpaid_stays']) }} not fully paid</div></div>
                    <div class="fx-kpi"><div class="l"><i class="bi bi-calendar-check"></i>Stays</div><div class="v">{{ $i['stays_month'] }}</div><div class="t">this month · {{ $i['stays_year'] }} this year</div></div>
                    <div class="fx-kpi {{ $i['not_invoiced'] ? 'warn' : '' }}" style="border-right:0;"><div class="l"><i class="bi bi-inboxes"></i>Waiting</div><div class="v">{{ $i['queued']->count() }}</div><div class="t">queued · {{ $i['not_invoiced'] }} checked out, not invoiced or queued</div></div>
                </div>
                @php $max = max(1, $i['chart']->max('value')); @endphp
                <div class="fx-b" style="border-top:1px solid var(--line);">
                    <div class="fx-small fx-muted mb-1">Revenue by month (check-out)</div>
                    <div class="fx-bars">
                        @foreach($i['chart'] as $bar)
                            <div class="fx-bar {{ $bar['value'] ? '' : 'zero' }}" title="{{ $bar['label'] }}: {{ $fmt($bar['value']) }}"><div class="col" style="height:{{ max(3, round($bar['value'] / $max * 100)) }}%;"></div><div class="k">{{ $bar['label'] }}</div></div>
                        @endforeach
                    </div>
                </div>
            </section>

            @if($i['queued']->isNotEmpty())
            <section class="fx-card">
                <div class="fx-h"><h2><i class="bi bi-inboxes"></i>In the collation queue</h2><span class="fx-small fx-muted">{{ $i['queued']->count() }}</span></div>
                @foreach($i['queued'] as $b)
                    <a href="{{ route('admin.bookings.show', $b) }}" class="d-flex justify-content-between gap-2 px-3 py-2 text-decoration-none text-reset" style="border-bottom:1px solid var(--line);">
                        <span><b>{{ $b->booking_reference }}</b> <span class="fx-small fx-muted">· {{ $b->guest_name }} · out {{ $b->check_out->format('d M') }}</span></span>
                        <span class="fx-small fw-semibold">{{ $fmt($b->due_amount) }}</span>
                    </a>
                @endforeach
            </section>
            @endif

            <section class="fx-card">
                <div class="fx-h"><h2><i class="bi bi-receipt"></i>Recent invoices</h2>@canroute('admin.invoices.index')<a href="{{ route('admin.invoices.index', ['company' => $company->id]) }}" class="fx-btn sm">All</a>@endcanroute</div>
                @forelse($i['invoices'] as $inv)
                    @php $ts = $inv->typeStyle(); @endphp
                    <div class="d-flex justify-content-between align-items-center gap-2 px-3 py-2" style="border-bottom:1px solid var(--line);">
                        <div style="min-width:0;"><span class="fw-semibold">{{ $inv->displayNumber() }}</span> <span class="fx-pill ms-1" style="background:{{ $ts['bg'] }};color:{{ $ts['fg'] }};">{{ $ts['label'] }}</span>
                            <div class="fx-small fx-muted">{{ $inv->issue_date?->format('d M Y') }}@if($inv->booking) · {{ $inv->booking->booking_reference }}@endif @if($inv->normalisee_number && $inv->number) · Normalisée {{ $inv->normalisee_number }}@endif</div></div>
                        <span class="fx-small fw-semibold">{{ $fmt($inv->total) }}</span>
                    </div>
                @empty
                    <div class="fx-b fx-small fx-muted">No invoices yet.</div>
                @endforelse
            </section>

            <section class="fx-card">
                <div class="fx-h"><h2><i class="bi bi-calendar-check"></i>Recent stays</h2></div>
                @forelse($i['recent'] as $b)
                    @php $paid = (float) $b->paid_amount; $due = (float) $b->due_amount; @endphp
                    <a href="{{ route('admin.bookings.show', $b) }}" class="d-flex justify-content-between gap-2 px-3 py-2 text-decoration-none text-reset" style="border-bottom:1px solid var(--line);">
                        <span style="min-width:0;"><b>{{ $b->booking_reference }}</b> <span class="fx-small fx-muted">· {{ $b->guest_name }} · {{ $b->check_in->format('d M') }}–{{ $b->check_out->format('d M') }}</span></span>
                        <span class="fx-small {{ $due - $paid > 0.009 ? '' : 'fx-up' }}" @if($due - $paid > 0.009) style="color:#B45309;" @endif>{{ $due - $paid > 0.009 ? $fmt($due - $paid) . ' due' : 'Paid' }}</span>
                    </a>
                @empty
                    <div class="fx-b fx-small fx-muted">No stays billed to this company yet.</div>
                @endforelse
            </section>
        </div>
        @endif
    </div>
</div>
<script>
(function () {
    const box = document.getElementById('coCollate');
    const sync = () => { const v = (document.querySelector('input[name=invoice_type]:checked') || {}).value; box.style.display = v === 'individual' ? 'none' : ''; };
    document.querySelectorAll('input[name=invoice_type]').forEach(r => r.addEventListener('change', sync));
    sync();
})();
</script>
@endsection
