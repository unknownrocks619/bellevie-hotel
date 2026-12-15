@php
    use App\Models\Sheet\Stay;
    $me = auth()->user();
    $canEdit   = $me->canRoute('admin.sheet.stays.update');
    $canStatus = $me->canRoute('admin.sheet.stays.status');
    $canCharge = $me->canRoute('admin.sheet.charges.store');
    $canFact   = $me->canRoute('admin.sheet.factures.store');
    $canPay    = $me->canRoute('admin.sheet.payments.store');
    $canDelPay = $me->canRoute('admin.sheet.payments.destroy');
    $st = Stay::STATES[$state];
    [$bg, $fg] = $stay->companyColor();
    $m = fn ($v) => number_format((float) $v, 2);
    $dt = fn ($c) => $c ? $c->format('d/m/Y') : '—';
@endphp
<div class="cs cs-panel">
    <div class="cp-head">
        <div style="min-width:0;">
            <div class="cs-small cs-muted">{{ $stay->room->building->name }} · {{ $stay->room->floor->heading() }} · Room · <a href="{{ route('admin.sheet.rooms.history', $stay->room) }}" style="color:inherit;">history</a></div>
            <div class="d-flex align-items-center gap-2 flex-wrap"><a href="{{ route('admin.sheet.rooms.history', $stay->room) }}" class="cp-room" style="text-decoration:none;" title="Room history: everyone who has stayed here">{{ $stay->room->number }}</a><span class="cp-name">{{ $stay->guest_name }}</span></div>
            <div class="d-flex gap-2 flex-wrap mt-2">
                <span class="cs-co" style="background:{{ $bg }};color:{{ $fg }};">{{ $stay->company->name ?? 'Individual' }}</span>
                <span class="cs-pill {{ $st['tone'] === 'grey' ? '' : $st['tone'] }}">{{ $st['label'] }}</span>
                <span class="cs-pill">{{ $stay->pax }} {{ \Illuminate\Support\Str::plural('guest', $stay->pax) }}</span>
                @foreach($stay->room->tags as $t)<span class="cs-tag" style="background:{{ $t->color }}14;color:{{ $t->color }};border-color:{{ $t->color }}33;">{{ $t->name }}</span>@endforeach
            </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>

    <div class="cp-fig">
        <div class="cp-big {{ $fig['pay'] }}"><div class="l">{{ $fig['pay'] === 'credit' ? 'In credit' : ($fig['pay'] === 'paid' ? 'Settled' : 'Amount due') }}</div><div class="v">{{ $currency }}{{ $m(abs($fig['due'])) }}</div></div>
        <div class="cp-grid">
            <div><span>Room</span><b>{{ $currency }}{{ $m($fig['room']) }}</b><small>{{ $fig['days'] }} × {{ $m($stay->rate) }}</small></div>
            <div><span>Resto</span><b>{{ $m($fig['resto']) }}</b></div>
            <div><span>Laundry</span><b>{{ $m($fig['laundry']) }}</b></div>
            <div><span>Other</span><b>{{ $m($fig['other']) }}</b></div>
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
            <form method="POST" action="{{ route('admin.sheet.stays.check-out', $stay) }}" class="d-flex gap-2 align-items-center" data-confirm="Check out {{ $stay->guest_name }}{{ $fig['due'] > 0.004 ? ' — ' . $currency . $m($fig['due']) . ' is still due' : '' }}?">@csrf<input type="hidden" name="_back" value="{{ $back }}"><input type="date" name="date" value="{{ today()->toDateString() }}" class="form-control form-control-sm" style="width:140px;" aria-label="Check-out date"><button class="cs-btn dark"><i class="bi bi-box-arrow-right"></i>Check out</button></form>
        @else
            <form method="POST" action="{{ route('admin.sheet.stays.reopen', $stay) }}" data-confirm="Put {{ $stay->guest_name }} back in the house?">@csrf<input type="hidden" name="_back" value="{{ $back }}"><button class="cs-btn"><i class="bi bi-arrow-counterclockwise"></i>Undo check-out</button></form>
        @endif
    </div>
    @endif

    {{-- Charges --}}
    <section class="cp-sec" data-focus="charge">
        <h3><i class="bi bi-receipt"></i>Restaurant, laundry &amp; other</h3>
        @forelse($stay->charges->sortByDesc('charged_on') as $c)
            <div class="cp-line">
                <span class="cs-pill">{{ Stay::KINDS[$c->kind]['short'] }}</span>
                <span class="cp-d">{{ $c->charged_on->format('d/m') }}</span>
                <span class="cp-t">{{ $c->description }}</span>
                <b>{{ $m($c->amount) }}</b>
                @if($canCharge)<form method="POST" action="{{ route('admin.sheet.charges.destroy', $c) }}" data-confirm="Remove this {{ $m($c->amount) }} charge?">@csrf @method('DELETE')<input type="hidden" name="_back" value="{{ $back }}"><button class="cp-x" aria-label="Remove charge"><i class="bi bi-x-lg"></i></button></form>@endif
            </div>
        @empty
            <div class="cs-small cs-muted mb-2">Nothing charged yet.</div>
        @endforelse
        @if($canCharge)
        <form method="POST" action="{{ route('admin.sheet.charges.store', $stay) }}" class="cp-form">
            @csrf<input type="hidden" name="_back" value="{{ $back }}">
            <select name="kind" class="form-select form-select-sm" aria-label="Type">@foreach(Stay::KINDS as $k => $v)<option value="{{ $k }}">{{ $v['label'] }}</option>@endforeach</select>
            <input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" placeholder="Amount" required aria-label="Amount">
            <input type="date" name="charged_on" value="{{ today()->toDateString() }}" class="form-control form-control-sm" required aria-label="Date">
            <input type="text" name="description" class="form-control form-control-sm cp-w" placeholder="What for (optional)" maxlength="200" aria-label="Description">
            <button class="cs-btn sm gold"><i class="bi bi-plus-lg"></i>Add</button>
        </form>
        @endif
    </section>

    {{-- Payments --}}
    <section class="cp-sec" data-focus="payment">
        <h3><i class="bi bi-cash-coin"></i>Payments</h3>
        @forelse($stay->allocations->sortByDesc(fn ($a) => $a->payment?->paid_on) as $a)
            @php $p = $a->payment; @endphp
            @if($p)
            <div class="cp-line">
                <span class="cs-pill green">{{ $p->methodLabel() }}</span>
                <span class="cp-d">{{ $p->paid_on->format('d/m') }}</span>
                <span class="cp-t">{{ collect([$p->reference, $p->bank_name])->filter()->unique()->implode(' · ') }}@if($p->hasProof()) <a href="{{ route('admin.sheet.payments.proof', $p) }}" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i></a>@endif @if($p->company_id) <span class="cs-muted">· company payment {{ $currency }}{{ $m($p->amount) }}</span>@endif</span>
                <b>{{ $m($a->amount) }}</b>
                @if($canDelPay)<form method="POST" action="{{ route('admin.sheet.payments.destroy', $p) }}" data-confirm="Remove this payment{{ $p->company_id ? ' of ' . $currency . $m($p->amount) . ' for the whole company (all its stays)' : '' }}?">@csrf @method('DELETE')<input type="hidden" name="_back" value="{{ $back }}"><button class="cp-x" aria-label="Remove payment"><i class="bi bi-x-lg"></i></button></form>@endif
            </div>
            @endif
        @empty
            <div class="cs-small cs-muted mb-2">No payment yet.</div>
        @endforelse
        @if($canPay)
        <button type="button" class="cs-btn gold" data-pay="{{ json_encode(['action' => route('admin.sheet.payments.store', $stay), 'ref' => $stay->guest_name . ' · room ' . $stay->room->number, 'balance' => round(max(0, $fig['due']), 2), 'stay' => $stay->id]) }}"><i class="bi bi-cash-coin"></i>Record payment</button>
        @endif
    </section>

    {{-- Factures --}}
    <section class="cp-sec" data-focus="facture">
        <h3><i class="bi bi-file-earmark-text"></i>Factures</h3>
        @forelse($stay->factures as $fa)
            <div class="cp-line">
                <span class="cs-pill navy">#{{ $fa->number }}</span>
                <span class="cp-d">{{ $fa->issued_on?->format('d/m') }}</span>
                <span class="cp-t">{{ $fa->note }}</span>
                <b>{{ $fa->amount !== null ? $m($fa->amount) : '' }}</b>
                @if($canFact)<form method="POST" action="{{ route('admin.sheet.factures.destroy', $fa) }}" data-confirm="Remove facture {{ $fa->number }}?">@csrf @method('DELETE')<input type="hidden" name="_back" value="{{ $back }}"><button class="cp-x" aria-label="Remove facture"><i class="bi bi-x-lg"></i></button></form>@endif
            </div>
        @empty
            <div class="cs-small cs-muted mb-2">No facture number yet.</div>
        @endforelse
        @if($canFact)
        <form method="POST" action="{{ route('admin.sheet.factures.store', $stay) }}" class="cp-form">
            @csrf<input type="hidden" name="_back" value="{{ $back }}">
            <input type="text" name="number" class="form-control form-control-sm" placeholder="Facture no." required maxlength="60" aria-label="Facture number">
            <input type="number" step="0.01" min="0" name="amount" class="form-control form-control-sm" placeholder="Amount (optional)" aria-label="Amount">
            <input type="date" name="issued_on" value="{{ today()->toDateString() }}" class="form-control form-control-sm" aria-label="Issued on">
            <input type="text" name="note" class="form-control form-control-sm cp-w" placeholder="Note, e.g. extra pax from 17/07" maxlength="255" aria-label="Note">
            <button class="cs-btn sm gold"><i class="bi bi-plus-lg"></i>Add</button>
        </form>
        @endif
    </section>

    @if($canEdit)
    <section class="cp-sec">
        <details>
            <summary><i class="bi bi-pencil"></i>Edit stay details</summary>
            <form method="POST" action="{{ route('admin.sheet.stays.update', $stay) }}" class="row g-2 mt-1">
                @csrf @method('PUT')<input type="hidden" name="_back" value="{{ $back }}">
                <div class="col-12"><label class="cs-l">Guest name</label><input name="guest_name" class="form-control form-control-sm" value="{{ $stay->guest_name }}" required maxlength="160"></div>
                <div class="col-8"><label class="cs-l">Company</label><select name="company_id" class="form-select form-select-sm"><option value="">Individual (no company)</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected($stay->company_id == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
                <div class="col-4"><label class="cs-l">Guests</label><input type="number" name="pax" min="1" max="20" class="form-control form-control-sm" value="{{ $stay->pax }}" required></div>
                <div class="col-12"><label class="cs-l">Room</label><select name="room_id" class="form-select form-select-sm">@foreach($rooms as $r)<option value="{{ $r->id }}" @selected($r->id === $stay->room_id)>{{ $r->building->tabLabel() }} · {{ $r->number }}{{ $r->isBlocked() ? ' (blocked)' : '' }}</option>@endforeach</select></div>
                <div class="col-4"><label class="cs-l">Arrival</label><input type="date" name="arrival_date" class="form-control form-control-sm" value="{{ $stay->arrival_date->toDateString() }}" required></div>
                <div class="col-4"><label class="cs-l">Planned departure</label><input type="date" name="planned_departure" class="form-control form-control-sm" value="{{ $stay->planned_departure?->toDateString() }}"></div>
                <div class="col-4"><label class="cs-l">Rate / night</label><input type="number" step="0.01" min="0" name="rate" class="form-control form-control-sm" value="{{ $stay->rate }}" required></div>
                <div class="col-12"><label class="cs-l">Notes</label><input name="notes" class="form-control form-control-sm" value="{{ $stay->notes }}" maxlength="500"></div>
                <div class="col-12 cs-small cs-muted">Changing the rate or the dates recalculates the whole stay.</div>
                <div class="col-12 d-flex justify-content-between">
                    <button class="cs-btn sm gold">Save changes</button>
                </div>
            </form>
            @canroute('admin.sheet.stays.destroy')
            <form method="POST" action="{{ route('admin.sheet.stays.destroy', $stay) }}" class="mt-2" data-confirm="Remove the stay of {{ $stay->guest_name }}? Only possible while it has no charges, payments or factures.">@csrf @method('DELETE')<input type="hidden" name="_back" value="{{ $back }}"><button class="cs-btn sm danger"><i class="bi bi-trash"></i>Remove this stay</button></form>
            @endcanroute
        </details>
    </section>
    @endif

    @if($syncWarning && in_array($stay->status, ['reserved', 'in_house'], true))
    <section class="cp-sec"><div class="cs-small" style="color:#92400E;background:#FFFBF1;border:1px solid #F5D79E;border-radius:9px;padding:9px 11px;"><i class="bi bi-exclamation-triangle me-1"></i>This guest's row was removed from the Google Sheet without check-out information ({{ $syncWarning->raised_at->format('d/m/Y H:i') }})@if($syncWarning->editor_name); the sheet was last edited by {{ $syncWarning->editor_name }}@if($syncWarning->edited_at) at {{ $syncWarning->edited_at->format('H:i') }}@endif @endif. Check them out if they have left.</div></section>
    @endif
    @if($syncChanges->isNotEmpty())
    <section class="cp-sec">
        <details>
            <summary><i class="bi bi-google"></i>Google Sheet history (both directions) <span class="cs-small cs-muted fw-normal">({{ $syncChanges->count() }})</span></summary>
            @foreach($syncChanges as $c)
                <div class="cp-line" style="align-items:flex-start;"><span class="cp-d" style="width:74px;">{{ $c->occurred_at->format('d/m H:i') }}</span><span class="cp-t" style="white-space:normal;"><span class="cs-pill {{ $c->tone() }}">{{ $c->label() }}</span> @if($c->field)<b>{{ $c->field }}</b>: {{ $c->old_value === null || $c->old_value === '' ? '–' : $c->old_value }} → {{ $c->new_value === null || $c->new_value === '' ? '–' : $c->new_value }}@else<span class="cs-small cs-muted">{{ $c->message }}</span>@endif @if($c->isPush())<span class="cs-small cs-muted"> · sent to the sheet{{ $c->cell ? ' (' . $c->cell . ')' : '' }}, changed by {{ $c->user_name ?: 'the system' }}</span>@elseif($c->editor_name)<span class="cs-small cs-muted"> · from the sheet, edited by {{ $c->editor_name }}</span>@endif</span></div>
            @endforeach
        </details>
    </section>
    @endif
</div>
<style>
    .cs-panel { padding-bottom:30px; }
    .cp-head { display:flex; justify-content:space-between; gap:12px; padding:20px 22px 16px; border-bottom:1px solid var(--line); }
    .cp-room { background:#0D1B2A; color:#fff; border-radius:9px; padding:2px 10px; font-weight:700; font-size:1rem; }
    .cp-name { font-size:1.15rem; font-weight:700; }
    .cp-fig { padding:16px 22px; border-bottom:1px solid var(--line); background:#FCFCFD; }
    .cp-big { display:flex; justify-content:space-between; align-items:baseline; margin-bottom:12px; }
    .cp-big .l { font-size:.78rem; color:var(--ink2); text-transform:uppercase; letter-spacing:.05em; font-weight:700; } .cp-big .v { font-size:1.7rem; font-weight:700; font-variant-numeric:tabular-nums; }
    .cp-big.due .v { color:#B91C1C; } .cp-big.paid .v { color:#15803D; } .cp-big.credit .v { color:#1D4ED8; }
    .cp-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:10px; }
    .cp-grid div { background:#fff; border:1px solid var(--line); border-radius:9px; padding:8px 10px; display:flex; flex-direction:column; }
    .cp-grid span { font-size:.7rem; color:var(--ink3); font-weight:600; } .cp-grid b { font-variant-numeric:tabular-nums; } .cp-grid small { font-size:.68rem; color:var(--ink3); }
    .cp-actions { padding:14px 22px; border-bottom:1px solid var(--line); display:flex; gap:8px; flex-wrap:wrap; }
    .cp-sec { padding:16px 22px 4px; } .cp-sec + .cp-sec { border-top:1px solid var(--line); margin-top:8px; }
    .cp-sec h3 { font-size:.74rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase; color:var(--gold7); margin:0 0 10px; display:flex; gap:7px; align-items:center; }
    .cp-sec summary { cursor:pointer; font-weight:600; color:var(--ink2); display:flex; gap:7px; align-items:center; margin-bottom:6px; }
    .cp-line { display:flex; align-items:center; gap:8px; padding:6px 0; border-bottom:1px dashed #EEF0F3; font-size:.84rem; }
    .cp-line .cp-d { color:var(--ink3); width:42px; flex:none; font-variant-numeric:tabular-nums; } .cp-line .cp-t { flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .cp-line b { font-variant-numeric:tabular-nums; } .cp-line form { margin:0; }
    .cp-x { border:0; background:none; color:var(--ink3); width:22px; height:22px; border-radius:6px; line-height:1; } .cp-x:hover { background:#FEF2F2; color:#B91C1C; }
    .cp-form { display:flex; flex-wrap:wrap; gap:6px; margin:10px 0 12px; align-items:center; }
    .cp-form .form-control, .cp-form .form-select { width:auto; flex:1 1 110px; min-width:100px; border-color:var(--line2); }
    .cp-form .cp-w { flex:2 1 170px; }
</style>
