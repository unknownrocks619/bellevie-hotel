@extends('layouts.admin')
@section('page-title', 'Lead ' . $lead->reference)
@section('content')
@php
    use App\Models\Lead;
    use App\Models\LeadActivity;
    $money = fn($v) => $currency . number_format((float) $v, 2);
    $stages = ['new', 'contacted', 'quoted', 'negotiation', 'won'];
    $currentIdx = array_search($lead->status, $stages, true);
@endphp

<style>
    .stepper { display:flex; gap:0; margin-bottom:1.5rem; }
    .stepper form { flex:1; margin:0; }
    .stepper button:disabled { cursor:default; }
    .stepper button { width:100%; border:none; padding:.6rem .5rem; font-size:.8rem; font-weight:600; background:#e9ecef; color:#666; position:relative; clip-path:polygon(0 0, calc(100% - 12px) 0, 100% 50%, calc(100% - 12px) 100%, 0 100%, 12px 50%); }
    .stepper form:first-child button { clip-path:polygon(0 0, calc(100% - 12px) 0, 100% 50%, calc(100% - 12px) 100%, 0 100%); border-radius:6px 0 0 6px; }
    .stepper button.done { background:#C9A22740; color:#8a6d12; }
    .stepper button.current { background:#C9A227; color:#fff; }
    .stepper button.won-current { background:#198754; color:#fff; }
    .stepper button:hover:not(.current) { background:#ddd; }
    .dl-row { display:flex; padding:.4rem 0; border-bottom:1px dashed #eee; font-size:.88rem; }
    .dl-row:last-child { border-bottom:none; }
    .dl-row dt { width:42%; color:#888; font-weight:500; }
    .dl-row dd { margin:0; flex:1; }
    .timeline { position:relative; padding-left:1.75rem; }
    .timeline:before { content:''; position:absolute; left:.6rem; top:0; bottom:0; width:2px; background:#eee; }
    .tl-item { position:relative; margin-bottom:1rem; }
    .tl-icon { position:absolute; left:-1.75rem; top:0; width:1.3rem; height:1.3rem; border-radius:50%; background:#fff; border:2px solid #C9A227; display:flex; align-items:center; justify-content:center; font-size:.65rem; color:#C9A227; }
    .tl-item.system .tl-icon, .tl-item.status .tl-icon { border-color:#adb5bd; color:#6c757d; }
    .tl-body { font-size:.86rem; white-space:pre-line; }
    .tl-meta { font-size:.72rem; color:#999; }
    .section-label { font-size:.75rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#C9A227; }
</style>

{{-- Header --}}
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
    <div>
        <h3 class="mb-1">{{ $lead->contact_name }}
            <span class="badge align-middle" style="font-family:Inter;font-size:.7rem;background:{{ Lead::PRIORITIES[$lead->priority]['color'] ?? '#999' }}">{{ ucfirst($lead->priority) }}</span>
        </h3>
        <div class="text-muted">
            {{ collect([$lead->position, $lead->organization])->filter()->join(' · ') }}
            <span class="ms-2 small">{{ $lead->reference }} · {{ Lead::SOURCES[$lead->source] ?? $lead->source }} · created {{ $lead->created_at->format('d M Y') }}</span>
        </div>
    </div>
    <div class="d-flex gap-2">
        @if($lead->phone)<a href="tel:{{ $lead->phone }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-telephone"></i></a>@endif
        @if($lead->email)<a href="mailto:{{ $lead->email }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-envelope"></i></a>@endif
        @canroute('admin.leads.edit')
        <a href="{{ route('admin.leads.edit', $lead) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil me-1"></i>Edit</a>
        @endcanroute
        @canroute('admin.leads.destroy')
        <form action="{{ route('admin.leads.destroy', $lead) }}" method="POST" onsubmit="return confirm('Delete this lead?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
        @endcanroute
    </div>
</div>

{{-- Alerts --}}
@if($lead->is_follow_up_overdue)
    <div class="alert alert-warning py-2"><i class="bi bi-alarm me-1"></i> Follow-up was due <strong>{{ $lead->next_follow_up_at->format('d M Y, H:i') }}</strong> ({{ $lead->next_follow_up_at->diffForHumans() }}).</div>
@endif
@if($lead->is_decision_overdue)
    <div class="alert alert-danger py-2"><i class="bi bi-exclamation-triangle me-1"></i> The client was to confirm by <strong>{{ $lead->expected_decision_date->format('d M Y') }}</strong>. Call them, then mark this lead Won or Lost.</div>
@endif
@if($lead->tax_exempt && !$lead->tax_document_received && $lead->isOpen())
    <div class="alert alert-info py-2"><i class="bi bi-file-earmark-text me-1"></i> Tax exemption claimed — waiting for document: <strong>{{ $lead->tax_exempt_document ?: 'not specified' }}</strong>.</div>
@endif
@error('proforma')<div class="alert alert-danger py-2">{{ $message }}</div>@enderror

{{-- Stage stepper --}}
<div class="stepper">
    @php $__canStatus = auth()->user()->canRoute('admin.leads.status'); @endphp
    @foreach($stages as $i => $s)
        <form action="{{ route('admin.leads.status', $lead) }}" method="POST">
            @csrf @method('PATCH')
            <input type="hidden" name="status" value="{{ $s }}">
            @php $cls = $lead->status === $s ? ($s === 'won' ? 'won-current' : 'current') : ($currentIdx !== false && $i < $currentIdx ? 'done' : ''); @endphp
            <button type="submit" class="{{ $cls }}" @if($s === 'won') onclick="return confirm('Mark this deal as WON? Staff will be alerted.')" @endif @disabled(!$__canStatus)>{{ Lead::STATUSES[$s]['label'] }}</button>
        </form>
    @endforeach
    <div class="ms-2">
        @if($lead->status === 'lost')
            <span class="btn btn-sm btn-danger disabled h-100 d-flex align-items-center">Lost{{ $lead->lost_reason ? ': ' . (Lead::LOST_REASONS[$lead->lost_reason] ?? '') : '' }}</span>
        @elseif($__canStatus)
            <button class="btn btn-sm btn-outline-danger h-100" data-bs-toggle="modal" data-bs-target="#lostModal">Mark Lost</button>
        @endif
    </div>
</div>

<div class="row">
    <div class="col-xl-8">

        <div class="row">
            <div class="col-md-6">
                <div class="card"><div class="card-body">
                    <div class="section-label mb-2">Contact</div>
                    <dl class="mb-0">
                        <div class="dl-row"><dt>Name</dt><dd>{{ $lead->contact_name }}</dd></div>
                        <div class="dl-row"><dt>Position</dt><dd>{{ $lead->position ?: '—' }}</dd></div>
                        <div class="dl-row"><dt>Institution</dt><dd>{{ $lead->organization ?: '—' }}@if($lead->organization_type)<div class="small text-muted">{{ Lead::ORGANIZATION_TYPES[$lead->organization_type] ?? '' }}</div>@endif</dd></div>
                        <div class="dl-row"><dt>Phone</dt><dd>{{ $lead->phone ?: '—' }}@if($lead->alt_phone)<div class="small">{{ $lead->alt_phone }}</div>@endif</dd></div>
                        <div class="dl-row"><dt>Email</dt><dd>{{ $lead->email ?: '—' }}</dd></div>
                        @if($lead->address)<div class="dl-row"><dt>Address</dt><dd>{{ $lead->address }}</dd></div>@endif
                        @if($lead->guest)<div class="dl-row"><dt>Guest record</dt><dd><a href="{{ route('admin.guests.show', $lead->guest) }}">{{ $lead->guest->full_name }}</a></dd></div>@endif
                    </dl>
                </div></div>
            </div>
            <div class="col-md-6">
                <div class="card"><div class="card-body">
                    <div class="section-label mb-2">Enquiry</div>
                    <dl class="mb-0">
                        <div class="dl-row"><dt>For</dt><dd>{{ Lead::ENQUIRY_TYPES[$lead->enquiry_type] ?? $lead->enquiry_type }}</dd></div>
                        <div class="dl-row"><dt>Stay</dt><dd>@if($lead->check_in){{ $lead->check_in->format('d M Y') }}@if($lead->check_out) → {{ $lead->check_out->format('d M Y') }} <span class="text-muted">({{ $lead->nights }} nights)</span>@endif @else — @endif</dd></div>
                        @php $roomItems = $lead->items->where('category', 'room'); @endphp
                        @if($roomItems->isNotEmpty())
                        <div class="dl-row"><dt>Rooms</dt><dd>@foreach($roomItems as $ri)<div>{{ $ri->description }} <span class="text-muted small">× {{ rtrim(rtrim(number_format((float) $ri->quantity, 2), '0'), '.') }}</span></div>@endforeach</dd></div>
                        @endif
                        <div class="dl-row"><dt>Guests</dt><dd>{{ $lead->adults ?? '—' }} adults{{ $lead->children ? ', ' . $lead->children . ' children' : '' }}</dd></div>
                        <div class="dl-row"><dt>Payment mode</dt><dd>{{ Lead::PAYMENT_MODES[$lead->payment_mode] ?? '—' }}</dd></div>
                        <div class="dl-row"><dt>Tax exempt</dt><dd>@if($lead->tax_exempt)<span class="text-success fw-semibold">Yes</span> — {{ $lead->tax_exempt_document ?: 'document not specified' }} <span class="badge {{ $lead->tax_document_received ? 'bg-success' : 'bg-secondary' }}">{{ $lead->tax_document_received ? 'received' : 'pending' }}</span>@else No @endif</dd></div>
                        <div class="dl-row"><dt>Confirm by</dt><dd class="{{ $lead->is_decision_overdue ? 'text-danger fw-semibold' : '' }}">{{ $lead->expected_decision_date?->format('d M Y') ?? '—' }}</dd></div>
                    </dl>
                </div></div>
            </div>
        </div>

        @if($lead->needs_conference)
        <div class="card"><div class="card-body">
            <div class="section-label mb-2"><i class="bi bi-easel"></i> Conference</div>
            <div class="row">
                <div class="col-md-6"><dl class="mb-0">
                    <div class="dl-row"><dt>People</dt><dd>{{ $lead->conference_pax ?? '—' }}</dd></div>
                    <div class="dl-row"><dt>Days</dt><dd>{{ $lead->conference_days ?? '—' }}</dd></div>
                    <div class="dl-row"><dt>Seating</dt><dd>{{ Lead::SEATING[$lead->seating_arrangement] ?? '—' }}</dd></div>
                </dl></div>
                <div class="col-md-6"><dl class="mb-0">
                    <div class="dl-row"><dt>Start date</dt><dd>{{ $lead->conference_start_date?->format('d M Y') ?? '—' }}</dd></div>
                    <div class="dl-row"><dt>Timing</dt><dd>{{ $lead->conference_start_time ? substr($lead->conference_start_time,0,5) : '?' }} – {{ $lead->conference_end_time ? substr($lead->conference_end_time,0,5) : '?' }}</dd></div>
                    <div class="dl-row"><dt>Equipment</dt><dd>{{ $lead->conference_equipment ?: '—' }}</dd></div>
                </dl></div>
            </div>
        </div></div>
        @endif

        @if($lead->special_requirements)
        <div class="card"><div class="card-body">
            <div class="section-label mb-2">Special Requirements</div>
            <div style="white-space:pre-line;">{{ $lead->special_requirements }}</div>
        </div></div>
        @endif

        {{-- Items --}}
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center py-3">
                <span>Requirements &amp; Rates</span>
                @canroute('admin.leads.edit')
                <a href="{{ route('admin.leads.edit', $lead) }}" class="btn btn-sm btn-outline-secondary">Edit items</a>
                @endcanroute
            </div>
            <div class="card-body p-0">
                <table class="table mb-0">
                    <thead><tr><th>Item</th><th>Quantity</th><th class="text-end">Rate</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                    @forelse($lead->items as $item)
                        <tr>
                            <td><span class="badge bg-light text-dark border me-1">{{ $item->category_label }}</span>{{ $item->description }}@if($item->roomType && $item->description !== $item->roomType->name) <span class="text-muted small">({{ $item->roomType->name }})</span>@endif</td>
                            <td class="small text-muted">{{ $item->quantity_label }}</td>
                            <td class="text-end">{{ $money($item->unit_price) }}</td>
                            <td class="text-end fw-semibold">{{ $money($item->amount) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-4">No rooms, hall or meals added yet. @canroute('admin.leads.edit')<a href="{{ route('admin.leads.edit', $lead) }}">Add requirements</a>@endcanroute to build a quote.</td></tr>
                    @endforelse
                    </tbody>
                    @if($lead->items->isNotEmpty())
                    <tfoot><tr><td colspan="3" class="text-end fw-semibold">Estimated value (before tax)</td><td class="text-end fw-bold">{{ $money($lead->estimated_value) }}</td></tr></tfoot>
                    @endif
                </table>
            </div>
        </div>

        {{-- Proformas --}}
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center py-3">
                <span><i class="bi bi-receipt me-1"></i> Proforma Invoices</span>
                @canroute('admin.leads.proformas.store')
                <button class="btn btn-sm text-white" style="background:#C9A227;border:none;" data-bs-toggle="collapse" data-bs-target="#proformaForm" @disabled($lead->items->isEmpty())><i class="bi bi-plus-lg me-1"></i>Generate Proforma</button>
                @endcanroute
            </div>
            <div class="collapse" id="proformaForm">
                <form action="{{ route('admin.leads.proformas.store', $lead) }}" method="POST" class="p-3 border-bottom bg-light" target="_blank" onsubmit="setTimeout(()=>location.reload(),800)">
                    @csrf
                    <div class="row g-2">
                        <div class="col-md-3"><label class="form-label small">Issue date</label><input type="date" name="issue_date" class="form-control form-control-sm" value="{{ now()->toDateString() }}" required></div>
                        <div class="col-md-3"><label class="form-label small">Valid until</label><input type="date" name="valid_until" class="form-control form-control-sm" value="{{ now()->addDays(7)->toDateString() }}"></div>
                        <div class="col-md-2"><label class="form-label small">Discount ({{ $currency }})</label><input type="number" step="0.01" min="0" name="discount" class="form-control form-control-sm" value="0"></div>
                        <div class="col-md-2"><label class="form-label small">Service charge %</label><input type="number" step="0.01" min="0" name="service_charge_rate" class="form-control form-control-sm" value="{{ $defaults['service_charge_rate'] }}"></div>
                        <div class="col-md-2"><label class="form-label small">VAT %</label><input type="number" step="0.01" min="0" name="tax_rate" class="form-control form-control-sm" value="{{ $lead->tax_exempt ? 0 : $defaults['tax_rate'] }}" @readonly($lead->tax_exempt)>@if($lead->tax_exempt)<div class="small text-success">Tax exempt</div>@endif</div>
                        <div class="col-md-6"><label class="form-label small">Notes to client</label><textarea name="notes" rows="3" class="form-control form-control-sm" placeholder="e.g. Rates include breakfast"></textarea></div>
                        <div class="col-md-6"><label class="form-label small">Terms &amp; conditions</label><textarea name="terms" rows="3" class="form-control form-control-sm">{{ $defaults['terms'] }}</textarea></div>
                    </div>
                    <button class="btn btn-sm btn-dark mt-2"><i class="bi bi-file-earmark-pdf me-1"></i>Create &amp; Open</button>
                    <span class="small text-muted ms-2">Opens a printable invoice — use “Print / Save as PDF”. Lead moves to “Proforma Sent”.</span>
                </form>
            </div>
            <div class="card-body p-0">
                <table class="table mb-0 align-middle">
                    <tbody>
                    @forelse($lead->proformas as $pf)
                        <tr>
                            <td><a href="{{ route('admin.leads.proformas.show', [$lead, $pf]) }}" target="_blank" class="fw-semibold">{{ $pf->number }}</a></td>
                            <td class="small text-muted">{{ $pf->issue_date->format('d M Y') }}@if($pf->valid_until) · valid till {{ $pf->valid_until->format('d M Y') }}@endif</td>
                            <td class="text-end fw-semibold">{{ $money($pf->total) }}</td>
                            <td class="text-end" style="width:120px;">
                                <a href="{{ route('admin.leads.proformas.show', [$lead, $pf]) }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-printer"></i></a>
                                @canroute('admin.leads.proformas.destroy')
                                <form action="{{ route('admin.leads.proformas.destroy', [$lead, $pf]) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete proforma {{ $pf->number }}?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button></form>
                                @endcanroute
                            </td>
                        </tr>
                    @empty
                        <tr><td class="text-center text-muted py-3 small">No proforma issued yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Website attribution --}}
        @if($lead->visitorSession)
        @php $vs = $lead->visitorSession; @endphp
        <div class="card"><div class="card-body">
            <div class="section-label mb-2"><i class="bi bi-graph-up"></i> Website Journey</div>
            <div class="small mb-2">
                Came from <strong>{{ $vs->source_label }}</strong>@if($vs->channel_detail !== '—') ({{ $vs->channel_detail }})@endif
                on {{ $vs->device_type }} / {{ $vs->browser }} · {{ $vs->page_views }} pages · {{ $vs->duration_label }}
                · <a href="{{ route('admin.analytics.sessions.show', $vs) }}">full session</a>
            </div>
            <ol class="small mb-0 ps-3">
                @foreach($vs->pageViews->take(15) as $pv)
                    <li><code>{{ $pv->path }}</code> <span class="text-muted">{{ $pv->viewed_at->format('H:i:s') }}</span></li>
                @endforeach
            </ol>
        </div></div>
        @endif
    </div>

    {{-- Right column --}}
    <div class="col-xl-4">
        <div class="card"><div class="card-body">
            <div class="section-label mb-2">Owner &amp; Follow-up</div>
            <form action="{{ route('admin.leads.assign', $lead) }}" method="POST" class="d-flex gap-2 mb-3">
                @csrf
                <select name="assigned_to" class="form-select form-select-sm" onchange="this.form.submit()" @disabled(!auth()->user()->canRoute('admin.leads.assign'))>
                    <option value="">Unassigned</option>
                    @foreach($users as $u)<option value="{{ $u->id }}" @selected($lead->assigned_to === $u->id)>{{ $u->name }}</option>@endforeach
                </select>
            </form>
            <div class="small">
                <div><span class="text-muted">Next follow-up:</span>
                    <strong class="{{ $lead->is_follow_up_overdue ? 'text-danger' : '' }}">{{ $lead->next_follow_up_at?->format('d M Y, H:i') ?? 'not scheduled' }}</strong></div>
                <div><span class="text-muted">Last contacted:</span> {{ $lead->last_contacted_at?->diffForHumans() ?? 'never' }}</div>
                @if($lead->closed_at)<div><span class="text-muted">Closed:</span> {{ $lead->closed_at->format('d M Y') }}</div>@endif
            </div>
        </div></div>

        @canroute('admin.leads.activity')
        <div class="card"><div class="card-body">
            <div class="section-label mb-2">Log Activity</div>
            <form action="{{ route('admin.leads.activity', $lead) }}" method="POST">
                @csrf
                <div class="btn-group btn-group-sm w-100 mb-2" role="group">
                    @foreach(LeadActivity::LOGGABLE as $t)
                        <input type="radio" class="btn-check" name="type" id="act_{{ $t }}" value="{{ $t }}" @checked($t === 'call')>
                        <label class="btn btn-outline-secondary" for="act_{{ $t }}" title="{{ LeadActivity::TYPES[$t]['label'] }}"><i class="bi {{ LeadActivity::TYPES[$t]['icon'] }}"></i></label>
                    @endforeach
                </div>
                <textarea name="body" rows="3" class="form-control form-control-sm mb-2" placeholder="What was discussed? What did they decide?" required></textarea>
                @if($lead->isOpen())
                <label class="form-label small mb-1">Next follow-up</label>
                <div class="d-flex gap-1 mb-2 flex-wrap">
                    @foreach(['Tomorrow' => now()->addDay()->setTime(10,0), 'In 3 days' => now()->addDays(3)->setTime(10,0), 'Next week' => now()->addWeek()->setTime(10,0)] as $label => $when)
                        <button type="button" class="btn btn-sm btn-outline-secondary py-0" onclick="document.getElementById('nextFu').value='{{ $when->format('Y-m-d\TH:i') }}'">{{ $label }}</button>
                    @endforeach
                </div>
                <input type="datetime-local" name="next_follow_up_at" id="nextFu" class="form-control form-control-sm mb-2">
                @endif
                <button class="btn btn-sm text-white w-100" style="background:#C9A227;border:none;">Save Activity</button>
            </form>
        </div></div>
        @endcanroute

        <div class="card"><div class="card-body">
            <div class="section-label mb-3">Timeline</div>
            <div class="timeline">
                @foreach($lead->activities as $a)
                    <div class="tl-item {{ $a->type }}">
                        <div class="tl-icon"><i class="bi {{ $a->icon }}"></i></div>
                        <div class="tl-meta">{{ $a->type_label }} · {{ $a->user->name ?? 'System' }} · <span title="{{ $a->created_at->format('d M Y H:i') }}">{{ $a->created_at->diffForHumans() }}</span></div>
                        <div class="tl-body">{{ $a->body }}</div>
                    </div>
                @endforeach
            </div>
        </div></div>
    </div>
</div>

<div class="modal fade" id="lostModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    @canroute('admin.leads.status')
    <form action="{{ route('admin.leads.status', $lead) }}" method="POST">
        @csrf @method('PATCH')
        <input type="hidden" name="status" value="lost">
        <div class="modal-header"><h6 class="modal-title">Mark lead as lost</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body">
            <label class="form-label">Reason</label>
            <select name="lost_reason" class="form-select mb-3" required>@foreach(Lead::LOST_REASONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
            <label class="form-label">Note (optional)</label>
            <textarea name="note" class="form-control" rows="2" placeholder="e.g. Went with Hotel X at a lower rate"></textarea>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger">Mark Lost</button></div>
    </form>
    @endcanroute
</div></div></div>
@endsection
