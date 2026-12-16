@extends('layouts.admin')
@section('page-title', 'Day close ' . $close->business_date->format('d M Y'))
@section('content')
@include('admin.sheet._ui')
@include('admin.sheet.audit._ui')
@php
    $m = fn ($v) => number_format((float) $v, 2);
    $k = fn ($v) => ((float) $v < 0 ? '−' : '') . $currency . number_format(abs((float) $v), 0);
    $sm = fn ($v) => ((float) $v < 0 ? '−' : '') . $currency . number_format(abs((float) $v), 2);
    $tz = \App\Services\Sheet\DayCloser::timezone();
    $diffBad = $close->opening_source === 'frozen' && ($close->hasDifference() || ($close->earlier_changes['count'] ?? 0) > 0);
    $extras = fn ($l) => $l->resto + $l->laundry + $l->other;
    $revenue = ['Room' => [$close->room_revenue, 'var(--au-room)'], 'Restaurant' => [$close->resto, 'var(--au-resto)'], 'Laundry' => [$close->laundry, 'var(--au-laundry)'], 'Other' => [$close->other, 'var(--au-other)']];
    $revTotal = max(0.01, array_sum(array_map(fn ($r) => max(0, $r[0]), $revenue)));
    $methodTotal = max(0.01, array_sum($close->payments_by_method ?? []));
    $filters = ['all' => 'All', 'inhouse' => 'In house', 'arrive' => 'Arrivals', 'leave' => 'Departures', 'owing' => 'Owing', 'credit' => 'In credit', 'attention' => 'Needs attention'];
    $icons = ['ok' => 'bi-check-lg', 'warn' => 'bi-exclamation-lg', 'bad' => 'bi-x-lg'];
@endphp
<div class="cs au">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
        <div>
            <div class="cs-crumb"><a href="{{ route('admin.sheet.index') }}">Daily Sheet</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><a href="{{ route('admin.sheet-audit.index') }}">Day close</a><i class="bi bi-chevron-right" style="font-size:.6rem"></i><span>{{ $close->business_date->format('d M Y') }}</span></div>
            <h1 class="cs-title">{{ $close->business_date->format('l, d F Y') }}
                @if($close->isReopened())<span class="cs-pill red"><i class="bi bi-unlock"></i>Reopened</span>@else<span class="cs-pill navy"><i class="bi bi-lock"></i>Closed</span>@endif
                @if($close->reviewed_at && !$close->isReopened())<span class="cs-pill green"><i class="bi bi-patch-check"></i>Signed off</span>@endif
            </h1>
            <div class="cs-sub mt-1">Closed {{ $close->closed_at?->setTimezone($tz)->format('d M Y H:i') }} by {{ $close->closedByLabel() }} · {{ $close->methodLabel() }} · revision {{ $close->revision }}@if($close->reviewed_at) · signed off by {{ $close->reviewer?->name ?? 'someone' }}, {{ $close->reviewed_at->setTimezone($tz)->format('d M H:i') }}@endif</div>
        </div>
        <div class="d-flex gap-2 flex-wrap align-items-center">
            @if($prev)<a href="{{ route('admin.sheet-audit.show', $prev) }}" class="cs-btn icon" title="Previous close: {{ $prev->business_date->format('d M') }}"><i class="bi bi-chevron-left"></i></a>@endif
            @if($next)<a href="{{ route('admin.sheet-audit.show', $next) }}" class="cs-btn icon" title="Next close: {{ $next->business_date->format('d M') }}"><i class="bi bi-chevron-right"></i></a>@endif
            <a href="{{ route('admin.sheet-audit.index') }}" class="cs-btn"><i class="bi bi-arrow-left"></i>All days</a>
            @if($can['sheet'])<a href="{{ route('admin.sheet.index', ['date' => $close->business_date->toDateString()]) }}" class="cs-btn"><i class="bi bi-grid-3x3-gap"></i>Open sheet</a>@endif
            @if($can['export'])<a href="{{ route('admin.sheet-audit.export', ['close' => $close->id]) }}" class="cs-btn"><i class="bi bi-filetype-csv"></i>Guests CSV</a>@endif
            @if($can['review'] && !$close->reviewed_at && !$close->isReopened())<form method="POST" action="{{ route('admin.sheet-audit.review', $close) }}" class="d-inline">@csrf<button class="cs-btn"><i class="bi bi-patch-check"></i>Sign off</button></form>@endif
            @if($can['edit'])
                @if($close->isReopened())
                    <button type="button" class="cs-btn dark" data-bs-toggle="modal" data-bs-target="#retakeModal"><i class="bi bi-lock"></i>Close again</button>
                @else
                    <button type="button" class="cs-btn" data-bs-toggle="modal" data-bs-target="#reopenModal"><i class="bi bi-unlock"></i>Reopen</button>
                    <button type="button" class="cs-btn" data-bs-toggle="modal" data-bs-target="#retakeModal"><i class="bi bi-arrow-repeat"></i>Re-take</button>
                @endif
            @endif
            @if($can['delete'])<form method="POST" action="{{ route('admin.sheet-audit.destroy', $close) }}" class="d-inline" data-confirm="Delete the close of {{ $close->business_date->format('d M Y') }}? The next day's opening balance will then be taken from live data.">@csrf @method('DELETE')<button class="cs-btn icon danger" title="Delete this close"><i class="bi bi-trash"></i></button></form>@endif
        </div>
    </div>

    @if($close->isReopened())
        <div class="cs-card"><div class="au-sched off"><div class="ic"><i class="bi bi-unlock"></i></div><div class="grow"><div class="t">This day is open for correction</div><div class="s">Reopened {{ $close->reopened_at?->setTimezone($tz)->format('d M H:i') }} by {{ $close->reopener?->name ?? 'someone' }}: “{{ $close->reopen_reason }}”. The figures below are still the old snapshot. Fix the data, then close the day again to freeze it.</div></div></div></div>
    @endif

    <div class="cs-card"><div class="cs-kpis k6">
        <div class="cs-kpi"><div class="l"><i class="bi bi-door-open"></i>Rooms sold</div><div class="v">{{ $close->rooms_occupied }} <span class="cs-muted" style="font-size:.85rem">/ {{ $close->rooms_total }}</span></div><div class="t">{{ $close->occupancyPct() }}% · {{ $close->pax }} guests</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-tag"></i>Average rate</div><div class="v">{{ $currency }}{{ $m($close->adr()) }}</div><div class="t">RevPAR {{ $currency }}{{ $m($close->revpar()) }}</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-receipt"></i>Billed</div><div class="v">{{ $k($close->billed) }}</div><div class="t">{{ $close->arrivals }} in · {{ $close->departures }} out</div></div>
        <div class="cs-kpi"><div class="l"><i class="bi bi-cash-coin"></i>Collected</div><div class="v">{{ $k($close->collected) }}</div><div class="t">{{ $close->billed > 0 ? round($close->collected / $close->billed * 100) : 0 }}% of billed</div></div>
        <div class="cs-kpi {{ $close->outstanding > 0 ? 'warn' : '' }}"><div class="l"><i class="bi bi-hourglass-split"></i>Still owed</div><div class="v">{{ $k($close->outstanding) }}</div><div class="t">@if($close->credit > 0.004){{ $k($close->credit) }} in credit @else no credits @endif</div></div>
        <div class="cs-kpi {{ $close->issues ? 'warn' : '' }}"><div class="l"><i class="bi bi-clipboard-check"></i>Checks to review</div><div class="v">{{ $close->issues }}</div><div class="t">{{ $close->no_shows }} not arrived · {{ $close->overdue }} overdue</div></div>
    </div></div>

    {{-- the roll-forward: what the audit is for --}}
    <div class="cs-card">
        <div class="cs-h"><h2><i class="bi bi-arrow-left-right"></i>Roll-forward from the day before</h2>@if($close->opening_source === 'live')<span class="cs-pill amber">Opening taken from live data</span>@endif</div>
        <div class="au-roll">
            <div class="tile"><div class="l">Opening balance</div><div class="v">{{ $sm($close->opening_due) }}</div><div class="t">{{ $close->opening_source === 'frozen' ? 'closing of the day before' : 'worked out now' }}</div></div>
            <div class="op">+</div>
            <div class="tile"><div class="l">Billed today</div><div class="v">{{ $currency }}{{ $m($close->billed) }}</div><div class="t">rooms and extras</div></div>
            <div class="op">−</div>
            <div class="tile"><div class="l">Collected today</div><div class="v">{{ $currency }}{{ $m($close->collected) }}</div><div class="t">payments on guests</div></div>
            <div class="op">=</div>
            <div class="tile res"><div class="l">Expected closing</div><div class="v">{{ $sm($close->expected_closing) }}</div><div class="t">what it should be</div></div>
        </div>
        <div class="au-result {{ $close->opening_source === 'live' ? 'warn' : ($diffBad ? 'bad' : 'ok') }}">
            <i class="bi {{ $close->opening_source === 'live' ? 'bi-info-circle' : ($diffBad ? 'bi-x-octagon' : 'bi-check-circle') }}" style="font-size:1.2rem"></i>
            <div class="flex-grow-1">
                @if($close->opening_source === 'live')
                    <b>First close: nothing to compare with yet.</b> The next close will compare itself with this one.
                @elseif($diffBad)
                    <b>The real closing balance is {{ $sm($close->closing_due) }}, {{ $sm(abs($close->difference)) }} {{ $close->difference > 0 ? 'higher' : 'lower' }} than expected.</b>
                    Something dated before today was added, changed or removed after the day before closed. @if(($close->earlier_changes['count'] ?? 0) > 0){{ $close->earlier_changes['count'] }} guest(s) are listed below.@endif
                @else
                    <b>Matches.</b> The real closing balance, {{ $sm($close->closing_due) }}, equals opening + billed − collected.
                @endif
            </div>
            <div><span class="cs-small cs-muted">Closing balance</span> <b class="num" style="font-size:1.05rem">{{ $sm($close->closing_due) }}</b></div>
        </div>
    </div>

    <div class="au-main mb-3">
        <div>
            @if(!empty($close->earlier_changes['items']))
            <div class="cs-card">
                <div class="cs-h"><h2><i class="bi bi-clock-history"></i>Changed after the day before closed</h2><span class="cs-pill red">{{ $close->earlier_changes['count'] }} guest(s)</span></div>
                <div class="au-wrap"><table class="au-table"><thead><tr><th>Room</th><th>Guest</th><th class="r">Balance when it closed</th><th class="r">Balance now</th><th class="r">Change</th></tr></thead><tbody>
                @foreach($close->earlier_changes['items'] as $it)
                    <tr><td class="num">{{ $it['room'] }}</td><td>{{ $it['guest'] }}</td><td class="r num mute">{{ $sm($it['was']) }}</td><td class="r num">{{ $sm($it['now']) }}</td><td class="r num {{ $it['now'] - $it['was'] > 0 ? 'au-diff-bad' : '' }}">{{ $it['now'] - $it['was'] >= 0 ? '+' : '−' }}{{ $currency }}{{ $m(abs($it['now'] - $it['was'])) }}</td></tr>
                @endforeach
                </tbody></table></div>
                @if($close->earlier_changes['count'] > count($close->earlier_changes['items']))<div class="cs-small cs-muted p-3">Showing the biggest {{ count($close->earlier_changes['items']) }} of {{ $close->earlier_changes['count'] }}.</div>@endif
            </div>
            @endif

            <div class="cs-card">
                <div class="cs-h"><h2><i class="bi bi-pie-chart"></i>Revenue of the day</h2><span class="cs-small cs-muted">{{ $currency }}{{ $m($close->billed) }} billed</span></div>
                <div class="cs-b">
                    <div class="au-mix">@foreach($revenue as $label => [$v, $col])@if($v > 0)<i style="width:{{ $v / $revTotal * 100 }}%;background:{{ $col }}" title="{{ $label }}: {{ $currency }}{{ $m($v) }}"></i>@endif @endforeach</div>
                    <div class="mt-3">@foreach($revenue as $label => [$v, $col])
                        <div class="au-hbar"><span><i class="au-dot" style="background:{{ $col }}"></i>{{ $label }}</span><span class="track"><i style="width:{{ max(0, $v) / $revTotal * 100 }}%;background:{{ $col }}"></i></span><span class="v">{{ $currency }}{{ $m($v) }}</span></div>
                    @endforeach</div>
                </div>
            </div>

            @if(count($close->by_building ?? []))
            <div class="cs-card">
                <div class="cs-h"><h2><i class="bi bi-buildings"></i>By building</h2></div>
                <div class="au-wrap"><table class="au-table"><thead><tr><th>Building</th><th class="r">Rooms sold</th><th class="r">Guests</th><th class="r">Room revenue</th><th class="r">Extras</th><th class="r">Collected</th><th class="r">Balance</th></tr></thead><tbody>
                @foreach($close->by_building as $b)
                    <tr><td class="fw-semibold">{{ $b['name'] }}</td><td class="r num">{{ $b['occupied'] }}<span class="mute"> / {{ $b['rooms'] }} · {{ $b['rooms'] ? round($b['occupied'] / $b['rooms'] * 100) : 0 }}%</span></td><td class="r num">{{ $b['pax'] }}</td><td class="r num">{{ $currency }}{{ $m($b['room_revenue']) }}</td><td class="r num">{{ $currency }}{{ $m($b['extras']) }}</td><td class="r num">{{ $currency }}{{ $m($b['collected']) }}</td><td class="r num">{{ $currency }}{{ $m($b['due']) }}</td></tr>
                @endforeach
                </tbody></table></div>
            </div>
            @endif

            <div class="cs-card">
                <div class="cs-h"><h2><i class="bi bi-wallet2"></i>Money received</h2><span class="cs-small cs-muted">{{ $currency }}{{ $m(array_sum($close->payments_by_method ?? [])) }}</span></div>
                <div class="cs-b">
                    @forelse($close->payments_by_method ?? [] as $method => $v)
                        <div class="au-hbar"><span>{{ $methods[$method] ?? ucfirst(str_replace('_', ' ', $method)) }}</span><span class="track"><i class="gold" style="width:{{ $v / $methodTotal * 100 }}%"></i></span><span class="v">{{ $currency }}{{ $m($v) }}</span></div>
                    @empty<div class="cs-muted">No payment was recorded on this day.</div>@endforelse
                </div>
            </div>
        </div>

        <div>
            <div class="cs-card">
                <div class="cs-h"><h2><i class="bi bi-clipboard-check"></i>Checks</h2>@if($close->issues)<span class="cs-pill amber">{{ $close->issues }} to review</span>@else<span class="cs-pill green">All clear</span>@endif</div>
                <div class="au-scroll">
                @foreach($close->checks ?? [] as $c)
                    <div class="au-check {{ $c['level'] }}">
                        <div class="ic"><i class="bi {{ $icons[$c['level']] }}"></i></div>
                        <div class="flex-grow-1">
                            <div class="t">{{ $c['label'] }}</div>
                            <div class="d">{{ $c['detail'] }}</div>
                            @if(!empty($c['examples']))<details><summary>Show {{ count($c['examples']) }}{{ $c['count'] > count($c['examples']) ? ' of ' . $c['count'] : '' }}</summary><ul>@foreach($c['examples'] as $e)<li>{{ $e }}</li>@endforeach</ul></details>@endif
                        </div>
                    </div>
                @endforeach
                </div>
                @if(($close->sync['connected'] ?? false))<div class="cs-small cs-muted px-3 pb-3">Google Sheet when the day closed: {{ $close->sync['last_ok_at'] ? 'last read ' . $close->sync['last_ok_at'] : 'never read' }}.</div>@endif
            </div>
        </div>
    </div>

    {{-- every guest --}}
    @php
        $floorList = $floors->unique('number')->sortBy('number');
        $companies = $lines->pluck('company_name')->filter()->unique()->sort()->values();
        $hasIndividual = $lines->contains(fn ($l) => !$l->company_name);
        $states = $lines->pluck('state')->unique()->values();
        $sortCols = ['room' => 'Room', 'floor' => 'Floor', 'guest' => 'Guest', 'company' => 'Company', 'status' => 'Status', 'days' => 'Days', 'rate' => 'Rate', 'roomamt' => 'Room', 'extras' => 'Extras', 'total' => 'Total', 'paid' => 'Paid', 'due' => 'Due', 'billed' => 'Billed that day'];
    @endphp
    <div class="cs-card">
        <div class="cs-h"><h2><i class="bi bi-people"></i>Guests that day</h2><span class="cs-small cs-muted" id="auCount">{{ $lines->count() }} guests</span></div>
        <div class="au-filters">
            <div class="au-seg" id="auSeg">@foreach($filters as $key => $label)<button type="button" data-f="{{ $key }}" class="{{ $key === 'all' ? 'on' : '' }}">{{ $label }}</button>@endforeach</div>
            <div class="au-search ms-auto"><i class="bi bi-search"></i><input type="search" id="auQ" class="form-control form-control-sm" placeholder="Room, guest or company"></div>
        </div>
        <div class="au-filters au-sel">
            <div><label class="cs-l">Building</label><select id="auBuilding" class="form-select form-select-sm"><option value="">All buildings</option>@foreach($buildings as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></div>
            <div><label class="cs-l">Floor</label><select id="auFloor" class="form-select form-select-sm"><option value="">All floors</option>@foreach($floorList as $f)<option value="{{ $f['number'] }}">{{ $f['name'] }}</option>@endforeach</select></div>
            <div><label class="cs-l">Company</label><select id="auCompany" class="form-select form-select-sm"><option value="">All companies</option>@if($hasIndividual)<option value="__none">Individual (no company)</option>@endif @foreach($companies as $c)<option value="{{ mb_strtolower($c) }}">{{ $c }}</option>@endforeach</select></div>
            <div><label class="cs-l">Status</label><select id="auState" class="form-select form-select-sm"><option value="">Any status</option>@foreach($states as $st)<option value="{{ $st }}">{{ \App\Models\Sheet\DayCloseLine::STATES[$st][0] ?? ucfirst($st) }}</option>@endforeach</select></div>
            <div><label class="cs-l">Days</label><select id="auDays" class="form-select form-select-sm"><option value="">Any length</option><option value="1-1">1 day</option><option value="2-7">2 to 7 days</option><option value="8-30">8 to 30 days</option><option value="31-9999">Over 30 days</option></select></div>
            <div><label class="cs-l">Due</label><select id="auDue" class="form-select form-select-sm"><option value="">Any</option><option value="owing">Owing</option><option value="settled">Settled</option><option value="credit">In credit</option><option value="extras">Has extras</option></select></div>
            <div class="align-self-end"><button type="button" class="cs-btn sm" id="auClear" style="display:none"><i class="bi bi-x-lg"></i>Clear filters</button></div>
        </div>
        <div class="au-sortbar" id="auSortBar" style="display:none"><i class="bi bi-sort-down"></i><span id="auSortTxt"></span><button type="button" class="cs-btn sm" id="auSortClear"><i class="bi bi-x-lg"></i>Clear sort</button></div>
        <div class="au-wrap" style="max-height:640px"><table class="au-table" id="auGuests">
            <thead><tr>@foreach($sortCols as $key => $label)<th data-sort="{{ $key }}" class="sortable {{ in_array($key, ['days', 'rate', 'roomamt', 'extras', 'total', 'paid', 'due', 'billed'], true) ? 'r' : '' }}">{{ $label }}<i class="bi bi-chevron-expand"></i></th>@endforeach</tr></thead>
            <tbody>
            @foreach($lines as $l)
                @php
                    $tags = [];
                    in_array($l->state, ['continue', 'checkin', 'departing', 'overdue'], true) && $tags[] = 'inhouse';
                    $l->state === 'checkin' && $tags[] = 'arrive';
                    in_array($l->state, ['checkout', 'departing'], true) && $tags[] = 'leave';
                    $l->due > 0.004 && $tags[] = 'owing';
                    $l->due < -0.004 && $tags[] = 'credit';
                    in_array($l->state, ['noshow', 'overdue', 'departing'], true) && $tags[] = 'attention';
                    $fl = $floors[$l->room_id] ?? null;
                    $ex = $extras($l);
                @endphp
                <tr data-tags="{{ implode(' ', $tags) }}" data-q="{{ mb_strtolower($l->room_label . ' ' . $l->guest_name . ' ' . $l->company_name) }}"
                    data-b="{{ $l->building_id }}" data-fl="{{ $fl['number'] ?? '' }}" data-co="{{ $l->company_name ? mb_strtolower($l->company_name) : '__none' }}" data-st="{{ $l->state }}" data-days="{{ $l->days }}"
                    data-roomamt="{{ $l->room }}" data-extras="{{ $ex }}" data-total="{{ $l->total }}" data-paid="{{ $l->paid }}" data-due="{{ $l->due }}" data-billed="{{ $l->day_billed }}">
                    <td class="num fw-semibold" data-v="{{ $l->room_label }}">{{ $l->room_label }}</td>
                    <td class="cs-small {{ $fl ? '' : 'mute' }}" data-v="{{ $fl['number'] ?? -1 }}">{{ $fl['name'] ?? '–' }}</td>
                    <td data-v="{{ mb_strtolower($l->guest_name) }}">{{ $l->guest_name }}</td>
                    @php $coId = $l->company_name ? ($companyIds[mb_strtolower($l->company_name)] ?? null) : null; @endphp
                    <td class="cs-small {{ $l->company_name ? '' : 'mute' }}" data-v="{{ mb_strtolower($l->company_name ?? '') }}">@if($coId)<a href="{{ route('admin.sheet.companies.show', $coId) }}" class="au-co">{{ $l->company_name }}</a>@else{{ $l->company_name ?: 'Individual' }}@endif</td>
                    <td data-v="{{ $l->stateLabel() }}"><span class="cs-pill {{ $l->stateTone() }}">{{ $l->stateLabel() }}</span></td>
                    <td class="r num" data-v="{{ $l->days }}">{{ $l->days }}</td>
                    <td class="r num mute" data-v="{{ $l->rate }}">{{ $sm($l->rate) }}</td>
                    <td class="r num" data-v="{{ $l->room }}">{{ $sm($l->room) }}</td>
                    <td class="r num {{ $ex > 0 ? '' : 'mute' }}" data-v="{{ $ex }}">{{ $ex > 0 ? $sm($ex) : '–' }}</td>
                    <td class="r num" data-v="{{ $l->total }}">{{ $sm($l->total) }}</td>
                    <td class="r num" data-v="{{ $l->paid }}">{{ $l->paid > 0 ? $sm($l->paid) : '–' }}</td>
                    <td class="r num {{ $l->due > 0.004 ? 'au-diff-bad' : ($l->due < -0.004 ? 'au-diff-ok' : 'mute') }}" data-v="{{ $l->due }}">{{ abs($l->due) < 0.005 ? '–' : $sm($l->due) }}</td>
                    <td class="r num {{ $l->day_billed > 0 ? '' : 'mute' }}" data-v="{{ $l->day_billed }}">{{ $l->day_billed > 0 ? $sm($l->day_billed) : '–' }}</td>
                </tr>
            @endforeach
            <tr id="auNone" style="display:none"><td colspan="13" class="au-empty-row">No guest matches.</td></tr>
            </tbody>
            <tfoot><tr id="auTotals">
                <td colspan="5"><b id="auTotLabel">Total</b> <span class="mute" id="auTotCount"></span></td>
                <td></td><td></td>
                <td class="r num" data-t="roomamt"></td><td class="r num" data-t="extras"></td><td class="r num" data-t="total"></td><td class="r num" data-t="paid"></td><td class="r num" data-t="due"></td><td class="r num" data-t="billed"></td>
            </tr></tfoot>
        </table></div>
    </div>

    {{-- the rarely needed things, out of the way --}}
    <div class="cs-card">
        <div class="cs-h"><h2><i class="bi bi-three-dots"></i>More about this day</h2>
            <div class="au-seg" id="auMoreTabs"><button type="button" data-p="history" class="on">History ({{ $revisions->count() }})</button><button type="button" data-p="note">Note @if($close->note)<span class="au-dotmark"></span>@endif</button><button type="button" data-p="compare">Compare with live data</button></div>
        </div>
        <div class="cs-b" data-pane="history">
            @foreach($revisions as $r)
                @php $a = \App\Models\Sheet\DayCloseRevision::ACTIONS[$r->action] ?? [$r->action, 'bi-dot', 'grey']; @endphp
                <div class="au-rev {{ $r->action }}">
                    <div class="fw-semibold"><i class="bi {{ $a[1] }}"></i> {{ $a[0] }} <span class="cs-muted fw-normal">· revision {{ $r->revision }}</span></div>
                    <div class="cs-small cs-muted">{{ $r->user_name }} · {{ $r->created_at?->setTimezone($tz)->format('d M Y H:i') }}</div>
                    @if($r->reason)<div class="cs-small mt-1">“{{ $r->reason }}”</div>@endif
                    @if($r->action === 'retaken' && $r->before && $r->after)
                        <div class="cs-small cs-sub mt-1">
                            @foreach(['billed' => 'Billed', 'collected' => 'Collected', 'closing_due' => 'Closing balance'] as $key => $label)
                                @if(abs(($r->before[$key] ?? 0) - ($r->after[$key] ?? 0)) > 0.004)<div>{{ $label }}: {{ $currency }}{{ $m($r->before[$key]) }} → {{ $currency }}{{ $m($r->after[$key]) }}</div>@endif
                            @endforeach
                            @if(($r->before['rooms_occupied'] ?? 0) !== ($r->after['rooms_occupied'] ?? 0))<div>Rooms sold: {{ $r->before['rooms_occupied'] }} → {{ $r->after['rooms_occupied'] }}</div>@endif
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
        <div class="cs-b" data-pane="note" style="display:none">
            <div class="d-flex justify-content-between align-items-start gap-3">
                <div>@if($close->note)<div style="white-space:pre-line">{{ $close->note }}</div>@else<div class="cs-muted">No note for this day.</div>@endif</div>
                @if($can['edit'])<button type="button" class="cs-btn sm" data-bs-toggle="modal" data-bs-target="#noteModal"><i class="bi bi-pencil"></i>{{ $close->note ? 'Edit' : 'Add' }}</button>@endif
            </div>
        </div>
        <div class="cs-b" data-pane="compare" style="display:none" id="auCompare">
            <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                <div class="cs-sub">Check whether anything about this day has changed since it was closed (a charge, a payment, a rate, a check-out date). Nothing is changed by looking.</div>
                <button type="button" class="cs-btn sm" id="auCompareBtn" data-url="{{ route('admin.sheet-audit.compare', $close) }}"><i class="bi bi-search"></i>Compare now</button>
            </div>
            <div id="auCompareBody"></div>
        </div>
    </div>

    @if($can['edit'])
    @foreach(['retake' => ['Re-take this day', 'The figures, guest lines and checks are taken again from the live data and replace the saved ones. What changed is kept in the history of this day.', 'Why is it being re-taken?', 'bi-arrow-repeat', 'gold'], 'reopen' => ['Reopen this day', 'Marks the day as open for correction. Its saved figures stay as they are until you close it again.', 'Why is it being reopened?', 'bi-unlock', 'dark']] as $key => [$title, $hint, $ph, $ic, $btn])
    <div class="modal fade cs-modal" id="{{ $key }}Modal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="{{ route('admin.sheet-audit.' . $key, $close) }}">
        @csrf
        <div class="modal-header"><h5 class="modal-title">{{ $key === 'retake' && $close->isReopened() ? 'Close this day again' : $title }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><div class="cs-sub mb-3">{{ $hint }}</div><label class="cs-l">Reason</label><textarea name="reason" class="form-control" rows="3" maxlength="250" required minlength="3" placeholder="{{ $ph }}"></textarea></div>
        <div class="modal-footer"><button type="button" class="cs-btn" data-bs-dismiss="modal">Cancel</button><button class="cs-btn {{ $btn }}"><i class="bi {{ $ic }}"></i>{{ $key === 'retake' ? 'Re-take' : 'Reopen' }}</button></div>
    </form></div></div>
    @endforeach
    <div class="modal fade cs-modal" id="noteModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><form class="modal-content" method="POST" action="{{ route('admin.sheet-audit.note', $close) }}">
        @csrf @method('PUT')
        <div class="modal-header"><h5 class="modal-title">Note for {{ $close->business_date->format('d M Y') }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
        <div class="modal-body"><textarea name="note" class="form-control" rows="5" maxlength="2000" placeholder="What the auditor should know about this day">{{ $close->note }}</textarea></div>
        <div class="modal-footer"><button type="button" class="cs-btn" data-bs-dismiss="modal">Cancel</button><button class="cs-btn gold"><i class="bi bi-check2"></i>Save note</button></div>
    </form></div></div>
    @endif
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var $ = function (id) { return document.getElementById(id); };
    var body = document.querySelector('#auGuests tbody');
    var rows = Array.prototype.slice.call(body.querySelectorAll('tr[data-tags]'));
    rows.forEach(function (r, i) { r._i = i; });
    var st = {f: 'all', q: '', b: '', fl: '', co: '', s: '', d: '', due: '', sort: '', dir: 1};
    var cols = ['room', 'floor', 'guest', 'company', 'status', 'days', 'rate', 'roomamt', 'extras', 'total', 'paid', 'due', 'billed'];
    var numeric = {floor: 1, days: 1, rate: 1, roomamt: 1, extras: 1, total: 1, paid: 1, due: 1, billed: 1};
    var CUR = @json($currency);
    var money = function (n) { return (n < 0 ? '−' : '') + CUR + Math.abs(n).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}); };

    function match(r) {
        var d = r.dataset;
        if (st.f !== 'all' && (' ' + d.tags + ' ').indexOf(' ' + st.f + ' ') < 0) return false;
        if (st.q && d.q.indexOf(st.q) < 0) return false;
        if (st.b && d.b !== st.b) return false;
        if (st.fl !== '' && d.fl !== st.fl) return false;
        if (st.co && d.co !== st.co) return false;
        if (st.s && d.st !== st.s) return false;
        if (st.d) { var p = st.d.split('-'), n = +d.days; if (n < +p[0] || n > +p[1]) return false; }
        if (st.due) {
            var due = +d.due;
            if (st.due === 'owing' && !(due > 0.004)) return false;
            if (st.due === 'credit' && !(due < -0.004)) return false;
            if (st.due === 'settled' && Math.abs(due) > 0.004) return false;
            if (st.due === 'extras' && !(+d.extras > 0)) return false;
        }
        return true;
    }
    function render() {
        var shown = rows.filter(match);
        // sort the whole list, then put the rows back in that order
        var list = rows.slice();
        if (st.sort) {
            var idx = cols.indexOf(st.sort), num = numeric[st.sort];
            list.sort(function (a, b) {
                var x = a.children[idx].dataset.v, y = b.children[idx].dataset.v, c;
                c = num ? (+x) - (+y) : x.localeCompare(y, undefined, {numeric: true, sensitivity: 'base'});
                return c * st.dir || a._i - b._i;
            });
        } else { list.sort(function (a, b) { return a._i - b._i; }); }
        var none = $('auNone');
        list.forEach(function (r) { body.insertBefore(r, none); });
        var t = {roomamt: 0, extras: 0, total: 0, paid: 0, due: 0, billed: 0};
        rows.forEach(function (r) {
            var ok = shown.indexOf(r) > -1;
            r.style.display = ok ? '' : 'none';
            if (ok) Object.keys(t).forEach(function (k) { t[k] += +r.dataset[k]; });
        });
        none.style.display = shown.length ? 'none' : '';
        var n = shown.length, filtered = n !== rows.length;
        $('auCount').textContent = n + (n === 1 ? ' guest' : ' guests') + (filtered ? ' of ' + rows.length : '');
        $('auTotLabel').textContent = filtered ? 'Total of the guests shown' : 'Total';
        $('auTotCount').textContent = '· ' + n + (n === 1 ? ' guest' : ' guests');
        Object.keys(t).forEach(function (k) { document.querySelector('#auTotals [data-t="' + k + '"]').textContent = money(t[k]); });
        var due = document.querySelector('#auTotals [data-t="due"]'); due.className = 'r num ' + (t.due > 0.004 ? 'au-diff-bad' : '');
        var any = st.f !== 'all' || st.q || st.b || st.fl !== '' || st.co || st.s || st.d || st.due;
        $('auClear').style.display = any ? '' : 'none';
        document.querySelectorAll('#auGuests th.sortable').forEach(function (th) {
            var on = th.dataset.sort === st.sort, i = th.querySelector('i');
            th.classList.toggle('on', on);
            i.className = 'bi ' + (!on ? 'bi-chevron-expand' : (st.dir > 0 ? 'bi-sort-up' : 'bi-sort-down'));
        });
        $('auSortBar').style.display = st.sort ? '' : 'none';
        if (st.sort) $('auSortTxt').textContent = 'Sorted by ' + document.querySelector('#auGuests th[data-sort="' + st.sort + '"]').textContent.toLowerCase() + ', ' + (st.dir > 0 ? 'low to high' : 'high to low');
    }
    // floors that exist in the chosen building only
    function floorOptions() {
        var sel = $('auFloor'), keep = {};
        rows.forEach(function (r) { if (!st.b || r.dataset.b === st.b) keep[r.dataset.fl] = 1; });
        Array.prototype.forEach.call(sel.options, function (o) { if (o.value !== '') { o.hidden = !keep[o.value]; o.disabled = !keep[o.value]; } });
        if (st.fl !== '' && !keep[st.fl]) { st.fl = ''; sel.value = ''; }
    }
    [['auBuilding', 'b'], ['auFloor', 'fl'], ['auCompany', 'co'], ['auState', 's'], ['auDays', 'd'], ['auDue', 'due']].forEach(function (p) {
        $(p[0]).addEventListener('change', function () { st[p[1]] = this.value; if (p[1] === 'b') floorOptions(); render(); });
    });
    document.querySelectorAll('#auSeg button').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('#auSeg button').forEach(function (x) { x.classList.remove('on'); });
            b.classList.add('on'); st.f = b.dataset.f; render();
        });
    });
    $('auQ').addEventListener('input', function () { st.q = this.value.trim().toLowerCase(); render(); });
    $('auClear').addEventListener('click', function () {
        st.f = 'all'; st.q = st.b = st.fl = st.co = st.s = st.d = st.due = '';
        ['auBuilding', 'auFloor', 'auCompany', 'auState', 'auDays', 'auDue'].forEach(function (id) { $(id).value = ''; });
        $('auQ').value = '';
        document.querySelectorAll('#auSeg button').forEach(function (x) { x.classList.toggle('on', x.dataset.f === 'all'); });
        floorOptions(); render();
    });
    // sorting: first click low to high, second high to low, third back to the original order
    document.querySelectorAll('#auGuests th.sortable').forEach(function (th) {
        th.addEventListener('click', function () {
            var k = th.dataset.sort;
            if (st.sort !== k) { st.sort = k; st.dir = 1; } else if (st.dir === 1) { st.dir = -1; } else { st.sort = ''; st.dir = 1; }
            render();
        });
    });
    $('auSortClear').addEventListener('click', function () { st.sort = ''; st.dir = 1; render(); });
    floorOptions(); render();

    // history / note / compare
    document.querySelectorAll('#auMoreTabs button').forEach(function (b) {
        b.addEventListener('click', function () {
            document.querySelectorAll('#auMoreTabs button').forEach(function (x) { x.classList.toggle('on', x === b); });
            document.querySelectorAll('[data-pane]').forEach(function (p) { p.style.display = p.dataset.pane === b.dataset.p ? '' : 'none'; });
        });
    });
    var btn = $('auCompareBtn'), out = $('auCompareBody');
    btn.addEventListener('click', function () {
        btn.disabled = true; out.innerHTML = '<div class="cs-muted"><span class="spinner-border spinner-border-sm me-2"></span>Comparing with the live data…</div>';
        fetch(btn.dataset.url, {headers: {'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
            .then(function (r) { if (!r.ok) throw new Error(); return r.text(); })
            .then(function (h) { out.innerHTML = h; btn.innerHTML = '<i class="bi bi-arrow-clockwise"></i>Compare again'; })
            .catch(function () { out.innerHTML = '<div style="color:#B91C1C">Could not compare. Try again.</div>'; })
            .finally(function () { btn.disabled = false; });
    });
});
</script>
@endsection
