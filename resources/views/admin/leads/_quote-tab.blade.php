{{-- Quote and payments tab: requirement lines, proformas, payments and the invoice / Normalisée record. Variables come from leads/show. --}}
<div class="ld-stack">
                    @include('admin.leads._rates-card', ['ctx' => 'qt'])
                    <div class="ld-card" id="lead-proformas">
                        <div class="ld-card-h"><h3><i class="bi bi-file-earmark-text"></i>Proformas</h3>
                            @if($canProforma)<button type="button" class="lx-btn sm" data-new-proforma><i class="bi bi-plus-lg"></i>New proforma</button>@endif
                        </div>
                        <div class="ld-card-b">
                        @if($lead->proformas->isNotEmpty())
                            <div class="row g-2">
                                @php $canPrint = auth()->user()->canRoute('admin.leads.proformas.show'); @endphp
                                @foreach($lead->proformas as $pf)
                                    @php $onlyOfCurrent = $pf->requirement_version === $lead->requirement_version && $lead->currentProformas()->count() === 1; @endphp
                                    <div class="col-md-6">
                                        <div class="ld-pf {{ $loop->first ? '' : 'old' }}">
                                            <span class="ic"><i class="bi bi-file-earmark-text"></i></span>
                                            <div style="flex:1;min-width:0;">
                                                @if($canPrint)<a href="{{ route('admin.leads.proformas.show', [$lead, $pf]) }}" target="_blank" class="fw-semibold text-reset text-decoration-none">{{ $pf->number }}</a>@else<span class="fw-semibold">{{ $pf->number }}</span>@endif
                                                @if($loop->first)<span class="lx-pill" style="background:var(--lx-gold50);color:var(--lx-gold700);height:18px;font-size:.66rem;">Latest</span>@endif
                                                <div class="lx-muted lx-small">Requirement v{{ $pf->requirement_version }} · {{ $pf->issue_date->format('d M') }}@if($pf->valid_until) · valid till {{ $pf->valid_until->format('d M') }}@endif</div>
                                            </div>
                                            <div class="fw-semibold text-nowrap">{{ $money0($pf->total) }}</div>
                                            @if($canPrint)<a href="{{ route('admin.leads.proformas.show', [$lead, $pf]) }}" target="_blank" class="lx-btn ghost icon sm" title="Print" aria-label="Print {{ $pf->number }}"><i class="bi bi-printer"></i></a>@endif
                                            @if(isset($attachableDocs['proforma:' . $pf->id]) && $lead->email && auth()->user()->canRoute('admin.leads.emails.store'))<button type="button" class="lx-btn ghost icon sm" data-email-doc="proforma:{{ $pf->id }}" title="Send {{ $pf->number }} by email" aria-label="Send {{ $pf->number }} by email" style="color:#8A6D12;"><i class="bi bi-envelope-paper"></i></button>@endif @if(isset($attachableDocs['proforma:' . $pf->id]) && !$lead->email && auth()->user()->canRoute('admin.leads.emails.store'))<span class="d-inline-block" title="This lead has no email address. Add one under Contact to send {{ $pf->number }} by email."><button type="button" class="lx-btn ghost icon sm" disabled style="opacity:.45;pointer-events:none;"><i class="bi bi-envelope-paper"></i></button></span>@endif
                                            @if($loop->first && $canInvoice)<button type="button" class="lx-btn ghost icon sm" data-bs-toggle="modal" data-bs-target="#leadInvoiceModal" title="Generate invoice from {{ $pf->number }}" aria-label="Generate invoice from {{ $pf->number }}" style="color:#8A6D12;"><i class="bi bi-receipt"></i></button>@endif
                                            @canroute('admin.leads.proformas.destroy')
                                            <form action="{{ route('admin.leads.proformas.destroy', [$lead, $pf]) }}" method="POST" data-confirm="{{ 'Delete proforma ' . $pf->number . '?' . ($onlyOfCurrent ? ' The requirements it locks become editable again.' : '') }}">@csrf @method('DELETE')
                                                <button class="lx-btn ghost icon sm" title="Delete" aria-label="Delete {{ $pf->number }}" style="color:#DC2626;"><i class="bi bi-trash"></i></button></form>
                                            @endcanroute
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="lx-muted lx-small">No proforma issued yet.@if($canProforma && $lead->items->isNotEmpty()) Use <b>Generate proforma</b> on the lines above.@endif</div>
                        @endif
                        </div>
                    </div>
                    @if($showPayments)@include('admin.leads._payments-card')@endif
                    <div class="ld-card" id="lead-invoice">
                        <div class="ld-card-h"><h3><i class="bi bi-receipt"></i>Invoice</h3>
                            <div class="d-flex gap-2">
                                @if($canNrmSend)<button type="button" class="lx-btn sm" style="color:#15803D;border-color:#BBE5C8;" data-bs-toggle="modal" data-bs-target="#normaliseeModal" data-open-dgi="lead-{{ $lead->id }}"><i class="bi bi-send"></i><span>Send to Normalisée</span></button>@endif
                                @if($canInvoice)<button type="button" class="lx-btn dark sm" data-bs-toggle="modal" data-bs-target="#leadInvoiceModal"><i class="bi bi-receipt"></i>Generate invoice</button>@endif
                            </div>
                        </div>
                        <div class="ld-card-b">
                        @if($leadInvoice)
                            @php $canOpenInv = auth()->user()->canRoute('admin.leads.invoices.show') && $leadInvoice->number; @endphp
                            <div class="ld-pf">
                                <span class="ic" style="background:{{ $normRecord ? '#15803D' : '#0D1B2A' }};color:#fff;"><i class="bi {{ $normRecord ? 'bi-patch-check' : 'bi-receipt' }}"></i></span>
                                <div style="flex:1;min-width:0;">
                                    @if($canOpenInv)<a href="{{ route('admin.leads.invoices.show', [$lead, $leadInvoice]) }}" target="_blank" class="fw-semibold text-reset text-decoration-none">{{ $leadInvoice->displayNumber() }}</a>@else<span class="fw-semibold">{{ $leadInvoice->displayNumber() }}</span>@endif
                                    <div class="lx-muted lx-small">{{ $leadInvoice->issue_date->format('d M Y') }} · from {{ $leadInvoice->lead_snapshot['proforma'] ?? 'proforma' }}@if($leadInvoice->creator) · by {{ $leadInvoice->creator->name }}@endif</div>
                                    @if($leadInvoice->normalisee_number)
                                        <div class="lx-small" style="color:#15803D;"><i class="bi bi-patch-check-fill"></i> Normalisée <b>{{ $leadInvoice->normalisee_number }}</b>@if($leadInvoice->normalisee_date) · {{ $leadInvoice->normalisee_date->format('d M Y') }}@endif
                                            @if($canNrmAmend)<button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline" style="font-size:.76rem;" data-nrm-edit data-action="{{ route('admin.invoices.normalisee', $leadInvoice) }}" data-title="Amend Normalisée number" data-number="{{ $leadInvoice->normalisee_number }}" data-date="{{ $leadInvoice->normalisee_date?->toDateString() }}">Amend</button>@endif</div>
                                    @elseif($canNrmRecord)
                                        <button type="button" class="btn btn-link btn-sm p-0 align-baseline" style="font-size:.76rem;color:#15803D;" data-nrm-edit data-action="{{ route('admin.invoices.normalisee', $leadInvoice) }}" data-title="Record Normalisée number" data-number="" data-date="{{ today()->toDateString() }}"><i class="bi bi-patch-plus"></i> Record Normalisée number</button>
                                    @endif
                                    @if($normRecord)<div class="lx-muted lx-small">Only the Normalisée number is recorded: generate our invoice to print it. It keeps this number.</div>
                                    @else
                                    <div class="ld-inv-pdf {{ $leadInvoice->pdf_public_id ? 'text-success' : 'text-danger' }}">
                                        @if($leadInvoice->pdf_public_id)<i class="bi bi-cloud-check"></i> PDF saved (private){{ $leadInvoice->pdf_stored_at ? ' · ' . $leadInvoice->pdf_stored_at->format('d M, H:i') : '' }}
                                        @else<i class="bi bi-cloud-slash"></i> PDF not saved yet{{ $leadInvoice->pdf_error ? ': ' . \Illuminate\Support\Str::limit($leadInvoice->pdf_error, 120) : '' }} — Download PDF tries again.@endif
                                    </div>
                                    @endif
                                </div>
                                <div class="fw-semibold text-nowrap">{{ $money($leadInvoice->total) }}</div>
                                @if($canOpenInv)
                                    <a href="{{ route('admin.leads.invoices.pdf', [$lead, $leadInvoice]) }}" class="lx-btn ghost icon sm" title="Download PDF" aria-label="Download {{ $leadInvoice->number }} as PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                                    <a href="{{ route('admin.leads.invoices.show', [$lead, $leadInvoice]) }}" target="_blank" class="lx-btn ghost icon sm" title="Open / print" aria-label="Open {{ $leadInvoice->number }}"><i class="bi bi-printer"></i></a>
                                @endif
                                @if(isset($attachableDocs['invoice:' . $leadInvoice->id]) && $lead->email && auth()->user()->canRoute('admin.leads.emails.store'))<button type="button" class="lx-btn ghost icon sm" data-email-doc="invoice:{{ $leadInvoice->id }}" title="Send {{ $leadInvoice->number }} by email" aria-label="Send {{ $leadInvoice->number }} by email" style="color:#8A6D12;"><i class="bi bi-envelope-paper"></i></button>@endif @if(isset($attachableDocs['invoice:' . $leadInvoice->id]) && !$lead->email && auth()->user()->canRoute('admin.leads.emails.store'))<span class="d-inline-block" title="This lead has no email address. Add one under Contact to send {{ $leadInvoice->number }} by email."><button type="button" class="lx-btn ghost icon sm" disabled style="opacity:.45;pointer-events:none;"><i class="bi bi-envelope-paper"></i></button></span>@endif
                                @canroute('admin.leads.invoices.destroy')
                                <form action="{{ route('admin.leads.invoices.destroy', [$lead, $leadInvoice]) }}" method="POST" data-confirm="Delete {{ $normRecord ? 'the Normalisée record ' . $leadInvoice->displayNumber() : 'invoice ' . $leadInvoice->number }}? {{ $normRecord ? 'The number can be used again.' : 'The number is not reused.' }} The lead's stage can be changed again.">@csrf @method('DELETE')
                                    <button class="lx-btn ghost icon sm" title="Delete" aria-label="Delete {{ $leadInvoice->displayNumber() }}" style="color:#DC2626;"><i class="bi bi-trash"></i></button></form>
                                @endcanroute
                            </div>
                        @elseif($leadBookings->isNotEmpty())
                            <div class="lx-muted lx-small">This lead has a booking ({{ $wonInfo['booked'] }}): it is invoiced from the booking page after check-out.</div>
                        @else
                            <div class="lx-muted lx-small">{{ $invoiceBlocker ?? 'No invoice yet.' }}</div>
                        @endif
                        @foreach($pastInvoices as $old)
                            <div class="lx-muted lx-small mt-1"><i class="bi bi-trash3"></i> {{ $old->displayNumber() }} ({{ $money($old->total) }}) deleted {{ $old->deleted_at->format('d M Y') }}@if($old->deleter) by {{ $old->deleter->name }}@endif</div>
                        @endforeach
                        </div>
                    </div>
</div>
