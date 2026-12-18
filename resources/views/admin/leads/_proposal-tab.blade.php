{{--
    Proposal tab of the lead page: stage 2 of the client lifecycle, "Service proposal submitted".
    Two dedicated tabs: By email (recipients, status Sent / Opened / Awaiting feedback) and Physical delivery (courier, receiver, signed
    proof of receipt, which is mandatory). Controller: App\Http\Controllers\Admin\LeadProposalController (errors in the "proposal" bag).
    Needs: $lead (proformas loaded), $currency. Everyone who can open the lead sees this tab; recording needs "Record service
    proposals" and opening a file needs "Open proposal files" (Leads extras, opt-in).
--}}
@php
    use App\Models\LeadProposal;
    use App\Models\RateType;
    use App\Support\Contact;

    $ppMe = auth()->user();
    $canRecord = $ppMe->canRoute('admin.leads.proposals.store');
    $canFile = $ppMe->canRoute('admin.leads.proposals.file');
    $seeContacts = Contact::visible();
    $proposals = $lead->proposals()->with(['files', 'creator:id,name', 'email:id,lead_id,attachment_name'])->get();
    $byEmail = $proposals->where('channel', LeadProposal::EMAIL)->values();
    $byHand = $proposals->where('channel', LeadProposal::PHYSICAL)->values();
    $rateTypes = RateType::ordered();
    $roomTypes = \App\Models\RoomType::where('is_active', true)->orderBy('name')->pluck('name')->all();
    $moveTo = \App\Models\LeadStatus::book()->trigger('progress', 'proposal_submitted')?->status;
    $staffNames = \App\Models\User::where('is_active', true)->orderBy('name')->pluck('name')->all();
    $ppErr = $errors->getBag('proposal');
    $oldInput = old('channel') ? old() : null;
    $editing = $oldInput && !empty($oldInput['_edit']) ? $proposals->firstWhere('id', (int) $oldInput['_edit']) : null; // a failed edit gets the files the record already has back

    // What each proforma offers, to pre-fill the form when one is chosen.
    $pfData = $lead->proformas->mapWithKeys(function ($pf) use ($currency) {
        $off = LeadProposal::offeredBy($pf);
        $lines = collect($pf->items ?? [])->pluck('description')->filter()->take(8)->join('; ');
        $text = ($pf->rate_type_name ? RateType::labelFor($pf->rate_type_name, $pf->rate_type_percent) . ': ' : '') . $lines
            . ($lines ? '. ' : '') . 'Total ' . $currency . ' ' . number_format((float) $pf->total, 2)
            . ($pf->valid_until ? ', valid until ' . $pf->valid_until->format('d M Y') : '') . '.';

        return [$pf->id => $off + ['valid_until' => $pf->valid_until?->toDateString(), 'rate_type_id' => $pf->rate_type_id, 'summary' => $text]];
    });
    $defaultRate = RateType::suggestedFor($lead->organization_type)?->id;
    $ppData = [
        'pf' => $pfData, 'old' => $oldInput, 'seeContacts' => $seeContacts,
        'defaults' => [
            'proforma' => $lead->proformas->first()?->id, 'rate' => $defaultRate, 'by' => $ppMe->name,
            'today' => now()->toDateString(), 'now' => now()->format('Y-m-d\TH:i'),
            'recipient' => ['name' => $lead->contact_name, 'title' => $lead->position, 'email' => $seeContacts ? $lead->email : ''],
        ],
        'storeUrl' => route('admin.leads.proposals.store', $lead),
        'updateUrl' => route('admin.leads.proposals.update', [$lead, '__ID__']),
        'serverOpen' => $ppErr->any() || $oldInput ? ($oldInput['channel'] ?? null) : null,
        'editFiles' => $editing?->attachments()->map(fn ($f) => ['id' => $f->id, 'name' => $f->name])->all() ?? [],
        'editProof' => $editing?->proof() ? ['id' => $editing->proof()->id, 'name' => $editing->proof()->name] : null,
    ];

    // Sending from here: the lead needs an email address and the user the right to email; the latest proforma travels as the PDF.
    $canSendMail = $lead->email && $ppMe->canRoute('admin.leads.emails.store');
    $sendDoc = $canSendMail ? collect(array_keys($attachableDocs ?? []))->first(fn ($k) => str_starts_with($k, 'proforma:')) : null;
    $canSendPdf = $ppMe->canRoute('admin.leads.proformas.show');   // keeping a copy of the proforma PDF on a record needs the right to open proformas

    // One line for the progress card of each channel.
    $emailLast = $byEmail->first();
    $handLast = $byHand->first();
@endphp

<style>
    #pp .pp-flow { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
    @media (max-width:760px) { #pp .pp-flow { grid-template-columns:1fr; } }
    #pp .pp-step { display:flex; gap:12px; align-items:flex-start; padding:12px 14px; border:1px solid var(--lx-line2); border-radius:10px; background:#fff; }
    #pp .pp-step .dot { width:32px; height:32px; border-radius:50%; flex:none; display:flex; align-items:center; justify-content:center; background:#F3F4F6; color:var(--lx-ink3); font-size:1rem; }
    #pp .pp-step.done .dot { background:#DCFCE7; color:#15803D; }
    #pp .pp-step:not(.done) { border-style:dashed; }
    #pp .pp-step .t { font-weight:600; font-size:.88rem; color:var(--lx-ink); }
    #pp .pp-step .s { font-size:.78rem; color:var(--lx-ink2); margin-top:2px; }
    #pp .pp-tabs { display:inline-flex; gap:4px; padding:4px; background:#EEF0F3; border-radius:10px; }
    #pp .pp-tabs button { border:0; background:transparent; padding:7px 16px; border-radius:7px; font-size:.84rem; font-weight:500; color:var(--lx-ink2); display:inline-flex; align-items:center; gap:7px; }
    #pp .pp-tabs button.on { background:#fff; color:var(--lx-ink); font-weight:600; box-shadow:0 1px 2px rgba(13,27,42,.12); }
    #pp .pp-tabs .n { font-size:.72rem; color:var(--lx-ink3); }
    #pp .pp-item { border:1px solid #B8C0CA; border-radius:10px; background:#fff; box-shadow:0 1px 2px rgba(13,27,42,.08); scroll-margin-top:90px; }
    #pp .pp-item + .pp-item { margin-top:12px; }
    #pp .pp-item.flash { box-shadow:0 0 0 3px rgba(201,162,39,.35); }
    #pp .pp-item-h { display:flex; align-items:center; gap:12px; padding:12px 14px; border-bottom:1px solid var(--lx-line); flex-wrap:wrap; }
    #pp .pp-item-h .ic { width:34px; height:34px; border-radius:8px; background:var(--lx-gold50); color:var(--lx-gold700); display:flex; align-items:center; justify-content:center; flex:none; }
    #pp .pp-grid { display:grid; grid-template-columns:repeat(3, minmax(0,1fr)); gap:14px 18px; padding:14px; }
    @media (max-width:900px) { #pp .pp-grid { grid-template-columns:1fr 1fr; } }
    @media (max-width:600px) { #pp .pp-grid { grid-template-columns:1fr; } }
    #pp .pp-grid .wide { grid-column:1 / -1; }
    #pp .pp-k { font-size:.72rem; color:var(--lx-ink3); text-transform:uppercase; letter-spacing:.04em; margin-bottom:4px; font-weight:600; }
    #pp .pp-v { font-size:.86rem; color:var(--lx-ink); }
    #pp .pp-who { display:flex; flex-direction:column; gap:6px; }
    #pp .pp-who > div { display:flex; flex-direction:column; line-height:1.25; }
    #pp .pp-who small { color:var(--lx-ink3); font-size:.75rem; }
    #pp .pp-file { display:inline-flex; align-items:center; gap:7px; padding:5px 10px; border:1px solid var(--lx-line2); border-radius:8px; font-size:.78rem; background:#FAFAFB; color:var(--lx-ink2); margin:0 6px 6px 0; text-decoration:none; }
    #pp a.pp-file:hover { border-color:var(--lx-gold); color:var(--lx-ink); }
    #pp .pp-file i { color:var(--lx-gold700); }
    #pp .pp-file.ok { border-color:#BBE5C8; background:#F0FBF4; color:#15803D; }
    #pp .pp-file.ok i { color:#15803D; }
    #pp .pp-seg { display:inline-flex; border:1px solid var(--lx-line2); border-radius:8px; overflow:hidden; background:#fff; margin:0; }
    #pp .pp-seg button { border:0; background:#fff; padding:5px 12px; font-size:.76rem; color:var(--lx-ink2); border-right:1px solid var(--lx-line2); }
    #pp .pp-seg button:last-child { border-right:0; }
    #pp .pp-seg button:hover { background:#F6F7F9; }
    #pp .pp-seg button.on[data-v="sent"] { background:#E0E7FF; color:#3730A3; font-weight:600; }
    #pp .pp-seg button.on[data-v="opened"] { background:#DCFCE7; color:#15803D; font-weight:600; }
    #pp .pp-seg button.on[data-v="awaiting"] { background:#FEF3C7; color:#92400E; font-weight:600; }
    /* The open form is the thing to spot on the page: a strong gold edge, a halo and a darker title band. */
    #pp .pp-form { border:2px solid var(--lx-gold); box-shadow:0 0 0 4px rgba(201,162,39,.22), 0 8px 22px rgba(13,27,42,.16); border-radius:12px; background:#fff; margin-bottom:16px; scroll-margin-top:90px; }
    #pp .pp-form[hidden] { display:none; }
    #pp .pp-form-h { display:flex; justify-content:space-between; align-items:center; padding:13px 18px; border-bottom:1px solid #9AA5B1; font-weight:700; font-size:.92rem; background:#DDE3EA; color:var(--lx-ink); border-radius:10px 10px 0 0; }
    #pp .pp-form .form-control, #pp .pp-form .form-select { border-color:#9AA5B1; }
    #pp .pp-form-b { padding:18px; }
    #pp .pp-recip { display:grid; grid-template-columns:1.2fr 1fr 1.4fr 34px; gap:8px; margin-bottom:8px; align-items:center; }
    #pp .pp-recip.nomail { grid-template-columns:1.2fr 1fr; }
    @media (max-width:700px) { #pp .pp-recip, #pp .pp-recip.nomail { grid-template-columns:1fr 1fr; } }
    #pp .pp-drop { display:block; border:1.5px dashed #B8C0CA; border-radius:10px; padding:16px; text-align:center; color:var(--lx-ink2); background:#FAFBFC; cursor:pointer; font-size:.84rem; margin:0; }
    #pp .pp-drop:hover, #pp .pp-drop.over { border-color:var(--lx-gold); background:var(--lx-gold50); }
    #pp .pp-drop.req { border-color:#E7A5A5; background:#FEF6F6; }
    #pp .pp-drop.has { border-style:solid; border-color:#BBE5C8; background:#F0FBF4; color:#15803D; }
    #pp .pp-drop input[type=file] { position:absolute; opacity:0; width:1px; height:1px; pointer-events:none; }
    #pp .pp-chips { display:flex; flex-wrap:wrap; gap:6px; }
    #pp .pp-chips > span { position:relative; }
    #pp .pp-old { display:flex; align-items:center; gap:8px; font-size:.82rem; margin-bottom:4px; }
    #pp .pp-empty { text-align:center; padding:26px 12px; color:var(--lx-ink3); font-size:.86rem; }
    #pp .pp-empty i { display:block; font-size:1.6rem; color:#B8C0CA; margin-bottom:6px; }
</style>

<div class="ld-stack" id="pp">

    @if($ppErr->any())
        <div class="ld-attn" role="alert">
            <div class="ic"><i class="bi bi-exclamation-circle"></i></div>
            <div class="t"><div class="h">The proposal was not saved</div><ul class="mb-0 ps-3">@foreach($ppErr->all() as $m)<li>{{ $m }}</li>@endforeach</ul></div>
        </div>
    @endif

    {{-- Where the lead is in stage 2 --}}
    <div class="ld-card">
        <div class="ld-card-h"><h3><i class="bi bi-send-check"></i>Service proposal submitted</h3>
            <span class="ld-sm">@if($moveTo)The lead moves to <b>{{ $moveTo->name }}</b> when the first one is recorded @else Recorded here once the proposal has gone to the client @endif</span></div>
        <div class="ld-card-b">
            <div class="pp-flow">
                <div class="pp-step {{ $byEmail->isNotEmpty() ? 'done' : '' }}"><span class="dot"><i class="bi {{ $byEmail->isNotEmpty() ? 'bi-check-lg' : 'bi-envelope-paper' }}"></i></span>
                    <div><div class="t">By email</div>
                        <div class="s">@if($emailLast){{ $byEmail->count() }} sent · last {{ $emailLast->occurred_at->format('D d M') }} · <b>{{ $emailLast->statusLabel() }}</b>@else Not sent yet @endif</div></div></div>
                <div class="pp-step {{ $byHand->isNotEmpty() ? 'done' : '' }}"><span class="dot"><i class="bi {{ $byHand->isNotEmpty() ? 'bi-check-lg' : 'bi-box-seam' }}"></i></span>
                    <div><div class="t">Physical delivery</div>
                        <div class="s">@if($handLast){{ $byHand->count() }} delivered · {{ $handLast->occurred_at->format('D d M') }} · receipt on file @else Not delivered yet @endif</div></div></div>
            </div>
        </div>
    </div>

    {{-- The two dedicated tabs --}}
    <div class="ld-card">
        <div class="ld-card-h">
            <div class="pp-tabs" role="tablist">
                <button type="button" class="on" data-pp-tab="email" role="tab"><i class="bi bi-envelope-paper"></i>By email <span class="n">{{ $byEmail->count() ?: '' }}</span></button>
                <button type="button" data-pp-tab="physical" role="tab"><i class="bi bi-box-seam"></i>Physical delivery <span class="n">{{ $byHand->count() ?: '' }}</span></button>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                {{-- Send: opens the lead's email window with the proforma PDF attached; the email then records itself here. --}}
                @if($canSendMail && $sendDoc)<button type="button" class="lx-btn gold sm" id="ppSendBtn" data-email-doc="{{ $sendDoc }}" data-email-back="proposal"><i class="bi bi-send"></i><span>Send proposal by email</span></button>
                @elseif($canSendMail)<button type="button" class="lx-btn sm" id="ppSendBtn" disabled title="{{ $lead->proformas->isNotEmpty() ? 'Sending a proforma needs the “Open / print proformas” permission' : 'Generate a proforma on the Quote tab first: it is the proposal that goes out' }}"><i class="bi bi-send"></i><span>Send proposal by email</span></button>
                @endif
                @if($canRecord)<button type="button" class="lx-btn sm" id="ppNewBtn"><i class="bi bi-plus-lg"></i><span>Record email proposal</span></button>@endif
            </div>
        </div>
        <div class="ld-card-b">

            {{-- ============ BY EMAIL ============ --}}
            <div id="ppEmail" data-pp-pane="email">
                @if($canRecord)
                <form class="pp-form" id="ppFormEmail" method="POST" action="{{ route('admin.leads.proposals.store', $lead) }}" enctype="multipart/form-data" hidden>
                    @csrf
                    <input type="hidden" name="channel" value="email">
                    <input type="hidden" name="_method" value="PUT" disabled>
                    <div class="pp-form-h"><span data-pp-title><i class="bi bi-envelope-paper me-1"></i> Record an email proposal</span><button type="button" class="lx-btn ghost icon sm" data-pp-close aria-label="Close"><i class="bi bi-x-lg"></i></button></div>
                    <div class="pp-form-b">
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label" for="ppEProforma">Proposal (proforma of this lead)</label>
                                <select class="form-select" name="proforma_id" id="ppEProforma">
                                    @foreach($lead->proformas as $pf)<option value="{{ $pf->id }}">{{ $pf->number }} · version {{ $pf->requirement_version }} · {{ $currency }} {{ number_format((float) $pf->total, 2) }}@if($pf->valid_until) · valid till {{ $pf->valid_until->format('d M') }}@endif</option>@endforeach
                                    <option value="">No proforma: attach files only</option>
                                </select></div>
                            <div class="col-md-3"><label class="form-label" for="ppERate">Rate type offered</label>
                                <select class="form-select" name="rate_type_id" id="ppERate"><option value="">Not specified</option>@foreach($rateTypes as $r)<option value="{{ $r->id }}">{{ $r->label() }}</option>@endforeach</select></div>
                            <div class="col-md-3"><label class="form-label" for="ppEDate">Sent date <span class="text-danger">*</span></label><input type="date" class="form-control" name="occurred_at" id="ppEDate" max="{{ now()->toDateString() }}" required></div>

                            <div class="col-12"><label class="form-label">Recipients <span class="text-danger">*</span></label>
                                <div id="ppRecips"></div>
                                @if($seeContacts)<div class="d-flex gap-2 flex-wrap"><button type="button" class="lx-btn sm" id="ppAddRecip"><i class="bi bi-plus-lg"></i>Add a recipient</button><span class="ld-sm align-self-center">Starts with the lead's contact.</span></div>
                                @else<div class="ld-sm">Your account does not show email addresses, so the proposal is recorded as sent to the lead's own address.</div>@endif
                            </div>

                            <div class="col-12"><label class="form-label">Room categories offered</label>
                                <div class="pp-chips" id="ppERooms">
                                    @foreach($roomTypes as $i => $c)
                                    <span><input type="checkbox" class="lx-chip-radio" name="rooms[]" id="ppr_{{ $i }}" value="{{ $c }}"><label class="lx-chip" for="ppr_{{ $i }}">{{ $c }}</label></span>
                                    @endforeach
                                </div><div class="ld-sm mt-1">Ticked from the rooms on the chosen proforma; change them to match what was offered.</div></div>
                            <div class="col-12"><label class="form-label">Included services</label>
                                <div class="pp-chips" id="ppEServ">
                                    @foreach(LeadProposal::SERVICES as $i => $c)
                                    <span><input type="checkbox" class="lx-chip-radio" name="services[]" id="pps_{{ $i }}" value="{{ $c }}"><label class="lx-chip" for="pps_{{ $i }}">{{ $c }}</label></span>
                                    @endforeach
                                </div>
                                <div class="d-flex gap-2 mt-2" style="max-width:380px;"><input type="text" class="form-control form-control-sm" id="ppEServNew" maxlength="80" placeholder="Another service, e.g. Evening shuttle"><button type="button" class="lx-btn sm" id="ppEServAdd">Add</button></div></div>

                            <div class="col-md-4"><label class="form-label" for="ppEValid">Valid until</label><input type="date" class="form-control" name="valid_until" id="ppEValid"></div>
                            <div class="col-md-8"><label class="form-label">Read / response status</label>
                                <input type="hidden" name="status" id="ppEStatusVal" value="sent">
                                <div><div class="pp-seg" id="ppEStatus">@foreach(LeadProposal::STATUSES as $k => $s)<button type="button" data-v="{{ $k }}">{{ $s['label'] }}</button>@endforeach</div></div>
                                <div class="ld-sm mt-1">Mail is not tracked: change it yourself when the client says they opened it.</div></div>

                            <div class="col-12"><label class="form-label">Attachments</label>
                                @if($canSendPdf)
                                <div class="form-check mb-2" id="ppEPdfWrap">
                                    <input class="form-check-input" type="checkbox" name="attach_proforma_pdf" value="1" id="ppEPdf" checked>
                                    <label class="form-check-label" for="ppEPdf">Keep a copy of the chosen proforma as a PDF with this record</label>
                                    <div class="ld-sm">Made from the proforma as it stands now, so what went to the client is on file even if you sent it from another mailbox.</div>
                                </div>
                                @endif
                                <label class="pp-drop" id="ppEDrop"><input type="file" name="files[]" multiple accept=".jpg,.jpeg,.png,.webp,.heic,.heif,.pdf"><i class="bi bi-paperclip"></i> <span data-pp-drop-text>Add a rate card, brochure or anything else that went with it (PDF or photo, up to {{ \App\Services\LeadFiles::MAX_KB / 1024 }} MB each)</span></label>
                                <div id="ppEOld" class="mt-2"></div></div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
                            <div class="ld-sm"><i class="bi bi-lightbulb"></i> This form only <b>records</b> an email that has already gone. To write and send one, use <b>Send proposal by email</b>: it is recorded here by itself.</div>
                            <div class="d-flex gap-2"><button type="button" class="lx-btn" data-pp-close>Cancel</button><button type="submit" class="lx-btn gold"><i class="bi bi-check-lg"></i>Save proposal record</button></div>
                        </div>
                    </div>
                </form>
                @endif

                <div id="ppEmailList">
                    @forelse($byEmail as $p)
                        @php
                            $rcp = collect($p->recipients ?? []);
                            $edit = [
                                'id' => $p->id, 'channel' => 'email', 'proforma_id' => $p->proforma_id, 'rate_type_id' => $p->rate_type_id,
                                'occurred_at' => $p->occurred_at->format('Y-m-d'), 'valid_until' => $p->valid_until?->toDateString(),
                                'rooms' => $p->rooms ?? [], 'services' => $p->services ?? [], 'status' => $p->status,
                                'recipients' => $seeContacts ? $rcp->all() : [], 'files' => $p->attachments()->map(fn ($f) => ['id' => $f->id, 'name' => $f->name])->all(),
                            ];
                        @endphp
                        <div class="pp-item" id="proposal-{{ $p->id }}">
                            <div class="pp-item-h">
                                <span class="ic"><i class="bi bi-envelope-paper"></i></span>
                                <div class="flex-fill"><div class="fw-semibold">{{ $p->reference ?: 'Proposal by email' }} @if($loop->first && $byEmail->count() > 1)<span class="lx-pill" style="background:var(--lx-gold50);color:var(--lx-gold700);height:18px;font-size:.66rem;">Latest</span>@endif @if($p->lead_email_id)<span class="lx-pill" style="background:#F3F4F6;color:#4B5563;height:18px;font-size:.66rem;">Recorded from the email</span>@endif</div>
                                    <div class="lx-muted lx-small">Sent {{ $p->occurred_at->format('D d M Y') }}@if($p->creator) · by {{ $p->creator->name }}@endif</div></div>
                                @if($canRecord)
                                    <form method="POST" action="{{ route('admin.leads.proposals.status', [$lead, $p]) }}" class="m-0">@csrf @method('PATCH')
                                        <div class="pp-seg" aria-label="Status">@foreach(LeadProposal::STATUSES as $k => $s)<button type="submit" name="status" value="{{ $k }}" data-v="{{ $k }}" class="{{ $p->status === $k ? 'on' : '' }}">{{ $s['label'] }}</button>@endforeach</div>
                                    </form>
                                    <button type="button" class="lx-btn ghost icon sm" title="Edit" aria-label="Edit this record" data-pp-edit="{{ json_encode($edit, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) }}"><i class="bi bi-pencil"></i></button>
                                    <form method="POST" action="{{ route('admin.leads.proposals.destroy', [$lead, $p]) }}" class="m-0" data-confirm="Delete this proposal record? The files attached to it are deleted too. The email itself, if there was one, stays in the Activity tab.">@csrf @method('DELETE')
                                        <button class="lx-btn ghost icon sm" title="Delete" aria-label="Delete this record"><i class="bi bi-trash"></i></button></form>
                                @else
                                    <span class="lx-pill" style="background:{{ LeadProposal::STATUSES[$p->status]['bg'] ?? '#F3F4F6' }};color:{{ LeadProposal::STATUSES[$p->status]['fg'] ?? '#4B5563' }};">{{ $p->statusLabel() }}</span>
                                @endif
                            </div>
                            <div class="pp-grid">
                                <div><div class="pp-k">Sent to</div><div class="pp-who">@foreach($rcp as $r)<div><span class="pp-v fw-semibold">{{ $r['name'] ?: '—' }}</span><small>{{ $r['title'] ?? '' }}@if(!empty($r['title']) && !empty($r['email'])) · @endif{{ Contact::email($r['email'] ?? '') }}</small></div>@endforeach</div></div>
                                <div><div class="pp-k">Rate type</div>@if($p->rate_type_name)<span class="lx-pill" style="background:#E0E7FF;color:#3730A3;">{{ $p->rate_type_name }}</span>@else<span class="lx-muted">Not specified</span>@endif
                                    <div class="pp-k mt-3">Valid until</div><div class="pp-v">{{ $p->valid_until?->format('D d M Y') ?? '—' }}</div></div>
                                <div><div class="pp-k">Rooms offered</div><div class="pp-v">{{ collect($p->rooms)->join(', ') ?: '—' }}</div>
                                    <div class="pp-k mt-3">Included services</div><div class="pp-v">{{ collect($p->services)->join(', ') ?: '—' }}</div></div>
                                @if($p->attachments()->isNotEmpty() || $p->email?->attachment_name)
                                <div class="wide"><div class="pp-k">Attachments</div>
                                    @if($p->email?->attachment_name)<a class="pp-file" href="{{ route('admin.leads.emails.show', [$lead, $p->lead_email_id]) }}" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf"></i>{{ $p->email->attachment_name }}</a>@endif
                                    @foreach($p->attachments() as $f)
                                        @if($canFile)<a class="pp-file" href="{{ route('admin.leads.proposals.file', [$lead, $f]) }}" target="_blank" rel="noopener"><i class="bi {{ $f->isPdf() ? 'bi-file-earmark-pdf' : 'bi-file-earmark-image' }}"></i>{{ $f->name }} <span class="lx-muted">{{ $f->sizeLabel() }}</span></a>
                                        @else<span class="pp-file"><i class="bi {{ $f->isPdf() ? 'bi-file-earmark-pdf' : 'bi-file-earmark-image' }}"></i>{{ $f->name }}</span>@endif
                                    @endforeach</div>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="pp-empty"><i class="bi bi-envelope-paper"></i>No proposal has been recorded as sent by email.@if($canRecord) Use <b>Send proposal by email</b> to write and send it from here (it records itself), or <b>Record email proposal</b> for one that was sent from elsewhere.@endif</div>
                    @endforelse
                </div>
            </div>

            {{-- ============ PHYSICAL DELIVERY ============ --}}
            <div id="ppPhys" data-pp-pane="physical" hidden>
                @if($canRecord)
                <form class="pp-form" id="ppFormPhys" method="POST" action="{{ route('admin.leads.proposals.store', $lead) }}" enctype="multipart/form-data" hidden>
                    @csrf
                    <input type="hidden" name="channel" value="physical">
                    <input type="hidden" name="_method" value="PUT" disabled>
                    <div class="pp-form-h"><span data-pp-title><i class="bi bi-box-seam me-1"></i> Record a physical delivery</span><button type="button" class="lx-btn ghost icon sm" data-pp-close aria-label="Close"><i class="bi bi-x-lg"></i></button></div>
                    <div class="pp-form-b">
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label" for="ppPProforma">Proposal delivered</label>
                                <select class="form-select" name="proforma_id" id="ppPProforma">
                                    @foreach($lead->proformas as $pf)<option value="{{ $pf->id }}">{{ $pf->number }} · version {{ $pf->requirement_version }} · {{ $currency }} {{ number_format((float) $pf->total, 2) }}@if($pf->valid_until) · valid till {{ $pf->valid_until->format('d M') }}@endif</option>@endforeach
                                    <option value="">No proforma</option>
                                </select></div>
                            <div class="col-md-3"><label class="form-label" for="ppPRate">Rate type offered</label>
                                <select class="form-select" name="rate_type_id" id="ppPRate"><option value="">Not specified</option>@foreach($rateTypes as $r)<option value="{{ $r->id }}">{{ $r->label() }}</option>@endforeach</select></div>
                            <div class="col-md-3"><label class="form-label" for="ppPDate">Drop-off date &amp; time <span class="text-danger">*</span></label><input type="datetime-local" class="form-control" name="occurred_at" id="ppPDate" max="{{ now()->format('Y-m-d\TH:i') }}" required></div>

                            <div class="col-md-4"><label class="form-label" for="ppPBy">Delivered by <span class="text-danger">*</span></label>
                                <input class="form-control" name="delivered_by" id="ppPBy" maxlength="150" list="ppStaff" placeholder="Driver, courier or staff member" required>
                                <datalist id="ppStaff">@foreach($staffNames as $n)<option value="{{ $n }}">@endforeach</datalist></div>
                            <div class="col-md-4"><label class="form-label" for="ppPName">Received by (full name) <span class="text-danger">*</span></label><input class="form-control" name="receiver_name" id="ppPName" maxlength="150" placeholder="e.g. Mr Tshibangu" required></div>
                            <div class="col-md-4"><label class="form-label" for="ppPTitle">Receiver's job title <span class="text-danger">*</span></label><input class="form-control" name="receiver_title" id="ppPTitle" maxlength="150" placeholder="e.g. Head of Procurement" required></div>

                            <div class="col-12"><label class="form-label">Proof of receipt <span class="text-danger">* required</span></label>
                                <label class="pp-drop req" id="ppPDrop"><input type="file" name="proof" accept=".jpg,.jpeg,.png,.webp,.heic,.heif,.pdf"><i class="bi bi-cloud-arrow-up"></i> <span data-pp-drop-text>Upload the signed and stamped acknowledgement of receipt (scan, photo or PDF)</span></label>
                                <div id="ppPOld" class="mt-2"></div>
                                <div class="ld-sm mt-1" id="ppPNeed" style="color:#B91C1C;"><i class="bi bi-exclamation-circle"></i> The delivery cannot be saved without it.</div></div>

                            <div class="col-12"><label class="form-label" for="ppPSum">Offer submitted: rates, options and commercial terms</label>
                                <textarea class="form-control" rows="3" name="summary" id="ppPSum" maxlength="5000"></textarea>
                                <div class="ld-sm mt-1">Filled in from the chosen proforma; edit it to match the folder you handed over.</div></div>
                        </div>
                        <div class="d-flex justify-content-end gap-2 mt-3"><button type="button" class="lx-btn" data-pp-close>Cancel</button><button type="submit" class="lx-btn gold" id="ppSavePhys" disabled><i class="bi bi-check-lg"></i>Save delivery</button></div>
                    </div>
                </form>
                @endif

                <div id="ppPhysList">
                    @forelse($byHand as $p)
                        @php
                            $proof = $p->proof();
                            $edit = [
                                'id' => $p->id, 'channel' => 'physical', 'proforma_id' => $p->proforma_id, 'rate_type_id' => $p->rate_type_id,
                                'occurred_at' => $p->occurred_at->format('Y-m-d\TH:i'), 'delivered_by' => $p->delivered_by, 'receiver_name' => $p->receiver_name,
                                'receiver_title' => $p->receiver_title, 'summary' => $p->summary, 'proof' => $proof ? ['id' => $proof->id, 'name' => $proof->name] : null,
                            ];
                        @endphp
                        <div class="pp-item" id="proposal-{{ $p->id }}">
                            <div class="pp-item-h">
                                <span class="ic"><i class="bi bi-box-seam"></i></span>
                                <div class="flex-fill"><div class="fw-semibold">{{ $p->reference ?: 'Proposal' }} · delivered by hand @if($loop->first && $byHand->count() > 1)<span class="lx-pill" style="background:var(--lx-gold50);color:var(--lx-gold700);height:18px;font-size:.66rem;">Latest</span>@endif</div>
                                    <div class="lx-muted lx-small">{{ $p->occurred_at->format('D d M Y, H:i') }} · delivered by {{ $p->delivered_by }}@if($p->creator) · recorded by {{ $p->creator->name }}@endif</div></div>
                                <span class="lx-pill" style="background:#DCFCE7;color:#15803D;"><i class="bi bi-patch-check-fill"></i>Receipt on file</span>
                                @if($canRecord)
                                    <button type="button" class="lx-btn ghost icon sm" title="Edit" aria-label="Edit this record" data-pp-edit="{{ json_encode($edit, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) }}"><i class="bi bi-pencil"></i></button>
                                    <form method="POST" action="{{ route('admin.leads.proposals.destroy', [$lead, $p]) }}" class="m-0" data-confirm="Delete this delivery record? The proof of receipt is deleted too.">@csrf @method('DELETE')
                                        <button class="lx-btn ghost icon sm" title="Delete" aria-label="Delete this record"><i class="bi bi-trash"></i></button></form>
                                @endif
                            </div>
                            <div class="pp-grid">
                                <div><div class="pp-k">Received by</div><div class="pp-v fw-semibold">{{ $p->receiver_name }}</div><div class="ld-sm">{{ $p->receiver_title }}</div></div>
                                <div><div class="pp-k">Proof of receipt</div>
                                    @if($proof)@if($canFile)<a class="pp-file ok" href="{{ route('admin.leads.proposals.file', [$lead, $proof]) }}" target="_blank" rel="noopener"><i class="bi bi-file-earmark-check"></i>{{ $proof->name }}</a>@else<span class="pp-file ok"><i class="bi bi-file-earmark-check"></i>{{ $proof->name }}</span>@endif @endif</div>
                                <div><div class="pp-k">Rate type</div>@if($p->rate_type_name)<span class="lx-pill" style="background:#E0E7FF;color:#3730A3;">{{ $p->rate_type_name }}</span>@else<span class="lx-muted">Not specified</span>@endif</div>
                                @if($p->summary)<div class="wide"><div class="pp-k">Offer submitted</div><div class="pp-v" style="white-space:pre-line;">{{ $p->summary }}</div></div>@endif
                            </div>
                        </div>
                    @empty
                        <div class="pp-empty"><i class="bi bi-box-seam"></i>No folder has been recorded as delivered by hand.@if($canRecord) Use <b>Record physical delivery</b> and upload the signed receipt.@endif</div>
                    @endforelse
                </div>
            </div>

        </div>
    </div>

    @if(!$canRecord)
        <div class="ld-sm"><i class="bi bi-lock"></i> Recording proposals needs the "Record service proposals" permission.</div>
    @endif
</div>

<script type="application/json" id="ppData">{!! json_encode($ppData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
<script>
(function () {
    var root = document.getElementById('pp');
    if (!root) return;
    var D = JSON.parse(document.getElementById('ppData').textContent);
    var $ = function (s, c) { return (c || root).querySelector(s); };
    var $$ = function (s, c) { return Array.prototype.slice.call((c || root).querySelectorAll(s)); };
    var forms = { email: $('#ppFormEmail'), physical: $('#ppFormPhys') };
    var panes = { email: $('#ppEmail'), physical: $('#ppPhys') };
    var newBtn = $('#ppNewBtn'), sendBtn = $('#ppSendBtn');
    var tab = 'email';

    function showTab(t) {
        tab = t;
        $$('[data-pp-tab]').forEach(function (b) { b.classList.toggle('on', b.dataset.ppTab === t); });
        Object.keys(panes).forEach(function (k) { panes[k].hidden = k !== t; });
        if (newBtn) {
            newBtn.querySelector('span').textContent = t === 'email' ? 'Record email proposal' : 'Record physical delivery';
            // Beside "Send proposal by email" the record button is the quieter one; alone, on the delivery tab, it leads.
            newBtn.classList.toggle('gold', t !== 'email' || !sendBtn);
        }
        if (sendBtn) sendBtn.hidden = t !== 'email';
    }
    $$('[data-pp-tab]').forEach(function (b) { b.addEventListener('click', function () { showTab(b.dataset.ppTab); }); });

    // ── Recipients (email) ──
    var recips = $('#ppRecips');
    function addRecipient(v) {
        if (!recips) return;
        v = v || {};
        var i = recips.children.length, row = document.createElement('div');
        row.className = 'pp-recip' + (D.seeContacts ? '' : ' nomail');
        function field(name, ph, val, type) {
            var el = document.createElement('input');
            el.className = 'form-control'; el.type = type || 'text'; el.maxLength = 255; el.placeholder = ph; el.value = val || '';
            el.name = 'recipients[' + i + '][' + name + ']'; el.setAttribute('aria-label', ph);
            return el;
        }
        row.appendChild(field('name', 'Full name', v.name));
        row.appendChild(field('title', 'Job title', v.title));
        if (D.seeContacts) {
            row.appendChild(field('email', 'Email', v.email, 'email'));
            var rm = document.createElement('button');
            rm.type = 'button'; rm.className = 'lx-btn ghost icon sm'; rm.setAttribute('aria-label', 'Remove recipient'); rm.innerHTML = '<i class="bi bi-x-lg"></i>';
            rm.addEventListener('click', function () { row.remove(); renumber(); });
            row.appendChild(rm);
        }
        recips.appendChild(row);
    }
    function renumber() {
        $$('.pp-recip', recips).forEach(function (row, i) {
            $$('input', row).forEach(function (inp) { inp.name = inp.name.replace(/recipients\[\d+\]/, 'recipients[' + i + ']'); });
        });
    }
    var addR = $('#ppAddRecip');
    if (addR) addR.addEventListener('click', function () { addRecipient({}); });

    // ── Chips (rooms, services) ──
    function setChips(box, name, values) {
        if (!box) return;
        values = values || [];
        $$('input[type=checkbox]', box).forEach(function (c) { c.checked = values.indexOf(c.value) !== -1; });
        values.forEach(function (v) {
            if (!$$('input[type=checkbox]', box).some(function (c) { return c.value === v; })) addChip(box, name, v, true);
        });
    }
    var chipSeq = 0;
    function addChip(box, name, value, on) {
        var id = 'ppx' + (++chipSeq), s = document.createElement('span'), c = document.createElement('input'), l = document.createElement('label');
        s.dataset.extra = '1';
        c.type = 'checkbox'; c.className = 'lx-chip-radio'; c.name = name; c.id = id; c.value = value; c.checked = !!on;
        l.className = 'lx-chip'; l.htmlFor = id; l.textContent = value;
        s.appendChild(c); s.appendChild(l); box.appendChild(s);
    }
    var servNew = $('#ppEServNew');
    function addService() {
        var v = servNew.value.trim();
        if (!v) return;
        var box = $('#ppEServ'), have = $$('input[type=checkbox]', box).filter(function (c) { return c.value.toLowerCase() === v.toLowerCase(); })[0];
        if (have) have.checked = true; else addChip(box, 'services[]', v, true);
        servNew.value = '';
    }
    if (servNew) {
        $('#ppEServAdd').addEventListener('click', addService);
        servNew.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); addService(); } });
    }

    // ── Status segmented control (the form's own) ──
    function setStatus(v) {
        var val = $('#ppEStatusVal');
        if (!val) return;
        val.value = v || 'sent';
        $$('#ppEStatus button').forEach(function (b) { b.classList.toggle('on', b.dataset.v === val.value); });
    }
    $$('#ppEStatus button').forEach(function (b) { b.addEventListener('click', function () { setStatus(b.dataset.v); }); });

    // ── File boxes ──
    function dropText(drop) { return drop.querySelector('[data-pp-drop-text]'); }
    function bindDrop(drop, onChange) {
        var inp = drop.querySelector('input[type=file]'), txt = dropText(drop), orig = txt.textContent;
        drop.dataset.orig = orig;
        function refresh() {
            var names = Array.prototype.map.call(inp.files, function (f) { return f.name; });
            drop.classList.toggle('has', names.length > 0);
            txt.textContent = names.length ? names.join(', ') : orig;
            if (onChange) onChange(names.length);
        }
        inp.addEventListener('change', refresh);
        ['dragenter', 'dragover'].forEach(function (ev) { drop.addEventListener(ev, function (e) { e.preventDefault(); drop.classList.add('over'); }); });
        ['dragleave', 'drop'].forEach(function (ev) { drop.addEventListener(ev, function () { drop.classList.remove('over'); }); });
        drop.addEventListener('drop', function (e) { e.preventDefault(); if (e.dataTransfer && e.dataTransfer.files.length) { inp.files = e.dataTransfer.files; refresh(); } });
        drop.refresh = refresh;
    }
    var eDrop = $('#ppEDrop'), pDrop = $('#ppPDrop'), pSave = $('#ppSavePhys'), pNeed = $('#ppPNeed');
    // The delivery cannot be saved without its proof of receipt (a new file, or the one already on file).
    function gateProof() {
        if (!pDrop) return;
        var ok = pDrop.querySelector('input').files.length > 0 || !!forms.physical.dataset.hasProof;
        pSave.disabled = !ok;
        pNeed.hidden = ok;
        pDrop.classList.toggle('req', !ok);
    }
    if (eDrop) bindDrop(eDrop);
    if (pDrop) bindDrop(pDrop, gateProof);

    // ── Fill the form for a new record, an edit, or what was typed before an error ──
    function pf(id) { return D.pf[id] || null; }
    function applyProforma(ch, id, force) {
        var p = pf(id), f = forms[ch];
        if (!p) return;
        if (ch === 'email') {
            setChips($('#ppERooms'), 'rooms[]', p.rooms);
            setChips($('#ppEServ'), 'services[]', p.services);
            $('#ppEValid').value = p.valid_until || '';
        } else {
            $('#ppPSum').value = p.summary || '';
        }
        var rate = p.rate_type_id || D.defaults.rate || '';
        f.elements.rate_type_id.value = rate;
    }
    // "Keep a copy of the proforma as a PDF" only makes sense while a proforma is chosen.
    function syncPdf() {
        var w = $('#ppEPdfWrap'), f = forms.email;
        if (w && f) w.hidden = !f.elements.proforma_id.value;
    }
    function reset(ch) {
        var f = forms[ch];
        f.reset();
        f.action = D.storeUrl;
        f.elements._method.disabled = true;
        var old = f.querySelector('input[name=_edit]'); if (old) old.remove();
        delete f.dataset.hasProof;
        $$('input[type=file]', f).forEach(function (i) { i.value = ''; });
        if (ch === 'email') {
            recips.innerHTML = '';
            $$('#ppEServ span, #ppERooms span').forEach(function (s) { if (s.dataset.extra) s.remove(); });
            $('#ppEOld').innerHTML = '';
            eDrop.refresh();
        } else {
            $('#ppPOld').innerHTML = '';
            pDrop.refresh();
        }
    }
    function markEdit(ch, id) {
        var f = forms[ch];
        f.action = D.updateUrl.replace('__ID__', id);
        f.elements._method.disabled = false;
        var h = document.createElement('input'); h.type = 'hidden'; h.name = '_edit'; h.value = id; f.appendChild(h);
    }
    function oldFiles(box, files, kind) {
        box.innerHTML = '';
        (files || []).forEach(function (fl) {
            var d = document.createElement('label');
            d.className = 'pp-old';
            d.innerHTML = '<i class="bi bi-paperclip"></i><span></span><span class="ms-auto lx-muted lx-small"></span>';
            d.children[1].textContent = fl.name;
            if (kind === 'attachment') {
                var c = document.createElement('input'); c.type = 'checkbox'; c.name = 'remove_files[]'; c.value = fl.id; c.className = 'form-check-input m-0';
                d.insertBefore(c, d.firstChild);
                d.children[3].textContent = 'tick to remove';
            } else d.children[2].textContent = 'on file: choose a new file only to replace it';
            box.appendChild(d);
        });
    }
    function fill(ch, v, isEdit) {
        var f = forms[ch];
        reset(ch);
        f.elements.proforma_id.value = v.proforma_id == null ? '' : String(v.proforma_id);
        if (f.elements.proforma_id.value !== (v.proforma_id == null ? '' : String(v.proforma_id))) f.elements.proforma_id.value = '';
        f.elements.rate_type_id.value = v.rate_type_id == null ? '' : String(v.rate_type_id);
        f.elements.occurred_at.value = v.occurred_at || '';
        if (ch === 'email') {
            var rs = (v.recipients && v.recipients.length) ? v.recipients : [D.defaults.recipient];
            // A user who cannot see addresses never gets them back: the server keeps what the record has.
            rs.forEach(function (r) { addRecipient(r); });
            setChips($('#ppERooms'), 'rooms[]', v.rooms || []);
            setChips($('#ppEServ'), 'services[]', v.services || []);
            $('#ppEValid').value = v.valid_until || '';
            setStatus(v.status || 'sent');
            var pdfBox = $('#ppEPdf'); if (pdfBox) pdfBox.checked = !!v.attach_pdf;
            syncPdf();
            if (isEdit) oldFiles($('#ppEOld'), v.files, 'attachment');
        } else {
            f.elements.delivered_by.value = v.delivered_by || '';
            f.elements.receiver_name.value = v.receiver_name || '';
            f.elements.receiver_title.value = v.receiver_title || '';
            $('#ppPSum').value = v.summary || '';
            if (isEdit && v.proof) { f.dataset.hasProof = '1'; oldFiles($('#ppPOld'), [v.proof], 'proof'); }
            gateProof();
        }
    }
    function open(ch, v, isEdit) {
        showTab(ch);
        var other = ch === 'email' ? 'physical' : 'email';
        if (forms[other]) forms[other].hidden = true;
        fill(ch, v, isEdit);
        if (isEdit && v.id) markEdit(ch, v.id);
        var f = forms[ch], t = f.querySelector('[data-pp-title]');
        t.lastChild.textContent = ' ' + (isEdit ? (ch === 'email' ? 'Edit this email proposal' : 'Edit this delivery') : (ch === 'email' ? 'Record an email proposal' : 'Record a physical delivery'));
        f.hidden = false;
        var first = f.querySelector('input:not([type=hidden]):not([type=file]), select, textarea');
        window.scrollTo({ top: f.getBoundingClientRect().top + window.scrollY - 90, behavior: 'smooth' });
        setTimeout(function () { if (first && !isEdit) try { first.focus({ preventScroll: true }); } catch (e) {} }, 300);
    }
    function blank(ch) {
        var p = D.defaults.proforma, base = { proforma_id: p, rate_type_id: '' };
        if (ch === 'email') {
            base.occurred_at = D.defaults.today; base.recipients = []; base.status = 'sent'; base.attach_pdf = true;
            var o = pf(p);
            if (o) { base.rooms = o.rooms; base.services = o.services; base.valid_until = o.valid_until; }
        } else {
            base.occurred_at = D.defaults.now; base.delivered_by = D.defaults.by;
            var q = pf(p); if (q) base.summary = q.summary;
        }
        var pp = pf(p);
        base.rate_type_id = (pp && pp.rate_type_id) || D.defaults.rate || '';
        return base;
    }

    if (newBtn) newBtn.addEventListener('click', function () { open(tab, blank(tab), false); });
    $$('[data-pp-close]').forEach(function (b) { b.addEventListener('click', function () { b.closest('form').hidden = true; }); });
    $$('[data-pp-edit]').forEach(function (b) {
        b.addEventListener('click', function () { var v = JSON.parse(b.dataset.ppEdit); open(v.channel, v, true); });
    });
    ['email', 'physical'].forEach(function (ch) {
        var f = forms[ch];
        if (!f) return;
        f.elements.proforma_id.addEventListener('change', function () { applyProforma(ch, f.elements.proforma_id.value, true); if (ch === 'email') syncPdf(); });
        // Enter in a text box must not submit the form by accident.
        f.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'submit') e.preventDefault(); });
    });

    // A save that failed comes back here with what was typed.
    if (D.serverOpen && forms[D.serverOpen]) {
        var o = D.old || {}, isEdit = !!o._edit;
        var v = {
            id: o._edit, proforma_id: o.proforma_id, rate_type_id: o.rate_type_id, occurred_at: o.occurred_at, valid_until: o.valid_until,
            rooms: o.rooms, services: o.services, recipients: o.recipients, status: o.status, delivered_by: o.delivered_by,
            receiver_name: o.receiver_name, receiver_title: o.receiver_title, summary: o.summary,
            files: D.editFiles, proof: D.editProof, attach_pdf: !!o.attach_proforma_pdf,
        };
        open(D.serverOpen, v, isEdit);
    }
})();
</script>
