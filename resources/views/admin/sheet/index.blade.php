@extends('layouts.admin')
@section('page-title', 'Daily Sheet')
@section('content')
@include('admin.sheet._ui')
@php
    use App\Models\Sheet\Stay;
    use Illuminate\Support\Str;
    $me = auth()->user();
    $canCreate = $me->canRoute('admin.sheet.stays.store');
    $canHandover = $me->canRoute('admin.sheet.handover.list'); // Hand over: print the guests in the house (extra sheet.handover)
    $canDoorCards = $me->canRoute('admin.sheet.door-cards.index'); // Door cards: BTLock's live key cards against the sheet (extra sheet.door_cards)
    $doorWarn = $canDoorCards && \App\Services\Sheet\DoorCards::hasReader() ? \App\Services\Sheet\DoorCards::warningCount() : 0;
    $showKeys = $canDoorCards && \App\Services\Sheet\DoorCards::isLive();   // the small "card issued" chip under a room number, filled by one AJAX call
    $doorConn = $canDoorCards ? \App\Services\Sheet\DoorCards::connectionFor($me) : null;   // Live / Offline / ... next to the Door cards button, once a reader is connected
    $canDownloadReader = $me->canRoute('admin.sheet.door-cards.download') && \App\Services\Sheet\DoorCards::readerPackage() !== null;   // the program to install on the front-desk PC
    $canHistory = $me->canRoute('admin.sheet.rooms.history'); // Daily Sheet → History
    $kpiRooms = $me->hasPermission('sheet', 'kpi_rooms'); $kpiMoney = $me->hasPermission('sheet', 'kpi_money'); $mapMoney = $me->hasPermission('sheet', 'map_amounts'); // the strip at the top
    $canEdit   = $me->canRoute('admin.sheet.stays.update');
    $canStatus = $me->canRoute('admin.sheet.stays.status');
    $canPay    = $me->canRoute('admin.sheet.payments.store');
    $canRefund = $me->canRoute('admin.sheet.refunds.store');                 // "Refund payments" (opt-in extra): the REFUND status opens the Refund dialogue
    $canLabel  = $me->canRoute('admin.sheet.stays.payment-status');          // put a label status on the Payment status column
    $canSend   = $me->canRoute('admin.sheet.stays.send-to-sheet') && \App\Services\Sheet\PushQueue::mode() !== 'off'; // Send on a row: this guest's whole row to the Google Sheet
    $sendMode  = \App\Services\Sheet\PushQueue::mode();
    $back      = request()->getRequestUri();
    $m0  = fn ($v) => ((float) $v < 0 ? '−' : '') . $currency . number_format(abs((float) $v), 2);   // the hotel's currency symbol before every amount
    $m   = fn ($v) => abs($v) < 0.005 ? new \Illuminate\Support\HtmlString('<span class="z">–</span>') : $m0($v);
    $dd  = fn ($c) => $c ? $c->format('d/m') : '';
    $short = fn ($v) => $currency . ($v >= 1000 ? rtrim(rtrim(number_format($v / 1000, 1), '0'), '.') . 'k' : number_format($v, 0));
    $prevDay = $day->copy()->subDay()->toDateString();
    $nextDay = $day->copy()->addDay()->toDateString();
    $viewQ = $activeView ? ['view' => $activeView['id'], 'sync' => 1] : []; // on a saved view every link says "this is the view's own state"
    $baseQ = array_filter(['date' => $isToday ? null : $day->toDateString()] + $viewQ + $filters, fn ($v) => $v !== '' && $v !== null);
    $u = fn (array $over = []) => route('admin.sheet.index', array_filter(array_merge($baseQ, $over), fn ($v) => $v !== '' && $v !== null));
    $dateQ = array_filter(['date' => $isToday ? null : $day->toDateString()]);
    $keepQ = $dateQ + $viewQ;
    $canSave = collect($filters)->filter()->isNotEmpty();
    $rowsShown = collect($blocks)->flatMap(fn ($b) => collect($b['rooms'])->flatMap(fn ($r) => $r['rows']));
    $tot = ['total' => $rowsShown->sum(fn ($r) => $r['fig']['total']), 'paid' => $rowsShown->sum(fn ($r) => $r['fig']['paid']), 'due' => $rowsShown->sum(fn ($r) => max(0, $r['fig']['due']))];
    $quickIcons = ['action' => 'bi-lightning-charge', 'owing' => 'bi-hourglass-split', 'leaving' => 'bi-box-arrow-right', 'arriving' => 'bi-box-arrow-in-right', 'inhouse' => 'bi-person-check', 'credit' => 'bi-arrow-return-left', 'empty' => 'bi-door-open', 'auto' => 'bi-arrow-repeat'];
    $sortLabels = ['room' => 'Room', 'guest' => 'Guest', 'company' => 'Company', 'stay' => 'Stay', 'rent' => 'Rent', 'total' => 'Total', 'extras' => 'Extras', 'paid' => 'Paid', 'due' => 'Due', 'status' => 'Status', 'rooms' => 'Rooms status'];
    $sortLink = function (string $key, string $class = '') use ($filters, $u, $sortLabels) {
        $on = $filters['sort'] === $key;
        $next = !$on ? ['sort' => $key, 'dir' => ''] : ($filters['dir'] === '' ? ['sort' => $key, 'dir' => 'desc'] : ['sort' => '', 'dir' => '']);
        $icon = !$on ? 'bi-chevron-expand' : ($filters['dir'] === 'desc' ? 'bi-sort-down' : 'bi-sort-up');
        $word = !$on ? 'Sort by ' . strtolower($sortLabels[$key]) : ($filters['dir'] === '' ? 'Sorted low to high: click for high to low' : 'Sorted high to low: click to clear');

        return new \Illuminate\Support\HtmlString('<a href="' . e($u($next)) . '" class="sx-sort' . ($on ? ' on' : '') . '" title="' . e($word) . '">' . e($sortLabels[$key]) . '<i class="bi ' . $icon . '"></i></a>');
    };
    $kRoom = fn ($k) => \App\Models\Sheet\Status::key('room', $k);
    $split = $ui['extras'] === 'split';
    $cols = $split ? 14 : 12;   // the table must have exactly this many columns in every row, or a blank strip appears on the right
    $tone = ['overdue' => 'bad', 'noshow' => 'bad', 'departing' => 'warn', 'checkin' => 'soon', 'expected' => 'soon'];
@endphp

@fragment('sx')
<div class="cs sx {{ $ui['density'] === 'compact' ? 'sx-compact' : '' }} " id="sxPage" data-live-me="{{ (int) auth()->id() }}" data-live-version="{{ $liveVersion }}" data-live-poll="{{ config('sheet.live.poll_seconds') }}" data-live-jitter="{{ config('sheet.live.jitter_ms') }}" data-live-on="{{ \App\Services\Sheet\ChangeFeed::enabled() ? 1 : 0 }}" data-date="{{ $day->toDateString() }}" data-sync-token="{{ \App\Http\Controllers\Admin\Sheet\SheetController::pulseToken() }}" data-clock-token="{{ \App\Http\Controllers\Admin\Sheet\SheetController::clockToken() }}">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div id="sxTitle">
            <h1 class="cs-title"><i class="bi bi-grid-3x3-gap" style="color:var(--gold)"></i>Daily Sheet
                @if($isToday)<span class="cs-pill green">Today</span>@else<span class="cs-pill amber"><i class="bi bi-clock-history"></i>Looking back</span>@endif
                @include('admin.sheet._sync-icon')
                @if(\App\Services\Sheet\ChangeFeed::enabled())<span id="sxLive" class="lv-pill live" role="status" tabindex="0" aria-live="polite"><i class="lv-dot"></i><span>Live</span></span>@endif
            </h1>
            <div class="cs-sub mt-1">{{ $hotel }} · {{ $day->format('l, d F Y') }}@if($syncInfo['on'] && $syncInfo['editor'] !== '' && $syncInfo['edited_at'] !== '') @php $edAt = \Illuminate\Support\Carbon::parse($syncInfo['edited_at']); @endphp · <span title="Who Google says last edited the Google Sheet. The name is the last editor at that moment, not necessarily who changed a given row."><i class="bi bi-person-check"></i> Google Sheet last edited by <b>{{ $syncInfo['editor'] }}</b>, {{ $edAt->isToday() ? $edAt->format('H:i') : $edAt->format('d/m H:i') }}</span>@endif</div>
        </div>
        <div class="d-flex gap-2 flex-wrap align-items-center">
            <span id="sxNewStayBtn" class="d-inline-flex align-items-center gap-2">@if($canCreate && $isToday)<button type="button" class="cs-btn gold" data-new-stay-any title="Check in a guest into any free room"><i class="bi bi-person-plus"></i>New check-in</button>@elseif($canCreate)<span class="cs-small cs-muted" title="Check-ins are entered on today's sheet">Check-ins: open today</span>@endif @if($canPay && $isToday)<button type="button" class="cs-btn" data-quickpay-open title="Record a payment: pick the room that is paying"><i class="bi bi-cash-coin"></i>Quick Pay</button>@endif @if($canHandover && $isToday)<button type="button" class="cs-btn" data-handover-open title="Print the guests in the house for the next shift, with your name and a signature line"><i class="bi bi-clipboard-check"></i>Hand over</button>@endif @if($canDoorCards)<a href="{{ route('admin.sheet.door-cards.index') }}" class="cs-btn" title="The key cards BTLock says are live, compared with the guests on the sheet"><i class="bi bi-key"></i>Door cards @if($doorWarn)<span class="cs-pill amber" style="height:18px;padding:0 7px">{{ $doorWarn }}</span>@endif <span class="sx-conn {{ $doorConn['tone'] ?? '' }}" data-door-conn title="{{ $doorConn['title'] ?? '' }}" @if(!$doorConn) hidden @endif><i></i><b>{{ $doorConn['label'] ?? '' }}</b></span></a>@endif
                    @if($canDownloadReader)<a href="{{ route('admin.sheet.door-cards.download') }}" class="cs-btn" aria-label="Download the Door cards reader" title="Download the Door cards reader: a zip to extract and install on the front-desk PC (the PC that runs BTLock)"><i class="bi bi-download"></i>@if(!$doorConn) Download reader @endif</a>@endif</span>
            <form method="GET" action="{{ route('admin.sheet.index') }}" class="d-flex gap-1 align-items-center" id="sxDateNav">
                @foreach($viewQ + array_filter($filters) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                <a href="{{ $u(['date' => $prevDay]) }}" class="cs-btn icon" title="Previous day" aria-label="Previous day"><i class="bi bi-chevron-left"></i></a>
                <input type="date" name="date" value="{{ $day->toDateString() }}" class="form-control" style="height:34px;width:150px;" aria-label="Date">
                <a href="{{ $u(['date' => $nextDay]) }}" class="cs-btn icon" title="Next day" aria-label="Next day"><i class="bi bi-chevron-right"></i></a>
                @unless($isToday)<a href="{{ $u(['date' => '']) }}" class="cs-btn">Today</a>@endunless
            </form>
            <div class="dropdown">
                <button class="cs-btn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" title="How the sheet looks. Saved for you."><i class="bi bi-sliders"></i>Display</button>
                <div class="dropdown-menu dropdown-menu-end p-3" style="min-width:260px;font-size:.85rem;">
                    <div class="cs-small cs-muted mb-2">Saved for you, on every device.</div>
                    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="sxPrefMap" @checked($ui['map'])><label class="form-check-label" for="sxPrefMap">Floor map</label></div>
                    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="sxPrefCompact" @checked($ui['density'] === 'compact')><label class="form-check-label" for="sxPrefCompact">Compact rows</label></div>
                    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="sxPrefSplit" @checked($ui['extras'] === 'split')><label class="form-check-label" for="sxPrefSplit">Show resto, laundry and other separately</label></div>
                    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" id="sxPrefEmpty" @checked($ui['empty'])><label class="form-check-label" for="sxPrefEmpty">Show empty rooms</label></div>
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="sxPrefMerge" @checked($ui['merge'])><label class="form-check-label" for="sxPrefMerge">Merge floors when sorting<div class="cs-small cs-muted">Off: each floor is sorted on its own</div></label></div>
                    <hr class="my-2">
                    <div class="d-flex gap-2"><button type="button" class="cs-btn sm" data-floors="open"><i class="bi bi-arrows-expand"></i>Expand floors</button><button type="button" class="cs-btn sm" data-floors="close"><i class="bi bi-arrows-collapse"></i>Collapse floors</button></div>
                </div>
            </div>
        </div>
    </div>

    @if($buildings->isEmpty())
        <div class="cs-card"><div class="cs-empty">
            <div class="ic"><i class="bi bi-building-add"></i></div><h3>Set up a building first</h3>
            <div>The sheet shows your rooms floor by floor. Add a building, generate its floors and add the rooms.</div>
            @canroute('admin.sheet-setup.buildings.index')<a href="{{ route('admin.sheet-setup.buildings.index') }}" class="cs-btn gold mt-3"><i class="bi bi-plus-lg"></i>Set up buildings</a>@endcanroute
        </div></div>
    @else

    <div class="sx-wrap"><div id="sxMain">
    <div id="sxWarnings">@include('admin.sheet._sync-warnings')@include('admin.sheet._duplicates')</div>
    @if($kpiRooms || $kpiMoney)
    <div class="cs-card"><div class="cs-kpis {{ $kpiRooms && $kpiMoney ? 'k6' : 'k3' }}">
        @if($kpiRooms)
        <div class="cs-kpi"><div class="l"><i class="bi bi-door-closed"></i>Rooms occupied</div><div class="v">{{ $summary['occupied'] }}<span class="cs-muted" style="font-size:.9rem;font-weight:500;"> / {{ $summary['rooms'] }}</span></div><div class="t">{{ $summary['pax'] }} {{ Str::plural('guest', $summary['pax']) }}</div></div>
        <a class="cs-kpi" href="{{ $u(['f' => 'arriving']) }}"><div class="l"><i class="bi bi-box-arrow-in-right"></i>Check-in</div><div class="v">{{ $summary['arrivals'] }}</div></a>
        <a class="cs-kpi" href="{{ $u(['f' => 'leaving']) }}"><div class="l"><i class="bi bi-box-arrow-right"></i>Check-out</div><div class="v">{{ $summary['departures'] }}</div></a>
        @endif
        @if($kpiMoney)
        <div class="cs-kpi"><div class="l"><i class="bi bi-receipt"></i>Billed</div><div class="v">{{ $currency }}{{ number_format($summary['billed'], 0) }}</div><div class="t">Room + extras to date</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-cash-coin"></i>Paid</div><div class="v">{{ $currency }}{{ number_format($summary['paid'], 0) }}</div></div>
        <a class="cs-kpi {{ $summary['outstanding'] > 0 ? 'warn' : '' }}" href="{{ $u(['f' => 'owing']) }}"><div class="l"><i class="bi bi-hourglass-split"></i>Still due</div><div class="v">{{ $currency }}{{ number_format($summary['outstanding'], 0) }}</div>@if($summary['credit'] > 0)<div class="t">+ {{ $currency }}{{ number_format($summary['credit'], 0) }} in credit</div>@endif</a>
        @endif
    </div></div>
    @endif

    {{-- Saved views --}}
    <div class="sx-views" aria-label="Saved views">
        <span class="lbl"><i class="bi bi-bookmark-star"></i>Views</span>
        <a href="{{ route('admin.sheet.index', $dateQ + $everything) }}" class="sx-view {{ !$activeView ? 'on' : '' }}" title="The sheet as you left it when no view is selected">Everything</a>
        @foreach($views as $v)
            <span class="sx-view {{ $activeView && $activeView['id'] === $v['id'] ? 'on' : '' }}">
                <a href="{{ route('admin.sheet.index', ['view' => $v['id'], 'sync' => 1] + $v['query'] + $dateQ) }}" title="{{ $v['name'] }}">{{ $v['name'] }}</a>
                <form method="POST" action="{{ route('admin.sheet.views.destroy', $v['id']) }}" data-confirm="Delete the view “{{ $v['name'] }}”?">@csrf @method('DELETE')<button aria-label="Delete view {{ $v['name'] }}" title="Delete view"><i class="bi bi-x"></i></button></form>
            </span>
        @endforeach
        @if($canSave)<button type="button" class="sx-view add" data-bs-toggle="modal" data-bs-target="#sxSaveView"><i class="bi bi-plus-lg"></i>{{ $activeView ? 'Save as new view' : 'Save this view' }}</button>@endif
        @if($activeView)<span class="cs-small cs-muted"><i class="bi bi-info-circle me-1"></i>Filters and sorting you change here are kept in “{{ $activeView['name'] }}”.</span>
        @elseif($hasFilters || $filters['sort'] !== '')<span class="cs-small cs-muted"><i class="bi bi-info-circle me-1"></i>Kept for “Everything” only. Save them as a view to get them back in one click.</span>
        @elseif(!$views)<span class="cs-small cs-muted">Filter the sheet, then save it here to come back to it in one click.</span>@endif
    </div>

    {{-- Floor map --}}
    <div class="cs-card" id="sxMapCard" @unless($ui['map']) hidden @endunless>
        <div class="cs-h">
            <h2><i class="bi bi-map"></i>Floor map</h2>
            <div class="d-flex align-items-center gap-3 flex-wrap">
                <span class="sx-lg"><i class="sx-cell in"></i>In house</span><span class="sx-lg"><i class="sx-cell bad"></i>Problem</span><span class="sx-lg"><i class="sx-cell warn"></i>Leaves today</span><span class="sx-lg"><i class="sx-cell soon"></i>Arriving</span><span class="sx-lg"><i class="sx-cell"></i>Empty</span><span class="sx-lg"><i class="sx-cell blk"></i>Blocked</span>
            </div>
        </div>
        @php $mapFull = collect($mapBlocks)->filter(fn ($b) => count($b['rooms'])); $mapBare = collect($mapBlocks)->reject(fn ($b) => count($b['rooms'])); @endphp
        <div class="sx-map{{ $kpiRooms || $kpiMoney ? '' : ' tall' }}" tabindex="0" aria-label="Floor map, scrolls">
            @foreach($mapFull as $blk)
                <div class="sx-maprow">
                    <span class="n">@if($allBuildings)<span class="cs-muted">{{ $blk['building']->tabLabel() }}</span> @endif{{ $blk['floor']->heading() }}</span>
                    <span class="cells">
                    @forelse($blk['rooms'] as $r)
                        @php
                            $room = $r['room'];
                            $row = collect($r['rows'])->sortBy(fn ($x) => $x['stay']->status === 'checked_out' ? 1 : 0)->first();
                            if (!$row) { $cls = $room->isBlocked() ? 'blk' : ''; $sub = ''; $tip = $room->number . ' · ' . ($room->isBlocked() ? 'Blocked' . ($room->block_reason ? ' (' . $room->block_reason . ')' : '') : 'Empty'); }
                            else {
                                $s = $row['stay']; $cls = $s->status === 'checked_out' ? 'left' : ($tone[$row['state']] ?? 'in');
                                $due = $row['fig']['due'];
                                $sub = match ($row['state']) { 'overdue' => 'overdue', 'noshow' => 'no show', 'departing' => 'leaves', 'checkin' => 'arrives', 'expected' => 'expected', default => $mapMoney && $due > 0.004 ? $short($due) : '' };
                                $tip = $room->number . ' · ' . $s->guest_name . ' · ' . ($s->company->name ?? 'Individual') . ($mapMoney && $due > 0.004 ? ' · due ' . $currency . number_format($due, 2) : '') . (($is = $sheet->issue($row, $day)) ? ' · ' . $is[1] : '');
                            }
                        @endphp
                        <button type="button" class="sx-cell {{ $cls }} {{ $matchIds->has($room->id) ? '' : 'dim' }}" data-cell-room="{{ $room->id }}" @if($row) data-cell-stay="{{ $row['stay']->id }}" @endif title="{{ $tip }}"><b>{{ $room->number }}</b><small>{{ $sub }}</small></button>
                    @empty
                        <span class="cs-small cs-muted">No rooms yet</span>
                    @endforelse
                    </span>
                </div>
            @endforeach
            @if($mapFull->isEmpty())<div class="cs-small cs-muted p-2">No rooms in this building yet.</div>@endif
        </div>
        @if($mapBare->isNotEmpty())<div class="sx-mapnote cs-small cs-muted"><i class="bi bi-info-circle"></i>{{ $mapBare->count() }} {{ Str::plural('floor', $mapBare->count()) }} without rooms yet ({{ $mapBare->map(fn ($b) => $b['floor']->heading())->take(4)->implode(', ') }}{{ $mapBare->count() > 4 ? '…' : '' }}): add rooms under Buildings &amp; rooms.</div>@endif
    </div>

    {{-- Filters --}}
    <div class="sx-chips" role="tablist" aria-label="Quick filters">
        <a href="{{ $u(['f' => '']) }}" class="sx-chip {{ $filters['f'] === '' ? 'on' : '' }}">All<span class="n">{{ $counts['all'] }}</span></a>
        @foreach(\App\Services\Sheet\SheetService::QUICK as $k => $label)
            @continue($k === 'auto' && (!$isToday || !\App\Services\Sheet\StayService::autoContinueOn()) && $filters['f'] !== 'auto')   {{-- Auto continued is read from today's clock (nothing to say about another day) and only exists while the routine is switched on (Settings → Pricing → Stay times) --}}
            <a href="{{ $u(['f' => $filters['f'] === $k ? '' : $k]) }}" class="sx-chip {{ $k }} {{ $filters['f'] === $k ? 'on' : '' }} {{ $counts[$k] === 0 ? 'zero' : '' }}"><i class="bi {{ $quickIcons[$k] }}"></i>{{ $label }}<span class="n">{{ $counts[$k] }}</span></a>
        @endforeach
    </div>
    <div class="d-flex justify-content-between align-items-end flex-wrap gap-2 mb-2">
        @if($buildings->count() > 1)
        <nav class="cs-tabs" aria-label="Buildings">
            <a href="{{ $u(['building' => 'all', 'floor' => '']) }}" class="{{ $allBuildings ? 'on' : '' }}">All buildings</a>
            @foreach($buildings as $b)
                <a href="{{ $u(['building' => $b->id, 'floor' => '']) }}" class="{{ !$allBuildings && $building && $building->id === $b->id ? 'on' : '' }}">{{ $b->name }}<span class="n">{{ $perBuilding[$b->id] ?? 0 }}</span></a>
            @endforeach
        </nav>
        @else<span></span>@endif
        <form method="GET" action="{{ route('admin.sheet.index') }}" id="sxFilter" class="d-flex gap-2 flex-wrap align-items-center">
            <span id="sxFilterHidden">@foreach($keepQ as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            @foreach(['building', 'f'] as $k)@if($filters[$k] !== '')<input type="hidden" name="{{ $k }}" value="{{ $filters[$k] }}">@endif @endforeach</span>
            <div class="cs-search"><i class="bi bi-search"></i><input type="search" name="q" id="sxSearch" value="{{ $filters['q'] }}" class="form-control" placeholder="Room, guest, company or facture" aria-label="Search the sheet" autocomplete="off"></div>
            <select name="company" class="form-select sx-sel" aria-label="Company"><option value="">All companies</option><option value="none" @selected($filters['company'] === 'none')>Individuals</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected($filters['company'] === (string) $c->id)>{{ $c->name }}</option>@endforeach</select>
            @if(count($floorsList) > 1)<select name="floor" class="form-select sx-sel" aria-label="Floor"><option value="">All floors</option>@foreach($floorsList as $fl)<option value="{{ $fl['id'] }}" @selected($filters['floor'] === (string) $fl['id'])>{{ $fl['label'] }}</option>@endforeach</select>@endif
            @if($tags->isNotEmpty())<select name="tag" class="form-select sx-sel" aria-label="Room tag"><option value="">Any room type</option>@foreach($tags as $t)<option value="{{ $t->name }}" @selected(mb_strtolower($filters['tag']) === mb_strtolower($t->name))>{{ $t->name }}</option>@endforeach</select>@endif
            <span id="sxClear">@if($hasFilters)<a href="{{ route('admin.sheet.index', $keepQ + array_filter(['building' => $filters['building']])) }}" class="cs-btn" title="Show everything again"><i class="bi bi-x-lg"></i>Clear</a>@endif</span>
        </form>
    </div>

    {{-- Ledger --}}
    <div class="cs-card" id="sxLedger">
        @if($filters['sort'] !== '')
        <div class="sx-sortbar"><i class="bi bi-sort-down"></i>Sorted by <b>{{ strtolower($sortLabels[$filters['sort']]) }}</b>, {{ $filters['dir'] === 'desc' ? 'high to low' : 'low to high' }} · {{ $ui['merge'] ? 'floors are merged, each room shows its floor' : 'each floor is sorted on its own' }}<a href="{{ $u(['sort' => '', 'dir' => '']) }}" class="cs-btn sm"><i class="bi bi-x-lg"></i>Clear sort</a></div>
        @endif
        <div class="cs-tw">
        <table class="cs-t sx-t" id="sxTable">
            <thead><tr>
                <th>{{ $sortLink('room') }}</th><th>{{ $sortLink('guest') }}</th><th>{{ $sortLink('company') }}</th><th>{{ $sortLink('stay') }}</th><th class="r">{{ $sortLink('rent') }}</th><th class="r">{{ $sortLink('total') }}</th>
                @if($split)<th class="r">Resto</th><th class="r">Laundry</th><th class="r">Other</th>@else<th class="r">{{ $sortLink('extras') }}</th>@endif
                <th class="r">{{ $sortLink('paid') }}</th><th class="r">{{ $sortLink('due') }}</th><th>{{ $sortLink('status') }}</th><th>{{ $sortLink('rooms') }}</th><th class="r"></th>
            </tr></thead>
            @forelse($pageBlocks as $blk)
                @unless($loop->first)<tbody class="sx-gapb" aria-hidden="true"><tr class="sx-gap"><td colspan="{{ $cols }}"></td></tr></tbody>@endunless
                <tbody class="sx-fl" @if(empty($blk['flat'])) data-floor="{{ $blk['floor']->id }}" @endif>
                @unless(!empty($blk['flat']))
                <tr class="sx-grp" data-floor-toggle tabindex="0" role="button" aria-expanded="true" title="Show or hide this floor"><td colspan="{{ $cols }}">
                    <span class="g"><i class="bi bi-chevron-down sx-chev"></i><i class="bi bi-layers"></i>@if($allBuildings)<span class="cs-muted">{{ $blk['building']->tabLabel() }} ·</span> @endif{{ $blk['floor']->heading() }}</span>
                </td></tr>
                @endunless
                @foreach($blk['rooms'] as $r)
                    @php $room = $r['room']; @endphp
                    @if(empty($r['rows']))
                        <tr class="vac {{ $room->isBlocked() ? 'blk' : '' }}" id="room-{{ $room->id }}">
                            <td class="no">@if($canHistory)<a href="{{ route('admin.sheet.rooms.history', $room) }}" class="sx-hist" title="Who has stayed in room {{ $room->number }}">{{ $room->number }}</a>@else{{ $room->number }}@endif {{-- --}}@if(!empty($blk['flat']))<div class="cs-small cs-muted fw-normal">{{ $r['floor']->heading() }}</div>@endif</td>
                            <td colspan="{{ $cols - 4 }}" class="cs-muted">@if($room->isBlocked())<i class="bi bi-slash-circle me-1"></i>{{ $room->block_reason }}@endif</td>
                            <td></td>
                            <td>@include('admin.sheet._room-pill-empty')</td>
                            <td class="r">@if($canCreate && $isToday && !$room->isBlocked())<button type="button" class="cs-btn sm" data-new-stay data-room="{{ $room->id }}" data-number="{{ $room->number }}" data-rate="{{ $room->default_rate }}" data-url="{{ route('admin.sheet.stays.store', $room) }}"><i class="bi bi-person-plus"></i>Check in</button>@endif</td>
                        </tr>
                    @else
                        @foreach($r['rows'] as $i => $row)
                            @php
                                $s = $row['stay']; $f = $row['fig']; $st = Stay::STATES[$row['state']]; [$bg, $fg] = $s->companyColor();
                                $to = $s->countedUntil($day); $issue = $sheet->issue($row, $day);
                                $rst = $sheet->roomStatus($row); $pst = $sheet->payStatus($row);
                                $roomMenu = ['kind' => 'room', 'title' => 'Room status', 'stay' => $s->id, 'items' => $sheet->roomMenu($row), 'foot' => 'CHECKIN, CONTINUE, CHECKOUT and LATE CHECKOUT move the guest. Other statuses are labels. Names and colours are set in Settings → Statuses.'];
                                $payMenu = ['kind' => 'pay', 'title' => 'Payment status', 'stay' => $s->id, 'items' => $sheet->payMenu($row, $canPay, $canRefund, $canLabel),
                                    'foot' => 'DUE and PAID follow what is owed. A trigger decides what a status does: record a payment, refund, or just a label. Set in Settings → Statuses.'];
                                $extra = $f['resto'] + $f['laundry'] + $f['other'];
                                $asks = $canPay ? app(\App\Services\StayBilling::class)->openInvoices($s) : collect();   // an invoice may still ask (TVA) when the sheet says PAID
                                $payCfg = ['action' => route('admin.sheet.payments.store', $s), 'ref' => $s->guest_name . ' · room ' . $room->number, 'balance' => round(max(0, $f['due']), 2), 'stay' => $s->id, 'invoices' => $asks->all()];
                            @endphp
                            <tr class="stay tinted {{ $i > 0 ? 'again' : '' }}" data-stay="{{ $s->id }}" @if($i === 0) id="room-{{ $room->id }}" @endif style="--co:{{ $fg }};{{ $rst->style() }}">
                                <td class="no">@if($canHistory)<a href="{{ route('admin.sheet.rooms.history', $room) }}" class="sx-hist" title="Who has stayed in room {{ $room->number }}">{{ $room->number }}</a>@else{{ $room->number }}@endif {{-- --}}@if(!empty($blk['flat']))<div class="cs-small cs-muted fw-normal">{{ $r['floor']->heading() }}</div>@endif
                                    @if($showKeys && $isToday && in_array($s->status, ['in_house', 'reserved'], true))<div data-key-stay="{{ $s->id }}"></div>@endif</td>
                                <td><div class="fw-semibold">{{ $s->displayName() }}@if($s->pax > 1)<span class="cs-muted fw-normal"> · {{ $s->pax }} guests</span>@endif @if($s->moves->isNotEmpty())@php $mv = $s->moves->last(); @endphp<i class="bi bi-arrow-left-right ms-1 cs-muted" title="Moved from {{ $mv->from_label }} on {{ $mv->moved_on->format('d/m') }}: {{ $mv->reason }}"></i>@endif @if($s->notes)<i class="bi bi-chat-left-text ms-1 cs-muted" title="{{ $s->notes }}"></i>@endif</div>
                                    @if($s->people->isNotEmpty())<div class="sx-with">with {{ $s->people->map->displayName()->implode(', ') }}{{ $s->unnamed() ? ' · +' . $s->unnamed() . ' not named' : '' }}</div>@endif
                                    @if($s->factures->isNotEmpty())<div class="cs-small cs-muted">Facture {{ $s->factures->pluck('number')->implode(' · ') }}</div>@endif</td>
                                <td><span class="cs-co" style="background:{{ $bg }};color:{{ $fg }};">{{ $s->company->name ?? 'Individual' }}</span></td>
                                <td class="sx-stay">{{ $dd($s->arrival_date) }} <i class="bi bi-arrow-right cs-muted"></i> {{ $dd($to) }}<span class="cs-muted"> · {{ $f['days'] }} d</span>@if($s->planned_departure && $s->status === 'in_house')<div class="cs-small cs-muted">plans {{ $s->planned_departure->format('d/m') }}</div>@endif</td>
                                <td class="r">{{ $m0($s->rate) }}</td>
                                <td class="r">{{ $m($f['total']) }}</td>
                                @if($split)<td class="r">{{ $m($f['resto']) }}</td><td class="r">{{ $m($f['laundry']) }}</td><td class="r">{{ $m($f['other']) }}</td>@else<td class="r">{{ $m($extra) }}</td>@endif
                                <td class="r">{{ $m($f['paid']) }}</td>
                                <td class="r due {{ $f['pay'] }}">{{ $m0($f['due']) }}@if($f['pay'] === 'credit')<div class="cs-small">credit</div>@elseif($f['pay'] === 'paid')<div class="cs-small">paid</div>@endif</td>
                                <td><button type="button" class="rs rs-btn" style="{{ $pst->style() }}" data-st-menu="{{ json_encode($payMenu) }}" @if($f['pay'] === 'credit') title="Paid in advance: credit of {{ $currency }}{{ number_format(-$f['due'], 2) }}" @endif>{{ $pst->name }}</button>
                                    @if($canRefund)<button type="button" hidden data-refund="{{ json_encode(['config' => route('admin.sheet.refunds.config', $s), 'action' => route('admin.sheet.refunds.store', $s), 'ref' => $s->guest_name . ' · room ' . $room->number, 'stay' => $s->id]) }}" aria-hidden="true" tabindex="-1"></button>@endif</td>
                                <td>
                                    @if($canStatus && $isToday)<button type="button" data-rooms-status class="rs rs-btn" style="{{ $rst->style() }}" data-st-menu="{{ json_encode($roomMenu) }}">{{ $rst->name }}</button>
                                    @else<span class="rs" style="{{ $rst->style() }}">{{ $rst->name }}</span>@endif
                                    @if($issue && in_array($row['state'], ['overdue', 'noshow', 'continue', 'checkout'], true))<div class="rs-note {{ $issue[0] }}">{{ $issue[1] }}</div>@endif
                                </td>
                                <td class="r act">
                                    @if($canPay && ($f['due'] > 0.004 || $asks->isNotEmpty()))<button type="button" class="cs-btn sm icon" data-pay="{{ json_encode($payCfg) }}" title="Record a payment" aria-label="Record a payment for {{ $s->guest_name }}"><i class="bi bi-cash-coin"></i></button>@endif
                                    @if($canSend)<form method="POST" action="{{ route('admin.sheet.stays.send-to-sheet', $s) }}" class="d-inline m-0" data-confirm="{{ $sendMode === 'preview' ? 'Preview what would be sent for ' . $s->guest_name . ' (room ' . $room->number . ')? Nothing is written to the Google Sheet in Preview.' : 'Send ' . $s->guest_name . ' (room ' . $room->number . ') to the Google Sheet? This replaces what the sheet shows for room ' . $room->number . ' with this guest.' }}">@csrf<input type="hidden" name="_back" value="{{ $back }}"><button class="cs-btn sm icon" title="Send this guest to the Google Sheet (replaces the room's row)" aria-label="Send {{ $s->guest_name }} to the Google Sheet"><i class="bi bi-cloud-upload"></i></button></form>@endif
                                    <button type="button" class="cs-btn sm icon" data-open-stay="{{ $s->id }}" title="Open" aria-label="Open {{ $s->guest_name }}"><i class="bi bi-three-dots"></i></button>
                                </td>
                            </tr>
                        @endforeach
                    @endif
                @endforeach
                @if(!empty($blk['last']))
                    <tr class="sx-sub">
                        <td colspan="5"><b>{{ $blk['floor']->heading() }}</b><span class="cs-muted"> · Rooms occupied {{ $blk['occupied'] }} · Pax {{ $blk['pax'] }}</span></td>
                        <td class="r">{{ $m($blk['sum']['total']) }}</td>
                        @if($split)<td class="r">{{ $m($blk['sum']['resto']) }}</td><td class="r">{{ $m($blk['sum']['laundry']) }}</td><td class="r">{{ $m($blk['sum']['other']) }}</td>@else<td class="r">{{ $m($blk['sum']['resto'] + $blk['sum']['laundry'] + $blk['sum']['other']) }}</td>@endif
                        <td class="r">{{ $m($blk['sum']['paid']) }}</td>
                        <td class="r due {{ $blk['sum']['due'] > 0.004 ? 'due' : '' }}">{{ $m($blk['sum']['due']) }}</td>
                        <td colspan="3"></td>
                    </tr>
                @endif
                </tbody>
            @empty
                <tbody><tr><td colspan="{{ $cols }}"><div class="cs-empty"><div class="ic"><i class="bi bi-funnel"></i></div><h3>Nothing matches</h3><div>No room fits these filters on {{ $day->format('d F') }}.</div>
                    <a href="{{ route('admin.sheet.index', $keepQ) }}" class="cs-btn mt-3">Show everything</a></div></td></tr></tbody>
            @endforelse
            @if($rowsShown->isNotEmpty())
            <tfoot><tr><td colspan="5" class="fw-semibold">{{ $rowsShown->count() }} {{ Str::plural('stay', $rowsShown->count()) }} shown</td><td class="r fw-semibold">{{ $m0($tot['total']) }}</td><td @if($split) colspan="3" @endif></td><td class="r fw-semibold">{{ $m0($tot['paid']) }}</td><td class="r fw-bold" style="color:#B91C1C;">{{ $m0($tot['due']) }}</td><td colspan="3"></td></tr></tfoot>
            @endif
        </table>
        </div>
        @php $roomsListed = collect($pageBlocks)->sum(fn ($b) => count($b['rooms'])); @endphp
        @if($roomsListed > 0)
        <div class="sx-pager">
            <span class="cs-small cs-muted">{{ $roomsListed }} {{ Str::plural('room', $roomsListed) }} listed, every floor shown</span>
        </div>
        @endif
    </div>

    {{-- Day movement --}}
    <details class="cs-card" style="padding:0;">
        <summary class="cs-h" style="cursor:pointer;list-style:none;"><h2><i class="bi bi-arrow-left-right"></i>Movement since {{ $day->copy()->subDay()->format('d M') }}</h2><span class="cs-small cs-muted">Total · Opening · Difference, for the cash-up</span></summary>
        <div class="cs-tw"><table class="cs-t" style="min-width:0;">
            <thead><tr><th></th><th class="r">Room</th><th class="r">Resto</th><th class="r">Laundry</th><th class="r">Other</th><th class="r">Paid</th><th class="r">Amount due</th></tr></thead>
            <tbody>
                @foreach(['today' => ['Total', $day->format('d M')], 'opening' => ['Opening', $day->copy()->subDay()->format('d M')], 'diff' => ['Difference', 'today\'s movement']] as $k => [$label, $sub])
                    <tr class="{{ $k === 'diff' ? 'fw-semibold' : '' }}" @if($k === 'diff') style="background:#FBF6E6;" @endif>
                        <td>{{ $label }} <span class="cs-small cs-muted">{{ $sub }}</span></td>
                        @foreach(['room', 'resto', 'laundry', 'other', 'paid', 'due'] as $col)<td class="r">{{ $m0($movement[$k][$col]) }}</td>@endforeach
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    </details>
    </div>
    <div class="sx-loader" id="sxLoader" hidden role="status" aria-live="polite"><div class="box"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span>Loading…</div></div>
    </div>
    @endif
</div>
@endfragment

{{-- Side panel --}}
<div class="offcanvas offcanvas-end cs-modal" tabindex="-1" id="csPanel" style="width:min(780px,100vw);" aria-labelledby="csPanelTitle">
    <div class="offcanvas-body p-0" id="csPanelBody"><div class="cs-empty"><div class="ic"><i class="bi bi-hourglass-split"></i></div>Loading…</div></div>
</div>

@include('admin.sheet._stay-pay')
@include('admin.sheet._stay-refund')
@include('admin.sheet._stay-split')
@include('admin.sheet._panel-invoices-js')
@include('admin.sheet._panel-js')
@include('admin.sheet._inplace-js')
@include('admin.sheet._live-js')
@include('admin.sheet._live-drawer-js')
@if($canCreate)
@if($checkinRoom && $isToday && !$checkinRoom->isBlocked())<button type="button" hidden id="sxAutoCheckin" data-new-stay data-room="{{ $checkinRoom->id }}" data-number="{{ $checkinRoom->number }}" data-rate="{{ $checkinRoom->default_rate }}" data-url="{{ route('admin.sheet.stays.store', $checkinRoom) }}"></button>@endif

<div class="modal fade cs-modal" id="csNewStay" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog" id="csNSDialog"><form method="POST" id="csNewStayForm" class="modal-content" style="border-radius:14px;" data-guest-form data-lookup="{{ route('admin.sheet.guests.lookup') }}" data-avail="{{ route('admin.sheet.availability') }}">
        @csrf<input type="hidden" name="_back" value="{{ $back }}">
        <div class="modal-header"><div><h5 class="modal-title" style="font-size:1rem;">Check in a guest</h5><div class="cs-small cs-muted" id="csNSRoomLine">Room <b id="csNSRoom"></b></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body"><div class="row g-3">
            @if($errors->stay->any())<div class="col-12"><div class="alert alert-danger py-2 mb-0">{{ $errors->stay->first() }}</div></div>@endif
            <div class="col-6"><label class="cs-l">Arrival</label><input type="date" name="arrival_date" id="csNSFrom" class="form-control" value="{{ old('arrival_date', $day->toDateString()) }}" required></div>
            <div class="col-6"><label class="cs-l">Planned departure</label><input type="date" name="planned_departure" id="csNSTo" class="form-control" value="{{ old('planned_departure') }}"><div class="cs-hint" id="csNSToHint">Leave empty if you don't know yet: the room is then kept for an open-ended stay.</div></div>
            <div class="col-12" id="csNSMapBlock" hidden>
                <div class="d-flex justify-content-between align-items-end flex-wrap gap-2 mb-1">
                    <label class="cs-l mb-0">Room <span class="cs-muted fw-normal" id="csNSMapInfo"></span></label>
                    <div class="d-flex align-items-center gap-3 flex-wrap">
                        <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" id="csNSAll"><label class="form-check-label cs-small" for="csNSAll">Show all rooms, even taken or blocked</label></div>
                        <input type="search" id="csNSSearch" class="form-control form-control-sm" style="width:170px;" placeholder="Search room number" autocomplete="off" aria-label="Search room number">
                    </div>
                </div>
                <div id="csNSMap" class="sx-map" style="max-height:260px;border:1px solid var(--line);border-radius:10px;"></div>
                <div class="cs-hint" id="csNSChosen">Pick a room from the map. Only rooms free for these dates are shown, so change the dates first if the room you want is missing.</div>
            </div>
            @include('admin.sheet._guest-fields', ['grid' => 'bs', 'gf' => ['initials' => old('guest_initials'), 'name' => old('guest_name'), 'email' => old('email'), 'phone' => old('phone'), 'requests' => old('special_requests')]])
            <div class="col-8"><label class="cs-l">Company</label>
                <select name="company_id" id="csNSCompany" class="form-select"><option value="">Individual (no company)</option>@foreach($companies as $c)<option value="{{ $c->id }}" @selected(old('company_id') == $c->id)>{{ $c->name }}</option>@endforeach</select>
                <div class="cs-hint">Companies are managed in System → Companies.</div></div>
            <div class="col-4"><label class="cs-l">Guests</label><input type="number" name="pax" class="form-control" min="1" max="20" value="{{ old('pax', 1) }}" required></div>
            <div class="col-4"><label class="cs-l">Rate / night</label><div class="input-group"><span class="input-group-text">{{ $currency }}</span><input type="number" step="0.01" min="0" name="rate" id="csNSRate" class="form-control" value="{{ old('rate') }}" required></div></div>
            @include('admin.sheet._checkin-people')
            <div class="col-12"><div class="d-flex gap-2">
                <label class="cs-btn flex-fill" style="cursor:pointer;"><input type="radio" name="arrived" value="1" class="me-1" checked>Has arrived</label>
                <label class="cs-btn flex-fill" style="cursor:pointer;"><input type="radio" name="arrived" value="0" class="me-1">Expected later</label>
            </div></div>
            <div class="col-12"><label class="cs-l">Notes <span class="cs-muted fw-normal">(optional)</span></label><input name="notes" class="form-control" maxlength="500" value="{{ old('notes') }}"></div>
        </div></div>
        <div class="modal-footer"><button type="button" class="cs-btn" data-bs-dismiss="modal">Cancel</button><button class="cs-btn gold">Check in</button></div>
    </form></div>
</div>
@endif


@if(auth()->user()->canRoute('admin.sheet.sync-warnings.moved'))@include('admin.sheet._moved-modal')@endif
@if($canHandover)@include('admin.sheet._handover-modal')@endif

<div class="modal fade cs-modal" id="sxSaveView" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm"><form method="POST" action="{{ route('admin.sheet.views.store') }}" class="modal-content" style="border-radius:14px;">
        @csrf
        @foreach(array_filter($filters) as $k => $v)<input type="hidden" name="query[{{ $k }}]" value="{{ $v }}">@endforeach
        @foreach($dateQ as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <div class="modal-header"><div><h5 class="modal-title" style="font-size:1rem;">Save this view</h5><div class="cs-small cs-muted">Only you see your views.</div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <label class="cs-l" for="sxViewName">Name</label><input id="sxViewName" name="name" class="form-control" maxlength="40" required placeholder="e.g. TMB owing">
            <div class="cs-hint mt-2">Saves: {{ collect($filters)->filter()->map(fn ($v, $k) => match ($k) { 'f' => \App\Services\Sheet\SheetService::QUICK[$v] ?? $v, 'company' => $v === 'none' ? 'Individuals' : ($companies->firstWhere('id', (int) $v)->name ?? 'company'), 'building' => $v === 'all' ? 'All buildings' : ($buildings->firstWhere('id', (int) $v)->name ?? 'building'), 'floor' => 'one floor', 'tag' => $v, 'q' => '“' . $v . '”', 'sort' => 'sorted by ' . strtolower($sortLabels[$v] ?? $v), default => '' })->filter()->implode(' · ') }}. The same name replaces an older view.</div>
        </div>
        <div class="modal-footer"><button type="button" class="cs-btn" data-bs-dismiss="modal">Cancel</button><button class="cs-btn gold">Save view</button></div>
    </form></div>
</div>

<style>
    .cs-tabs { display:flex; gap:2px; border-bottom:1px solid var(--line2); overflow-x:auto; }
    .cs-tabs a { padding:9px 14px; color:var(--ink2); text-decoration:none; font-weight:600; border-bottom:2px solid transparent; margin-bottom:-1px; white-space:nowrap; display:inline-flex; align-items:center; gap:7px; }
    .cs-tabs a:hover { color:var(--ink); } .cs-tabs a.on { color:var(--ink); border-bottom-color:var(--gold); }
    .cs-tabs .n { font-size:.72rem; color:var(--ink3); font-weight:600; } .cs-tabs a.on .n { color:var(--gold7); background:#FBF6E6; border-radius:999px; padding:0 6px; }
    .cs-search { position:relative; width:270px; max-width:100%; } .cs-search i { position:absolute; left:11px; top:50%; transform:translateY(-50%); color:var(--ink3); } .cs-search input { padding-left:32px; height:34px; }
    .sx-sel { height:34px; width:auto; max-width:190px; padding-top:0; padding-bottom:0; }
    a.cs-kpi:hover { background:#FCFCFD; }
    /* views */
    .sx-views { display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin:0 0 14px; }
    .sx-views .lbl { font-size:.74rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase; color:var(--ink3); display:inline-flex; gap:6px; align-items:center; margin-right:2px; }
    .sx-view { display:inline-flex; align-items:center; gap:2px; height:30px; padding:0 4px 0 12px; border:1px solid var(--line2); border-radius:999px; background:#fff; font-weight:600; font-size:.8rem; color:var(--ink2); }
    .sx-view > a { color:inherit; text-decoration:none; padding-right:6px; max-width:180px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .sx-view:hover { border-color:#cfd4da; } .sx-view.on { background:var(--navy); border-color:var(--navy); color:#fff; }
    .sx-view form { margin:0; } .sx-view button { background:none; border:0; color:inherit; opacity:.45; width:22px; height:22px; border-radius:50%; line-height:1; padding:0; } .sx-view button:hover { opacity:1; background:rgba(0,0,0,.08); }
    .sx-view:first-of-type { padding-right:12px; }
    .sx-view.add { border-style:dashed; padding:0 12px; cursor:pointer; gap:6px; } .sx-view.add:hover { border-color:var(--gold); color:var(--gold7); }
    /* map */
    .sx-map.tall { max-height:340px; } /* no totals strip above it: the map gets that room */
    .sx-map { padding:8px 12px 12px; max-height:230px; overflow-y:auto; overscroll-behavior:contain; scrollbar-width:thin; }
    .sx-mapnote { padding:8px 16px; border-top:1px solid var(--line); background:#FAFBFC; border-radius:0 0 14px 14px; }
    .sx-mapnote i { margin-right:6px; }
    .sx-maprow { display:grid; grid-template-columns:130px minmax(0,1fr); gap:12px; align-items:center; padding:5px 6px; }
    .sx-maprow .n { font-weight:600; font-size:.82rem; white-space:nowrap; }
    .sx-maprow .cells { display:flex; flex-wrap:wrap; gap:6px; }
    .sx-cell { border:1px solid transparent; min-width:56px; height:42px; padding:2px 8px; border-radius:9px; display:inline-flex; flex-direction:column; align-items:center; justify-content:center; line-height:1.15; background:#EEF0F4; color:#6B7280; font-style:normal; cursor:pointer; transition:opacity .12s, box-shadow .12s; }
    .sx-cell b { font-size:.82rem; font-weight:700; } .sx-cell small { font-size:.64rem; font-weight:600; min-height:.8em; }
    .sx-cell.in { background:#DDF1E3; color:#166534; } .sx-cell.left { background:#E8EDF3; color:#475569; }
    .sx-cell.bad { background:#FCE3E3; color:#991B1B; } .sx-cell.warn { background:#FDEFD3; color:#92400E; } .sx-cell.soon { background:#E0ECFB; color:#1E40AF; }
    .sx-cell.blk { background:repeating-linear-gradient(135deg,#F7F7F8 0 4px,#E4E7EB 4px 8px); color:#9CA3AF; }
    button.sx-cell:hover { box-shadow:0 0 0 2px rgba(201,162,39,.55); } .sx-cell.dim { opacity:.22; }
    #csNSMap .sx-maprow { grid-template-columns:200px minmax(0,1fr); } #csNSMap .sx-cell { cursor:pointer; } #csNSMap span.sx-cell { cursor:not-allowed; min-width:56px; } #csNSMap span.sx-cell small { font-weight:500; } #csNSMap .sx-cell.sel { outline:2px solid var(--gold); outline-offset:1px; background:#FBF1CC; color:#6B5410; }
    .sx-cell.flash, tr.flash td { animation:sxflash 1.6s ease-out; }
    @keyframes sxflash { 0%,60% { background:#FFF3C4; } 100% { } }
    i.sx-cell { min-width:18px; height:14px; padding:0; border-radius:4px; cursor:default; }
    .sx-lg { display:inline-flex; align-items:center; gap:6px; font-size:.76rem; color:var(--ink2); }
    @media (max-width:767px) { .sx-maprow { grid-template-columns:1fr; gap:4px; } }
    /* quick filters */
    .sx-chips { display:flex; gap:7px; flex-wrap:wrap; margin-bottom:12px; }
    .sx-chip { display:inline-flex; align-items:center; gap:7px; height:32px; padding:0 12px; border:1px solid var(--line2); border-radius:999px; background:#fff; color:var(--ink2); font-weight:600; font-size:.8rem; text-decoration:none; }
    .sx-chip:hover { border-color:#cfd4da; color:var(--ink); } .sx-chip .n { font-size:.72rem; background:#F3F4F6; border-radius:999px; padding:0 7px; line-height:18px; color:var(--ink2); }
    .sx-chip.on { background:var(--navy); border-color:var(--navy); color:#fff; } .sx-chip.on .n { background:rgba(255,255,255,.2); color:#fff; }
    .sx-chip.action:not(.on):not(.zero) .n, .sx-chip.owing:not(.on):not(.zero) .n { background:#FCE3E3; color:#991B1B; } .sx-chip.zero { opacity:.55; }
    /* ledger */
    .cs-tw { overflow-x:auto; }
    .cs-t { width:100%; min-width:1100px; border-collapse:separate; border-spacing:0; font-size:.83rem; }
    .cs-t th { font-size:.68rem; text-transform:uppercase; letter-spacing:.05em; color:var(--ink3); font-weight:700; padding:9px 10px; border-bottom:1px solid var(--line); background:#FAFBFC; white-space:nowrap; position:sticky; top:0; z-index:2; }
    .cs-t td { padding:9px 10px; border-bottom:1px solid #F1F3F5; vertical-align:middle; }
    .sx-with { font-size:.76rem; color:#6B7280; line-height:1.3; }
    .sx-compact .cs-t td { padding:4px 10px; } .sx-compact .sx-stay .cs-small, .sx-compact td .cs-small { display:none; }
    .cs-t .r { text-align:right; font-variant-numeric:tabular-nums; } .cs-t .c { text-align:center; }
    .sx-sync { display:inline-flex; align-items:center; justify-content:center; width:26px; height:26px; border-radius:50%; border:1px solid var(--line2); background:#fff; color:#15803D; font-size:.9rem; padding:0; cursor:pointer; vertical-align:middle; margin-left:4px; }
    .sx-sync:hover { background:#F3FBF5; border-color:#BFE3C9; } .sx-sync.bad { color:#B45309; border-color:#F5D79E; background:#FFFBF1; } .sx-sync.static { cursor:default; }
    .sx-sync.spin i { animation:sxspin .8s linear infinite; } @keyframes sxspin { to { transform:rotate(360deg); } }
    .cs-t td.no a.sx-hist { color:inherit; text-decoration:none; } .cs-t td.no a.sx-hist:hover { color:var(--gold7); text-decoration:underline; }
    .cs-t td.no { font-weight:700; font-size:.92rem; white-space:nowrap; }
    .sx-conn { display:inline-flex; align-items:center; gap:5px; margin-left:6px; padding:0 8px; height:18px; border-radius:999px; background:#F3F4F6; color:#6B7280; font-size:.68rem; font-weight:700; line-height:1; white-space:nowrap; }
    .sx-conn[hidden] { display:none; } .sx-conn i { width:7px; height:7px; border-radius:50%; background:currentColor; display:inline-block; }
    .sx-conn.green { background:#ECFDF3; color:#15803D; } .sx-conn.blue { background:#EFF6FF; color:#1D4ED8; } .sx-conn.amber { background:#FFFBEB; color:#B45309; } .sx-conn.red { background:#FEF2F2; color:#B91C1C; }
    .sx-key { display:inline-flex; align-items:center; gap:4px; margin-top:3px; padding:1px 8px; border:0; border-radius:999px; background:#ECFDF3; color:#15803D; font-size:.68rem; font-weight:600; line-height:1.5; white-space:nowrap; cursor:pointer; font-variant-numeric:tabular-nums; }
    .sx-key.blue { background:#EFF6FF; color:#1D4ED8; } .sx-key.red { background:#FEF2F2; color:#B91C1C; } .sx-key.grey { background:#F3F4F6; color:#6B7280; } .sx-key.none { background:#F3F4F6; color:#6B7280; font-weight:500; cursor:default; }
    .cs-t tr.stay { cursor:pointer; } .cs-t tr.stay:hover td { background:#FCFCFD; }
    .cs-t tr.stay td:first-child { box-shadow:inset 3px 0 0 var(--co, #D1D5DB); }
    .cs-t tr.hot td { background:#FEF6F6; } .cs-t tr.hot:hover td { background:#FDEEEE; } .cs-t tr.warm td { background:#FFFBF0; }
    .cs-t tr.again td.no { color:var(--ink3); font-weight:500; }
    .cs-t tr.vac td { background:#FCFCFD; color:var(--ink3); }
    .cs-t tr.blk td { background:repeating-linear-gradient(135deg,#FAFAFA 0 8px,#F4F5F7 8px 16px); }
    .sx-grp td { background:#F6F7F9; border-bottom:1px solid var(--line); padding:7px 10px; }
    .sx-grp .g { font-weight:700; font-size:.76rem; letter-spacing:.04em; text-transform:uppercase; color:var(--gold7); margin-right:12px; }
    .cs-t td.due { font-weight:700; } .cs-t td.due.due { color:#B91C1C; } .cs-t td.due.paid { color:#15803D; } .cs-t td.due.credit { color:#1D4ED8; }
    .cs-t td.due .cs-small { font-weight:500; }
    .cs-t td.act { white-space:nowrap; } .cs-t td.act form { margin:0; }
    .cs-t tfoot td { background:#FAFBFC; padding:10px; border-top:1px solid var(--line); }
    .cs-co { display:inline-block; padding:2px 9px; border-radius:6px; font-weight:600; font-size:.74rem; white-space:nowrap; max-width:170px; overflow:hidden; text-overflow:ellipsis; vertical-align:middle; }
    .cs-t .cs-pill { height:21px; font-size:.7rem; }
    .cs-t tr.tinted td { background:color-mix(in srgb, var(--rs) 8%, #fff); } .cs-t tr.tinted:hover td { background:color-mix(in srgb, var(--rs) 14%, #fff); }
    .sx-sort { color:inherit; text-decoration:none; display:inline-flex; align-items:center; gap:4px; } .sx-sort i { font-size:.7rem; opacity:.4; } .sx-sort.on { color:var(--ink); } .sx-sort.on i { opacity:1; color:var(--gold7); font-size:.8rem; } .sx-sort:hover { color:var(--ink); } .sx-sort:hover i { opacity:.9; }
    .sx-sortbar { display:flex; align-items:center; gap:8px; flex-wrap:wrap; padding:8px 14px; background:#FBF6E6; border-bottom:1px solid #EFE6C8; font-size:.8rem; color:var(--ink2); } .sx-sortbar .cs-btn { margin-left:auto; }
    .rs-btn { border:0; cursor:pointer; display:inline-flex; align-items:center; justify-content:center; } .rs-btn:hover { filter:brightness(.96); box-shadow:0 0 0 2px color-mix(in srgb, var(--rs) 30%, transparent); }
    /* the status menu: same look as the booking and lead status menus, kept small */
    .sx-st-menu { position:fixed; z-index:1080; width:230px; max-width:calc(100vw - 24px); padding:5px; background:#fff; border:1px solid var(--line); border-radius:12px; box-shadow:0 10px 28px rgba(16,24,40,.14), 0 2px 6px rgba(16,24,40,.06); }
    .sx-st-menu .h { padding:4px 8px 5px; font-size:.64rem; text-transform:uppercase; letter-spacing:.07em; font-weight:700; color:var(--ink3); }
    .sx-st-opt { display:flex; align-items:center; gap:9px; width:100%; padding:6px 8px; border:0; background:transparent; border-radius:8px; text-align:left; cursor:pointer; color:#111827; }
    .sx-st-opt:hover { background:#F5F6F8; } .sx-st-opt.is-now { background:#F5F6F8; cursor:default; } .sx-st-opt.is-off { opacity:.45; cursor:not-allowed; }
    .sx-st-opt .ic { width:26px; height:26px; border-radius:8px; display:flex; align-items:center; justify-content:center; font-size:.85rem; flex:none; }
    .sx-st-opt .tx { display:flex; flex-direction:column; min-width:0; flex:1; } .sx-st-opt .tx b { font-size:.78rem; font-weight:700; line-height:1.2; text-transform:uppercase; letter-spacing:.03em; } .sx-st-opt .tx small { font-size:.68rem; color:var(--ink3); line-height:1.25; }
    .sx-st-opt .ok { color:var(--gold); font-size:.95rem; }
    .sx-st-menu.busy { opacity:.6; pointer-events:none; }
    .rs { display:inline-block; min-width:78px; text-align:center; padding:3px 9px; border-radius:5px; font-size:.7rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase; background:color-mix(in srgb, var(--rs, #64748B) 15%, #fff); color:color-mix(in srgb, var(--rs, #64748B) 72%, #000); }
    .rs-note { font-size:.7rem; color:#B91C1C; margin-top:2px; font-weight:600; }
    .rs-note.amber { color:#92400E; } .rs-note.blue { color:#1D4ED8; }
    .cs-t td.r, .cs-t th.r { border-left:1px solid #F1F3F5; } .cs-t th.r { border-left-color:#EDEFF2; }
    .cs-t .z { color:#CBD2D9; font-weight:400; }
    .sx-gap td { height:14px; padding:0 !important; border:0 !important; background:#F1F2F4; }
    .sx-grp { cursor:pointer; user-select:none; } .sx-grp:focus-visible { outline:2px solid var(--gold); outline-offset:-2px; }
    .sx-grp .sx-chev { display:inline-block; margin-right:6px; font-size:.7rem; transition:transform .15s; color:var(--ink3); }
    tbody.sx-fl.collapsed .sx-chev { transform:rotate(-90deg); }
    tbody.sx-fl.collapsed tr:not(.sx-grp):not(.sx-sub) { display:none; }
    .sx-sub td { background:#FAF7EC; border-top:1px solid #EFE6C8; border-bottom:2px solid #E7DDB8; font-weight:700; font-size:.82rem; }
    .sx-sub td:first-child b { color:var(--gold7); text-transform:uppercase; letter-spacing:.04em; font-size:.76rem; }
    .sx-sub td.r.due { color:#B91C1C; }
    .sx-pager { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; padding:10px 14px; border-top:1px solid var(--line); }
    .sx-pager .pagination { margin:0; --bs-pagination-padding-y:.25rem; --bs-pagination-font-size:.82rem; --bs-pagination-active-bg:var(--navy); --bs-pagination-active-border-color:var(--navy); --bs-pagination-color:var(--ink2); }
    .sx-wrap { position:relative; }
    .sx-loader { position:absolute; inset:0; z-index:20; background:rgba(255,255,255,.55); display:flex; justify-content:center; align-items:flex-start; padding-top:220px; backdrop-filter:blur(1px); }
    .sx-loader[hidden] { display:none; }
    .sx-loader .box { display:inline-flex; align-items:center; gap:10px; background:var(--navy); color:#fff; padding:9px 18px; border-radius:999px; font-weight:600; font-size:.85rem; box-shadow:0 8px 24px rgba(13,27,42,.25); position:sticky; top:140px; height:fit-content; }
    .sx-busy #sxMain { pointer-events:none; }
    .cs-t .rt { display:inline-flex; gap:3px; margin-left:6px; vertical-align:middle; }
    .cs-t .rt .cs-tag { height:17px; font-size:.64rem; padding:0 6px; font-weight:600; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var $ = function (s, r) { return (r || document).querySelector(s); }, $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
    var urlTpl = @json(route('admin.sheet.stays.show', 0)), dateParam = function () { return $('#sxPage').dataset.date; };
    // Is the email or phone already a guest? Ask whether to use them instead of typing a second copy.
    // `f` is the main guest's form, or one added person: their form in the guest panel, or their row on the check-in dialog.
    window.cpGuestCheck = function (f) {
        var main = !f.matches('[data-person-form], .ns-person');
        var fld = function (k) { return main ? (f.elements.namedItem(k) || f.elements.namedItem('guest_' + k)) : f.querySelector('[data-f="' + k + '"], [name="' + k + '"]'); };
        var email = fld('email').value.trim(), phone = fld('phone').value.trim(), box = f.querySelector(main ? '.gf-prompt' : '.gp-prompt');
        fld('guest_id').value = '';
        if (!email && phone.replace(/\D/g, '').length < 7) { box.hidden = true; return; }
        var q = new URLSearchParams({ email: email, phone: phone, except: f.dataset.except || '' });
        fetch((f.dataset.lookup || f.closest('[data-lookup]').dataset.lookup) + '?' + q, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : { matches: [] }; })
            .then(function (d) {
                if (!d.matches.length) { box.hidden = true; return; }
                var esc = function (t) { return String(t == null ? '' : t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
                box.innerHTML = '<div class="alert alert-warning py-2 px-3 mb-0"><div class="fw-semibold mb-1"><i class="bi bi-person-exclamation me-1"></i>A guest with this ' + esc(d.matches[0].by) + ' already exists in the system</div>' +
                    d.matches.map(function (m, i) {
                        return '<div class="d-flex align-items-center justify-content-between gap-2 flex-wrap py-1"><span><b>' + esc(m.display) + '</b> <span class="text-muted small">' + esc(m.source) + (m.email ? ' · ' + esc(m.email) : '') + (m.phone ? ' · ' + esc(m.phone) : '') + '</span></span>' +
                            '<span class="d-flex gap-1"><button type="button" class="cs-btn sm gold" data-use="' + i + '">Yes, use this guest</button>' + (m.by === 'email' && !f.dataset.edit ? '' : '<button type="button" class="cs-btn sm" data-keep>No, keep what I typed</button>') + '</span></div>';
                    }).join('') + (d.matches[0].by === 'email' && !f.dataset.edit ? '<div class="small text-muted mt-1">Emails are unique: use the existing guest, or change the email.</div>' : '') + '</div>';
                box.hidden = false;
                box.onclick = function (e) {
                    var use = e.target.closest('[data-use]'), keep = e.target.closest('[data-keep]');
                    if (keep) { box.hidden = true; return; }
                    if (!use) { return; }
                    var m = d.matches[+use.dataset.use];
                    fld('guest_id').value = m.id;
                    fld('initials').value = m.initials || '';
                    fld('name').value = m.name;
                    if (d.see) { fld('email').value = m.email; fld('phone').value = m.phone; }
                    box.innerHTML = '<div class="alert alert-success py-2 px-3 mb-0"><i class="bi bi-check-circle me-1"></i>Using the existing guest <b>' + esc(m.display) + '</b>: their name and details are copied onto this stay (the guest list itself is not changed).</div>';
                };
            }).catch(function () { box.hidden = true; });
    };
    // Move to another room (guest panel): building → floor → room, built from the form's JSON so nothing has to run when the panel loads.
    window.cpMoveFill = function (f, level) {
        var tree = JSON.parse(f.dataset.moveTree || '[]'), b = f.elements.mv_b, fl = f.elements.mv_f, r = f.elements.to_room_id;
        var esc = function (t) { return String(t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
        var fill = function (sel, items, ph) { sel.innerHTML = '<option value="">' + ph + '</option>' + items.join(''); sel.disabled = !items.length; };
        var bld = tree.filter(function (x) { return String(x.id) === b.value; })[0];
        if (level === 'r') { return window.cpMoveHint(f); }
        if (level === 'b') {
            fill(fl, bld ? bld.floors.map(function (x) { return '<option value="' + x.id + '">' + esc(x.name) + '</option>'; }) : [], 'Choose floor…');
            fill(r, [], 'Choose room…');
        } else {
            var flo = bld && bld.floors.filter(function (x) { return String(x.id) === fl.value; })[0];
            // a room that is taken by somebody else, or blocked, cannot be picked; the same guest's room (a merge) can, and somebody with sheet.move_keep may force
            fill(r, flo ? flo.rooms.map(function (x) { return '<option value="' + x.id + '"' + (x.state === 'taken' || x.state === 'blocked' ? ' disabled' : '') + '>' + esc(x.number) + (x.note ? ' · ' + esc(x.note) : '') + '</option>'; }) : [], 'Choose room…');
        }
        window.cpMoveHint(f);
    };
    // What choosing that room means: free = a plain move, the same guest = the two records are merged, somebody else = whoever has sheet.move_keep can force.
    window.cpMoveHint = function (f) {
        var merge = JSON.parse(f.dataset.moveMerge || '{}'), info = merge[f.elements.to_room_id.value];
        var box = f.querySelector('[data-move-merge]'), btn = f.querySelector('[data-move-btn]');
        var esc = function (t) { return String(t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
        var cur = f.dataset.currency || '$', guest = f.dataset.moveGuest, was = f.dataset.moveRoom;
        var money = function (v) { return cur + Number(v).toFixed(2); };
        btn.disabled = false; btn.dataset.confirm = btn.dataset.plain;
        if (!info) { box.hidden = true; box.innerHTML = ''; return; }
        var html;
        if (info.kind === 'same') {
            html = '<b>' + esc(info.name) + ' is already in room ' + esc(info.room) + '</b> (same name, company and arrival date). The two records become one: the record in room ' + esc(info.room) + ' stays as the guest\'s record and this one (room ' + esc(was) + ') ends, so room ' + esc(was) + ' is empty. Its charges, payments, factures, notes and people are carried over and nothing is counted twice. Nothing is written to the Google Sheet.';
            btn.dataset.confirm = 'Merge ' + guest + ' into the record in room ' + info.room + '? Room ' + was + ' becomes empty.';
            if (info.invoiced) {
                html += '<div style="color:#B91C1C;margin-top:8px;"><b>This record is on an invoice.</b> Delete that invoice first, then merge.</div>';
                btn.disabled = true;
            }
        } else {
            // Force (sheet.move_keep, a super admin always): the two records become one, and the person says which record's details (name, arrival, rate, company) survive.
            var rec = function (r) { return 'arrived ' + esc(r.arrival) + ', ' + money(r.rate) + '/night, company ' + esc(r.company) + ' · paid ' + money(r.paid) + ', due ' + money(r.due); };
            var opt = function (value, checked, off, body) {
                return '<label style="display:flex;gap:8px;align-items:flex-start;margin-top:6px;' + (off ? 'opacity:.55;' : 'cursor:pointer;') + '"><input type="radio" name="keep" value="' + value + '" ' + (checked ? 'checked ' : '') + (off ? 'data-off="1" ' : '') + 'disabled required style="margin-top:3px;"> <span>' + body + '</span></label>';
            };
            html = '<b>Room ' + esc(info.room) + ' is held by ' + esc(info.name) + ', who is not treated as the same guest as ' + esc(guest) + '</b>: ' + esc(info.why) + '. A merge needs the name, company and arrival date to match.' +
                '<div style="margin-top:6px;">Force merges the two records into <b>one</b>: the one you keep gives the name, arrival date, rate and company; the other is deleted. Charges, payments, factures, notes and people of the deleted one are added to the one you keep. It cannot be undone. Nothing is written to the Google Sheet.</div>' +
                '<label style="display:flex;gap:8px;align-items:flex-start;margin-top:8px;cursor:pointer;"><input type="checkbox" name="force" value="1" required style="margin-top:3px;"> <span><b>Force:</b> merge the two records and delete one of them</span></label>' +
                '<div data-force-keep hidden style="margin-top:8px;padding-top:8px;border-top:1px dashed #FCA5A5;"><b>Which record\'s details do you want to keep?</b>' +
                opt('target', true, info.invoiced, '<b>Keep room ' + esc(info.room) + '\'s record</b> (' + esc(info.name) + '; ' + rec(info.target) + '). The record of ' + esc(guest) + ' in room ' + esc(was) + ' is deleted' + (info.invoiced ? ' <b style="color:#B91C1C;">(it is on an invoice)</b>' : '') + '.') +
                opt('mover', false, info.targetInvoiced, '<b>Keep room ' + esc(was) + '\'s record</b> (' + esc(guest) + '; ' + rec(info.mover) + ') and put it in room ' + esc(info.room) + '. The record in room ' + esc(info.room) + ' (' + esc(info.name) + ') is deleted' + (info.targetInvoiced ? ' <b style="color:#B91C1C;">(it is on an invoice)</b>' : '') + '; room ' + esc(was) + ' becomes empty.') +
                '</div>';
        }
        if (info.choose) {
            var line = function (label, v) { return '<tr><td>' + label + '</td>' + ['resto', 'laundry', 'other', 'paid'].map(function (k) { return '<td style="text-align:right;">' + (v[k] ? money(v[k]) : '–') + '</td>'; }).join('') + '</tr>'; };
            html += '<div style="margin-top:10px;"><b>The two records show different amounts</b>' +
                '<table style="width:100%;margin:6px 0;font-size:12.5px;"><thead><tr><th></th><th style="text-align:right;">Resto</th><th style="text-align:right;">Laundry</th><th style="text-align:right;">Other</th><th style="text-align:right;">Paid</th></tr></thead><tbody>' + line('This record (room ' + esc(was) + ')', info.old) + line('Room ' + esc(info.room), info.new) + '</tbody></table>' +
                '<label style="display:flex;gap:8px;align-items:flex-start;cursor:pointer;"><input type="radio" name="amounts" value="carried" required style="margin-top:3px;"> <span><b>Same money, carried over.</b> Use the amounts of room ' + esc(info.room) + ' (its sheet row goes on); anything it leaves empty is kept.</span></label>' +
                '<label style="display:flex;gap:8px;align-items:flex-start;cursor:pointer;"><input type="radio" name="amounts" value="added" required style="margin-top:3px;"> <span><b>Extra.</b> Add them to the amounts of room ' + esc(info.room) + '.</span></label></div>';
        }
        box.innerHTML = '<div class="cs-small" style="background:' + (info.kind === 'same' ? '#ECFDF5;border:1px solid #A7F3D0;color:#065F46' : '#FEF2F2;border:1px solid #FCA5A5;color:#7F1D1D') + ';border-radius:9px;padding:10px 12px;">' + html + '</div>';
        box.hidden = false;
        if (info.kind !== 'same') {
            // The choice shows once Force is ticked (until then nothing is posted for it); the confirm text says exactly what will be deleted.
            var force = box.querySelector('input[name=force]'), keep = box.querySelector('[data-force-keep]'), radios = box.querySelectorAll('input[name=keep]');
            var update = function () {
                var on = force.checked, chosen = null;
                keep.hidden = !on;
                radios.forEach(function (r) { r.disabled = !on || !!r.dataset.off; });
                if (on) {
                    radios.forEach(function (r) { r.checked && r.disabled && (r.checked = false); });   // the default can be the one on an invoice
                    chosen = box.querySelector('input[name=keep]:checked');
                    if (!chosen) { var free = [].filter.call(radios, function (r) { return !r.disabled; })[0]; free && (free.checked = true, chosen = free); }
                }
                var mover = chosen && chosen.value === 'mover';
                btn.disabled = on && !chosen;
                btn.dataset.confirm = !on || !chosen ? btn.dataset.plain
                    : mover ? 'FORCE: keep the record of ' + guest + ' (put it in room ' + info.room + ') and DELETE the record of ' + info.name + ' that is in room ' + info.room + '? Room ' + was + ' becomes empty. This cannot be undone.'
                            : 'FORCE: DELETE the record of ' + guest + ' (room ' + was + ') and keep the record of ' + info.name + ' in room ' + info.room + '? This cannot be undone.';
            };
            force.addEventListener('change', update);
            radios.forEach(function (r) { r.addEventListener('change', update); });
            update();
        }
    };
    var panelEl = $('#csPanel'), body = $('#csPanelBody'), panel = new bootstrap.Offcanvas(panelEl), curStay = null;
    // What the panel was last built from (the html the server sent) and how many times its content was replaced: the live merge (_live-drawer-js)
    // compares the panel's next html with the html the panel came from, so it only touches what a colleague changed.
    var builtFrom = null, renderSeq = 0;
    function built(h) { builtFrom = h; renderSeq++; }
    var LOADING = '<div class="cs-empty"><div class="ic"><i class="bi bi-hourglass-split"></i></div>Loading…</div>';
    function stayUrl(id) { return urlTpl.replace(/\/0$/, '/' + id) + '?date=' + dateParam() + '&back=' + encodeURIComponent(location.pathname + location.search); }
    function stayGet(id) { return fetch(stayUrl(id), { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' }); }
    function openStay(id, focus) {
        curStay = String(id);
        built(null);
        body.innerHTML = LOADING;
        panel.show();
        stayGet(id).then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); }).then(function (h) {
            if (curStay !== String(id)) return;
            body.innerHTML = h; built(h);
            var f = focus && $('[data-focus="' + focus + '"]', body);
            if (f) { if (window.csxTab) window.csxTab(f); f.scrollIntoView({ block: 'center' }); var i = $('input:not([type=hidden]),select', f); if (i) i.focus(); }
        }).catch(function () { body.innerHTML = '<div class="cs-empty"><div class="ic"><i class="bi bi-wifi-off"></i></div><h3>Could not load this guest</h3><button class="cs-btn" onclick="location.reload()">Reload the page</button></div>'; });
    }
    // Something was saved from the panel, or from a dialog opened over it: fetch the same guest again and swap it in. The panel stays
    // open, and so does where you were (the scroll, the tab, the sections you had opened).
    function refreshStay() {
        if (curStay == null || !panelEl.classList.contains('show')) return Promise.resolve();
        var id = curStay, keep = { top: body.scrollTop, open: $$('details', body).map(function (d) { return d.open; }), tab: window.csxTabNow ? window.csxTabNow() : null };
        return stayGet(id).then(function (r) {
            if (r.status === 404) { panel.hide(); return null; }   // the stay is gone (removed): nothing left to show
            if (!r.ok) throw new Error(r.status);
            return r.text();
        }).then(function (h) {
            if (h == null || curStay !== id) return;
            body.innerHTML = h; built(h);
            $$('details', body).forEach(function (d, i) { if (keep.open[i] != null) d.open = keep.open[i]; });
            if (keep.tab && window.csxTab) window.csxTab(keep.tab);
            body.scrollTop = keep.top;
        }).catch(function () { if (window.appToast) appToast('It was saved, but the panel could not be refreshed. Close it and open it again.', 'error'); });
    }
    panelEl.addEventListener('hidden.bs.offcanvas', function () { curStay = null; });
    window.csxPanel = { id: function () { return curStay; }, open: openStay, refresh: refreshStay, close: function () { panel.hide(); },
        // for _live-drawer-js (refreshLive): the panel's pieces and what it was built from
        live: { el: panelEl, body: body, get: stayGet, html: function () { return builtFrom; }, built: built, seq: function () { return renderSeq; } } };
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-open-stay]'); if (b) { e.preventDefault(); openStay(b.dataset.openStay); return; }
        var cell = e.target.closest('[data-cell-room]');
        if (cell) {
            var go = function () { var row = document.getElementById('room-' + cell.dataset.cellRoom); if (row) { var tb = row.closest('tbody.sx-fl.collapsed'); if (tb) toggleFloor(tb); row.scrollIntoView({ behavior: 'smooth', block: 'center' }); row.classList.add('flash'); setTimeout(function () { row.classList.remove('flash'); }, 1700); } };
            if (cell.classList.contains('dim')) { if (cell.dataset.cellStay) openStay(cell.dataset.cellStay); return; }
            if (document.getElementById('room-' + cell.dataset.cellRoom)) go();
            else if (cell.dataset.cellStay) openStay(cell.dataset.cellStay);
            return;
        }
        var tr = e.target.closest('tr.stay'); if (tr && !e.target.closest('button, a, form, input, select')) openStay(tr.dataset.stay);
    });
    var u = new URLSearchParams(location.search);
    if (u.get('open')) { openStay(u.get('open'), u.get('focus')); }

    // ---- door-card chips: with Door cards live, ONE call for the guests on the page fills a small chip under each room number
    // (when the key card was made); the sheet itself does not wait for it, and it is asked again after the sheet swaps in place.
    var keysUrl = @json($showKeys ? route('admin.sheet.door-cards.stay-cards') : '');
    function fillKeys() {
        if (!keysUrl) return;
        var ids = Array.from($$('[data-key-stay]:not([data-key-done])')).map(function (el) { return el.dataset.keyStay; });
        for (var i = 0; i < ids.length; i += 100) {
            (function (chunk) {
                fetch(keysUrl + '?stays=' + chunk.join(','), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                    .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
                    .then(function (d) {
                        chunk.forEach(function (id) {
                            var el = $('[data-key-stay="' + id + '"]'); if (!el) return;
                            el.dataset.keyDone = '1'; var k = d[id]; if (!k) return;
                            el.innerHTML = k.n === 0
                                ? '<span class="sx-key none" title="' + esc(k.title) + '"><i class="bi bi-key"></i>no card</span>'
                                : '<button type="button" class="sx-key ' + esc(k.tone) + '" data-open-stay="' + id + '" title="' + esc(k.title) + '"><i class="bi bi-key"></i>' + esc(k.short || 'card') + (k.n > 1 ? ' +' + (k.n - 1) : '') + '</button>';
                        });
                    })
                    .catch(function () { /* the chips are a convenience: the sheet works without them */ });
            })(ids.slice(i, i + 100));
        }
    }

    // ---- the connection pill next to Door cards (Live / Offline ...): the sheet may stay open all day, so it asks again every minute while the page is in view
    var connUrl = @json($canDoorCards ? route('admin.sheet.door-cards.status') : '');
    function pollConn() {
        var el = $('[data-door-conn]');
        if (!connUrl || !el || document.visibilityState !== 'visible') return;
        fetch(connUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (d) {
                var c = d.connection, now = $('[data-door-conn]'); if (!now) return;
                now.hidden = !c; if (!c) return;
                now.className = 'sx-conn ' + c.tone; now.title = c.title; $('b', now).textContent = c.label;
            })
            .catch(function () { /* the pill is a convenience: keep what is shown */ });
    }
    if (connUrl) { setInterval(pollConn, 60000); document.addEventListener('visibilitychange', pollConn); }

    // ---- loading without leaving the page: filters, views, chips, dates and pages swap the sheet in place, with a loader
    var main = $('#sxMain'), loader = $('#sxLoader'), pageEl = $('#sxPage'), inflight = null, shown = null;
    function busy(on) {
        clearTimeout(shown);
        if (on) { shown = setTimeout(function () { loader.hidden = false; pageEl.classList.add('sx-busy'); }, 120); }
        else { loader.hidden = true; pageEl.classList.remove('sx-busy'); }
    }
    function load(url, opt) {
        opt = opt || {};
        if (inflight) inflight.abort();
        var ctl = inflight = new AbortController();
        busy(true);
        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' }, signal: ctl.signal, credentials: 'same-origin' }).then(function (r) {
            if (r.redirected && !/\/admin\/sheet/.test(r.url)) { location.href = r.url; throw 'nav'; }
            if (!r.ok) throw new Error(r.status);
            return r.text().then(function (h) { return { h: h, url: r.url }; });
        }).then(function (res) {
            var doc = new DOMParser().parseFromString(res.h, 'text/html'), nm = doc.querySelector('#sxMain');
            if (!nm) { location.href = url; return; }
            // keep the filter box the person is typing in; only refresh what hangs off it
            var oldF = $('#sxFilter'), newF = nm.querySelector('#sxFilter');
            if (oldF && newF && oldF.contains(document.activeElement)) {
                var oh = $('#sxFilterHidden', oldF), nh = $('#sxFilterHidden', newF), oc = $('#sxClear', oldF), nc = $('#sxClear', newF);
                if (oh && nh) oh.innerHTML = nh.innerHTML; if (oc && nc) oc.innerHTML = nc.innerHTML;
                newF.replaceWith(oldF);
            }
            main.replaceChildren.apply(main, Array.prototype.slice.call(nm.childNodes));
            ['#sxTitle', '#sxDateNav', '#sxNewStayBtn'].forEach(function (id) { var n = doc.querySelector(id), o = $(id); if (n && o) o.innerHTML = n.innerHTML; });
            if (window.sxLive && sxLive.on) sxLive.paint();
            var np = doc.querySelector('#sxPage'); if (np) { pageEl.dataset.date = np.dataset.date; pageEl.dataset.syncToken = np.dataset.syncToken || ''; pageEl.dataset.clockToken = np.dataset.clockToken || ''; }
            var nsv = doc.querySelector('#sxSaveView .modal-dialog'), osv = $('#sxSaveView .modal-dialog'); if (nsv && osv) osv.innerHTML = nsv.innerHTML;
            document.title = doc.title || document.title;
            closeMenu();
            fillKeys();
            if (window.sxApplyFloors) window.sxApplyFloors();
            if (!opt.noPush && res.url !== location.href) history.pushState({ sx: 1 }, '', res.url);
            $$('input[name=_back]').forEach(function (i) { if (!main.contains(i)) i.value = location.pathname + location.search; });
            if (opt.scroll) { var lg = $('#sxLedger'); if (lg) lg.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
            busy(false);
            if (opt.after) opt.after();
        }).catch(function (err) {
            if (err === 'nav') return;
            if (err && err.name === 'AbortError') return;
            busy(false); location.href = url;
        }).then(function () {
            if (inflight === ctl) inflight = null;   // done: it was never reset, so userBusy() stayed true after the first load and the quiet refresh (clock, Google Sheet) never ran again
        });
    }
    window.addEventListener('popstate', function () { load(location.href, { noPush: true }); });
    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var a = e.target.closest('a[href]');
        if (!a || !a.closest('#sxMain, #sxDateNav') || a.target === '_blank' || a.hasAttribute('download')) return;
        if (a.closest('.cs-card') && !a.closest('#sxLedger .pagination, .sx-sort, .sx-sortbar') && !a.closest('.cs-kpis')) return; // links inside cards (guest names…) behave normally
        if (a.origin !== location.origin || a.pathname !== location.pathname) return;
        e.preventDefault(); load(a.href, { scroll: !!a.closest('.pagination') });
    });
    document.addEventListener('submit', function (e) {
        var sf = e.target.closest('.sx-sync-form'); if (sf) { var sb = sf.querySelector('.sx-sync'); sb.classList.add('spin'); setTimeout(function () { sb.disabled = true; }, 0); return; }
        var f = e.target.closest('#sxFilter, #sxDateNav'); if (!f) return;
        e.preventDefault();
        var q = new URLSearchParams(new FormData(f)); Array.from(q.keys()).forEach(function (k) { if (q.get(k) === '') q.delete(k); });
        load(f.action + (q.toString() ? '?' + q.toString() : ''));
    });
    var csrf = $('meta[name=csrf-token]').content, statusUrl = @json(route('admin.sheet.stays.status', 0)), payStatusUrl = @json(route('admin.sheet.stays.payment-status', 0));
    fillKeys();

    // ---- status menu: the same card as the booking and lead status menus, opened from a status pill
    var menuEl = null, menuBtn = null;
    function closeMenu() {
        if (menuEl && menuEl.parentNode) menuEl.parentNode.removeChild(menuEl);
        menuEl = null;
        if (menuBtn) { menuBtn.setAttribute('aria-expanded', 'false'); menuBtn = null; }
    }
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : t; return d.innerHTML; }
    function openMenu(btn) {
        var m = JSON.parse(btn.dataset.stMenu);
        closeMenu(); menuBtn = btn; btn.setAttribute('aria-expanded', 'true');
        var icons = { pay: 'bi-cash-coin', newstay: 'bi-person-plus', refund: 'bi-arrow-return-left' };
        var h = '<div class="h">' + esc(m.title) + '</div>';
        m.items.forEach(function (it, i) {
            var cls = it.state === 'current' ? 'is-now' : (it.state === 'off' ? 'is-off' : '');
            var dot = !icons[it.act];
            h += '<button type="button" class="sx-st-opt ' + cls + '" data-i="' + i + '" title="' + esc(it.state === 'off' && it.why ? it.why : it.hint) + '"' + (it.state === 'off' ? ' aria-disabled="true"' : '') + '>' +
                '<span class="ic" style="background:color-mix(in srgb,' + it.color + ' 16%,#fff);color:color-mix(in srgb,' + it.color + ' 80%,#000)"><i class="bi ' + (dot ? 'bi-circle-fill' : icons[it.act]) + '"' + (dot ? ' style="font-size:.6rem"' : '') + '></i></span>' +
                '<span class="tx"><b>' + esc(it.name) + '</b>' + (it.state === 'off' && it.why ? '<small>' + esc(it.why) + '</small>' : '') + '</span>' + (it.state === 'current' ? '<i class="bi bi-check-lg ok"></i>' : '') + '</button>';
        });
        menuEl = document.createElement('div'); menuEl.className = 'sx-st-menu'; menuEl.setAttribute('role', 'menu'); menuEl.innerHTML = h; document.body.appendChild(menuEl);
        var r = btn.getBoundingClientRect(), w = menuEl.offsetWidth, hh = menuEl.offsetHeight;
        var left = Math.min(Math.max(12, r.left), window.innerWidth - w - 12), top = r.bottom + 8;
        if (top + hh > window.innerHeight - 12) top = Math.max(12, r.top - hh - 8);
        menuEl.style.left = left + 'px'; menuEl.style.top = top + 'px';
        menuEl.addEventListener('click', function (e) { var o = e.target.closest('.sx-st-opt'); if (o) choose(m, m.items[+o.dataset.i], btn); });
    }
    function choose(m, it, btn) {
        if (it.state !== 'ok') return;
        var row = btn.closest('tr');
        if (it.act === 'pay') {
            closeMenu(); var pb = row && $('[data-pay]', row);
            if (pb) { pb.dataset.payStatus = it.id; pb.click(); delete pb.dataset.payStatus; }   // the dialogue records which status it was opened under
            return;
        }
        if (it.act === 'refund') { closeMenu(); var rb = row && $('[data-refund]', row); if (rb) rb.click(); return; }
        if (it.act === 'newstay') { closeMenu(); var nb = row && $('[data-new-stay]', row); if (nb) nb.click(); return; }
        var run = function () {
            if (menuEl) menuEl.classList.add('busy'); busy(true);   // the confirm dialog may already have closed the menu
            fetch((m.kind === 'pay' ? payStatusUrl : statusUrl).replace('/0/', '/' + m.stay + '/'), { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ status_id: it.id }) })
                .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
                .then(function (res) {
                    closeMenu(); busy(false);
                    if (!res.ok) { var msg = (res.j.errors && Object.values(res.j.errors)[0][0]) || res.j.message || 'Could not change the status.'; if (window.appAlert) appAlert(msg, 'error'); return; }
                    if (window.appToast) appToast(res.j.message, 'success');
                    load(location.href, { noPush: true });
                }).catch(function () { closeMenu(); busy(false); if (window.appAlert) appAlert('Could not change the status. Check the connection and try again.', 'error'); });
        };
        if (it.confirm && window.appConfirm) { appConfirm(it.confirm).then(function (yes) { if (yes) run(); }); } else { run(); }
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-st-menu]');
        if (b) { e.preventDefault(); e.stopPropagation(); if (menuBtn === b) closeMenu(); else openMenu(b); return; }
        if (menuEl && !e.target.closest('.sx-st-menu')) closeMenu();
    }, true);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeMenu(); });
    window.addEventListener('resize', closeMenu); window.addEventListener('scroll', closeMenu, true);
    var timer;
    document.addEventListener('change', function (e) {
        if (e.target.matches('#sxFilter select')) $('#sxFilter').requestSubmit();
        else if (e.target.matches('#sxDateNav input[type=date]')) $('#sxDateNav').requestSubmit();
    });
    document.addEventListener('input', function (e) {
        if (!e.target.matches('#sxSearch')) return;
        clearTimeout(timer); timer = setTimeout(function () { var f = $('#sxFilter'); if (f) f.requestSubmit(); }, 450);
    });
    var sb0 = $('#sxSearch'); if (sb0 && sb0.value) { sb0.focus(); sb0.setSelectionRange(sb0.value.length, sb0.value.length); }
    var sv = $('#sxSaveView'); if (sv) sv.addEventListener('shown.bs.modal', function () { $('#sxViewName').focus(); });

    // screen preferences, saved as they change
    var page = $('#sxPage');
    function pref(data) {
        return fetch(@json(route('admin.sheet.preferences.update')), { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(data) });
    }
    // floors fold up; the state is kept on this device, per floor
    var FK = 'sxCollapsedFloors';
    function folded() { try { return JSON.parse(localStorage.getItem(FK) || '[]'); } catch (e) { return []; } }
    function saveFolded(a) { try { localStorage.setItem(FK, JSON.stringify(a)); } catch (e) {} }
    function setFloor(tb, shut) {
        tb.classList.toggle('collapsed', shut);
        var g = $('.sx-grp', tb); if (g) g.setAttribute('aria-expanded', shut ? 'false' : 'true');
    }
    function applyFloors() { var f = folded(); $$('tbody.sx-fl[data-floor]').forEach(function (tb) { setFloor(tb, f.indexOf(tb.dataset.floor) > -1); }); }
    function toggleFloor(tb) {
        var shut = !tb.classList.contains('collapsed'), f = folded().filter(function (x) { return x !== tb.dataset.floor; });
        if (shut) f.push(tb.dataset.floor); saveFolded(f); setFloor(tb, shut);
    }
    document.addEventListener('click', function (e) {
        var g = e.target.closest('[data-floor-toggle]'); if (g) { toggleFloor(g.closest('tbody.sx-fl')); return; }
        var a = e.target.closest('[data-floors]'); if (a) {
            var shut = a.dataset.floors === 'close';
            saveFolded(shut ? $$('tbody.sx-fl[data-floor]').map(function (tb) { return tb.dataset.floor; }) : []); applyFloors();
        }
    });
    document.addEventListener('keydown', function (e) {
        if ((e.key === 'Enter' || e.key === ' ') && e.target.matches && e.target.matches('[data-floor-toggle]')) { e.preventDefault(); toggleFloor(e.target.closest('tbody.sx-fl')); }
    });
    applyFloors(); window.sxApplyFloors = applyFloors;

    // ---- quiet refresh: when the Google Sheet sync changed something, fetch the sheet in the background and patch only what differs
    // (rows, floor totals, KPI figures, map cells). No loader, no reload; the open guest panel, dialogs, menus and typing are never disturbed.
    (function () {
        var pulseUrl = @json(route('admin.sheet.pulse')), working = false, timer = null, dead = false;
        // live updates between staff (_live-js.blade.php): null when switched off, then the page behaves as it did before
        var LV = window.sxLive && window.sxLive.on ? window.sxLive : null, liveDirty = false, liveChanges = [], liveTimer = null, liveBusy = false;
        var AJAX = { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html', 'X-Live-Refresh': '1' };   // the last one: only the sheet itself, not the dialogs around it
        // the Door cards chip (filled by fillKeys, never by the server) is not a difference between two renders of a row
        function norm(h) { return h.replace(/ flash(?=[" ])/g, '').replace(/ aria-expanded="(true|false)"/g, '').replace(/(<div data-key-stay=)("\d+")(?: data-key-done="1")?>[\s\S]*?<\/div>/g, '$1$2></div>'); }   // (written so the page does not contain the chip's own opening tag when Door cards are off)
        function same(a, b) { return norm(a.outerHTML) === norm(b.outerHTML); }
        function imp(n) { return document.importNode(n, true); }
        function arr(l) { return Array.prototype.slice.call(l); }
        function sig(e) { return e.tagName + '#' + e.id + (e.id ? '' : '.' + e.className); }
        // not now: a status menu is open, or the sheet itself is loading. With live updates an open guest panel or dialog no longer holds the rows back
        // (they are outside the table, and updating the sheet behind them is the point); without them the page waits as before.
        function userBusy() {
            return (!LV && (document.body.classList.contains('modal-open') || $('.offcanvas.show'))) || menuEl || inflight || $('.sx-sync.spin') || $('.sx-busy');
        }
        function titleSig(el) { var c = el.cloneNode(true), p = c.querySelector('#sxLive'); if (p) p.remove(); return c.innerHTML; }
        function glow(el) {
            el.classList.add('flash');
            setTimeout(function () { el.classList.remove('flash'); }, 1800);
        }
        function patchRows(ob, nb, stats) {
            var oc = arr(ob.children), nc = arr(nb.children), changed = [];
            if (oc.length === nc.length) {
                nc.forEach(function (n, i) { if (!same(oc[i], n)) { var c = imp(n); oc[i].replaceWith(c); changed.push(c); } });
            } else {   // a room gained or lost its row: keep every row that is identical, build only the new ones
                var pool = {};
                oc.forEach(function (r) { var k = norm(r.outerHTML); (pool[k] = pool[k] || []).push(r); });
                var built = nc.map(function (n) {
                    var k = norm(n.outerHTML), hit = pool[k] && pool[k].shift();
                    if (hit) return hit;
                    var c = imp(n); changed.push(c); return c;
                });
                ob.replaceChildren.apply(ob, built);
            }
            changed.forEach(function (r) { if (r.matches('tr.stay, tr.vac')) { stats.rows++; glow(r); } });
        }
        function patchLedger(o, n, stats) {
            var ok = true;
            ['.sx-sortbar', '.sx-pager'].forEach(function (sel) {
                var a = $(sel, o), b = $(sel, n);
                if (!a && !b) return;
                if (!a || !b) { ok = false; return; }
                if (!same(a, b)) a.replaceWith(imp(b));
            });
            var ot = $('#sxTable', o), nt = $('#sxTable', n);
            if (!ok || !ot || !nt) { o.replaceWith(imp(n)); stats.full = true; return; }
            ['thead', 'tfoot'].forEach(function (t) {
                var a = $(t, ot), b = $(t, nt);
                if (a && b) { if (!same(a, b)) a.replaceWith(imp(b)); } else if (a || b) { ok = false; }
            });
            var ob = $$('tbody', ot), nb = $$('tbody', nt);
            var tsig = function (tb) { return (tb.className || '').replace(/\bcollapsed\b/, '').trim() + '|' + (tb.dataset.floor || ''); };
            if (!ok || ob.length !== nb.length || ob.some(function (tb, i) { return tsig(tb) !== tsig(nb[i]); })) {
                ot.replaceChildren.apply(ot, arr(nt.childNodes).map(imp)); stats.full = true; return;
            }
            ob.forEach(function (tb, i) { if (!tb.classList.contains('sx-gapb') && norm(tb.innerHTML) !== norm(nb[i].innerHTML)) patchRows(tb, nb[i], stats); });
        }
        function patchMap(o, n) {
            var skel = function (el) { var c = el.cloneNode(true); $$('[data-cell-room]', c).forEach(function (b) { b.textContent = ''; b.removeAttribute('title'); b.className = ''; }); return c.outerHTML; };
            if (skel(o) !== skel(n)) { o.replaceWith(imp(n)); return; }
            var nc = $$('[data-cell-room]', n);
            $$('[data-cell-room]', o).forEach(function (b, i) { if (!same(b, nc[i])) { var c = imp(nc[i]); b.replaceWith(c); glow(c); } });
        }
        function patchMain(nm, stats) {
            var oc = arr(main.children), nc = arr(nm.children);
            if (oc.length !== nc.length || oc.some(function (e, i) { return sig(e) !== sig(nc[i]); })) { main.replaceChildren.apply(main, nc.map(imp)); stats.full = true; return; }
            oc.forEach(function (o, i) {
                var n = nc[i];
                if (o.id === 'sxLoader' || same(o, n)) return;
                var f = $('#sxFilter', o);
                if (f) { if (!f.contains(document.activeElement)) o.replaceWith(imp(n)); return; }  // never under the person typing or choosing a filter
                if (o.id === 'sxLedger') patchLedger(o, n, stats);
                else if (o.id === 'sxMapCard') patchMap(o, n);
                else if (o.tagName === 'DETAILS') {   // keep it open or closed as the person left it
                    var ob = $('tbody', o), nb = $('tbody', n), os = $('summary', o), ns = $('summary', n);
                    if (ob && nb) ob.innerHTML = nb.innerHTML;
                    if (os && ns && os.innerHTML !== ns.innerHTML) os.innerHTML = ns.innerHTML;
                } else o.replaceWith(imp(n));
            });
        }
        // force: our own save from the guest panel; the rows behind it are brought up to date now, with the panel still open and no toast
        function refresh(force, byClock, changes) {
            if (force !== true && userBusy()) return Promise.resolve(false);   // not now (a status menu is open): do not download the whole sheet only to throw it away
            return fetch(location.href, { headers: AJAX, credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
                if (r.status === 401 || r.status === 403 || r.status === 419 || (r.redirected && !/\/admin\/sheet/.test(r.url))) throw 'auth';
                if (!r.ok) throw 0;
                return r.text();
            }).then(function (h) {
                var doc = new DOMParser().parseFromString(h, 'text/html'), nm = doc.querySelector('#sxMain');
                if (!nm || (force !== true && userBusy())) return false;     // not now: the token stays as it was, so the next tick tries again
                var stats = { rows: 0, full: false };
                patchMain(nm, stats);
                var nt = doc.querySelector('#sxTitle'), ot = $('#sxTitle');
                if (nt && ot && titleSig(ot) !== titleSig(nt)) { ot.innerHTML = nt.innerHTML; if (LV) LV.paint(); }
                var np = doc.querySelector('#sxPage'); if (np) { pageEl.dataset.syncToken = np.dataset.syncToken || ''; pageEl.dataset.clockToken = np.dataset.clockToken || ''; }
                if (window.sxApplyFloors) window.sxApplyFloors();
                fillKeys();   // rows that were replaced have an empty Door cards chip again
                if (force !== true && byClock === 'live') { if (LV) LV.announce(changes); }   // "Room 216 updated by Rita"
                else if (force !== true && (stats.rows || stats.full) && window.appToast) {
                    var what = byClock ? 'Past check-out time: ' : 'Updated from the Google Sheet: ';   // the clock moved the rows (guests due out today now show CONTINUE), not a sync
                    appToast(stats.rows ? what + stats.rows + (stats.rows === 1 ? ' room' : ' rooms') : (byClock ? 'Updated' : 'Updated from the Google Sheet'), 'success');
                }
                return true;
            });
        }
        // what the poll said changed: refetch the sheet after a short random wait (so 30 open sheets do not all ask in the same instant) and patch it;
        // if the sheet is busy right now (a status menu is open) the next poll tries again
        function liveRefresh(changes) {
            liveDirty = true; liveChanges = liveChanges.concat(changes || []);
            if (liveTimer || liveBusy) return;
            liveTimer = setTimeout(liveRun, Math.random() * (LV.jitter || 0));
        }
        function liveRun() {
            liveTimer = null;
            if (liveBusy || !liveDirty) return;
            liveBusy = true;
            var batch = liveChanges; liveChanges = []; liveDirty = false;
            var again = function () { liveDirty = true; liveChanges = batch.concat(liveChanges); };
            refresh(false, 'live', batch).then(function (ok) { if (!ok) again(); }, function (e) { again(); LV.onError(e === 'auth' ? 'auth' : 'network'); }).then(function () { liveBusy = false; });
        }
        function schedule() { if (dead) return; clearTimeout(timer); timer = setTimeout(tick, LV ? LV.nextDelay() : 5000); }
        function tick() {
            if (working) return;
            if (document.hidden || (!LV && userBusy())) { schedule(); return; }
            if (LV && liveDirty && !liveTimer && !liveBusy) liveRefresh([]);   // an earlier refresh had to wait
            working = true;
            fetch(pulseUrl + (LV ? LV.query() : ''), { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin', cache: 'no-store' }).then(function (r) {
                if (r.status === 401 || r.status === 403 || r.status === 419 || r.redirected) throw 'auth';   // signed out (the login page answered instead)
                if (!r.ok) throw 0;
                return r.json();
            }).then(function (j) {
                var ic = $('.sx-sync');
                if (ic && j.tip) { ic.title = j.tip; if (ic.tagName === 'SPAN') ic.setAttribute('aria-label', j.tip); ic.classList.toggle('bad', !!j.bad); }
                // signed in again (the page was left open): the new form token for every save, or a reload if it is somebody else now
                if (j.csrf && j.csrf !== $('meta[name=csrf-token]').content) { csrf = j.csrf; $('meta[name=csrf-token]').content = j.csrf; $$('input[name=_token]').forEach(function (i) { i.value = j.csrf; }); }
                if (j.me && pageEl.dataset.liveMe && String(j.me) !== pageEl.dataset.liveMe) { location.reload(); return; }
                var liveWill = false;   // a live refresh is on its way: it fetches the same page and reads the sync and clock tokens from it, so they need no fetch of their own
                if (LV) {
                    var live = LV.onPulse(j);
                    liveWill = live.refresh;
                    if (live.refresh && window.csxPanel && csxPanel.refreshLive) csxPanel.refreshLive(live.changes);   // the open guest panel, if it is one of these rooms (every room after a reset)
                    if (live.refresh) liveRefresh(live.changes);
                }
                // the hotel clock passed the check-out time + grace: guests due out today who are still here now show CONTINUE (works with no Google Sheet connected)
                if (j.clock && pageEl.dataset.clockToken && j.clock !== pageEl.dataset.clockToken && !liveWill) return refresh(false, true);
                if (!j.on) return;
                if (!pageEl.dataset.syncToken) { pageEl.dataset.syncToken = j.token; return; }
                if (j.token !== pageEl.dataset.syncToken && !liveWill) return refresh();
            }).catch(function (e) {
                if (LV) LV.onError(e === 'auth' ? 'auth' : 'network');   // back off, say Reconnecting / Signed out, keep trying
                else dead = true;                                       // as before live updates: stop asking
            }).then(function () { working = false; schedule(); });
        }
        schedule();
        document.addEventListener('visibilitychange', function () { if (!document.hidden) tick(); });
        window.sxQuietRefresh = refresh;   // for tests
    })();

    var pm = $('#sxPrefMap'), pc = $('#sxPrefCompact'), ps = $('#sxPrefSplit'), pe = $('#sxPrefEmpty'), pg = $('#sxPrefMerge');
    if (pe) pe.addEventListener('change', function () { busy(true); pref({ empty: pe.checked }).then(function () { load(location.href, { noPush: true }); }); });
    if (pg) pg.addEventListener('change', function () { busy(true); pref({ merge: pg.checked }).then(function () { load(location.href, { noPush: true }); }); });
    if (pm) pm.addEventListener('change', function () { $('#sxMapCard').hidden = !pm.checked; pref({ map: pm.checked }); });
    if (pc) pc.addEventListener('change', function () { page.classList.toggle('sx-compact', pc.checked); pref({ density: pc.checked ? 'compact' : 'comfortable' }); });
    if (ps) ps.addEventListener('change', function () { busy(true); pref({ extras: ps.checked ? 'split' : 'sum' }).then(function () { load(location.href, { noPush: true }); }); });

    // check in a guest
    var nm = $('#csNewStay');
    if (nm) {
        var modal = new bootstrap.Modal(nm), f = $('#csNewStayForm'), rate = $('#csNSRate'), co = $('#csNSCompany'), last = @json($lastRates), roomRate = '', touched = false;
        rate.addEventListener('input', function () { touched = true; });
        co.addEventListener('change', function () { if (!touched && co.value && last[co.value]) rate.value = parseFloat(last[co.value]); });
        var roomLine = $('#csNSRoomLine'), mapBlock = $('#csNSMapBlock'), mapEl = $('#csNSMap'), mapInfo = $('#csNSMapInfo'), chosen = $('#csNSChosen'), fromEl = $('#csNSFrom'), toEl = $('#csNSTo'), dlg = $('#csNSDialog');
        var pickMode = false, pickedId = '', mapTimer = null, mapReq = 0, mapData = null, searchEl = $('#csNSSearch'), allEl = $('#csNSAll');
        function esc(t) { return String(t).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
        function setPicker(on) {
            pickMode = on; mapBlock.hidden = !on; roomLine.hidden = on; dlg.classList.toggle('modal-lg', on);
            if (on) { pickedId = ''; f.action = ''; mapData = null; searchEl.value = ''; allEl.checked = false; chosen.textContent = 'Pick a room from the map. Only rooms free for these dates are shown, so change the dates first if the room you want is missing.'; }
        }
        function loadMap() {
            if (!pickMode) return;
            if (!fromEl.value) { mapEl.innerHTML = '<div class="p-3 cs-muted cs-small">Choose the arrival date to see the free rooms.</div>'; return; }
            var n = ++mapReq, q = '?from=' + encodeURIComponent(fromEl.value) + (toEl.value ? '&to=' + encodeURIComponent(toEl.value) : '');
            mapEl.innerHTML = '<div class="p-3 cs-muted cs-small">Looking for free rooms…</div>';
            fetch(f.dataset.avail + q, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }, credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw r; return r.json(); }).then(function (j) {
                if (n !== mapReq) return;
                mapData = j;
                var still = false;
                j.floors.forEach(function (fl) { fl.rooms.forEach(function (r) { if (r.free && String(r.id) === pickedId) still = true; }); });
                if (pickedId && !still) { pickedId = ''; f.action = ''; chosen.textContent = 'The room you picked is not free for these dates any more. Pick another.'; }
                drawMap();
            }).catch(function () { if (n === mapReq) mapEl.innerHTML = '<div class="p-3 cs-small" style="color:#991B1B;">Could not load the rooms. Close and open this window again.</div>'; });
        }
        function drawMap() {
            if (!mapData) return;
            var term = searchEl.value.trim().toLowerCase(), all = allEl.checked, html = '', shown = 0;
            mapData.floors.forEach(function (fl) {
                var cells = '';
                fl.rooms.forEach(function (r) {
                    if (!r.free && !all) return;
                    if (term && String(r.number).toLowerCase().indexOf(term) === -1) return;
                    shown++;
                    if (r.free) cells += '<button type="button" class="sx-cell in' + (String(r.id) === pickedId ? ' sel' : '') + '" data-pick-room="' + r.id + '" data-number="' + esc(r.number) + '" data-rate="' + (r.rate == null ? '' : r.rate) + '" data-url="' + esc(r.url) + '"><b>' + esc(r.number) + '</b>' + (r.rate ? '<small>' + esc(r.rate) + '</small>' : '') + '</button>';
                    else cells += '<span class="sx-cell blk" title="' + esc(r.reason || 'Not free') + '" aria-disabled="true"><b>' + esc(r.number) + '</b><small>' + (/^Blocked/.test(r.reason || '') ? 'blocked' : 'taken') + '</small></span>';
                });
                if (cells) html += '<div class="sx-maprow"><div class="n">' + esc(fl.name) + '</div><div class="cells">' + cells + '</div></div>';
            });
            mapEl.innerHTML = shown ? html : '<div class="p-3 cs-small" style="color:#991B1B;">' + (term ? 'No ' + (all ? '' : 'free ') + 'room matches “' + esc(searchEl.value.trim()) + '”.' + (all ? '' : ' Switch on “Show all rooms” to see taken ones too.') : 'No room is free for these dates. Try other dates.') + '</div>';
            mapInfo.textContent = '· ' + mapData.free + ' free of ' + mapData.total;
        }
        function laterLoad() { clearTimeout(mapTimer); mapTimer = setTimeout(loadMap, 250); }
        fromEl.addEventListener('change', function () { if (pickMode && toEl.value && toEl.value < fromEl.value) toEl.value = ''; laterLoad(); });
        toEl.addEventListener('change', laterLoad);
        searchEl.addEventListener('input', drawMap); allEl.addEventListener('change', drawMap);
        searchEl.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); var one = mapEl.querySelectorAll('[data-pick-room]'); if (one.length === 1) one[0].click(); } });
        mapEl.addEventListener('click', function (e) {
            var c = e.target.closest('[data-pick-room]'); if (!c) return;
            mapEl.querySelectorAll('.sel').forEach(function (x) { x.classList.remove('sel'); }); c.classList.add('sel');
            pickedId = c.dataset.pickRoom; f.action = c.dataset.url; roomRate = c.dataset.rate || '';
            if (!touched) rate.value = roomRate ? parseFloat(roomRate) : '';
            chosen.innerHTML = 'Room <b>' + esc(c.dataset.number) + '</b> chosen for these dates.';
        });
        f.addEventListener('submit', function (e) {
            if (pickMode && !f.action.match(/\/rooms\/\d+\/stays/)) { e.preventDefault(); chosen.innerHTML = '<span style="color:#991B1B;">Pick a room first.</span>'; mapBlock.scrollIntoView({ block: 'center' }); }
        });
        var peopleBox = $('#csNSPeople'), personTpl = $('#csNSPersonTpl'), paxEl = f.querySelector('[name=pax]'), personNo = 0;
        function addPerson(v) {
            var n = personNo++, row = personTpl.content.firstElementChild.cloneNode(true);
            row.querySelectorAll('[data-f]').forEach(function (x) { x.name = 'people[' + n + '][' + x.dataset.f + ']'; x.value = (v && v[x.dataset.f]) || ''; });
            peopleBox.appendChild(row);
            if (+paxEl.value < 1 + peopleBox.children.length) paxEl.value = 1 + peopleBox.children.length;   // the number follows the names
            return row;
        }
        $('#csNSAddPerson').addEventListener('click', function () { addPerson().querySelector('[data-f=name]').focus(); });
        peopleBox.addEventListener('click', function (e) {
            var x = e.target.closest('[data-remove-person]'); if (!x) return;
            var was = peopleBox.children.length; x.closest('.ns-person').remove();
            if (+paxEl.value === 1 + was) paxEl.value = was;
        });
        function open(b, keep) {
            setPicker(false);
            if (!keep) peopleBox.innerHTML = '';
            f.action = b.dataset.url; $('#csNSRoom').textContent = b.dataset.number; roomRate = b.dataset.rate || '';
            if (!keep) { rate.value = roomRate ? parseFloat(roomRate) : ''; touched = false; }
            modal.show(); setTimeout(function () { $('#csNewStayForm [name=guest_name]').focus(); }, 300);
        }
        document.addEventListener('click', function (e) { var b = e.target.closest('[data-new-stay]'); if (b) open(b, false); });
        document.addEventListener('click', function (e) {
            if (!e.target.closest('[data-new-stay-any]')) return;
            f.reset(); rate.value = ''; touched = false; roomRate = ''; peopleBox.innerHTML = '';
            if (!{{ $isToday ? 'true' : 'false' }}) return;
            setPicker(true); fromEl.value = '{{ $day->toDateString() }}'; modal.show(); loadMap();
        });
        var auto = $('#sxAutoCheckin');   // arriving from a room's history page: open the check-in form for that room
        if (auto) { open(auto, false); history.replaceState(null, '', location.href.replace(/([?&])checkin=\d+&?/, '$1').replace(/[?&]$/, '')); }
        @if(session('open_stay_modal'))
        @php $oldPeople = array_values((array) old('people', [])); @endphp
        @json($oldPeople).forEach(addPerson);
        var again = $('[data-new-stay][data-room="{{ session('open_stay_modal') }}"]'); if (again) open(again, true);
        @endif
    }
});
</script>
@endsection
