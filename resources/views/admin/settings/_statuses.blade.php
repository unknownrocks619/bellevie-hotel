{{-- Settings → Statuses: the lead pipeline stages (AJAX) and the Daily Sheet's room / payment statuses (their own forms).
     Rendered OUTSIDE the settings <form> (forms can't be nested), as the #statuses pane of the same tab list.
     Each card shows to whoever has its View and its controls to whoever has Create / Edit / Delete on it (rows "Lead status",
     "Daily Sheet · Rooms status", "Daily Sheet · Payment status" under Statuses in the staff permissions; App\Support\SettingsSections).
     Needs: $statusCards (the cards this person sees: lead / room / payment), $sections, $leadStatusCounts (status key => leads) and
     $sheetStatuses (null, or room / payment / inUse). --}}
@php
    use App\Models\LeadStatus;
    use App\Models\LeadStatusTrigger;
    $me = auth()->user();
    $book = LeadStatus::book();
    $card = fn (string $c, string $a) => \App\Support\SettingsSections::card($me, $c, $a);
    $showLead = in_array('lead', $statusCards, true);
    $canLead = $showLead && $card('lead', 'edit');          // rename, recolour, reorder, trigger
    $canAddLead = $showLead && $card('lead', 'create');
    $canDelLead = $showLead && $card('lead', 'delete');
    $showRoom = $sheetStatuses !== null && in_array('room', $statusCards, true);
    $showPay = $sheetStatuses !== null && in_array('payment', $statusCards, true);
    $canRoomEdit = $showRoom && $card('room', 'edit');
    $canPayEdit = $showPay && $card('payment', 'edit');
    $canRoomAdd = $showRoom && $card('room', 'create');
    $canPayAdd = $showPay && $card('payment', 'create');
    $canRoomDel = $showRoom && $card('room', 'delete');
    $canPayDel = $showPay && $card('payment', 'delete');
    $canSheetSave = $canRoomEdit || $canPayEdit;
    $isFirst = ($sections[0] ?? null) === 'statuses';   // the page opens on it when it is the first (or only) section they can open
    $sheetWords = [
        'checkin' => ['The guest arrives today', 'bi-box-arrow-in-right'], 'continue' => ['Staying on (the default)', 'bi-arrow-repeat'], 'checkout' => ['Leaves or left today', 'bi-box-arrow-right'], 'latecheckout' => ['Left after the check-out time (still a check-out)', 'bi-alarm'],
        'overdue' => ['Should have left already', 'bi-exclamation-triangle'], 'notarrived' => ['Booked, but has not arrived', 'bi-person-x'],
        'empty' => ['Room with no guest', 'bi-door-open'], 'block' => ['Room out of use', 'bi-slash-circle'],
        'due' => ['Money is still owed', 'bi-hourglass-split'], 'paid' => ['Nothing owed', 'bi-check2-circle'],
        'refund' => ['Money paid back to the guest', 'bi-arrow-return-left'],
    ];
    $payTriggers = \App\Models\Sheet\Status::TRIGGERS;
    $steps = LeadStatusTrigger::TYPES['progress']['events'];
@endphp

<section class="tab-pane st-pane{{ $isFirst ? ' active' : '' }}" id="statuses" role="tabpanel" aria-labelledby="statuses-tab">
    <div class="st-ph"><h2>Statuses</h2><p>The names and colours of the stages used on the hotel's screens, all in one place.</p></div>

    @if($showLead)
    {{-- ───────── Lead status ───────── --}}
    <div class="st-card" id="leadStatuses" data-base="{{ url('admin/settings/lead-statuses') }}" data-order-url="{{ route('admin.settings.lead-statuses.reorder') }}" data-store-url="{{ route('admin.settings.lead-statuses.store') }}">
        <div class="st-ch"><h3>Lead status</h3><span class="sub">Saved as soon as you change it</span></div>
        <div class="st-cb">
            <p class="st-desc">The stages of a lead on Leads &amp; Enquiries (the list, the board, the filters and the Lead Report). Drag a status to change the order. Confirmed and Lost are the two outcomes: you can rename and recolour them, but they always stay last and can't be deleted.</p>

            <div class="ls-head"><span></span><span>Colour</span><span>Name</span><span>Looks like</span><span>Chance</span><span>Trigger</span><span>Leads</span><span></span></div>
            <div id="lsOpen" class="ls-list">
                @foreach($book->open() as $s)@include('admin.settings._lead-status-row', ['s' => $s, 'count' => $leadStatusCounts[$s->key] ?? 0, 'summary' => \App\Http\Controllers\Admin\LeadStatusController::triggerSummary($s), 'canEdit' => $canLead, 'canDelete' => $canDelLead])@endforeach
            </div>
            <div id="lsOutcomes" class="ls-list ls-fixed">
                @foreach($book->all()->filter->isOutcome() as $s)@include('admin.settings._lead-status-row', ['s' => $s, 'count' => $leadStatusCounts[$s->key] ?? 0, 'summary' => \App\Http\Controllers\Admin\LeadStatusController::triggerSummary($s), 'canEdit' => $canLead, 'canDelete' => $canDelLead])@endforeach
            </div>

            @if($canAddLead)
            <div class="ls-add">
                <label class="ls-col"><input type="color" id="lsNewColor" value="#0E7490" aria-label="Colour of the new status"></label>
                <input class="form-control" type="text" id="lsNewName" maxlength="40" placeholder="New status, e.g. Site visit" aria-label="Name of the new status">
                <button type="button" class="st-btn gold" id="lsAdd"><i class="bi bi-plus-lg"></i> Add status</button>
            </div>
            @endif

            <div class="st-note mt-3"><i class="bi bi-info-circle"></i><span><b>Chance</b> is the likelihood of winning, used for the weighted pipeline value. <b>Trigger</b> decides when a lead moves into a status on its own (for example when a proforma is issued): click it to set it. Leads are always moved into Confirmed or Lost by hand.</span></div>
        </div>
    </div>

    {{-- Details + trigger of one status --}}
    <div class="modal fade" id="lsModal" tabindex="-1" aria-labelledby="lsModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title" id="lsModalTitle">Status</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body st">
                    <div class="mb-3">
                        <label class="form-label" for="lsDesc">Description</label>
                        <input class="form-control" type="text" id="lsDesc" maxlength="160" placeholder="One line shown under the name in the “Change status to” menu">
                    </div>
                    <div class="mb-3" id="lsOptionalWrap">
                        <div class="form-check"><input class="form-check-input" type="checkbox" id="lsOptional"><label class="form-check-label" for="lsOptional">Optional step</label></div>
                        <div class="form-text">The progress bar on a lead shows it only once the lead has been at this status (like Negotiation).</div>
                    </div>
                    <div id="lsTrigWrap">
                        <div class="ls-trig-h"><i class="bi bi-lightning-charge"></i><div><b>Trigger: {{ \App\Models\LeadStatusTrigger::TYPES['progress']['label'] }}</b><div class="form-text mt-0">{{ \App\Models\LeadStatusTrigger::TYPES['progress']['hint'] }} A step moves leads into one status only: ticking it here takes it off the status that had it.</div></div></div>
                        <div id="lsSteps">
                            @foreach($steps as $ev => $def)
                                <div class="ls-ev" data-ev="{{ $ev }}">
                                    <label class="ls-ev-h"><input class="form-check-input" type="checkbox" data-ev-on><span><b>{{ $def['label'] }}</b><small>{{ $def['hint'] }}</small><em data-ev-now></em></span></label>
                                    @if($ev !== \App\Models\LeadStatusTrigger::ENTRY_EVENT)
                                    <div class="ls-ev-from" hidden><span class="cap">Only for leads that are at</span><div class="ls-chips" data-ev-from></div><small class="d-block mt-1" style="color:var(--ink3)">Tick none to move a lead from any open status.</small></div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div id="lsNoTrig" class="st-note" hidden><i class="bi bi-info-circle"></i><span>Leads are moved into this status by hand (the “Confirmed” and “Lost” buttons). It has no trigger.</span></div>
                </div>
                <div class="modal-footer"><button type="button" class="st-btn" data-bs-dismiss="modal">Cancel</button><button type="button" class="st-btn gold" id="lsModalSave"><i class="bi bi-check2"></i> Save</button></div>
            </div>
        </div>
    </div>

    {{-- Delete a status the leads still use --}}
    <div class="modal fade" id="lsDelModal" tabindex="-1" aria-labelledby="lsDelTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title" id="lsDelTitle">Delete status</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body st">
                    <p id="lsDelText" class="mb-3"></p>
                    <label class="form-label" for="lsDelTo">Move those leads to</label>
                    <select class="form-select" id="lsDelTo"></select>
                    <div class="form-text">Each moved lead gets a note on its timeline.</div>
                </div>
                <div class="modal-footer"><button type="button" class="st-btn" data-bs-dismiss="modal">Cancel</button><button type="button" class="st-btn danger" id="lsDelGo"><i class="bi bi-trash"></i> Delete and move the leads</button></div>
            </div>
        </div>
    </div>
    @endif

    @if($showRoom || $showPay)
    {{-- ───────── Daily Sheet statuses (moved here from Client Sheet → Statuses) ───────── --}}
    @if($errors->sheetStatuses->any())<div class="st-note warn mb-3"><i class="bi bi-exclamation-triangle"></i><span>@foreach($errors->sheetStatuses->all() as $e)<span class="d-block">{{ $e }}</span>@endforeach</span></div>@endif
    <form method="POST" action="{{ route('admin.sheet-setup.statuses.update') }}" id="sheetStForm">
        @csrf @method('PUT')
        @if($showRoom)
        <div class="st-card">
            <div class="st-ch"><h3>Daily Sheet · Rooms status</h3><div class="d-flex align-items-center gap-2"><span class="sub">The “Rooms status” column. Staff pick one from the menu on the row.</span>@if($canSheetSave)<button type="submit" class="st-btn gold sm"><i class="bi bi-check2"></i> Save sheet statuses</button>@endif</div></div>
            <div class="st-cb p0">
                <div class="ss-head"><span>Colour</span><span>Name</span><span>What it means</span><span class="c">Default</span><span class="c">On</span><span>Preview</span><span></span></div>
                @foreach($sheetStatuses['room'] as $s)
                    @php $isDefaultable = !in_array($s->key, ['empty', 'block', 'latecheckout'], true); @endphp
                    <div class="ss-row">
                        <label class="ls-col"><input type="color" name="statuses[{{ $s->id }}][color]" value="{{ $s->color }}" data-ss-color @disabled(!$canRoomEdit) aria-label="Colour of {{ $s->name }}"></label>
                        <input class="form-control" name="statuses[{{ $s->id }}][name]" value="{{ old("statuses.{$s->id}.name", $s->name) }}" maxlength="30" required data-ss-name @disabled(!$canRoomEdit) aria-label="Name">
                        <span class="ss-mean">@if($s->isSystem())<i class="bi {{ $sheetWords[$s->key][1] ?? 'bi-dot' }} me-1"></i>{{ $sheetWords[$s->key][0] ?? '' }}@else<i class="bi bi-tag me-1"></i>Custom: a label staff put on a stay @if(($sheetStatuses['inUse'][$s->id] ?? 0) > 0)· {{ $sheetStatuses['inUse'][$s->id] }} {{ \Illuminate\Support\Str::plural('stay', $sheetStatuses['inUse'][$s->id]) }}@endif @endif</span>
                        <span class="c">@if($isDefaultable)<input type="radio" name="default" value="{{ $s->id }}" @checked($s->is_default) @disabled(!$canRoomEdit) aria-label="Make {{ $s->name }} the default">@endif</span>
                        <span class="c">@if($s->isSystem())<i class="bi bi-lock" style="color:var(--ink3)" title="Always on"></i>@else<input class="form-check-input" type="checkbox" name="statuses[{{ $s->id }}][is_active]" value="1" @checked($s->is_active) @disabled(!$canRoomEdit) aria-label="Use {{ $s->name }}">@endif</span>
                        <span><span class="ss-rs" style="--rs:{{ $s->color }};" data-ss-preview>{{ $s->name }}</span></span>
                        <span class="r">@if(!$s->isSystem() && $canRoomDel)<button type="submit" form="ssDel{{ $s->id }}" class="st-btn sm icon danger" title="Delete" aria-label="Delete {{ $s->name }}"><i class="bi bi-trash"></i></button>@endif</span>
                    </div>
                @endforeach
                <div class="ss-foot"><i class="bi bi-info-circle me-1"></i><b>Default</b> is what a guest who is staying on shows when nothing else applies. Checking in, undoing a check-out and checking out are done by <b>CHECKIN</b>, <b>CONTINUE</b> and <b>CHECKOUT</b>; custom statuses only label the stay. A row on the Daily Sheet is tinted with the colour of its room status.</div>
            </div>
        </div>
        @endif

        @if($showPay)
        <div class="st-card">
            <div class="st-ch"><h3>Daily Sheet · Payment status</h3><div class="d-flex align-items-center gap-2"><span class="sub">The “Status” column: worked out from what is owed, or put on a guest by hand.</span>@if(!$showRoom && $canSheetSave)<button type="submit" class="st-btn gold sm"><i class="bi bi-check2"></i> Save sheet statuses</button>@endif</div></div>
            <div class="st-cb p0">
                <div class="ss-head ss-pay"><span>Colour</span><span>Name</span><span>What it means</span><span>Trigger</span><span class="c">On</span><span>Preview</span><span></span></div>
                @foreach($sheetStatuses['payment'] as $s)
                    <div class="ss-row ss-pay">
                        <label class="ls-col"><input type="color" name="statuses[{{ $s->id }}][color]" value="{{ $s->color }}" data-ss-color @disabled(!$canPayEdit) aria-label="Colour of {{ $s->name }}"></label>
                        <input class="form-control" name="statuses[{{ $s->id }}][name]" value="{{ old("statuses.{$s->id}.name", $s->name) }}" maxlength="30" required data-ss-name @disabled(!$canPayEdit) aria-label="Name">
                        <span class="ss-mean">@if($s->isSystem())<i class="bi {{ $sheetWords[$s->key][1] ?? 'bi-dot' }} me-1"></i>{{ $sheetWords[$s->key][0] ?? '' }}@else<i class="bi bi-tag me-1"></i>Custom: a label staff put on a guest @if(($sheetStatuses['inUse'][$s->id] ?? 0) > 0)· {{ $sheetStatuses['inUse'][$s->id] }} {{ \Illuminate\Support\Str::plural('guest', $sheetStatuses['inUse'][$s->id]) }}@endif @endif</span>
                        <span>@if($s->key === 'due')<span class="ss-mean" title="DUE is worked out from what is owed">Automatic</span>@else
                            <select class="form-select form-select-sm" name="statuses[{{ $s->id }}][trigger]" @disabled(!$canPayEdit) aria-label="Trigger of {{ $s->name }}" title="What picking this status on a guest's row does">
                                <option value="">None: a label</option>
                                @foreach($payTriggers as $tk => $td)<option value="{{ $tk }}" @selected(old("statuses.{$s->id}.trigger", $s->trigger_key) === $tk)>{{ $td['label'] }}</option>@endforeach
                            </select>@endif</span>
                        <span class="c">@if($s->isSystem())<i class="bi bi-lock" style="color:var(--ink3)" title="Always on"></i>@else<input class="form-check-input" type="checkbox" name="statuses[{{ $s->id }}][is_active]" value="1" @checked($s->is_active) @disabled(!$canPayEdit) aria-label="Use {{ $s->name }}">@endif</span>
                        <span><span class="ss-rs" style="--rs:{{ $s->color }};" data-ss-preview>{{ $s->name }}</span></span>
                        <span class="r">@if(!$s->isSystem() && $canPayDel)<button type="submit" form="ssDel{{ $s->id }}" class="st-btn sm icon danger" title="Delete" aria-label="Delete {{ $s->name }}"><i class="bi bi-trash"></i></button>@endif</span>
                    </div>
                @endforeach
                <div class="ss-foot"><i class="bi bi-info-circle me-1"></i><b>Trigger</b> decides what picking the status on a guest's row does. <b>Record payment</b> opens the Record payment dialogue (PAID has it). <b>Refund</b> opens the Refund dialogue: staff choose the payments, the amount and the reason. It is greyed out for anyone without “Refund payments” in their permissions. With <b>None</b> the status is only a label on the guest, shown instead of DUE / PAID until the next payment.</div>
            </div>
        </div>
        @endif
    </form>

    @foreach($sheetStatuses['room']->concat($sheetStatuses['payment']) as $s)@if(!$s->isSystem() && ($s->kind === 'payment' ? $canPayDel : $canRoomDel))
        <form id="ssDel{{ $s->id }}" method="POST" action="{{ route('admin.sheet-setup.statuses.destroy', $s) }}" data-confirm="Delete the status “{{ $s->name }}”? {{ $s->kind === 'payment' ? 'Guests' : 'Stays' }} that carry it go back to their normal status.">@csrf @method('DELETE')</form>
    @endif @endforeach

    @if($canPayAdd)
    <div class="st-card">
        <div class="st-ch"><h3>Add a payment status</h3><span class="sub">For anything you want to see in the Status column, e.g. DEPOSIT PAID or CHEQUE PENDING.</span></div>
        <div class="st-cb">
            <form method="POST" action="{{ route('admin.sheet-setup.statuses.store') }}" class="d-flex gap-2 flex-wrap align-items-center" id="payStatusAdd">
                @csrf
                <input type="hidden" name="kind" value="payment">
                <label class="ls-col"><input type="color" name="color" value="#0E7490" data-ss-color aria-label="Colour"></label>
                <input class="form-control" name="name" maxlength="30" required placeholder="Name, e.g. DEPOSIT PAID" style="max-width:260px;" data-ss-name aria-label="Name">
                <select class="form-select" name="trigger" style="max-width:200px;" aria-label="Trigger" title="What picking this status on a guest's row does">
                    <option value="">Trigger: none (a label)</option>
                    @foreach($payTriggers as $tk => $td)<option value="{{ $tk }}">Trigger: {{ $td['label'] }}</option>@endforeach
                </select>
                <span class="ss-rs" style="--rs:#0E7490;" data-ss-preview>Preview</span>
                <button class="st-btn gold"><i class="bi bi-plus-lg"></i> Add status</button>
            </form>
        </div>
    </div>
    @endif

    @if($canRoomAdd)
    <div class="st-card">
        <div class="st-ch"><h3>Add a room status</h3><span class="sub">For anything you track by hand, e.g. LATE CHECKOUT or DEPOSIT PENDING.</span></div>
        <div class="st-cb">
            <form method="POST" action="{{ route('admin.sheet-setup.statuses.store') }}" class="d-flex gap-2 flex-wrap align-items-center">
                @csrf
                <label class="ls-col"><input type="color" name="color" value="#7C3AED" data-ss-color aria-label="Colour"></label>
                <input class="form-control" name="name" maxlength="30" required placeholder="Name, e.g. LATE CHECKOUT" style="max-width:300px;" data-ss-name aria-label="Name">
                <span class="ss-rs" style="--rs:#7C3AED;" data-ss-preview>Preview</span>
                <button class="st-btn gold"><i class="bi bi-plus-lg"></i> Add status</button>
            </form>
        </div>
    </div>
    @endif
    @endif
</section>

@push('page_styles')
<style>
    /* Settings → Statuses */
    .ls-col{display:inline-block;margin:0}
    .ls-col input[type=color]{width:44px;height:36px;padding:2px;border:1px solid var(--line2);border-radius:8px;background:#fff;cursor:pointer}
    .ls-head,.ls-row{display:grid;grid-template-columns:22px 54px minmax(120px,1.1fr) minmax(104px,.8fr) 78px minmax(150px,1.5fr) 62px 38px;gap:10px;align-items:center}
    .ls-head{font-size:.68rem;font-weight:700;color:var(--ink3);text-transform:uppercase;letter-spacing:.05em;padding:0 8px 6px}
    .ls-list{display:flex;flex-direction:column}
    .ls-row{padding:8px;border:1px solid transparent;border-bottom-color:var(--line);background:#fff}
    .ls-row:last-child{border-bottom-color:var(--line)}
    .ls-row.fixed{background:#FAFBFC}
    .ls-fixed{margin-top:6px;border-top:2px solid var(--line2)}
    .ls-grip{color:var(--ink3);cursor:grab;text-align:center;font-size:1rem}
    .ls-row.fixed .ls-grip{cursor:default}
    .ls-row.sortable-ghost{opacity:.45;background:#FBF6E6}
    .ls-row.saving{outline:2px solid rgba(201,162,39,.35);outline-offset:-2px}
    .ls-row.saved{background:#F4FBF6;transition:background .8s}
    .ls-pill{display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:999px;font-size:.75rem;font-weight:600;white-space:nowrap;max-width:100%}
    .ls-pill .d{width:6px;height:6px;border-radius:50%;background:currentColor;flex:none}
    .ls-pill span{overflow:hidden;text-overflow:ellipsis}
    .ls-chance{display:flex;align-items:center;gap:4px}
    .ls-chance .form-control{padding-left:8px;padding-right:4px;text-align:right}
    .ls-chance i{font-style:normal;color:var(--ink3);font-size:.8rem}
    .ls-trig{display:flex;align-items:center;gap:7px;text-align:left;border:1px dashed var(--line2);border-radius:8px;background:#fff;padding:6px 10px;font-size:.78rem;color:var(--ink);cursor:pointer;line-height:1.3;min-height:36px}
    .ls-trig i{color:var(--gold);flex:none}
    .ls-trig:hover{border-color:var(--gold);background:#FFFDF6}
    .ls-trig.none{color:var(--ink3)}
    .ls-trig.none i{color:var(--ink3)}
    .ls-n{font-size:.78rem;color:var(--ink2);white-space:nowrap}
    .ls-act{display:flex;justify-content:flex-end}
    .ls-add{display:flex;gap:10px;align-items:center;margin-top:14px;flex-wrap:wrap}
    .ls-add .form-control{max-width:320px}
    .ls-trig-h{display:flex;gap:10px;align-items:flex-start;margin-bottom:10px}
    .ls-trig-h>i{color:var(--gold);font-size:1.2rem;line-height:1.2}
    .ls-ev{border:1px solid var(--line);border-radius:10px;padding:10px 12px;margin-bottom:8px}
    .ls-ev-h{display:flex;gap:10px;align-items:flex-start;margin:0;cursor:pointer}
    .ls-ev-h .form-check-input{margin-top:3px;flex:none}
    .ls-ev-h small{display:block;color:var(--ink2);font-size:.78rem}
    .ls-ev-h em{display:block;font-style:normal;color:#92400E;font-size:.76rem;margin-top:2px}
    .ls-ev-from{margin:8px 0 0 26px;padding-top:8px;border-top:1px dashed var(--line)}
    .ls-ev-from .cap{font-size:.7rem;font-weight:700;color:var(--ink3);text-transform:uppercase;letter-spacing:.05em}
    .ls-chips{display:flex;gap:6px;flex-wrap:wrap;margin-top:6px}
    .ls-chips label{display:inline-flex;align-items:center;gap:6px;border:1px solid var(--line2);border-radius:999px;padding:3px 10px;font-size:.78rem;cursor:pointer;margin:0;background:#fff}
    .ls-chips label:has(input:checked){background:#FBF6E6;border-color:var(--gold);color:var(--gold7);font-weight:600}
    .ls-chips input{margin:0}
    @media (max-width:900px){
        .ls-head{display:none}
        .ls-row{grid-template-columns:22px 54px minmax(0,1fr) 38px;row-gap:8px}
        .ls-row .ls-pillwrap,.ls-row .ls-chance,.ls-row .ls-trig,.ls-row .ls-n{grid-column:2 / -1}
    }
    /* Daily Sheet statuses */
    .ss-head,.ss-row{display:grid;grid-template-columns:62px minmax(150px,220px) minmax(170px,1fr) 64px 52px 140px 42px;gap:12px;align-items:center;padding:10px 18px}
    .ss-head{font-size:.68rem;text-transform:uppercase;letter-spacing:.05em;color:var(--ink3);font-weight:700;background:#FAFBFC;border-bottom:1px solid var(--line);padding-top:8px;padding-bottom:8px}
    .ss-row{border-bottom:1px solid #F1F3F5}
    .ss-head .c,.ss-row .c{text-align:center}
    .ss-row .r{text-align:right}
    .ss-mean{font-size:.78rem;color:var(--ink2)}
    .ss-foot{padding:12px 18px;font-size:.78rem;color:var(--ink2);border-top:1px solid var(--line)}
    .ss-rs{display:inline-block;min-width:78px;text-align:center;padding:2px 10px;border-radius:5px;font-size:.7rem;font-weight:700;letter-spacing:.05em;text-transform:uppercase;background:color-mix(in srgb, var(--rs) 15%, #fff);color:color-mix(in srgb, var(--rs) 72%, #000)}
    @media (min-width:901px){ .ss-head.ss-pay,.ss-row.ss-pay{grid-template-columns:62px minmax(150px,220px) minmax(170px,1fr) 176px 52px 140px 42px} }
    @media (max-width:900px){ .ss-head{display:none} .ss-row{grid-template-columns:60px 1fr auto} .ss-row > :nth-child(3){grid-column:1 / -1} }
    /* The settings Save bar belongs to the form: this tab saves on its own */
    body.st-on-statuses .st-save{display:none}
</style>
@endpush

@push('page_script')
<script>
// Daily Sheet statuses: the preview chip follows the colour and the name.
document.addEventListener('input', function (e) {
    var row = e.target.closest('.ss-row, #statuses form'); if (!row) return;
    var pv = row.querySelector('[data-ss-preview]'), c = row.querySelector('[data-ss-color]'), n = row.querySelector('[data-ss-name]');
    if (!pv || !c || !n) return;
    pv.style.setProperty('--rs', c.value); pv.textContent = n.value || 'Preview';
});
</script>
@if($showLead)
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
// Lead status: everything saves by AJAX as soon as it changes.
(function () {
    var box = document.getElementById('leadStatuses'); if (!box) return;
    var csrf = document.querySelector('meta[name="csrf-token"]').content;
    var base = box.dataset.base, steps = @json(array_map(fn ($d) => $d['label'], $steps)), entryEvent = @json(\App\Models\LeadStatusTrigger::ENTRY_EVENT);
    var open = document.getElementById('lsOpen'), outcomes = document.getElementById('lsOutcomes');
    var canMove = @json($canLead), canEdit = canMove;   // Edit: rename, recolour, reorder and the trigger; without it the details open read-only

    function rows() { return Array.prototype.slice.call(box.querySelectorAll('.ls-row')); }
    function rowOf(key) { return box.querySelector('.ls-row[data-key="' + key + '"]'); }
    function data(row) { return JSON.parse(row.dataset.ls); }
    function setData(row, d) { row.dataset.ls = JSON.stringify(d); }
    function plural(n) { return n + (n === 1 ? ' lead' : ' leads'); }

    function api(method, url, body) {
        return fetch(url, { method: method, credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: body === undefined ? undefined : JSON.stringify(body) })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, status: r.status, j: j }; }); })
            .then(function (res) {
                if (res.ok) return res.j;
                var msg = (res.j.errors && Object.values(res.j.errors)[0] && Object.values(res.j.errors)[0][0]) || res.j.message || 'Could not save. Please try again.';
                var err = new Error(msg); err.handled = false; throw err;
            });
    }
    function fail(err) { if (window.appAlert) appAlert(err.message || 'Could not save.', 'warning', 'Not saved'); }
    function done(msg) { if (window.appToast) appToast(msg || 'Saved.'); }
    function flash(row) { row.classList.add('saved'); setTimeout(function () { row.classList.remove('saved'); }, 900); }

    // Apply what the server says about every status (trigger text, trigger data, lead counts).
    function applyState(j) {
        rows().forEach(function (row) {
            var k = row.dataset.key, d = data(row);
            if (j.triggers && j.triggers[k] !== undefined) { d.triggers = j.triggers[k]; setData(row, d); }
            if (j.summaries && j.summaries[k] !== undefined) {
                var s = j.summaries[k], el = row.querySelector('[data-ls-summary]'), b = row.querySelector('.ls-trig');
                el.textContent = s || (d.outcome ? 'Moved here by hand' : 'No trigger'); b.classList.toggle('none', !s);
            }
            if (j.counts) { var n = j.counts[k] || 0; row.dataset.count = n; row.querySelector('[data-ls-count]').textContent = plural(n); }
        });
    }

    // Rename / recolour / chance of winning.
    function save(row, field, value) {
        row.classList.add('saving');
        var body = {}; body[field] = value;
        return api('PATCH', base + '/' + rowId(row), body).then(function (j) {
            var st = j.status, pill = row.querySelector('.ls-pill');
            pill.style.background = st.tint; pill.style.color = st.fg; row.querySelector('[data-ls-preview]').textContent = st.name;
            var d = data(row); d.name = st.name; d.description = st.description; d.optional = st.optional; setData(row, d);
            row.querySelector('[data-f=color]').value = st.color; row.querySelector('[data-f=name]').value = st.name; row.querySelector('[data-f=probability]').value = st.probability;
            row.dataset.saved = JSON.stringify({ color: st.color, name: st.name, probability: st.probability });
            flash(row); done('Saved.');
        }).catch(function (err) {
            var s = JSON.parse(row.dataset.saved || '{}');
            if (s.name !== undefined) { row.querySelector('[data-f=name]').value = s.name; row.querySelector('[data-f=color]').value = s.color; row.querySelector('[data-f=probability]').value = s.probability; }
            row.querySelector('[data-ls-preview]').textContent = row.querySelector('[data-f=name]').value;
            fail(err);
        }).then(function () { row.classList.remove('saving'); });
    }
    function rowId(row) { return row.dataset.id; }
    function remember(row) {
        row.dataset.saved = JSON.stringify({ color: row.querySelector('[data-f=color]').value, name: row.querySelector('[data-f=name]').value, probability: row.querySelector('[data-f=probability]').value });
    }

    box.addEventListener('input', function (e) {
        var row = e.target.closest('.ls-row'); if (!row) return;
        if (e.target.dataset.f === 'color') { var p = row.querySelector('.ls-pill'); p.style.color = e.target.value; p.style.background = e.target.value + '14'; }
        if (e.target.dataset.f === 'name') row.querySelector('[data-ls-preview]').textContent = e.target.value;
    });
    box.addEventListener('change', function (e) {
        var row = e.target.closest('.ls-row'), f = e.target.dataset.f; if (!row || !f) return;
        var v = e.target.value;
        if (f === 'name' && !v.trim()) { var s = JSON.parse(row.dataset.saved || '{}'); e.target.value = s.name || data(row).name; row.querySelector('[data-ls-preview]').textContent = e.target.value; return; }
        save(row, f, f === 'probability' ? parseInt(v || '0', 10) : v);
    });
    box.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.matches('.ls-row input')) { e.preventDefault(); e.target.blur(); } });

    rows().forEach(remember);

    // Drag to reorder (open statuses only; Confirmed and Lost are fixed below).
    if (canMove && window.Sortable) {
        Sortable.create(open, {
            animation: 160, handle: '.ls-grip', ghostClass: 'sortable-ghost',
            onEnd: function () {
                var order = Array.prototype.map.call(open.querySelectorAll('.ls-row'), function (r) { return r.dataset.key; });
                api('PUT', box.dataset.orderUrl, { order: order }).then(function (j) { applyState(j); done('Order saved.'); }).catch(function (err) { fail(err); location.reload(); });
            }
        });
    }

    // Add
    var add = document.getElementById('lsAdd');
    if (add) {
        var nm = document.getElementById('lsNewName'), cl = document.getElementById('lsNewColor');
        var go = function () {
            if (!nm.value.trim()) { nm.focus(); return; }
            add.disabled = true;
            api('POST', box.dataset.storeUrl, { name: nm.value.trim(), color: cl.value }).then(function (j) {
                var t = document.createElement('div'); t.innerHTML = j.row.trim(); var row = t.firstElementChild;
                open.appendChild(row); remember(row); flash(row);
                nm.value = ''; done(j.message);
            }).catch(fail).then(function () { add.disabled = false; });
        };
        add.addEventListener('click', go);
        nm.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); go(); } });
    }

    // Delete
    var delModalEl = document.getElementById('lsDelModal'), delModal = new bootstrap.Modal(delModalEl), delRow = null;
    box.addEventListener('click', function (e) {
        var b = e.target.closest('[data-ls-del]'); if (!b) return;
        var row = b.closest('.ls-row'), d = data(row), n = parseInt(row.dataset.count || '0', 10);
        if (n === 0) {
            appConfirm('Delete the status “' + d.name + '”?').then(function (yes) { if (yes) remove(row, null); });
            return;
        }
        delRow = row;
        document.getElementById('lsDelTitle').textContent = 'Delete “' + d.name + '”';
        document.getElementById('lsDelText').textContent = plural(n) + (n === 1 ? ' is' : ' are') + ' at “' + d.name + '” (spam and deleted leads included). Choose where ' + (n === 1 ? 'it goes' : 'they go') + ' before the status is deleted.';
        var sel = document.getElementById('lsDelTo'); sel.innerHTML = '';
        open.querySelectorAll('.ls-row').forEach(function (r) { if (r !== row) { var o = document.createElement('option'); o.value = r.dataset.key; o.textContent = data(r).name; sel.appendChild(o); } });
        delModal.show();
    });
    document.getElementById('lsDelGo').addEventListener('click', function () {
        if (!delRow) return;
        var to = document.getElementById('lsDelTo').value, row = delRow; delModal.hide(); remove(row, to);
    });
    function remove(row, to) {
        api('DELETE', base + '/' + rowId(row), to ? { move_to: to } : {}).then(function (j) { row.remove(); applyState(j); done(j.message); }).catch(fail);
    }

    // Details + trigger
    var modalEl = document.getElementById('lsModal'), modal = new bootstrap.Modal(modalEl), cur = null;
    var evBox = document.getElementById('lsSteps');
    function openStatuses() { return Array.prototype.map.call(open.querySelectorAll('.ls-row'), function (r) { return { key: r.dataset.key, name: data(r).name }; }); }
    box.addEventListener('click', function (e) {
        var b = e.target.closest('[data-ls-open]'); if (!b) return;
        cur = b.closest('.ls-row'); var d = data(cur);
        document.getElementById('lsModalTitle').textContent = d.name;
        document.getElementById('lsDesc').value = d.description || '';
        document.getElementById('lsOptional').checked = !!d.optional;
        document.getElementById('lsOptionalWrap').hidden = d.outcome;
        document.getElementById('lsTrigWrap').hidden = d.outcome;
        document.getElementById('lsNoTrig').hidden = !d.outcome;
        // Which status holds each step now.
        var holder = {};
        rows().forEach(function (r) { var t = data(r).triggers || {}; Object.keys(t).forEach(function (ev) { holder[ev] = r; }); });
        evBox.querySelectorAll('.ls-ev').forEach(function (el) {
            var ev = el.dataset.ev, on = (d.triggers || {})[ev] !== undefined, mine = on, other = holder[ev] && holder[ev] !== cur ? holder[ev] : null;
            var cb = el.querySelector('[data-ev-on]'); cb.checked = on;
            cb.disabled = ev === entryEvent && on;   // the entry step always needs a status: move it by ticking it elsewhere
            var now = el.querySelector('[data-ev-now]');
            now.textContent = ev === entryEvent && on ? 'New leads start here. To change that, tick this on another status.' : (other ? 'Now moves leads to “' + data(other).name + '”. Ticking it here takes it off that status.' : '');
            var from = el.querySelector('.ls-ev-from');
            if (from) {
                var chips = el.querySelector('[data-ev-from]'), sel = on ? ((d.triggers[ev] || [])) : [];
                chips.innerHTML = '';
                openStatuses().filter(function (s) { return s.key !== d.key; }).forEach(function (s) {
                    var l = document.createElement('label'), i = document.createElement('input'); i.type = 'checkbox'; i.value = s.key; i.checked = sel.indexOf(s.key) >= 0;
                    l.appendChild(i); l.appendChild(document.createTextNode(' ' + s.name)); chips.appendChild(l);
                });
                from.hidden = !on;
            }
        });
        modalEl.querySelectorAll('input').forEach(function (i) { if (!canEdit) i.disabled = true; });   // View only: look, don't change
        document.getElementById('lsModalSave').hidden = !canEdit;
        modal.show();
    });
    evBox.addEventListener('change', function (e) {
        if (!e.target.matches('[data-ev-on]')) return;
        var from = e.target.closest('.ls-ev').querySelector('.ls-ev-from'); if (from) from.hidden = !e.target.checked;
    });
    document.getElementById('lsModalSave').addEventListener('click', function () {
        if (!cur) return;
        var d = data(cur), btn = this; btn.disabled = true;
        var details = { description: document.getElementById('lsDesc').value };
        if (!d.outcome) details.optional = document.getElementById('lsOptional').checked;
        var chain = api('PATCH', base + '/' + rowId(cur), details);
        if (!d.outcome) {
            var events = {};
            evBox.querySelectorAll('.ls-ev').forEach(function (el) {
                if (!el.querySelector('[data-ev-on]').checked) return;
                var from = []; el.querySelectorAll('[data-ev-from] input:checked').forEach(function (i) { from.push(i.value); });
                events[el.dataset.ev] = { from: from };
            });
            chain = chain.then(function () { return api('PUT', base + '/' + rowId(cur) + '/triggers', { type: 'progress', events: events }); });
        }
        chain.then(function (j) {
            var d2 = data(cur); d2.description = details.description || null; if (!d.outcome) d2.optional = details.optional; setData(cur, d2);
            if (j && j.summaries) applyState(j);
            modal.hide(); flash(cur); done('Saved.');
        }).catch(fail).then(function () { btn.disabled = false; });
    });
})();
</script>
@endif
<script>
// This tab saves by itself: the settings Save bar is hidden while it is open.
document.addEventListener('DOMContentLoaded', function () {
    var nav = document.getElementById('stNav'); if (!nav) return;
    var sync = function () { var l = document.getElementById('statuses-tab'); document.body.classList.toggle('st-on-statuses', !!(l && l.classList.contains('active'))); };
    nav.addEventListener('shown.bs.tab', sync); sync();
});
</script>
@endpush
