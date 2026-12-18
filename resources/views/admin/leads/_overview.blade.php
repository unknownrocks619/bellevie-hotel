{{--
    Lead overview (two columns): the enquiry, rates and special requirements on the left; contact, pipeline, what is next and the event on the right.
    Each card can be edited right here (pencil, or click a value): it saves only that section through admin.leads.quick-update.
    No activity timeline or emails here: the Activity tab loads them when it is opened.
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
    $what = Str::lower($lead->enquiryLabel(' and '));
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

    $firstNote = $enquiryNote;   // the customer's first message: one query in show(), never the timeline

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
    // Organization: a link to the company's account when the lead is linked to one; else "Create company" for staff who may add companies.
    $orgCell = $lead->organization;
    if ($lead->organization) {
        $linkedCo = $lead->linkedCompany();
        if ($linkedCo && auth()->user()->canRoute('admin.companies.edit')) {
            $orgCell = new HtmlString(e($lead->organization) . ' <a href="' . route('admin.companies.edit', $linkedCo) . '" class="lx-small" title="Open this company\'s account page"><i class="bi bi-link-45deg"></i>Account</a>');
        } elseif (!$linkedCo && auth()->user()->canRoute('admin.companies.store') && auth()->user()->canRoute('admin.leads.create-company')) {
            $orgCell = new HtmlString(e($lead->organization) . ' <form method="POST" action="' . route('admin.leads.create-company', $lead) . '" class="d-inline" onclick="event.stopPropagation()">' . csrf_field()
                . '<button class="btn btn-link btn-sm p-0 lx-small" title="Make a company from this organization and link the lead to it">Create company</button></form>');
        }
    }
    $due = fn ($text, $over) => new HtmlString('<span class="' . ($over ? 'lx-due-over' : '') . '">' . e($text) . '</span>');

    // section => [title, icon, rows: [label, value, field-to-focus, 'optional'?]]
    $cards = [
        'contact' => ['Contact', 'bi-person', [
            ['Name', $lead->contact_name, 'contact_name'],
            ['Position', $lead->position, 'position'],
            ['Organization', $orgCell, 'organization'],
            ['Type', Lead::ORGANIZATION_TYPES[$lead->organization_type] ?? null, 'organization_type'],
            ['Phone', $lead->phone ? ($seeContacts ? $link('tel:' . $lead->phone, $lead->phone) : \App\Support\Contact::phone($lead->phone)) : null, 'phone'],
            ['Other phone', \App\Support\Contact::phone($lead->alt_phone), 'alt_phone', 'optional'],
            ['Email', $emailValue, 'email'],
            ['Address', $lead->address, 'address'],
            ['First contact', $lead->first_contact_at?->format('D, d M Y · g:i A'), 'first_contact_at'],
            ['Guest record', $lead->guest ? new HtmlString('<a href="' . route('admin.guests.show', $lead->guest) . '">' . e($lead->guest->full_name) . '</a>') : null, null, 'optional'],
        ]],
        'enquiry' => ['Enquiry', 'bi-calendar3', [
            ['For', $lead->enquiryLabel(), 'enquiry_types[]'],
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
        'pipeline' => ['Pipeline', 'bi-flag', [
            ['Priority', Lead::PRIORITIES[$lead->priority]['label'] ?? null, 'priority'],
            ['Owner', $lead->assignee->name ?? 'Unassigned', 'assigned_to'],
            ['Next follow-up', $lead->next_follow_up_at ? $due($lead->next_follow_up_at->format('D, d M Y · g:i A'), $lead->is_follow_up_overdue) : null, 'next_follow_up_at'],
            ['Decision expected', $lead->expected_decision_date ? $due($lead->expected_decision_date->format('D, d M Y') . ($lead->is_decision_overdue ? ' · overdue' : ''), $lead->is_decision_overdue) : null, 'expected_decision_date'],
            ['Source', Lead::SOURCES[$lead->source] ?? $lead->source, null],
            ['Website source', $lead->visitorSession ? $lead->visitorSession->source_label . ($lead->visitorSession->channel_detail !== '—' ? ' · ' . $lead->visitorSession->channel_detail : '') : null, null, 'optional'],
            ['Last contacted', $lead->last_contacted_at?->diffForHumans() ?? 'Never', null],
            ['Created', $lead->created_at->format('d M Y, g:i A'), null],
            ['Closed', $lead->closed_at?->format('d M Y'), null, 'optional'],
            ['Lost reason', $lead->status === 'lost' ? (Lead::LOST_REASONS[$lead->lost_reason] ?? null) : null, null, 'optional'],
            ['Booking', $lead->booking?->booking_reference, null, 'optional'],
        ]],
    ];
    $dt = fn ($d, $f = 'Y-m-d') => $d?->format($f);
@endphp

@php
    // "What is next": where the lead is and what comes after.
    $hasPf = $lead->proformas->isNotEmpty();
    $hasBook = $lead->activeBookings()->exists();
    $hasInv = $lead->invoices()->exists();
    $next = [
        ['Contact the client', $lead->status !== 'new', $lead->last_contacted_at ? 'Last contacted ' . $lead->last_contacted_at->diffForHumans() : 'Call or email to start the conversation.'],
        ['Send a proforma', $hasPf, $hasPf ? 'Latest ' . $lead->proformas->first()->number . ' · ' . $currency . ' ' . number_format((float) $lead->proformas->first()->total, 0) : 'Price the rooms and halls, then generate a proforma on the Quote tab.'],
        ['Client confirms', $lead->status === 'won', $lead->status === 'won' ? 'Confirmed' . ($lead->closed_at ? ' on ' . $lead->closed_at->format('d M Y') : '') : ($lead->expected_decision_date ? 'Decision expected ' . $lead->expected_decision_date->format('d M Y') : 'Mark the lead confirmed once they agree.')],
        ['Booking or invoice', $hasBook || $hasInv, $hasBook ? 'Booking created' : ($hasInv ? 'Invoice issued' : ($lead->needsRoomBooking() ? 'Create the booking, or invoice it from the Quote tab.' : 'Generate the invoice from the Quote tab.'))],
    ];
    $nextCur = collect($next)->search(fn ($n) => !$n[1]);
@endphp

<div class="ld-two">
    <div class="ld-col">
        {{-- What this lead is about --}}
        <div class="ld-card">
            <div class="ld-card-h"><h3><i class="bi bi-chat-left-text"></i>Their enquiry</h3>
                @if($canEmail && $firstNote && $replyable($firstNote))<button type="button" class="lx-btn sm" data-email-compose data-reply-to="{{ $firstNote->id }}" data-subject="{{ $replySubject($firstNote) }}"><i class="bi bi-reply"></i>Reply by email</button>@endif
            </div>
            <div class="ld-card-b">
                <div class="ld-story">{{ $story }}</div>
                @if($chips)
                    <div class="ld-story-chips">@foreach($chips as [$icon, $text])<span><i class="bi {{ $icon }}"></i>{{ $text }}</span>@endforeach</div>
                @endif
                @if($firstNote)
                    <div class="ld-quote">
                        <div class="m">First message · {{ $firstNote->type_label }} · {{ $firstNote->user->name ?? 'System' }} · {{ $firstNote->created_at->format('d M Y') }}</div>
                        @php $actSubject = $mailer->subjectOf($firstNote); @endphp
                        @if($actSubject)<div class="fw-semibold" style="color:var(--lx-ink);">{{ $actSubject }}</div>@endif
                        <div class="t">{{ \App\Support\Contact::text(Str::limit($mailer->messageOf($firstNote), 600)) }}</div>
                    </div>
                @endif
            </div>
        </div>

        {{-- Enquiry, payment and tax and Contact sit side by side (a card being edited stays in its half, fields stacked) --}}
        <div class="ld-pair">
            @include('admin.leads._overview-card', ['key' => 'enquiry', 'title' => 'Enquiry, payment and tax', 'icon' => 'bi-calendar3', 'rows' => $cards['enquiry'][2]])
            @include('admin.leads._overview-card', ['key' => 'contact', 'title' => $cards['contact'][0], 'icon' => $cards['contact'][1], 'rows' => $cards['contact'][2]])
        </div>
        @include('admin.leads._log-card')
        @include('admin.leads._rates-card', ['ctx' => 'ov'])

        {{-- Special requirements --}}
        <div class="ld-card ov-card" data-section="requirements" id="ov-requirements">
            <div class="ld-card-h">
                <h3><i class="bi bi-card-text"></i>Special requirements</h3>
                @if($canEdit)<button type="button" class="lx-btn ghost sm ov-edit-btn" data-ov-edit aria-label="Edit special requirements"><i class="bi bi-pencil"></i>Edit</button>@endif
            </div>
            <div class="ld-card-b">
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
        </div>
    </div>

    <div class="ld-col">
        @include('admin.leads._overview-card', ['key' => 'pipeline', 'title' => $cards['pipeline'][0], 'icon' => $cards['pipeline'][1], 'rows' => $cards['pipeline'][2]])

        <div class="ld-card" id="ov-next">
            <div class="ld-card-h"><h3><i class="bi bi-list-check"></i>What is next</h3></div>
            <div class="ld-card-b">
                @if($lead->status === 'lost')
                    <div class="lx-sub">This lead was lost{{ $lead->lost_reason ? ' · ' . (Lead::LOST_REASONS[$lead->lost_reason] ?? '') : '' }}. Nothing more is due.</div>
                @else
                <ul class="ld-next">
                    @foreach($next as $i => [$label, $done, $hint])
                        <li class="{{ $done ? 'done' : ($i === $nextCur ? 'cur' : '') }}"><span class="box">@if($done)<i class="bi bi-check-lg"></i>@endif</span><div><div class="t">{{ $label }}</div><div class="h">{{ $hint }}</div></div></li>
                    @endforeach
                </ul>
                @endif
            </div>
        </div>

        @include('admin.leads._overview-card', ['key' => 'conference', 'title' => $cards['conference'][0], 'icon' => $cards['conference'][1], 'rows' => $cards['conference'][2]])
    </div>
</div>
