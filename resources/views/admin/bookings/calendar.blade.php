@extends('layouts.admin')
@section('page-title', 'Bookings')
@section('content')
@php
    use App\Models\Booking;
    use Illuminate\Support\Str;
    $me = auth()->user();
    $canCreate = $me->canRoute('admin.bookings.create');
    $canEmail = $me->canRoute('admin.bookings.send-confirmation-email');
    $today = today();
    $fmt = fn ($v) => $currency . ' ' . number_format((float) $v, 0);
    $defaultStatuses = \App\Http\Controllers\Admin\BookingAdminController::CALENDAR_STATUSES;
    $customStatuses = array_values(array_diff($statuses, $defaultStatuses)) || count($statuses) !== count($defaultStatuses);
    $base = array_filter([
        'mode' => $mode,
        'room_type' => $type,
        'status' => $customStatuses ? $statuses : null,
    ]);
    $url = fn (array $over = []) => route('admin.bookings.calendar', array_filter(array_merge($base, $over), fn ($v) => $v !== null));
    $prev = $month->copy()->subMonth()->format('Y-m');
    $next = $month->copy()->addMonth()->format('Y-m');
    $isThisMonth = $month->isSameMonth($today);

    $days = [];
    for ($d = $from->copy(); $d->lte($to); $d->addDay()) { $days[] = $d->copy(); }
    $n = count($days);

    // Everything the side panel needs, one entry per booking.
    $seeContacts = \App\Support\Contact::visible();
    $panel = $bookings->values()->map(function (Booking $b) use ($currency, $canEmail, $seeContacts) {
        $st = Booking::STATUS_STYLES[$b->status] ?? ['bg' => '#F3F4F6', 'fg' => '#4B5563'];
        $pay = Booking::PAYMENT_STYLES[$b->payment_status] ?? null;
        return [
            'id' => $b->id,
            'ref' => $b->booking_reference,
            'name' => trim($b->guest_first_name . ' ' . $b->guest_last_name),
            'email' => \App\Support\Contact::email($b->guest_email),
            'phone' => \App\Support\Contact::phone($b->guest_phone),
            'mailto' => $seeContacts ? $b->guest_email : null,
            'tel' => $seeContacts ? $b->guest_phone : null,
            'room' => $b->hasSeveralPeople() ? $b->people->map(fn ($p) => $p->full_name . ': ' . ($p->room->name ?? '—') . ' (' . $p->check_in->format('d M') . ' – ' . $p->check_out->format('d M') . ')')->join('; ') : ($b->room->name ?? '—'),
            'roomNo' => $b->hasSeveralPeople() ? null : ($b->room->room_number ?? null),
            'in' => $b->check_in->format('D, d M Y'),
            'out' => $b->check_out->format('D, d M Y'),
            'nights' => (int) $b->nights,
            'adults' => (int) $b->adults,
            'children' => (int) $b->children,
            'status' => Booking::STATUSES[$b->status] ?? ucfirst($b->status),
            'bg' => $st['bg'], 'fg' => $st['fg'],
            'pay' => $pay['label'] ?? null, 'payFg' => $pay['fg'] ?? null,
            'total' => $currency . ' ' . number_format((float) $b->total_amount, 2),
            'source' => $b->source === 'admin' ? 'Front desk' : 'Website',
            'requests' => Str::limit((string) $b->special_requests, 220),
            'url' => route('admin.bookings.show', $b),
            'compose' => $canEmail && $b->guest_email ? route('admin.bookings.email-composer', $b) : null,
        ];
    });
    $idx = $bookings->values()->pluck('id')->flip(); // booking id → panel index
    $live = fn (Booking $b) => !in_array($b->status, ['cancelled', 'no_show'], true);
@endphp

<style>
    .bc { --line:#ECEEF1; --line2:#E3E6EA; --ink2:#4B5563; --ink3:#9CA3AF; --gold:#C9A227; --gold7:#8A6D12; --dw:46px; --rc:214px; font-size:.86rem; }
    .bc-card { background:#fff; border:1px solid var(--line); border-radius:14px; }
    .bc-btn { display:inline-flex; align-items:center; justify-content:center; gap:6px; height:34px; padding:0 13px; border-radius:8px; border:1px solid var(--line2); background:#fff; color:#111827; font-weight:500; font-size:.85rem; text-decoration:none; white-space:nowrap; }
    .bc-btn:hover { border-color:#cfd4da; color:#111827; background:#FCFCFD; }
    .bc-btn.icon { width:34px; padding:0; }
    .bc-btn.gold { background:var(--gold); border-color:var(--gold); color:#fff; }
    .bc-btn.gold:hover { background:#b8931f; color:#fff; }
    .bc-btn[disabled] { opacity:.45; pointer-events:none; }
    .bc-muted { color:var(--ink3); } .bc-sub { color:var(--ink2); } .bc-small { font-size:.76rem; }

    /* Toolbar */
    .bc-bar { display:flex; align-items:center; flex-wrap:wrap; gap:10px; padding:12px 14px; border-bottom:1px solid var(--line); }
    .bc-title { font-family:Georgia, 'Times New Roman', serif; font-size:1.45rem; font-weight:600; color:#0D1B2A; margin:0 6px 0 4px; letter-spacing:-.01em; min-width:190px; }
    .bc-title small { font-family:inherit; color:var(--ink3); font-weight:400; font-size:1rem; }
    .bc-month { position:relative; }
    .bc-month input { position:absolute; inset:0; opacity:0; cursor:pointer; width:100%; }
    .bc-seg { display:inline-flex; padding:3px; background:#F3F4F6; border-radius:9px; gap:2px; height:34px; }
    .bc-seg a { display:inline-flex; align-items:center; gap:6px; padding:0 11px; border-radius:7px; color:var(--ink2); text-decoration:none; font-weight:500; font-size:.82rem; }
    .bc-seg a.on { background:#fff; color:#111827; box-shadow:0 1px 2px rgba(17,24,39,.08), 0 0 0 1px rgba(17,24,39,.04); }
    .bc-filters { display:flex; align-items:center; flex-wrap:wrap; gap:6px; padding:10px 14px; border-bottom:1px solid var(--line); background:#FCFCFD; border-radius:0; }
    .bc-filters .form-select { height:32px; min-height:32px; font-size:.82rem; border-color:var(--line2); border-radius:8px; width:auto; padding-top:0; padding-bottom:0; }
    .bc-filters .form-select.on { border-color:var(--gold); background-color:#FFFDF5; }
    .bc-chip { position:relative; }
    .bc-chip input { position:absolute; opacity:0; pointer-events:none; }
    .bc-chip span { display:inline-flex; align-items:center; gap:6px; height:28px; padding:0 10px; border-radius:999px; border:1px solid var(--line2); background:#fff; color:var(--ink2); font-size:.78rem; font-weight:500; cursor:pointer; user-select:none; }
    .bc-chip span i { width:8px; height:8px; border-radius:50%; display:inline-block; }
    .bc-chip input:checked + span { border-color:currentColor; }
    .bc-chip input:not(:checked) + span { color:var(--ink3); }
    .bc-chip input:not(:checked) + span i { background:#D1D5DB !important; }
    .bc-chip input:focus-visible + span { outline:2px solid var(--gold); outline-offset:2px; }

    /* KPIs */
    .bc-kpis { display:grid; grid-template-columns:repeat(var(--k, 4), minmax(0,1fr)); }
    .bc-kpi { padding:14px 18px; border-right:1px solid var(--line); }
    .bc-kpi:last-child { border-right:0; }
    .bc-kpi .l { font-size:.74rem; color:var(--ink2); display:flex; align-items:center; gap:6px; }
    .bc-kpi .v { font-size:1.3rem; font-weight:600; color:#111827; margin-top:4px; line-height:1.2; }
    .bc-kpi .t { font-size:.72rem; color:var(--ink3); margin-top:3px; }
    .bc-meter { height:5px; border-radius:99px; background:#F1F2F4; margin-top:8px; overflow:hidden; }
    .bc-meter b { display:block; height:100%; border-radius:99px; background:linear-gradient(90deg, #DDBF5C, var(--gold)); }
    @media (max-width: 991px) { .bc-kpis { grid-template-columns:repeat(2, minmax(0,1fr)); } .bc-kpi { border-bottom:1px solid var(--line); } }

    /* Timeline */
    .bc-tl { overflow:auto; max-height:calc(100vh - 300px); min-height:280px; position:relative; border-radius:0 0 14px 14px; overscroll-behavior:contain; }
    .bc-grid { min-width:calc(var(--rc) + var(--dw) * var(--n)); }
    .bc-row { display:flex; border-bottom:1px solid var(--line); }
    .bc-rc { position:sticky; left:0; z-index:3; width:var(--rc); flex:none; background:#fff; border-right:1px solid var(--line2); padding:8px 12px; display:flex; flex-direction:column; justify-content:center; min-width:0; }
    .bc-track { position:relative; display:flex; flex:none; width:calc(var(--dw) * var(--n)); }
    .bc-cell { width:var(--dw); flex:none; border-right:1px solid #F3F4F6; display:block; }
    .bc-cell.we { background:#FAFAFB; }
    .bc-cell.td { background:#FFFBEB; }
    a.bc-cell { position:relative; }
    a.bc-cell:hover { background:#FBF6E6; }
    a.bc-cell:hover::after { content:'+'; position:absolute; inset:0; display:flex; align-items:center; justify-content:center; color:var(--gold7); font-size:1rem; font-weight:500; }
    .bc-head { position:sticky; top:0; z-index:5; background:#fff; box-shadow:0 1px 0 var(--line2); }
    .bc-head .bc-rc { z-index:6; font-size:.72rem; color:var(--ink3); font-weight:500; text-transform:uppercase; letter-spacing:.04em; }
    .bc-dh { width:var(--dw); flex:none; text-align:center; padding:7px 0 6px; border-right:1px solid #F3F4F6; line-height:1.1; }
    .bc-dh .w { font-size:.66rem; color:var(--ink3); text-transform:uppercase; letter-spacing:.04em; }
    .bc-dh .d { font-size:.92rem; font-weight:600; color:#111827; margin-top:3px; }
    .bc-dh.we .d { color:var(--ink2); }
    .bc-dh.td .d { background:var(--gold); color:#fff; border-radius:50%; width:26px; height:26px; display:inline-flex; align-items:center; justify-content:center; }
    .bc-dh.td .w { color:var(--gold7); font-weight:600; }
    .bc-grp .bc-rc, .bc-grp .bc-track { background:#F7F8FA; }
    .bc-grp .bc-rc { font-size:.7rem; font-weight:600; color:var(--ink2); text-transform:uppercase; letter-spacing:.05em; padding:5px 12px; }
    .bc-room { font-weight:600; color:#111827; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .bc-room-sub { font-size:.72rem; color:var(--ink3); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .bc-warn { color:#B91C1C; font-size:.7rem; font-weight:600; }
    .bc-now { position:absolute; top:0; bottom:0; width:2px; background:var(--gold); opacity:.55; z-index:1; pointer-events:none; }
    .bc-bk { position:absolute; height:26px; border-radius:7px; padding:0 8px 0 9px; display:flex; align-items:center; gap:6px; font-size:.76rem; font-weight:600; cursor:pointer; border:0; text-align:left; white-space:nowrap; overflow:hidden; z-index:2;
             box-shadow:inset 3px 0 0 var(--fg), 0 1px 2px rgba(17,24,39,.06); background:var(--bg); color:var(--fg); transition:transform .12s ease, box-shadow .12s ease; }
    .bc-bk:hover, .bc-bk:focus-visible { transform:translateY(-1px); box-shadow:inset 3px 0 0 var(--fg), 0 6px 16px rgba(17,24,39,.14); z-index:4; outline:none; }
    .bc-bk .nm { overflow:hidden; text-overflow:ellipsis; }
    .bc-bk .ni { font-weight:500; opacity:.7; font-size:.7rem; }
    .bc-bk.pend { background-image:repeating-linear-gradient(135deg, rgba(255,255,255,.55) 0 6px, transparent 6px 12px); }
    .bc-bk.dead { text-decoration:line-through; opacity:.7; }
    .bc-bk.cl { border-top-left-radius:0; border-bottom-left-radius:0; }
    .bc-bk.cr { border-top-right-radius:0; border-bottom-right-radius:0; }
    .bc-bk.clash { box-shadow:inset 3px 0 0 #B91C1C, 0 0 0 1.5px #B91C1C; }
    .bc-occ .bc-rc { font-size:.72rem; color:var(--ink2); font-weight:600; }
    .bc-occ .bc-cell { display:flex; align-items:center; justify-content:center; font-size:.7rem; font-weight:600; color:var(--ink2); padding:8px 0; }
    .bc-foot { position:sticky; bottom:0; z-index:5; box-shadow:0 -1px 0 var(--line2); background:#fff; }
    .bc-foot .bc-track { background:#fff; }

    /* Month grid */
    .bc-mg { display:grid; grid-template-columns:repeat(7, minmax(0,1fr)); }
    .bc-wd { padding:9px 12px; font-size:.7rem; color:var(--ink3); text-transform:uppercase; letter-spacing:.05em; font-weight:500; border-bottom:1px solid var(--line); }
    .bc-day { min-height:128px; border-right:1px solid var(--line); border-bottom:1px solid var(--line); padding:8px 8px 6px; display:flex; flex-direction:column; gap:4px; cursor:pointer; background:#fff; text-align:left; border-top:0; border-left:0; transition:background .12s; min-width:0; }
    .bc-day:nth-child(7n) { border-right:0; }
    .bc-day:hover { background:#FFFDF7; }
    .bc-day:focus-visible { outline:2px solid var(--gold); outline-offset:-2px; }
    .bc-day.out { background:#FAFAFB; }
    .bc-day.out .bc-dn { color:#C4C8CE; }
    .bc-day.we:not(.out) { background:#FDFDFD; }
    .bc-dtop { display:flex; align-items:center; justify-content:space-between; gap:6px; }
    .bc-dn { font-weight:600; color:#111827; font-size:.9rem; width:26px; height:26px; display:inline-flex; align-items:center; justify-content:center; border-radius:50%; }
    .bc-day.td .bc-dn { background:var(--gold); color:#fff; }
    .bc-docc { font-size:.68rem; color:var(--ink3); font-weight:600; }
    .bc-dbar { height:3px; border-radius:99px; background:#F1F2F4; overflow:hidden; }
    .bc-dbar b { display:block; height:100%; background:var(--gold); border-radius:99px; }
    .bc-ev { display:flex; align-items:center; gap:6px; font-size:.74rem; padding:2px 6px; border-radius:6px; background:var(--bg); color:var(--fg); font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .bc-ev i { font-size:.7rem; opacity:.8; }
    .bc-ev span { overflow:hidden; text-overflow:ellipsis; }
    .bc-more { font-size:.72rem; color:var(--ink2); font-weight:500; padding:0 6px; }
    .bc-dfoot { margin-top:auto; display:flex; gap:8px; font-size:.68rem; color:var(--ink3); }
    @media (max-width: 991px) { .bc-day { min-height:86px; } .bc-ev, .bc-more { display:none; } }

    /* Legend */
    .bc-legend { display:flex; flex-wrap:wrap; align-items:center; gap:14px; padding:10px 14px; font-size:.74rem; color:var(--ink2); border-top:1px solid var(--line); }
    .bc-legend i.sw { display:inline-block; width:18px; height:10px; border-radius:3px; margin-right:6px; vertical-align:-1px; }

    /* Hover card and side panel */
    .bc-tip { position:fixed; z-index:1080; pointer-events:none; background:#0D1B2A; color:#fff; border-radius:10px; padding:10px 12px; font-size:.76rem; line-height:1.45; box-shadow:0 12px 30px rgba(13,27,42,.25); max-width:260px; opacity:0; transform:translateY(4px); transition:opacity .12s, transform .12s; }
    .bc-tip.show { opacity:1; transform:none; }
    .bc-tip b { font-size:.84rem; }
    .bc-tip .m { color:#AEB7C2; }
    .bc-panel { width:400px !important; border-left:1px solid var(--line) !important; }
    .bc-panel .offcanvas-header { border-bottom:1px solid var(--line); padding:16px 20px; }
    .bc-panel .offcanvas-body { padding:18px 20px; font-size:.86rem; }
    .bc-pill { display:inline-flex; align-items:center; gap:6px; height:22px; padding:0 9px; border-radius:999px; font-size:.72rem; font-weight:600; }
    .bc-pill i { width:6px; height:6px; border-radius:50%; background:currentColor; display:inline-block; }
    .bc-stay { display:grid; grid-template-columns:1fr auto 1fr; gap:10px; align-items:center; background:#F7F8FA; border-radius:12px; padding:14px; margin:14px 0; }
    .bc-stay .k { font-size:.7rem; color:var(--ink3); text-transform:uppercase; letter-spacing:.04em; }
    .bc-stay .v { font-weight:600; color:#111827; margin-top:2px; }
    .bc-stay .n { text-align:center; font-size:.72rem; color:var(--ink2); }
    .bc-stay .n b { display:block; font-size:1.1rem; color:#111827; }
    .bc-dl { display:grid; grid-template-columns:110px 1fr; gap:8px 12px; margin:0; }
    .bc-dl dt { font-weight:400; color:var(--ink3); font-size:.8rem; }
    .bc-dl dd { margin:0; color:#111827; min-width:0; overflow-wrap:anywhere; }
    .bc-plist h6 { font-size:.72rem; text-transform:uppercase; letter-spacing:.05em; color:var(--ink3); margin:16px 0 8px; display:flex; justify-content:space-between; }
    .bc-plist h6:first-child { margin-top:0; }
    .bc-pitem { display:flex; align-items:center; gap:10px; padding:9px 10px; border-radius:10px; border:1px solid var(--line); margin-bottom:6px; cursor:pointer; background:#fff; width:100%; text-align:left; }
    .bc-pitem:hover { border-color:#D8DCE1; background:#FCFCFD; }
    .bc-pitem .s { width:4px; align-self:stretch; border-radius:4px; flex:none; }
    .bc-kbd { font-size:.68rem; border:1px solid var(--line2); border-bottom-width:2px; border-radius:4px; padding:0 4px; color:var(--ink2); background:#fff; }
</style>

<div class="bc">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div class="bc-sub">Who is staying where, night by night.</div>
        <div class="d-flex gap-2 align-items-center">
            @include('admin.bookings._view-switch', ['current' => 'calendar'])
            @if($canCreate)<a href="{{ route('admin.bookings.create') }}" class="bc-btn gold"><i class="bi bi-plus-lg"></i>New booking</a>@endif
        </div>
    </div>

    {{-- Month figures --}}
    <div class="bc-card bc-kpis mb-3" style="--k: {{ $stats ? 5 : 4 }};">
        <div class="bc-kpi">
            <div class="l"><i class="bi bi-pie-chart"></i>Occupancy · {{ $month->format('F') }}</div>
            <div class="v">{{ $summary['occupancy'] }}%</div>
            <div class="bc-meter" role="img" aria-label="{{ $summary['occupancy'] }}% occupied"><b style="width:{{ min(100, $summary['occupancy']) }}%;"></b></div>
        </div>
        <div class="bc-kpi">
            <div class="l"><i class="bi bi-moon-stars"></i>Room nights</div>
            <div class="v">{{ number_format($summary['sold']) }} <span class="bc-muted" style="font-size:.85rem;font-weight:500;">/ {{ number_format($summary['capacity']) }}</span></div>
            <div class="t">{{ $activeRooms }} {{ Str::plural('room', $activeRooms) }} × {{ $month->daysInMonth }} nights</div>
        </div>
        <div class="bc-kpi">
            <div class="l"><i class="bi bi-box-arrow-in-right"></i>Arrivals</div>
            <div class="v">{{ $summary['arrivals'] }}</div>
            <div class="t">check-ins this month</div>
        </div>
        <div class="bc-kpi">
            <div class="l"><i class="bi bi-box-arrow-right"></i>Departures</div>
            <div class="v">{{ $summary['departures'] }}</div>
            <div class="t">check-outs this month</div>
        </div>
        @if($stats)
        <div class="bc-kpi">
            <div class="l"><i class="bi bi-graph-up"></i>Room revenue</div>
            <div class="v">{{ $fmt($summary['revenue']) }}</div>
            <div class="t">{{ $summary['sold'] ? 'Average ' . $fmt($summary['adr']) . ' per night' : 'no nights sold yet' }}</div>
        </div>
        @endif
    </div>

    <div class="bc-card">
        {{-- Toolbar --}}
        <div class="bc-bar">
            <a href="{{ $url(['m' => $prev]) }}" class="bc-btn icon" title="Previous month (←)" aria-label="Previous month" data-key="ArrowLeft"><i class="bi bi-chevron-left"></i></a>
            <a href="{{ $url(['m' => $next]) }}" class="bc-btn icon" title="Next month (→)" aria-label="Next month" data-key="ArrowRight"><i class="bi bi-chevron-right"></i></a>
            <label class="bc-month mb-0" title="Pick a month">
                <h2 class="bc-title mb-0">{{ $month->format('F') }} <small>{{ $month->format('Y') }}</small> <i class="bi bi-chevron-down" style="font-size:.8rem;color:var(--ink3);"></i></h2>
                <input type="month" value="{{ $month->format('Y-m') }}" aria-label="Go to month" id="bcMonthPick">
            </label>
            <a href="{{ $url() }}" class="bc-btn" @if($isThisMonth) aria-disabled="true" @endif title="This month (T)" data-key="t">Today</a>
            <div class="ms-auto d-flex align-items-center gap-2">
                <span class="bc-muted bc-small d-none d-xl-inline"><span class="bc-kbd">←</span> <span class="bc-kbd">→</span> months · <span class="bc-kbd">T</span> today</span>
                <nav class="bc-seg" aria-label="Calendar layout">
                    <a href="{{ route('admin.bookings.calendar', array_merge($base, ['mode' => 'timeline', 'm' => $month->format('Y-m')])) }}" class="{{ $mode === 'timeline' ? 'on' : '' }}"><i class="bi bi-bar-chart-steps"></i>Rooms</a>
                    <a href="{{ route('admin.bookings.calendar', array_merge($base, ['mode' => 'month', 'm' => $month->format('Y-m')])) }}" class="{{ $mode === 'month' ? 'on' : '' }}"><i class="bi bi-calendar3"></i>Month</a>
                </nav>
            </div>
        </div>

        {{-- Filters (applied on change, remembered per user) --}}
        <form method="GET" class="bc-filters" id="bcFilters">
            <input type="hidden" name="mode" value="{{ $mode }}">
            <input type="hidden" name="m" value="{{ $month->format('Y-m') }}">
            <select name="room_type" class="form-select {{ $type ? 'on' : '' }}" aria-label="Room type">
                <option value="">All room types</option>
                @foreach($roomTypes as $rt)<option value="{{ $rt->id }}" @selected($type === $rt->id)>{{ $rt->name }}</option>@endforeach
            </select>
            <span class="bc-muted bc-small ms-2 me-1">Show</span>
            @foreach(Booking::STATUSES as $k => $label)
                @php $st = Booking::STATUS_STYLES[$k]; @endphp
                <label class="bc-chip mb-0" style="color:{{ $st['fg'] }};">
                    <input type="checkbox" name="status[]" value="{{ $k }}" @checked(in_array($k, $statuses, true))>
                    <span><i style="background:{{ $st['fg'] }};"></i>{{ $k === 'checked_out' ? 'Checked out' : $label }}</span>
                </label>
            @endforeach
            @if($type || $customStatuses)
                <a href="{{ route('admin.bookings.calendar', ['mode' => $mode, 'm' => $month->format('Y-m')]) }}" class="bc-btn ms-1" style="height:28px;font-size:.78rem;border-style:dashed;" data-reset><i class="bi bi-x-lg"></i>Reset</a>
            @endif
            <span class="ms-auto bc-muted bc-small">{{ $bookings->count() }} {{ Str::plural('booking', $bookings->count()) }} in view</span>
        </form>

        @if($mode === 'timeline')
            {{-- Rooms × nights --}}
            @php $groups = $rooms->groupBy(fn ($r) => $r->roomType->name ?? 'Other rooms'); $todayIdx = $isThisMonth ? $from->diffInDays($today, false) : null; @endphp
            <div class="bc-tl" id="bcTimeline" style="--n: {{ $n }};" data-today="{{ $todayIdx ?? '' }}">
                <div class="bc-grid">
                    <div class="bc-row bc-head">
                        <div class="bc-rc">Rooms · {{ $rooms->count() }}</div>
                        <div class="bc-track">
                            @foreach($days as $i => $d)
                                <div class="bc-dh {{ $d->isWeekend() ? 'we' : '' }} {{ $d->isSameDay($today) ? 'td' : '' }}" title="{{ $d->format('l, d F Y') }}">
                                    <div class="w">{{ $d->format('D') === 'Thu' ? 'Th' : substr($d->format('D'), 0, 2) }}</div>
                                    <div class="d">{{ $d->format('j') }}</div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    @forelse($groups as $groupName => $groupRooms)
                        @if($groups->count() > 1)
                            <div class="bc-row bc-grp"><div class="bc-rc">{{ $groupName }} · {{ $groupRooms->count() }}</div><div class="bc-track"></div></div>
                        @endif
                        @foreach($groupRooms as $room)
                            @php
                                // Lay the stays out in lanes; a second lane only happens when stays overlap (double booking).
                                $lanes = []; $bars = []; $clash = false;
                                foreach ($stays->where('room_id', $room->id) as $p) {
                                    $b = $p->booking;
                                    $s = $from->diffInDays($p->check_in, false);
                                    $e = $from->diffInDays($p->check_out, false);
                                    $lane = 0;
                                    while (isset($lanes[$lane]) && $lanes[$lane] > $s) { $lane++; }
                                    $lanes[$lane] = max($e, $lanes[$lane] ?? $e);
                                    $isLive = $live($b);
                                    $bars[] = compact('p', 'b', 's', 'e', 'lane', 'isLive');
                                }
                                // Mark every live stay that shares a night with a stay of another booking (people of one booking may share a room).
                                foreach ($bars as $i => $x) {
                                    $bars[$i]['clash'] = $x['isLive'] && collect($bars)->contains(fn ($y) => $y['b']->id !== $x['b']->id && $y['isLive'] && $y['s'] < $x['e'] && $x['s'] < $y['e']);
                                    $clash = $clash || $bars[$i]['clash'];
                                }
                                $laneCount = max(1, count($lanes));
                            @endphp
                            <div class="bc-row" style="min-height:{{ 12 + $laneCount * 30 }}px;">
                                <div class="bc-rc">
                                    <div class="bc-room" title="{{ $room->name }}">{{ $room->name }}</div>
                                    <div class="bc-room-sub">@if($room->room_number)#{{ $room->room_number }} · @endif{{ $room->roomType->name ?? '' }}@if(!$room->is_active) · inactive @endif</div>
                                    @if($clash)<div class="bc-warn"><i class="bi bi-exclamation-triangle-fill me-1"></i>Double-booked</div>@endif
                                </div>
                                <div class="bc-track">
                                    @foreach($days as $i => $d)
                                        @if($canCreate && $room->is_active && !$d->lt($today))
                                            <a href="{{ route('admin.bookings.create', ['room' => $room->id, 'date' => $d->toDateString()]) }}" class="bc-cell {{ $d->isWeekend() ? 'we' : '' }} {{ $d->isSameDay($today) ? 'td' : '' }}" title="New booking · {{ $room->name }} · {{ $d->format('D d M') }}" aria-label="New booking for {{ $room->name }} from {{ $d->format('d M') }}" tabindex="-1"></a>
                                        @else
                                            <div class="bc-cell {{ $d->isWeekend() ? 'we' : '' }} {{ $d->isSameDay($today) ? 'td' : '' }}"></div>
                                        @endif
                                    @endforeach
                                    @foreach($bars as $x)
                                        @php
                                            $b = $x['b']; $p = $x['p'];
                                            $st = Booking::STATUS_STYLES[$b->status] ?? ['bg' => '#F3F4F6', 'fg' => '#4B5563'];
                                            $left = max($x['s'] + 0.5, 0);
                                            $right = min($x['e'] + 0.5, $n);
                                            $name = $p->full_name;
                                            $cls = trim(($b->status === 'pending' ? 'pend ' : '') . (!$x['isLive'] ? 'dead ' : '') . ($x['s'] + 0.5 < 0 ? 'cl ' : '') . ($x['e'] + 0.5 > $n ? 'cr ' : '') . (!empty($x['clash']) ? 'clash' : ''));
                                        @endphp
                                        <button type="button" class="bc-bk {{ $cls }}" data-b="{{ $idx[$b->id] }}"
                                            style="--bg:{{ $st['bg'] }};--fg:{{ $st['fg'] }};left:calc(var(--dw) * {{ $left }} + 2px);width:calc(var(--dw) * {{ $right - $left }} - 4px);top:{{ 6 + $x['lane'] * 30 }}px;"
                                            aria-label="{{ $name }}, {{ $p->check_in->format('d M') }} to {{ $p->check_out->format('d M') }}, {{ Booking::STATUSES[$b->status] ?? $b->status }}">
                                            <span class="nm">{{ $name }}</span>@if($right - $left >= 3)<span class="ni">{{ $p->nights }}n</span>@endif
                                        </button>
                                    @endforeach
                                    @if($todayIdx !== null && $todayIdx >= 0 && $todayIdx < $n)<span class="bc-now" style="left:calc(var(--dw) * {{ $todayIdx + 0.5 }} - 1px);"></span>@endif
                                </div>
                            </div>
                        @endforeach
                    @empty
                        <div class="text-center bc-muted py-5" style="width:100%;">No rooms match these filters.</div>
                    @endforelse

                    <div class="bc-row bc-occ bc-foot">
                        <div class="bc-rc">Occupied</div>
                        <div class="bc-track">
                            @foreach($days as $d)
                                @php $o = $occupied[$d->toDateString()] ?? 0; $pct = $o / $activeRooms; @endphp
                                <div class="bc-cell {{ $d->isSameDay($today) ? 'td' : '' }}" title="{{ $d->format('D d M') }}: {{ $o }} of {{ $activeRooms }} rooms ({{ round($pct * 100) }}%)"
                                     style="@if($o) background:rgba(201,162,39,{{ round(0.08 + min(1, $pct) * 0.42, 2) }}); color:{{ $pct >= .75 ? '#5C470A' : '#4B5563' }}; @endif">{{ $o ?: '·' }}</div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        @else
            {{-- Month grid --}}
            <div class="bc-mg" role="grid" aria-label="{{ $month->format('F Y') }}">
                @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $wd)<div class="bc-wd" role="columnheader">{{ $wd }}</div>@endforeach
                @foreach($days as $d)
                    @php
                        $ds = $d->toDateString();
                        $arr = $stays->filter(fn ($p) => $p->check_in->toDateString() === $ds);
                        $dep = $stays->filter(fn ($p) => $p->check_out->toDateString() === $ds);
                        $o = $occupied[$ds] ?? 0;
                        $dayData = [
                            'label' => $d->format('l, d F Y'),
                            'date' => $ds,
                            'arr' => $arr->map(fn ($p) => $idx[$p->booking_id])->unique()->values(),
                            'dep' => $dep->map(fn ($p) => $idx[$p->booking_id])->unique()->values(),
                            'stay' => $stays->filter(fn ($p) => $p->check_in->lt($d) && $p->check_out->gt($d))->map(fn ($p) => $idx[$p->booking_id])->unique()->values(),
                            'occ' => $o,
                        ];
                    @endphp
                    <button type="button" class="bc-day {{ $d->isSameMonth($month) ? '' : 'out' }} {{ $d->isWeekend() ? 'we' : '' }} {{ $d->isSameDay($today) ? 'td' : '' }}" role="gridcell" data-day='@json($dayData)'
                        aria-label="{{ $d->format('l d F') }}: {{ $arr->count() }} arrivals, {{ $dep->count() }} departures, {{ $o }} rooms occupied">
                        <div class="bc-dtop"><span class="bc-dn">{{ $d->format('j') }}</span>@if($o)<span class="bc-docc">{{ $o }}/{{ $activeRooms }}</span>@endif</div>
                        <div class="bc-dbar"><b style="width:{{ min(100, round($o / $activeRooms * 100)) }}%;"></b></div>
                        @foreach($arr->take(3) as $p)
                            @php $b = $p->booking; $st = Booking::STATUS_STYLES[$b->status] ?? ['bg' => '#F3F4F6', 'fg' => '#4B5563']; @endphp
                            <span class="bc-ev" style="--bg:{{ $st['bg'] }};--fg:{{ $st['fg'] }};{{ $live($b) ? '' : 'text-decoration:line-through;' }}"><i class="bi bi-box-arrow-in-right"></i><span>{{ $p->full_name }}</span></span>
                        @endforeach
                        @if($arr->count() > 3)<span class="bc-more">+{{ $arr->count() - 3 }} more</span>@endif
                        @if($dep->isNotEmpty())<div class="bc-dfoot"><span><i class="bi bi-box-arrow-right me-1"></i>{{ $dep->count() }} {{ Str::plural('departure', $dep->count()) }}</span></div>@endif
                    </button>
                @endforeach
            </div>
        @endif

        <div class="bc-legend">
            @foreach(Booking::STATUSES as $k => $label)
                @continue(!in_array($k, $statuses, true))
                @php $st = Booking::STATUS_STYLES[$k]; @endphp
                <span><i class="sw" style="background:{{ $st['bg'] }};box-shadow:inset 3px 0 0 {{ $st['fg'] }};{{ $k === 'pending' ? 'background-image:repeating-linear-gradient(135deg, rgba(255,255,255,.6) 0 3px, transparent 3px 6px);' : '' }}"></i>{{ $label }}</span>
            @endforeach
            <span class="ms-auto bc-muted">@if($mode === 'timeline')@if($canCreate)Click an empty night to start a booking · @endif Bars run from check-in to check-out @else Click a day for its arrivals, departures and in-house guests @endif</span>
        </div>
    </div>
</div>

{{-- Hover card --}}
<div class="bc bc-tip" id="bcTip" role="tooltip"></div>

{{-- Side panel: one booking or one day --}}
<div class="offcanvas offcanvas-end bc bc-panel" tabindex="-1" id="bcPanel" aria-labelledby="bcPanelTitle">
    <div class="offcanvas-header">
        <div style="min-width:0;">
            <div class="bc-muted bc-small" id="bcPanelKicker"></div>
            <h5 class="offcanvas-title mb-0 text-truncate" id="bcPanelTitle" style="font-weight:600;"></h5>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body" id="bcPanelBody"></div>
</div>

@include('admin.bookings._email-composer-js')

<script>
document.addEventListener('DOMContentLoaded', function () {
    var B = @json($panel);
    var canCreate = @json($canCreate);
    var createUrl = @json(route('admin.bookings.create'));
    var panelEl = document.getElementById('bcPanel');
    var panel = bootstrap.Offcanvas.getOrCreateInstance(panelEl);
    var kicker = document.getElementById('bcPanelKicker');
    var title = document.getElementById('bcPanelTitle');
    var body = document.getElementById('bcPanelBody');
    var tip = document.getElementById('bcTip');

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
    function pill(b) { return '<span class="bc-pill" style="background:' + b.bg + ';color:' + b.fg + ';"><i></i>' + esc(b.status) + '</span>'; }
    function guests(b) { return b.adults + (b.adults === 1 ? ' adult' : ' adults') + (b.children ? ', ' + b.children + (b.children === 1 ? ' child' : ' children') : ''); }

    function showBooking(i) {
        var b = B[i]; if (!b) return;
        kicker.textContent = b.ref;
        title.textContent = b.name;
        body.innerHTML =
            '<div class="d-flex align-items-center gap-2 flex-wrap">' + pill(b) +
                (b.pay ? '<span class="bc-small fw-semibold" style="color:' + b.payFg + ';">' + esc(b.pay) + '</span>' : '') +
                '<span class="bc-small bc-muted">· ' + esc(b.source) + '</span></div>' +
            '<div class="bc-stay"><div><div class="k">Check-in</div><div class="v">' + esc(b.in) + '</div></div>' +
                '<div class="n"><b>' + b.nights + '</b>' + (b.nights === 1 ? 'night' : 'nights') + '</div>' +
                '<div class="text-end"><div class="k">Check-out</div><div class="v">' + esc(b.out) + '</div></div></div>' +
            '<dl class="bc-dl">' +
                '<dt>Room</dt><dd>' + esc(b.room) + (b.roomNo ? ' <span class="bc-muted">#' + esc(b.roomNo) + '</span>' : '') + '</dd>' +
                '<dt>Guests</dt><dd>' + guests(b) + '</dd>' +
                '<dt>Total</dt><dd class="fw-semibold">' + esc(b.total) + '</dd>' +
                (b.email ? '<dt>Email</dt><dd>' + (b.mailto ? '<a href="mailto:' + esc(b.mailto) + '">' + esc(b.email) + '</a>' : esc(b.email)) + '</dd>' : '') +
                (b.phone ? '<dt>Phone</dt><dd>' + (b.tel ? '<a href="tel:' + esc(b.tel) + '">' + esc(b.phone) + '</a>' : esc(b.phone)) + '</dd>' : '') +
                (b.requests ? '<dt>Requests</dt><dd class="bc-sub">' + esc(b.requests) + '</dd>' : '') +
            '</dl>' +
            '<div class="d-flex gap-2 mt-4 flex-wrap">' +
                '<a href="' + b.url + '" class="bc-btn gold"><i class="bi bi-box-arrow-up-right"></i>Open booking</a>' +
                (b.compose ? '<button type="button" class="bc-btn" data-bm-compose="' + b.compose + '"><i class="bi bi-envelope"></i>Email</button>' : '') +
                (b.tel ? '<a href="tel:' + esc(b.tel) + '" class="bc-btn"><i class="bi bi-telephone"></i>Call</a>' : '') +
            '</div>';
        panel.show();
    }

    function item(i) {
        var b = B[i];
        return '<button type="button" class="bc-pitem" data-b="' + i + '"><span class="s" style="background:' + b.fg + ';"></span>' +
            '<span style="min-width:0;flex:1;"><span class="d-block fw-semibold text-truncate" style="color:#111827;">' + esc(b.name) + '</span>' +
            '<span class="d-block bc-small bc-muted text-truncate">' + esc(b.room) + ' · ' + b.nights + (b.nights === 1 ? ' night' : ' nights') + '</span></span>' + pill(b) + '</button>';
    }
    function section(label, list) {
        return '<h6><span>' + label + '</span><span>' + list.length + '</span></h6>' + (list.length ? list.map(item).join('') : '<div class="bc-muted bc-small mb-2">None</div>');
    }
    function showDay(d) {
        kicker.textContent = d.occ + ' ' + (d.occ === 1 ? 'room' : 'rooms') + ' occupied';
        title.textContent = d.label;
        body.innerHTML = '<div class="bc-plist">' + section('Arrivals', d.arr) + section('Departures', d.dep) + section('Staying over', d.stay) + '</div>' +
            (canCreate && d.date >= @json($today->toDateString()) ? '<a href="' + createUrl + '?date=' + d.date + '" class="bc-btn gold mt-3"><i class="bi bi-plus-lg"></i>New booking from this day</a>' : '');
        panel.show();
    }

    document.addEventListener('click', function (e) {
        var c = e.target.closest('[data-bm-compose]');
        if (c) { e.preventDefault(); panel.hide(); window.bmOpenComposer(c.dataset.bmCompose, c); return; }
        var bk = e.target.closest('[data-b]');
        if (bk) { hideTip(); showBooking(+bk.dataset.b); return; }
        var day = e.target.closest('[data-day]');
        if (day) { showDay(JSON.parse(day.dataset.day)); }
    });

    // Hover card on the room timeline.
    function hideTip() { tip.classList.remove('show'); }
    document.querySelectorAll('.bc-bk').forEach(function (el) {
        el.addEventListener('mouseenter', function () {
            var b = B[+el.dataset.b];
            tip.innerHTML = '<b>' + esc(b.name) + '</b><br><span class="m">' + esc(b.room) + ' · ' + guests(b) + '</span><br>' +
                esc(b.in) + ' → ' + esc(b.out) + '<br><span class="m">' + b.nights + (b.nights === 1 ? ' night' : ' nights') + ' · ' + esc(b.total) + ' · ' + esc(b.status) + '</span>';
            var r = el.getBoundingClientRect();
            tip.classList.add('show');
            var w = tip.offsetWidth, h = tip.offsetHeight;
            var x = Math.min(Math.max(8, r.left), window.innerWidth - w - 8);
            var y = r.top - h - 8 < 8 ? r.bottom + 8 : r.top - h - 8;
            tip.style.left = x + 'px'; tip.style.top = y + 'px';
        });
        el.addEventListener('mouseleave', hideTip);
    });
    var tl = document.getElementById('bcTimeline');
    if (tl) {
        tl.addEventListener('scroll', hideTip, { passive: true });
        // Start the room view at today (a couple of nights back for context).
        var t = tl.dataset.today;
        if (t !== '') {
            var dw = parseFloat(getComputedStyle(tl).getPropertyValue('--dw')) || 46;
            tl.scrollLeft = Math.max(0, (+t - 2) * dw);
        }
    }

    // Filters apply on change.
    var form = document.getElementById('bcFilters');
    form.addEventListener('change', function (e) {
        // Keep at least one status ticked.
        if (e.target.name === 'status[]' && !form.querySelector('[name="status[]"]:checked')) { e.target.checked = true; return; }
        form.submit();
    });
    document.getElementById('bcMonthPick').addEventListener('change', function () {
        if (!this.value) return;
        form.querySelector('[name=m]').value = this.value;
        form.submit();
    });

    // Keyboard: ← / → change month, T jumps to this month.
    document.addEventListener('keydown', function (e) {
        if (e.metaKey || e.ctrlKey || e.altKey || e.target.closest('input,select,textarea,[contenteditable],.modal,.offcanvas')) return;
        var k = e.key.length === 1 ? e.key.toLowerCase() : e.key;
        var a = document.querySelector('.bc [data-key="' + k + '"]');
        if (a) { e.preventDefault(); location.href = a.href; }
    });
});
</script>
@endsection
