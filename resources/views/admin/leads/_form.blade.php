@php
    use App\Models\Lead;
    use App\Models\LeadItem;
    $isEdit = $lead->exists;
    $oldItems = old('items', $lead->exists ? $lead->items->map(fn($i) => $i->only(['category','room_id','room_type_id','description','quantity','duration','unit_price']) + ['check_in' => $i->check_in?->toDateString(), 'check_out' => $i->check_out?->toDateString()])->all() : []);
    $roomsByType = $rooms->groupBy(fn($r) => $r->roomType->name ?? 'Other');
    $dt = fn($v) => $v ? \Carbon\Carbon::parse($v)->format('Y-m-d\TH:i') : '';
    $d  = fn($v) => $v ? \Carbon\Carbon::parse($v)->format('Y-m-d') : '';
    $vat = \App\Models\Setting::vatLabel();
    $enquiryMeta = [
        'rooms'            => ['bi-door-open', 'Group or individual stay'],
        'conference'       => ['bi-easel', 'Hall or meeting'],
        'event'            => ['bi-balloon', 'Wedding, party, banquet'],
        'restaurant'       => ['bi-cup-hot', 'Catering or dining'],
        'other'            => ['bi-three-dots', 'Anything else'],
    ];
    $sourceIcons = [
        'walk_in' => 'bi-person-walking', 'phone' => 'bi-telephone', 'email' => 'bi-envelope', 'whatsapp' => 'bi-whatsapp',
        'website_contact' => 'bi-globe2', 'website_conference' => 'bi-globe2', 'website_booking' => 'bi-globe2',
        'referral' => 'bi-people', 'travel_agent' => 'bi-briefcase', 'ota' => 'bi-shop', 'social' => 'bi-instagram', 'repeat' => 'bi-arrow-repeat',
    ];
    $curTypes   = (array) old('enquiry_types', $lead->enquiryKeys() ?: ['rooms']);   // ticked services
    $curSource  = old('source', $lead->source ?? 'phone');
    $curSeating = old('seating_arrangement', $lead->seating_arrangement);
    $showMoreContact = old('alt_phone', $lead->alt_phone) || old('address', $lead->address) || $errors->hasAny(['alt_phone', 'address']);
    $cancelUrl = $isEdit ? route('admin.leads.show', $lead) : route('admin.leads.index');
@endphp

@include('admin.leads._ui')
<style>
    .lf-grid { display:grid; grid-template-columns:170px minmax(0,1fr) 310px; gap:20px; align-items:start; }
    .lf-nav { position:sticky; top:84px; display:flex; flex-direction:column; gap:2px; }
    .lf-nav a { padding:7px 10px; border-radius:8px; color:var(--lx-ink2); display:flex; align-items:center; gap:8px; font-weight:500; text-decoration:none; }
    .lf-nav a:hover { color:var(--lx-ink); }
    .lf-nav a.on { background:#fff; color:var(--lx-ink); box-shadow:0 0 0 1px var(--lx-line2); }
    .lf-nav a .bad { margin-left:auto; color:#DC2626; font-size:.75rem; }
    .lf-sum { position:sticky; top:84px; }
    /* Every section is its own card with a header band, so it is clear where one ends and the next begins */
    .lf-main { min-width:0; display:flex; flex-direction:column; gap:16px; }
    .lx .lf-sec { background:#fff; border:1px solid #CBD2DA; border-radius:12px; box-shadow:0 1px 2px rgba(13,27,42,.06); scroll-margin-top:90px; }
    .lx .lf-sec[hidden] { display:none; }
    .lf-sec-h { display:flex; align-items:center; gap:12px; padding:13px 22px; background:#F6F7F9; border-bottom:1px solid #DDE2E8; border-radius:11px 11px 0 0; }
    .lf-sec-h .ic { width:30px; height:30px; border-radius:8px; background:var(--lx-gold50); color:var(--lx-gold700); display:flex; align-items:center; justify-content:center; flex:none; }
    .lf-sec-h .t { font-size:.95rem; font-weight:700; color:var(--lx-navy); line-height:1.2; }
    .lf-sec-h .h { font-size:.78rem; color:var(--lx-ink3); margin-top:1px; }
    .lf-sec-b { padding:20px 22px; }
    @media (max-width:699px) { .lf-sec-h { padding:12px 16px; } .lf-sec-b { padding:16px; } }
    .lf-types { display:grid; grid-template-columns:repeat(3, minmax(0,1fr)); gap:10px; }
    .lf-type { position:relative; border:1px solid var(--lx-line2); border-radius:10px; padding:11px 12px; display:flex; gap:10px; align-items:center; background:#fff; cursor:pointer; margin:0; }
    .lf-type:hover { border-color:#c8cdd3; }
    .lf-type i { font-size:1.15rem; color:var(--lx-ink3); }
    .lf-type b { font-weight:600; font-size:.84rem; display:block; line-height:1.25; }
    .lf-type small { color:var(--lx-ink3); font-size:.72rem; }
    .lx-chip-radio:checked + .lf-type { border-color:var(--lx-gold); background:var(--lx-gold50); }
    .lx-chip-radio:checked + .lf-type i { color:var(--lx-gold700); }
    .lf-type .tick { margin-left:auto; flex:none; width:20px; height:20px; border:1px solid var(--lx-line2); border-radius:6px; background:#fff; display:flex; align-items:center; justify-content:center; color:transparent; font-size:.8rem; }
    .lf-type .tick i { font-size:.8rem; color:inherit; }
    .lx-chip-radio:checked + .lf-type .tick { background:var(--lx-gold); border-color:var(--lx-gold); color:#fff; }
    .lx-chip-radio:checked + .lf-type .tick i { color:#fff; }
    .lx-chip-radio:focus-visible + .lf-type { box-shadow:0 0 0 3px rgba(201,162,39,.35); }
    .lf-toggle.form-switch { padding-left:14px; }
    .lf-toggle { display:flex; align-items:center; gap:12px; padding:12px 14px; border:1px solid var(--lx-line); border-radius:10px; background:#FCFCFD; margin:0; cursor:pointer; }
    .lf-toggle .form-check-input { width:2.2em; height:1.2em; margin:0; flex:none; cursor:pointer; }
    .lf-toggle b { font-weight:600; }
    .lf-items { width:100%; border-collapse:collapse; }
    .lf-items th { font-size:.72rem; font-weight:500; color:var(--lx-ink3); padding:0 6px 8px; border-bottom:1px solid var(--lx-line); white-space:nowrap; }
    .lf-items td { padding:7px 6px; border-bottom:1px dashed var(--lx-line); vertical-align:middle; }
    .lf-items .form-control, .lf-items .form-select { min-height:34px; height:34px; font-size:.82rem; padding-top:4px; padding-bottom:4px; }
    .lf-stay-fields { display:flex; flex-wrap:wrap; align-items:center; gap:6px; font-size:.78rem; margin-top:4px; }
    .lf-stay-fields[hidden] { display:none; }
    .lf-items .lf-stay-fields .form-control { width:136px; height:30px; min-height:30px; font-size:.78rem; }
    .lf-stay-btn { border:0; background:none; padding:0; margin-top:3px; font-size:.74rem; color:var(--lx-gold700); }
    .lf-stay-btn:hover { text-decoration:underline; }
    .lf-items input[readonly] { background:#F7F8FA; color:var(--lx-ink3); }
    .lf-items .it-amount { font-weight:600; text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; }
    .lf-items .it-remove { color:var(--lx-ink3); border:0; background:none; padding:0 4px; }
    .lf-items .it-remove:hover { color:#DC2626; }
    .lf-empty { color:var(--lx-ink3); font-size:.8rem; padding:10px 6px; }
    .lf-quick button { font-size:.76rem; border:1px dashed #d4d8de; border-radius:999px; padding:3px 10px; color:var(--lx-ink2); background:#fff; }
    .lf-quick button:hover { border-style:solid; color:var(--lx-ink); }
    .lf-types > div { position:relative; }
    .lf-prio { position:relative; display:grid; grid-template-columns:repeat(3,1fr); border:1px solid var(--lx-line2); border-radius:8px; overflow:hidden; }
    .lf-prio label { height:34px; display:flex; align-items:center; justify-content:center; gap:6px; font-size:.8rem; color:var(--lx-ink2); border-right:1px solid var(--lx-line2); cursor:pointer; margin:0; }
    .lf-prio label:last-of-type { border-right:0; }
    .lf-prio .dot { width:7px; height:7px; border-radius:50%; }
    .lf-total { display:flex; justify-content:space-between; align-items:baseline; padding:12px 0 2px; }
    .lf-total b { font-size:1.25rem; font-weight:600; font-variant-numeric:tabular-nums; }
    @media (max-width: 1599px) { .lf-grid { grid-template-columns:minmax(0,1fr) 300px; } .lf-nav { display:none; } }
    @media (max-width: 991px) { .lf-grid { grid-template-columns:minmax(0,1fr); } .lf-sum { position:static; } .lf-types { grid-template-columns:repeat(2, minmax(0,1fr)); } }
</style>

<div class="lx">
    <div class="lx-crumb"><a href="{{ $isEdit ? route('admin.leads.show', $lead) : route('admin.leads.index', ['restore' => 1]) }}" class="lx-back"><i class="bi bi-arrow-left"></i>{{ $isEdit ? 'Back to lead' : 'Back to leads' }}</a>
        <span><a href="{{ route('admin.leads.index', ['restore' => 1]) }}">Leads</a> <i class="bi bi-chevron-right" style="font-size:.6rem;"></i>
        @if($isEdit)<a href="{{ route('admin.leads.show', $lead) }}">{{ $lead->reference }}</a> <i class="bi bi-chevron-right" style="font-size:.6rem;"></i> Edit @else New lead @endif
        </span>
    </div>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div class="lx-sub">{{ $isEdit ? 'Update the enquiry details. Changes are logged on the lead’s timeline.' : 'Record an enquiry from a call, email, walk-in or agent.' }}</div>
        <div class="d-flex gap-2">
            <a href="{{ $cancelUrl }}" class="lx-btn ghost">Cancel</a>
            <button type="submit" class="lx-btn gold"><i class="bi bi-check-lg"></i>{{ $isEdit ? 'Save changes' : 'Create lead' }}</button>
        </div>
    </div>

    <div class="lf-grid">
        <nav class="lf-nav" aria-label="Form sections">
            <a href="#sec-contact" class="on"><i class="bi bi-person"></i>Contact @if($errors->hasAny(['contact_name','phone','email']))<i class="bi bi-exclamation-circle bad"></i>@endif</a>
            <a href="#sec-enquiry"><i class="bi bi-chat-square-text"></i>Enquiry @if($errors->hasAny(['check_out','enquiry_types','source']))<i class="bi bi-exclamation-circle bad"></i>@endif</a>
            <a href="#sec-conference"><i class="bi bi-easel"></i>Conference</a>
            <a href="#sec-rates"><i class="bi bi-list-check"></i>Rooms and rates</a>
            <a href="#sec-payment"><i class="bi bi-cash-coin"></i>Payment and tax</a>
            @unless($isEdit)<a href="#sec-notes"><i class="bi bi-sticky"></i>Notes</a>@endunless
        </nav>

        <div class="lf-main">
            {{-- CONTACT --}}
            <section class="lf-sec" id="sec-contact">
                <div class="lf-sec-h"><span class="ic"><i class="bi bi-person"></i></span><div><div class="t">Contact</div><div class="h">Who is asking. A phone number or email is enough to start.</div></div></div>
                <div class="lf-sec-b">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="lfName">Full name <span class="text-danger">*</span></label>
                        <input type="text" id="lfName" name="contact_name" class="form-control @error('contact_name') is-invalid @enderror" value="{{ old('contact_name', $lead->contact_name) }}" required @unless($isEdit) autofocus @endunless>
                        @error('contact_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="lfPos">Position</label>
                        <input type="text" id="lfPos" name="position" class="form-control" value="{{ old('position', $lead->position) }}" placeholder="Under Secretary">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="lfOrg">Organization</label>
                        @include('admin.leads._org-picker', ['orgId' => 'lfOrg', 'orgValue' => old('organization', $lead->organization), 'orgCompany' => $lead->linkedCompany(), 'orgCreate' => true, 'orgPlaceholder' => 'Type a name or pick a company, e.g. Ministry of Planning'])
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="lfOrgType">Organization type</label>
                        <select name="organization_type" id="lfOrgType" class="form-select">
                            <option value="">—</option>
                            @foreach(Lead::ORGANIZATION_TYPES as $k => $v)
                                <option value="{{ $k }}" @selected(old('organization_type', $lead->organization_type) === $k)>{{ $v }}</option>
                            @endforeach
                        </select>
                        <div class="form-text" data-org-type-note title="A copy: later changes to the company do not change this lead." @if($isEdit || !$lead->company_id || blank($lead->organization_type)) hidden @endif><i class="bi bi-link-45deg"></i>Copied from the company account.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="lfPhone">Phone</label>
                        <input type="text" id="lfPhone" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ \App\Support\Contact::inputValue(old('phone'), $lead->phone) }}" placeholder="{{ \App\Support\Contact::placeholder($lead->phone, '+977 98…') }}">
                        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="lfEmail">Email</label>
                        <input type="email" id="lfEmail" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ \App\Support\Contact::inputValue(old('email'), $lead->email) }}" placeholder="{{ \App\Support\Contact::placeholder($lead->email, 'name@organization.org') }}">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="lfFirstContact">First contact date &amp; time</label>
                        <input type="datetime-local" id="lfFirstContact" name="first_contact_at" class="form-control @error('first_contact_at') is-invalid @enderror" max="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old('first_contact_at', $dt($lead->first_contact_at)) }}">
                        @error('first_contact_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">When they first got in touch. Not the same as when this lead is entered.</div>
                    </div>
                </div>
                <div class="collapse {{ $showMoreContact ? 'show' : '' }}" id="lfMoreContact">
                    <div class="row g-3 mt-0">
                        <div class="col-md-6">
                            <label class="form-label" for="lfAlt">Alternate phone</label>
                            <input type="text" id="lfAlt" name="alt_phone" class="form-control" value="{{ \App\Support\Contact::inputValue(old('alt_phone'), $lead->alt_phone) }}" placeholder="{{ \App\Support\Contact::placeholder($lead->alt_phone) }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="lfAddr">Address</label>
                            <input type="text" id="lfAddr" name="address" class="form-control" value="{{ old('address', $lead->address) }}">
                        </div>
                    </div>
                </div>
                @unless($showMoreContact)
                    <button type="button" class="lx-btn ghost sm mt-2 px-1" data-bs-toggle="collapse" data-bs-target="#lfMoreContact" onclick="this.remove()"><i class="bi bi-plus"></i>Add alternate phone or address</button>
                @endunless
                @if($isEdit && $lead->guest)
                    <div class="lx-alert info mt-3 mb-0"><i class="bi bi-person-check"></i><div>Linked to guest <a href="{{ route('admin.guests.show', $lead->guest) }}">{{ $lead->guest->full_name }}</a>.</div></div>
                @endif
                </div>
            </section>

            {{-- ENQUIRY --}}
            <section class="lf-sec" id="sec-enquiry">
                <div class="lf-sec-h"><span class="ic"><i class="bi bi-chat-square-text"></i></span><div><div class="t">Enquiry</div><div class="h">What they want and how they reached us.</div></div></div>
                <div class="lf-sec-b">
                <div class="form-label">What are they asking for? <span class="text-danger">*</span> <span class="lx-muted fw-normal">Tick everything that applies.</span></div>
                <input type="hidden" name="enquiry_types[]" value="">
                <div class="lf-types" role="group" aria-label="What they are asking for">
                    @foreach(Lead::ENQUIRY_SERVICES as $k => $v)
                        <div>
                            <input type="checkbox" class="lx-chip-radio" name="enquiry_types[]" id="enq_{{ $k }}" value="{{ $k }}" @checked(in_array($k, $curTypes, true))>
                            <label class="lf-type" for="enq_{{ $k }}"><i class="bi {{ $enquiryMeta[$k][0] ?? 'bi-dot' }}"></i><span><b>{{ $v }}</b><small>{{ $enquiryMeta[$k][1] ?? '' }}</small></span><span class="tick"><i class="bi bi-check-lg"></i></span></label>
                        </div>
                    @endforeach
                </div>
                <div class="text-danger small mt-2" id="enqErr" @if(!$errors->has('enquiry_types')) hidden @endif>{{ $errors->first('enquiry_types') ?: 'Tick at least one thing the client is asking for.' }}</div>

                <div class="mt-3">
                    <div class="form-label">How did they reach us? <span class="text-danger">*</span></div>
                    <div class="lx-chips" role="radiogroup" aria-label="How did they reach us">
                        @foreach(Lead::SOURCES as $k => $v)
                            <span>
                                <input type="radio" class="lx-chip-radio" name="source" id="src_{{ $k }}" value="{{ $k }}" @checked($curSource === $k) required>
                                <label class="lx-chip" for="src_{{ $k }}"><i class="bi {{ $sourceIcons[$k] ?? 'bi-dot' }}"></i>{{ $v }}</label>
                            </span>
                        @endforeach
                    </div>
                </div>

                {{-- The stay: only when they ask for rooms (or it already has something in it) --}}
                <div id="stayBlock">
                <div class="row g-3 mt-1">
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="checkIn">Check-in <span class="text-danger lf-req">*</span></label>
                        <input type="date" name="check_in" id="checkIn" class="form-control @error('check_in') is-invalid @enderror" value="{{ old('check_in', $d($lead->check_in)) }}">
                        @error('check_in')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="checkOut">Check-out <span class="text-danger lf-req">*</span></label>
                        <input type="date" name="check_out" id="checkOut" class="form-control @error('check_out') is-invalid @enderror" value="{{ old('check_out', $d($lead->check_out)) }}">
                        @error('check_out')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="lfAdults">Adults</label>
                        <input type="number" min="0" id="lfAdults" name="adults" class="form-control" value="{{ old('adults', $lead->adults) }}">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="lfChildren">Children</label>
                        <input type="number" min="0" id="lfChildren" name="children" class="form-control" value="{{ old('children', $lead->children) }}">
                    </div>
                </div>
                <div class="lx-muted lx-small mt-2" id="nightsDisplay"></div>
                </div>
                </div>
            </section>

            {{-- CONFERENCE --}}
            <section class="lf-sec" id="sec-conference">
                <div class="lf-sec-h"><span class="ic"><i class="bi bi-easel"></i></span><div><div class="t">Conference or meeting hall</div><div class="h">Shown when they ask for a conference, meeting or event.</div></div></div>
                <div class="lf-sec-b">
                <label class="lf-toggle form-switch" for="needsConference">
                    <input class="form-check-input" type="checkbox" role="switch" name="needs_conference" value="1" id="needsConference" @checked(old('needs_conference', $lead->needs_conference))>
                    <span><b>Needs a conference or meeting hall</b><span class="d-block lx-muted lx-small">Turns on by itself for conference and event enquiries.</span></span>
                </label>
                <div id="conferenceFields" style="display:none;">
                    <div class="row g-3 mt-1">
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="lfPax">People</label>
                            <input type="number" min="1" id="lfPax" name="conference_pax" class="form-control" value="{{ old('conference_pax', $lead->conference_pax) }}">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="lfDays">Days</label>
                            <input type="number" min="1" id="lfDays" name="conference_days" class="form-control" value="{{ old('conference_days', $lead->conference_days) }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="lfConfStart">Start date</label>
                            <input type="date" id="lfConfStart" name="conference_start_date" class="form-control" value="{{ old('conference_start_date', $d($lead->conference_start_date)) }}">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="lfFrom">Start time</label>
                            <input type="time" id="lfFrom" name="conference_start_time" class="form-control" value="{{ old('conference_start_time', $lead->conference_start_time ? substr($lead->conference_start_time,0,5) : '') }}">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="lfTo">End time</label>
                            <input type="time" id="lfTo" name="conference_end_time" class="form-control" value="{{ old('conference_end_time', $lead->conference_end_time ? substr($lead->conference_end_time,0,5) : '') }}">
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="form-label">Seating</div>
                        <div class="lx-chips" role="radiogroup" aria-label="Seating">
                            <span><input type="radio" class="lx-chip-radio" name="seating_arrangement" id="seat_none" value="" @checked(!$curSeating)><label class="lx-chip" for="seat_none">Not decided</label></span>
                            @foreach(Lead::SEATING as $k => $v)
                                <span><input type="radio" class="lx-chip-radio" name="seating_arrangement" id="seat_{{ $k }}" value="{{ $k }}" @checked($curSeating === $k)><label class="lx-chip" for="seat_{{ $k }}">{{ $v }}</label></span>
                            @endforeach
                        </div>
                    </div>
                    <div class="mt-3">
                        <label class="form-label" for="lfEquip">Equipment and setup</label>
                        <textarea id="lfEquip" name="conference_equipment" rows="2" class="form-control" placeholder="Projector, sound system, podium, backdrop, flip charts…">{{ old('conference_equipment', $lead->conference_equipment) }}</textarea>
                    </div>
                </div>
                </div>
            </section>

            {{-- ROOMS & RATES --}}
            <section class="lf-sec" id="sec-rates">
                <div class="lf-sec-h"><span class="ic"><i class="bi bi-list-check"></i></span><div><div class="t">Rooms and rates</div><div class="h">These lines build the estimated value and the proforma.</div></div></div>
                <div class="lf-sec-b">
                @php $ratesLocked = $lead->exists && $lead->requirementsLockedFor(auth()->user()); @endphp
                @if($ratesLocked)
                    <div class="lx-alert info mb-3"><i class="bi bi-lock"></i><div><b>Locked — version {{ $lead->requirement_version }} has a proforma.</b> These lines are kept exactly as quoted. To change them, open the lead and use <b>New requirement</b> on “Requirements and rates”; it copies these lines into a new version you can edit.</div></div>
                @endif
                <fieldset @disabled($ratesLocked) style="{{ $ratesLocked ? 'opacity:.65;' : '' }}">

                <div id="roomsBlock">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div class="form-label mb-0"><i class="bi bi-door-open me-1"></i>Rooms</div>
                    <button type="button" class="lx-btn sm" id="addRoomBtn"><i class="bi bi-plus-lg"></i>Add room</button>
                </div>
                <div class="table-responsive">
                    <table class="lf-items">
                        <thead><tr><th>Room</th><th style="width:76px;">Rooms</th><th style="width:72px;">Nights</th><th style="width:106px;">Rate / night</th><th style="width:100px;" class="text-end">Amount</th><th style="width:28px;"></th></tr></thead>
                        <tbody id="roomsBody"></tbody>
                    </table>
                </div>
                <div class="lf-empty" id="roomsEmpty">No rooms yet. Rates fill in from the room price and can be changed for a negotiated rate.</div>
                </div>

                <div class="mt-4 mb-2">
                    <div class="form-label mb-2"><i class="bi bi-list-check me-1"></i>Hall, meals and services</div>
                    <div class="lf-quick d-flex flex-wrap gap-1">
                        @foreach(LeadItem::PRESETS as $cat => $names)
                            @foreach($names as $n)
                                <button type="button" data-add="{{ $cat }}" data-desc="{{ $n }}"><i class="bi bi-plus"></i> {{ $n }}</button>
                            @endforeach
                        @endforeach
                        <button type="button" data-add="other"><i class="bi bi-plus"></i> Custom</button>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="lf-items">
                        <thead><tr><th style="width:100px;">Type</th><th style="min-width:160px;">Item</th><th style="width:76px;">Qty</th><th style="width:72px;">Days</th><th style="width:106px;">Rate ({{ $currency }})</th><th style="width:100px;" class="text-end">Amount</th><th style="width:28px;"></th></tr></thead>
                        <tbody id="itemsBody"></tbody>
                    </table>
                </div>
                <div class="lf-empty" id="itemsEmpty">Nothing added. Use the quick buttons above.</div>

                <div class="d-flex justify-content-end align-items-baseline gap-4 pt-3 mt-2" style="border-top:1px solid var(--lx-line);">
                    <span class="lx-sub">Estimated total <span class="lx-muted lx-small">(before service charge and {{ $vat }})</span></span>
                    <span class="fw-bold" style="font-size:1rem;">{{ $currency }} <span id="itemsTotal">0.00</span></span>
                </div>
                </fieldset>
                <div class="lx-muted lx-small mt-2"><i class="bi bi-info-circle me-1"></i>Qty is rooms, people or units. Rooms marked “incl. {{ $vat }}” already contain it; the proforma shows them without {{ $vat }} in the subtotal and adds it back.</div>

                <div class="mt-3">
                    <label class="form-label" for="lfSpecial">Special requirements</label>
                    <textarea id="lfSpecial" name="special_requirements" rows="3" class="form-control" placeholder="Airport pickup, vegetarian meals, early check-in, VIP amenities, decoration…">{{ old('special_requirements', $lead->special_requirements) }}</textarea>
                </div>
                </div>
            </section>

            {{-- PAYMENT & TAX --}}
            <section class="lf-sec" id="sec-payment">
                <div class="lf-sec-h"><span class="ic"><i class="bi bi-cash-coin"></i></span><div><div class="t">Payment and tax</div><div class="h">How they will pay, and whether they are exempt.</div></div></div>
                <div class="lf-sec-b">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="lfPay">Payment mode</label>
                        <select name="payment_mode" id="lfPay" class="form-select">
                            <option value="">—</option>
                            @foreach(Lead::PAYMENT_MODES as $k => $v)
                                <option value="{{ $k }}" @selected(old('payment_mode', $lead->payment_mode) === $k)>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <label class="lf-toggle form-switch mt-3" for="taxExempt">
                    <input class="form-check-input" type="checkbox" role="switch" name="tax_exempt" value="1" id="taxExempt" @checked(old('tax_exempt', $lead->tax_exempt))>
                    <span><b>{{ $vat }} exempt</b><span class="d-block lx-muted lx-small">The proforma shows {{ $vat }} as exempt.</span></span>
                </label>
                <div class="row g-3 mt-0 tax-fields" style="display:none;">
                    <div class="col-md-6">
                        <label class="form-label" for="lfTaxNo">Organization's tax number (NIF) <span class="text-muted fw-normal">· optional</span></label>
                        <input type="text" id="lfTaxNo" name="tax_number" maxlength="60" class="form-control @error('tax_number') is-invalid @enderror" value="{{ old('tax_number', $lead->tax_number) }}">
                        @error('tax_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="lx-muted lx-small mt-1"><i class="bi bi-info-circle"></i> Only companies are exempt: the organization above must be filled in too.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="lfTaxDoc">Exemption document they will provide</label>
                        <input type="text" id="lfTaxDoc" name="tax_exempt_document" class="form-control" value="{{ old('tax_exempt_document', $lead->tax_exempt_document) }}" placeholder="{{ $vat }} exemption letter from IRD, diplomatic ID…">
                        <div class="lx-muted lx-small mt-1"><i class="bi bi-info-circle"></i> After saving, upload the file in the lead's <b>Documents</b> tab. Until it is uploaded the lead can't be quoted, won, invoiced or paid.</div>
                    </div>
                </div>
                </div>
            </section>

            @unless($isEdit)
            <section class="lf-sec" id="sec-notes">
                <div class="lf-sec-h"><span class="ic"><i class="bi bi-sticky"></i></span><div><div class="t">Notes</div><div class="h">Saved as the first entry on the lead’s timeline.</div></div></div>
                <div class="lf-sec-b">
                <textarea name="initial_note" id="lfNote" rows="4" class="form-control" aria-label="Notes" placeholder="What did the client ask? Anything promised?">{{ old('initial_note') }}</textarea>
                </div>
            </section>
            @endunless
        </div>

        {{-- SUMMARY --}}
        <aside class="lf-sum">
            <div class="lx-card">
                <div class="lx-sec">
                    <label class="form-label" for="leadStatus">Stage</label>
                    @php
                        $__invoiced = ($lead->exists ?? false) && $lead->isInvoiced();
                        // Invoiced: an open lead may only become Confirmed or Lost; a closed one is locked.
                        $__book = \App\Models\LeadStatus::book();
                        $__allowed = $__invoiced ? array_merge([$lead->status], $lead->invoicedStatusChoices()) : $__book->keys();
                        $__locked = $__invoiced && count($__allowed) === 1;
                    @endphp
                    <select name="status" id="leadStatus" class="form-select" @disabled($__locked) @if($__invoiced) title="Invoiced" @endif>
                        @foreach($__book->all() as $k => $s)
                            @if(in_array($k, $__allowed, true))
                            <option value="{{ $k }}" @selected(old('status', $lead->status ?? $__book->entryKey()) === $k)>{{ $s->name }}</option>
                            @endif
                        @endforeach
                    </select>
                    @if($__invoiced)<div class="small text-muted mt-1"><i class="bi bi-lock-fill"></i> Invoiced ({{ $lead->invoiceNumbers()->join(', ') }}): {{ $__locked ? 'the stage is locked.' : 'only Confirmed or Lost can be chosen.' }}</div>@endif
                    <div class="mt-3" id="lostReasonWrap" style="display:none;">
                        <label class="form-label" for="lfLost">Lost reason</label>
                        <select name="lost_reason" id="lfLost" class="form-select @error('lost_reason') is-invalid @enderror">
                            <option value="">—</option>
                            @foreach(Lead::LOST_REASONS as $k => $v)
                                <option value="{{ $k }}" @selected(old('lost_reason', $lead->lost_reason) === $k)>{{ $v }}</option>
                            @endforeach
                        </select>
                        @error('lost_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mt-3">
                        <div class="form-label">Priority</div>
                        <div class="lf-prio" role="radiogroup" aria-label="Priority">
                            @foreach(Lead::PRIORITIES as $k => $p)
                                <input type="radio" class="lx-chip-radio" name="priority" id="prio_{{ $k }}" value="{{ $k }}" @checked(old('priority', $lead->priority ?? 'warm') === $k)>
                                <label for="prio_{{ $k }}" data-color="{{ $p['color'] }}"><span class="dot" style="background:{{ $p['color'] }}"></span>{{ $p['label'] }}</label>
                            @endforeach
                        </div>
                    </div>
                    <div class="mt-3">
                        <label class="form-label" for="lfOwner">Owner</label>
                        <select name="assigned_to" id="lfOwner" class="form-select" @disabled($lead->ownerLockedFor(auth()->user()))>
                            <option value="">Unassigned</option>
                            @foreach($lead->ownerChoicesFor(auth()->user(), $users) as $u)
                                <option value="{{ $u->id }}" @selected((string) old('assigned_to', $lead->assigned_to) === (string) $u->id)>{{ $u->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="lx-sec">
                    <label class="form-label" for="lfFollow">Next follow-up</label>
                    <input type="datetime-local" name="next_follow_up_at" id="lfFollow" class="form-control" value="{{ old('next_follow_up_at', $dt($lead->next_follow_up_at)) }}">
                    <div class="d-flex gap-1 mt-2 flex-wrap">
                        @foreach(['Tomorrow' => now()->addDay()->setTime(10, 0), 'In 3 days' => now()->addDays(3)->setTime(10, 0), 'Next week' => now()->addWeek()->setTime(10, 0)] as $label => $when)
                            <button type="button" class="lx-btn sm" data-follow="{{ $when->format('Y-m-d\TH:i') }}">{{ $label }}</button>
                        @endforeach
                    </div>
                    <div class="lx-muted lx-small mt-1">Shown in the daily reminder email when due.</div>
                    <label class="form-label mt-3" for="lfDecision">Client will confirm by</label>
                    <input type="date" name="expected_decision_date" id="lfDecision" class="form-control" value="{{ old('expected_decision_date', $d($lead->expected_decision_date)) }}">
                    <div class="lx-muted lx-small mt-1">You’ll get an alert if there’s no decision by then.</div>
                </div>
                <div class="lx-sec">
                    <div class="lx-kv"><span class="k">Rooms</span><span class="v" id="sumRooms">—</span></div>
                    <div class="lx-kv"><span class="k">Conference</span><span class="v" id="sumConf">—</span></div>
                    <div class="lf-total"><span class="lx-sub">Estimated value</span><b>{{ $currency }} <span id="sumTotal">0</span></b></div>
                    <div class="lx-muted lx-small">Before service charge and {{ $vat }}.</div>
                    <button type="submit" class="lx-btn gold w-100 mt-3"><i class="bi bi-check-lg"></i>{{ $isEdit ? 'Save changes' : 'Create lead' }}</button>
                    <a href="{{ $cancelUrl }}" class="lx-btn ghost w-100 mt-1">Cancel</a>
                </div>
            </div>
        </aside>
    </div>
</div>

<style>
    @foreach(Lead::PRIORITIES as $k => $p)
    #prio_{{ $k }}:checked + label { background:{{ $p['color'] }}1a; color:{{ $p['color'] }}; font-weight:600; }
    @endforeach
</style>

<template id="itemRowTpl">
    <tr>
        <td>
            <select class="form-select it-cat" data-name="category" aria-label="Type">
                @foreach(LeadItem::CATEGORIES as $k => $c)@continue($k === 'room')<option value="{{ $k }}">{{ $c['label'] }}</option>@endforeach
            </select>
        </td>
        <td><input type="text" class="form-control it-desc" data-name="description" placeholder="Description" aria-label="Item"></td>
        <td><input type="number" step="0.01" min="0" class="form-control it-qty" data-name="quantity" value="1" aria-label="Quantity"></td>
        <td><input type="number" step="0.01" min="0" class="form-control it-dur" data-name="duration" value="1" aria-label="Days"></td>
        <td><input type="number" step="0.01" min="0" class="form-control it-price" data-name="unit_price" value="0" aria-label="Rate"></td>
        <td class="it-amount">0.00</td>
        <td><button type="button" class="it-remove" aria-label="Remove line"><i class="bi bi-x-lg"></i></button></td>
    </tr>
</template>

<template id="roomRowTpl">
    <tr>
        <td>
            <input type="hidden" data-name="category" value="room">
            <select class="form-select rm-room" data-name="room_id" aria-label="Room">
                <option value="">Select a room…</option>
                @foreach($roomsByType as $type => $list)
                    <optgroup label="{{ $type }}">
                        @foreach($list as $r)
                            <option value="{{ $r->id }}" data-rate="{{ $r->price_per_night }}">{{ $r->name }} — {{ $currency }}{{ number_format($r->price_per_night) }}{{ $r->price_includes_vat ? ' incl. ' . $vat : '' }}{{ $r->is_active ? '' : ' (inactive)' }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
            <button type="button" class="lf-stay-btn rm-stay-open"><i class="bi bi-calendar-plus"></i> Different dates for this room</button>
            <div class="lf-stay-fields" hidden>
                <input type="date" class="form-control rm-in" data-name="check_in" aria-label="Check-in for this room">
                <span class="lx-muted">to</span>
                <input type="date" class="form-control rm-out" data-name="check_out" aria-label="Check-out for this room">
                <button type="button" class="lf-stay-btn rm-stay-clear mt-0"><i class="bi bi-arrow-counterclockwise"></i> Same as lead</button>
            </div>
        </td>
        <td><input type="number" step="1" min="1" class="form-control it-qty" data-name="quantity" value="1" aria-label="Number of rooms"></td>
        <td><input type="number" step="1" min="0" class="form-control it-dur rm-nights" data-name="duration" value="1" aria-label="Nights"></td>
        <td><input type="number" step="0.01" min="0" class="form-control it-price" data-name="unit_price" value="0" aria-label="Rate per night"></td>
        <td class="it-amount">0.00</td>
        <td><button type="button" class="it-remove" aria-label="Remove room"><i class="bi bi-x-lg"></i></button></td>
    </tr>
</template>

@push('page_script')
@include('admin.leads._won-flow')
<script>
(function () {
    const body = document.getElementById('itemsBody');
    const roomsBody = document.getElementById('roomsBody');
    const tpl = document.getElementById('itemRowTpl');
    const roomTpl = document.getElementById('roomRowTpl');
    const money = v => v.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    let idx = 0;

    const showOwn = (tr, on) => { tr.querySelector('.lf-stay-fields').hidden = !on; tr.querySelector('.rm-stay-open').hidden = on; };
    const nights = (a = document.getElementById('checkIn').value, b = document.getElementById('checkOut').value) => {
        if (!a || !b) return null;
        const n = Math.round((new Date(b) - new Date(a)) / 86400000);
        return n > 0 ? n : null;
    };
    const confDays = () => parseInt(document.querySelector('[name=conference_days]').value) || null;
    const confPax  = () => parseInt(document.querySelector('[name=conference_pax]').value) || null;
    const plural = (n, w) => n + ' ' + w + (n == 1 ? '' : 's');

    function recalc() {
        let total = 0, rooms = 0;
        // A room with its own dates takes its nights from them.
        roomsBody.querySelectorAll('tr').forEach(tr => {
            const a = tr.querySelector('.rm-in').value, b = tr.querySelector('.rm-out').value;
            const own = a && b ? nights(a, b) : null;
            tr.querySelector('.rm-nights').readOnly = !!own;
            if (own) tr.querySelector('.rm-nights').value = own;
        });
        document.querySelectorAll('#itemsBody tr, #roomsBody tr').forEach(tr => {
            const qty = parseFloat(tr.querySelector('.it-qty').value) || 0;
            const amt = qty * (parseFloat(tr.querySelector('.it-dur').value) || 0) * (parseFloat(tr.querySelector('.it-price').value) || 0);
            tr.querySelector('.it-amount').textContent = money(amt);
            total += amt;
            if (tr.parentElement === roomsBody) rooms += qty;
        });
        document.getElementById('itemsTotal').textContent = money(total);
        document.getElementById('sumTotal').textContent = money(total);
        const n = nights();
        document.getElementById('nightsDisplay').textContent = n ? plural(n, 'night') : '';
        document.getElementById('sumRooms').textContent = rooms ? plural(rooms, 'room') + (n ? ' · ' + plural(n, 'night') : '') : '—';
        const conf = document.getElementById('needsConference').checked;
        document.getElementById('sumConf').textContent = conf ? ((confPax() ? confPax() + ' pax' : 'Yes') + (confDays() ? ' · ' + plural(confDays(), 'day') : '')) : '—';
        document.getElementById('roomsEmpty').style.display = roomsBody.children.length ? 'none' : '';
        document.getElementById('itemsEmpty').style.display = body.children.length ? 'none' : '';
    }

    function addRow(data = {}) {
        const isRoom = data.category === 'room';
        const frag = (isRoom ? roomTpl : tpl).content.cloneNode(true);
        const tr = frag.querySelector('tr');
        tr.querySelectorAll('[data-name]').forEach(el => {
            el.name = `items[${idx}][${el.dataset.name}]`;
            let v = data[el.dataset.name];
            if (v !== undefined && v !== null && ['quantity', 'duration', 'unit_price'].includes(el.dataset.name) && v !== '' && !isNaN(v)) v = parseFloat(v);
            if (v !== undefined && v !== null) el.value = v;
        });
        idx++;
        (isRoom ? roomsBody : body).appendChild(tr);
        if (isRoom) showOwn(tr, !!(data.check_in || data.check_out));
        recalc();
        return tr;
    }

    [body, roomsBody].forEach(tb => {
        tb.addEventListener('input', recalc);
        tb.addEventListener('change', e => {
            if (e.target.classList.contains('rm-room')) {
                const opt = e.target.selectedOptions[0];
                if (opt && opt.dataset.rate) e.target.closest('tr').querySelector('.it-price').value = opt.dataset.rate;
            }
            recalc();
        });
        tb.addEventListener('click', e => {
            if (e.target.closest('.it-remove')) { e.target.closest('tr').remove(); recalc(); }
            const open = e.target.closest('.rm-stay-open'), clear = e.target.closest('.rm-stay-clear');
            if (open || clear) {
                const tr = e.target.closest('tr');
                showOwn(tr, !!open);
                tr.querySelector('.rm-in').value = open ? document.getElementById('checkIn').value : '';
                tr.querySelector('.rm-out').value = open ? document.getElementById('checkOut').value : '';
                if (clear && nights()) tr.querySelector('.rm-nights').value = nights();
                recalc();
            }
        });
    });

    const enqTicked = () => [...document.querySelectorAll('input[type=checkbox][name="enquiry_types[]"]:checked')].map(c => c.value);
    const wantsRooms = () => enqTicked().includes('rooms');
    const wantsHall = () => enqTicked().some(v => ['conference', 'event'].includes(v));

    document.getElementById('addRoomBtn').addEventListener('click', () => {
        addRow({ category: 'room', duration: nights() || 1 }).querySelector('.rm-room').focus();
    });

    document.querySelectorAll('[data-add]').forEach(btn => btn.addEventListener('click', () => {
        const cat = btn.dataset.add;
        const data = { category: cat, description: btn.dataset.desc || '' };
        if (cat === 'food') { data.quantity = confPax() || 1; data.duration = confDays() || nights() || 1; }
        if (cat === 'hall' || cat === 'service') { data.duration = confDays() || 1; }
        const tr = addRow(data);
        (btn.dataset.desc ? tr.querySelector('.it-price') : tr.querySelector('.it-desc')).focus();
    }));

    @json($oldItems).forEach(addRow);

    // Show / hide dependent fields
    const toggle = (chk, sel) => {
        const f = () => { document.querySelectorAll(sel).forEach(el => el.style.display = chk.checked ? '' : 'none'); recalc(); };
        chk.addEventListener('change', f); f();
    };
    toggle(document.getElementById('needsConference'), '#conferenceFields');
    toggle(document.getElementById('taxExempt'), '.tax-fields');

    // What is shown follows what they ask for: the rooms table only with Rooms (or while it already holds lines), the conference card
    // only with a conference / event (or while it is switched on), the stay dates and guests only with Rooms (or once filled in).
    // Stay dates are required whenever Rooms is ticked.
    const needsConf = document.getElementById('needsConference');
    const confCard = document.getElementById('sec-conference');
    const confNav = document.querySelector('.lf-nav a[href="#sec-conference"]');
    const roomsBlock = document.getElementById('roomsBlock');
    const stayBlock = document.getElementById('stayBlock');
    const enqErr = document.getElementById('enqErr');
    const syncParts = () => {
        roomsBlock.hidden = !(wantsRooms() || roomsBody.children.length > 0);
        // Check-in, check-out and guests belong to a stay: hidden unless Rooms is ticked or they already hold something.
        stayBlock.hidden = !(wantsRooms() || ['checkIn', 'checkOut', 'lfAdults', 'lfChildren'].some(id => document.getElementById(id).value));
        const showConf = wantsHall() || needsConf.checked;
        confCard.hidden = !showConf;
        if (confNav) confNav.style.display = showConf ? '' : 'none';
        ['checkIn', 'checkOut'].forEach(id => document.getElementById(id).required = wantsRooms());
        document.querySelectorAll('.lf-req').forEach(m => m.hidden = !wantsRooms());
        if (enqTicked().length) enqErr.hidden = true;
    };
    document.querySelectorAll('input[type=checkbox][name="enquiry_types[]"]').forEach(c => c.addEventListener('change', () => {
        if (wantsRooms() && !roomsBody.children.length) addRow({ category: 'room', duration: nights() || 1 });
        // A room line nobody filled in is dropped when Rooms is not ticked (the server ignores blank lines anyway).
        if (!wantsRooms()) {
            roomsBody.querySelectorAll('tr').forEach(tr => { if (!tr.querySelector('.rm-room').value && !parseFloat(tr.querySelector('.it-price').value)) tr.remove(); });
            recalc();
        }
        // The hall switch follows Conference / Event, unless staff have set it themselves.
        if (wantsHall() && !needsConf.checked) { needsConf.checked = true; needsConf.dataset.auto = '1'; needsConf.dispatchEvent(new Event('change')); }
        if (!wantsHall() && needsConf.checked && needsConf.dataset.auto === '1') { needsConf.checked = false; needsConf.dataset.auto = ''; needsConf.dispatchEvent(new Event('change')); }
        syncParts();
    }));
    needsConf.addEventListener('change', e => { if (e.isTrusted) needsConf.dataset.auto = ''; syncParts(); });
    syncParts();

    // At least one thing must be ticked.
    document.getElementById('leadStatus').form.addEventListener('submit', e => {
        if (enqTicked().length) return;
        e.preventDefault(); e.stopImmediatePropagation();
        enqErr.hidden = false;
        document.getElementById('sec-enquiry').scrollIntoView({ behavior: 'smooth', block: 'start' });
    });

    const st = document.getElementById('leadStatus');

    // Saving with the stage set to Confirmed asks about the booking, like the Confirmed button does.
    const leadForm = st.form;
    const wasWon = {{ $lead->exists && $lead->status === 'won' ? 'true' : 'false' }};
    let asked = false;
    leadForm.addEventListener('submit', async e => {
        if (asked || wasWon || st.value !== 'won') return;
        e.preventDefault();
        const checkIn = document.getElementById('checkIn'), checkOut = document.getElementById('checkOut');
        const day = v => new Date(v).toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: 'numeric' });
        const choice = await leadWonAsk({
            rooms: [...roomsBody.querySelectorAll('tr')].map(tr => {
                const a = tr.querySelector('.rm-in').value, b = tr.querySelector('.rm-out').value;
                return {
                    name: tr.querySelector('.rm-room').selectedOptions[0]?.text.split(' — ')[0] || 'Room',
                    qty: Math.max(1, Math.ceil(parseFloat(tr.querySelector('.it-qty').value) || 1)),
                    dates: a && b ? day(a) + ' – ' + day(b) : null,
                };
            }),
            name: leadForm.querySelector('[name=contact_name]').value,
            room: (wantsRooms() || !!roomsBody.children.length) && !@json(($lead->exists ?? false) && $lead->isInvoiced()), // invoiced leads never get a booking
            booked: @json($lead->exists ? $lead->activeBookings()->pluck('booking_reference')->join(', ') : ''),
            checkIn: checkIn.value, checkOut: checkOut.value,
        });
        if (!choice) return;
        if (choice.create_booking && choice.check_in) { checkIn.value = choice.check_in; checkOut.value = choice.check_out; }
        let flag = leadForm.querySelector('[name=create_booking]');
        if (!flag) { flag = Object.assign(document.createElement('input'), { type: 'hidden', name: 'create_booking' }); leadForm.appendChild(flag); }
        flag.value = choice.create_booking;
        asked = true;
        leadForm.requestSubmit();
    });
    const lr = () => document.getElementById('lostReasonWrap').style.display = st.value === 'lost' ? '' : 'none';
    st.addEventListener('change', lr); lr();

    document.querySelectorAll('[data-follow]').forEach(b => b.addEventListener('click', () => { document.getElementById('lfFollow').value = b.dataset.follow; }));
    document.querySelectorAll('[name=conference_pax],[name=conference_days]').forEach(i => i.addEventListener('input', recalc));

    // Keep room nights in step with the stay dates (unless someone typed a different number)
    let lastNights = nights();
    ['checkIn', 'checkOut'].forEach(id => document.getElementById(id).addEventListener('change', () => {
        const n = nights();
        if (n) roomsBody.querySelectorAll('.rm-nights:not([readonly])').forEach(i => {
            if (!parseFloat(i.value) || parseFloat(i.value) === lastNights || parseFloat(i.value) === 1) i.value = n;
        });
        lastNights = n;
        recalc();
    }));

    // Highlight the section in view
    const links = [...document.querySelectorAll('.lf-nav a')];
    if ('IntersectionObserver' in window && links.length) {
        const obs = new IntersectionObserver(entries => entries.forEach(en => {
            if (en.isIntersecting) links.forEach(a => a.classList.toggle('on', a.getAttribute('href') === '#' + en.target.id));
        }), { rootMargin: '-90px 0px -60% 0px' });
        document.querySelectorAll('.lf-sec').forEach(s => obs.observe(s));
    }

    if (wantsRooms() && !roomsBody.children.length && !{{ $lead->exists ? 'true' : 'false' }}) addRow({ category: 'room', duration: nights() || 1 });
    recalc();
})();
</script>
@endpush
