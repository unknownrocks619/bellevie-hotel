{{--
    Lead overview: what the enquiry is about, then every detail in separate cards.
    Each card can be edited right here (pencil, or click a value) — it saves only that section
    through admin.leads.quick-update, so nobody has to go to the full Edit page.
--}}
@php
    use App\Models\Lead;
    use App\Models\LeadItem;
    use Illuminate\Support\HtmlString;
    use Illuminate\Support\Str;

    $canEdit  = auth()->user()->canRoute('admin.leads.quick-update');
    $mailer   = app(\App\Services\LeadMailer::class);
    $canEmail = $lead->email && auth()->user()->canRoute('admin.leads.emails.store');
    $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $time = fn ($t) => $t ? \Carbon\Carbon::parse($t)->format('g:i A') : null;
    $roomItems = $lead->items->where('category', 'room');
    $roomCount = (float) $roomItems->sum('quantity');
    $hasConference = $lead->needs_conference || $lead->conference_pax || $lead->conference_days || $lead->conference_start_date || $lead->seating_arrangement || $lead->conference_equipment;

    $range = function ($a, $b) {
        if (!$a) return null;
        if (!$b) return $a->format('d M Y');
        if ($a->isSameMonth($b)) return $a->format('d') . ' – ' . $b->format('d M Y');
        if ($a->isSameYear($b)) return $a->format('d M') . ' – ' . $b->format('d M Y');
        return $a->format('d M Y') . ' – ' . $b->format('d M Y');
    };

    // One-line story of the enquiry.
    $who = $lead->contact_name . ($lead->position ? ' (' . $lead->position . ')' : '') . ($lead->organization ? ' from ' . $lead->organization : '');
    $via = Str::lower(Lead::SOURCES[$lead->source] ?? $lead->source);
    $what = Str::lower(Lead::ENQUIRY_TYPES[$lead->enquiry_type] ?? $lead->enquiry_type);
    $story = "{$who} contacted us by {$via} about {$what}"
        . ($lead->check_in ? ' for ' . $range($lead->check_in, $lead->check_out) : ($lead->conference_start_date ? ' on ' . $lead->conference_start_date->format('d M Y') : ''))
        . '.';

    $chips = array_filter([
        $roomCount > 0 ? ['bi-door-open', $n($roomCount) . ' ' . Str::plural('room', $roomCount) . ($lead->nights ? ' · ' . $lead->nights . ' ' . Str::plural('night', $lead->nights) : '')] : null,
        ($lead->adults || $lead->children) ? ['bi-people', collect([$lead->adults ? $lead->adults . ' ' . Str::plural('adult', $lead->adults) : null, $lead->children ? $lead->children . ' ' . Str::plural('child', $lead->children) : null])->filter()->join(', ')] : null,
        $hasConference ? ['bi-easel', collect([$lead->conference_pax ? $lead->conference_pax . ' pax' : 'Conference', $lead->conference_days ? $lead->conference_days . ' ' . Str::plural('day', $lead->conference_days) : null, Lead::SEATING[$lead->seating_arrangement] ?? null])->filter()->join(' · ')] : null,
        $lead->estimated_value > 0 ? ['bi-cash-coin', $currency . ' ' . number_format((float) $lead->estimated_value, 0)] : null,
        $lead->tax_exempt ? ['bi-shield-check', $vat . ' exempt'] : null,
    ]);

    $firstNote = $lead->activities->where('type', 'note')->sortBy([['created_at', 'asc'], ['id', 'asc']])->first();
    $latest = $lead->activities->whereNotIn('type', ['system', 'change', 'status'])->sortBy([['created_at', 'desc'], ['id', 'desc']])->first();
    if ($latest && $firstNote && $latest->is($firstNote)) $latest = null;

    $empty = new HtmlString('<span class="ov-empty-v">—</span>');
    $v = fn ($x) => ($x === null || $x === '') ? $empty : $x;
    $link = fn ($href, $text) => new HtmlString('<a href="' . e($href) . '">' . e($text) . '</a>');
    // Contact details are masked without "See emails & phone numbers" (no mailto / tel links then either).
    $seeContacts = \App\Support\Contact::visible();
    $shownEmail = \App\Support\Contact::email($lead->email);
    $emailValue = $lead->email
        ? ($canEmail ? new HtmlString('<a href="#" data-email-compose title="Write an email to ' . e($shownEmail) . '">' . e($shownEmail) . '</a> <i class="bi bi-reply" style="color:var(--lx-gold700);"></i>')
            : ($seeContacts ? $link('mailto:' . $lead->email, $lead->email) : $shownEmail))
        : null;
    $due = fn ($text, $over) => new HtmlString('<span class="' . ($over ? 'lx-due-over' : '') . '">' . e($text) . '</span>');

    // section => [title, icon, rows: [label, value, field-to-focus, 'optional'?]]
    $cards = [
        'contact' => ['Contact', 'bi-person', [
            ['Name', $lead->contact_name, 'contact_name'],
            ['Position', $lead->position, 'position'],
            ['Organization', $lead->organization, 'organization'],
            ['Type', Lead::ORGANIZATION_TYPES[$lead->organization_type] ?? null, 'organization_type'],
            ['Phone', $lead->phone ? ($seeContacts ? $link('tel:' . $lead->phone, $lead->phone) : \App\Support\Contact::phone($lead->phone)) : null, 'phone'],
            ['Other phone', \App\Support\Contact::phone($lead->alt_phone), 'alt_phone', 'optional'],
            ['Email', $emailValue, 'email'],
            ['Address', $lead->address, 'address'],
            ['Guest record', $lead->guest ? new HtmlString('<a href="' . route('admin.guests.show', $lead->guest) . '">' . e($lead->guest->full_name) . '</a>') : null, null, 'optional'],
        ]],
        'enquiry' => ['Enquiry', 'bi-calendar3', [
            ['For', Lead::ENQUIRY_TYPES[$lead->enquiry_type] ?? $lead->enquiry_type, 'enquiry_type'],
            ['Source', (Lead::SOURCES[$lead->source] ?? $lead->source) . ($lead->visitorSession ? ' · ' . $lead->visitorSession->source_label : ''), 'source'],
            ['Stay', $lead->check_in ? $range($lead->check_in, $lead->check_out) . ($lead->nights ? ' (' . $lead->nights . ' ' . Str::plural('night', $lead->nights) . ')' : '') : null, 'check_in'],
            ['Rooms', $roomItems->isNotEmpty() ? new HtmlString($roomItems->map(fn ($r) => e($r->description) . ' <span class="lx-muted">× ' . $n($r->quantity) . '</span>')->join('<br>')) : null, null],
            ['Guests', collect([$lead->adults ? $lead->adults . ' ' . Str::plural('adult', $lead->adults) : null, $lead->children ? $lead->children . ' ' . Str::plural('child', $lead->children) : null])->filter()->join(', ') ?: null, 'adults'],
            ['Payment mode', Lead::PAYMENT_MODES[$lead->payment_mode] ?? null, 'payment_mode'],
            [$vat . ' exempt', $lead->tax_exempt ? 'Yes' . ($lead->tax_exempt_document ? ' · ' . $lead->tax_exempt_document : '') . ($lead->tax_number ? ' · NIF ' . $lead->tax_number : '') . ($lead->taxDocument() ? ' · document uploaded' : ' · document NOT uploaded') : 'No', 'tax_exempt'],
        ]],
        'conference' => ['Conference / event', 'bi-easel', $lead->needs_conference ? [
            ['People', $lead->conference_pax, 'conference_pax'],
            ['Days', $lead->conference_days, 'conference_days'],
            ['Start date', $lead->conference_start_date?->format('D, d M Y'), 'conference_start_date'],
            ['Timing', $lead->conference_start_time ? $time($lead->conference_start_time) . ' – ' . ($time($lead->conference_end_time) ?? '?') : null, 'conference_start_time'],
            ['Seating', Lead::SEATING[$lead->seating_arrangement] ?? null, 'seating_arrangement'],
            ['Equipment', $lead->conference_equipment, 'conference_equipment'],
        ] : []],
        'pipeline' => ['Follow-up', 'bi-flag', [
            ['Priority', Lead::PRIORITIES[$lead->priority]['label'] ?? null, 'priority'],
            ['Owner', $lead->assignee->name ?? 'Unassigned', 'assigned_to'],
            ['Next follow-up', $lead->next_follow_up_at ? $due($lead->next_follow_up_at->format('D, d M Y · g:i A'), $lead->is_follow_up_overdue) : null, 'next_follow_up_at'],
            ['Confirm by', $lead->expected_decision_date ? $due($lead->expected_decision_date->format('D, d M Y') . ($lead->is_decision_overdue ? ' · overdue' : ''), $lead->is_decision_overdue) : null, 'expected_decision_date'],
            ['Last contacted', $lead->last_contacted_at?->diffForHumans() ?? 'Never', null],
            ['Created', $lead->created_at->format('d M Y, g:i A'), null],
            ['Closed', $lead->closed_at?->format('d M Y'), null, 'optional'],
            ['Lost reason', $lead->status === 'lost' ? (Lead::LOST_REASONS[$lead->lost_reason] ?? null) : null, null, 'optional'],
            ['Booking', $lead->booking?->booking_reference, null, 'optional'],
        ]],
    ];
    $dt = fn ($d, $f = 'Y-m-d') => $d?->format($f);
@endphp

<style>
    .ov { padding:16px; display:flex; flex-direction:column; gap:14px; }
    .ov-story { padding:16px 18px; background:#FCFCFD; border:1px solid var(--lx-line); border-radius:10px; }
    .ov-story .s { font-size:.98rem; line-height:1.55; color:var(--lx-ink); }
    .ov-chips { display:flex; flex-wrap:wrap; gap:6px; margin-top:10px; }
    .ov-chips span { display:inline-flex; align-items:center; gap:6px; font-size:.78rem; color:var(--lx-ink2); background:#fff; border:1px solid var(--lx-line2); border-radius:999px; padding:3px 10px; }
    .ov-chips i { color:var(--lx-gold700); }
    .ov-quote { margin-top:12px; padding:10px 14px; border-left:3px solid var(--lx-gold100); background:#fff; font-size:.88rem; color:var(--lx-ink2); }
    .ov-quote .m { font-size:.72rem; color:var(--lx-ink3); margin-bottom:3px; }
    .ov-quote .t { white-space:pre-line; overflow-wrap:break-word; }
    .ov-quote .acts { margin-top:8px; display:flex; gap:6px; }
    .ov-cards { display:grid; grid-template-columns:repeat(auto-fit, minmax(320px, 1fr)); gap:14px; align-items:start; }
    .ov-card { background:#fff; border:1px solid var(--lx-line); border-radius:10px; padding:14px 16px; min-width:0; scroll-margin-top:80px; }
    .ov-card.wide, .ov-card.editing { grid-column:1 / -1; }
    .ov-card.editing { border-color:var(--lx-gold100); box-shadow:0 0 0 3px rgba(201,162,39,.10); }
    .ov-card-h { display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:8px; min-height:28px; }
    .ov-card-h h3 { font-family:'Inter',sans-serif; font-size:.74rem; font-weight:600; text-transform:uppercase; letter-spacing:.06em; color:var(--lx-gold700); margin:0; display:flex; align-items:center; gap:7px; }
    .ov-row { display:grid; grid-template-columns:112px minmax(0,1fr); gap:12px; padding:7px 0; border-bottom:1px dashed var(--lx-line); font-size:.86rem; }
    .ov-row:last-child { border-bottom:0; }
    .ov-row .k { color:var(--lx-ink3); }
    .ov-row .v { overflow-wrap:break-word; white-space:pre-line; }
    .ov-row .v a { color:var(--lx-ink); text-decoration:underline; text-decoration-color:var(--lx-line2); text-underline-offset:3px; }
    .ov-row .v a:hover { text-decoration-color:var(--lx-gold); }
    .ov-row.can-edit { cursor:pointer; border-radius:6px; }
    .ov-row.can-edit:hover { background:#FAFAFB; box-shadow:-6px 0 0 #FAFAFB, 6px 0 0 #FAFAFB; }
    .ov-empty-v { color:#C3C8CF; }
    .ov-card .ov-form { display:none; }
    .ov-card.editing .ov-view { display:none; }
    .ov-card.editing .ov-form { display:block; }
    .ov-card.editing .ov-edit-btn { display:none; }
    .ov-form .form-label { margin-bottom:3px; }
    .ov-form .actions { display:flex; gap:8px; align-items:center; margin-top:14px; padding-top:12px; border-top:1px solid var(--lx-line); }
    .ov-none { color:var(--lx-ink3); font-size:.84rem; padding:4px 0; }
    .ov-items { width:100%; min-width:680px; }
    .ov-items th { font-size:.72rem; font-weight:500; color:var(--lx-ink3); padding:0 6px 6px 0; white-space:nowrap; }
    .ov-items td { padding:0 6px 6px 0; vertical-align:top; }
    .ov-items .form-control, .ov-items .form-select { min-height:34px; font-size:.82rem; }
    .ov-stay-row[hidden] { display:none; }
    .ov-items .ov-stay-row td { padding:0 0 10px; }
    .ov-stay { margin-top:-2px; }
    .ov-stay-fields { display:flex; flex-wrap:wrap; align-items:center; gap:6px; font-size:.78rem; }
    .ov-stay-fields[hidden] { display:none; }
    .ov-items .ov-stay-fields .form-control { width:142px; min-height:30px; padding-top:2px; padding-bottom:2px; font-size:.78rem; }
    .ov-stay-btn { border:0; background:none; padding:0; font-size:.74rem; color:var(--lx-gold700); }
    .ov-stay-btn:hover { text-decoration:underline; }
    .ov-items input[readonly] { background:#F7F8FA; color:var(--lx-ink3); }
    .ov-items .amt { text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; padding-top:8px; font-weight:600; }
    @media (max-width: 767px) { .ov-row { grid-template-columns:96px minmax(0,1fr); } }
</style>

<div class="ov">
    {{-- What this lead is about --}}
    <div class="ov-story">
        <div class="s">{{ $story }}</div>
        @if($chips)
            <div class="ov-chips">@foreach($chips as [$icon, $text])<span><i class="bi {{ $icon }}"></i>{{ $text }}</span>@endforeach</div>
        @endif
        @foreach(array_filter([['First note', $firstNote], ['Latest', $latest]], fn ($x) => $x[1]) as [$label, $act])
            <div class="ov-quote">
                <div class="m">{{ $label }} · {{ $act->type_label }} · {{ $act->user->name ?? 'System' }} · {{ $act->created_at->format('d M Y') }}</div>
                @php $actSubject = $act->type === 'email' ? ($act->meta['subject'] ?? null) : $mailer->subjectOf($act); @endphp
                @if($actSubject)<div class="fw-semibold" style="color:var(--lx-ink);">{{ $actSubject }}</div>@endif
                <div class="t">{{ Str::limit($act->type === 'email' ? $act->body : $mailer->messageOf($act), 600) }}</div>
                @if($canEmail && $replyable($act))
                    <div class="acts"><button type="button" class="lx-btn sm" data-email-compose data-reply-to="{{ $act->id }}" data-subject="{{ $replySubject($act) }}"><i class="bi bi-reply"></i>Reply by email</button></div>
                @endif
            </div>
        @endforeach
    </div>

    <div class="ov-cards">
        @foreach($cards as $key => [$title, $icon, $rows])
            <div class="ov-card" data-section="{{ $key }}" id="ov-{{ $key }}">
                <div class="ov-card-h">
                    <h3><i class="bi {{ $icon }}"></i>{{ $title }}</h3>
                    @if($canEdit)<button type="button" class="lx-btn ghost sm ov-edit-btn" data-ov-edit aria-label="Edit {{ Str::lower($title) }}"><i class="bi bi-pencil"></i>Edit</button>@endif
                </div>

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
                            <div class="col-md-6"><label class="form-label">Organization</label>@include('admin.leads._org-picker', ['orgId' => 'ovOrg', 'orgValue' => $lead->organization])</div>
                            <div class="col-md-6"><label class="form-label">Type</label><select name="organization_type" class="form-select"><option value="">—</option>@foreach(Lead::ORGANIZATION_TYPES as $k => $l)<option value="{{ $k }}" @selected($lead->organization_type === $k)>{{ $l }}</option>@endforeach</select></div>
                            <div class="col-md-4"><label class="form-label">Phone</label><input name="phone" class="form-control" value="{{ \App\Support\Contact::inputValue(null, $lead->phone) }}" placeholder="{{ \App\Support\Contact::placeholder($lead->phone) }}"></div>
                            <div class="col-md-4"><label class="form-label">Other phone</label><input name="alt_phone" class="form-control" value="{{ \App\Support\Contact::inputValue(null, $lead->alt_phone) }}" placeholder="{{ \App\Support\Contact::placeholder($lead->alt_phone) }}"></div>
                            <div class="col-md-4"><label class="form-label">Email</label><input type="email" name="email" class="form-control" value="{{ \App\Support\Contact::inputValue(null, $lead->email) }}" placeholder="{{ \App\Support\Contact::placeholder($lead->email) }}"></div>
                            <div class="col-12"><label class="form-label">Address</label><input name="address" class="form-control" value="{{ $lead->address }}"></div>
                            @break
                        @case('enquiry')
                            <div class="col-md-4"><label class="form-label">For</label><select name="enquiry_type" class="form-select">@foreach(Lead::ENQUIRY_TYPES as $k => $l)<option value="{{ $k }}" @selected($lead->enquiry_type === $k)>{{ $l }}</option>@endforeach</select></div>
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
        @endforeach

        {{-- Special requirements --}}
        <div class="ov-card wide" data-section="requirements" id="ov-requirements">
            <div class="ov-card-h">
                <h3><i class="bi bi-card-text"></i>Special requirements</h3>
                @if($canEdit)<button type="button" class="lx-btn ghost sm ov-edit-btn" data-ov-edit aria-label="Edit special requirements"><i class="bi bi-pencil"></i>Edit</button>@endif
            </div>
            <div class="ov-view">
                @if($lead->special_requirements)
                    <div class="ov-row {{ $canEdit ? 'can-edit' : '' }}" style="grid-template-columns:1fr;" @if($canEdit) data-ov-field="special_requirements" title="Click to edit" @endif><span class="v">{{ $lead->special_requirements }}</span></div>
                @else
                    <div class="ov-none">Nothing noted.@if($canEdit) <a href="#" data-ov-edit style="color:var(--lx-gold700);">Add</a>@endif</div>
                @endif
            </div>
            @if($canEdit)
            <form class="ov-form" method="POST" action="{{ route('admin.leads.quick-update', $lead) }}" novalidate>
                @csrf @method('PATCH')
                <input type="hidden" name="_section" value="requirements">
                <textarea name="special_requirements" rows="4" class="form-control" placeholder="Airport pickup, vegetarian meals, late check-out…">{{ $lead->special_requirements }}</textarea>
                <div class="actions"><button type="submit" class="lx-btn gold sm"><i class="bi bi-check2"></i>Save</button><button type="button" class="lx-btn sm" data-ov-cancel>Cancel</button><span class="lx-muted lx-small ms-auto ov-status" aria-live="polite"></span></div>
            </form>
            @endif
        </div>

        @include('admin.leads._rates-card', ['ctx' => 'ov'])

    </div>
</div>
