{{--
    "Requirements and rates" card, used on the Overview and Quote tabs ($ctx = 'ov' | 'qt').
    View the lines, edit them in place (admin.leads.quick-update, section "rates"),
    and generate a proforma right here without leaving the card.
--}}
@php
    $locked = $lead->requirementsLocked();
    $lockedBy = $lead->currentProformas();
    $lockedForMe = $lead->requirementsLockedFor(auth()->user()); // super admin is never locked out
    $canEditRates = auth()->user()->canRoute('admin.leads.quick-update') && !$lockedForMe;
    $canAmend = $locked && auth()->user()->canRoute('admin.leads.requirements.amend');
    $canPf = auth()->user()->canRoute('admin.leads.proformas.store') && !$lockedForMe;
    $canPrintPf = auth()->user()->canRoute('admin.leads.proformas.show');
    $pfCount = $lead->proformas->count();
    $history = $lead->requirementHistory();
    $v = $lead->requirement_version;
    $tabName = $ctx === 'qt' ? 'quote' : 'overview';
    // Stay dates belong to the lead (they drive the booking); shown here beside the room lines.
    $hasRooms = $lead->items->contains('category', 'room');
@endphp
<div class="ld-card ov-card" data-section="rates" id="{{ $ctx }}-rates">
    <div class="ld-card-h">
        <div>
            <h3><i class="bi bi-list-check"></i>Requirements and rates</h3>
            @if($v > 1 || $locked)
                <div class="d-flex gap-1 mt-1">
                    <span class="lx-pill" style="background:#F3F4F6;color:#374151;height:20px;font-size:.68rem;">Version {{ $v }}</span>
                    @if($locked)<span class="lx-pill" style="background:#EFF4FF;color:#1D4ED8;height:20px;font-size:.68rem;"><i class="bi bi-lock-fill"></i>{{ $lockedForMe ? 'Locked' : 'Locked for staff' }}</span>@else<span class="lx-pill" style="background:#ECFDF3;color:#15803D;height:20px;font-size:.68rem;"><i class="bi bi-pencil"></i>Draft</span>@endif
                </div>
            @endif
        </div>
        <div class="d-flex gap-2 align-items-center">
            @if($ctx === 'ov' && $pfCount)<a href="#quote" class="lx-btn ghost sm" data-open-tab="quote"><i class="bi bi-receipt"></i>{{ $pfCount }} {{ \Illuminate\Support\Str::plural('proforma', $pfCount) }}</a>@endif
            @if($canEditRates)<button type="button" class="lx-btn ghost sm ov-edit-btn" data-ov-edit aria-label="Edit requirements and rates"><i class="bi bi-pencil"></i>{{ $lead->items->isEmpty() ? 'Add' : 'Edit' }}</button>@endif
            @if($canAmend)
                <form method="POST" action="{{ route('admin.leads.requirements.amend', $lead) }}" class="m-0"
                      data-confirm="{{ 'Start requirement version ' . ($v + 1) . '? It copies these lines so you can change them. ' . $lockedBy->pluck('number')->join(', ') . ' keeps version ' . $v . ' exactly as it is.' }}"
                      onsubmit="sessionStorage.setItem('ldReturn', JSON.stringify({ y: scrollY, card: '{{ $ctx }}-rates', tab: '{{ $tabName }}' }));">
                    @csrf <input type="hidden" name="_tab" value="{{ $tabName }}">
                    <button type="submit" class="lx-btn sm ov-edit-btn" title="Copy these lines into a new version you can edit"><i class="bi bi-files"></i>New requirement</button>
                </form>
            @endif
            @if($canPf && $lead->items->isNotEmpty())
                <button type="button" class="lx-btn gold sm ov-edit-btn" data-bs-toggle="collapse" data-bs-target="#{{ $ctx }}-pf" aria-expanded="false" aria-controls="{{ $ctx }}-pf"><i class="bi bi-receipt"></i>Generate proforma</button>
            @endif
        </div>
    </div>

    <div class="ld-card-b">
    <div class="ov-view">
        @if($hasRooms)
            <div class="d-flex flex-wrap gap-4 lx-small mb-2">
                <span><span class="lx-muted">Check-in</span> <b>{{ $lead->check_in?->format('D, d M Y') ?? 'Not set' }}</b></span>
                <span><span class="lx-muted">Check-out</span> <b>{{ $lead->check_out?->format('D, d M Y') ?? 'Not set' }}</b></span>
                @if($lead->nights)<span class="lx-muted">{{ $lead->nights }} {{ \Illuminate\Support\Str::plural('night', $lead->nights) }}</span>@endif
            </div>
        @endif
        @if($lead->items->isNotEmpty())
            <table class="ld-rates">
                @foreach($lead->items as $item)
                    <tr>
                        <td><span class="lx-tag">{{ $item->category_label }}</span></td>
                        <td style="width:100%;">{{ $item->description }}@if($item->roomType && $item->description !== $item->roomType->name && !str_contains($item->description, $item->roomType->name)) <span class="lx-muted lx-small">({{ $item->roomType->name }})</span>@endif
                            <div class="lx-muted lx-small">{{ $item->quantity_label }}@if($item->hasOwnStay()) <span class="lx-tag ms-1"><i class="bi bi-calendar3"></i>{{ \App\Models\LeadItem::stayText($item->check_in, $item->check_out) }}</span>@endif</div></td>
                        <td class="num lx-sub">{{ $currency }} {{ number_format((float) $item->unit_price, 2) }}@if($item->price_includes_vat)<div class="lx-muted lx-small">incl. {{ $vat }}</div>@endif</td>
                        <td class="num fw-semibold">{{ $currency }} {{ number_format((float) $item->amount, 2) }}</td>
                    </tr>
                @endforeach
            </table>
            <div class="d-flex justify-content-end gap-4 pt-3 mt-1" style="border-top:1px solid var(--lx-line);">
                <span class="lx-sub">Estimated value{{ $lead->items->contains('price_includes_vat', true) ? '' : ' (before tax)' }}</span>
                <span class="fw-bold">{{ $currency }} {{ number_format((float) $lead->estimated_value, 2) }}</span>
            </div>
            @if($locked)
                <div class="d-flex gap-2 align-items-start mt-3 lx-small" style="background:#F5F8FF;border:1px solid #DCE6FB;border-radius:10px;padding:10px 12px;color:#1E3A8A;">
                    <i class="bi bi-lock-fill mt-1"></i>
                    <div>Quoted in
                        @foreach($lockedBy as $pf)@if($canPrintPf)<a href="{{ route('admin.leads.proformas.show', [$lead, $pf]) }}" target="_blank" class="fw-semibold" style="color:inherit;">{{ $pf->number }}</a>@else<b>{{ $pf->number }}</b>@endif{{ $loop->last ? '' : ', ' }}@endforeach
                        on {{ $lockedBy->last()->created_at->format('d M Y') }}, so {{ $lockedForMe ? "these lines can't change" : 'staff can\'t change these lines or generate another proforma' }}.
                        @if(!$lockedForMe)As super admin you still can; issued proformas keep the lines they were made with.@if($canAmend) Use <b>New requirement</b> to keep this as a version in the history.@endif
                        @elseif($canAmend)To amend rooms or rates, use <b>New requirement</b>: it copies them into version {{ $v + 1 }} and the proforma keeps this version.@else Ask someone who can edit leads to start a new requirement version.@endif
                    </div>
                </div>
            @endif
        @else
            <div class="ov-none">No rooms, hall or meals priced yet.@if($canEditRates) <a href="#" data-ov-edit style="color:var(--lx-gold700);">Add requirements</a> to build a quote.@endif</div>
        @endif

        @if($canPf && $lead->items->isNotEmpty())
        <div class="collapse" id="{{ $ctx }}-pf">
            <form action="{{ route('admin.leads.proformas.store', $lead) }}" method="POST" class="ov-pf" style="background:#F7F8FA;border:1px solid var(--lx-line);border-radius:10px;padding:14px;margin-top:14px;" target="_blank" onsubmit="if (this.email_after && this.email_after.checked) { this.target = '_self'; return; } setTimeout(() => { sessionStorage.setItem('ldReturn', JSON.stringify({ y: scrollY, card: '{{ $ctx }}-rates', tab: '{{ $ctx === 'qt' ? 'quote' : 'overview' }}' })); location.reload(); }, 800)">
                @csrf
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div class="fw-semibold" style="font-size:.86rem;"><i class="bi bi-receipt me-1" style="color:var(--lx-gold700);"></i>New proforma from these lines</div>
                    <button type="button" class="btn-close" style="font-size:.6rem;" data-bs-toggle="collapse" data-bs-target="#{{ $ctx }}-pf" aria-label="Close"></button>
                </div>
                <div class="row g-2">
                    <div class="col-md-3"><label class="form-label" for="{{ $ctx }}PfIssue">Issue date</label><input type="date" id="{{ $ctx }}PfIssue" name="issue_date" class="form-control" value="{{ now()->toDateString() }}" required></div>
                    <div class="col-md-3"><label class="form-label" for="{{ $ctx }}PfValid">Valid until</label><input type="date" id="{{ $ctx }}PfValid" name="valid_until" class="form-control" value="{{ now()->addDays(7)->toDateString() }}"></div>
                    @php $__rates = \App\Models\RateType::ordered(); $__rateDefault = \App\Models\RateType::suggestedFor($lead->organization_type)?->id; @endphp
                    @if($__rates->isNotEmpty())
                    <div class="col-md-3"><label class="form-label" for="{{ $ctx }}PfRate">Rate type</label>
                        <select id="{{ $ctx }}PfRate" name="rate_type_id" class="form-select" data-pf-rate="{{ $ctx }}PfDisc">
                            <option value="" data-pct="0">No rate type</option>
                            @foreach($__rates as $__r)<option value="{{ $__r->id }}" data-pct="{{ (float) $__r->discount_percent }}" @selected($__r->id === $__rateDefault)>{{ $__r->label() }}</option>@endforeach
                        </select></div>
                    @endif
                    <div class="col-md-2"><label class="form-label" for="{{ $ctx }}PfDisc">Discount ({{ $currency }})</label><input type="number" id="{{ $ctx }}PfDisc" step="0.01" min="0" name="discount" class="form-control" value="0" data-manual-placeholder="0"></div>
                    <div class="col-md-2"><label class="form-label" for="{{ $ctx }}PfSc">Service charge %</label><input type="number" id="{{ $ctx }}PfSc" step="0.01" min="0" name="service_charge_rate" class="form-control" value="{{ $defaults['service_charge_rate'] }}"></div>
                    <div class="col-md-2"><label class="form-label" for="{{ $ctx }}PfTax">{{ $vat }} %</label><input type="number" id="{{ $ctx }}PfTax" step="0.01" min="0" name="tax_rate" class="form-control" value="{{ $lead->tax_exempt ? 0 : $defaults['tax_rate'] }}" @readonly($lead->tax_exempt)>@if($lead->tax_exempt)<div class="lx-small text-success">Exempt</div>@endif</div>
                    <div class="col-md-6"><label class="form-label" for="{{ $ctx }}PfNotes">Notes to client</label><textarea id="{{ $ctx }}PfNotes" name="notes" rows="3" class="form-control" placeholder="Rates include breakfast"></textarea></div>
                    <div class="col-md-6"><label class="form-label" for="{{ $ctx }}PfTerms">Terms and conditions</label><textarea id="{{ $ctx }}PfTerms" name="terms" rows="3" class="form-control">{{ $defaults['terms'] }}</textarea></div>
                </div>
                @if($lead->email && auth()->user()->canRoute('admin.leads.emails.store') && auth()->user()->canRoute('admin.leads.proformas.show'))
                <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="email_after" value="1" id="{{ $ctx }}PfEmail"><label class="form-check-label" for="{{ $ctx }}PfEmail" style="font-size:.84rem;">Email it to {{ \Illuminate\Support\Str::before($lead->contact_name, ' ') ?: $lead->contact_name }} after creating <span class="lx-muted lx-small">(opens the email with the PDF attached instead of the print page; nothing is sent until you press Send)</span></label></div>
                @endif
                <div class="d-flex align-items-center gap-2 mt-2 flex-wrap">
                    <button class="lx-btn dark"><i class="bi bi-file-earmark-pdf"></i>Create and open</button>
                    <span class="lx-muted lx-small">Opens the printable proforma in a new tab. @php $__quoteTo = \App\Models\LeadStatus::book()->trigger('progress', 'proforma_issued')?->status; @endphp @if($__quoteTo)The lead moves to “{{ $__quoteTo->name }}”.@endif</span>
                </div>
            </form>
        </div>
        @endif
    </div>

    @if($history->isNotEmpty())
        <div class="mt-3 pt-3" style="border-top:1px dashed var(--lx-line2);">
            <button type="button" class="lx-btn ghost sm" data-bs-toggle="collapse" data-bs-target="#{{ $ctx }}-hist" aria-expanded="false" aria-controls="{{ $ctx }}-hist"><i class="bi bi-clock-history"></i>Earlier versions ({{ $history->count() }})</button>
            <div class="collapse" id="{{ $ctx }}-hist">
                @foreach($history as $h)
                    <div style="border:1px solid var(--lx-line);border-radius:10px;padding:10px 12px;margin-top:10px;background:#FCFCFD;">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-1">
                            <div class="fw-semibold" style="font-size:.84rem;">Version {{ $h->version }} <span class="lx-muted fw-normal lx-small">· quoted {{ $h->quoted_at->format('d M Y') }}</span></div>
                            <div class="d-flex gap-1 flex-wrap">
                                @foreach($h->proformas as $pf)
                                    @if($canPrintPf)<a href="{{ route('admin.leads.proformas.show', [$lead, $pf]) }}" target="_blank" class="lx-tag text-decoration-none"><i class="bi bi-receipt"></i>{{ $pf->number }}</a>@else<span class="lx-tag"><i class="bi bi-receipt"></i>{{ $pf->number }}</span>@endif
                                @endforeach
                            </div>
                        </div>
                        <table class="ld-rates">
                            @foreach($h->items as $it)
                                <tr>
                                    <td><span class="lx-tag">{{ \App\Models\LeadItem::CATEGORIES[$it['category'] ?? '']['label'] ?? ucfirst($it['category'] ?? '') }}</span></td>
                                    <td style="width:100%;">{{ $it['description'] ?? '' }}<div class="lx-muted lx-small">{{ $it['qty_label'] ?? '' }}@if($stay = \App\Models\LeadItem::stayText($it['check_in'] ?? null, $it['check_out'] ?? null)) · {{ $stay }}@endif</div></td>
                                    <td class="num fw-semibold">{{ $currency }} {{ number_format((float) ($it['gross_amount'] ?? $it['amount'] ?? 0), 2) }}</td>
                                </tr>
                            @endforeach
                        </table>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if($canEditRates)
    <form class="ov-form" method="POST" action="{{ route('admin.leads.quick-update', $lead) }}" novalidate data-items data-currency="{{ $currency }}">
        @csrf @method('PATCH')
        <input type="hidden" name="_section" value="rates">
        <div class="row g-2 mb-3" data-stay @if(!$hasRooms) hidden @endif>
            <div class="col-sm-4 col-lg-3"><label class="form-label" for="{{ $ctx }}CheckIn">Check-in <span class="lx-muted fw-normal">(optional)</span></label><input type="date" id="{{ $ctx }}CheckIn" name="check_in" class="form-control" value="{{ $lead->check_in?->format('Y-m-d') }}" data-stay-date></div>
            <div class="col-sm-4 col-lg-3"><label class="form-label" for="{{ $ctx }}CheckOut">Check-out <span class="lx-muted fw-normal">(optional)</span></label><input type="date" id="{{ $ctx }}CheckOut" name="check_out" class="form-control" value="{{ $lead->check_out?->format('Y-m-d') }}" data-stay-date></div>
            <div class="col-sm-4 col-lg-6 d-flex align-items-end"><span class="lx-muted lx-small pb-2"><span data-stay-nights></span> For every room without its own dates.</span></div>
        </div>
        <div class="table-responsive">
        <table class="ov-items">
            <thead><tr><th style="width:120px;">Type</th><th>Description / room</th><th style="width:76px;">Qty</th><th style="width:84px;">Nights / days</th><th style="width:116px;">Rate ({{ $currency }})</th><th style="width:110px;" class="text-end">Amount</th><th style="width:34px;"></th></tr></thead>
            <tbody data-items-body>
                @foreach($lead->items as $i => $item)
                    @include('admin.leads._overview-item', ['i' => $i, 'item' => $item])
                @endforeach
            </tbody>
        </table>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-1 align-items-center">
            @foreach(\App\Models\LeadItem::CATEGORIES as $k => $c)
                <button type="button" class="lx-btn sm" data-add-item="{{ $k }}"><i class="bi bi-plus-lg"></i>{{ $c['label'] }}</button>
            @endforeach
            <span class="ms-auto fw-semibold">Total <span data-items-total>{{ $currency }} {{ number_format((float) $lead->estimated_value, 2) }}</span></span>
        </div>
        <template data-item-template>@include('admin.leads._overview-item', ['i' => '__I__', 'item' => null])</template>
        <div class="actions"><button type="submit" class="lx-btn gold sm"><i class="bi bi-check2"></i>Save</button><button type="button" class="lx-btn sm" data-ov-cancel>Cancel</button><span class="lx-muted lx-small ms-auto ov-status" aria-live="polite"></span></div>
    </form>
    @endif
    </div>
</div>
