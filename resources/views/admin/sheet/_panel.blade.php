@php
    use App\Models\Sheet\Stay;
    $me = auth()->user();
    $canEdit   = $me->canRoute('admin.sheet.stays.update');
    $canStatus = $me->canRoute('admin.sheet.stays.status');
    $canCharge = $me->canRoute('admin.sheet.charges.store');
    $canFact   = $me->canRoute('admin.sheet.factures.store');
    $canPay    = $me->canRoute('admin.sheet.payments.store');
    $canDelPay = $me->canRoute('admin.sheet.payments.destroy');
    $canRefund = $me->canRoute('admin.sheet.refunds.store');   // "Refund payments" (opt-in)
    $canSplit  = $me->canRoute('admin.sheet.payments.split');   // "Split payments between rooms" (opt-in)
    $canSend   = $me->canRoute('admin.sheet.stays.send-to-sheet') && $stay->status !== 'cancelled';   // Send this guest's row to the Google Sheet
    $sendMode  = \App\Services\Sheet\PushQueue::mode();
    $st = Stay::STATES[$state];
    [$bg, $fg] = $stay->companyColor();
    $m = fn ($v) => number_format((float) $v, 2);
    $cur = fn ($v) => ((float) $v < 0 ? '−' : '') . $currency . number_format(abs((float) $v), 2);   // amount with the currency symbol
    $dt = fn ($c) => $c ? $c->format('d/m/Y') : '—';
    // Late check-out: leaving after the hotel's check-out time (Settings). Still a check-out; the room is freed the same way.
    $lateSt = \App\Models\Sheet\Status::key('room', 'latecheckout');
    $limit = \App\Services\Sheet\StayService::checkOutTime();
    $hotelToday = \App\Services\Sheet\DayCloser::clock()->toDateString();
    $lateNow = $stay->status === 'in_house' && \App\Services\Sheet\StayService::isLate(\App\Services\Sheet\DayCloser::clock()->startOfDay(), now());
    $leaveDue = $stay->status === 'in_house' ? $stay->figuresIfLeftOn(today())['due'] : $fig['due'];   // what is still due once they have left
    $leftAt = $stay->checked_out_at ? \App\Services\Sheet\DayCloser::clock($stay->checked_out_at)->format('H:i') : null;
@endphp
<div class="cs cs-panel">
    <div class="cp-head">
        <div style="min-width:0;">
            <div class="cs-small cs-muted">{{ $stay->room->building->name }} · {{ $stay->room->floor->heading() }} {{-- --}}@if($canHistory ?? false) · <a href="{{ route('admin.sheet.rooms.history', $stay->room) }}" style="color:inherit;">Room history</a>@endif</div>
            <div class="d-flex align-items-center gap-2 flex-wrap">@if($canHistory ?? false)<a href="{{ route('admin.sheet.rooms.history', $stay->room) }}" class="cp-room" style="text-decoration:none;" title="Room history: everyone who has stayed here">{{ $stay->room->number }}</a>@else<span class="cp-room">{{ $stay->room->number }}</span>@endif<span class="cp-name">{{ $stay->displayName() }}</span>@if($stay->status === 'checked_out' && $stay->late_checkout)<span class="rs" style="{{ $lateSt->style() }}" title="Checked out{{ $leftAt ? ' at ' . $leftAt : '' }}, after the {{ $limit }} check-out time. The room is free like after any check-out.">{{ $lateSt->name }}{{ $leftAt ? ' · ' . $leftAt : '' }}</span>@endif</div>
            <div class="d-flex gap-2 flex-wrap mt-2">
                <span class="cs-co" style="background:{{ $bg }};color:{{ $fg }};">{{ $stay->company->name ?? 'Individual' }}</span>
                <span class="cs-pill {{ $st['tone'] === 'grey' ? '' : $st['tone'] }}">{{ $st['label'] }}</span>
                <button type="button" class="cs-pill" style="border:0;cursor:pointer;" title="See who is in the room" onclick="document.getElementById('cpPeople').scrollIntoView({block:'start',behavior:'smooth'})">{{ $stay->pax }} {{ \Illuminate\Support\Str::plural('guest', $stay->pax) }} <i class="bi bi-chevron-down"></i></button>
                @foreach($stay->room->tags as $t)<span class="cs-tag" style="background:{{ $t->color }}14;color:{{ $t->color }};border-color:{{ $t->color }}33;">{{ $t->name }}</span>@endforeach
            </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>

    <div class="cp-fig">
        <div class="cp-big {{ $fig['pay'] }}"><div class="l">{{ $fig['pay'] === 'credit' ? 'In credit' : ($fig['pay'] === 'paid' ? 'Settled' : 'Amount due') }}</div><div class="v">{{ $currency }}{{ $m(abs($fig['due'])) }}</div></div>
        <div class="cp-grid">
            <div><span>Room</span><b>{{ $currency }}{{ $m($fig['room']) }}</b><small>{{ $fig['days'] }} × {{ $cur($stay->rate) }}</small></div>
            <div><span>Resto</span><b>{{ $cur($fig['resto']) }}</b></div>
            <div><span>Laundry</span><b>{{ $cur($fig['laundry']) }}</b></div>
            <div><span>Other</span><b>{{ $cur($fig['other']) }}</b></div>
            <div><span>Total billed</span><b>{{ $currency }}{{ $m($fig['total']) }}</b></div>
            <div><span>Paid</span><b>{{ $currency }}{{ $m($fig['paid']) }}</b></div>
        </div>
        <div class="cs-small cs-muted mt-2">{{ $dt($stay->arrival_date) }} → {{ $stay->checked_out_on ? $dt($stay->checked_out_on) : ($stay->planned_departure ? 'plans ' . $dt($stay->planned_departure) : 'open') }} · figures as of {{ $day->format('d/m/Y') }}</div>
    </div>

    @if($canStatus)
    <div class="cp-actions">
        @if($stay->status === 'reserved')
            <form method="POST" action="{{ route('admin.sheet.stays.check-in', $stay) }}">@csrf<input type="hidden" name="_back" value="{{ $back }}"><button class="cs-btn gold"><i class="bi bi-box-arrow-in-right"></i>Guest has arrived</button></form>
        @elseif($stay->status === 'in_house')
            <form method="POST" action="{{ route('admin.sheet.stays.check-out', $stay) }}" class="d-flex gap-2 align-items-center" data-confirm="Check out {{ $stay->guest_name }}{{ $leaveDue > 0.004 ? ' — ' . $currency . $m($leaveDue) . ' is still due' : '' }}?">@csrf<input type="hidden" name="_back" value="{{ $back }}"><input type="date" name="date" value="{{ today()->toDateString() }}" class="form-control form-control-sm" style="width:140px;" aria-label="Check-out date" oninput="this.form.querySelector('[data-late-now]').style.display = ({{ $lateNow ? 'true' : 'false' }} && this.value === '{{ $hotelToday }}') ? '' : 'none'"><button class="cs-btn dark"><i class="bi bi-box-arrow-right"></i>Check out</button><span class="rs" data-late-now style="{{ $lateSt->style() }}{{ $lateNow && today()->toDateString() === $hotelToday ? '' : 'display:none;' }}" title="It is past the {{ $limit }} check-out time, so this is recorded as a late check-out. The room is freed all the same.">{{ $lateSt->name }}</span></form>
        @else
            <form method="POST" action="{{ route('admin.sheet.stays.reopen', $stay) }}" data-confirm="Put {{ $stay->guest_name }} back in the house?">@csrf<input type="hidden" name="_back" value="{{ $back }}"><button class="cs-btn"><i class="bi bi-arrow-counterclockwise"></i>Undo check-out</button></form>
        @endif
    </div>
    @endif

    @if($canSend)
    <div class="cp-actions" style="align-items:center;">
        @if($sendMode !== 'off')
            <form method="POST" action="{{ route('admin.sheet.stays.send-to-sheet', $stay) }}" class="m-0" data-confirm="{{ $sendMode === 'preview' ? 'Preview what would be sent for ' . $stay->guest_name . ' (room ' . $stay->room->number . ')? Nothing is written to the Google Sheet in Preview.' : 'Send ' . $stay->guest_name . ' (room ' . $stay->room->number . ') to the Google Sheet? This replaces what the sheet shows for room ' . $stay->room->number . ' with this guest.' }}">@csrf<input type="hidden" name="_back" value="{{ $back }}"><button class="cs-btn"><i class="bi bi-cloud-upload"></i>{{ $sendMode === 'preview' ? 'Preview send to Google Sheet' : 'Send to Google Sheet' }}</button></form>
            <span class="cs-small cs-muted">{{ $sendMode === 'preview' ? 'Preview: lists what would be written, nothing is sent.' : 'Writes this guest\'s row and replaces what the sheet shows for room ' . $stay->room->number . '.' }}</span>
        @else
            <button type="button" class="cs-btn" disabled><i class="bi bi-cloud-upload"></i>Send to Google Sheet</button>
            <span class="cs-small cs-muted">{{ \App\Services\Sheet\GoogleSheetFetcher::enabled() ? 'Sending to the Google Sheet is switched off. Switch it on to Preview or On under Client Sheet → Excel data → Send changes to the Google Sheet.' : 'Google Sheet sync is switched off on this computer (SHEET_SYNC_ENABLED in .env).' }}</span>
        @endif
    </div>
    @endif

    {{-- "Card issued": nothing is looked up with the panel; the button fetches it (DoorCardController@keyCards) the first time it is pressed. --}}
    @if(!empty($canKeyCards))
    <div class="cp-actions" style="align-items:center;">
        <button type="button" class="cs-btn" aria-expanded="false" aria-controls="cpKeyCard" data-key-cards="{{ route('admin.sheet.stays.key-cards', $stay) }}" onclick="var b=this,box=document.getElementById('cpKeyCard');box.hidden=!box.hidden;b.setAttribute('aria-expanded', String(!box.hidden));b.classList.toggle('dark', !box.hidden);if(!box.hidden&&!box.dataset.done){box.innerHTML='<div class=&quot;cs-small cs-muted&quot;>Loading…</div>';fetch(b.dataset.keyCards,{headers:{'X-Requested-With':'XMLHttpRequest'},credentials:'same-origin'}).then(function(r){if(!r.ok)throw 0;return r.text();}).then(function(h){box.innerHTML=h;box.dataset.done='1';}).catch(function(){box.innerHTML='<div class=&quot;cs-small&quot; style=&quot;color:#B91C1C&quot;>The card details could not be loaded. Close and open again.</div>';});}"><i class="bi bi-key"></i>Card issued</button>
        <span class="cs-small cs-muted">When this room's key card was made, and by whom.</span>
    </div>
    <div id="cpKeyCard" class="cp-keycard" hidden></div>
    <style>.cp-keycard { margin:0 0 12px; display:grid; gap:8px; } .cp-kc { border:1px solid #CBD2DA; border-radius:10px; padding:9px 12px; background:#FCFCFD; display:grid; gap:2px; } .cp-keycard[hidden] { display:none; }</style>
    @endif

    @include('admin.sheet._panel-people')

    {{-- Charges --}}
    <section class="cp-sec" data-focus="charge">
        <h3><i class="bi bi-receipt"></i>Restaurant, laundry &amp; other<span class="cp-n">{{ $stay->charges->count() }}</span></h3>
        @forelse($stay->charges->sortByDesc('charged_on') as $c)
            <div class="cp-line">
                <span class="cs-pill">{{ Stay::KINDS[$c->kind]['short'] }}</span>
                <span class="cp-d">{{ $c->charged_on->format('d/m') }}</span>
                <span class="cp-t">{{ $c->description }}</span>
                <b>{{ $cur($c->amount) }}</b>
                @if($canCharge)<form method="POST" action="{{ route('admin.sheet.charges.destroy', $c) }}" data-confirm="Remove this {{ $m($c->amount) }} charge?">@csrf @method('DELETE')<input type="hidden" name="_back" value="{{ $back }}"><button class="cp-x" aria-label="Remove charge"><i class="bi bi-x-lg"></i></button></form>@endif
            </div>
        @empty
            <div class="cs-small cs-muted mb-2">Nothing charged yet.</div>
        @endforelse
        @if($canCharge)
        <form method="POST" action="{{ route('admin.sheet.charges.store', $stay) }}" class="cp-form">
            @csrf<input type="hidden" name="_back" value="{{ $back }}">
            <div class="cp-add-t">Add a charge</div>
            <div class="cp-f c4"><label class="cs-l">Type</label><select name="kind" class="form-select">@foreach(Stay::KINDS as $k => $v)<option value="{{ $k }}">{{ $v['label'] }}</option>@endforeach</select></div>
            <div class="cp-f c4"><label class="cs-l">Amount</label><div class="input-group"><span class="input-group-text">{{ $currency }}</span><input type="number" step="0.01" min="0.01" name="amount" class="form-control" placeholder="0.00" required></div></div>
            <div class="cp-f c4"><label class="cs-l">Date</label><input type="date" name="charged_on" value="{{ today()->toDateString() }}" class="form-control" required></div>
            <div class="cp-f c8"><label class="cs-l">What for <span class="cs-muted fw-normal">(optional)</span></label><input type="text" name="description" class="form-control" placeholder="e.g. dinner for two" maxlength="200"></div>
            <div class="cp-f c4 end"><button class="cs-btn gold w-100 justify-content-center"><i class="bi bi-plus-lg"></i>Add charge</button></div>
        </form>
        @endif
    </section>

    {{-- Payments --}}
    <section class="cp-sec" data-focus="payment">
        <h3><i class="bi bi-cash-coin"></i>Payments<span class="cp-n">{{ $stay->allocations->count() }}</span></h3>
        @forelse($stay->allocations->sortByDesc(fn ($a) => $a->payment?->paid_on) as $a)
            @php $p = $a->payment; $with = $p && !$p->isRefund() && !$p->company_id ? $p->allocations->where('stay_id', '!=', $stay->id)->sortBy('id') : collect(); @endphp   {{-- the other rooms that hold a share of this same payment --}}
            @if($p)
            <div class="cp-line">
                @if($p->isRefund())<span class="cs-pill" style="background:#F4EFFE;color:#6D28D9;"><i class="bi bi-arrow-return-left"></i>Refund</span>@else<span class="cs-pill green">{{ $p->methodLabel() }}</span>@endif
                <span class="cp-d">{{ $p->paid_on->format('d/m') }}</span>
                <span class="cp-t">{{ $p->isRefund() ? collect([$p->methodLabel(), $p->reference !== 'Refund' ? $p->reference : null, $p->account_holder ? 'to ' . $p->account_holder : null, $p->notes])->filter()->implode(' · ') : collect([$p->reference, $p->bank_name])->filter()->unique()->implode(' · ') }}@if($p->isRefund() && $p->refund?->received_by)<small class="d-block cs-muted">Received by {{ $p->refund->received_by }}@if($p->refund->signature) · signed @endif</small>@if($p->refund->signature)<img class="cp-sig" src="{{ $p->refund->signature }}" alt="Signature of {{ $p->refund->received_by }}">@endif @endif @if($p->hasProof()) <a href="{{ route('admin.sheet.payments.proof', $p) }}" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i></a>@endif @if($p->company_id) <span class="cs-muted">· company payment {{ $currency }}{{ $m($p->amount) }}</span>@endif @if($with->isNotEmpty()) <span class="cs-muted" title="One payment, one voucher: this room holds {{ $cur($a->amount) }} of it"><i class="bi bi-diagram-2"></i> share of {{ $currency }}{{ $m($p->amount) }}, with {{ $with->map(fn ($x) => 'room ' . ($x->stay->room->number ?? '?') . ' ' . $cur($x->amount))->implode(', ') }}</span>@endif</span>
                <b>{{ $cur($a->amount) }}</b>
                @if($canSplit && \App\Services\Sheet\PaymentSplits::canSplit($p))<button type="button" class="cp-x cp-ic sp" data-split="{{ json_encode(['config' => route('admin.sheet.payments.split-config', $p), 'ref' => $stay->guest_name . ' · room ' . $stay->room->number, 'stay' => $stay->id]) }}" title="Share this payment with other rooms" aria-label="Share this payment with other rooms"><i class="bi bi-diagram-2"></i></button>@endif
                @if($canDelPay)<form method="POST" action="{{ route('admin.sheet.payments.destroy', $p) }}" data-confirm="{{ $p->isRefund() ? 'Remove this refund? The money counts as paid again.' : ($with->isNotEmpty() ? 'Remove this payment of ' . $currency . $m($p->amount) . '? It is shared with ' . $with->map(fn ($x) => 'room ' . ($x->stay->room->number ?? '?') . ' (' . $currency . $m($x->amount) . ')')->implode(', ') . ', so it comes off ' . ($with->count() > 1 ? 'those rooms' : 'that room') . ' too.' : 'Remove this payment' . ($p->company_id ? ' of ' . $currency . $m($p->amount) . ' for the whole company (all its stays)' : '') . '?') }}">@csrf @method('DELETE')<input type="hidden" name="_back" value="{{ $back }}"><button class="cp-x" aria-label="Remove payment"><i class="bi bi-x-lg"></i></button></form>@endif
            </div>
            @endif
        @empty
            <div class="cs-small cs-muted mb-2">No payment yet.</div>
        @endforelse
        @if($canRefund && $stay->allocations->contains(fn ($a) => (float) $a->amount > 0))
        <button type="button" class="cs-btn" data-refund="{{ json_encode(['config' => route('admin.sheet.refunds.config', $stay), 'action' => route('admin.sheet.refunds.store', $stay), 'ref' => $stay->guest_name . ' · room ' . $stay->room->number, 'stay' => $stay->id]) }}"><i class="bi bi-arrow-return-left"></i>Refund</button>
        @endif
        @if($canPay)
        <button type="button" class="cs-btn gold" data-pay="{{ json_encode(['action' => route('admin.sheet.payments.store', $stay), 'ref' => $stay->guest_name . ' · room ' . $stay->room->number, 'balance' => round(max(0, $fig['due']), 2), 'stay' => $stay->id, 'invoices' => app(\App\Services\StayBilling::class)->openInvoices($stay)->all()]) }}"><i class="bi bi-cash-coin"></i>Record payment</button>
        @endif
    </section>

    @if($billing)
        @include('admin.sheet._panel-invoices')
    @endif

    {{-- Factures --}}
    <section class="cp-sec" data-focus="facture">
        <h3><i class="bi bi-file-earmark-text"></i>Factures<span class="cp-n">{{ $stay->factures->count() }}</span></h3>
        @forelse($stay->factures as $fa)
            <div class="cp-line">
                <span class="cs-pill navy">#{{ $fa->number }}</span>
                <span class="cp-d">{{ $fa->issued_on?->format('d/m') }}</span>
                <span class="cp-t">{{ $fa->note }}</span>
                <b>{{ $fa->amount !== null ? $cur($fa->amount) : '' }}</b>
                @if($canFact)<form method="POST" action="{{ route('admin.sheet.factures.destroy', $fa) }}" data-confirm="Remove facture {{ $fa->number }}?">@csrf @method('DELETE')<input type="hidden" name="_back" value="{{ $back }}"><button class="cp-x" aria-label="Remove facture"><i class="bi bi-x-lg"></i></button></form>@endif
            </div>
        @empty
            <div class="cs-small cs-muted mb-2">No facture number yet.</div>
        @endforelse
        @if($canFact)
        <form method="POST" action="{{ route('admin.sheet.factures.store', $stay) }}" class="cp-form">
            @csrf<input type="hidden" name="_back" value="{{ $back }}">
            <div class="cp-add-t">Add a facture</div>
            <div class="cp-f c4"><label class="cs-l">Facture no.</label><input type="text" name="number" class="form-control" required maxlength="60"></div>
            <div class="cp-f c4"><label class="cs-l">Amount <span class="cs-muted fw-normal">(optional)</span></label><div class="input-group"><span class="input-group-text">{{ $currency }}</span><input type="number" step="0.01" min="0" name="amount" class="form-control" placeholder="0.00"></div></div>
            <div class="cp-f c4"><label class="cs-l">Issued on</label><input type="date" name="issued_on" value="{{ today()->toDateString() }}" class="form-control"></div>
            <div class="cp-f c8"><label class="cs-l">Note <span class="cs-muted fw-normal">(optional)</span></label><input type="text" name="note" class="form-control" placeholder="e.g. extra pax from 17/07" maxlength="255"></div>
            <div class="cp-f c4 end"><button class="cs-btn gold w-100 justify-content-center"><i class="bi bi-plus-lg"></i>Add facture</button></div>
        </form>
        @endif
    </section>

    @if($stay->moves->isNotEmpty())
    <section class="cp-sec" data-focus="moves">
        <h3><i class="bi bi-arrow-left-right"></i>Room moves<span class="cp-n">{{ $stay->moves->count() }}</span></h3>
        @foreach($stay->moves->sortByDesc('id') as $mv)
            <div class="cp-line" style="align-items:flex-start;">
                <span class="cp-d">{{ $mv->moved_on->format('d/m') }}</span>
                <span class="cp-t"><b>{{ $mv->from_label }}</b> <i class="bi bi-arrow-right mx-1"></i> <b>{{ $mv->to_label }}</b><div class="cs-small cs-muted">{{ $mv->reason }} · {{ $mv->user->name ?? 'staff' }}</div></span>
            </div>
        @endforeach
    </section>
    @endif

    @if($canMove)
    <section class="cp-sec">
        <details class="cp-edit" id="cpMove">
            <summary><i class="bi bi-arrow-left-right"></i>Move to another room<i class="bi bi-chevron-down cp-chev"></i></summary>
            <form method="POST" action="{{ route('admin.sheet.stays.move', $stay) }}" class="cp-form cp-edit-form" data-move-tree="{{ json_encode($moveTree) }}" data-move-merge="{{ json_encode($moveMerge ?? [], JSON_FORCE_OBJECT) }}" data-move-guest="{{ $stay->displayName() }}" data-move-room="{{ $stay->room->number }}" data-currency="{{ $currency }}">
                @csrf<input type="hidden" name="_back" value="{{ $back }}">
                <div class="cp-f c12 cs-small cs-muted"><i class="bi bi-info-circle me-1"></i>Currently in <b>{{ $stay->room->building->name }} · {{ $stay->room->floor->heading() }} · Room {{ $stay->room->number }}</b>. The stay continues (days, charges and payments stay as they are); the old room is free from the move date.</div>
                <div class="cp-f c4"><label class="cs-l">Building</label><select name="mv_b" class="form-select" onchange="cpMoveFill(this.form,'b')"><option value="">Choose building…</option>@foreach($moveTree as $mb)<option value="{{ $mb['id'] }}">{{ $mb['name'] }}</option>@endforeach</select></div>
                <div class="cp-f c4"><label class="cs-l">Floor</label><select name="mv_f" class="form-select" onchange="cpMoveFill(this.form,'f')" disabled><option value="">Choose floor…</option></select></div>
                <div class="cp-f c4"><label class="cs-l">Room</label><select name="to_room_id" class="form-select" required disabled onchange="cpMoveFill(this.form,'r')"><option value="">Choose room…</option></select></div>
                <div class="cp-f c4"><label class="cs-l">Moved on</label><input type="date" name="moved_on" value="{{ today()->toDateString() }}" min="{{ $stay->arrival_date->toDateString() }}" class="form-control" required></div>
                <div class="cp-f c8"><label class="cs-l">Why is the guest moving?</label><input type="text" name="reason" class="form-control" required minlength="3" maxlength="255" placeholder="e.g. air conditioning broke, guest asked for a quieter room"></div>
                <div class="cp-f c12" data-move-merge hidden></div>
                <div class="cp-f c12"><button class="cs-btn gold" data-move-btn data-plain="Move {{ $stay->guest_name }} to the chosen room? The old room becomes free." data-confirm="Move {{ $stay->guest_name }} to the chosen room? The old room becomes free."><i class="bi bi-arrow-left-right"></i>Move guest</button></div>
            </form>
        </details>
    </section>
    @endif

    @if($canEdit)
    <section class="cp-sec">
        <details class="cp-edit">
            <summary><i class="bi bi-pencil"></i>Edit stay details<i class="bi bi-chevron-down cp-chev"></i></summary>
            <form method="POST" action="{{ route('admin.sheet.stays.update', $stay) }}" class="cp-form cp-edit-form" data-guest-form data-edit="1" data-lookup="{{ route('admin.sheet.guests.lookup') }}" data-except="{{ $stay->guest_id }}">
                @csrf @method('PUT')<input type="hidden" name="_back" value="{{ $back }}">
                @include('admin.sheet._guest-fields', ['grid' => 'cp', 'gf' => [
                    'initials' => $stay->guest_initials, 'name' => old('guest_name', $stay->guest_name),
                    'email' => \App\Support\Contact::inputValue(old('email'), $stay->guest_email), 'emailPh' => \App\Support\Contact::placeholder($stay->guest_email, 'name@example.com'),
                    'phone' => \App\Support\Contact::inputValue(old('phone'), $stay->guest_phone), 'phonePh' => \App\Support\Contact::placeholder($stay->guest_phone, '+243 …'),
                    'requests' => old('special_requests', $stay->special_requests)]])
                @php($companyLocked = $stay->company_id !== null && !$me->hasPermission('sheet', 'edit_company')) {{-- adding is free; changing or clearing needs sheet.edit_company --}}
                <div class="cp-f c8"><label class="cs-l">Company</label><select name="company_id" class="form-select" @disabled($companyLocked)><option value="">Individual (no company)</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected($stay->company_id == $c->id)>{{ $c->name }}</option>@endforeach</select>@if($companyLocked)<div class="cs-small cs-muted mt-1">Changing or removing a company needs the “Change or remove a guest's company” permission.</div>@endif</div>
                <div class="cp-f c4"><label class="cs-l">Guests</label><input type="number" name="pax" min="1" max="20" class="form-control" value="{{ $stay->pax }}" required></div>
                <div class="cp-f c12"><label class="cs-l">Room</label>
                    <div class="cp-roomrow"><b>{{ $stay->room->building->name }} · {{ $stay->room->floor->heading() }} · Room {{ $stay->room->number }}</b>
                        @if($canMove)<button type="button" class="cs-btn sm" onclick="var d=document.getElementById('cpMove');d.open=true;d.scrollIntoView({block:'center',behavior:'smooth'});"><i class="bi bi-arrow-left-right"></i>Move to another room</button>@else<span class="cs-small cs-muted">The room is changed with “Move to another room”.</span>@endif
                    </div></div>
                <div class="cp-f c4"><label class="cs-l">Arrival</label><input type="date" name="arrival_date" class="form-control" value="{{ $stay->arrival_date->toDateString() }}" required></div>
                <div class="cp-f c4"><label class="cs-l">Planned departure</label><input type="date" name="planned_departure" class="form-control" value="{{ $stay->planned_departure?->toDateString() }}"></div>
                <div class="cp-f c4"><label class="cs-l">Rate per night</label><div class="input-group"><span class="input-group-text">{{ $currency }}</span><input type="number" step="0.01" min="0" name="rate" class="form-control" value="{{ $stay->rate }}" required></div></div>
                <div class="cp-f c12"><label class="cs-l">Notes</label><input name="notes" class="form-control" value="{{ $stay->notes }}" maxlength="500"></div>
                <div class="cp-f c12 cs-small cs-muted" style="margin-top:-4px;"><i class="bi bi-info-circle me-1"></i>Changing the rate or the dates recalculates the whole stay.</div>
                <div class="cp-f c12"><button class="cs-btn gold"><i class="bi bi-check-lg"></i>Save changes</button></div>
            </form>
            @canroute('admin.sheet.stays.destroy')
            <form method="POST" action="{{ route('admin.sheet.stays.destroy', $stay) }}" class="cp-remove" data-confirm="Remove the stay of {{ $stay->guest_name }}? Only possible while it has no charges, payments, factures or invoices.">@csrf @method('DELETE')<input type="hidden" name="_back" value="{{ $back }}"><button class="cs-btn sm danger"><i class="bi bi-trash"></i>Remove this stay</button><span class="cs-small cs-muted">Only possible while it has no charges, payments, factures or invoices.</span></form>
            @endcanroute
        </details>
    </section>
    @endif

    @if($syncWarning && in_array($stay->status, ['reserved', 'in_house'], true))
    <section class="cp-sec cp-plain"><div class="cs-small" style="color:#92400E;background:#FFFBF1;border:1px solid #F5D79E;border-radius:9px;padding:9px 11px;"><i class="bi bi-exclamation-triangle me-1"></i>This guest's row was removed from the Google Sheet without check-out information ({{ $syncWarning->raised_at->format('d/m/Y H:i') }})@if($syncWarning->editor_name); the sheet was last edited by {{ $syncWarning->editor_name }}@if($syncWarning->edited_at) at {{ $syncWarning->edited_at->format('H:i') }}@endif @endif. Check them out if they have left.</div></section>
    @endif
    @if($canHistory ?? false)
    <section class="cp-sec" id="cpHistory">
        <details class="cp-edit">
            <summary><i class="bi bi-clock-history"></i>History<span class="cp-n">{{ $history->count() }}</span><i class="bi bi-chevron-down cp-chev"></i></summary>
            @forelse($history as $h)
                <div class="cp-line" style="align-items:flex-start;"><span class="cp-d" style="width:74px;">{{ $h['at']?->format('d/m H:i') }}</span><span class="cp-t" style="white-space:normal;"><span class="cs-pill {{ $h['tone'] }}">{{ $h['label'] }}</span> {{ $h['text'] }}
                    @foreach($h['details'] as $line)<div class="cs-small cs-muted">{{ $line }}</div>@endforeach
                    <span class="cs-small cs-muted"> · {{ $h['source'] === 'app' ? 'by ' . $h['by'] : $h['by'] }}</span></span></div>
            @empty
                <div class="cs-small cs-muted" style="padding:10px 0;">Nothing has been recorded for this guest yet. What people do in the app, and what the Google Sheet changes, is listed here from now on.</div>
            @endforelse
            @canroute('admin.history.index')
            <div class="cs-small" style="padding:8px 0 4px;"><a href="{{ route('admin.history.index', ['subject_type' => \App\Models\Sheet\Stay::class, 'subject_id' => $stay->id]) }}">Open in History</a></div>
            @endcanroute
        </details>
    </section>
    @endif
</div>
<style>
    .cs-panel { padding-bottom:36px; }
    .cp-head { display:flex; justify-content:space-between; gap:12px; padding:22px 28px 18px; border-bottom:1px solid var(--line); }
    .cp-room, a.cp-room, a.cp-room:hover { background:#0D1B2A; color:#fff !important; border-radius:9px; padding:2px 12px; font-weight:700; font-size:1.05rem; text-decoration:none; }
    .cp-name { font-size:1.3rem; font-weight:700; }
    .cp-fig { padding:18px 28px; border-bottom:1px solid var(--line); background:#FCFCFD; }
    .cp-big { display:flex; justify-content:space-between; align-items:baseline; margin-bottom:14px; }
    .cp-big .l { font-size:.8rem; color:var(--ink2); text-transform:uppercase; letter-spacing:.05em; font-weight:700; } .cp-big .v { font-size:1.9rem; font-weight:700; font-variant-numeric:tabular-nums; }
    .cp-big.due .v { color:#B91C1C; } .cp-big.paid .v { color:#15803D; } .cp-big.credit .v { color:#1D4ED8; }
    .cp-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(105px,1fr)); gap:10px; }
    .cp-grid div { background:#fff; border:1px solid var(--line); border-radius:10px; padding:9px 12px; display:flex; flex-direction:column; }
    .cp-grid span { font-size:.72rem; color:var(--ink3); font-weight:600; } .cp-grid b { font-variant-numeric:tabular-nums; font-size:1.02rem; } .cp-grid small { font-size:.7rem; color:var(--ink3); }
    .cp-actions { padding:16px 28px; border-bottom:1px solid var(--line); display:flex; gap:8px; flex-wrap:wrap; }
    .cp-sec { --pad:28px; padding:0 var(--pad) 8px; border-top:1px solid var(--line); }
    .cp-sec h3 { margin:0 calc(var(--pad) * -1) 14px; padding:8px var(--pad); background:#F6F1E1; border-bottom:1px solid #EADFC0; border-left:4px solid var(--gold7); font-family:inherit; font-size:.82rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; color:#0D1B2A; display:flex; gap:8px; align-items:center; }
    .cp-sec h3 i { color:var(--gold7); font-size:1rem; }
    .cp-sec h3 .cp-n { margin-left:auto; background:#fff; border:1px solid #EADFC0; color:var(--gold7); border-radius:999px; padding:0 9px; font-size:.72rem; font-weight:700; letter-spacing:0; line-height:20px; }
    .cp-sec.cp-plain { padding-top:14px; }
    .cp-line { display:flex; align-items:center; gap:10px; padding:9px 0; border-bottom:1px dashed #EEF0F3; font-size:.9rem; }
    .cp-line .cp-d { color:var(--ink3); width:48px; flex:none; font-variant-numeric:tabular-nums; } .cp-line .cp-t { flex:1; min-width:0; overflow-wrap:anywhere; }
    .cp-line b { font-variant-numeric:tabular-nums; } .cp-line form { margin:0; }
    .cp-sig { display:block; height:34px; max-width:150px; margin-top:4px; border:1px solid #EEF0F3; border-radius:6px; background:#fff; }
    .cp-x { border:0; background:none; color:var(--ink3); width:26px; height:26px; border-radius:6px; line-height:1; } .cp-x:hover { background:#FEF2F2; color:#B91C1C; }
    /* forms: labelled 12-column grid in a soft card */
    .cp-form { display:grid; grid-template-columns:repeat(12,1fr); gap:12px 14px; margin:14px 0 16px; padding:16px; background:#FAFAFB; border:1px solid var(--line); border-radius:12px; align-items:start; }
    .cp-form .cp-add-t { grid-column:1 / -1; font-weight:700; font-size:.86rem; color:var(--ink2); margin-bottom:-2px; }
    .cp-f { min-width:0; display:flex; flex-direction:column; gap:5px; }
    .cp-f.c4 { grid-column:span 4; } .cp-f.c8 { grid-column:span 8; } .cp-f.c12 { grid-column:1 / -1; } .cp-f.end { justify-content:flex-end; align-self:end; }
    .cp-form .cs-l { margin:0; font-size:.76rem; font-weight:600; color:var(--ink2); }
    .cp-form .form-control, .cp-form .form-select { border-color:var(--line2); background-color:#fff; height:40px; font-size:.92rem; }
    .cp-form .cs-btn { height:40px; }
    /* "Edit stay details" is a section like the others: same band, no inner card, so the fields get the full width */
    .cp-edit > summary { list-style:none; cursor:pointer; margin:0 calc(var(--pad) * -1) 14px; padding:8px var(--pad); background:#F6F1E1; border-bottom:1px solid #EADFC0; border-left:4px solid var(--gold7); font-size:.82rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; color:#0D1B2A; display:flex; gap:8px; align-items:center; }
    .cp-edit > summary::-webkit-details-marker { display:none; } .cp-edit > summary > i:first-child { color:var(--gold7); font-size:1rem; }
    .cp-edit > summary .cp-chev { margin-left:auto; color:var(--gold7); transition:transform .15s; } .cp-edit[open] > summary .cp-chev { transform:rotate(180deg); }
    .cp-edit > summary .cp-n { margin-left:auto; background:#fff; border:1px solid #EADFC0; color:var(--gold7); border-radius:999px; padding:0 9px; font-size:.72rem; font-weight:700; letter-spacing:0; line-height:20px; } .cp-edit > summary .cp-n + .cp-chev { margin-left:4px; }
    .cp-edit:not([open]) > summary { margin-bottom:0; border-bottom:0; }
    .cp-f.c6 { grid-column:span 6; } .cp-roomrow { display:flex; align-items:center; gap:12px; flex-wrap:wrap; min-height:40px; }
    .cp-edit .cp-edit-form { background:none; border:0; padding:0; margin:0 0 6px; }
    .cp-remove { display:flex; gap:12px; align-items:center; flex-wrap:wrap; padding:12px 0 14px; border-top:1px dashed var(--line); margin-top:6px; }
    .cp-sec details:not(.cp-edit) > summary { cursor:pointer; font-weight:600; color:var(--ink2); display:flex; gap:7px; align-items:center; margin-bottom:8px; }
    @media (max-width: 600px) { .cp-head, .cp-fig, .cp-actions { padding-left:18px; padding-right:18px; } .cp-sec { --pad:18px; } .cp-f.c4, .cp-f.c6, .cp-f.c8 { grid-column:1 / -1; } }
</style>
