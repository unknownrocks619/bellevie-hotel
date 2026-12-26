@extends('layouts.admin')
@section('page-title', 'Leads & Enquiries')
@section('content')
@php
    use App\Models\Lead;
    $__canMove = auth()->user()->canRoute('admin.leads.status');
    $fmt = fn($v) => $currency . ' ' . number_format((float) $v, 0);
    $statusBook = \App\Models\LeadStatus::book();                          // Settings → Statuses → Lead status
    $stageStyle = $statusBook->all()->map(fn ($s) => $s->pill)->all();     // key => ['bg' => tint, 'fg' => colour]
    $stageLabel = fn ($k) => $statusBook->get($k)?->name ?? ucfirst((string) $k);
    $avatarColors = [['#E0E7FF', '#3730A3'], ['#FCE7F3', '#9D174D'], ['#DCFCE7', '#166534'], ['#FEF3C7', '#92400E'], ['#E0F2FE', '#075985'], ['#F3E8FF', '#6B21A8']];
    $initials = fn (?string $name) => collect(preg_split('/\s+/', trim((string) $name)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('') ?: '?';
    $avatar = function (?string $name, $seed, string $size = '') use ($avatarColors, $initials) {
        [$bg, $fg] = $avatarColors[abs(crc32((string) $seed)) % count($avatarColors)];
        return '<span class="lx-av ' . $size . '" style="background:' . $bg . ';color:' . $fg . ';" title="' . e($name) . '">' . e($initials($name)) . '</span>';
    };
    $status = (string) request('status');
    $tabs = [
        ''           => ['All', $counts['all'], null],
        'open'       => ['Open', $counts['open'], null],
        'mine'       => ['My leads', $counts['mine'], 'bi-person'],
        'attention'  => ['Follow-up due', $counts['attention'], 'bi-alarm'],
        'conference' => ['Conferences', $counts['conference'], 'bi-easel'],
        'won'        => ['Confirmed', $counts['won'], null],
        'lost'       => ['Lost', $counts['lost'], null],
        'spam'       => ['Spam', $counts['spam'], 'bi-shield-exclamation'],
    ];
    $without = fn (...$keys) => route('admin.leads.index', request()->except(array_merge($keys, ['page'])));
    $wonDelta = $stats['won_last_value'] > 0 ? round(($stats['won_value'] - $stats['won_last_value']) / $stats['won_last_value'] * 100) : null;
    $userName = fn ($id) => optional($users->firstWhere('id', (int) $id))->name;
@endphp

<style>
    .lx { --lx-line:#ECEEF1; --lx-line2:#E3E6EA; --lx-ink2:#4B5563; --lx-ink3:#9CA3AF; font-size:.86rem; }
    .lx-card { background:#fff; border:1px solid var(--lx-line); border-radius:12px; }
    .lx-sub { color:var(--lx-ink2); }
    .lx-muted { color:var(--lx-ink3); }
    .lx-btn { display:inline-flex; align-items:center; gap:6px; height:34px; padding:0 13px; border-radius:8px; border:1px solid var(--lx-line2); background:#fff; color:#111827; font-weight:500; font-size:.85rem; text-decoration:none; white-space:nowrap; }
    .lx-btn:hover { border-color:#cfd4da; color:#111827; }
    .lx-btn.gold { background:#C9A227; border-color:#C9A227; color:#fff; }
    .lx-btn.gold:hover { background:#b8931f; }
    .lx-kpis { display:grid; grid-template-columns:repeat(5, minmax(0,1fr)); margin:0 0 1.25rem; }
    .lx-kpi { padding:16px 18px; border-right:1px solid var(--lx-line); color:inherit; text-decoration:none; display:block; }
    .lx-kpi:last-child { border-right:0; }
    a.lx-kpi:hover { background:#FCFCFD; }
    .lx-kpi .l { font-size:.76rem; color:var(--lx-ink2); display:flex; align-items:center; gap:6px; }
    .lx-kpi .v { font-size:1.35rem; font-weight:600; margin-top:6px; letter-spacing:-.01em; color:#111827; line-height:1.2; }
    .lx-kpi .t { font-size:.72rem; margin-top:4px; color:var(--lx-ink3); }
    .lx-bar { display:flex; height:6px; border-radius:999px; overflow:hidden; gap:2px; margin-top:10px; background:#E5E7EB; }
    .lx-views { display:flex; gap:2px; border-bottom:1px solid var(--lx-line2); margin-bottom:14px; overflow-x:auto; }
    .lx-views a { padding:9px 12px; color:var(--lx-ink2); font-weight:500; border-bottom:2px solid transparent; margin-bottom:-1px; display:flex; gap:7px; align-items:center; text-decoration:none; white-space:nowrap; }
    .lx-views a:hover { color:#111827; }
    .lx-views a.on { color:#111827; border-color:#C9A227; }
    .lx-views .n { font-size:.7rem; background:#F3F4F6; color:var(--lx-ink2); border-radius:999px; padding:1px 7px; }
    .lx-views a.on .n { background:#FBF6E6; color:#8A6D12; }
    .lx-views .n.red { background:#FEF2F2; color:#DC2626; }
    .lx-search { display:flex; align-items:center; gap:8px; height:34px; padding:0 11px; border:1px solid var(--lx-line2); border-radius:8px; background:#fff; width:300px; max-width:100%; }
    .lx-search input { border:0; outline:0; flex:1; min-width:0; font-size:.85rem; background:transparent; }
    .lx-search i { color:var(--lx-ink3); }
    .lx-chip { display:inline-flex; align-items:center; gap:6px; height:30px; padding:0 11px; border:1px dashed #d4d8de; border-radius:999px; background:#fff; color:var(--lx-ink2); font-size:.8rem; text-decoration:none; }
    .lx-chip:hover { border-color:#b9bfc7; color:#111827; }
    .lx-chip.set { border-style:solid; background:#FBF6E6; border-color:#F3E6B8; color:#8A6D12; }
    .lx-chip .x { color:#8A6D12; margin-left:2px; }
    .lx-chip::after { display:none; }
    .lx-drop { min-width:230px; padding:10px; border-radius:10px; border:1px solid var(--lx-line2); box-shadow:0 8px 24px rgba(0,0,0,.08); font-size:.85rem; }
    .lx-drop .opt { display:flex; align-items:center; gap:8px; padding:5px 6px; border-radius:6px; cursor:pointer; margin:0; }
    .lx-drop .opt:hover { background:#F7F8FA; }
    .lx-seg { display:inline-flex; border:1px solid var(--lx-line2); border-radius:8px; padding:2px; background:#fff; }
    .lx-seg a { height:28px; padding:0 10px; border-radius:6px; color:var(--lx-ink2); display:flex; gap:6px; align-items:center; text-decoration:none; font-size:.82rem; }
    .lx-seg a.on { background:#F3F4F6; color:#111827; font-weight:600; }
    .lx-table { width:100%; border-collapse:collapse; }
    .lx-table th { font-size:.72rem; font-weight:500; color:var(--lx-ink3); text-align:left; padding:10px 12px; border-bottom:1px solid var(--lx-line); background:#FCFCFD; white-space:nowrap; }
    .lx-table td { padding:12px; }
    .lx-table td:first-child, .lx-table th:first-child { padding-left:16px; }
    .lx-table td {  border-bottom:1px solid var(--lx-line); vertical-align:middle; }
    .lx-table tbody tr { cursor:pointer; }
    .lx-table tbody tr:hover { background:#FAFBFC; }
    .lx-table .num { text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap; }
    .lx-name { font-weight:600; color:#111827; text-decoration:none; }
    .lx-small { font-size:.75rem; }
    .lx-prio { width:3px; height:30px; border-radius:2px; display:inline-block; flex:none; }
    .lx-av { width:30px; height:30px; border-radius:50%; display:inline-flex; align-items:center; justify-content:center; font-size:.68rem; font-weight:600; flex:none; }
    .lx-av.sm { width:24px; height:24px; font-size:.6rem; }
    .lx-pill { display:inline-flex; align-items:center; gap:6px; height:22px; padding:0 9px; border-radius:999px; font-size:.72rem; font-weight:600; white-space:nowrap; }
    .lx-prog { display:flex; align-items:center; gap:6px; margin-top:6px; width:120px; }
    .lx-prog .track { flex:1; height:4px; background:#EEF0F3; border-radius:99px; overflow:hidden; display:block; }
    .lx-prog .fill { display:block; height:100%; background:#C9A227; border-radius:99px; }
    .lx-prog.is-won .fill { background:#16A34A; }
    .lx-prog.is-lost .fill { background:#DC2626; opacity:.5; }
    .lx-prog .pct { font-size:.68rem; color:#6B7280; font-variant-numeric:tabular-nums; min-width:28px; text-align:right; }
    .lx-pill i.d { width:6px; height:6px; border-radius:50%; background:currentColor; display:inline-block; }
    .lx-due { font-size:.78rem; display:inline-flex; align-items:center; gap:5px; white-space:nowrap; color:var(--lx-ink2); }
    .lx-due.over { color:#DC2626; font-weight:600; }
    .lx-due.today { color:#B45309; font-weight:600; }
    .lx-due.ok { color:#15803D; }
    .lx-menu { border:0; background:none; color:var(--lx-ink3); width:28px; height:28px; border-radius:6px; }
    .lx-menu:hover { background:#F3F4F6; color:#111827; }
    .lx-foot { padding:10px 14px; border-top:1px solid var(--lx-line); }
    .lx-foot nav { margin:0; }
    .lx-foot .pagination { margin:0; }
    .lx-foot p.small { margin:0; }
    @media (max-width: 1199px) { .lx-kpis { grid-template-columns:repeat(3, minmax(0,1fr)); } .lx-kpi:nth-child(3) { border-right:0; } .lx-kpi:nth-child(n+4) { border-top:1px solid var(--lx-line); } }
    @media (max-width: 767px) { .lx-kpis { grid-template-columns:repeat(2, minmax(0,1fr)); } .lx-kpi { border-right:0; border-top:1px solid var(--lx-line); } }
    /* board */
    .lb-bar { padding:14px 18px; margin-bottom:14px; }
    .lb-bar .h { display:flex; justify-content:space-between; align-items:baseline; gap:12px; margin-bottom:10px; font-size:.8rem; color:var(--lx-ink2); }
    .lb-bar .h b { font-size:1.05rem; color:var(--lx-ink); font-variant-numeric:tabular-nums; }
    .lb-track { display:flex; gap:2px; height:8px; border-radius:999px; overflow:hidden; background:#F3F4F6; }
    .lb-track span { display:block; height:100%; min-width:3px; }
    .lb-legend { display:flex; flex-wrap:wrap; gap:6px 16px; margin-top:10px; font-size:.76rem; color:var(--lx-ink2); }
    .lb-legend i { width:8px; height:8px; border-radius:50%; display:inline-block; margin-right:6px; }
    .lb-legend b { color:var(--lx-ink); font-weight:600; font-variant-numeric:tabular-nums; margin-left:4px; }
    .board { display:flex; gap:12px; overflow-x:auto; padding-bottom:12px; align-items:flex-start; }
    .board-col { flex:0 0 272px; background:#F7F8FA; border:1px solid var(--lx-line); border-radius:12px; display:flex; flex-direction:column; max-height:calc(100vh - 300px); }
    .board-col.won { background:#F2FBF5; border-color:#D5F0DE; }
    .board-col.lost { background:#F8F9FA; }
    .board-col-head { padding:12px 12px 8px; display:flex; align-items:center; justify-content:space-between; gap:8px; }
    .board-col-head .c { font-size:.74rem; color:var(--lx-ink3); font-weight:600; }
    .board-col-head .sum { font-size:.76rem; color:var(--lx-ink2); font-variant-numeric:tabular-nums; }
    .board-col-body { padding:4px 8px 8px; overflow-y:auto; flex:1; min-height:120px; border-radius:0 0 12px 12px; transition:background .12s; }
    .board-col-body.drag-over { background:rgba(201,162,39,.08); outline:2px dashed var(--lx-gold100); outline-offset:-4px; }
    .board-empty { font-size:.76rem; color:var(--lx-ink3); text-align:center; padding:18px 6px; }
    .lead-card { position:relative; background:#fff; border:1px solid var(--lx-line); border-radius:10px; padding:10px 12px 10px 14px; margin-bottom:8px; font-size:.82rem; overflow:hidden; transition:box-shadow .12s, border-color .12s; }
    .lead-card[draggable=true] { cursor:grab; }
    .lead-card:hover { border-color:#D8DCE1; box-shadow:0 2px 8px rgba(16,24,40,.07); }
    .lead-card::before { content:''; position:absolute; left:0; top:0; bottom:0; width:3px; background:var(--pri, transparent); }
    .lead-card.is-over { border-color:#FCA5A5; }
    .lead-card.is-over::before { background:#DC2626; }
    .lead-card a.stretch { color:inherit; text-decoration:none; }
    .lead-card a.stretch::after { content:''; position:absolute; inset:0; }
    .lead-card .top { display:flex; justify-content:space-between; gap:8px; align-items:flex-start; }
    .lead-card .nm { font-weight:600; color:var(--lx-ink); line-height:1.3; }
    .lead-card .org { color:var(--lx-ink3); font-size:.76rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .lead-card .val { font-weight:600; font-variant-numeric:tabular-nums; white-space:nowrap; font-size:.8rem; }
    .lead-card .tags { display:flex; flex-wrap:wrap; gap:4px; margin-top:8px; }
    .lead-card .lx-tag { font-size:.7rem; padding:1px 6px; }
    .lead-card .foot { display:flex; justify-content:space-between; align-items:center; gap:8px; margin-top:9px; padding-top:8px; border-top:1px dashed var(--lx-line); font-size:.74rem; color:var(--lx-ink3); }
    .lead-card .foot .due-over { color:#DC2626; font-weight:600; }
    .lead-card .foot .due-today { color:#B45309; font-weight:600; }
    .lead-card.dragging { opacity:.5; }
</style>

<div class="lx">
@section('page-sub', 'Group stays, conferences and events moving through the sales pipeline.')
@section('page-actions')
<div class="ph-scope lx">
    @canroute('admin.leads.create')
    <a href="{{ route('admin.leads.create') }}" class="lx-btn gold"><i class="bi bi-plus-lg"></i>New lead</a>
    @endcanroute
</div>
@endsection
<div class="lx-card lx-kpis">
    <div class="lx-kpi"><div class="l">Open leads</div><div class="v">{{ $stats['open'] }}</div>
        <div class="t">@if($stats['new_week'])<span class="text-success"><i class="bi bi-arrow-up-short"></i>{{ $stats['new_week'] }}</span> new this week @else no new leads this week @endif</div></div>
    <a class="lx-kpi" href="{{ route('admin.leads.index', ['view' => $view, 'status' => 'attention']) }}">
        <div class="l"><i class="bi bi-alarm" style="{{ $stats['attention'] ? 'color:#DC2626' : '' }}"></i>Needs follow-up</div>
        <div class="v" style="{{ $stats['attention'] ? 'color:#DC2626' : '' }}">{{ $stats['attention'] }}</div>
        <div class="t">overdue or past decision date</div></a>
    <div class="lx-kpi"><div class="l">Pipeline value</div><div class="v">{{ $fmt($stats['pipeline']) }}</div><div class="t">weighted {{ $fmt($stats['weighted']) }}</div></div>
    <div class="lx-kpi"><div class="l">Confirmed this month</div>
        <div class="v">{{ $stats['won_count'] }} <span class="lx-sub" style="font-size:.8rem;font-weight:500;">· {{ $fmt($stats['won_value']) }}</span></div>
        <div class="t">@if($wonDelta !== null)<span class="{{ $wonDelta >= 0 ? 'text-success' : 'text-danger' }}"><i class="bi bi-arrow-{{ $wonDelta >= 0 ? 'up' : 'down' }}-short"></i>{{ abs($wonDelta) }}%</span> vs last month @else no wins last month to compare @endif</div></div>
    <div class="lx-kpi"><div class="l">Confirmation rate this month</div><div class="v">{{ $stats['win_rate'] !== null ? $stats['win_rate'] . '%' : '—' }}</div>
        @if($stats['won_count'] + $stats['lost_count'] > 0)
            <div class="lx-bar" title="{{ $stats['won_count'] }} confirmed, {{ $stats['lost_count'] }} lost"><span style="flex:{{ $stats['won_count'] }};background:#16A34A;"></span><span style="flex:{{ $stats['lost_count'] }};background:#E5E7EB;"></span></div>
        @else <div class="t">no leads closed yet</div> @endif
    </div>
</div>

<nav class="lx-views" aria-label="Lead views">
    @foreach($tabs as $k => [$label, $n, $icon])
        <a href="{{ route('admin.leads.index', array_merge(request()->except('status', 'page'), $k !== '' ? ['status' => $k] : [])) }}" class="{{ $status === (string) $k ? 'on' : '' }}">
            @if($icon)<i class="bi {{ $icon }}"></i>@endif{{ $label }} <span class="n {{ $k === 'attention' && $n ? 'red' : '' }}">{{ $n }}</span>
        </a>
    @endforeach
</nav>

@if($status === 'spam')
    <div class="lx-card d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3" style="padding:12px 16px;border-color:#F3D9A4;background:#FFFBF0;">
        <div class="lx-sub"><i class="bi bi-shield-exclamation me-1" style="color:#B45309;"></i>Junk enquiries are filed here automatically (random names, bot sign-ups, spam links). They send no alerts and are left out of the pipeline, counts and reports. Use <b>Not spam</b> on any real one.</div>
        @if($counts['spam'])
            @canroute('admin.leads.spam.purge')
            <form action="{{ route('admin.leads.spam.purge') }}" method="POST" data-confirm="Delete all {{ $counts['spam'] }} spam leads?">@csrf @method('DELETE')
                <button class="lx-btn" style="color:#dc3545;"><i class="bi bi-trash"></i>Delete all spam</button></form>
            @endcanroute
        @endif
    </div>
@endif

<form data-ajax-list method="GET" id="lxFilters" class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <input type="hidden" name="view" value="{{ $view }}">
    @if($status !== '')<input type="hidden" name="status" value="{{ $status }}">@endif
    <div class="d-flex align-items-center flex-wrap gap-2" style="flex:1;min-width:0;">
        <label class="lx-search mb-0"><i class="bi bi-search"></i><input type="search" name="search" value="{{ request('search') }}" placeholder="Search name, company, email, phone, ref…" aria-label="Search leads"></label>

        {{-- Stage --}}
        <div class="dropdown">
            <a href="#" class="lx-chip {{ $stages ? 'set' : '' }}" data-bs-toggle="dropdown" data-bs-auto-close="outside" role="button" aria-expanded="false">
                <i class="bi {{ $stages ? 'bi-diagram-3' : 'bi-plus' }}"></i>{{ $stages ? 'Stage: ' . collect($stages)->map(fn ($s) => $stageLabel($s))->join(', ') : 'Stage' }}
                @if($stages)<span class="x" onclick="event.stopPropagation();location.href='{{ $without('stage') }}'" role="button" aria-label="Clear stage filter"><i class="bi bi-x"></i></span>@endif
            </a>
            <div class="dropdown-menu lx-drop">
                @foreach($statusBook->all() as $k => $s)
                    <label class="opt"><input type="checkbox" class="form-check-input m-0" name="stage[]" value="{{ $k }}" @checked(in_array($k, $stages, true))>
                        <span class="lx-pill" style="background:{{ $stageStyle[$k]['bg'] }};color:{{ $stageStyle[$k]['fg'] }};"><i class="d"></i>{{ $s->name }}</span></label>
                @endforeach
                <div class="d-flex justify-content-between mt-2"><a href="{{ $without('stage') }}" class="btn btn-sm btn-link px-1">Clear</a><button class="lx-btn gold" style="height:30px;">Apply</button></div>
            </div>
        </div>

        {{-- Source / Priority / Owner --}}
        @foreach([
            'source'   => ['Source', Lead::SOURCES, request('source') ? (Lead::SOURCES[request('source')] ?? request('source')) : null],
            'priority' => ['Priority', collect(Lead::PRIORITIES)->map->label->all(), request('priority') ? (Lead::PRIORITIES[request('priority')]['label'] ?? null) : null],
            'assigned' => ['Owner', ['none' => 'Unassigned'] + ($seesAll ? $users : $users->where('id', auth()->id()))->pluck('name', 'id')->all(), request('assigned') ? (request('assigned') === 'none' ? 'Unassigned' : $userName(request('assigned'))) : null],
        ] as $param => [$label, $options, $current])
            <div class="dropdown">
                <a href="#" class="lx-chip {{ $current ? 'set' : '' }}" data-bs-toggle="dropdown" role="button" aria-expanded="false">
                    <i class="bi {{ $current ? 'bi-funnel' : 'bi-plus' }}"></i>{{ $current ? "$label: $current" : $label }}
                    @if($current)<span class="x" onclick="event.stopPropagation();location.href='{{ $without($param) }}'" role="button" aria-label="Clear {{ strtolower($label) }} filter"><i class="bi bi-x"></i></span>@endif
                </a>
                <div class="dropdown-menu lx-drop" style="max-height:320px;overflow-y:auto;">
                    @foreach($options as $k => $v)
                        <a class="opt text-decoration-none text-dark {{ (string) request($param) === (string) $k ? 'fw-semibold' : '' }}" href="{{ route('admin.leads.index', array_merge(request()->except($param, 'page'), [$param => $k])) }}">
                            @if($param === 'priority')<span class="lx-prio" style="height:12px;background:{{ Lead::PRIORITIES[$k]['color'] }}"></span>@endif{{ $v }}
                            @if((string) request($param) === (string) $k)<i class="bi bi-check2 ms-auto"></i>@endif
                        </a>
                    @endforeach
                </div>
            </div>
        @endforeach

        {{-- Dates --}}
        @php $hasDates = request('from') || request('to'); @endphp
        <div class="dropdown">
            <a href="#" class="lx-chip {{ $hasDates ? 'set' : '' }}" data-bs-toggle="dropdown" data-bs-auto-close="outside" role="button" aria-expanded="false">
                <i class="bi {{ $hasDates ? 'bi-calendar3' : 'bi-plus' }}"></i>
                @if($hasDates)Dates: {{ request('from') ? \Carbon\Carbon::parse(request('from'))->format('d M') : '…' }} – {{ request('to') ? \Carbon\Carbon::parse(request('to'))->format('d M') : '…' }}@else Stay / event dates @endif
                @if($hasDates)<span class="x" onclick="event.stopPropagation();location.href='{{ $without('from', 'to') }}'" role="button" aria-label="Clear date filter"><i class="bi bi-x"></i></span>@endif
            </a>
            <div class="dropdown-menu lx-drop">
                <label class="lx-small lx-sub mb-1" for="lxFrom">From</label>
                <input type="date" id="lxFrom" name="from" value="{{ request('from') }}" class="form-control form-control-sm mb-2">
                <label class="lx-small lx-sub mb-1" for="lxTo">To</label>
                <input type="date" id="lxTo" name="to" value="{{ request('to') }}" class="form-control form-control-sm mb-2">
                <div class="d-flex justify-content-between"><a href="{{ $without('from', 'to') }}" class="btn btn-sm btn-link px-1">Clear</a><button class="lx-btn gold" style="height:30px;">Apply</button></div>
            </div>
        </div>

        @if(request()->hasAny(['search', 'stage', 'source', 'priority', 'assigned', 'from', 'to']))
            <a href="{{ route('admin.leads.index', array_filter(['view' => $view, 'status' => $status ?: null])) }}" class="btn btn-sm btn-link text-decoration-none" style="color:#8A6D12;">Clear all</a>
        @endif
    </div>
    <div data-full-load class="lx-seg align-self-start" role="group" aria-label="Layout">
        <a href="{{ route('admin.leads.index', array_merge(request()->except('view', 'page'), ['view' => 'list'])) }}" class="{{ $view === 'list' ? 'on' : '' }}"><i class="bi bi-list-ul"></i>List</a>
        <a href="{{ route('admin.leads.index', array_merge(request()->except('view', 'page'), ['view' => 'board'])) }}" class="{{ $view === 'board' ? 'on' : '' }}"><i class="bi bi-kanban"></i>Board</a>
    </div>
</form>

@if($view === 'list')
<div class="lx-card" style="overflow:visible;">
    <div class="table-responsive" style="border-radius:{{ $leads->hasPages() ? '12px 12px 0 0' : '12px' }};">
    <table class="lx-table">
        <thead>
            <tr><th>Lead</th><th>Enquiry</th><th>Dates</th><th class="num">Value</th><th>Stage</th><th>Next step</th><th>Owner</th><th style="width:36px;padding:0;"><span class="visually-hidden">Actions</span></th></tr>
        </thead>
        <tbody>
        @forelse($leads as $lead)
            @php
                $st = $stageStyle[$lead->status] ?? Lead::stageStyle(null);
                $rooms = (float) ($lead->room_qty ?? 0);
                $fu = $lead->next_follow_up_at;
                // Next step: the most urgent thing to do with this lead.
                if ($lead->status === 'won') {
                    $next = ['ok', 'bi-check2-circle', $lead->booking ? 'Booked · ' . $lead->booking->booking_reference : 'Confirmed ' . ($lead->closed_at?->format('d M Y') ?? '')];
                } elseif ($lead->status === 'lost') {
                    $next = ['', 'bi-x-circle', Lead::LOST_REASONS[$lead->lost_reason] ?? 'Lost'];
                } elseif ($lead->is_decision_overdue) {
                    $days = (int) $lead->expected_decision_date->diffInDays(today());
                    $next = ['over', 'bi-exclamation-circle', 'Decision overdue · ' . $days . 'd'];
                } elseif ($fu && $fu->isPast()) {
                    $next = ['over', 'bi-alarm', 'Follow-up overdue · ' . $fu->diffForHumans(null, true)];
                } elseif ($fu && $fu->isToday()) {
                    $next = ['today', 'bi-alarm', 'Today, ' . $fu->format('g:i A')];
                } elseif ($fu && $fu->isTomorrow()) {
                    $next = ['', 'bi-calendar-event', 'Tomorrow, ' . $fu->format('g:i A')];
                } elseif ($fu) {
                    $next = ['', 'bi-calendar-event', $fu->diffInDays(now()) < 7 ? $fu->format('D, g:i A') : $fu->format('d M Y')];
                } else {
                    $next = ['', 'bi-dash-circle', 'No follow-up set'];
                }
            @endphp
            <tr onclick="if(!event.target.closest('a,button,form,.dropdown'))location.href='{{ route('admin.leads.show', $lead) }}'">
                <td>
                    <div class="d-flex align-items-center gap-2">
                        <span class="lx-prio" style="background:{{ Lead::PRIORITIES[$lead->priority]['color'] ?? '#D1D5DB' }}" title="{{ Lead::PRIORITIES[$lead->priority]['label'] ?? '' }} priority"></span>
                        {!! $avatar($lead->contact_name, 'lead' . $lead->id) !!}
                        <div style="min-width:0;">
                            <a href="{{ route('admin.leads.show', $lead) }}" class="lx-name">{{ $lead->contact_name }}</a>
                            <div class="lx-muted lx-small text-truncate" style="max-width:220px;">{{ $lead->organization ?: (Lead::SOURCES[$lead->source] ?? $lead->source) }} · {{ $lead->reference }}</div>
                            @if($lead->creator)<div class="lx-muted lx-small text-truncate" style="max-width:220px;" title="Entered in the admin by {{ $lead->creator->name }} on {{ $lead->created_at->format('d M Y, g:i A') }}"><i class="bi bi-person-plus me-1"></i>Created by {{ $lead->creator->name }}</div>@endif
                        </div>
                    </div>
                </td>
                <td>
                    <div style="line-height:1.3;">{{ $lead->enquiryLabel() }}</div>
                    <div class="lx-muted lx-small" style="white-space:nowrap;">
                        @if($lead->needs_conference)<i class="bi bi-easel"></i> {{ $lead->conference_pax ?? '?' }} pax{{ $lead->conference_days ? ' · ' . $lead->conference_days . ' ' . \Illuminate\Support\Str::plural('day', $lead->conference_days) : '' }}
                        @elseif($rooms > 0)<i class="bi bi-door-open"></i> {{ rtrim(rtrim(number_format($rooms, 2), '0'), '.') }} {{ \Illuminate\Support\Str::plural('room', $rooms) }}{{ $lead->nights ? ' · ' . $lead->nights . ' ' . \Illuminate\Support\Str::plural('night', $lead->nights) : '' }}
                        @elseif($lead->adults)<i class="bi bi-people"></i> {{ $lead->adults }} adults
                        @endif
                    </div>
                </td>
                <td class="lx-sub" style="white-space:nowrap;">
                    @if($lead->check_in){{ $lead->check_in->format('d M') }}@if($lead->check_out) – {{ $lead->check_out->format('d M') }}@endif
                    @elseif($lead->conference_start_date){{ $lead->conference_start_date->format('d M') }}
                    @else<span class="lx-muted">—</span>@endif
                </td>
                <td class="num {{ $lead->estimated_value > 0 ? 'fw-semibold' : 'lx-muted' }}">{{ $lead->estimated_value > 0 ? $fmt($lead->estimated_value) : '—' }}</td>
                @php $pg = $lead->progress; @endphp
                <td>
                    @if($lead->isSpam())<span class="lx-pill" style="background:#FEF5E7;color:#B45309;" title="{{ $lead->spam_reason }}"><i class="bi bi-shield-exclamation"></i>Spam</span>
                    @else<span class="lx-pill" style="background:{{ $st['bg'] }};color:{{ $st['fg'] }};"><i class="d"></i>{{ $lead->status_label }}</span>@endif
                    @if(in_array($lead->id, $invoicedIds ?? [], true))<span class="lx-pill" style="background:#0D1B2A;color:#fff;" title="Invoiced: the stage is locked (an open lead can still be marked Confirmed or Lost)"><i class="bi bi-lock-fill"></i>Invoiced</span>@endif
                    <div class="lx-prog {{ $pg['lost'] ? 'is-lost' : ($pg['won'] ? 'is-won' : '') }}" title="{{ $pg['label'] }}" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pg['pct'] }}" aria-label="Progress">
                        <span class="track"><span class="fill" style="width:{{ $pg['pct'] }}%;"></span></span><span class="pct">{{ $pg['lost'] ? '—' : $pg['pct'] . '%' }}</span>
                    </div>
                </td>
                <td><span class="lx-due {{ $next[0] }}"><i class="bi {{ $next[1] }}"></i>{{ $next[2] }}</span></td>
                <td>@if($lead->assignee){!! $avatar($lead->assignee->name, 'user' . $lead->assignee->id, 'sm') !!}@else<span class="lx-av sm" style="background:#F3F4F6;color:#9CA3AF;" title="Unassigned"><i class="bi bi-person-dash"></i></span>@endif</td>
                <td class="text-end">
                    <div class="dropdown">
                        <button type="button" class="lx-menu" data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false" aria-label="Actions for {{ $lead->contact_name }}"><i class="bi bi-three-dots"></i></button>
                        <ul class="dropdown-menu dropdown-menu-end lx-drop" style="min-width:170px;">
                            <li><a class="dropdown-item rounded" href="{{ route('admin.leads.show', $lead) }}"><i class="bi bi-eye me-2"></i>Open</a></li>
                            @contacts
                            @if($lead->phone)<li><a class="dropdown-item rounded" href="tel:{{ $lead->phone }}"><i class="bi bi-telephone me-2"></i>Call</a></li>@endif
                            @if($lead->email)<li><a class="dropdown-item rounded" href="mailto:{{ $lead->email }}"><i class="bi bi-envelope me-2"></i>Email</a></li>@endif
                            @endcontacts
                            @canroute('admin.leads.edit')
                            <li><a class="dropdown-item rounded" href="{{ route('admin.leads.edit', $lead) }}"><i class="bi bi-pencil me-2"></i>Edit</a></li>
                            @endcanroute
                            @if($lead->isSpam())
                                @canroute('admin.leads.spam.restore')
                                <li><form action="{{ route('admin.leads.spam.restore', $lead) }}" method="POST">@csrf @method('DELETE')
                                    <button class="dropdown-item rounded"><i class="bi bi-check2-circle me-2"></i>Not spam</button></form></li>
                                @endcanroute
                            @elseif(!$lead->spamBlocker())
                                @canroute('admin.leads.spam')
                                <li><form action="{{ route('admin.leads.spam', $lead) }}" method="POST" data-confirm="Move lead {{ $lead->reference }} to Spam?">@csrf
                                    <button class="dropdown-item rounded"><i class="bi bi-shield-exclamation me-2"></i>Mark as spam</button></form></li>
                                @endcanroute
                            @endif
                            @canroute('admin.leads.destroy')
                            <li><hr class="dropdown-divider"></li>
                            <li><form action="{{ route('admin.leads.destroy', $lead) }}" method="POST" data-confirm="Delete lead {{ $lead->reference }}?">@csrf @method('DELETE')
                                <button class="dropdown-item rounded text-danger"><i class="bi bi-trash me-2"></i>Delete</button></form></li>
                            @endcanroute
                        </ul>
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-center py-5" style="cursor:default;">
                <i class="bi bi-inbox fs-2 d-block mb-2" style="color:#C9A22780;"></i>
                @if($status === 'spam' && !request()->hasAny(['search', 'source', 'priority', 'assigned', 'from', 'to']))
                    <div class="fw-semibold">No spam</div>
                    <div class="lx-sub lx-small">Junk enquiries from the website forms will appear here.</div>
                @elseif(request()->hasAny(['search', 'stage', 'source', 'priority', 'assigned', 'from', 'to', 'status']))
                    <div class="fw-semibold">No leads match these filters</div>
                    <div class="lx-sub lx-small mb-2">Try another view or clear the filters.</div>
                    <a href="{{ route('admin.leads.index', ['view' => 'list']) }}" class="lx-btn">Show all leads</a>
                @else
                    <div class="fw-semibold">Record your first enquiry</div>
                    <div class="lx-sub lx-small mb-2">Leads from the website contact and conference forms also appear here.</div>
                    @canroute('admin.leads.create')<a href="{{ route('admin.leads.create') }}" class="lx-btn gold">New lead</a>@endcanroute
                @endif
            </td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    @if($leads->hasPages())
        <div class="lx-foot">{{ $leads->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
    @endif
</div>

@else
@php
    $openKeys = $statusBook->openKeys();
    $stageSums = $statusBook->all()->map(fn ($s, $k) => (float) $leads->get($k, collect())->sum('estimated_value'));
    $openSum = $stageSums->only($openKeys)->sum();
    $barTotal = $openSum + $stageSums->get('won', 0);
@endphp
<div class="lx-card lb-bar">
    <div class="h"><span>Open pipeline <b>{{ $fmt($openSum) }}</b></span><span>Confirmed <b style="color:#15803D;">{{ $fmt($stageSums->get('won', 0)) }}</b></span></div>
    <div class="lb-track" role="img" aria-label="Pipeline value by stage">
        @if($barTotal > 0)
            @foreach(array_merge($openKeys, ['won']) as $k)
                @if($stageSums[$k] > 0)<span style="width:{{ round($stageSums[$k] / $barTotal * 100, 2) }}%;background:{{ $stageStyle[$k]['fg'] }};" title="{{ $stageLabel($k) }}: {{ $fmt($stageSums[$k]) }}"></span>@endif
            @endforeach
        @endif
    </div>
    <div class="lb-legend">
        @foreach(array_merge($openKeys, ['won']) as $k)
            <span><i style="background:{{ $stageStyle[$k]['fg'] }};"></i>{{ $stageLabel($k) }}<b>{{ $fmt($stageSums[$k]) }}</b></span>
        @endforeach
    </div>
</div>

<div class="board" id="leadBoard">
    @foreach($statusBook->all() as $key => $s)
        @php $col = $leads->get($key, collect()); $st = $stageStyle[$key] ?? ['bg' => '#F3F4F6', 'fg' => '#4B5563']; @endphp
        <div class="board-col {{ $key }}">
            <div class="board-col-head">
                <span class="d-flex align-items-center gap-2"><span class="lx-pill" style="background:{{ $st['bg'] }};color:{{ $st['fg'] }};"><i class="d"></i>{{ $s->name }}</span><span class="c">{{ $col->count() }}</span></span>
                @if($col->sum('estimated_value') > 0)<span class="sum">{{ $fmt($col->sum('estimated_value')) }}</span>@endif
            </div>
            <div class="board-col-body" data-status="{{ $key }}">
                @forelse($col as $lead)
                    @php
                        $over = $lead->is_follow_up_overdue || $lead->is_decision_overdue;
                        $rooms = (float) ($lead->room_qty ?? 0);
                        $date = $lead->check_in ?? $lead->conference_start_date;
                        $fu = $lead->next_follow_up_at;
                    @endphp
                    @php
                        $won = [
                            'name'     => $lead->contact_name,
                            'room'     => ($lead->wantsRooms() || $rooms > 0) && !in_array($lead->id, $invoicedIds ?? [], true),
                            'booked'   => $lead->createdBookings->pluck('booking_reference')->push($lead->booking?->booking_reference)->filter()->unique()->join(', '),
                        ] + $lead->wonDates();
                    @endphp
                    <div class="lead-card {{ $over ? 'is-over' : '' }}" data-won="{{ json_encode($won) }}" draggable="{{ $__canMove && !(in_array($lead->id, $invoicedIds ?? [], true) && in_array($lead->status, ['won', 'lost'], true)) ? 'true' : 'false' }}" @if(in_array($lead->id, $invoicedIds ?? [], true)) data-invoiced="1" @endif data-id="{{ $lead->id }}" data-url="{{ route('admin.leads.status', $lead) }}" style="--pri:{{ Lead::PRIORITIES[$lead->priority]['color'] ?? 'transparent' }};">
                        <div class="top">
                            <div style="min-width:0;">
                                <a class="stretch nm" href="{{ route('admin.leads.show', $lead) }}" draggable="false">{{ $lead->contact_name }}</a>
                                @if($lead->organization)<div class="org">{{ $lead->organization }}</div>@endif
                            </div>
                            @if($lead->estimated_value > 0)<span class="val">{{ $fmt($lead->estimated_value) }}</span>@endif
                        </div>
                        @if($date || $rooms > 0 || $lead->needs_conference || in_array($lead->id, $invoicedIds ?? [], true))
                        <div class="tags">
                            @if(in_array($lead->id, $invoicedIds ?? [], true))<span class="lx-tag" style="background:#0D1B2A;color:#fff;border-color:#0D1B2A;"><i class="bi bi-receipt"></i>Invoiced</span>@endif
                            @if($date)<span class="lx-tag"><i class="bi bi-calendar3"></i>{{ $date->format('d M') }}@if($lead->check_out && $lead->check_in) – {{ $lead->check_out->format('d M') }}@endif</span>@endif
                            @if($rooms > 0)<span class="lx-tag"><i class="bi bi-door-open"></i>{{ rtrim(rtrim(number_format($rooms, 2), '0'), '.') }} {{ \Illuminate\Support\Str::plural('room', $rooms) }}</span>@endif
                            @if($lead->needs_conference)<span class="lx-tag"><i class="bi bi-easel"></i>{{ $lead->conference_pax ? $lead->conference_pax . ' pax' : 'Conference' }}</span>@endif
                        </div>
                        @endif
                        <div class="foot">
                            <span>
                                @if($key === 'won')<i class="bi bi-check2-circle" style="color:#16A34A;"></i> {{ $lead->booking?->booking_reference ?? ($lead->closed_at ? 'Confirmed ' . $lead->closed_at->format('d M') : 'Confirmed') }}
                                @elseif($key === 'lost'){{ Lead::LOST_REASONS[$lead->lost_reason] ?? 'Lost' }}
                                @elseif($lead->is_decision_overdue)<span class="due-over"><i class="bi bi-exclamation-circle"></i> Decision overdue</span>
                                @elseif($fu && $fu->isPast())<span class="due-over"><i class="bi bi-alarm"></i> Follow-up {{ $fu->isToday() ? 'today' : $fu->diffForHumans(['parts' => 1, 'short' => true]) }}</span>
                                @elseif($fu && $fu->isToday())<span class="due-today"><i class="bi bi-alarm"></i> Follow-up today</span>
                                @elseif($fu)<i class="bi bi-alarm"></i> {{ $fu->isTomorrow() ? 'Tomorrow' : $fu->format('d M') }}
                                @else{{ $lead->reference }}@endif
                            </span>
                            @if($lead->assignee){!! $avatar($lead->assignee->name, 'user' . $lead->assignee->id, 'sm') !!}@else<span class="lx-av sm" style="background:#F3F4F6;color:#9CA3AF;" title="Unassigned"><i class="bi bi-person-dash"></i></span>@endif
                        </div>
                    </div>
                @empty
                    <div class="board-empty">{{ $__canMove ? 'Drop leads here' : 'No leads' }}</div>
                @endforelse
            </div>
        </div>
    @endforeach
</div>

<div class="modal fade" id="lostModal" tabindex="-1"><div class="modal-dialog modal-sm modal-dialog-centered"><div class="modal-content">
    <div class="modal-header"><h6 class="modal-title">Why was this lead lost?</h6></div>
    <div class="modal-body">
        <select id="lostReasonSelect" class="form-select">@foreach(Lead::LOST_REASONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
    </div>
    <div class="modal-footer"><button class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-sm btn-danger" id="lostConfirm">Mark Lost</button></div>
</div></div></div>
@endif
</div>{{-- .lx --}}
@endsection

@if($view === 'board')
@push('page_script')
@include('admin.leads._won-flow')
<script>
(function () {
    const token = document.querySelector('meta[name=csrf-token]').content;
    let dragged = null, origin = null;
    const modal = new bootstrap.Modal(document.getElementById('lostModal'));
    let pending = null;

    document.addEventListener('dragstart', e => {
        const c = e.target.closest && e.target.closest('.lead-card');
        if (c) { dragged = c; origin = c.parentElement; c.classList.add('dragging'); }
    });
    document.addEventListener('dragend', e => { e.target.closest && e.target.closest('.lead-card')?.classList.remove('dragging'); });

    // Confirmed asks about the booking first; the card goes back if it is cancelled or the room isn't free.
    async function win(card, from) {
        const choice = await leadWonAsk(JSON.parse(card.dataset.won));
        if (!choice || !(await leadWonSend(card.dataset.url, choice))) from.appendChild(card);
    }

    async function move(card, status, lostReason) {
        const res = await fetch(card.dataset.url, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify({ status, lost_reason: lostReason })
        });
        if (!res.ok) {
            origin.appendChild(card);
            const body = await res.json().catch(() => ({}));
            appAlert((body.errors && Object.values(body.errors)[0]?.[0]) || body.message || 'Could not move lead.');
            return;
        }
        location.reload();
    }

    document.querySelectorAll('.board-col-body').forEach(col => {
        col.addEventListener('dragover', e => { e.preventDefault(); col.classList.add('drag-over'); });
        col.addEventListener('dragleave', () => col.classList.remove('drag-over'));
        col.addEventListener('drop', e => {
            e.preventDefault(); col.classList.remove('drag-over');
            if (!dragged || col === origin) return;
            col.querySelector('.board-empty')?.remove();
            col.prepend(dragged);
            if (col.dataset.status === 'lost') { pending = dragged; modal.show(); return; }
            if (col.dataset.status === 'won') { win(dragged, origin); return; }
            move(dragged, col.dataset.status);
        });
    });

    document.getElementById('lostConfirm').addEventListener('click', () => {
        modal.hide();
        if (pending) move(pending, 'lost', document.getElementById('lostReasonSelect').value);
        pending = null;
    });
    document.getElementById('lostModal').addEventListener('hidden.bs.modal', () => { if (pending) { origin.appendChild(pending); pending = null; } });
})();
</script>
@endpush
@endif
