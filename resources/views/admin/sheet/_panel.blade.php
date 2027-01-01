{{--
    The guest panel of the Daily Sheet (a right-hand drawer). Laid out as: who and what state they are in (header + alerts), the stay in one
    strip, THE BILL as an invoice-style card with the balance in colour, then tabs (Bill · Guests · Invoices · Manage · History), and a bar
    pinned to the bottom with the actions of the moment (Add charge · Record payment · Check out…). Every form here posts without leaving
    the page (_inplace-js) and the panel refreshes itself; Record payment, Refund, Split and the invoice email open as dialogs OVER it.
    The panel is fetched into the page, so it cannot carry scripts: the tabs and the bottom bar are driven by _panel-js.
--}}
@php
    use App\Models\Sheet\Stay;
    $me = auth()->user();
    $canEdit   = $me->canRoute('admin.sheet.stays.update');
    $canStatus = $me->canRoute('admin.sheet.stays.status');
    $canCharge = $me->canRoute('admin.sheet.charges.store');
    $canFact   = $me->canRoute('admin.sheet.factures.store');
    $canPay    = $me->canRoute('admin.sheet.payments.store');
    $canDelPay = $me->canRoute('admin.sheet.payments.destroy');
    $canEditPay = $me->canRoute('admin.sheet.payments.edit');   // "Edit payments" (opt-in)
    $canEditCoPay = $me->canRoute('admin.sheet.companies.payments.edit');
    $canRefund = $me->canRoute('admin.sheet.refunds.store');   // "Refund payments" (opt-in)
    $canSplit  = $me->canRoute('admin.sheet.payments.split');   // "Split payments between rooms" (opt-in)
    $canSend   = $me->canRoute('admin.sheet.stays.send-to-sheet') && $stay->status !== 'cancelled';   // Send this guest's row to the Google Sheet
    $canKeys   = !empty($canKeyCards);
    $canHist   = $canHistory ?? false;
    $canDelete = $me->canRoute('admin.sheet.stays.destroy');
    $companyLocked = $stay->company_id !== null && !$me->hasPermission('sheet', 'edit_company');   // adding a company is free; changing or clearing one needs sheet.edit_company
    $sendMode  = \App\Services\Sheet\PushQueue::mode();
    $st = Stay::STATES[$state];
    [$bg, $fg] = $stay->companyColor();
    $m = fn ($v) => number_format((float) $v, 2);
    $cur = fn ($v) => ((float) $v < 0 ? '−' : '') . $currency . number_format(abs((float) $v), 2);   // amount with the currency symbol
    $dt = fn ($c) => $c ? $c->format('d/m/Y') : '—';
    // "Recorded by Rita Admin · 18/12 16:40": who put a payment, refund or charge on the bill (the Google Sheet's own lines say so instead)
    $byLine = fn ($row, string $verb) => $row->from_sheet ? 'From the Google Sheet' : $verb . ' ' . ($row->creator ? 'by ' . $row->creator->name : 'by a user who has since been removed') . ($row->created_at ? ' · ' . \App\Services\Sheet\DayCloser::clock($row->created_at)->format('d/m H:i') : '');
    $plural = fn ($n, $one, $many = null) => $n . ' ' . ($n === 1 ? $one : ($many ?? $one . 's'));
    $isIn = $stay->status === 'in_house';
    $nights = $stay->status === 'checked_out';   // after check-out the days are nights (the check-out day is not charged)
    // Late check-out: leaving after the hotel's check-out time (Settings). Still a check-out; the room is freed the same way.
    $lateSt = \App\Models\Sheet\Status::key('room', 'latecheckout');
    $limit = \App\Services\Sheet\StayService::checkOutTime();
    $hotelToday = \App\Services\Sheet\DayCloser::clock()->toDateString();
    $hotelNow = \App\Services\Sheet\DayCloser::clock()->format('H:i');
    $lateNow = $isIn && \App\Services\Sheet\StayService::isLate(\App\Services\Sheet\DayCloser::clock()->startOfDay(), now());
    $leaveFig = $isIn ? $stay->figuresIfLeftOn(today()) : null;   // what the stay comes to once they have left (today)
    $leaveDue = $isIn ? $leaveFig['due'] : $fig['due'];            // what is still due once they have left
    $leftAt = $stay->checked_out_at ? \App\Services\Sheet\DayCloser::clock($stay->checked_out_at)->format('H:i') : null;
    $zero = (float) $fig['total'] == 0.0 && (float) $fig['paid'] == 0.0;
    $pay = $zero ? 'zero' : $fig['pay'];   // due | paid | credit | zero
    // the Payment status the ledger no longer has a column for: DUE / PAID from the amounts, or the label put on the guest (REFUND, ON HOLD...).
    // Nothing billed yet and no label = nothing to say (the balance block below says "Nothing billed yet").
    $payStatus = app(\App\Services\Sheet\SheetService::class)->payStatus(['stay' => $stay, 'fig' => $fig]);
    $showPayStatus = $stay->payment_status_id || !$zero;
    $paidShare = $fig['total'] > 0 ? min(100, max(0, (int) round($fig['paid'] / $fig['total'] * 100))) : 0;
    // The Stay box and the bill card show the whole planned stay when the controller sent it (a guest still in the house, the sheet on today):
    // $bf is what they show. Everything that moves money (the payment limit, the dock, check-out) keeps $fig, the stay up to the day looked at.
    $whole = $whole ?? null;
    $wholeEnd = $wholeEnd ?? null;
    $bf = $whole ?? $fig;
    $bZero = (float) $bf['total'] == 0.0 && (float) $bf['paid'] == 0.0;
    $bPay = $bZero ? 'zero' : $bf['pay'];   // due | paid | credit | zero, of the bill card
    $bShare = $bf['total'] > 0 ? min(100, max(0, (int) round($bf['paid'] / $bf['total'] * 100))) : 0;
    $unnamed = $stay->unnamed();
    $named = 1 + $stay->people->count();
    $nCharge = fn ($k) => $stay->charges->where('kind', $k)->count();
    $refundable = $canRefund && $stay->allocations->contains(fn ($a) => (float) $a->amount > 0);
    $who = $stay->guest_name . ' · room ' . $stay->room->number;
    $payJson = $canPay ? json_encode(['action' => route('admin.sheet.payments.store', $stay), 'ref' => $who, 'balance' => round(max(0, $fig['due']), 2), 'stay' => $stay->id, 'invoices' => app(\App\Services\StayBilling::class)->openInvoices($stay)->all()]) : null;
    $refundJson = $refundable ? json_encode(['config' => route('admin.sheet.refunds.config', $stay), 'action' => route('admin.sheet.refunds.store', $stay), 'ref' => $who, 'stay' => $stay->id]) : null;
    // What the check-out would come to for each date it can be back-dated to (the bottom bar's check-out form works it out as the date changes).
    $legs = [];
    if ($isIn && $canStatus) {
        for ($c = max($stay->arrival_date->copy()->startOfDay(), today()->copy()->subDays(120)); $c->lte(today()); $c->addDay()) {
            $x = $stay->figuresIfLeftOn($c->copy());
            $legs[$c->toDateString()] = ['d' => $x['days'], 'room' => $x['room'], 'due' => $x['due']];
        }
    }
    $now0 = $isIn ? $stay->figures(today()) : null;
    $lateToday = $lateNow && today()->toDateString() === $hotelToday;
    $showInvoices = $billing || $canFact;
    $showManage = $canEdit || $canMove || $canKeys || $canSend || $stay->moves->isNotEmpty();
    // the tabs, in order: [id, label, icon, count, count tone]
    $tabs = [['bill', 'Bill', 'receipt', $stay->charges->count() + $stay->allocations->count(), '']];
    $tabs[] = ['guests', 'Guests', 'people', $stay->pax, $unnamed ? 'amber' : ''];
    if ($showInvoices) { $tabs[] = ['paper', 'Invoices', 'receipt-cutoff', ($billing ? $billing['invoices']->count() : 0) + $stay->factures->count(), '']; }
    if ($showManage) { $tabs[] = ['manage', 'Manage', 'sliders', 0, '']; }
    if ($canHist) { $tabs[] = ['history', 'History', 'clock-history', $history->count(), '']; }
@endphp
<div class="cs cs-panel dx" data-dx data-stay="{{ $stay->id }}">
    <header class="dx-head">
        <div class="dx-crumb"><span>{{ $stay->room->building->name }} · {{ $stay->room->floor->heading() }}@if($canHist) · <a href="{{ route('admin.sheet.rooms.history', $stay->room) }}">Room history</a>@endif @if($me->canRoute('admin.engineering.report.create')) · <a href="{{ route('admin.engineering.report.create', ['room' => $stay->room_id]) }}" data-report-src="{{ route('admin.engineering.report.create', ['embed' => 1, 'room' => $stay->room_id]) }}"><i class="bi bi-tools"></i> Report a problem</a>@endif</span><button type="button" class="dx-x" data-bs-dismiss="offcanvas" aria-label="Close"><i class="bi bi-x-lg"></i></button></div>
        <div class="dx-id">@if($canHist)<a href="{{ route('admin.sheet.rooms.history', $stay->room) }}" class="dx-room" title="Room history: everyone who has stayed here">{{ $stay->room->number }}</a>@else<span class="dx-room">{{ $stay->room->number }}</span>@endif<span class="dx-name">{{ $stay->displayName() }}</span></div>
        <div class="dx-chips">
            @if($stay->company)<span class="dx-co" style="background:{{ $bg }};color:{{ $fg }};">{{ $stay->company->name }}</span>@else<span class="dx-chip grey">Individual</span>@endif
            @if($stay->status === 'reserved')
                @if($state === 'expected')<span class="dx-chip blue" title="Shown as {{ $st['label'] }} on the sheet"><i class="bi bi-box-arrow-in-right"></i>Arriving {{ $stay->arrival_date->isToday() ? 'today' : $dt($stay->arrival_date) }}</span>
                @else<span class="dx-chip red" title="Shown as {{ $st['label'] }} on the sheet"><i class="bi bi-exclamation-circle"></i>{{ $st['label'] }} · expected {{ $stay->arrival_date->format('d/m') }}</span>@endif
            @elseif($isIn)
                @php
                    // what the sheet's row says about this guest: the Rooms status (a label picked by hand wins) and, for a guest due out today, why
                    $rowNow = ['stay' => $stay, 'fig' => $fig, 'state' => $state, 'auto' => $stay->autoContinued($day)];
                    $rstNow = app(\App\Services\Sheet\SheetService::class)->roomStatus($rowNow);
                    $noteNow = $state === 'continue' ? app(\App\Services\Sheet\SheetService::class)->issue($rowNow, $day) : null;
                @endphp
                @if($state === 'departing')
                    <span class="dx-chip amber" title="Shown as {{ $st['label'] }} on the sheet"><i class="bi bi-box-arrow-right"></i>Check-out today · day {{ $fig['days'] }}</span>
                @else
                    <span class="dx-chip {{ $state === 'overdue' ? 'red' : 'navy' }}" title="Shown as {{ $st['label'] }} on the sheet"><span class="dot" style="color:{{ $state === 'overdue' ? '#B91C1C' : '#16A34A' }}"></span>{{ $state === 'overdue' ? 'Overdue to leave' : 'In house' }} · day {{ $fig['days'] }}</span>
                @endif
                @if($noteNow)<span class="dx-chip {{ $noteNow[0] === 'blue' ? 'blue' : 'amber' }}" title="{{ $noteNow[0] === 'blue' ? 'CONTINUE was picked by hand. The planned departure did not move, so the row shows OVERDUE tomorrow unless the date is changed.' : 'Still here after the check-out time and the grace, so the sheet shows CONTINUE by itself. The planned departure did not move.' }}"><i class="bi bi-hourglass-split"></i>{{ $noteNow[1] }}</span>@endif
                <span class="rs" style="{{ $rstNow->style() }}" title="Rooms status on the sheet">{{ $rstNow->name }}</span>
            @elseif($stay->status === 'cancelled')
                <span class="dx-chip grey">Cancelled</span>
            @else
                <span class="dx-chip grey" title="Shown as {{ $st['label'] }} on the sheet"><i class="bi bi-box-arrow-right"></i>Left {{ $stay->checked_out_on?->format('d/m') }} · {{ $plural($fig['days'], 'night') }}</span>
            @endif
            @if($showPayStatus)<span class="rs" style="{{ $payStatus->style() }}" title="Payment status"><i class="bi bi-cash-coin me-1"></i>{{ $payStatus->name }}</span>@endif
            @if($stay->status === 'checked_out' && $stay->late_checkout)<span class="rs" style="{{ $lateSt->style() }}" title="Checked out{{ $leftAt ? ' at ' . $leftAt : '' }}, after the {{ $limit }} check-out time. The room is free like after any check-out.">{{ $lateSt->name }}{{ $leftAt ? ' · ' . $leftAt : '' }}</span>@endif
            @foreach($stay->room->tags as $t)<span class="dx-chip" style="background:{{ $t->color }}14;color:{{ $t->color }};border-color:{{ $t->color }}55;"><i class="bi bi-tag"></i>{{ $t->name }}</span>@endforeach
        </div>
    </header>

    @if($syncWarning && in_array($stay->status, ['reserved', 'in_house'], true))
    <div class="dx-alert red"><i class="bi bi-exclamation-triangle-fill"></i><div><b>This guest's row was removed from the Google Sheet</b> without check-out information ({{ $syncWarning->raised_at->format('d/m/Y H:i') }})@if($syncWarning->editor_name); the sheet was last edited by {{ $syncWarning->editor_name }}@if($syncWarning->edited_at) at {{ $syncWarning->edited_at->format('H:i') }}@endif @endif. Check them out if they have left.</div>
        @if($isIn && $canStatus)<button type="button" class="dx-btn sm go" data-dx-open="out">Check out…</button>@endif</div>
    @endif
    @if($lateNow && !($syncWarning && in_array($stay->status, ['reserved', 'in_house'], true)))
    <div class="dx-alert amber"><i class="bi bi-alarm-fill"></i><div><b>It is {{ $hotelNow }}, after the {{ $limit }} check-out time.</b> If this guest leaves now it is recorded as a <b>late check-out</b>. The room is freed all the same and nothing extra is charged.</div></div>
    @endif

    {{-- The stay in one strip --}}
    <div class="dx-stay">
        <div><div class="l">Arrival</div><div class="v">{{ $dt($stay->arrival_date) }}</div><div class="s">{{ $stay->status === 'reserved' ? 'expected' : 'checked in' }}</div></div>
        <div><div class="l">Leaves</div>
            @if($stay->status === 'checked_out')<div class="v">{{ $dt($stay->checked_out_on) }}</div><div class="s">{{ $leftAt }}{{ $stay->late_checkout ? ' · after ' . $limit : '' }}</div>
            @elseif($stay->planned_departure)<div class="v">{{ $dt($stay->planned_departure) }}</div><div class="s">planned</div>
            @else<div class="v">Open</div><div class="s">no date set</div>@endif</div>
        <div><div class="l">Stay</div>
            @if($stay->status === 'reserved')<div class="v">—</div><div class="s">billing starts on arrival</div>
            @elseif($nights)<div class="v">{{ $plural($fig['days'], 'night') }}</div><div class="s">the check-out day is not charged</div>
            @elseif($whole)<div class="v">{{ $plural($whole['days'], 'night') }}</div><div class="s">planned to {{ $dt($wholeEnd) }} · {{ $plural($fig['days'], 'day') }} so far</div>
            @else<div class="v">{{ $plural($fig['days'], 'day') }}</div><div class="s">so far{{ $leaveFig ? ' · leaving today = ' . $plural($leaveFig['days'], 'night') : '' }}</div>@endif</div>
        <div><div class="l">Rate</div><div class="v num">{{ $cur($stay->rate) }}</div><div class="s">a night</div></div>
        <div><div class="l">Guests</div><div class="v">{{ $stay->pax }}</div><div class="s">@if($unnamed)<span style="color:var(--amb);font-weight:700;">{{ $unnamed }} not named</span>@else all named @endif</div></div>
    </div>

    {{-- The bill: lines on the left, the balance in colour on the right --}}
    <section class="dx-bill" data-focus="bill">
        <div class="l">
            <div class="dx-cap"><span>The bill</span><span class="asof">figures as of {{ $day->format('d/m/Y') }}@if($whole) · the whole stay, to {{ $dt($wholeEnd) }}@endif</span></div>
            <div class="dx-ln"><span class="n">Room <small>{{ $stay->status === 'reserved' ? 'starts on arrival' : $bf['days'] . ' ' . ($nights || $whole ? 'nights' : 'days') . ' × ' . $cur($stay->rate) }}</small></span><span class="a num">{{ $cur($bf['room']) }}</span></div>
            @foreach(['resto' => 'Restaurant', 'laundry' => 'Laundry', 'other' => 'Other'] as $k => $label)
            <div class="dx-ln"><span class="n">{{ $label }}@if($nCharge($k)) <small>{{ $plural($nCharge($k), 'charge') }}</small>@endif @if($canCharge)<button type="button" class="dx-plus" title="Add a {{ strtolower($label) }} charge" aria-label="Add a {{ strtolower($label) }} charge" data-dx-charge="{{ $k }}"><i class="bi bi-plus-lg"></i></button>@endif</span><span class="a num{{ (float) $bf[$k] == 0.0 ? ' zero' : '' }}">{{ $cur($bf[$k]) }}</span></div>
            @endforeach
            <div class="dx-ln tot"><span class="n">Total billed @if($whole)<small>whole stay</small>@endif</span><span class="a num">{{ $currency }}{{ $m($bf['total']) }}</span></div>
            <div class="dx-ln paid"><span class="n"><i class="bi bi-cash-coin"></i> Paid <small>{{ $plural($stay->allocations->count(), 'payment') }}</small></span><span class="a num">{{ (float) $bf['paid'] != 0.0 ? '− ' : '' }}{{ $currency }}{{ $m(abs($bf['paid'])) }}</span></div>
        </div>
        @if($bPay === 'due')
        <div class="r due dx-bal"><div class="k">Amount due</div><div class="v">{{ $currency }}{{ $m($bf['due']) }}</div><div class="s">{{ $bf['paid'] > 0 ? 'Paid ' . $currency . $m($bf['paid']) . ' of ' . $currency . $m($bf['total']) : 'Nothing paid yet' }}</div>@if($whole && abs($fig['due'] - $bf['due']) > 0.004)<div class="s" title="Due for the nights up to {{ $day->format('d/m/Y') }}. The rest is for nights still to come: a payment can cover the nights so far.">{{ $currency }}{{ $m(max(0, $fig['due'])) }} of it due so far</div>@endif<div class="dx-meter"><i style="width:{{ $bShare }}%"></i></div>@if($refundJson)<button type="button" class="dx-link" data-refund="{{ $refundJson }}">Refund…</button>@endif</div>
        @elseif($bPay === 'credit')
        <div class="r credit dx-bal"><div class="k">In credit</div><div class="v">{{ $currency }}{{ $m(abs($bf['due'])) }}</div><div class="s">{{ $stay->status === 'reserved' ? 'Paid ahead, before arrival.' : ($whole ? 'They have paid more than the whole planned stay comes to.' : 'They have paid more than the bill so far.') }}</div>@if($refundJson)<button type="button" class="dx-link" data-refund="{{ $refundJson }}">Refund…</button>@endif</div>
        @elseif($bPay === 'zero')
        <div class="r zero dx-bal"><div class="k" style="color:var(--t2)">Balance</div><div class="v" style="color:var(--t2)">{{ $currency }}0.00</div><div class="s">Nothing billed yet.</div></div>
        @else
        <div class="r paid dx-bal"><div class="k">Settled</div><div class="v">{{ $currency }}0.00</div><div class="s"><i class="bi bi-check-circle-fill"></i> Paid in full</div><div class="dx-meter"><i style="width:100%"></i></div>@if($refundJson)<button type="button" class="dx-link" data-refund="{{ $refundJson }}">Refund…</button>@endif</div>
        @endif
    </section>

    <nav class="dx-tabs" role="tablist" aria-label="Sections of this stay">
        @foreach($tabs as $i => [$id, $label, $icon, $n, $tone])
        <button type="button" role="tab" class="dx-tab{{ $i === 0 ? ' on' : '' }}" data-dx-tab="{{ $id }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}">{{ $label }}@if($n)<span class="n {{ $tone }}">{{ $n }}</span>@endif</button>
        @endforeach
    </nav>

    <div class="dx-panes">
        {{-- ============ BILL: charges and payments ============ --}}
        <div class="dx-pane" data-dx-pane="bill">
            <div data-focus="charge">
                <div class="dx-h"><div class="t"><i class="bi bi-receipt"></i>Restaurant, laundry &amp; other <span class="c">{{ $stay->charges->count() }}</span></div><div class="sub num">{{ $cur($fig['charges']) }}</div>@if($canCharge)<div class="btn-r"><button type="button" class="dx-btn sm" data-dx-open="charge"><i class="bi bi-plus-lg"></i>Add charge</button></div>@endif</div>
                @if($stay->charges->isNotEmpty())
                <div class="dx-list">
                    @foreach($stay->charges->sortByDesc('charged_on') as $c)
                    <div class="dx-row">
                        <span class="dx-kind">{{ Stay::KINDS[$c->kind]['short'] }}</span>
                        <span class="d">{{ $c->charged_on->format('d/m') }}</span>
                        <span class="t">{{ $c->description }}<small class="dx-by">{{ $byLine($c, 'Added') }}</small></span>
                        <span class="a num">{{ $cur($c->amount) }}</span>
                        @if($canCharge)<form method="POST" action="{{ route('admin.sheet.charges.destroy', $c) }}" data-confirm="Remove this {{ $m($c->amount) }} charge?">@csrf @method('DELETE')<input type="hidden" name="_back" value="{{ $back }}"><button class="dx-ic del" title="Remove this charge" aria-label="Remove charge"><i class="bi bi-x-lg"></i></button></form>@endif
                    </div>
                    @endforeach
                </div>
                @else
                <div class="dx-empty">Nothing charged yet. Restaurant, laundry and other charges you add appear on the bill above.</div>
                @endif
                @if($canEdit)<div class="sm muted dx-hint"><i class="bi bi-info-circle"></i> The room line is worked out from the dates and the rate. Change them under <button type="button" class="dx-link" data-dx-goto="manage" data-dx-sub="cpEdit">Manage → Edit stay details</button>.</div>@endif
            </div>

            <div class="dx-gap"></div>

            <div data-focus="payment">
                <div class="dx-h"><div class="t"><i class="bi bi-cash-coin"></i>Payments <span class="c">{{ $stay->allocations->count() }}</span></div><div class="sub num" style="color:var(--grn)">{{ $currency }}{{ $m($fig['paid']) }}</div>
                    <div class="btn-r">@if($refundJson)<button type="button" class="dx-btn sm" data-refund="{{ $refundJson }}"><i class="bi bi-arrow-return-left"></i>Refund</button>@endif @if($payJson)<button type="button" class="dx-btn sm gold" data-pay="{{ $payJson }}"><i class="bi bi-cash-coin"></i>Record payment</button>@endif</div></div>
                @php $payRows = $stay->allocations->filter(fn ($a) => $a->payment)->sortByDesc(fn ($a) => $a->payment->paid_on); @endphp
                @if($payRows->isNotEmpty())
                <div class="dx-list">
                    @foreach($payRows as $a)
                    @php $p = $a->payment; $with = !$p->isRefund() && !$p->company_id ? $p->allocations->where('stay_id', '!=', $stay->id)->sortBy('id') : collect(); @endphp   {{-- the other rooms that hold a share of this same payment --}}
                    <div class="dx-row">
                        @if($p->isRefund())<span class="dx-kind purple"><i class="bi bi-arrow-return-left"></i>Refund</span>@else<span class="dx-kind green">{{ $p->methodLabel() }}</span>@endif
                        <span class="d">{{ $p->paid_on->format('d/m') }}</span>
                        <span class="t">{{ $p->isRefund() ? collect([$p->methodLabel(), $p->reference !== 'Refund' ? $p->reference : null, $p->account_holder ? 'to ' . $p->account_holder : null, $p->notes])->filter()->implode(' · ') : collect([$p->reference, $p->bank_name])->filter()->unique()->implode(' · ') }}<small class="dx-by">{{ $byLine($p, $p->isRefund() ? 'Refund recorded' : 'Recorded') }}</small>@if($p->isRefund() && $p->refund?->received_by)<small>Received by {{ $p->refund->received_by }}@if($p->refund->signature) · signed @endif</small>@if($p->refund->signature)<img class="cp-sig" src="{{ $p->refund->signature }}" alt="Signature of {{ $p->refund->received_by }}">@endif @endif @if($p->hasProof()) <a href="{{ route('admin.sheet.payments.proof', $p) }}" target="_blank" rel="noopener" title="Open the proof of payment"><i class="bi bi-paperclip"></i></a>@endif @if($p->company_id) <small>company payment {{ $currency }}{{ $m($p->amount) }}</small>@endif @if($with->isNotEmpty()) <small title="One payment, one voucher: this room holds {{ $cur($a->amount) }} of it"><i class="bi bi-diagram-2"></i> share of {{ $currency }}{{ $m($p->amount) }}, with {{ $with->map(fn ($x) => 'room ' . ($x->stay->room->number ?? '?') . ' ' . $cur($x->amount))->implode(', ') }}</small>@endif</span>
                        <span class="a num {{ $p->isRefund() ? 'out' : 'in' }}">{{ $cur($a->amount) }}</span>
                        @if($canSplit && \App\Services\Sheet\PaymentSplits::canSplit($p))<button type="button" class="dx-ic sp" data-split="{{ json_encode(['config' => route('admin.sheet.payments.split-config', $p), 'ref' => $who, 'stay' => $stay->id]) }}" title="Share this payment with other rooms" aria-label="Share this payment with other rooms"><i class="bi bi-diagram-2"></i></button>@endif
                        @if(!$p->isRefund() && ($p->company_id ? $canEditCoPay : $canEditPay))<a class="dx-ic" href="{{ $p->company_id ? route('admin.sheet.companies.payments.edit', [$p->company_id, $p]) : route('admin.sheet.payments.edit', [$p, '_back' => $back, '_stay' => $stay->id]) }}" title="Edit this payment" aria-label="Edit payment"><i class="bi bi-pencil"></i></a>@endif
                        @if($canDelPay)<form method="POST" action="{{ route('admin.sheet.payments.destroy', $p) }}" data-confirm="{{ $p->isRefund() ? 'Remove this refund? The money counts as paid again.' : ($with->isNotEmpty() ? 'Remove this payment of ' . $currency . $m($p->amount) . '? It is shared with ' . $with->map(fn ($x) => 'room ' . ($x->stay->room->number ?? '?') . ' (' . $currency . $m($x->amount) . ')')->implode(', ') . ', so it comes off ' . ($with->count() > 1 ? 'those rooms' : 'that room') . ' too.' : 'Remove this payment' . ($p->company_id ? ' of ' . $currency . $m($p->amount) . ' for the whole company (all its stays)' : '') . '?') }}">@csrf @method('DELETE')<input type="hidden" name="_back" value="{{ $back }}"><button class="dx-ic del" title="Remove this payment" aria-label="Remove payment"><i class="bi bi-x-lg"></i></button></form>@endif
                    </div>
                    @endforeach
                </div>
                @else
                <div class="dx-empty">No payment yet.</div>
                @endif
            </div>
        </div>

        {{-- ============ GUESTS ============ --}}
        <div class="dx-pane" data-dx-pane="guests" hidden>
            @include('admin.sheet._panel-people')
        </div>

        {{-- ============ INVOICES AND FACTURES ============ --}}
        @if($showInvoices)
        <div class="dx-pane" data-dx-pane="paper" hidden>
            @if($billing)
                @include('admin.sheet._panel-invoices')
                <div class="dx-gap"></div>
            @endif
            @if($canFact)
            <div data-focus="facture">
                <div class="dx-h"><div class="t"><i class="bi bi-file-earmark-text"></i>Factures <span class="c">{{ $stay->factures->count() }}</span></div></div>
                @if($stay->factures->isNotEmpty())
                <div class="dx-list">
                    @foreach($stay->factures as $fa)
                    <div class="dx-row">
                        <span class="dx-kind navy">#{{ $fa->number }}</span>
                        <span class="d">{{ $fa->issued_on?->format('d/m') }}</span>
                        <span class="t">{{ $fa->note }}</span>
                        <span class="a num">{{ $fa->amount !== null ? $cur($fa->amount) : '' }}</span>
                        <form method="POST" action="{{ route('admin.sheet.factures.destroy', $fa) }}" data-confirm="Remove facture {{ $fa->number }}?">@csrf @method('DELETE')<input type="hidden" name="_back" value="{{ $back }}"><button class="dx-ic del" title="Remove this facture number" aria-label="Remove facture"><i class="bi bi-x-lg"></i></button></form>
                    </div>
                    @endforeach
                </div>
                @else
                <div class="dx-empty">No facture number yet. These are the reference numbers the client's own Excel sheet carries.</div>
                @endif
                <details class="dx-add">
                    <summary class="dx-btn"><i class="bi bi-plus-lg"></i>Add a facture</summary>
                    <form method="POST" action="{{ route('admin.sheet.factures.store', $stay) }}" class="cp-form">
                        @csrf<input type="hidden" name="_back" value="{{ $back }}">
                        <div class="cp-add-t">Add a facture</div>
                        <div class="cp-f c4"><label class="cs-l">Facture no.</label><input type="text" name="number" class="form-control" required maxlength="60"></div>
                        <div class="cp-f c4"><label class="cs-l">Amount <span class="cs-muted fw-normal">(optional)</span></label><div class="input-group"><span class="input-group-text">{{ $currency }}</span><input type="number" step="0.01" min="0" name="amount" class="form-control" placeholder="0.00"></div></div>
                        <div class="cp-f c4"><label class="cs-l">Issued on</label><input type="date" name="issued_on" value="{{ today()->toDateString() }}" class="form-control"></div>
                        <div class="cp-f c8"><label class="cs-l">Note <span class="cs-muted fw-normal">(optional)</span></label><input type="text" name="note" class="form-control" placeholder="e.g. extra pax from 17/07" maxlength="255"></div>
                        <div class="cp-f c4 end"><button class="cs-btn gold w-100 justify-content-center"><i class="bi bi-plus-lg"></i>Add facture</button></div>
                    </form>
                </details>
            </div>
            @endif
        </div>
        @endif

        {{-- ============ MANAGE: edit, move, door card, Google Sheet, remove ============ --}}
        @if($showManage)
        <div class="dx-pane" data-dx-pane="manage" hidden>
            @if($canEdit)
            <details class="dx-act" id="cpEdit">
                <summary class="hd"><span class="ico"><i class="bi bi-pencil"></i></span><span class="tt"><b>Edit stay details</b><span>Name, contact, company, dates, rate, notes. Changing the rate or the dates recalculates the whole stay.</span></span><i class="bi bi-chevron-down ch"></i></summary>
                <div class="bd">
                <form method="POST" action="{{ route('admin.sheet.stays.update', $stay) }}" class="cp-form cp-edit-form" data-guest-form data-edit="1" data-lookup="{{ route('admin.sheet.guests.lookup') }}" data-except="{{ $stay->guest_id }}">
                    @csrf @method('PUT')<input type="hidden" name="_back" value="{{ $back }}">
                    @include('admin.sheet._guest-fields', ['grid' => 'cp', 'gf' => [
                        'initials' => $stay->guest_initials, 'name' => old('guest_name', $stay->guest_name),
                        'email' => \App\Support\Contact::inputValue(old('email'), $stay->guest_email), 'emailPh' => \App\Support\Contact::placeholder($stay->guest_email, 'name@example.com'),
                        'phone' => \App\Support\Contact::inputValue(old('phone'), $stay->guest_phone), 'phonePh' => \App\Support\Contact::placeholder($stay->guest_phone, '+243 …'),
                        'requests' => old('special_requests', $stay->special_requests)]])
                    <div class="cp-f c8"><label class="cs-l">Company</label><select name="company_id" class="form-select" @disabled($companyLocked)><option value="">Individual (no company)</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected($stay->company_id == $c->id)>{{ $c->name }}</option>@endforeach</select>@if($companyLocked)<div class="cs-small cs-muted mt-1">Changing or removing a company needs the “Change or remove a guest's company” permission.</div>@endif</div>
                    <div class="cp-f c4"><label class="cs-l">Guests</label><input type="number" name="pax" min="1" max="20" class="form-control" value="{{ $stay->pax }}" required></div>
                    <div class="cp-f c12"><label class="cs-l">Room</label>
                        <div class="cp-roomrow"><b>{{ $stay->room->building->name }} · {{ $stay->room->floor->heading() }} · Room {{ $stay->room->number }}</b>
                            @if($canMove)<button type="button" class="cs-btn sm" data-dx-goto="manage" data-dx-sub="cpMove"><i class="bi bi-arrow-left-right"></i>Move to another room</button>@else<span class="cs-small cs-muted">The room is changed with “Move to another room”.</span>@endif
                        </div></div>
                    <div class="cp-f c4"><label class="cs-l">Arrival</label><input type="date" name="arrival_date" class="form-control" value="{{ $stay->arrival_date->toDateString() }}" required></div>
                    <div class="cp-f c4"><label class="cs-l">Planned departure</label><input type="date" name="planned_departure" class="form-control" value="{{ $stay->planned_departure?->toDateString() }}"></div>
                    <div class="cp-f c4"><label class="cs-l">Rate per night</label><div class="input-group"><span class="input-group-text">{{ $currency }}</span><input type="number" step="0.01" min="0" name="rate" class="form-control" value="{{ $stay->rate }}" required></div></div>
                    <div class="cp-f c12"><label class="cs-l">Notes</label><input name="notes" class="form-control" value="{{ $stay->notes }}" maxlength="500"></div>
                    <div class="cp-f c12 cs-small cs-muted" style="margin-top:-4px;"><i class="bi bi-info-circle me-1"></i>Changing the rate or the dates recalculates the whole stay.</div>
                    <div class="cp-f c12"><button class="cs-btn gold"><i class="bi bi-check-lg"></i>Save changes</button></div>
                </form>
                </div>
            </details>
            @endif

            @if($canMove)
            <details class="dx-act" id="cpMove">
                <summary class="hd"><span class="ico"><i class="bi bi-arrow-left-right"></i></span><span class="tt"><b>Move to another room</b><span>The stay continues: days, charges and payments stay as they are; the old room is free from the move date.</span></span><i class="bi bi-chevron-down ch"></i></summary>
                <div class="bd">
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
                </div>
            </details>
            @endif

            {{-- "Card issued": nothing is looked up with the panel; the button fetches it (DoorCardController@keyCards) the first time it is pressed. --}}
            @if($canKeys)
            <div class="dx-act">
                <div class="hd static"><span class="ico"><i class="bi bi-key"></i></span><span class="tt"><b>Door key card</b><span>When this room's key card was made, and by whom.</span></span>
                    <button type="button" class="cs-btn" aria-expanded="false" aria-controls="cpKeyCard" data-key-cards="{{ route('admin.sheet.stays.key-cards', $stay) }}" onclick="var b=this,box=document.getElementById('cpKeyCard');box.hidden=!box.hidden;b.setAttribute('aria-expanded', String(!box.hidden));b.classList.toggle('dark', !box.hidden);if(!box.hidden&&!box.dataset.done){box.innerHTML='<div class=&quot;cs-small cs-muted&quot;>Loading…</div>';fetch(b.dataset.keyCards,{headers:{'X-Requested-With':'XMLHttpRequest'},credentials:'same-origin'}).then(function(r){if(!r.ok)throw 0;return r.text();}).then(function(h){box.innerHTML=h;box.dataset.done='1';}).catch(function(){box.innerHTML='<div class=&quot;cs-small&quot; style=&quot;color:#B91C1C&quot;>The card details could not be loaded. Close and open again.</div>';});}"><i class="bi bi-key"></i>Card issued</button></div>
                <div id="cpKeyCard" class="cp-keycard bd" hidden></div>
            </div>
            @endif

            @if($canSend)
            <div class="dx-act{{ $sendMode === 'off' ? ' dis' : '' }}">
                <div class="hd static"><span class="ico"><i class="bi bi-cloud-upload"></i></span><span class="tt"><b>{{ $sendMode === 'preview' ? 'Preview send to Google Sheet' : 'Send to Google Sheet' }}</b>
                    <span>@if($sendMode === 'off'){{ \App\Services\Sheet\GoogleSheetFetcher::enabled() ? 'Sending to the Google Sheet is switched off. Switch it on to Preview or On under Client Sheet → Excel data → Send changes to the Google Sheet.' : 'Google Sheet sync is switched off on this computer (SHEET_SYNC_ENABLED in .env).' }}@else{{ $sendMode === 'preview' ? 'Preview: lists what would be written, nothing is sent.' : 'Writes this guest\'s row and replaces what the sheet shows for room ' . $stay->room->number . '.' }}@endif</span></span>
                    @if($sendMode !== 'off')
                        <form method="POST" action="{{ route('admin.sheet.stays.send-to-sheet', $stay) }}" class="m-0" data-confirm="{{ $sendMode === 'preview' ? 'Preview what would be sent for ' . $stay->guest_name . ' (room ' . $stay->room->number . ')? Nothing is written to the Google Sheet in Preview.' : 'Send ' . $stay->guest_name . ' (room ' . $stay->room->number . ') to the Google Sheet? This replaces what the sheet shows for room ' . $stay->room->number . ' with this guest.' }}">@csrf<input type="hidden" name="_back" value="{{ $back }}"><button class="cs-btn"><i class="bi bi-cloud-upload"></i>{{ $sendMode === 'preview' ? 'Preview send' : 'Send now' }}</button></form>
                    @else
                        <button type="button" class="cs-btn" disabled><i class="bi bi-cloud-upload"></i>Send to Google Sheet</button>
                    @endif</div>
            </div>
            @endif

            @if($stay->moves->isNotEmpty())
            <div data-focus="moves" style="margin-top:18px;">
                <div class="dx-h"><div class="t"><i class="bi bi-arrow-left-right"></i>Room moves <span class="c">{{ $stay->moves->count() }}</span></div></div>
                <div class="dx-list">
                    @foreach($stay->moves->sortByDesc('id') as $mv)
                    <div class="dx-row" style="align-items:flex-start;"><span class="d">{{ $mv->moved_on->format('d/m') }}</span><span class="t"><b>{{ $mv->from_label }}</b> <i class="bi bi-arrow-right mx-1"></i> <b>{{ $mv->to_label }}</b><small>{{ $mv->reason }} · {{ $mv->user->name ?? 'staff' }}</small></span></div>
                    @endforeach
                </div>
            </div>
            @endif

            @if($canEdit && $canDelete)
            <div class="dx-act danger" style="margin-top:18px;">
                <div class="hd static"><span class="ico"><i class="bi bi-trash"></i></span><span class="tt"><b>Remove this stay</b><span>Only possible while it has no charges, payments, factures or invoices.</span></span>
                    <form method="POST" action="{{ route('admin.sheet.stays.destroy', $stay) }}" class="m-0" data-confirm="Remove the stay of {{ $stay->guest_name }}? Only possible while it has no charges, payments, factures or invoices.">@csrf @method('DELETE')<input type="hidden" name="_back" value="{{ $back }}"><button class="cs-btn danger"><i class="bi bi-trash"></i>Remove this stay</button></form></div>
            </div>
            @endif
        </div>
        @endif

        {{-- ============ HISTORY ============ --}}
        @if($canHist)
        <div class="dx-pane" data-dx-pane="history" id="cpHistory" hidden>
            <div class="dx-h"><div class="t"><i class="bi bi-clock-history"></i>What happened on this stay <span class="c" data-history-count>{{ $history->count() }}</span></div></div>
            @forelse($history as $h)
                @if($loop->first)<div class="dx-tl">@endif
                <div class="dx-ev {{ $h['tone'] }}"><div class="w">{{ $h['at']?->format('d/m H:i') }} · {{ $h['source'] === 'app' ? 'by ' . $h['by'] : $h['by'] }}</div>
                    <div class="x"><span class="dx-kind {{ in_array($h['tone'], ['green', 'red', 'amber', 'purple', 'navy'], true) ? $h['tone'] : '' }}">{{ $h['label'] }}</span> {{ $h['text'] }}
                    @foreach($h['details'] as $line)<div class="sm muted">{{ $line }}</div>@endforeach</div></div>
                @if($loop->last)</div>@endif
            @empty
                <div class="dx-empty">Nothing has been recorded for this guest yet. What people do in the app, and what the Google Sheet changes, is listed here from now on.</div>
            @endforelse
            @canroute('admin.history.index')
            <div class="sm" style="padding:6px 0 0;"><a href="{{ route('admin.history.index', ['subject_type' => \App\Models\Sheet\Stay::class, 'subject_id' => $stay->id]) }}" class="dx-link">Open in History</a></div>
            @endcanroute
        </div>
        @endif
    </div>

    {{-- ============ THE BAR: what you can do right now, always in view ============ --}}
    @php
        $barSay = match (true) {
            $stay->status === 'reserved' => [$stay->arrival_date->isToday() ? 'Arrives today' : 'Expected ' . $stay->arrival_date->format('d/m'), $stay->pax . ' ' . ($stay->pax === 1 ? 'guest' : 'guests') . ' · ' . $cur($stay->rate) . ' a night' . ((float) $fig['paid'] > 0 ? ' · ' . $cur($fig['paid']) . ' paid ahead' : '')],
            $isIn => $pay === 'due' ? [$cur($fig['due']) . ' still to collect', 'Collect it before check-out'] : ($pay === 'credit' ? ['In credit ' . $cur(abs($fig['due'])), 'Paid more than the bill so far'] : ['Paid in full', 'Ready to check out']),
            $stay->status === 'checked_out' => [$pay === 'due' ? $cur($fig['due']) . ' left owing' : ($pay === 'credit' ? 'In credit ' . $cur(abs($fig['due'])) : 'Left and settled'), 'Checked out ' . $stay->checked_out_on?->format('d/m') . ($leftAt ? ' at ' . $leftAt : '') . ($stay->late_checkout ? ' · late check-out' : '')],
            default => ['Cancelled', 'This stay was cancelled'],
        };
    @endphp
    <div class="dx-dock {{ $pay === 'zero' ? 'neutral' : $pay }}">
        @if($canCharge && $stay->status !== 'cancelled')
        <div class="dx-panel" data-dx-panel="charge" hidden>
            <form method="POST" action="{{ route('admin.sheet.charges.store', $stay) }}">
                @csrf<input type="hidden" name="_back" value="{{ $back }}">
                <div class="ph"><b>Add a charge <span class="muted">· {{ $who }}</span></b><button type="button" class="dx-x" data-dx-close aria-label="Close"><i class="bi bi-x-lg"></i></button></div>
                <div class="dx-form">
                    <div class="dx-f c12"><label>Type</label><div class="dx-seg">@foreach(Stay::KINDS as $k => $v)<label><input type="radio" name="kind" value="{{ $k }}" @checked($loop->first)><span><i class="bi {{ $v['icon'] }}"></i>{{ $v['label'] }}</span></label>@endforeach</div></div>
                    <div class="dx-f c4"><label for="dxChAmt">Amount</label><div class="input-group"><span class="input-group-text">{{ $currency }}</span><input id="dxChAmt" type="number" step="0.01" min="0.01" name="amount" class="form-control" placeholder="0.00" required></div></div>
                    <div class="dx-f c4"><label for="dxChOn">Date</label><input id="dxChOn" type="date" name="charged_on" value="{{ today()->toDateString() }}" class="form-control" required></div>
                    <div class="dx-f c4"><label for="dxChWhat">What for <small>(optional)</small></label><input id="dxChWhat" type="text" name="description" class="form-control" placeholder="e.g. dinner for two" maxlength="200"></div>
                </div>
                <div class="dx-btns"><button type="button" class="dx-btn" data-dx-close>Cancel</button><button class="dx-btn gold"><i class="bi bi-plus-lg"></i>Add charge</button></div>
            </form>
        </div>
        @endif

        @if($isIn && $canStatus)
        <div class="dx-panel out" data-dx-panel="out" hidden>
            <form method="POST" action="{{ route('admin.sheet.stays.check-out', $stay) }}" data-dx-out data-legs="{{ json_encode($legs) }}" data-arrival="{{ $stay->arrival_date->toDateString() }}" data-arrival-label="{{ $stay->arrival_date->format('d/m') }}" data-today="{{ today()->toDateString() }}" data-late="{{ $lateToday ? 1 : 0 }}" data-hotel-now="{{ $hotelNow }}" data-limit="{{ $limit }}" data-currency="{{ $currency }}" data-room="{{ $stay->room->number }}" data-days-now="{{ $now0['days'] }}" data-room-now="{{ $now0['room'] }}" data-rate="{{ (float) $stay->rate }}">
                @csrf<input type="hidden" name="_back" value="{{ $back }}">
                <div class="ph"><b>Check out {{ $stay->displayName() }}</b><button type="button" class="dx-x" data-dx-close aria-label="Close"><i class="bi bi-x-lg"></i></button></div>
                <div class="dx-datebar"><label class="dx-lab" for="dxOutDate">Check-out date</label><input id="dxOutDate" type="date" name="date" value="{{ today()->toDateString() }}" min="{{ $stay->arrival_date->toDateString() }}" max="{{ today()->toDateString() }}" class="form-control" aria-label="Check-out date"><span class="rs" data-late-now style="{{ $lateSt->style() }}{{ $lateToday ? '' : 'display:none;' }}" title="It is past the {{ $limit }} check-out time, so this is recorded as a late check-out. The room is freed all the same.">{{ $lateSt->name }}</span><span class="sm muted">Change it only to back-date.</span></div>
                <div class="dx-lab dx-cap2">What happens when you confirm</div>
                <ul class="dx-will" data-dx-will>
                    @php $nt = $leaveFig['days']; @endphp
                    <li><i class="bi bi-moon-stars"></i><div>Charged as <b>{{ $plural($nt, 'night') }}</b> ({{ $stay->arrival_date->format('d/m') }} → {{ today()->format('d/m') }}). The check-out day is not charged{{ $now0['days'] !== $nt ? ', so the room line moves from ' . $plural($now0['days'], 'day') . ' to ' . $plural($nt, 'night') : '' }}.</div><span class="fig">{{ $now0['room'] != $leaveFig['room'] ? $cur($now0['room']) . ' → ' : '' }}{{ $cur($leaveFig['room']) }}</span></li>
                    @if($lateToday)<li class="warn"><i class="bi bi-alarm-fill"></i><div>Recorded as a <b>late check-out</b>: it is {{ $hotelNow }}, after the {{ $limit }} check-out time. Nothing extra is charged.</div></li>@endif
                    @if($leaveDue > 0.004)<li class="bad"><i class="bi bi-exclamation-octagon-fill"></i><div><b>{{ $cur($leaveDue) }} is still due</b> after they leave. Record the payment first if they are paying now.</div><span class="fig" style="color:var(--red)">{{ $cur($leaveDue) }}</span></li>
                    @elseif($leaveDue < -0.004)<li class="good"><i class="bi bi-check-circle-fill"></i><div>Nothing due. They will be <b>in credit by {{ $cur(abs($leaveDue)) }}</b> (they paid ahead of the nights now billed).</div><span class="fig" style="color:var(--blu)">{{ $cur(abs($leaveDue)) }}</span></li>
                    @else<li class="good"><i class="bi bi-check-circle-fill"></i><div>Everything is paid. Nothing due.</div></li>@endif
                    <li><i class="bi bi-door-open"></i><div>Room {{ $stay->room->number }} becomes empty and the guest is listed under <b>Check-out</b> today.</div></li>
                </ul>
                <div class="dx-btns"><button type="button" class="dx-btn" data-dx-close>Cancel</button>
                    <button class="dx-btn {{ $leaveDue > 0.004 ? 'red' : 'dark' }}" data-dx-confirm><i class="bi bi-box-arrow-right"></i><span>{{ $leaveDue > 0.004 ? 'Check out with ' . $cur($leaveDue) . ' unpaid' : 'Confirm check-out' }}</span></button></div>
            </form>
        </div>
        @endif

        <div class="dx-bar {{ $pay === 'zero' ? 'neutral' : $pay }}">
            <div class="say"><b>{{ $barSay[0] }}</b><span>{{ $barSay[1] }}</span></div>
            @if($stay->status === 'reserved')
                @if($payJson)<button type="button" class="dx-btn" data-pay="{{ $payJson }}"><i class="bi bi-cash-coin"></i>Record payment</button>@endif
                @if($canStatus)<form method="POST" action="{{ route('admin.sheet.stays.check-in', $stay) }}" class="m-0">@csrf<input type="hidden" name="_back" value="{{ $back }}"><button class="dx-btn gold"><i class="bi bi-box-arrow-in-right"></i>Guest has arrived</button></form>@endif
            @elseif($stay->status !== 'cancelled')
                @if($canCharge)<button type="button" class="dx-btn" data-dx-open="charge"><i class="bi bi-plus-lg"></i>Add charge</button>@endif
                @if($payJson)<button type="button" class="dx-btn {{ $pay === 'due' ? 'gold' : '' }}" data-pay="{{ $payJson }}"><i class="bi bi-cash-coin"></i>Record payment</button>@endif
                @if($canStatus && $isIn)<button type="button" class="dx-btn {{ $pay === 'due' ? '' : 'dark' }}" data-dx-open="out"><i class="bi bi-box-arrow-right"></i>Check out…</button>
                @elseif($canStatus)<form method="POST" action="{{ route('admin.sheet.stays.reopen', $stay) }}" class="m-0" data-confirm="Put {{ $stay->guest_name }} back in the house?">@csrf<input type="hidden" name="_back" value="{{ $back }}"><button class="dx-btn"><i class="bi bi-arrow-counterclockwise"></i>Undo check-out</button></form>@endif
            @endif
        </div>
    </div>
</div>
@include('admin.sheet._panel-style')
