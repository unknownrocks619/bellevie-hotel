{{-- One lead-page card (contact, enquiry, conference, pipeline): view rows + the in-place edit form (admin.leads.quick-update). Expects $key, $title, $icon, $rows from _overview. --}}
@php
    use App\Models\Lead;
    use Illuminate\Support\Str;
@endphp
            <div class="ld-card ov-card" data-section="{{ $key }}" id="ov-{{ $key }}">
                <div class="ld-card-h">
                    <h3><i class="bi {{ $icon }}"></i>{{ $title }}</h3>
                    @if($canEdit)<button type="button" class="lx-btn ghost sm ov-edit-btn" data-ov-edit aria-label="Edit {{ Str::lower($title) }}"><i class="bi bi-pencil"></i>Edit</button>@endif
                </div>
                <div class="ld-card-b">
                <div class="ov-view">
                    @forelse($rows as $row)
                        @php [$label, $value, $field] = $row; $optional = ($row[3] ?? null) === 'optional'; @endphp
                        @continue($optional && ($value === null || $value === ''))
                        <div class="ov-row {{ $canEdit && $field ? 'can-edit' : '' }}" @if($canEdit && $field) data-ov-field="{{ $field }}" title="Click to edit" @endif>
                            <span class="k">{{ $label }}</span><span class="v">{{ $v($value) }}</span>
                        </div>
                    @empty
                        <div class="ov-none">No conference or event requested.@if($canEdit) <a href="#" data-ov-edit style="color:var(--lx-gold700);">Add one</a>@endif</div>
                    @endforelse
                </div>

                @if($canEdit)
                <form class="ov-form" method="POST" action="{{ route('admin.leads.quick-update', $lead) }}" novalidate>
                    @csrf @method('PATCH')
                    <input type="hidden" name="_section" value="{{ $key }}">
                    <div class="row g-2">
                    @switch($key)
                        @case('contact')
                            <div class="col-md-6"><label class="form-label">Name *</label><input name="contact_name" class="form-control" value="{{ $lead->contact_name }}" required></div>
                            <div class="col-md-6"><label class="form-label">Position</label><input name="position" class="form-control" value="{{ $lead->position }}"></div>
                            <div class="col-md-6"><label class="form-label">Organization</label>@include('admin.leads._org-picker', ['orgId' => 'ovOrg', 'orgValue' => $lead->organization, 'orgCompany' => $lead->linkedCompany()])</div>
                            <div class="col-md-6"><label class="form-label">Type</label><select name="organization_type" class="form-select"><option value="">—</option>@foreach(Lead::ORGANIZATION_TYPES as $k => $l)<option value="{{ $k }}" @selected($lead->organization_type === $k)>{{ $l }}</option>@endforeach</select></div>
                            <div class="col-md-4"><label class="form-label">Phone</label><input name="phone" class="form-control" value="{{ \App\Support\Contact::inputValue(null, $lead->phone) }}" placeholder="{{ \App\Support\Contact::placeholder($lead->phone) }}"></div>
                            <div class="col-md-4"><label class="form-label">Other phone</label><input name="alt_phone" class="form-control" value="{{ \App\Support\Contact::inputValue(null, $lead->alt_phone) }}" placeholder="{{ \App\Support\Contact::placeholder($lead->alt_phone) }}"></div>
                            <div class="col-md-4"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="{{ \App\Support\Contact::inputValue(null, $lead->email) }}" placeholder="{{ \App\Support\Contact::placeholder($lead->email) }}"></div>
                            <div class="col-12"><label class="form-label">Address</label><input name="address" class="form-control" value="{{ $lead->address }}"></div>
                            <div class="col-md-6"><label class="form-label">First contact date &amp; time</label><input type="datetime-local" name="first_contact_at" class="form-control" max="{{ now()->format('Y-m-d\TH:i') }}" value="{{ $dt($lead->first_contact_at, 'Y-m-d\TH:i') }}"><div class="form-text">When they first got in touch, not when this lead was entered.</div></div>
                            @break
                        @case('enquiry')
                            <div class="col-12"><label class="form-label">For <span class="lx-muted fw-normal">· tick everything they ask for</span></label>
                                <input type="hidden" name="enquiry_types[]" value="">
                                <div class="d-flex flex-wrap gap-x-3 gap-y-2" style="column-gap:18px;row-gap:8px;">@foreach(Lead::ENQUIRY_SERVICES as $k => $l)<label class="m-0 d-flex align-items-center gap-2" style="cursor:pointer;"><input class="form-check-input m-0" type="checkbox" name="enquiry_types[]" value="{{ $k }}" @checked(in_array($k, $lead->enquiryKeys(), true))><span>{{ $l }}</span></label>@endforeach</div></div>
                            <div class="col-md-4"><label class="form-label">Source</label><select name="source" class="form-select">@foreach(Lead::SOURCES as $k => $l)<option value="{{ $k }}" @selected($lead->source === $k)>{{ $l }}</option>@endforeach</select></div>
                            <div class="col-md-4"><label class="form-label">Payment mode</label><select name="payment_mode" class="form-select"><option value="">—</option>@foreach(Lead::PAYMENT_MODES as $k => $l)<option value="{{ $k }}" @selected($lead->payment_mode === $k)>{{ $l }}</option>@endforeach</select></div>
                            <div class="col-md-3"><label class="form-label">Check-in</label><input type="date" name="check_in" class="form-control" value="{{ $dt($lead->check_in) }}"></div>
                            <div class="col-md-3"><label class="form-label">Check-out</label><input type="date" name="check_out" class="form-control" value="{{ $dt($lead->check_out) }}"></div>
                            <div class="col-md-3"><label class="form-label">Adults</label><input type="number" min="0" name="adults" class="form-control" value="{{ $lead->adults }}"></div>
                            <div class="col-md-3"><label class="form-label">Children</label><input type="number" min="0" name="children" class="form-control" value="{{ $lead->children }}"></div>
                            <div class="col-12 mt-3">
                                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="tax_exempt" value="1" id="ovTax" @checked($lead->tax_exempt) data-ov-toggle="#ovTaxFields"><label class="form-check-label" for="ovTax">{{ $vat }} exempt (government, NGO, embassy…)</label></div>
                            </div>
                            <div class="col-12" id="ovTaxFields" @unless($lead->tax_exempt) hidden @endunless>
                                <div class="row g-2 align-items-end">
                                    <div class="col-md-6"><label class="form-label">Organization <span class="text-danger">*</span></label><input name="organization" class="form-control" value="{{ $lead->organization }}" maxlength="160"></div>
                                    <div class="col-md-6"><label class="form-label">Tax number (NIF) <span class="text-muted fw-normal">· optional</span></label><input name="tax_number" class="form-control" value="{{ $lead->tax_number }}" maxlength="60"></div>
                                    <div class="col-12"><label class="form-label">Document needed</label><input name="tax_exempt_document" class="form-control" value="{{ $lead->tax_exempt_document }}" placeholder="e.g. {{ \App\Models\Setting::vatLabel() }} exemption letter">
                                        <div class="lx-muted lx-small mt-1"><i class="bi bi-info-circle"></i> The file itself is uploaded in the <b>Documents</b> tab.</div></div>
                                </div>
                            </div>
                            <div class="col-12"><div class="lx-hint mb-0 mt-1">Rooms and prices are edited under <a href="#ov-rates" data-ov-open="rates" style="color:var(--lx-gold700);">Requirements and rates</a>.</div></div>
                            @break
                        @case('conference')
                            <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="needs_conference" value="1" id="ovConf" @checked($lead->needs_conference) data-ov-toggle="#ovConfFields"><label class="form-check-label" for="ovConf">Needs a conference hall / event space</label></div></div>
                            <div class="col-12" id="ovConfFields" @unless($lead->needs_conference) hidden @endunless>
                                <div class="row g-2">
                                    <div class="col-md-3"><label class="form-label">People</label><input type="number" min="1" name="conference_pax" class="form-control" value="{{ $lead->conference_pax }}"></div>
                                    <div class="col-md-3"><label class="form-label">Days</label><input type="number" min="1" name="conference_days" class="form-control" value="{{ $lead->conference_days }}"></div>
                                    <div class="col-md-3"><label class="form-label">Start date</label><input type="date" name="conference_start_date" class="form-control" value="{{ $dt($lead->conference_start_date) }}"></div>
                                    <div class="col-md-3"><label class="form-label">Seating</label><select name="seating_arrangement" class="form-select"><option value="">Not decided</option>@foreach(Lead::SEATING as $k => $l)<option value="{{ $k }}" @selected($lead->seating_arrangement === $k)>{{ $l }}</option>@endforeach</select></div>
                                    <div class="col-md-3"><label class="form-label">Starts at</label><input type="time" name="conference_start_time" class="form-control" value="{{ $lead->conference_start_time ? substr($lead->conference_start_time, 0, 5) : '' }}"></div>
                                    <div class="col-md-3"><label class="form-label">Ends at</label><input type="time" name="conference_end_time" class="form-control" value="{{ $lead->conference_end_time ? substr($lead->conference_end_time, 0, 5) : '' }}"></div>
                                    <div class="col-md-6"><label class="form-label">Equipment</label><textarea name="conference_equipment" rows="2" class="form-control" placeholder="Projector, mics, flip chart">{{ $lead->conference_equipment }}</textarea></div>
                                </div>
                            </div>
                            @break
                        @case('pipeline')
                            <div class="col-md-4"><label class="form-label">Priority</label><select name="priority" class="form-select">@foreach(Lead::PRIORITIES as $k => $p)<option value="{{ $k }}" @selected($lead->priority === $k)>{{ $p['label'] }}</option>@endforeach</select></div>
                            <div class="col-md-4"><label class="form-label">Owner</label><select name="assigned_to" class="form-select" @disabled($lead->ownerLockedFor(auth()->user())) @if($lead->ownerLockedFor(auth()->user())) title="You need the “Assign to staff” permission to change the owner" @endif><option value="">Unassigned</option>@foreach($lead->ownerChoicesFor(auth()->user(), $users) as $u)<option value="{{ $u->id }}" @selected($lead->assigned_to === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
                            <div class="col-md-4"><label class="form-label">Confirm by</label><input type="date" name="expected_decision_date" class="form-control" value="{{ $dt($lead->expected_decision_date) }}"></div>
                            <div class="col-md-8"><label class="form-label">Next follow-up</label>
                                <div class="d-flex gap-1 flex-wrap"><input type="datetime-local" name="next_follow_up_at" class="form-control" style="max-width:230px;" value="{{ $dt($lead->next_follow_up_at, 'Y-m-d\TH:i') }}">
                                @foreach(['Tomorrow' => now()->addDay()->setTime(10, 0), '3 days' => now()->addDays(3)->setTime(10, 0), '1 week' => now()->addWeek()->setTime(10, 0)] as $label => $when)<button type="button" class="lx-btn sm align-self-center" data-ov-set="next_follow_up_at" data-value="{{ $when->format('Y-m-d\TH:i') }}">{{ $label }}</button>@endforeach
                                <button type="button" class="lx-btn sm ghost align-self-center" data-ov-set="next_follow_up_at" data-value="">Clear</button></div></div>
                            @break
                    @endswitch
                    </div>
                    <div class="actions">
                        <button type="submit" class="lx-btn gold sm"><i class="bi bi-check2"></i>Save</button>
                        <button type="button" class="lx-btn sm" data-ov-cancel>Cancel</button>
                        <span class="lx-muted lx-small ms-auto ov-status" aria-live="polite"></span>
                    </div>
                </form>
                @endif
            </div>
            </div>
