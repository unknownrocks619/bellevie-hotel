{{-- Top line, hero (name, status, actions), the facts card with its clickable progress strip, and the invoice / booking chips. --}}
@php
    use App\Models\Lead;
@endphp
@php
    $firstName = \Illuminate\Support\Str::before($lead->contact_name, ' ') ?: $lead->contact_name;
    $initials = collect(preg_split('/[\s\-\/&]+/', trim((string) $lead->contact_name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
    $linkedCo = $lead->linkedCompany();   // the company account this lead belongs to (tag under the name, for staff who can open accounts)
    $canEmailLead = $me->canRoute('admin.leads.emails.store');
    $seeContacts = \App\Support\Contact::visible();
    $statusBook = \App\Models\LeadStatus::book();
    $stageLabel = fn ($s) => $statusBook->get($s)?->name ?? ucfirst((string) $s);

    // Status menu: the four working steps (blocked once invoiced), then the outcome (still allowed while invoiced and open).
    $reopenAsk = fn ($s) => 'Reopen this lead at “' . $stageLabel($s) . '”?' . ($leadBookings->isNotEmpty() ? ' Booking ' . $wonInfo['booked'] . ' stays: cancel it on the booking page if the deal is off.' : '');
    $stageMenu = $canStatus || $canOutcome;

    // Status changes live in the dark "Change status" button (same menu as the pill). What is left as plain buttons are the actions of a confirmed lead.
    $primary = null;
    $others = [];
    if (!$lead->isSpam() && $lead->status === 'won') {
        $others = array_values(array_filter([
            // An invoiced lead can still get its booking (a record: the invoice is attached, the stay is marked checked out)
            ($canStatusRoute && $wonInfo['room'] && $leadBookings->isEmpty() && $me->canRoute('admin.bookings.store')) ? ['won', null, 'Create booking', 'bi-calendar-plus'] : null,
            $canInvoice ? ['invoice', null, 'Generate invoice', 'bi-receipt'] : null,
            $canNrmSend ? ['nrm', null, 'Send to Normalisée', 'bi-send'] : null,
        ]));
    }
    $hasMore = $me->canRoute('admin.leads.edit') || $canProforma || $me->canRoute('admin.leads.destroy') || ($me->canRoute('admin.leads.spam') && !$lead->isSpam() && !$lead->spamBlocker());
    $closed = in_array($lead->status, ['won', 'lost'], true);

    // Facts
    $range = function ($a, $b) {
        if (!$a) return null;
        if (!$b) return $a->format('j M Y');
        if ($a->isSameMonth($b)) return $a->format('j') . ' – ' . $b->format('j M Y');
        if ($a->isSameYear($b)) return $a->format('j M') . ' – ' . $b->format('j M Y');
        return $a->format('j M Y') . ' – ' . $b->format('j M Y');
    };
    $guestN = (int) $lead->adults + (int) $lead->children;
    $stayParts = array_filter([
        $lead->nights ? $lead->nights . ' ' . \Illuminate\Support\Str::plural('night', $lead->nights) : null,
        $roomCount > 0 ? $fmtN($roomCount) . ' ' . \Illuminate\Support\Str::plural('room', $roomCount) : null,
        $guestN ? $guestN . ' ' . \Illuminate\Support\Str::plural('guest', $guestN) : null,
        $lead->needs_conference && $lead->conference_pax ? $lead->conference_pax . ' at the event' : null,
    ]);
    if ($lead->check_in) { $stayMain = $range($lead->check_in, $lead->check_out); }
    elseif ($lead->conference_start_date) { $stayMain = $lead->conference_start_date->format('j M Y'); array_unshift($stayParts, 'Event'); }
    else { $stayMain = 'Dates not set'; }
    $valueMain = $latestProforma ? $latestProforma->total : $lead->estimated_value;
    $valueSub = $latestProforma ? 'Proforma ' . $latestProforma->number : ($lead->estimated_value > 0 ? 'Estimate' . ($lead->items->contains('price_includes_vat', true) ? '' : ', before tax') : 'Not priced yet');
    $srcLabel = (Lead::SOURCES[$lead->source] ?? $lead->source) . ($lead->visitorSession ? ' · ' . $lead->visitorSession->source_label : '');

    // Progress strip (display only): the open statuses in the order of Settings → Statuses (New · Contacted · Proforma sent · Negotiation …), then Confirmed, or Lost
    $stepKeys = $statusBook->openKeys();
    $curIdx = array_search($lead->status, $stepKeys, true);
    $lostIdx = $lead->status === 'lost' ? $lead->progress['step'] - 1 : null;   // the step it was lost at (-1 = unknown)
    // An optional step (Negotiation) only appears once the lead has been there (now, or at any time before): one count() per optional
    // status (the Overview may only run count queries on the timeline, never load it; see LeadPageTabsTest).
    $optionalKeys = $statusBook->open()->filter(fn ($s) => $s->optional)->keys()->all();
    $reachedOptional = array_values(array_filter($optionalKeys, fn ($k) => $lead->activities()->reorder()->where('type', 'status')->where('meta->to', $k)->count() > 0));
    $strip = [];
    foreach ($stepKeys as $i => $k) {
        if (in_array($k, $optionalKeys, true) && $lead->status !== $k && !in_array($k, $reachedOptional, true)) continue;
        $done = $lead->status === 'won' || ($lead->status === 'lost' ? $i <= $lostIdx : ($curIdx !== false && $i < $curIdx));
        $cur = $curIdx !== false && $i === $curIdx;
        $note = $k === 'quoted' && $latestProforma ? $latestProforma->number : ($k === 'contacted' && $lead->last_contacted_at && ($done || $cur) ? $lead->last_contacted_at->format('j M') : '');
        $strip[] = [$stageLabel($k), $done ? 'done' : ($cur ? 'cur' : ''), $note, $k];
    }
    $strip[] = $lead->status === 'lost'
        ? ['Lost', 'done lost', $lead->lost_reason ? (Lead::LOST_REASONS[$lead->lost_reason] ?? '') : ($lead->closed_at?->format('j M') ?? ''), 'lost']
        : ['Confirmed', $lead->status === 'won' ? 'done won' : '', $lead->status === 'won' ? ($lead->closed_at?->format('j M') ?? '') : '', 'won'];
@endphp
<div class="ld-top">
    <span><a href="{{ route('admin.leads.index', ['restore' => 1]) }}">Leads</a> <i class="bi bi-chevron-right" style="font-size:.6rem;"></i> {{ $lead->reference }}</span>
    <span>Created {{ $lead->created_at->format('d M Y') }}@if($lead->creator) by <b class="fw-semibold" style="color:var(--lx-ink2);">{{ $lead->creator->name }}</b>@endif</span>
</div>

{{-- One card, like the company account header: who (tile, name, line, badges) and the actions on top, the five facts under them, the progress strip last. --}}
<div class="ld-sum">
<div class="ld-hero">
    <div class="ld-who">
        <div class="ld-logo" title="{{ $lead->contact_name }}">{{ $initials ?: '?' }}</div>
        <div style="min-width:0;">
            <h1 class="ld-name">{{ $lead->contact_name }}</h1>
            @if($lead->position || $lead->organization)
                <div class="ld-subline">{{ collect([$lead->position, $lead->organization])->filter()->join(' · ') }}</div>
            @endif
            <div class="ld-badges">
                @if($stageMenu)
                <div class="dropdown">
                    <button type="button" class="lx-pill ld-pill-btn" data-bs-toggle="dropdown" aria-expanded="false" title="Change status" aria-haspopup="true" style="background:{{ $st['bg'] }};color:{{ $st['fg'] }};"><i class="d"></i>{{ $lead->status_label }}@if($lead->status === 'lost' && $lead->lost_reason) · {{ Lead::LOST_REASONS[$lead->lost_reason] ?? '' }}@endif<i class="bi bi-chevron-down caret"></i></button>
                    @include('admin.leads.show._status-menu')
                </div>
                @else
                    <span class="lx-pill" style="background:{{ $st['bg'] }};color:{{ $st['fg'] }};"@if($invoiced) title="Invoiced: the status is locked. Delete the invoice to change it." @endif><i class="d"></i>{{ $lead->status_label }}@if($lead->status === 'lost' && $lead->lost_reason) · {{ Lead::LOST_REASONS[$lead->lost_reason] ?? '' }}@endif @if($invoiced)<i class="bi bi-lock-fill" style="font-size:.65rem;"></i>@endif</span>
                @endif
                @if($prio)<span class="lx-pill" style="background:{{ $prio['color'] }}1a;color:{{ $prio['color'] }};"><i class="bi bi-flag"></i>{{ $prio['label'] }}</span>@endif
                @if($invoiced)<span class="ld-chip-inv" title="Invoiced: the status is locked{{ $lead->invoicedStatusChoices() ? ' (Confirmed or Lost can still be chosen)' : '' }}. Delete the invoice to change it."><i class="bi bi-lock-fill"></i>Invoiced · {{ $invoiceNumbers->join(', ') }}</span>@endif
                @if($linkedCo && $me->canRoute('admin.companies.edit'))<a href="{{ route('admin.companies.edit', $linkedCo) }}" class="ld-tag" title="Open this company's account page"><i class="bi bi-building"></i>{{ $linkedCo->name }} · account</a>@endif
            </div>
        </div>
    </div>

    <div class="ld-actions">
        <a href="{{ route('admin.leads.index', ['restore' => 1]) }}" class="lx-btn" title="Back to leads" aria-label="Back to leads"><i class="bi bi-arrow-left"></i>Back</a>
        @if($lead->phone && $seeContacts)<a href="tel:{{ $lead->phone }}" class="lx-btn icon" title="Call {{ $lead->phone }}" aria-label="Call"><i class="bi bi-telephone"></i></a>@endif
        @if($canEmailLead)
            @if($lead->email)
                <button type="button" class="lx-btn icon" data-email-compose title="Write an email to @contactEmail($lead->email)" aria-label="Email {{ $firstName }}"><i class="bi bi-envelope"></i></button>
            @else
                <span class="d-inline-block" title="This lead has no email address. Add one under Contact to write to {{ $firstName }}."><button type="button" class="lx-btn icon is-off" disabled aria-label="No email address" style="pointer-events:none;"><i class="bi bi-envelope"></i></button></span>
            @endif
        @elseif($lead->email)
            @contacts<a href="mailto:{{ $lead->email }}" class="lx-btn icon" title="Email {{ $lead->email }}" aria-label="Email"><i class="bi bi-envelope"></i></a>@endcontacts
        @endif
        @if(strlen($waNumber) >= 8 && $seeContacts)<a href="https://wa.me/{{ $waNumber }}" target="_blank" rel="noopener" class="lx-btn icon" title="WhatsApp" aria-label="WhatsApp"><i class="bi bi-whatsapp"></i></a>@endif
        @if($hasMore)
        <div class="dropdown">
            <button type="button" class="lx-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More actions"><i class="bi bi-three-dots"></i>More</button>
            <ul class="dropdown-menu dropdown-menu-end ld-menu" style="min-width:230px;">
                @canroute('admin.leads.edit')<li><a class="dropdown-item" href="{{ route('admin.leads.edit', $lead) }}"><i class="bi bi-pencil me-2"></i>Edit full form</a></li>@endcanroute
                @if($canProforma)<li><button type="button" class="dropdown-item" data-new-proforma><i class="bi bi-receipt me-2"></i>New proforma</button></li>@endif
                @if($me->canRoute('admin.leads.spam') && !$lead->isSpam() && !$lead->spamBlocker())
                    <li><hr class="dropdown-divider"></li>
                    <li><form action="{{ route('admin.leads.spam', $lead) }}" method="POST" data-confirm="Move lead {{ $lead->reference }} to Spam? It leaves the pipeline, counts and reports.">@csrf
                        <button class="dropdown-item"><i class="bi bi-shield-exclamation me-2"></i>Mark as spam</button></form></li>
                @endif
                @canroute('admin.leads.destroy')
                <li><form action="{{ route('admin.leads.destroy', $lead) }}" method="POST" data-confirm="Delete lead {{ $lead->reference }}? This cannot be undone.">@csrf @method('DELETE')
                    <button class="dropdown-item text-danger"><i class="bi bi-trash me-2"></i>Delete lead</button></form></li>
                @endcanroute
            </ul>
        </div>
        @endif
        @foreach(array_merge($others, $primary ? [$primary] : []) as $a)
            @php $cls = 'lx-btn'; @endphp
            @switch($a[0])
                @case('status')
                    <form action="{{ route('admin.leads.status', $lead) }}" method="POST" class="m-0">@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $a[1] }}">
                        <button class="{{ $cls }}"><i class="bi {{ $a[3] }}"></i>{{ $a[2] }}</button></form>
                    @break
                @case('proforma')
                    <button type="button" class="{{ $cls }}" data-new-proforma><i class="bi {{ $a[3] }}"></i>{{ $a[2] }}</button>
                    @break
                @case('won')
                    <button type="button" class="{{ $cls }}" data-won><i class="bi {{ $a[3] }}"></i>{{ $a[2] }}</button>
                    @break
                @case('invoice')
                    <button type="button" class="{{ $cls }}" data-bs-toggle="modal" data-bs-target="#leadInvoiceModal"><i class="bi {{ $a[3] }}"></i>{{ $a[2] }}</button>
                    @break
                @case('nrm')
                    <button type="button" class="{{ $cls }}" data-bs-toggle="modal" data-bs-target="#normaliseeModal" data-open-dgi="lead-{{ $lead->id }}"><i class="bi {{ $a[3] }}"></i><span>{{ $a[2] }}</span></button>
                    @break
            @endswitch
        @endforeach
        @if($stageMenu && !$lead->isSpam())
        <div class="dropdown">
            <button type="button" class="lx-btn main" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-arrow-left-right"></i>Change status<i class="bi bi-chevron-down" style="font-size:.7rem;"></i></button>
            @include('admin.leads.show._status-menu', ['menuClass' => 'dropdown-menu-end'])
        </div>
        @endif
    </div>
</div>

    <div class="ld-facts">
        <div class="ld-fact stay"><div class="k"><i class="bi bi-calendar3"></i>Stay / event</div><div class="v">{{ $stayMain }}</div><div class="s">{{ $stayParts ? implode(' · ', $stayParts) : 'No rooms or guests noted yet' }}</div></div>
        <div class="ld-fact"><div class="k"><i class="bi bi-signpost-split"></i>Enquiry</div><div class="v">{{ $lead->enquiryLabel() }}</div><div class="s">{{ $srcLabel }}</div></div>
        <div class="ld-fact"><div class="k"><i class="bi bi-cash-coin"></i>Estimated value</div><div class="v">{{ $money0($valueMain) }}</div><div class="s">{{ $valueSub }}</div></div>
        <div class="ld-fact"><div class="k"><i class="bi bi-person"></i>Owner</div>
            <div class="v own">
                @if($me->canRoute('admin.leads.assign'))
                <form id="ldAssignForm" action="{{ route('admin.leads.assign', $lead) }}" method="POST" class="d-none">@csrf</form>
                <div class="dropdown">
                    <button type="button" class="ld-own-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-haspopup="true" title="Change the owner">
                        @if($lead->assignee)<x-admin-avatar :name="$lead->assignee->name" :seed="'user' . $lead->assignee->id" size="sm" />@else<span class="ld-own-none"><i class="bi bi-person"></i></span>@endif
                        <span class="nm">{{ $lead->assignee->name ?? 'Unassigned' }}</span><i class="bi bi-chevron-down caret"></i>
                    </button>
                    <div class="dropdown-menu ld-st-menu ld-own-menu">
                        <div class="ld-st-h">Assign to</div>
                        <div class="ld-own-list">
                            @foreach(collect([null])->concat($users) as $u)
                                @php $isNow = ($u->id ?? null) === ($lead->assigned_to ?: null); @endphp
                                @if($isNow)
                                    <div class="ld-st-opt ld-own-now">@if($u)<x-admin-avatar :name="$u->name" :seed="'user' . $u->id" size="sm" />@else<span class="ld-own-none"><i class="bi bi-person-dash"></i></span>@endif<span class="tx"><b>{{ $u->name ?? 'Unassigned' }}</b></span><i class="bi bi-check-lg ok"></i></div>
                                @else
                                    <button type="submit" name="assigned_to" value="{{ $u->id ?? '' }}" form="ldAssignForm" class="ld-st-opt">@if($u)<x-admin-avatar :name="$u->name" :seed="'user' . $u->id" size="sm" />@else<span class="ld-own-none"><i class="bi bi-person-dash"></i></span>@endif<span class="tx"><b>{{ $u->name ?? 'Unassigned' }}</b></span></button>
                                @endif
                            @endforeach
                        </div>
                    </div>
                </div>
                @elseif(!$lead->assigned_to)
                <form action="{{ route('admin.leads.claim', $lead) }}" method="POST">
                    @csrf
                    <span class="lx-muted">Unassigned</span>
                    <button class="lx-btn gold sm"><i class="bi bi-person-plus"></i>Take this lead</button>
                </form>
                @else
                    <x-admin-avatar :name="$lead->assignee->name ?? '?'" :seed="'user' . $lead->assigned_to" size="sm" />{{ $lead->assignee->name ?? 'Unassigned' }}
                @endif
            </div>
            <div class="s">{{ $lead->assignee?->job_title ?: ($lead->assigned_to ? 'Lead owner' : 'Nobody owns this lead yet') }}</div>
        </div>
        {{-- Follow-up (or the outcome once the lead is closed): the date, and how far away or late it is --}}
        @php
            $fu = $lead->next_follow_up_at;
            $fuTone = '';
            if ($lead->status === 'won' || $lead->status === 'lost') {
                $fuK = ['bi-flag', 'Outcome'];
                $fuV = $lead->status === 'won' ? 'Confirmed' : 'Lost';
                $fuS = ($lead->closed_at ? $lead->closed_at->format('j M Y') : '') . ($lead->status === 'lost' && $lead->lost_reason ? ' · ' . (Lead::LOST_REASONS[$lead->lost_reason] ?? '') : '');
                $fuTone = $lead->status === 'won' ? 'ok' : '';
            } elseif ($fu) {
                $fuK = ['bi-alarm', 'Next follow-up'];
                $fuV = $fu->format('D j M, g:i A');
                $fuS = $lead->is_follow_up_overdue ? 'Overdue · ' . $fu->diffForHumans() : ($fu->isToday() ? 'Today' : ucfirst($fu->diffForHumans()));
                $fuTone = $lead->is_follow_up_overdue ? 'over' : ($fu->isToday() ? 'soon' : '');
            } else {
                $fuK = ['bi-alarm', 'Next follow-up'];
                $fuV = 'Not scheduled';
                $fuS = 'No date set yet';
                $fuTone = 'none';
            }
        @endphp
        <div class="ld-fact fu {{ $fuTone }}"><div class="k"><i class="bi {{ $fuK[0] }}"></i>{{ $fuK[1] }}</div><div class="v">{{ $fuV }}</div><div class="s">{{ $fuS }}</div></div>
    </div>

    @if($leadBookings->isNotEmpty())
    <div class="ld-chips">
            <span class="lx-muted"><i class="bi bi-calendar-check me-1"></i>{{ \Illuminate\Support\Str::plural('Booking', $leadBookings->count()) }}</span>
            @foreach($leadBookings as $bk)
                @if($me->canRoute('admin.bookings.show'))<a href="{{ route('admin.bookings.show', $bk) }}" class="lx-btn sm">@else<span class="lx-btn sm">@endif
                    <b>{{ $bk->booking_reference }}</b> · {{ $bk->room->name ?? 'Room' }} · {{ $bk->check_in->format('d M') }} – {{ $bk->check_out->format('d M') }}
                @if($me->canRoute('admin.bookings.show'))</a>@else</span>@endif
            @endforeach
    </div>
    @endif

    {{-- The progress strip is also a status control: each step does what the old status bar did (same PATCH, same confirmations, Confirmed through the won flow, Lost through #lostModal). Locked or not-permitted steps stay plain with a title saying why. --}}
    @if($canStatus)<form id="ldStripForm" action="{{ route('admin.leads.status', $lead) }}" method="POST" class="d-none">@csrf @method('PATCH')</form>@endif
    @php
        $lockWhy = $invoiced ? 'Invoiced: this step is locked. Delete the invoice to change the status.' : "You don't have permission to change the status.";
        $canPickFinal = $canOutcome && !$lead->isSpam();
    @endphp
    <div class="ld-prog {{ $lead->status === 'lost' ? 'closed' : '' }}" role="group" aria-label="Status: {{ $lead->status_label }}. {{ ($canStatus || $canOutcome) ? 'Click a step to change the status.' : '' }}" @if($canStatus || $canOutcome) title="Click a step to change the status" @endif>
        @foreach($strip as $i => [$label, $cls, $note, $key])
            @php
                $isNow = $key === $lead->status;                       // the step the lead is on (Confirmed / Lost when closed)
                $isFinal = in_array($key, ['won', 'lost'], true);
                $tip = ($note !== '' ? $label . ' · ' . $note . '. ' : '');
                $body = '<div class="dot">' . (str_contains($cls, 'done') ? '<i class="bi ' . (str_contains($cls, 'lost') ? 'bi-x-lg' : 'bi-check-lg') . '"></i>' : '') . '</div><div class="l">' . e($label) . '</div>' . ($note !== '' ? '<div class="n">' . e($note) . '</div>' : '');
            @endphp
            @if($i > 0)<span class="ld-ln {{ str_contains($strip[$i - 1][1], 'done') || (str_contains($strip[$i - 1][1], 'cur') && str_contains($cls, 'done')) ? 'on' : '' }}"></span>@endif
            @if($isNow)
                <div class="ld-ps {{ $cls }}" title="{{ $tip }}Current status">{!! $body !!}</div>
            @elseif(!$isFinal && $canStatus && !$lead->isSpam())
                <button type="submit" name="status" value="{{ $key }}" form="ldStripForm" class="ld-ps {{ $cls }} is-click" title="{{ $tip }}Change the status to {{ $label }}" @if($closed) data-confirm="{{ $reopenAsk($key) }}" @endif>{!! $body !!}</button>
            @elseif($isFinal && $canPickFinal)
                <button type="button" class="ld-ps {{ $cls }} is-click" data-won title="{{ $tip }}Mark this lead Confirmed">{!! $body !!}</button>
            @elseif($lead->isSpam())
                <div class="ld-ps {{ $cls }}" title="{{ $tip }}A spam lead has no status steps">{!! $body !!}</div>
            @else
                <div class="ld-ps {{ $cls }} is-off" title="{{ $tip }}{{ $lockWhy }}">{!! $body !!}</div>
            @endif
        @endforeach
        @if($canPickFinal && $lead->isOpen())
            <button type="button" class="ld-ps-lost" data-bs-toggle="modal" data-bs-target="#lostModal" title="Mark this lead Lost"><i class="bi bi-x-circle"></i><span>Lost</span></button>
        @endif
    </div>
</div>
