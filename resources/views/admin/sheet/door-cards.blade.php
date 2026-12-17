@extends('layouts.admin')
@section('page-title', 'Door cards')
@section('content')
@include('admin.sheet._ui')
@php
    use App\Services\Sheet\DoorCardCheck;
    use App\Services\Sheet\DoorCards;
    $reader = $check['reader'];
    $counts = $check['counts'];
    $tone = ['ok' => 'green', 'waiting' => 'blue', 'none' => 'gold', 'error' => 'red', 'silent' => 'amber'][$reader['state']] ?? 'gold';
    $stateLabel = ['ok' => 'Reader is reporting', 'waiting' => 'Waiting for the reader', 'none' => 'No reader yet', 'error' => 'Reader cannot read BTLock', 'silent' => 'Reader is silent'][$reader['state']] ?? '';
    $stale = in_array($reader['state'], ['error', 'silent'], true);
    $flagLabels = \App\Http\Controllers\Admin\Sheet\DoorCardController::FLAG_LABELS;
    $codeIcon = ['past_departure' => 'bi-hourglass-bottom', 'ends_early' => 'bi-hourglass-top', 'after_checkout' => 'bi-box-arrow-right', 'no_guest' => 'bi-person-slash', 'guest_no_card' => 'bi-credit-card-2-front', 'extra_cards' => 'bi-files','shared_issuer' => 'bi-people', 'unmapped_door' => 'bi-door-closed'];
    $warn = $check['findings']->where('level', 'warn')->values();
    $notes = $check['findings']->where('level', 'note')->values();
    $codesInUse = $check['findings']->pluck('code')->unique()->values();
    $tabUrl = fn (string $t) => route('admin.sheet.door-cards.index', $t === 'attention' ? [] : ['tab' => $t]);
    $tabCount = $live ? ['attention' => $counts['warn'] + $counts['note'], 'cards' => $counts['live']] : [];
    if (isset($tabs['master']) && $masterLive) { $tabCount['master'] = $masterLive; }
    $tabIcon = ['attention' => 'bi-clipboard2-check', 'cards' => 'bi-credit-card-2-front', 'master' => 'bi-person-badge', 'setup' => 'bi-gear'];
@endphp
<style>
    .dc-hero { display:flex; align-items:center; gap:14px; flex-wrap:wrap; padding:14px 18px; border-radius:14px; border:1px solid #CBD2DA; background:#fff; margin-bottom:16px; box-shadow:0 1px 2px rgba(13,27,42,.06); }
    .dc-hero .ico { width:42px; height:42px; border-radius:12px; display:inline-flex; align-items:center; justify-content:center; font-size:1.2rem; flex:0 0 auto; background:#F3F4F6; color:var(--ink2); }
    .dc-hero.green .ico { background:#ECFDF3; color:#15803D; } .dc-hero.amber .ico { background:#FEF5E7; color:#B45309; } .dc-hero.red .ico { background:#FEF2F2; color:#B91C1C; }
    .dc-hero.blue .ico { background:#EFF6FF; color:#1D4ED8; } .dc-hero.gold .ico { background:#FBF6E6; color:var(--gold7); }
    .dc-hero .t { font-weight:600; font-size:.95rem; } .dc-hero .s { color:var(--ink2); font-size:.82rem; margin-top:1px; }
    .dc-stats { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:12px; margin-bottom:16px; }
    .dc-stat { background:#fff; border:1px solid #CBD2DA; box-shadow:0 1px 2px rgba(13,27,42,.06); border-radius:14px; padding:14px 16px; display:flex; gap:12px; align-items:center; text-decoration:none; color:inherit; }
    .dc-stat .ic { width:38px; height:38px; border-radius:11px; display:inline-flex; align-items:center; justify-content:center; background:#F3F4F6; color:var(--ink2); font-size:1.05rem; flex:0 0 auto; }
    .dc-stat .v { font-size:1.45rem; font-weight:600; line-height:1.1; font-variant-numeric:tabular-nums; } .dc-stat .l { font-size:.74rem; color:var(--ink2); margin-top:2px; }
    .dc-stat.warn .ic { background:#FEF5E7; color:#B45309; } .dc-stat.warn .v { color:#B45309; }
    .dc-stat.info .ic { background:#EFF6FF; color:#1D4ED8; }
    .dc-tabs { display:flex; gap:4px; border-bottom:1px solid var(--line); margin-bottom:16px; overflow-x:auto; }
    .dc-tab { display:inline-flex; align-items:center; gap:7px; padding:10px 16px; font-weight:600; font-size:.86rem; color:var(--ink2); text-decoration:none; border-bottom:2px solid transparent; margin-bottom:-1px; white-space:nowrap; }
    .dc-tab:hover { color:var(--ink); } .dc-tab.on { color:var(--gold7); border-bottom-color:var(--gold); }
    .dc-tab .n { background:#F3F4F6; color:var(--ink2); border-radius:999px; padding:0 8px; font-size:.72rem; height:20px; display:inline-flex; align-items:center; }
    .dc-tab.on .n { background:#FBF6E6; color:var(--gold7); }
    .dc-group { font-size:.72rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase; color:var(--ink2); margin:18px 2px 8px; display:flex; align-items:center; gap:8px; }
    .dc-group:first-child { margin-top:0; }
    .dc-chips { display:flex; gap:6px; flex-wrap:wrap; margin-bottom:12px; }
    .dc-chip { border:1px solid var(--line2); background:#fff; border-radius:999px; height:28px; padding:0 12px; font-size:.78rem; font-weight:500; color:var(--ink2); cursor:pointer; display:inline-flex; align-items:center; gap:6px; }
    .dc-chip:hover { border-color:#cfd4da; } .dc-chip.on { background:var(--navy); border-color:var(--navy); color:#fff; }
    .dc-find { display:grid; grid-template-columns:auto 1fr; gap:14px; background:#fff; border:1px solid #CBD2DA; border-left:4px solid #D97706; box-shadow:0 1px 2px rgba(13,27,42,.06); border-radius:12px; padding:14px 16px; margin-bottom:10px; }
    .dc-find.note { border-left-color:#3B82F6; }
    .dc-find .rm { min-width:74px; text-align:center; }
    .dc-find .rm .no { font-size:1.15rem; font-weight:700; line-height:1.1; font-variant-numeric:tabular-nums; } .dc-find .rm .bd { font-size:.7rem; color:var(--ink3); margin-top:2px; }
    .dc-find .rm .dash { font-size:1.3rem; color:var(--ink3); }
    .dc-find .ti { font-weight:600; display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
    .dc-find .de { color:var(--ink2); margin-top:3px; line-height:1.45; }
    .dc-find .gu { font-size:.78rem; color:var(--ink3); margin-top:5px; }
    .dc-find .gu .when { color:var(--ink2); }
    .dc-find a.go { color:inherit; text-decoration:none; border-bottom:1px dashed #94A3B8; }
    .dc-find a.go:hover, .dc-find a.go:focus-visible { color:var(--gold7); border-bottom-color:var(--gold7); }
    .dc-find .rm a.go { display:inline-block; }
    .dc-search { position:relative; max-width:300px; width:100%; } .dc-search i { position:absolute; left:11px; top:9px; color:var(--ink3); }
    .dc-search input { padding-left:32px; height:34px; }
    .dc-table { width:100%; border-collapse:collapse; }
    .dc-table th { font-size:.7rem; font-weight:700; letter-spacing:.04em; text-transform:uppercase; color:var(--ink3); text-align:left; padding:9px 14px; border-bottom:1px solid var(--line); white-space:nowrap; background:#FAFAFB; }
    .dc-table td { padding:11px 14px; border-bottom:1px solid var(--line); vertical-align:top; }
    .dc-table tbody tr:hover td { background:#FCFCFD; } .dc-table tr:last-child td { border-bottom:0; }
    .dc-table .num { font-variant-numeric:tabular-nums; white-space:nowrap; }
    .dc-scroll { overflow-x:auto; }
    .dc-token { font-family:ui-monospace, Menlo, Consolas, monospace; font-size:.9rem; background:#0D1B2A; color:#F8F5E8; padding:12px 16px; border-radius:10px; word-break:break-all; }
    .dc-step { display:flex; gap:14px; align-items:flex-start; }
    .dc-step .no { width:28px; height:28px; border-radius:50%; background:#FBF6E6; color:var(--gold7); font-weight:700; display:inline-flex; align-items:center; justify-content:center; flex:0 0 auto; font-size:.82rem; }
    .dc-checks { list-style:none; margin:0; padding:0; display:grid; gap:8px; }
    .dc-checks li { display:flex; gap:12px; align-items:flex-start; padding:10px 12px; border:1px solid #D5DBE2; border-radius:10px; }
    .dc-checks .mark { width:24px; height:24px; border-radius:50%; display:inline-flex; align-items:center; justify-content:center; flex:0 0 auto; font-size:.8rem; background:#F3F4F6; color:var(--ink3); }
    .dc-checks li.ok { background:#F6FEF9; border-color:#CDEFD9; } .dc-checks li.ok .mark { background:#16A34A; color:#fff; }
    .dc-dl { display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap; padding:14px 16px; margin-bottom:14px; border:1px solid #CBD2DA; border-radius:12px; background:#FBFAF6; }
    .dc-dl-text { flex:1 1 320px; min-width:0; } .dc-dl-text li { margin-top:3px; }
    .dc-reader { display:flex; align-items:center; gap:12px; flex-wrap:wrap; padding:12px 14px; border:1px solid #D5DBE2; border-radius:12px; margin-bottom:10px; }
    .dc-grid { display:grid; grid-template-columns:repeat(3, minmax(0,1fr)); gap:16px; }
    @media (max-width:991px) { .dc-grid { grid-template-columns:1fr; } .dc-stats { grid-template-columns:repeat(2, minmax(0,1fr)); } }
    @media (max-width:575px) { .dc-find { grid-template-columns:1fr; } .dc-find .rm { text-align:left; display:flex; gap:8px; align-items:baseline; } }
</style>
@if($tab === 'cards' && $live)@include('admin.sheet._door-grid-css')@endif
<div class="cs">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <div class="cs-crumb"><a href="{{ route('admin.sheet.index') }}">Daily Sheet</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><span>Door cards</span></div>
            <h1 class="cs-title"><i class="bi bi-key" style="color:var(--gold)"></i>Door cards</h1>
            <div class="cs-sub mt-1">The key cards BTLock says are live, compared with the guests on the sheet. This page only looks: it never opens, closes or changes a card.</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('admin.sheet.index') }}" class="cs-btn"><i class="bi bi-arrow-left"></i>Back to sheet</a>
            <a href="{{ request()->fullUrl() }}" class="cs-btn" data-dc-refresh><i class="bi bi-arrow-clockwise"></i>Refresh</a>
            @if($isBoss)<a href="{{ route('admin.sheet.door-cards.mockup') }}" class="cs-btn dark" title="Room by room preview of which card belongs to which room. Super admin only, changes nothing."><i class="bi bi-grid-3x3-gap"></i>Mockup</a>@endif
        </div>
    </div>

    @if(!$enabled)
        <div class="alert alert-warning py-2"><i class="bi bi-shield-lock me-1"></i>Door cards are <strong>switched off on this computer</strong>: a local copy never accepts data from the hotel's reader. What is shown here is whatever this copy's database holds.</div>
    @endif

    @if($newToken)
        <div class="cs-card" style="border-color:var(--gold)"><div class="cs-b">
            <div class="fw-semibold mb-2"><i class="bi bi-key-fill me-1" style="color:var(--gold)"></i>Sign-in token for “{{ $newToken['name'] }}”</div>
            <div class="dc-token mb-2" id="dcTokenText">{{ $newToken['token'] }}</div>
            <div class="d-flex gap-2 flex-wrap align-items-center mb-2">
                <button type="button" class="cs-btn sm gold" id="dcTokenCopy"><i class="bi bi-clipboard"></i><span>Copy token</span></button>
                <form method="POST" action="{{ route('admin.sheet.door-cards.readers.token-done') }}" class="m-0">@csrf<button class="cs-btn sm"><i class="bi bi-check2"></i>I have copied it</button></form>
            </div>
            <div class="cs-small cs-muted">Type it into the reader's setup screen on the front-desk PC. It stays here for you until you press <strong>I have copied it</strong> (or for {{ \App\Services\Sheet\DoorCards::TOKEN_HOLD_MINUTES }} minutes). After that the system keeps only a fingerprint of it and cannot show it again: if it is lost, revoke the reader and make a new one.</div>
        </div></div>
        <script>
        (function () {
            var b = document.getElementById('dcTokenCopy'), t = document.getElementById('dcTokenText');
            if (!b || !t) return;
            var done = function (ok) { var s = b.querySelector('span'); s.textContent = ok ? 'Copied' : 'Press Ctrl+C to copy'; setTimeout(function () { s.textContent = 'Copy token'; }, 2500); };
            var select = function () { var r = document.createRange(); r.selectNodeContents(t); var s = window.getSelection(); s.removeAllRanges(); s.addRange(r); };
            b.addEventListener('click', function () {
                var text = t.textContent.trim();
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(function () { done(true); }, function () { select(); done(false); });
                } else { select(); try { done(document.execCommand('copy')); } catch (e) { done(false); } }
            });
            t.addEventListener('click', select);
        })();
        </script>
    @endif

    <div class="dc-hero {{ $tone }}">
        <span class="ico"><i class="bi {{ ['ok' => 'bi-check2-circle', 'waiting' => 'bi-hourglass-split', 'none' => 'bi-plug', 'error' => 'bi-x-octagon', 'silent' => 'bi-wifi-off'][$reader['state']] ?? 'bi-plug' }}"></i></span>
        <div style="flex:1 1 260px"><div class="t">{{ $stateLabel }}</div><div class="s">{{ $reader['message'] }}</div></div>
        @if($reader['device'] && $reader['device']->computer)<span class="cs-small cs-muted">{{ $reader['device']->computer }} · reader {{ $reader['device']->agent_version ?: '?' }}</span>@endif
    </div>

    @if($live)
    <div class="dc-stats">
        <a href="{{ $tabUrl('attention') }}" class="dc-stat {{ $counts['warn'] ? 'warn' : '' }}"><span class="ic"><i class="bi bi-exclamation-triangle"></i></span><div><div class="v">{{ $counts['warn'] }}</div><div class="l">to check{{ $counts['warn'] ? '' : ': nothing disagrees' }}</div></div></a>
        <a href="{{ $tabUrl('attention') }}" class="dc-stat info"><span class="ic"><i class="bi bi-info-circle"></i></span><div><div class="v">{{ $counts['note'] }}</div><div class="l">notes, worth knowing</div></div></a>
        <a href="{{ $tabUrl('cards') }}" class="dc-stat"><span class="ic"><i class="bi bi-credit-card-2-front"></i></span><div><div class="v">{{ $counts['live'] }}</div><div class="l">live cards</div></div></a>
        <a href="{{ $canSettings ? $tabUrl('setup') . '#doors' : '#' }}" class="dc-stat {{ $counts['unmapped'] ? 'warn' : '' }}"><span class="ic"><i class="bi bi-door-closed"></i></span><div><div class="v">{{ $counts['doors'] }}</div><div class="l">doors{{ $counts['unmapped'] ? ', ' . $counts['unmapped'] . ' not bound to a room' : ', all bound to a room' }}</div></div></a>
    </div>

    @endif

    <div class="dc-tabs">
        @foreach($tabs as $key => $label)
            <a href="{{ $tabUrl($key) }}" class="dc-tab {{ $tab === $key ? 'on' : '' }}"><i class="bi {{ $tabIcon[$key] }}"></i>{{ $label }}@if(isset($tabCount[$key]) && $tabCount[$key])<span class="n">{{ $tabCount[$key] }}</span>@endif</a>
        @endforeach
    </div>

    {{-- ========== Not live yet: nothing is compared or shown ========== --}}
    @if(!$live && in_array($tab, ['attention', 'cards'], true))
        @include('admin.sheet._door-golive', ['compact' => true])
    @endif

    {{-- ========== Needs attention ========== --}}
    @if($tab === 'attention' && $live)
        @if($check['findings']->isEmpty())
            <div class="cs-card"><div class="cs-empty">
                <div class="ic"><i class="bi {{ $reader['state'] === 'ok' ? 'bi-check2-circle' : 'bi-hourglass-split' }}"></i></div>
                @if($reader['state'] === 'ok')
                    <h3>Every live card matches a guest</h3>
                    <div>No card runs past its guest's stay, none stops early, every room with a card has a guest and every guest has a card.</div>
                @elseif(in_array($reader['state'], ['none', 'waiting'], true))
                    <h3>Nothing to compare yet</h3>
                    <div>{{ $reader['state'] === 'none' ? 'Make a reader for the front-desk PC on the Set up tab.' : 'Once the reader reports, this page lists every card that does not match the sheet.' }}</div>
                @else
                    <h3>Nothing found in the last data</h3>
                    <div>The reader is not reporting right now, so this may not be the whole picture.</div>
                @endif
            </div></div>
        @else
            @if($stale)<div class="alert alert-warning py-2"><i class="bi bi-clock-history me-1"></i>The reader is not reporting right now, so this list may be out of date.</div>@endif
            @if($codesInUse->count() > 1)
                <div class="dc-chips" id="dcChips">
                    <button type="button" class="dc-chip on" data-code="">All <span class="cs-muted">{{ $check['findings']->count() }}</span></button>
                    @foreach($codesInUse as $code)
                        <button type="button" class="dc-chip" data-code="{{ $code }}"><i class="bi {{ $codeIcon[$code] ?? 'bi-dot' }}"></i>{{ DoorCardCheck::CODES[$code]['label'] }} <span class="cs-muted">{{ $check['findings']->where('code', $code)->count() }}</span></button>
                    @endforeach
                </div>
            @endif
            @foreach([['To check', $warn, 'warn', 'bi-exclamation-triangle'], ['Notes', $notes, 'note', 'bi-info-circle']] as [$gTitle, $gList, $gLevel, $gIcon])
                @if($gList->isNotEmpty())
                    <div class="dc-group" data-group><i class="bi {{ $gIcon }}"></i>{{ $gTitle }} <span class="cs-pill {{ $gLevel === 'warn' ? 'amber' : 'blue' }}">{{ $gList->count() }}</span></div>
                    @foreach($gList as $f)
                        @php
                            // The room and the guest open the Daily Sheet (in a new tab, so this list stays put): the guest's own panel with check-in, planned
                            // departure and the rest, or the room's row when no guest is involved. Only for someone who may see the sheet.
                            $st = $f['stay'];
                            $go = !$canSheet ? null : ($st ? route('admin.sheet.index', ['open' => $st->id]) : ($f['room'] ? route('admin.sheet.index') . '#room-' . $f['room']->id : null));
                            $goTip = $st ? 'Open ' . $f['guest'] . ' on the Daily Sheet: check-in, check-out and the stay\'s details' : 'Open this room on the Daily Sheet';
                            $when = $st ? trim(($st->arrival_date ? 'Checked in ' . $st->arrival_date->format('D d/m') : '') . ' · ' . ($st->checked_out_on ? 'checked out ' . $st->checked_out_on->format('D d/m') : ($st->planned_departure ? 'due out ' . $st->planned_departure->format('D d/m') : 'no departure date on the sheet')), ' ·') : null;
                        @endphp
                        <div class="dc-find {{ $gLevel }}" data-code="{{ $f['code'] }}">
                            <div class="rm">@if($f['room_label'])<div class="no">@if($go)<a class="go" href="{{ $go }}" target="_blank" rel="noopener" title="{{ $goTip }}">{{ $f['room_label'] }}</a>@else{{ $f['room_label'] }}@endif</div>@else<div class="dash"><i class="bi {{ $codeIcon[$f['code']] ?? 'bi-dot' }}"></i></div>@endif</div>
                            <div>
                                <div class="ti">{{ $f['title'] }}<span class="cs-pill {{ $gLevel === 'warn' ? 'amber' : 'blue' }}">{{ $f['label'] }}</span></div>
                                <div class="de">{{ $f['detail'] }}</div>
                                @if($f['guest'])<div class="gu"><i class="bi bi-person"></i> @if($go)<a class="go" href="{{ $go }}" target="_blank" rel="noopener" title="{{ $goTip }}">{{ $f['guest'] }}</a>@else{{ $f['guest'] }}@endif @if($when)<span class="when">· {{ $when }}</span>@endif</div>@endif
                            </div>
                        </div>
                    @endforeach
                @endif
            @endforeach
        @endif
    @endif

    {{-- ========== Live cards ========== --}}
    @if($tab === 'cards' && $live)
        @php $startView = $view ?? 'grid'; @endphp
        {{-- Two views of the same live data: the room grid (default, the Mockup's tiles) and the table of cards. Neither is in the page: each is fetched
             when it is shown (door-cards.grid a slice of rooms at a time, door-cards.cards 40 rows at a time). The choice is kept in this browser. --}}
        <div id="dcUnmatched" class="{{ $startView === 'grid' ? '' : 'mk-hide' }}"></div>
        <div class="cs-card" id="dcLive" data-view="{{ $startView }}" data-explicit="{{ $view ? 1 : 0 }}" data-grid-url="{{ route('admin.sheet.door-cards.grid') }}">
            <div class="cs-h"><h2><i class="bi bi-credit-card-2-front"></i>Live cards ({{ $counts['live'] }})</h2>
                <div class="d-flex gap-2 align-items-center flex-wrap">
                    <div class="mk-seg" id="dcView" role="group" aria-label="How to show the live cards">
                        <button type="button" data-v="grid" class="{{ $startView === 'grid' ? 'on' : '' }}" aria-pressed="{{ $startView === 'grid' ? 'true' : 'false' }}"><i class="bi bi-grid-3x3-gap"></i>Grid</button>
                        <button type="button" data-v="table" class="{{ $startView === 'table' ? 'on' : '' }}" aria-pressed="{{ $startView === 'table' ? 'true' : 'false' }}"><i class="bi bi-list-ul"></i>Table</button>
                    </div>
                    <div class="dc-search"><i class="bi bi-search"></i><input type="search" id="dcFilter" class="form-control" placeholder="Room, guest or card number" autocomplete="off"></div>
                </div>
            </div>

            <div id="dcGridView" class="{{ $startView === 'grid' ? '' : 'mk-hide' }}">
                <div class="cs-b pb-0">
                    <div class="mk-info"><span id="dcGridInfo">Loading the rooms…</span></div>
                    @include('admin.sheet._door-grid-legend')
                </div>
                <div id="dcGrid" class="cs-b pt-0" aria-live="polite"></div>
                <div class="cs-small cs-muted px-3 pb-3 mk-hide" id="dcGridNone">No room matches.</div>
                <div class="px-3 pb-3 mk-hide" id="dcGridFail"><span style="color:#B91C1C">The rooms could not be loaded.</span> <button type="button" class="cs-btn sm" id="dcGridRetry"><i class="bi bi-arrow-clockwise"></i>Try again</button></div>
                <div class="d-flex align-items-center gap-3 flex-wrap px-3 py-2" style="border-top:1px solid #DDE2E8">
                    <span class="cs-small cs-muted">Click a room for its cards, doors and why it is marked. Times are BTLock's own, on the hotel clock.</span>
                </div>
            </div>

            <div id="dcTableView" class="{{ $startView === 'table' ? '' : 'mk-hide' }}">
                @if($check['cards']->isEmpty())
                    <div class="cs-empty"><div class="ic"><i class="bi bi-credit-card-2-front"></i></div><h3>No live cards</h3><div>BTLock has not reported any card that is still valid.</div></div>
                @else
                    {{-- The rows are not in this page: they are fetched 40 at a time (DoorCardController@cards), and the search asks the server too. --}}
                    <div class="dc-scroll"><table class="dc-table" id="dcCards">
                        <thead><tr><th>Room</th><th>Door</th><th>Card</th><th>Valid</th><th>Guest in the room</th><th>Issued by</th><th></th></tr></thead>
                        <tbody id="dcCardsBody" data-url="{{ route('admin.sheet.door-cards.cards') }}"><tr><td colspan="7" class="cs-muted p-3">Loading the cards…</td></tr></tbody>
                    </table></div>
                    <div class="d-flex align-items-center gap-3 flex-wrap px-3 py-2" style="border-top:1px solid #DDE2E8">
                        <button type="button" class="cs-btn sm" id="dcMore" hidden><i class="bi bi-chevron-down"></i>Show more</button>
                        <span class="cs-small cs-muted" id="dcCount"></span>
                        <span class="cs-small cs-muted ms-auto">Times are BTLock's own, on the hotel clock.</span>
                    </div>
                @endif
            </div>
        </div>
        <div class="mk-veil" id="dcVeil"></div>
        <aside class="mk-drawer" id="dcDrawer" role="dialog" aria-label="Room details" aria-hidden="true"></aside>
    @endif
    {{-- ========== Master cards ========== --}}
    @if($tab === 'master' && isset($tabs['master']))
        <div class="cs-card">
            <div class="cs-h"><h2><i class="bi bi-person-badge"></i>Master cards ({{ $masterCounts['live'] }})</h2>
                @if($masterCounts['all'] > 0)<div class="dc-search"><i class="bi bi-search"></i><input type="search" id="dcMasterFilter" class="form-control" placeholder="Card number, type, door or login"></div>@endif
            </div>
            <div class="cs-b pb-2">
                <div class="cs-small cs-sub">Cards that are not tied to one room, such as a master, staff, floor or emergency card. They are left out of the room comparison, so they never raise a "no guest" or "past departure" warning. A card is listed here when
                    its card type is set as a master card{{ $canSettings ? ' (Set up > Card types)' : '' }}, or, with the type left on Automatic, when it has no door of its own, opens more than one door{{ $live ? ' or its door belongs to no room' : '' }}.</div>
            </div>
            @if($masterCounts['all'] === 0)
                <div class="cs-empty"><div class="ic"><i class="bi bi-person-badge"></i></div><h3>No master card found</h3>
                    <div>BTLock has not reported a card without a door of its own or with several doors, and no card type is set as a master card.@if($canSettings) If your master cards have their own card type, choose it under <a href="{{ $tabUrl('setup') }}#card-types">Set up &gt; Card types</a>.@endif</div></div>
            @else
                <div class="px-3"><div class="dc-chips" id="dcMasterStates">
                    @foreach(\App\Http\Controllers\Admin\Sheet\DoorCardController::MASTER_STATES as $k => $label)
                        <button type="button" class="dc-chip {{ $k === 'live' ? 'on' : '' }}" data-state="{{ $k }}">{{ $label }} <span class="{{ $k === 'live' ? '' : 'cs-muted' }}">{{ $masterCounts[$k] }}</span></button>
                    @endforeach
                </div></div>
                {{-- The rows are not in this page: they come 40 at a time from DoorCardController@master. --}}
                <div class="dc-scroll"><table class="dc-table" id="dcMaster">
                    <thead><tr><th>Card</th><th>Why it is here</th><th>Doors</th><th>Valid</th><th>Status</th><th>Made by</th><th>Switched off by</th></tr></thead>
                    <tbody id="dcMasterBody" data-url="{{ route('admin.sheet.door-cards.master') }}"><tr><td colspan="7" class="cs-muted p-3">Loading the master cards…</td></tr></tbody>
                </table></div>
                <div class="d-flex align-items-center gap-3 flex-wrap px-3 py-2" style="border-top:1px solid #DDE2E8">
                    <button type="button" class="cs-btn sm" id="dcMasterMore" hidden><i class="bi bi-chevron-down"></i>Show more</button>
                    <span class="cs-small cs-muted" id="dcMasterCount"></span>
                    <span class="cs-small cs-muted ms-auto">Times are BTLock's own, on the hotel clock.</span>
                </div>
            @endif
        </div>

        @if($masterEvents->isNotEmpty())
            <div class="cs-card">
                <div class="cs-h"><h2><i class="bi bi-clock-history"></i>Recent changes to master cards</h2></div>
                <div class="dc-scroll"><table class="dc-table">
                    <thead><tr><th>When</th><th>Card</th><th>What happened</th><th>By</th></tr></thead>
                    <tbody>
                        @foreach($masterEvents as $e)
                            @php [$eLabel, $eIcon, $eTone] = \App\Services\Sheet\DoorCardHistory::KINDS[$e->kind] ?? [ucfirst(str_replace('_', ' ', $e->kind)), 'bi-dot', 'grey']; @endphp
                            <tr>
                                <td class="num">{{ $e->hasExactTime() ? '' : 'noticed ' }}{{ DoorCardCheck::fmt($e->whenHotel()) }}</td>
                                <td class="num fw-semibold">{{ $e->card_no }}</td>
                                <td><i class="bi {{ $eIcon }}"></i> {{ $eLabel }}@if($e->to_value && in_array($e->kind, ['issued', 'reissued', 'extended', 'shortened'], true)) <span class="cs-muted">· until {{ DoorCardCheck::fmt(\Illuminate\Support\Carbon::parse($e->to_value, DoorCards::timezone())) }}</span>@endif</td>
                                <td>{{ $e->actor ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            </div>
        @endif
    @endif

    {{-- ========== Set up ========== --}}
    @if($tab === 'setup' && $canSettings)
        <div class="cs-card">
            <div class="cs-h"><h2><span class="dc-step"><span class="no">1</span></span>The reader on the front-desk PC</h2></div>
            <div class="cs-b">
                <div class="cs-small cs-sub mb-3">A small program on the PC that runs BTLock reads BTLock's database (read only) every minute and sends what it finds to this page. Each reader signs in with its own token.</div>
                @if(DoorCards::readerPackage())
                    <div class="dc-dl">
                        <div class="dc-dl-text">
                            <div class="fw-semibold"><i class="bi bi-download"></i> Download the program</div>
                            <ol class="cs-small cs-sub mb-0 ps-3">
                                <li>Download the zip, extract it on the front-desk PC (the one that runs BTLock) and follow <code>INSTALL.txt</code> inside it.</li>
                                <li>Below, make a reader and copy its token (shown once). Type it into the program's setup screen with this site's address.</li>
                                <li>Press <strong>Start integration</strong> for the reader. The connection then shows next to <strong>Door cards</strong> on the Daily Sheet: Live, or Offline when the PC is off.</li>
                            </ol>
                        </div>
                        <a href="{{ route('admin.sheet.door-cards.download') }}" class="cs-btn gold"><i class="bi bi-download"></i>Download reader (zip, {{ number_format(filesize(DoorCards::readerPackage()) / 1024, 0) }} KB)</a>
                    </div>
                @else
                    <div class="cs-small cs-muted mb-3">The reader program is not part of this copy of the system, so there is nothing to download here.</div>
                @endif
                @foreach($devices as $d)
                    <div class="dc-reader">
                        @if(!$d->isStarted())
                            <span class="cs-pill amber"><i class="bi bi-pause-circle"></i>not started</span>
                        @else
                            <span class="cs-pill {{ $d->last_state === 'error' ? 'red' : ($d->last_seen_at ? 'green' : 'gold') }}"><i class="bi bi-hdd-network"></i>{{ $d->last_state === 'error' ? 'cannot read BTLock' : ($d->last_seen_at ? 'reporting' : 'waiting for the reader') }}</span>
                        @endif
                        <div><div class="fw-semibold">{{ $d->name }}</div><div class="cs-small cs-muted">token ending …{{ $d->token_hint }} · @if(!$d->isStarted())no connection is accepted until you press Start integration @else started {{ $d->started_at->copy()->setTimezone(DoorCards::timezone())->format('D d/m H:i') }}{{ $d->starter ? ' by ' . $d->starter->name : '' }} · {{ $d->last_seen_at ? 'last reported ' . $d->last_seen_at->copy()->setTimezone(DoorCards::timezone())->format('D d/m H:i') : 'has not reported yet' }}@endif</div></div>
                        <div class="ms-auto d-flex gap-2 flex-wrap">
                            @if(!$d->isStarted())
                                <form method="POST" action="{{ route('admin.sheet.door-cards.readers.start', $d) }}" onsubmit="return confirm('Start integration for this reader? The server will begin to accept BTLock\'s doors and cards from it. Nothing is shown to staff until you also press Go live.')">@csrf<button class="cs-btn sm gold"><i class="bi bi-play-circle"></i>Start integration</button></form>
                            @endif
                            <form method="POST" action="{{ route('admin.sheet.door-cards.readers.revoke', $d) }}" onsubmit="return confirm('Revoke this reader? It will no longer be able to sign in.')">@csrf<button class="cs-btn sm danger"><i class="bi bi-slash-circle"></i>Revoke</button></form>
                        </div>
                    </div>
                @endforeach
                @if($devices->isEmpty())<div class="cs-muted mb-3">No reader has been made yet.</div>@endif
                <div class="cs-small cs-muted mb-2">Making a reader does not connect anything. The server refuses every message from it until you press <strong>Start integration</strong>.</div>
                <form method="POST" action="{{ route('admin.sheet.door-cards.readers.store') }}" class="d-flex gap-2 flex-wrap align-items-end pt-2">@csrf
                    <div style="flex:1 1 260px;max-width:420px"><label class="cs-l" for="dcName">Make a reader</label><input type="text" name="name" id="dcName" class="form-control @error('name') is-invalid @enderror" maxlength="120" placeholder="Front desk PC" value="{{ old('name') }}" required>@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div><button class="cs-btn gold"><i class="bi bi-plus-lg"></i>Make reader and token</button></div>
                </form>
                @if($revoked)<div class="cs-small cs-muted mt-2">{{ $revoked }} revoked reader{{ $revoked === 1 ? '' : 's' }} not shown.</div>@endif
            </div>
        </div>

        <div class="cs-card" id="doors">
            <div class="cs-h"><h2><span class="dc-step"><span class="no">2</span></span>BTLock doors and rooms</h2>
                @if($ready['suggested'])<form method="POST" action="{{ route('admin.sheet.door-cards.doors.confirm-all') }}" onsubmit="return confirm('Confirm all {{ $ready['suggested'] }} suggested matches? Do this only after you have checked them, for example in the Mockup.')">@csrf<button class="cs-btn sm gold"><i class="bi bi-check2-all"></i>Confirm all {{ $ready['suggested'] }} suggested</button></form>@endif
                @if($doors->isNotEmpty())<div class="d-flex gap-2 align-items-center flex-wrap"><label class="cs-small cs-sub d-flex align-items-center gap-2 mb-0"><input type="checkbox" id="dcOnlyOpen" class="form-check-input mt-0"> Only doors without a room</label><div class="dc-search"><i class="bi bi-search"></i><input type="search" id="dcDoorFilter" class="form-control" placeholder="Find a door"></div></div>@endif
            </div>
            @if($doors->isEmpty())
                <div class="cs-empty"><div class="ic"><i class="bi bi-door-closed"></i></div><h3>No doors yet</h3><div>BTLock's doors appear here after the reader reports. A door whose name is a room number (4002 and room 4002) is matched by itself.</div></div>
            @else
                <div class="cs-b pb-0 cs-small cs-sub">A door whose name is a room number is only <strong>suggested</strong> for that room. Nothing is bound until a person has checked it: press Confirm, or choose the room yourself and Save (that counts as checking it).</div>
                <div class="dc-scroll"><table class="dc-table" id="dcDoors">
                    <thead><tr><th>BTLock door</th><th>Live cards</th><th>Daily Sheet room</th><th></th></tr></thead>
                    <tbody>
                    @foreach($doors as $door)
                        <tr data-open="{{ $door->room_id ? 0 : 1 }}" data-q="{{ mb_strtolower($door->door_name . ' ' . $door->door_id) }}">
                            <td class="num"><span class="fw-semibold">{{ $door->door_name ?: $door->door_id }}</span><div class="cs-small cs-muted">id {{ $door->door_id }}</div></td>
                            <td class="num">{{ $liveByDoor[$door->door_id] ?? 0 }}</td>
                            <td colspan="2">
                                <form method="POST" action="{{ route('admin.sheet.door-cards.doors.update', $door) }}" class="d-flex gap-2 align-items-center flex-wrap">@csrf @method('PUT')
                                    {{-- Only the chosen room is in the row; the whole room list is filled in when the box is first used (one shared list, not one per door). --}}
                                    <select name="room_id" class="form-select" style="max-width:260px" data-lazy-rooms>
                                        <option value="">Not matched to a room</option>
                                        @if($door->room)<option value="{{ $door->room_id }}" selected>{{ DoorCardCheck::roomLabel($door->room) }}</option>@endif
                                    </select>
                                    <button class="cs-btn sm"><i class="bi bi-check2"></i>Save</button>
                                    @if($door->isConfirmed())<span class="cs-pill green"><i class="bi bi-check-circle"></i>{{ $door->mapped_by === 'manual' ? 'set by hand' : 'confirmed' }}{{ $door->confirmed_at ? ' ' . $door->confirmed_at->copy()->setTimezone(DoorCards::timezone())->format('d/m') : '' }}{{ $door->confirmer ? ' by ' . $door->confirmer->name : '' }}</span>
                                    @elseif($door->isSuggested())<span class="cs-pill amber"><i class="bi bi-question-circle"></i>suggested by name, not checked</span>
                                    @else<span class="cs-pill">no room</span>@endif
                                </form>
                                @if($door->isSuggested())<form method="POST" action="{{ route('admin.sheet.door-cards.doors.confirm', $door) }}" class="mt-1">@csrf<button class="cs-btn sm gold"><i class="bi bi-check2"></i>Confirm this match</button></form>@endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
                <template id="dcRoomOptions">@foreach($rooms as $room)<option value="{{ $room['id'] }}">{{ $room['label'] }}</option>@endforeach</template>
            @endif
        </div>

        <div class="cs-card">
            <div class="cs-h"><h2><span class="dc-step"><span class="no">3</span></span>Rules</h2></div>
            <form method="POST" action="{{ route('admin.sheet.door-cards.settings') }}" class="cs-b">@csrf
                <div class="dc-grid">
                    <div>
                        <label class="cs-l" for="dcGrace">Grace after check-out (minutes)</label>
                        <input type="number" name="grace" id="dcGrace" class="form-control @error('grace') is-invalid @enderror" min="0" max="720" value="{{ old('grace', $grace) }}" required>
                        @error('grace')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="cs-hint">A card is flagged when it ends later than the guest's departure day at the check-out time ({{ $checkOut }}) plus this. BTLock's own default end time is often later than ours: 90 minutes lets 12:30 pass.</div>
                    </div>
                    <div>
                        <label class="cs-l" for="dcSilent">Reader silent after (minutes)</label>
                        <input type="number" name="silent" id="dcSilent" class="form-control @error('silent') is-invalid @enderror" min="2" max="1440" value="{{ old('silent', $silent) }}" required>
                        @error('silent')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="cs-hint">How long without a word from the reader before this page says it is silent and the data may be old.</div>
                    </div>
                    <div>
                        <label class="cs-l" for="dcShared">BTLock logins several people share</label>
                        <input type="text" name="shared" id="dcShared" class="form-control @error('shared') is-invalid @enderror" maxlength="500" placeholder="rec, frontdesk" value="{{ old('shared', $shared) }}">
                        @error('shared')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="cs-hint">Separate with commas. Cards issued under these names are listed as a note, because BTLock cannot say who made them.</div>
                    </div>
                </div>
                <div class="mt-3"><button class="cs-btn gold"><i class="bi bi-check2"></i>Save rules</button></div>
            </form>
        </div>

        <div class="cs-card" id="card-types">
            <div class="cs-h"><h2><i class="bi bi-person-badge"></i>Card types</h2></div>
            <div class="cs-b">
                <div class="cs-small cs-sub mb-3">BTLock gives every card a type (the card type you see when a card is read). Choose how each type is treated. <strong>Automatic</strong>: a card is a master card when it has no door of its own, opens more than one door{{ $live ? ', or its door belongs to no room' : ' (and, once Door cards is live, when its door belongs to no room)' }}. <strong>Master card</strong>: every card of the type is listed on the Master cards tab and left out of the room comparison. <strong>Room card</strong>: never a master card, whatever doors it opens (use it for the guest card). Types appear here once the reader has reported a card of that type.</div>
                @if($cardTypes->isEmpty())
                    <div class="cs-muted">No card has been reported yet, so there are no types to set.</div>
                @else
                    <form method="POST" action="{{ route('admin.sheet.door-cards.card-types') }}">@csrf
                        <div class="dc-scroll"><table class="dc-table">
                            <thead><tr><th>Type</th><th>Cards</th><th>Live now</th><th>No door of its own</th><th>Several doors</th><th>Treat as</th></tr></thead>
                            <tbody>
                                @foreach($cardTypes as $i => $t)
                                    <tr>
                                        <td class="num fw-semibold">{{ $t['type'] !== '' ? $t['type'] : '(no type)' }}<input type="hidden" name="types[{{ $i }}]" value="{{ $t['type'] }}"></td>
                                        <td class="num">{{ $t['cards'] }}</td><td class="num">{{ $t['live'] }}</td><td class="num">{{ $t['no_door'] }}</td><td class="num">{{ $t['several'] }}</td>
                                        <td><select name="modes[{{ $i }}]" class="form-select form-select-sm" style="min-width:160px" aria-label="How to treat card type {{ $t['type'] !== '' ? $t['type'] : '(no type)' }}">
                                            @foreach(DoorCards::TYPE_MODES as $mk => $ml)<option value="{{ $mk }}" @selected($t['mode'] === $mk)>{{ $ml }}</option>@endforeach
                                        </select></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table></div>
                        <div class="mt-3"><button class="cs-btn gold"><i class="bi bi-check2"></i>Save card types</button></div>
                    </form>
                @endif
            </div>
        </div>

        @include('admin.sheet._door-golive', ['compact' => false])
    @endif
</div>
<script>
(function () {
    var chips = document.getElementById('dcChips');
    if (chips) {
        chips.addEventListener('click', function (e) {
            var b = e.target.closest('.dc-chip'); if (!b) return;
            chips.querySelectorAll('.dc-chip').forEach(function (x) { x.classList.toggle('on', x === b); });
            var code = b.getAttribute('data-code');
            document.querySelectorAll('.dc-find').forEach(function (r) { r.style.display = (!code || r.getAttribute('data-code') === code) ? '' : 'none'; });
            document.querySelectorAll('[data-group]').forEach(function (g) {
                var n = g.nextElementSibling, any = false;
                while (n && n.classList.contains('dc-find')) { if (n.style.display !== 'none') any = true; n = n.nextElementSibling; }
                g.style.display = any ? '' : 'none';
            });
        });
    }
    function rowFilter(inputId, tableId, onlyOpenId) {
        var input = document.getElementById(inputId), table = document.getElementById(tableId);
        if (!input || !table) return;
        var open = onlyOpenId ? document.getElementById(onlyOpenId) : null;
        function run() {
            var q = input.value.trim().toLowerCase(), o = open && open.checked;
            table.querySelectorAll('tbody tr').forEach(function (r) {
                var ok = (!q || (r.getAttribute('data-q') || '').indexOf(q) > -1) && (!o || r.getAttribute('data-open') === '1');
                r.style.display = ok ? '' : 'none';
            });
        }
        input.addEventListener('input', run); if (open) open.addEventListener('change', run);
    }
    rowFilter('dcDoorFilter', 'dcDoors', 'dcOnlyOpen');

    // Set up: the room list of a door's box is filled in the first time the box is used.
    var roomTpl = document.getElementById('dcRoomOptions');
    if (roomTpl) {
        document.addEventListener('focusin', function (e) {
            var s = e.target;
            if (!s || !s.matches || !s.matches('select[data-lazy-rooms]') || s.getAttribute('data-filled')) return;
            var cur = s.value;
            [].slice.call(s.options).forEach(function (o) { if (o.value !== '') s.removeChild(o); });
            s.appendChild(roomTpl.content.cloneNode(true));
            s.value = cur; s.setAttribute('data-filled', '1');
        });
    }

    // Live cards: the first 40 rows come when the tab opens, "Show more" and the search ask the server again (small calls, page stays light).
    var body = document.getElementById('dcCardsBody');
    if (body) {
        var more = document.getElementById('dcMore'), count = document.getElementById('dcCount'), box = document.getElementById('dcFilter');
        var url = body.getAttribute('data-url'), term = '', seq = 0, timer = null, active = false, loadedTerm = null;
        function load(reset) {
            var mine = ++seq, offset = reset ? 0 : body.querySelectorAll('tr[data-card]').length;
            if (reset) { body.innerHTML = '<tr><td colspan="7" class="cs-muted p-3">Loading the cards…</td></tr>'; more.hidden = true; count.textContent = ''; }
            else { more.disabled = true; more.textContent = 'Loading…'; }
            fetch(url + '?offset=' + offset + '&q=' + encodeURIComponent(term), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
                .then(function (d) {
                    if (mine !== seq) return;
                    if (reset) body.innerHTML = '';
                    if (d.total === 0) body.innerHTML = '<tr><td colspan="7" class="cs-muted p-3">' + (term ? 'No card matches "' + term.replace(/</g, '&lt;') + '".' : 'No live cards.') + '</td></tr>';
                    else body.insertAdjacentHTML('beforeend', d.html);
                    more.disabled = false; more.hidden = d.left <= 0;
                    more.innerHTML = '<i class="bi bi-chevron-down"></i>Show ' + Math.min(d.left, 40) + ' more';
                    count.textContent = d.total ? 'Showing ' + d.shown + ' of ' + d.total + (term ? ' matching' : '') + ' live cards' : '';
                })
                .catch(function () {
                    if (mine !== seq) return;
                    if (reset) body.innerHTML = '<tr><td colspan="7" class="p-3" style="color:#B91C1C">The cards could not be loaded. <a href="#" id="dcRetry">Try again</a></td></tr>';
                    more.disabled = false; more.textContent = 'Could not load. Try again';
                });
        }
        more.addEventListener('click', function () { load(false); });
        body.addEventListener('click', function (e) { if (e.target.id === 'dcRetry') { e.preventDefault(); load(true); } });
        if (box) box.addEventListener('input', function () { if (!active) return; clearTimeout(timer); timer = setTimeout(function () { term = box.value.trim(); loadedTerm = term; load(true); }, 300); });
        // The Live cards tab has two views of these cards (the room grid is the default). Rows are fetched when the table is first shown, and again
        // when the search box changed while the grid was on screen.
        window.dcTable = {
            show: function () { active = true; var t = box ? box.value.trim() : ''; if (loadedTerm !== t) { term = t; loadedTerm = t; load(true); } },
            hide: function () { active = false; clearTimeout(timer); }
        };
    }

    // Master cards: the same small calls (40 rows, a state filter and the server-side search).
    var mBody = document.getElementById('dcMasterBody');
    if (mBody) {
        var mMore = document.getElementById('dcMasterMore'), mCount = document.getElementById('dcMasterCount'), mBox = document.getElementById('dcMasterFilter'), mStates = document.getElementById('dcMasterStates');
        var mUrl = mBody.getAttribute('data-url'), mTerm = '', mState = 'live', mSeq = 0, mTimer = null;
        function mLoad(reset) {
            var mine = ++mSeq, offset = reset ? 0 : mBody.querySelectorAll('tr[data-card]').length;
            if (reset) { mBody.innerHTML = '<tr><td colspan="7" class="cs-muted p-3">Loading the master cards…</td></tr>'; mMore.hidden = true; mCount.textContent = ''; }
            else { mMore.disabled = true; mMore.textContent = 'Loading…'; }
            fetch(mUrl + '?offset=' + offset + '&state=' + mState + '&q=' + encodeURIComponent(mTerm), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
                .then(function (d) {
                    if (mine !== mSeq) return;
                    if (reset) mBody.innerHTML = '';
                    if (d.total === 0) mBody.innerHTML = '<tr><td colspan="7" class="cs-muted p-3">' + (mTerm ? 'No master card matches "' + mTerm.replace(/</g, '&lt;') + '".' : 'No ' + (mState === 'all' ? '' : mState + ' ') + 'master cards.') + '</td></tr>';
                    else mBody.insertAdjacentHTML('beforeend', d.html);
                    mMore.disabled = false; mMore.hidden = d.left <= 0;
                    mMore.innerHTML = '<i class="bi bi-chevron-down"></i>Show ' + Math.min(d.left, 40) + ' more';
                    mCount.textContent = d.total ? 'Showing ' + d.shown + ' of ' + d.total + (mTerm ? ' matching' : '') + ' master cards' : '';
                })
                .catch(function () {
                    if (mine !== mSeq) return;
                    if (reset) mBody.innerHTML = '<tr><td colspan="7" class="p-3" style="color:#B91C1C">The master cards could not be loaded. <a href="#" id="dcMasterRetry">Try again</a></td></tr>';
                    mMore.disabled = false; mMore.textContent = 'Could not load. Try again';
                });
        }
        mMore.addEventListener('click', function () { mLoad(false); });
        mBody.addEventListener('click', function (e) { if (e.target.id === 'dcMasterRetry') { e.preventDefault(); mLoad(true); } });
        if (mBox) mBox.addEventListener('input', function () { clearTimeout(mTimer); mTimer = setTimeout(function () { mTerm = mBox.value.trim(); mLoad(true); }, 300); });
        if (mStates) mStates.addEventListener('click', function (e) {
            var b = e.target.closest('.dc-chip'); if (!b) return;
            mStates.querySelectorAll('.dc-chip').forEach(function (x) { x.classList.toggle('on', x === b); });
            mState = b.getAttribute('data-state'); mLoad(true);
        });
        mLoad(true);
    }
})();
</script>
@if($tab === 'cards' && $live)@include('admin.sheet._door-live-grid-js')@endif
@endsection
