@extends('layouts.admin')
@section('page-title', 'Door cards mockup')
@section('content')
@include('admin.sheet._ui')
@php
    use App\Services\Sheet\DoorCardCheck;
    $now = $m['now'];
    $reader = $m['reader'];
    $c = $m['counts'];
    $verdicts = DoorCardCheck::VERDICTS;
    $stateChip = ['in_house' => ['green', 'In house'], 'arriving' => ['blue', 'Arriving'], 'left' => ['grey', 'Checked out'], 'empty' => ['grey', 'Empty']];
    $multi = $m['buildings']->count() > 1;
    $byBuilding = $m['rows']->groupBy(fn ($r) => $r['room']->building_id);
    $stage = $m['stage'];
    $stageText = [
        'none'    => ['gold', 'bi-plug', 'No reader yet', 'Make a reader on the Set up tab. Until it exists and Start integration is pressed, no card data is accepted, so every room below shows only what the Daily Sheet says.'],
        'made'    => ['amber', 'bi-pause-circle', 'Integration not started', 'The reader has a token but Start integration has not been pressed, so the server refuses everything it sends. No connection is accepted and every card column stays empty.'],
        'started' => ['blue', 'bi-hourglass-split', 'Started, waiting for the reader', 'The server accepts the reader now but it has not reported yet. Card columns fill in as soon as it does.'],
        'preview' => ['blue', 'bi-eye', 'Receiving data, not live', 'BTLock\'s doors and cards are arriving. Staff cannot see any of this yet. Check that every door is bound to the right room and every check-in has the card you expect, confirm the matches in Set up, then press Go live.'],
        'live'    => ['green', 'bi-check2-circle', 'Live', 'Staff with the permission see the warnings. This page is the same data, room by room.'],
    ][$stage];
    $tiles = [
        ['house',    $c['in_house'],  'rooms in house',                   'bi-people',               ''],
        ['withcard', $c['with_card'], 'in-house rooms with a live card',  'bi-credit-card-2-front',  $c['in_house'] && $c['with_card'] < $c['in_house'] ? 'warn' : ''],
        ['soon',     $c['expiring'],  'rooms with a card ending in ' . DoorCardCheck::SOON_HOURS . ' h', 'bi-hourglass-split', $c['expiring'] ? 'warn' : ''],
        ['check',    $c['check'],     'rooms to check',                   'bi-exclamation-triangle', $c['check'] ? 'warn' : ''],
        ['sugg',     $c['suggested'], 'rooms whose door match is not confirmed', 'bi-question-circle', $c['suggested'] ? 'warn' : ''],
        ['nodoor',   $c['no_door'],   'rooms with no door matched',       'bi-door-closed',          ''],
    ];
    $legend = [['ok', 'Matches'], ['check', 'Check'], ['ready', 'Card made ahead / no card yet'], ['idle', 'Empty / not started'], ['no_door', 'No door matched']];
@endphp
<style>
    .mk-banner { display:flex; gap:12px; align-items:flex-start; padding:13px 16px; border-radius:12px; background:#0D1B2A; color:#F8F5E8; margin-bottom:12px; }
    .mk-banner i { color:var(--gold); font-size:1.15rem; margin-top:1px; } .mk-banner b { color:#fff; }
    .mk-stage { display:flex; gap:12px; align-items:flex-start; padding:13px 16px; border-radius:12px; border:1px solid #CBD2DA; background:#fff; margin-bottom:16px; box-shadow:0 1px 2px rgba(13,27,42,.06); }
    .mk-stage .ico { width:36px; height:36px; border-radius:10px; display:inline-flex; align-items:center; justify-content:center; flex:0 0 auto; background:#F3F4F6; font-size:1.05rem; }
    .mk-stage.green .ico { background:#ECFDF3; color:#15803D; } .mk-stage.amber .ico { background:#FEF5E7; color:#B45309; } .mk-stage.blue .ico { background:#EFF6FF; color:#1D4ED8; } .mk-stage.gold .ico { background:#FBF6E6; color:var(--gold7); }
    .mk-stats { display:grid; grid-template-columns:repeat(6, minmax(0,1fr)); gap:12px; margin-bottom:16px; }
    .mk-stat { text-align:left; background:#fff; border:1px solid #CBD2DA; box-shadow:0 1px 2px rgba(13,27,42,.06); border-radius:14px; padding:12px 14px; cursor:pointer; display:flex; gap:10px; align-items:center; transition:box-shadow .12s, border-color .12s; font:inherit; color:inherit; }
    .mk-stat:hover { border-color:#cfd4da; box-shadow:0 2px 8px rgba(13,27,42,.06); }
    .mk-stat.on { border-color:var(--navy); box-shadow:0 0 0 2px var(--navy); }
    .mk-stat .ic { width:34px; height:34px; border-radius:10px; background:#F3F4F6; color:var(--ink2); display:inline-flex; align-items:center; justify-content:center; flex:0 0 auto; }
    .mk-stat.warn .ic { background:#FEF5E7; color:#B45309; } .mk-stat.warn .v { color:#B45309; }
    .mk-stat .v { font-size:1.35rem; font-weight:600; line-height:1.1; font-variant-numeric:tabular-nums; } .mk-stat .l { font-size:.72rem; color:var(--ink2); margin-top:2px; line-height:1.25; }
    .mk-bar { display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-bottom:12px; }
    .mk-chips { display:flex; gap:6px; flex-wrap:wrap; }
    .mk-chip { border:1px solid var(--line2); background:#fff; border-radius:999px; height:30px; padding:0 13px; font-size:.78rem; font-weight:500; color:var(--ink2); cursor:pointer; display:inline-flex; align-items:center; gap:6px; }
    .mk-chip:hover { border-color:#cfd4da; } .mk-chip.on { background:var(--navy); border-color:var(--navy); color:#fff; }
    .mk-search { position:relative; width:320px; max-width:100%; margin-left:auto; } .mk-search i { position:absolute; left:11px; top:9px; color:var(--ink3); } .mk-search input { padding-left:32px; height:34px; }
    .mk-seg { display:inline-flex; border:1px solid var(--line2); border-radius:8px; overflow:hidden; } .mk-seg button { border:0; background:#fff; height:32px; padding:0 12px; font-size:.78rem; font-weight:600; color:var(--ink2); cursor:pointer; display:inline-flex; gap:6px; align-items:center; } .mk-seg button.on { background:var(--navy); color:#fff; }
    .mk-info { font-size:.8rem; color:var(--ink2); display:flex; gap:10px; align-items:center; flex-wrap:wrap; min-height:24px; }
    .mk-legend { display:flex; gap:14px; flex-wrap:wrap; font-size:.74rem; color:var(--ink2); margin:2px 0 14px; align-items:center; }
    .mk-legend .sw { width:14px; height:14px; border-radius:4px; display:inline-block; vertical-align:-2px; margin-right:5px; border:1px solid transparent; }
    .mk-bsec { margin-bottom:20px; } .mk-bhead { display:flex; align-items:baseline; gap:10px; margin:0 0 8px; font-weight:700; font-size:.92rem; } .mk-bhead span { font-weight:500; font-size:.76rem; color:var(--ink3); }
    .mk-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(98px, 1fr)); gap:8px; }
    .mk-tile { position:relative; text-align:left; border:1px solid var(--line2); background:#F6F7F9; border-radius:10px; padding:8px 9px 7px; min-height:62px; cursor:pointer; display:flex; flex-direction:column; gap:2px; font:inherit; color:var(--ink); transition:transform .08s, box-shadow .12s; overflow:hidden; }
    .mk-tile:hover { transform:translateY(-1px); box-shadow:0 3px 10px rgba(13,27,42,.10); }
    .mk-tile .no { font-weight:700; font-size:1rem; line-height:1.1; font-variant-numeric:tabular-nums; }
    .mk-tile .who { font-size:.7rem; color:var(--ink2); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .mk-tile .ft { display:flex; gap:6px; align-items:center; font-size:.68rem; color:var(--ink2); margin-top:auto; min-height:14px; }
    .mk-tile.v-ok { background:#ECFDF3; border-color:#86D6A4; }
    .mk-tile.v-check { background:#FFF3D6; border-color:#F2B544; box-shadow:inset 3px 0 0 #D97706; }
    .mk-tile.v-ready, .mk-tile.v-waiting { background:#EAF3FF; border-color:#9CC4F7; }
    .mk-tile.v-no_door { background:#fff; border:1px dashed #BFC6CE; }
    .mk-tile.v-idle, .mk-tile.v-pending, .mk-tile.v-blocked { background:#F3F4F6; }
    .mk-tile.v-pending .who, .mk-tile.v-idle .who { color:var(--ink2); }
    .mk-tile .badge-q, .mk-tile .badge-t { position:absolute; top:5px; right:5px; width:18px; height:18px; border-radius:50%; font-size:.68rem; display:inline-flex; align-items:center; justify-content:center; }
    .mk-tile .badge-q { background:#7C3AED; color:#fff; font-weight:700; } .mk-tile .badge-t { background:#D97706; color:#fff; }
    .mk-tile .badge-q + .badge-t { right:27px; }
    .mk-tile.sel { outline:2px solid var(--navy); outline-offset:1px; }
    .mk-tile.hit { outline:3px solid var(--gold); outline-offset:1px; box-shadow:0 0 0 6px rgba(201,162,39,.22); }
    .mk-tile.cur { outline-color:#B45309; }
    body.mk-searching .mk-tile:not(.hit) { opacity:.28; }
    .mk-hide { display:none !important; }
    .mk-table { width:100%; border-collapse:collapse; }
    .mk-table th { font-size:.7rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; color:var(--ink3); text-align:left; padding:9px 14px; border-bottom:1px solid var(--line); white-space:nowrap; background:#FAFAFB; }
    .mk-table td { padding:11px 14px; border-bottom:1px solid var(--line); vertical-align:top; }
    .mk-table tr.mk-row { cursor:pointer; } .mk-table tr.mk-row:hover td { background:#FCFCFD; } .mk-table tr.mk-row.hit td { background:#FFF8DC; }
    .mk-table tr.mk-b td { background:#F5F6F8; font-weight:700; font-size:.78rem; color:var(--ink2); padding:8px 14px; }
    .mk-room { font-size:1.05rem; font-weight:700; font-variant-numeric:tabular-nums; }
    .mk-card { display:flex; align-items:center; gap:8px; flex-wrap:wrap; padding:5px 0; font-variant-numeric:tabular-nums; } .mk-card + .mk-card { border-top:1px dashed var(--line); } .mk-card .no { font-weight:600; }
    .mk-why { font-size:.8rem; color:var(--ink2); line-height:1.4; margin-top:6px; }
    .mk-pill-grey { background:#F3F4F6; color:var(--ink2); }
    .mk-wrap { overflow-x:auto; }
    /* the drawer */
    .mk-veil { position:fixed; inset:0; background:rgba(13,27,42,.35); z-index:1040; opacity:0; pointer-events:none; transition:opacity .15s; }
    .mk-drawer { position:fixed; top:0; right:0; bottom:0; width:470px; max-width:100%; background:#fff; z-index:1041; box-shadow:-8px 0 30px rgba(13,27,42,.18); transform:translateX(105%); transition:transform .18s ease; overflow-y:auto; padding:0 0 30px; }
    body.mk-open .mk-veil { opacity:1; pointer-events:auto; } body.mk-open .mk-drawer { transform:none; }
    .mk-d-head { position:sticky; top:0; background:#fff; z-index:2; display:flex; align-items:center; gap:12px; padding:16px 20px; border-bottom:1px solid var(--line); }
    .mk-d-room { font-family:'Inter', sans-serif; font-size:1.35rem; font-weight:700; line-height:1.15; } .mk-d-head > div:first-child { flex:1 1 auto; }
    .mk-d-x { border:0; background:#F3F4F6; width:32px; height:32px; border-radius:8px; cursor:pointer; }
    .mk-d-nav { display:flex; gap:4px; } .mk-d-nav button { border:1px solid var(--line2); background:#fff; width:32px; height:32px; border-radius:8px; cursor:pointer; }
    .mk-d-x-abs { position:absolute; top:14px; right:16px; }
    .mk-d-load { padding:90px 24px 24px; text-align:center; color:var(--ink2); }
    .mk-spin { width:26px; height:26px; border-radius:50%; border:3px solid #E3E6EA; border-top-color:var(--gold); margin:0 auto 12px; animation:mkspin .8s linear infinite; }
    @keyframes mkspin { to { transform:rotate(360deg); } }
    .mk-more { padding:2px 0 12px; }
    .mk-d-sec { padding:16px 20px 4px; }
    .mk-d-sec h4 { font-family:'Inter', sans-serif; font-size:.84rem; font-weight:700; margin:0 0 9px; display:flex; align-items:center; gap:7px; padding-left:9px; border-left:3px solid var(--gold); color:var(--navy); }
    .mk-d-door { display:flex; justify-content:space-between; align-items:center; gap:8px; padding:8px 0; border-bottom:1px dashed var(--line); flex-wrap:wrap; }
    .mk-d-card { border:1px solid #D5DBE2; border-radius:12px; padding:11px 13px; margin-bottom:9px; }
    .mk-d-no { font-weight:700; font-size:1.02rem; font-variant-numeric:tabular-nums; }
    .mk-d-row { display:flex; justify-content:space-between; gap:12px; font-size:.8rem; padding:3px 0; } .mk-d-row span { color:var(--ink3); } .mk-d-row b { font-weight:600; text-align:right; }
    .mk-tl { display:flex; gap:11px; padding:9px 0; border-bottom:1px dashed var(--line); } .mk-tl:last-child { border-bottom:0; }
    .mk-tl .dot { width:28px; height:28px; border-radius:50%; background:#F3F4F6; color:var(--ink2); display:inline-flex; align-items:center; justify-content:center; flex:0 0 auto; font-size:.85rem; }
    .mk-tl.green .dot { background:#ECFDF3; color:#15803D; } .mk-tl.blue .dot { background:#EFF6FF; color:#1D4ED8; } .mk-tl.amber .dot { background:#FEF5E7; color:#B45309; } .mk-tl.red .dot { background:#FEF2F2; color:#B91C1C; }
    @media (max-width:1199px) { .mk-stats { grid-template-columns:repeat(3, minmax(0,1fr)); } }
    @media (max-width:575px) { .mk-stats { grid-template-columns:repeat(2, minmax(0,1fr)); } .mk-drawer { width:100%; } }
</style>
<div class="cs mk">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <div class="cs-crumb"><a href="{{ route('admin.sheet.index') }}">Daily Sheet</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><a href="{{ route('admin.sheet.door-cards.index') }}">Door cards</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><span>Mockup</span></div>
            <h1 class="cs-title"><i class="bi bi-grid-3x3-gap" style="color:var(--gold)"></i>Door cards mockup <span class="cs-pill navy">super admin</span></h1>
            <div class="cs-sub mt-1">Room by room: who the Daily Sheet says is in the room, which BTLock door and cards belong to it, what happened to those cards, and whether they agree. Click a room to open it.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('admin.sheet.door-cards.index') }}" class="cs-btn"><i class="bi bi-arrow-left"></i>Back to Door cards</a>
            @if($canSettings)<a href="{{ route('admin.sheet.door-cards.index', ['tab' => 'setup']) }}" class="cs-btn"><i class="bi bi-gear"></i>Set up</a>@endif
            <a href="{{ route('admin.sheet.door-cards.mockup') }}" class="cs-btn"><i class="bi bi-arrow-clockwise"></i>Refresh</a>
        </div>
    </div>

    <div class="mk-banner">
        <i class="bi bi-eye"></i>
        <div><b>Preview only.</b> Nothing on this page is saved, sent or acted on. No card is made, opened, extended or cancelled, and no guest, room or door is changed. A door matched by name is shown as if it were confirmed (marked with a purple <b>?</b>) so you can see what Door cards would say; it only counts for staff once you confirm it in Set up.
            <div class="cs-small mt-1" style="color:#C9CED6">Data as of {{ $now->format('D d/m/Y H:i') }} (hotel clock) · reader: {{ $reader['message'] }}</div></div>
    </div>

    <div class="mk-stage {{ $stageText[0] }}">
        <span class="ico"><i class="bi {{ $stageText[1] }}"></i></span>
        <div style="flex:1 1 280px"><div class="fw-semibold">{{ $stageText[2] }}</div><div class="cs-sub">{{ $stageText[3] }}</div></div>
        @if($canSettings && $stage !== 'live')<a href="{{ route('admin.sheet.door-cards.index', ['tab' => 'setup']) }}" class="cs-btn gold align-self-center"><i class="bi bi-gear"></i>Open Set up</a>@endif
    </div>

    @if(!$enabled)
        <div class="alert alert-warning py-2"><i class="bi bi-shield-lock me-1"></i>Door cards are <strong>switched off on this computer</strong>, so this only shows whatever this copy's database holds.</div>
    @endif

    <div class="mk-stats" id="mkStats">
        @foreach($tiles as [$key, $n, $label, $icon, $cls])
            @php $off = !$m['started'] && $key !== 'house'; @endphp
            <button type="button" class="mk-stat {{ $off ? '' : $cls }}" @if(!$off) data-f="{{ $key }}" title="Show only these rooms" @else disabled title="Available once the integration is started" style="opacity:.55;cursor:default" @endif><span class="ic"><i class="bi {{ $icon }}"></i></span><span><div class="v">{{ $off ? '–' : $n }}@if($key === 'withcard' && !$off)<span class="cs-muted" style="font-size:.85rem"> / {{ $c['in_house'] }}</span>@endif</div><div class="l">{{ $label }}</div></span></button>
        @endforeach
    </div>

    @if($m['unmatched']->isNotEmpty())
        <div class="cs-card"><div class="cs-h"><h2><i class="bi bi-door-closed"></i>Doors with live cards that belong to no room</h2>@if($canSettings)<a href="{{ route('admin.sheet.door-cards.index', ['tab' => 'setup']) }}#doors" class="cs-btn sm"><i class="bi bi-link-45deg"></i>Match them</a>@endif</div>
            <div class="cs-b d-flex gap-2 flex-wrap">
                @foreach($m['unmatched'] as $u)<span class="cs-chip"><i class="bi bi-door-closed"></i><strong>{{ $u['door']->label() }}</strong> {{ $u['cards']->count() }} live card{{ $u['cards']->count() === 1 ? '' : 's' }}</span>@endforeach
            </div>
        </div>
    @endif

    <div class="cs-card">
        <div class="cs-b">
            <div class="mk-bar">
                <div class="mk-chips" id="mkBuildings">
                    <button type="button" class="mk-chip on" data-b="">All buildings <span class="cs-muted">{{ $c['rooms'] }}</span></button>
                    @if($multi)@foreach($m['buildings'] as $b)<button type="button" class="mk-chip" data-b="{{ $b->id }}">{{ $b->name }} <span class="cs-muted">{{ $byBuilding->get($b->id, collect())->count() }}</span></button>@endforeach @endif
                </div>
                <div class="mk-seg" id="mkView"><button type="button" class="on" data-v="grid"><i class="bi bi-grid-3x3-gap"></i>Rooms</button><button type="button" data-v="list"><i class="bi bi-list-ul"></i>List</button></div>
                <div class="mk-search"><i class="bi bi-search"></i><input type="search" id="mkQ" class="form-control" placeholder="Find a room, guest or card number" autocomplete="off"></div>
            </div>
            <div class="mk-info" id="mkInfo"><span id="mkInfoText">Showing all {{ $c['rooms'] }} rooms.</span><button type="button" class="cs-btn sm" id="mkClear" hidden><i class="bi bi-x-lg"></i>Show all</button></div>
            <div class="mk-legend">
                @foreach([['#ECFDF3', '#86D6A4', 'Matches'], ['#FFF3D6', '#F2B544', 'Check'], ['#EAF3FF', '#9CC4F7', 'Card made ahead / no card yet'], ['#F3F4F6', '#E3E6EA', 'Empty / not started'], ['#fff', '#BFC6CE', 'No door matched']] as [$bg, $bd, $t])<span><i class="sw" style="background:{{ $bg }};border-color:{{ $bd }}"></i>{{ $t }}</span>@endforeach
                <span><i class="bi bi-hourglass-split" style="color:#D97706"></i> a card ends within {{ DoorCardCheck::SOON_HOURS }} h</span>
                <span><i class="bi bi-question-circle-fill" style="color:#7C3AED"></i> door match not confirmed</span>
            </div>
        </div>

        <div id="mkGrid" class="cs-b pt-0">
            @foreach($m['buildings'] as $b)
                @php $list = $byBuilding->get($b->id, collect()); @endphp
                @continue($list->isEmpty())
                <div class="mk-bsec" data-bsec="{{ $b->id }}">
                    <div class="mk-bhead">{{ $b->name }} <span>{{ $list->count() }} rooms · {{ $list->where('state', 'in_house')->count() }} in house</span></div>
                    <div class="mk-grid">
                        @foreach($list as $r)
                            @php
                                $stay = $r['stay'];
                                $who = match ($r['state']) { 'in_house' => $stay?->displayName(), 'arriving' => $stay ? '→ ' . $stay->displayName() : null, 'left' => $stay ? 'left: ' . $stay->displayName() : null, default => 'Empty' };
                                $q = mb_strtolower($r['label'] . ' ' . $r['room']->number . ' ' . $r['inmates']->map(fn ($s) => $s->displayName())->implode(' ') . ' ' . ($stay?->displayName() ?? '') . ' ' . $r['cards']->pluck('card_no')->implode(' ') . ' ' . $r['doors']->map(fn ($d) => $d->label())->implode(' '));
                            @endphp
                            <button type="button" class="mk-tile v-{{ $r['verdict'] }}" data-room="{{ $r['room']->id }}" data-url="{{ route('admin.sheet.door-cards.mockup.room', $r['room']) }}" data-b="{{ $r['room']->building_id }}" data-q="{{ $q }}"
                                data-house="{{ $r['state'] === 'in_house' ? 1 : 0 }}" data-withcard="{{ $r['state'] === 'in_house' && $r['cards']->isNotEmpty() ? 1 : 0 }}" data-soon="{{ $r['expiring'] ? 1 : 0 }}" data-check="{{ $r['verdict'] === 'check' ? 1 : 0 }}" data-nodoor="{{ $r['doors']->isEmpty() ? 1 : 0 }}" data-sugg="{{ $r['suggested'] ? 1 : 0 }}"
                                title="Room {{ $r['room']->number }}: {{ $verdicts[$r['verdict']]['label'] }}">
                                <span class="no">{{ $r['room']->number }}</span>
                                <span class="who">{{ $who }}</span>
                                <span class="ft">@if($r['cards']->isNotEmpty())<span><i class="bi bi-credit-card-2-front"></i> {{ $r['cards']->count() }}</span>@endif @if($r['verdict'] === 'check')<span style="color:#B45309"><i class="bi bi-exclamation-triangle-fill"></i></span>@endif</span>
                                @if($r['suggested'])<span class="badge-q" title="Door match not confirmed">?</span>@endif
                                @if($r['expiring'])<span class="badge-t" title="A card ends within {{ DoorCardCheck::SOON_HOURS }} h"><i class="bi bi-hourglass-split"></i></span>@endif
                            </button>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

        <div id="mkList" class="mk-wrap mk-hide"><table class="mk-table">
            <thead><tr><th style="width:110px">Room</th><th>Daily Sheet says</th><th>BTLock door and cards</th><th style="width:32%">Result</th></tr></thead>
            <tbody id="mkListBody" data-url="{{ route('admin.sheet.door-cards.mockup', ['part' => 'list']) }}"><tr class="mk-loadrow"><td colspan="4" class="cs-muted p-3">Loading the list…</td></tr></tbody>
        </table></div>
        <div class="cs-small cs-muted px-3 py-2 mk-hide" id="mkNone">No room matches this filter.</div>
    </div>
</div>

<div class="mk-veil" id="mkVeil"></div>
<aside class="mk-drawer" id="mkDrawer" role="dialog" aria-label="Room details" aria-hidden="true"></aside>
{{-- A room's cards and history are not in this page: they are fetched (a few at a time) when the room is clicked. --}}

<script>
(function () {
    var b = '', f = '', q = '', view = 'grid', cur = -1, hits = [];
    var tiles = [].slice.call(document.querySelectorAll('#mkGrid .mk-tile')), rows = [], heads = [], secs = [].slice.call(document.querySelectorAll('#mkGrid .mk-bsec'));
    var listState = '';   // '' = not asked for yet, 'loading', 'done'
    var info = document.getElementById('mkInfoText'), clear = document.getElementById('mkClear'), drawer = document.getElementById('mkDrawer');
    var labels = { house: 'rooms in house', withcard: 'in-house rooms with a live card', soon: 'rooms with a card ending soon', check: 'rooms to check', sugg: 'rooms whose door match is not confirmed', nodoor: 'rooms with no door matched' };

    function pass(el) { return (!b || el.getAttribute('data-b') === b) && (!f || el.getAttribute('data-' + f) === '1'); }
    function apply() {
        var n = 0, shownB = {};
        tiles.forEach(function (t) { var ok = pass(t); t.classList.toggle('mk-hide', !ok); if (ok) { n++; shownB[t.getAttribute('data-b')] = 1; } });
        rows.forEach(function (r) { r.classList.toggle('mk-hide', !pass(r)); });
        secs.forEach(function (s) { s.classList.toggle('mk-hide', !s.querySelector('.mk-tile:not(.mk-hide)')); });
        heads.forEach(function (h) { h.classList.toggle('mk-hide', !shownB[h.getAttribute('data-bhead')]); });
        document.getElementById('mkNone').classList.toggle('mk-hide', n > 0);
        document.querySelectorAll('#mkStats .mk-stat').forEach(function (s) { s.classList.toggle('on', s.getAttribute('data-f') === f); });
        info.textContent = (f || b) ? 'Showing ' + n + ' ' + (f ? labels[f] : 'rooms') + (b ? ' in ' + document.querySelector('#mkBuildings .mk-chip.on').textContent.replace(/\s*\d+\s*$/, '').trim() : '') + '.' : 'Showing all ' + tiles.length + ' rooms.';
        clear.hidden = !(f || b);
    }
    function setView(v) {
        view = v;
        document.getElementById('mkGrid').classList.toggle('mk-hide', v !== 'grid'); document.getElementById('mkList').classList.toggle('mk-hide', v !== 'list');
        document.querySelectorAll('#mkView button').forEach(function (x) { x.classList.toggle('on', x.getAttribute('data-v') === v); });
        if (v === 'list') loadList();
    }
    // The List view's rows come from the server the first time it is opened (one call), then it works like the grid: filters, search, details.
    function loadList() {
        if (listState) return;
        listState = 'loading';
        var body = document.getElementById('mkListBody');
        get(body.getAttribute('data-url') + '').then(function (html) {
            body.innerHTML = html; listState = 'done';
            rows = [].slice.call(body.querySelectorAll('.mk-row')); heads = [].slice.call(body.querySelectorAll('.mk-b'));
            rowBy = {}; rows.forEach(function (r) { rowBy[r.getAttribute('data-room')] = r; });
            hits.forEach(function (t) { var r = rowBy[t.getAttribute('data-room')]; if (r) r.classList.add('hit'); });
            apply();
        }).catch(function () {
            listState = '';
            body.innerHTML = '<tr class="mk-loadrow"><td colspan="4" class="p-3" style="color:#B91C1C">The list could not be loaded. Press List again to retry.</td></tr>';
        });
    }
    var byRoom = {}, rowBy = {}, seq = 0, timer = null, cache = {};
    tiles.forEach(function (t) { byRoom[t.getAttribute('data-room')] = t; });
    rows.forEach(function (r) { rowBy[r.getAttribute('data-room')] = r; });
    var searchUrl = @json(route('admin.sheet.door-cards.mockup.search'));
    var closeBtn = '<button type="button" class="mk-d-x mk-d-x-abs" data-mk-close aria-label="Close"><i class="bi bi-x-lg"></i></button>';
    function get(url) {
        return fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); });
    }
    function report(text, waiting) {
        if (!hits.length) { info.textContent = waiting ? 'Searching for "' + text + '"…' : 'No room matches "' + text + '".'; return; }
        info.textContent = hits.length + (hits.length === 1 ? ' room matches' : ' rooms match') + ' "' + text + '"' + (waiting ? ' (still searching)' : '') + '. Press Enter to ' + (hits.length === 1 ? 'open it.' : 'jump to the next one.');
    }
    function mark(t) {
        if (hits.indexOf(t) > -1) return;
        hits.push(t); t.classList.add('hit');
        var r = rowBy[t.getAttribute('data-room')]; if (r) r.classList.add('hit');
    }
    // What is in the grid is searched at once (room, guests, door, live card numbers); the server adds older guests and any card number, ended ones too.
    function search(text) {
        q = text.trim().toLowerCase(); cur = -1; seq++; clearTimeout(timer);
        tiles.concat(rows).forEach(function (t) { t.classList.remove('hit', 'cur'); });
        document.body.classList.toggle('mk-searching', q !== '');
        hits = [];
        if (!q) { info.textContent = ''; apply(); return; }
        b = ''; f = ''; document.querySelectorAll('#mkBuildings .mk-chip').forEach(function (x, i) { x.classList.toggle('on', i === 0); }); apply();
        tiles.forEach(function (t) { if (t.getAttribute('data-q').indexOf(q) > -1) mark(t); });
        var ask = q.length >= 2, mine = seq;
        report(text.trim(), ask);
        if (hits.length) go(0);
        if (ask) timer = setTimeout(function () { remote(q, text.trim(), mine); }, 250);
    }
    function remote(term, text, mine) {
        fetch(searchUrl + '?q=' + encodeURIComponent(term), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (d) {
                if (mine !== seq) return;
                var first = hits.length === 0;
                (d.rooms || []).forEach(function (id) { var t = byRoom[id]; if (t) mark(t); });
                report(text, false);
                if (first && hits.length) go(0);
            })
            .catch(function () { if (mine === seq) report(text, false); });
    }
    function go(i) {
        if (!hits.length) return; cur = (i + hits.length) % hits.length;
        tiles.forEach(function (t) { t.classList.remove('cur'); }); hits[cur].classList.add('cur');
        if (view === 'list') { var r = document.querySelector('#mkList .mk-row[data-room="' + hits[cur].getAttribute('data-room') + '"]'); if (r) r.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
        else hits[cur].scrollIntoView({ block: 'center', behavior: 'smooth' });
    }
    function show(html) {
        drawer.innerHTML = html;
        var nav = document.createElement('div'); nav.className = 'mk-d-nav';
        nav.innerHTML = '<button type="button" data-mk-prev aria-label="Previous room"><i class="bi bi-chevron-up"></i></button><button type="button" data-mk-next aria-label="Next room"><i class="bi bi-chevron-down"></i></button>';
        var head = drawer.querySelector('.mk-d-head'); if (head) head.insertBefore(nav, head.querySelector('.mk-d-x'));
        drawer.scrollTop = 0;
    }
    // The room's detail is one small call, made when it is clicked (and kept for the next time); its cards and history come a few at a time.
    function open(id) {
        id = String(id);
        var t = byRoom[id]; if (!t) return;
        tiles.forEach(function (x) { x.classList.toggle('sel', x === t); });
        drawer.setAttribute('data-room', id); drawer.setAttribute('aria-hidden', 'false');
        document.body.classList.add('mk-open'); history.replaceState(null, '', '#room-' + id);
        if (cache[id]) { show(cache[id]); return; }
        drawer.innerHTML = '<div class="mk-d-load"><div class="mk-spin"></div><div>Loading room ' + t.querySelector('.no').textContent + '…</div></div>' + closeBtn; drawer.scrollTop = 0;
        get(t.getAttribute('data-url'))
            .then(function (html) { cache[id] = html; if (drawer.getAttribute('data-room') === id) show(html); })
            .catch(function () { if (drawer.getAttribute('data-room') === id) drawer.innerHTML = '<div class="mk-d-load"><div>This room could not be loaded.</div><button type="button" class="cs-btn mt-2" data-mk-retry>Try again</button></div>' + closeBtn; });
    }
    function close() { document.body.classList.remove('mk-open'); drawer.setAttribute('aria-hidden', 'true'); tiles.forEach(function (x) { x.classList.remove('sel'); }); history.replaceState(null, '', location.pathname + location.search); }
    function step(d) {
        var vis = tiles.filter(function (t) { return !t.classList.contains('mk-hide') && !t.closest('.mk-hide'); });
        var i = vis.findIndex(function (t) { return t.getAttribute('data-room') === drawer.getAttribute('data-room'); }); if (i < 0) return;
        var n = vis[(i + d + vis.length) % vis.length]; open(n.getAttribute('data-room')); n.scrollIntoView({ block: 'nearest' });
    }

    document.getElementById('mkStats').addEventListener('click', function (e) { var s = e.target.closest('.mk-stat'); if (!s) return; f = f === s.getAttribute('data-f') ? '' : s.getAttribute('data-f'); document.getElementById('mkQ').value = ''; search(''); });
    document.getElementById('mkBuildings').addEventListener('click', function (e) { var x = e.target.closest('.mk-chip'); if (!x) return; b = x.getAttribute('data-b'); this.querySelectorAll('.mk-chip').forEach(function (y) { y.classList.toggle('on', y === x); }); apply(); });
    document.getElementById('mkView').addEventListener('click', function (e) { var x = e.target.closest('button'); if (x) setView(x.getAttribute('data-v')); });
    clear.addEventListener('click', function () { f = ''; b = ''; document.querySelectorAll('#mkBuildings .mk-chip').forEach(function (x, i) { x.classList.toggle('on', i === 0); }); apply(); });
    var qi = document.getElementById('mkQ');
    qi.addEventListener('input', function () { search(this.value); });
    qi.addEventListener('keydown', function (e) { if (e.key !== 'Enter') return; e.preventDefault(); if (hits.length === 1) open(hits[0].getAttribute('data-room')); else go(cur + 1); });
    document.addEventListener('click', function (e) {
        var t = e.target.closest('.mk-tile, .mk-row'); if (t && !e.target.closest('a')) { open(t.getAttribute('data-room')); return; }
        if (e.target.closest('[data-mk-close]') || e.target === document.getElementById('mkVeil')) close();
        if (e.target.closest('[data-mk-prev]')) step(-1); if (e.target.closest('[data-mk-next]')) step(1);
        if (e.target.closest('[data-mk-retry]')) { var cid = drawer.getAttribute('data-room'); delete cache[cid]; open(cid); }
        var more = e.target.closest('[data-mk-more]');
        if (more) {
            var box = more.closest('.mk-more'); more.disabled = true; more.textContent = 'Loading…';
            get(more.getAttribute('data-mk-more')).then(function (html) { box.outerHTML = html; }).catch(function () { more.disabled = false; more.textContent = 'Could not load. Try again'; });
        }
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && document.body.classList.contains('mk-open')) close(); });
    apply();
    var m = location.hash.match(/^#room-(\d+)$/); if (m) open(m[1]);
})();
</script>
@endsection
