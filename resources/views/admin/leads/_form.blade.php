@php
    use App\Models\Lead;
    use App\Models\LeadItem;
    $isEdit = $lead->exists;
    $oldItems = old('items', $lead->exists ? $lead->items->map(fn($i) => $i->only(['category','room_id','room_type_id','description','quantity','duration','unit_price']))->all() : []);
    $roomsByType = $rooms->groupBy(fn($r) => $r->roomType->name ?? 'Other');
    $dt = fn($v) => $v ? \Carbon\Carbon::parse($v)->format('Y-m-d\TH:i') : '';
    $d  = fn($v) => $v ? \Carbon\Carbon::parse($v)->format('Y-m-d') : '';
@endphp

<style>
    .lead-section-title { font-family:'Inter',sans-serif; font-size:.8rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#C9A227; margin-bottom:1rem; display:flex; align-items:center; gap:.5rem; }
    .lead-section-title i { font-size:1rem; }
    .items-table td, .items-table th { vertical-align: middle; }
    .items-table input, .items-table select { min-width: 70px; }
    .preset-btn { font-size:.75rem; padding:.15rem .55rem; border-radius:20px; }
    .form-hint { font-size:.78rem; color:#888; }
</style>

<div class="row">
    <div class="col-lg-8">

        {{-- CONTACT --}}
        <div class="card">
            <div class="card-body">
                <div class="lead-section-title"><i class="bi bi-person-vcard"></i> Contact Person</div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Full Name <span class="text-danger">*</span></label>
                        <input type="text" name="contact_name" class="form-control @error('contact_name') is-invalid @enderror" value="{{ old('contact_name', $lead->contact_name) }}" required>
                        @error('contact_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Position / Designation</label>
                        <input type="text" name="position" class="form-control" value="{{ old('position', $lead->position) }}" placeholder="e.g. Under Secretary">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Institution / Organization</label>
                        <input type="text" name="organization" class="form-control" value="{{ old('organization', $lead->organization) }}" placeholder="e.g. Ministry of Planning">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Organization Type</label>
                        <select name="organization_type" class="form-select">
                            <option value="">—</option>
                            @foreach(Lead::ORGANIZATION_TYPES as $k => $v)
                                <option value="{{ $k }}" @selected(old('organization_type', $lead->organization_type) === $k)>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Phone</label>
                        <input type="text" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone', $lead->phone) }}">
                        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Alternate Phone</label>
                        <input type="text" name="alt_phone" class="form-control" value="{{ old('alt_phone', $lead->alt_phone) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $lead->email) }}">
                        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label">Address</label>
                        <input type="text" name="address" class="form-control" value="{{ old('address', $lead->address) }}">
                    </div>
                </div>
            </div>
        </div>

        {{-- ENQUIRY & STAY --}}
        <div class="card">
            <div class="card-body">
                <div class="lead-section-title"><i class="bi bi-calendar-range"></i> Enquiry &amp; Stay</div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Enquiry For <span class="text-danger">*</span></label>
                        <select name="enquiry_type" id="enquiryType" class="form-select" required>
                            @foreach(Lead::ENQUIRY_TYPES as $k => $v)
                                <option value="{{ $k }}" @selected(old('enquiry_type', $lead->enquiry_type) === $k)>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">How did they reach us? <span class="text-danger">*</span></label>
                        <select name="source" class="form-select" required>
                            @foreach(Lead::SOURCES as $k => $v)
                                <option value="{{ $k }}" @selected(old('source', $lead->source) === $k)>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Check-in</label>
                        <input type="date" name="check_in" id="checkIn" class="form-control" value="{{ old('check_in', $d($lead->check_in)) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Check-out</label>
                        <input type="date" name="check_out" id="checkOut" class="form-control @error('check_out') is-invalid @enderror" value="{{ old('check_out', $d($lead->check_out)) }}">
                        @error('check_out')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Nights</label>
                        <input type="text" id="nightsDisplay" class="form-control bg-light" readonly>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Adults</label>
                        <input type="number" min="0" name="adults" class="form-control" value="{{ old('adults', $lead->adults) }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Children</label>
                        <input type="number" min="0" name="children" class="form-control" value="{{ old('children', $lead->children) }}">
                    </div>
                </div>

                <div id="roomsBlock" class="mt-4" style="display:none;">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="form-label mb-0 fw-semibold"><i class="bi bi-door-open me-1" style="color:#C9A227;"></i>Rooms Requested</label>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="addRoomBtn"><i class="bi bi-plus-lg"></i> Add room</button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm items-table mb-1">
                            <thead>
                                <tr>
                                    <th>Room</th>
                                    <th style="width:95px;">No. of rooms</th>
                                    <th style="width:90px;">Nights</th>
                                    <th style="width:120px;">Rate / night</th>
                                    <th style="width:110px;" class="text-end">Amount</th>
                                    <th style="width:36px;"></th>
                                </tr>
                            </thead>
                            <tbody id="roomsBody"></tbody>
                        </table>
                    </div>
                    <div class="form-hint">Pick from your room list — the nightly rate fills in from the room price and can be changed (e.g. a negotiated rate). Changes are recorded in the lead timeline.</div>
                </div>

                <hr class="my-4">

                <div class="form-check form-switch mb-3">
                    <input class="form-check-input" type="checkbox" role="switch" name="needs_conference" value="1" id="needsConference" @checked(old('needs_conference', $lead->needs_conference))>
                    <label class="form-check-label fw-semibold" for="needsConference">Client needs a conference / meeting hall</label>
                </div>
                <div id="conferenceFields" class="row g-3" style="display:none;">
                    <div class="col-md-3">
                        <label class="form-label">No. of People</label>
                        <input type="number" min="1" name="conference_pax" class="form-control" value="{{ old('conference_pax', $lead->conference_pax) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">No. of Days</label>
                        <input type="number" min="1" name="conference_days" class="form-control" value="{{ old('conference_days', $lead->conference_days) }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Seating Arrangement</label>
                        <select name="seating_arrangement" class="form-select">
                            <option value="">—</option>
                            @foreach(Lead::SEATING as $k => $v)
                                <option value="{{ $k }}" @selected(old('seating_arrangement', $lead->seating_arrangement) === $k)>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Start Date</label>
                        <input type="date" name="conference_start_date" class="form-control" value="{{ old('conference_start_date', $d($lead->conference_start_date)) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Start Time</label>
                        <input type="time" name="conference_start_time" class="form-control" value="{{ old('conference_start_time', $lead->conference_start_time ? substr($lead->conference_start_time,0,5) : '') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">End Time</label>
                        <input type="time" name="conference_end_time" class="form-control" value="{{ old('conference_end_time', $lead->conference_end_time ? substr($lead->conference_end_time,0,5) : '') }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Equipment / Setup Needed</label>
                        <textarea name="conference_equipment" rows="2" class="form-control" placeholder="Projector, sound system, podium, backdrop, flip charts…">{{ old('conference_equipment', $lead->conference_equipment) }}</textarea>
                    </div>
                </div>

                <div class="mt-3">
                    <label class="form-label">Special Services / Requirements</label>
                    <textarea name="special_requirements" rows="3" class="form-control" placeholder="Airport pickup, vegetarian meals, early check-in, VIP amenities, decoration…">{{ old('special_requirements', $lead->special_requirements) }}</textarea>
                </div>
            </div>
        </div>

        {{-- ITEMS / QUOTE --}}
        <div class="card">
            <div class="card-body">
                <div class="lead-section-title"><i class="bi bi-list-check"></i> Requirements &amp; Rates <span class="text-muted fw-normal text-lowercase" style="letter-spacing:0;">— hall, meals &amp; services (rooms are added above)</span></div>

                <div class="d-flex flex-wrap gap-1 mb-3 align-items-center">
                    <span class="form-hint me-1">Quick add:</span>
                    @foreach(LeadItem::PRESETS as $cat => $names)
                        @foreach($names as $n)
                            <button type="button" class="btn btn-outline-secondary preset-btn" data-add="{{ $cat }}" data-desc="{{ $n }}">{{ $n }}</button>
                        @endforeach
                    @endforeach
                    <button type="button" class="btn btn-outline-secondary preset-btn" data-add="other"><i class="bi bi-plus"></i> Custom</button>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm items-table mb-2">
                        <thead>
                            <tr>
                                <th style="width:130px;">Type</th>
                                <th>Description</th>
                                <th style="width:95px;"><span class="qty-head">Qty</span></th>
                                <th style="width:95px;">Nights/Days</th>
                                <th style="width:120px;">Rate ({{ $currency }})</th>
                                <th style="width:120px;" class="text-end">Amount</th>
                                <th style="width:36px;"></th>
                            </tr>
                        </thead>
                        <tbody id="itemsBody"></tbody>
                        <tfoot>
                            <tr>
                                <td colspan="5" class="text-end fw-semibold">Estimated Total incl. rooms (before tax)</td>
                                <td class="text-end fw-bold" id="itemsTotal">0.00</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="form-hint">Qty = rooms / pax / units. Nights/Days = number of nights for rooms or days for halls &amp; meals. Service charge and VAT are added when the proforma is generated.</div>
            </div>
        </div>

        {{-- COMMERCIAL --}}
        <div class="card">
            <div class="card-body">
                <div class="lead-section-title"><i class="bi bi-cash-coin"></i> Payment &amp; Tax</div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Payment Mode</label>
                        <select name="payment_mode" class="form-select">
                            <option value="">—</option>
                            @foreach(Lead::PAYMENT_MODES as $k => $v)
                                <option value="{{ $k }}" @selected(old('payment_mode', $lead->payment_mode) === $k)>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" name="tax_exempt" value="1" id="taxExempt" @checked(old('tax_exempt', $lead->tax_exempt))>
                            <label class="form-check-label fw-semibold" for="taxExempt">Institution is tax (VAT) exempt</label>
                        </div>
                    </div>
                    <div class="col-md-8 tax-fields" style="display:none;">
                        <label class="form-label">Exemption Document They Will Provide</label>
                        <input type="text" name="tax_exempt_document" class="form-control" value="{{ old('tax_exempt_document', $lead->tax_exempt_document) }}" placeholder="e.g. VAT exemption letter from IRD, diplomatic ID, recommendation letter">
                    </div>
                    <div class="col-md-4 tax-fields" style="display:none;padding-top:2.2rem;">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="tax_document_received" value="1" id="taxDoc" @checked(old('tax_document_received', $lead->tax_document_received))>
                            <label class="form-check-label" for="taxDoc">Document received</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- SIDEBAR: PIPELINE --}}
    <div class="col-lg-4">
        <div class="card" style="position:sticky;top:84px;">
            <div class="card-body">
                <div class="lead-section-title"><i class="bi bi-funnel"></i> Pipeline</div>

                <div class="mb-3">
                    <label class="form-label">Stage</label>
                    <select name="status" id="leadStatus" class="form-select">
                        @foreach(Lead::STATUSES as $k => $s)
                            <option value="{{ $k }}" @selected(old('status', $lead->status ?? 'new') === $k)>{{ $s['label'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3" id="lostReasonWrap" style="display:none;">
                    <label class="form-label">Lost Reason</label>
                    <select name="lost_reason" class="form-select @error('lost_reason') is-invalid @enderror">
                        <option value="">—</option>
                        @foreach(Lead::LOST_REASONS as $k => $v)
                            <option value="{{ $k }}" @selected(old('lost_reason', $lead->lost_reason) === $k)>{{ $v }}</option>
                        @endforeach
                    </select>
                    @error('lost_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label class="form-label">Priority</label>
                    <div class="d-flex gap-2">
                        @foreach(Lead::PRIORITIES as $k => $p)
                            <input type="radio" class="btn-check" name="priority" id="prio_{{ $k }}" value="{{ $k }}" @checked(old('priority', $lead->priority ?? 'warm') === $k)>
                            <label class="btn btn-sm btn-outline-secondary flex-fill" for="prio_{{ $k }}" style="--bs-btn-active-bg:{{ $p['color'] }};--bs-btn-active-border-color:{{ $p['color'] }};">{{ $p['label'] }}</label>
                        @endforeach
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Assigned To</label>
                    <select name="assigned_to" class="form-select">
                        <option value="">Unassigned</option>
                        @foreach($users as $u)
                            <option value="{{ $u->id }}" @selected((string) old('assigned_to', $lead->assigned_to) === (string) $u->id)>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Client will confirm by</label>
                    <input type="date" name="expected_decision_date" class="form-control" value="{{ old('expected_decision_date', $d($lead->expected_decision_date)) }}">
                    <div class="form-hint">You'll get an alert if no decision is recorded by this date.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Next Follow-up</label>
                    <input type="datetime-local" name="next_follow_up_at" class="form-control" value="{{ old('next_follow_up_at', $dt($lead->next_follow_up_at)) }}">
                    <div class="form-hint">Included in the daily reminder email when due.</div>
                </div>

                @unless($isEdit)
                <div class="mb-3">
                    <label class="form-label">Conversation Notes</label>
                    <textarea name="initial_note" rows="4" class="form-control" placeholder="What did the client ask? Anything promised?">{{ old('initial_note') }}</textarea>
                </div>
                @endunless

                <button type="submit" class="btn text-white w-100" style="background:#C9A227;border:none;">
                    <i class="bi bi-check-lg me-1"></i>{{ $isEdit ? 'Save Changes' : 'Create Lead' }}
                </button>
                <a href="{{ $isEdit ? route('admin.leads.show', $lead) : route('admin.leads.index') }}" class="btn btn-outline-secondary w-100 mt-2">Cancel</a>
            </div>
        </div>
    </div>
</div>

<template id="itemRowTpl">
    <tr>
        <td>
            <select class="form-select form-select-sm it-cat" data-name="category">
                @foreach(LeadItem::CATEGORIES as $k => $c)@continue($k === 'room')<option value="{{ $k }}">{{ $c['label'] }}</option>@endforeach
            </select>
        </td>
        <td>
            <input type="text" class="form-control form-control-sm it-desc" data-name="description" placeholder="Description">
        </td>
        <td><input type="number" step="0.01" min="0" class="form-control form-control-sm it-qty" data-name="quantity" value="1"></td>
        <td><input type="number" step="0.01" min="0" class="form-control form-control-sm it-dur" data-name="duration" value="1"></td>
        <td><input type="number" step="0.01" min="0" class="form-control form-control-sm it-price" data-name="unit_price" value="0"></td>
        <td class="text-end it-amount">0.00</td>
        <td><button type="button" class="btn btn-sm btn-link text-danger p-0 it-remove"><i class="bi bi-x-circle"></i></button></td>
    </tr>
</template>

<template id="roomRowTpl">
    <tr>
        <td>
            <input type="hidden" data-name="category" value="room">
            <select class="form-select form-select-sm rm-room" data-name="room_id" required>
                <option value="">Select a room…</option>
                @foreach($roomsByType as $type => $list)
                    <optgroup label="{{ $type }}">
                        @foreach($list as $r)
                            <option value="{{ $r->id }}" data-rate="{{ $r->price_per_night }}">{{ $r->name }}{{ $r->room_number ? ' #' . $r->room_number : '' }} — {{ $currency }}{{ number_format($r->price_per_night) }}{{ $r->is_active ? '' : ' (inactive)' }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </td>
        <td><input type="number" step="1" min="1" class="form-control form-control-sm it-qty" data-name="quantity" value="1"></td>
        <td><input type="number" step="1" min="0" class="form-control form-control-sm it-dur rm-nights" data-name="duration" value="1"></td>
        <td><input type="number" step="0.01" min="0" class="form-control form-control-sm it-price" data-name="unit_price" value="0"></td>
        <td class="text-end it-amount">0.00</td>
        <td><button type="button" class="btn btn-sm btn-link text-danger p-0 it-remove"><i class="bi bi-x-circle"></i></button></td>
    </tr>
</template>

@push('page_script')
<script>
(function () {
    const body = document.getElementById('itemsBody');
    const roomsBody = document.getElementById('roomsBody');
    const tpl = document.getElementById('itemRowTpl');
    const roomTpl = document.getElementById('roomRowTpl');
    let idx = 0;

    const nights = () => {
        const a = document.getElementById('checkIn').value, b = document.getElementById('checkOut').value;
        if (!a || !b) return null;
        const n = Math.round((new Date(b) - new Date(a)) / 86400000);
        return n > 0 ? n : null;
    };
    const confDays = () => parseInt(document.querySelector('[name=conference_days]').value) || null;
    const confPax  = () => parseInt(document.querySelector('[name=conference_pax]').value) || null;

    function recalc() {
        let total = 0;
        document.querySelectorAll('#itemsBody tr, #roomsBody tr').forEach(tr => {
            const amt = (parseFloat(tr.querySelector('.it-qty').value) || 0) * (parseFloat(tr.querySelector('.it-dur').value) || 0) * (parseFloat(tr.querySelector('.it-price').value) || 0);
            tr.querySelector('.it-amount').textContent = amt.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
            total += amt;
        });
        document.getElementById('itemsTotal').textContent = total.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
        const n = nights();
        document.getElementById('nightsDisplay').value = n ?? '';
    }

    function addRow(data = {}) {
        const isRoom = data.category === 'room';
        const frag = (isRoom ? roomTpl : tpl).content.cloneNode(true);
        const tr = frag.querySelector('tr');
        tr.querySelectorAll('[data-name]').forEach(el => {
            el.name = `items[${idx}][${el.dataset.name}]`;
            if (data[el.dataset.name] !== undefined && data[el.dataset.name] !== null) el.value = data[el.dataset.name];
        });
        idx++;
        (isRoom ? roomsBody : body).appendChild(tr);
        if (isRoom) toggleRooms();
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
            if (e.target.closest('.it-remove')) { e.target.closest('tr').remove(); recalc(); toggleRooms(); }
        });
    });

    const enq = document.getElementById('enquiryType');
    const wantsRooms = () => ['rooms', 'rooms_conference'].includes(enq.value);
    function toggleRooms() {
        document.getElementById('roomsBlock').style.display = (wantsRooms() || roomsBody.children.length) ? '' : 'none';
    }
    document.getElementById('addRoomBtn').addEventListener('click', () => {
        addRow({ category: 'room', duration: nights() || 1 }).querySelector('.rm-room').focus();
    });

    document.querySelectorAll('[data-add]').forEach(btn => btn.addEventListener('click', () => {
        const cat = btn.dataset.add;
        const data = { category: cat, description: btn.dataset.desc || '' };
        if (cat === 'food') { data.quantity = confPax() || 1; data.duration = confDays() || nights() || 1; }
        if (cat === 'hall') { data.duration = confDays() || 1; }
        if (cat === 'service') { data.duration = confDays() || 1; }
        const tr = addRow(data);
        (cat === 'room' ? tr.querySelector('.it-roomtype') : tr.querySelector('.it-price')).focus();
    }));

    @json($oldItems).forEach(addRow);

    // Toggles
    const toggle = (chk, sel) => {
        const f = () => document.querySelectorAll(sel).forEach(el => el.style.display = chk.checked ? '' : 'none');
        chk.addEventListener('change', f); f();
    };
    toggle(document.getElementById('needsConference'), '#conferenceFields');
    toggle(document.getElementById('taxExempt'), '.tax-fields');

    enq.addEventListener('change', () => {
        toggleRooms();
        if (wantsRooms() && !roomsBody.children.length) addRow({ category: 'room', duration: nights() || 1 });
        if (['conference','rooms_conference','event'].includes(enq.value)) {
            const c = document.getElementById('needsConference');
            if (!c.checked) { c.checked = true; c.dispatchEvent(new Event('change')); }
        }
    });

    const st = document.getElementById('leadStatus');
    const lr = () => document.getElementById('lostReasonWrap').style.display = st.value === 'lost' ? '' : 'none';
    st.addEventListener('change', lr); lr();

    // Keep room nights in step with the stay dates (unless someone typed a different number)
    let lastNights = nights();
    ['checkIn','checkOut'].forEach(id => document.getElementById(id).addEventListener('change', () => {
        const n = nights();
        if (n) roomsBody.querySelectorAll('.rm-nights').forEach(i => {
            if (!parseFloat(i.value) || parseFloat(i.value) === lastNights || parseFloat(i.value) === 1) i.value = n;
        });
        lastNights = n;
        recalc();
    }));
    toggleRooms();
    if (wantsRooms() && !roomsBody.children.length && !{{ $lead->exists ? 'true' : 'false' }}) addRow({ category: 'room', duration: nights() || 1 });
    recalc();
})();
</script>
@endpush
