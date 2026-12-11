@extends('layouts.admin')
@section('page-title', 'Bookings')
@section('content')
@php
    use App\Models\Booking;
    $me = auth()->user();
    $fmt = fn ($v) => $currency . ' ' . number_format((float) $v, 0);
    $tab = (string) request('view_tab');
    $avatarColors = [['#E0E7FF', '#3730A3'], ['#FCE7F3', '#9D174D'], ['#DCFCE7', '#166534'], ['#FEF3C7', '#92400E'], ['#E0F2FE', '#075985'], ['#F3E8FF', '#6B21A8']];
    $avatar = function (string $name, $seed) use ($avatarColors) {
        [$bg, $fg] = $avatarColors[abs(crc32((string) $seed)) % count($avatarColors)];
        $ini = collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('') ?: '?';
        return '<span class="bx-av" style="background:' . $bg . ';color:' . $fg . ';" aria-hidden="true">' . e($ini) . '</span>';
    };
    $filters = ['search', 'status', 'room', 'company', 'source', 'payment', 'date_from', 'date_to'];
    $hasFilters = request()->hasAny($filters) && collect(request()->only($filters))->filter()->isNotEmpty();
    $revDelta = $stats && $stats['revenue_last'] > 0 ? round(($stats['revenue'] - $stats['revenue_last']) / $stats['revenue_last'] * 100) : null;
    $roomName = fn ($id) => optional($rooms->firstWhere('id', (int) $id))->name;
@endphp

<style>
    .bx { --line:#ECEEF1; --line2:#E3E6EA; --ink2:#4B5563; --ink3:#9CA3AF; font-size:.86rem; }
    .bx-card { background:#fff; border:1px solid var(--line); border-radius:12px; }
    .bx-btn { display:inline-flex; align-items:center; gap:6px; height:34px; padding:0 13px; border-radius:8px; border:1px solid var(--line2); background:#fff; color:#111827; font-weight:500; font-size:.85rem; text-decoration:none; white-space:nowrap; }
    .bx-btn:hover { border-color:#cfd4da; color:#111827; }
    .bx-btn.gold { background:#C9A227; border-color:#C9A227; color:#fff; }
    .bx-btn.gold:hover { background:#b8931f; color:#fff; }
    .bx-muted { color:var(--ink3); }
    .bx-sub { color:var(--ink2); }
    .bx-small { font-size:.76rem; }
    .bx-kpis { display:grid; grid-template-columns:repeat(5, minmax(0,1fr)); margin:0 0 1.25rem; }
    .bx-kpi { padding:16px 18px; border-right:1px solid var(--line); color:inherit; text-decoration:none; display:block; }
    .bx-kpi:last-child { border-right:0; }
    a.bx-kpi:hover { background:#FCFCFD; }
    .bx-kpi .l { font-size:.76rem; color:var(--ink2); display:flex; align-items:center; gap:6px; }
    .bx-kpi .v { font-size:1.35rem; font-weight:600; margin-top:6px; color:#111827; line-height:1.2; }
    .bx-kpi .t { font-size:.72rem; margin-top:4px; color:var(--ink3); }
    .bx-kpi .up { color:#15803D; } .bx-kpi .down { color:#B91C1C; }
    @media (max-width: 991px) { .bx-kpis { grid-template-columns:repeat(2, minmax(0,1fr)); } .bx-kpi { border-bottom:1px solid var(--line); } }
    .bx-tabs { display:flex; gap:2px; border-bottom:1px solid var(--line2); margin-bottom:14px; overflow-x:auto; }
    .bx-tabs a { padding:9px 12px; color:var(--ink2); text-decoration:none; font-weight:500; border-bottom:2px solid transparent; margin-bottom:-1px; white-space:nowrap; display:inline-flex; align-items:center; gap:6px; }
    .bx-tabs a:hover { color:#111827; }
    .bx-tabs a.on { color:#111827; border-bottom-color:#C9A227; }
    .bx-tabs .n { font-size:.72rem; color:var(--ink3); font-weight:600; }
    .bx-tabs a.on .n { color:#8A6D12; background:#FBF6E6; border-radius:999px; padding:0 6px; }
    .bx-filters { display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin-bottom:12px; }
    .bx-filters .form-control, .bx-filters .form-select { height:34px; min-height:34px; border-color:var(--line2); border-radius:8px; font-size:.84rem; width:auto; flex:0 0 auto; }
    .bx-filters .form-select { max-width:170px; padding-right:2rem; }
    .bx-filters input[type=date] { width:132px; }
    .bx-company { width:170px; flex:0 0 auto; }
    .bx-dates { display:inline-flex; align-items:center; gap:8px; flex:0 0 auto; }
    .bx-company .select2-container--default .dx-s2 { height:34px; border-color:var(--line2); border-radius:8px; }
    .bx-company .select2-container--default .dx-s2 .select2-selection__rendered { line-height:32px; font-size:.84rem; }
    .bx-company .select2-container--default .dx-s2 .select2-selection__arrow { height:32px; }
    .bx-company.on .select2-container--default .dx-s2 { border-color:#C9A227; background:#FFFDF5; }
    .bx-co { display:inline-flex; align-items:center; gap:6px; max-width:100%; color:var(--ink, #111827); text-decoration:none; font-weight:500; }
    .bx-co i { color:#8A6D12; flex:none; }
    .bx-co:hover { color:#8A6D12; text-decoration:underline; }
    .bx-filters .form-control:focus, .bx-filters .form-select:focus { border-color:#C9A227; box-shadow:0 0 0 3px rgba(201,162,39,.15); }
    .bx-search { position:relative; flex:1 1 200px; max-width:300px; }
    .bx-search i { position:absolute; left:11px; top:50%; transform:translateY(-50%); color:var(--ink3); }
    .bx-search input { padding-left:32px; width:100% !important; }
    .bx-filters .on { border-color:#C9A227; background-color:#FFFDF5; }
    .bx-table { width:100%; border-collapse:separate; border-spacing:0; }
    .bx-table th { font-size:.72rem; font-weight:500; color:var(--ink3); padding:10px 14px; border-bottom:1px solid var(--line); background:#FCFCFD; white-space:nowrap; }
    .bx-table td { padding:12px 14px; border-bottom:1px solid var(--line); vertical-align:middle; }
    .bx-table tbody tr:last-child td { border-bottom:0; }
    .bx-table tbody tr { cursor:pointer; }
    .bx-table tbody tr:hover td { background:#FCFCFD; }
    .bx-table .num { text-align:right; white-space:nowrap; }
    .bx-av { width:34px; height:34px; border-radius:50%; display:inline-flex; align-items:center; justify-content:center; font-size:.72rem; font-weight:600; flex:none; }
    .bx-name { font-weight:600; color:#111827; text-decoration:none; }
    .bx-name:hover { color:#8A6D12; }
    .bx-pill { display:inline-flex; align-items:center; gap:6px; height:22px; padding:0 9px; border-radius:999px; font-size:.72rem; font-weight:600; white-space:nowrap; }
    .bx-pill i.d { width:6px; height:6px; border-radius:50%; background:currentColor; display:inline-block; }
    .bx-tag { display:inline-flex; align-items:center; gap:4px; font-size:.72rem; color:var(--ink2); background:#F3F4F6; border-radius:6px; padding:1px 7px; white-space:nowrap; }
    .bx-when { font-size:.72rem; font-weight:600; }
    .bx-when.today { color:#B45309; } .bx-when.now { color:#15803D; }
    .bx-menu { width:30px; height:30px; border-radius:8px; border:0; background:transparent; color:var(--ink3); }
    .bx-menu:hover { background:#F3F4F6; color:#111827; }
    .bx-drop { border:1px solid var(--line); border-radius:10px; box-shadow:0 10px 30px rgba(17,24,39,.08); padding:6px; font-size:.84rem; }
    .bx-foot { padding:10px 14px; border-top:1px solid var(--line); }
    .bx-foot .pagination { margin:0; }
</style>

<div class="bx">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div class="bx-sub">Every stay, from booking to check-out.</div>
        <div class="d-flex gap-2">
            @include('admin.bookings._view-switch', ['current' => 'list'])
            @canroute('admin.bookings.export')<a href="{{ route('admin.bookings.export', request()->only(array_merge($filters, ['view_tab']))) }}" class="bx-btn" title="Download the bookings below as CSV"><i class="bi bi-download"></i>Export CSV</a>@endcanroute
            @canroute('admin.bookings.create')<a href="{{ route('admin.bookings.create') }}" class="bx-btn gold"><i class="bi bi-plus-lg"></i>New booking</a>@endcanroute
        </div>
    </div>

    @if($stats)
    <div class="bx-card bx-kpis">
        <a href="{{ route('admin.bookings.index', ['view_tab' => 'arrivals']) }}" class="bx-kpi">
            <div class="l"><i class="bi bi-box-arrow-in-right"></i>Arriving today</div>
            <div class="v">{{ $stats['arrivals'] }}</div>
            <div class="t">{{ $stats['departures'] }} {{ \Illuminate\Support\Str::plural('departure', $stats['departures']) }} today</div>
        </a>
        <a href="{{ route('admin.bookings.index', ['view_tab' => 'in_house']) }}" class="bx-kpi">
            <div class="l"><i class="bi bi-house-door"></i>In house</div>
            <div class="v">{{ $stats['in_house'] }}</div>
            <div class="t">guests checked in now</div>
        </a>
        <a href="{{ route('admin.bookings.index', ['view_tab' => 'pending']) }}" class="bx-kpi">
            <div class="l" @if($stats['pending']) style="color:#B45309;" @endif><i class="bi bi-hourglass-split"></i>Pending</div>
            <div class="v" @if($stats['pending']) style="color:#B45309;" @endif>{{ $stats['pending'] }}</div>
            <div class="t">waiting to be confirmed</div>
        </a>
        <div class="bx-kpi" title="Confirmed, in-house and checked-out stays arriving this month. Pending, cancelled and no-show bookings are not counted.">
            <div class="l"><i class="bi bi-graph-up"></i>Revenue this month</div>
            <div class="v">{{ $fmt($stats['revenue']) }}</div>
            <div class="t">@if($revDelta !== null)<span class="{{ $revDelta >= 0 ? 'up' : 'down' }}">{{ $revDelta >= 0 ? '↑' : '↓' }} {{ abs($revDelta) }}%</span> vs last month · @endif{{ $stats['nights'] }} confirmed {{ \Illuminate\Support\Str::plural('night', $stats['nights']) }}</div>
        </div>
        <div class="bx-kpi" title="Confirmed and in-house bookings marked Unpaid or Partial (full booking total). Paid, refunded and pending bookings are not counted.">
            <div class="l"><i class="bi bi-wallet2"></i>Payment to collect</div>
            <div class="v">{{ $fmt($stats['unpaid']) }}</div>
            <div class="t">confirmed and in-house stays not marked paid</div>
        </div>
    </div>
    @endif

    <nav class="bx-tabs" aria-label="Booking views">
        @foreach($tabs as $k => $label)
            <a href="{{ route('admin.bookings.index', array_filter(array_merge(request()->only($filters), ['view_tab' => $k]))) }}" class="{{ $tab === (string) $k ? 'on' : '' }}" @if($tab === (string) $k) aria-current="page" @endif>{{ $label }}<span class="n">{{ $tabCounts[$k] }}</span></a>
        @endforeach
    </nav>

    <form method="GET" class="bx-filters" id="bxFilters">
        @if($tab !== '')<input type="hidden" name="view_tab" value="{{ $tab }}">@endif
        <div class="bx-search"><i class="bi bi-search"></i><input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search guest, email, phone, reference…" aria-label="Search bookings"></div>
        <select name="status" class="form-select {{ request('status') ? 'on' : '' }}" aria-label="Status" data-auto>
            <option value="">Any status</option>
            @foreach(Booking::STATUSES as $k => $label)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $label }}</option>@endforeach
        </select>
        <select name="room" class="form-select {{ request('room') ? 'on' : '' }}" aria-label="Room" data-auto>
            <option value="">Any room</option>
            @foreach($rooms as $r)<option value="{{ $r->id }}" @selected((string) request('room') === (string) $r->id)>{{ $r->name }}{{ $r->room_number ? ' #' . $r->room_number : '' }}</option>@endforeach
        </select>
        <div class="bx-company {{ $company ? 'on' : '' }}"><select name="company" class="form-select form-select-sm" aria-label="Company" data-dx-picker data-url="{{ route('admin.companies.search') }}" data-placeholder="Any company" data-submit>@if($company)<option value="{{ $company->id }}" selected>{{ $company->name }}</option>@endif</select></div>
        <select name="source" class="form-select {{ request('source') ? 'on' : '' }}" aria-label="Source" data-auto>
            <option value="">Any source</option>
            <option value="website" @selected(request('source') === 'website')>Website</option>
            <option value="admin" @selected(request('source') === 'admin')>Front desk</option>
        </select>
        <select name="payment" class="form-select {{ request('payment') ? 'on' : '' }}" aria-label="Payment" data-auto>
            <option value="">Any payment</option>
            @foreach(Booking::PAYMENT_STYLES as $k => $p)<option value="{{ $k }}" @selected(request('payment') === $k)>{{ $p['label'] }}</option>@endforeach
        </select>
        <span class="bx-dates"><input type="date" name="date_from" value="{{ request('date_from') }}" class="form-control {{ request('date_from') ? 'on' : '' }}" aria-label="Staying from" title="Staying from" data-auto>
        <span class="bx-muted">–</span>
        <input type="date" name="date_to" value="{{ request('date_to') }}" class="form-control {{ request('date_to') ? 'on' : '' }}" aria-label="Staying until" title="Staying until" data-auto></span>
        @if($hasFilters)<a href="{{ route('admin.bookings.index', array_filter(['view_tab' => $tab])) }}" class="bx-btn" style="border-style:dashed;"><i class="bi bi-x-lg"></i>Clear</a>@endif
    </form>

    <div class="bx-card">
        <div class="table-responsive" style="border-radius:{{ $bookings->hasPages() ? '12px 12px 0 0' : '12px' }};">
        <table class="bx-table">
            <thead>
                <tr><th>Guest</th><th>Company</th><th>Room</th><th>Stay</th><th class="num">Total</th><th>Status</th><th>Booked</th><th style="width:36px;padding:0;"><span class="visually-hidden">Actions</span></th></tr>
            </thead>
            <tbody>
            @forelse($bookings as $b)
                @php
                    $name = trim($b->guest_first_name . ' ' . $b->guest_last_name);
                    $st = Booking::STATUS_STYLES[$b->status] ?? ['bg' => '#F3F4F6', 'fg' => '#4B5563'];
                    $pay = Booking::PAYMENT_STYLES[$b->payment_status] ?? null;
                    $guests = (int) $b->adults + (int) $b->children;
                    $when = null;
                    if (in_array($b->status, ['pending', 'confirmed'], true) && $b->check_in?->isToday()) $when = ['today', 'Arrives today'];
                    elseif ($b->status === 'checked_in' && $b->check_out?->isToday()) $when = ['today', 'Leaves today'];
                    elseif ($b->status === 'checked_in') $when = ['now', 'In house'];
                    elseif (in_array($b->status, ['pending', 'confirmed'], true) && $b->check_in?->isFuture()) $when = ['', 'In ' . $b->check_in->diffForHumans(null, true)];
                @endphp
                <tr onclick="if(!event.target.closest('a,button,form,.dropdown'))location.href='{{ route('admin.bookings.show', $b) }}'">
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            {!! $avatar($name, 'b' . $b->id) !!}
                            <div style="min-width:0;">
                                <a href="{{ route('admin.bookings.show', $b) }}" class="bx-name">{{ $name }}</a>@if($b->people->count() > 1) <span class="bx-muted bx-small" title="{{ $b->people->pluck('full_name')->join(', ') }}">+{{ $b->people->count() - 1 }}</span>@endif @if($b->invoice) <i class="bi bi-lock-fill bx-muted" style="font-size:.7rem;" title="Locked by invoice {{ $b->invoice->number }}"></i>@endif
                                <div class="bx-muted bx-small text-truncate" style="max-width:240px;">{{ $b->booking_reference }} · @contactEmail($b->guest_email)</div>
                            </div>
                        </div>
                    </td>
                    <td style="min-width:150px;max-width:220px;">
                        @if($b->company)
                            <a href="{{ route('admin.bookings.index', array_filter(['view_tab' => $tab, 'company' => $b->company->id])) }}" class="bx-co text-truncate" title="Show {{ $b->company->name }}'s bookings"><i class="bi bi-buildings"></i>{{ $b->company->name }}</a>
                            <div class="bx-muted bx-small" style="white-space:nowrap;">{{ $b->company->typeLabel() }}</div>
                        @else<span class="bx-muted">—</span>@endif
                    </td>
                    <td>
                        @if($b->people->count() > 1)
                            @php $extraRooms = $b->people->pluck('room_id')->unique()->count() - 1; @endphp
                            <div style="white-space:nowrap;" title="{{ $b->roomsLabel() }}">{{ $b->room->name ?? '—' }}@if($extraRooms > 0) <span class="bx-muted">+{{ $extraRooms }} {{ \Illuminate\Support\Str::plural('room', $extraRooms) }}</span>@endif</div>
                            <div class="bx-muted bx-small">{{ $b->people->count() }} people · {{ $guests }} {{ \Illuminate\Support\Str::plural('guest', $guests) }}</div>
                        @else
                        <div style="white-space:nowrap;">{{ $b->room->name ?? '—' }}</div>
                        <div class="bx-muted bx-small">@if($b->room?->room_number)#{{ $b->room->room_number }} · @endif{{ $guests }} {{ \Illuminate\Support\Str::plural('guest', $guests) }}</div>
                        @endif
                    </td>
                    <td style="white-space:nowrap;">
                        <div>{{ $b->check_in?->format('d M') }} – {{ $b->check_out?->format('d M Y') }}</div>
                        <div class="bx-small"><span class="bx-muted">{{ $b->nights }} {{ \Illuminate\Support\Str::plural('night', (int) $b->nights) }}</span>@if($when) · <span class="bx-when {{ $when[0] }}">{{ $when[1] }}</span>@endif</div>
                    </td>
                    <td class="num">
                        <div class="fw-semibold">{{ $currency }} {{ number_format((float) $b->total_amount, 2) }}</div>
                        @if($pay)<div class="bx-small" style="color:{{ $pay['fg'] }};">{{ $pay['label'] }}</div>@endif
                    </td>
                    <td><span class="bx-pill" style="background:{{ $st['bg'] }};color:{{ $st['fg'] }};"><i class="d"></i>{{ Booking::STATUSES[$b->status] ?? ucfirst($b->status) }}</span></td>
                    <td style="white-space:nowrap;">
                        <div class="bx-sub">{{ $b->created_at->format('d M Y') }}</div>
                        <div class="bx-small bx-muted"><i class="bi {{ $b->source === 'admin' ? 'bi-person-workspace' : 'bi-globe2' }} me-1"></i>{{ $b->source === 'admin' ? 'Front desk' : 'Website' }}@if($b->emails->isNotEmpty()) · <i class="bi bi-envelope-check" title="{{ $b->emails->count() }} {{ \Illuminate\Support\Str::plural('email', $b->emails->count()) }} sent"></i>@endif</div>
                    </td>
                    <td class="text-end">
                        <div class="dropdown">
                            <button type="button" class="bx-menu" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="Actions for {{ $name }}"><i class="bi bi-three-dots"></i></button>
                            <ul class="dropdown-menu dropdown-menu-end bx-drop" style="min-width:170px;">
                                <li><a class="dropdown-item rounded" href="{{ route('admin.bookings.show', $b) }}"><i class="bi bi-eye me-2"></i>Open</a></li>
                                @if($b->guest_phone && \App\Support\Contact::visible())<li><a class="dropdown-item rounded" href="tel:{{ $b->guest_phone }}"><i class="bi bi-telephone me-2"></i>Call</a></li>@endif
                                @if($b->guest_email)
                                    @if($me->canRoute('admin.bookings.send-confirmation-email'))
                                        <li><button type="button" class="dropdown-item rounded" data-bm-compose="{{ route('admin.bookings.email-composer', $b) }}"><i class="bi bi-envelope me-2"></i>Email confirmation</button></li>
                                    @elseif(\App\Support\Contact::visible())
                                        <li><a class="dropdown-item rounded" href="mailto:{{ $b->guest_email }}"><i class="bi bi-envelope me-2"></i>Email</a></li>
                                    @endif
                                    @if($b->isComplete() && $me->canRoute('admin.bookings.send-complete-email'))
                                        <li><button type="button" class="dropdown-item rounded" data-bm-compose="{{ route('admin.bookings.email-composer', [$b, 'kind' => 'thank_you']) }}"><i class="bi bi-envelope-heart me-2"></i>Thank-you &amp; review</button></li>
                                    @endif
                                @endif
                                @if(!$b->invoice && $me->canRoute('admin.bookings.destroy'))
                                <li><hr class="dropdown-divider"></li>
                                <li><form action="{{ route('admin.bookings.destroy', $b) }}" method="POST" data-confirm="Permanently delete booking {{ $b->booking_reference }}?">@csrf @method('DELETE')
                                    <button class="dropdown-item rounded text-danger"><i class="bi bi-trash me-2"></i>Delete</button></form></li>
                                @endif
                            </ul>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center py-5">
                    <i class="bi bi-calendar-x fs-2 d-block mb-2" style="color:#C9A22780;"></i>
                    <div class="bx-sub">No bookings{{ $hasFilters || $tab !== '' ? ' match these filters' : ' yet' }}.</div>
                    @if($hasFilters)<a href="{{ route('admin.bookings.index', array_filter(['view_tab' => $tab])) }}" class="bx-small" style="color:#8A6D12;">Clear filters</a>@endif
                </td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
        @if($bookings->hasPages())
            <div class="bx-foot">{{ $bookings->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
</div>

@include('admin.documents._picker')
@include('admin.bookings._email-composer-js')
<script>
// Row menu → open the same email composer as on the booking page.
document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-bm-compose]');
    if (b) { e.preventDefault(); window.bmOpenComposer(b.dataset.bmCompose, b); }
});
// Filters apply as soon as they change; search applies on Enter.
document.querySelectorAll('#bxFilters [data-auto]').forEach(function (el) {
    el.addEventListener('change', function () { el.form.submit(); });
});
</script>
@endsection
