{{-- Needs-attention banners, under the facts card and above the tabs (so every tab shows them), each with its fix as a button. --}}
@php
    use App\Models\Lead;
@endphp
@php
    $canLog = $me->canRoute('admin.leads.activity');
    $canRemind = $lead->email && $me->canRoute('admin.leads.emails.store');
    $banners = [];
    if ($lead->isSpam()) {
        $banners[] = ['warn', 'bi-shield-exclamation', 'This lead is filed as spam' . ($lead->spam_by ? '' : ' automatically') . '.', ($lead->spam_reason ? $lead->spam_reason . ' ' : '') . 'It sends no alerts and is left out of the pipeline, counts and reports.', 'spam'];
    }
    if ($lead->is_decision_overdue) {
        $banners[] = ['danger', 'bi-exclamation-triangle-fill', 'Decision was due ' . $lead->expected_decision_date->format('d M Y') . '.', 'Call ' . $firstName . ', then mark this lead confirmed or lost.', 'chase'];
    } elseif ($lead->is_follow_up_overdue) {
        $banners[] = ['warn', 'bi-alarm', 'Follow-up was due ' . $lead->next_follow_up_at->format('d M Y, g:i A') . '.', $lead->next_follow_up_at->diffForHumans() . '. Contact ' . $firstName . ' or move the follow-up date.', 'chase'];
    }
    // Quiet information (blue / green / grey): what is coming up, or how the lead ended
    $info = [];
    if (!$lead->isSpam()) {
        if ($lead->status === 'won') {
            $info[] = ['ok', 'bi-check2-circle', 'This lead is confirmed' . ($lead->closed_at ? ' on ' . $lead->closed_at->format('j M Y') : '') . '.', 'Create the booking or invoice from the buttons above, and record payments on the Quote tab.', null];
        } elseif ($lead->status === 'lost') {
            $info[] = ['grey', 'bi-x-circle', 'This lead was lost' . ($lead->closed_at ? ' on ' . $lead->closed_at->format('j M Y') : '') . '.', ($lead->lost_reason ? 'Reason: ' . (Lead::LOST_REASONS[$lead->lost_reason] ?? $lead->lost_reason) . '. ' : '') . 'Choose a status to reopen it if the customer comes back.', null];
        } else {
            if ($lead->expected_decision_date && !$lead->is_decision_overdue) {
                $info[] = ['info', 'bi-hourglass-split', 'Decision expected ' . $lead->expected_decision_date->format('D j M Y') . '.', ucfirst($lead->expected_decision_date->diffForHumans()) . '. Follow up before then.', null];
            }
            if (!$lead->next_follow_up_at) {
                $info[] = ['info', 'bi-alarm', 'No follow-up is scheduled.', "Pick a date so this lead doesn't go quiet.", 'followup'];
            }
        }
    }
    if ($lead->tax_exempt && !$lead->taxDocumentReady()) {
        $banners[] = $lead->taxDetailsMissing()
            ? ['warn', 'bi-buildings', $vat . ' exempt: fill in the ' . implode(' and ', $lead->taxDetailsMissing()) . '.', "Only companies are exempt, not individuals. Until it is filled in and the exemption document is uploaded, this lead can't be quoted, confirmed, booked, invoiced or paid.", 'tax-details']
            : ['warn', 'bi-file-earmark-lock', $vat . " exempt: the exemption document isn't uploaded.", ($lead->tax_exempt_document ? 'Needed: ' . $lead->tax_exempt_document . '. ' : '') . "Until it is, this lead can't be quoted, confirmed, booked, invoiced or paid." . ($canDocs ? '' : ' Ask someone with Documents access to upload it.'), 'tax-doc'];
    }
@endphp
@foreach($banners as [$tone, $icon, $heading, $text, $kind])
    <div class="ld-attn {{ $tone }}" role="alert">
        <div class="ic"><i class="bi {{ $icon }}"></i></div>
        <div class="t"><div class="h">{{ $heading }}</div><div class="d">{{ $text }}</div></div>
        <div class="a">
            @if($kind === 'spam')
                @canroute('admin.leads.spam.restore')<form action="{{ route('admin.leads.spam.restore', $lead) }}" method="POST">@csrf @method('DELETE')<button class="lx-btn main"><i class="bi bi-shield-check"></i>Not spam: restore it</button></form>@endcanroute
            @elseif($kind === 'chase')
                @if($canLog)<button type="button" class="lx-btn main" data-log="call"><i class="bi bi-telephone"></i>Log a call</button>@endif
                @if($canRemind)<button type="button" class="lx-btn" data-email-compose><i class="bi bi-envelope"></i>Send reminder</button>@endif
            @elseif($kind === 'tax-doc' && $canDocs)
                <button type="button" class="lx-btn main" data-open-tab="documents"><i class="bi bi-file-earmark-arrow-up"></i>Upload it in Documents</button>
            @elseif($kind === 'tax-details' && $me->canRoute('admin.leads.quick-update'))
                <button type="button" class="lx-btn main" data-ov-open="enquiry"><i class="bi bi-pencil"></i>Fill in the details</button>
            @endif
        </div>
    </div>
@endforeach
@foreach($info as [$tone, $icon, $heading, $text, $kind])
    <div class="ld-attn {{ $tone }}" role="status">
        <div class="ic"><i class="bi {{ $icon }}"></i></div>
        <div class="t"><div class="h">{{ $heading }}</div><div class="d">{{ $text }}</div></div>
        @if($kind === 'followup' && $me->canRoute('admin.leads.quick-update'))<div class="a"><button type="button" class="lx-btn main" data-ov-open="pipeline"><i class="bi bi-calendar-plus"></i>Set a follow-up</button></div>@endif
    </div>
@endforeach
@error('proforma')<div class="ld-attn" role="alert"><div class="ic"><i class="bi bi-exclamation-circle"></i></div><div class="t"><div class="h">{{ $message }}</div></div></div>@enderror
