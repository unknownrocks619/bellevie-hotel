@extends('layouts.admin')
@section('page-title', 'Daily Sheet report')
@include('admin.sheet._select2-assets')
@section('content')
@php
    use App\Models\Sheet\Stay;
    use App\Services\Sheet\DailySheetReport as Report;
    $money = fn ($v) => ($v < -0.004 ? '−' : '') . $currency . number_format(abs((float) $v), 2);
    $me = auth()->user();
    $canGuest = $me->canRoute('admin.sheet.index');
    $canCompany = $me->canRoute('admin.sheet.companies.show');
@endphp

<div class="ax dsr">
@include('admin.analytics._tabs', ['axTabs' => false])

<form method="GET" action="{{ route('admin.analytics.daily-sheet') }}" class="ax-card dsr-form" id="dsrForm">
    <input type="hidden" name="run" value="1">
    <div class="ax-card-body pt-3">
        @if($problems->isNotEmpty())
            <div class="alert alert-danger py-2" role="alert">@foreach($problems->all() as $m)<div>{{ $m }}</div>@endforeach</div>
        @endif

        <div class="row g-3">
            <div class="col-6 col-md-3 col-xl-2">
                <label class="dsr-l" for="dsrFrom">From</label>
                <input type="date" class="form-control" id="dsrFrom" name="from" value="{{ $f['from'] }}" required>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="dsr-l" for="dsrTo">To</label>
                <input type="date" class="form-control" id="dsrTo" name="to" value="{{ $f['to'] }}" required>
            </div>
            <div class="col-md-6 col-xl-3">
                <label class="dsr-l" for="dsrBasis">The dates mean</label>
                <select class="form-select" id="dsrBasis" name="basis">
                    <option value="" @selected($f['basis'] === '')>All</option>
                    @foreach(Report::BASES as $k => $l)<option value="{{ $k }}" @selected($f['basis'] === $k)>{{ $l }}</option>@endforeach
                </select>
            </div>
            <div class="col-xl-5">
                <label class="dsr-l" for="dsrCompanies">Guests of</label>
                <select class="form-select dsr-multi" id="dsrCompanies" name="companies[]" multiple data-placeholder="Everyone: companies and individuals">
                    <option value="individual" @selected(in_array('individual', $f['companies'], true))>Individual guests (no company)</option>
                    <option value="companies" @selected(in_array('companies', $f['companies'], true))>Every company</option>
                    <optgroup label="Companies">
                        @foreach($options['companies'] as $c)<option value="{{ $c->id }}" @selected(in_array((string) $c->id, $f['companies'], true))>{{ $c->name }}</option>@endforeach
                    </optgroup>
                </select>
            </div>
        </div>

        <div class="row g-3 mt-0">
            <fieldset class="col-lg-5">
                <legend class="dsr-l">Stay <small>(none ticked: in house and checked out)</small></legend>
                <div class="dsr-chips">
                    @foreach(Stay::STATUS_LABELS as $k => $l)
                        <input type="checkbox" class="btn-check" id="dsrStay_{{ $k }}" name="stay[]" value="{{ $k }}" @checked(in_array($k, $f['stay'], true)) autocomplete="off">
                        <label class="dsr-chip" for="dsrStay_{{ $k }}">{{ $l }}</label>
                    @endforeach
                </div>
            </fieldset>
            <fieldset class="col-lg-7">
                <legend class="dsr-l">Rooms status</legend>
                <div class="dsr-chips">
                    @foreach($options['roomStatuses'] as $value => $st)
                        <input type="checkbox" class="btn-check" id="dsrRoom_{{ $value }}" name="room_status[]" value="{{ $value }}" @checked(in_array((string) $value, $f['room_status'], true)) autocomplete="off">
                        <label class="dsr-chip" for="dsrRoom_{{ $value }}"><i style="background:{{ $st->color }}"></i>{{ $st->name }}</label>
                    @endforeach
                </div>
            </fieldset>
            <fieldset class="col-lg-5">
                <legend class="dsr-l">Payment status</legend>
                <div class="dsr-chips">
                    @foreach($options['payStatuses'] as $value => $st)
                        <input type="checkbox" class="btn-check" id="dsrPay_{{ $value }}" name="pay_status[]" value="{{ $value }}" @checked(in_array((string) $value, $f['pay_status'], true)) autocomplete="off">
                        <label class="dsr-chip" for="dsrPay_{{ $value }}"><i style="background:{{ $st->color }}"></i>{{ $st->name }}</label>
                    @endforeach
                </div>
            </fieldset>
            <fieldset class="col-lg-7">
                <legend class="dsr-l">Building</legend>
                <div class="dsr-chips">
                    @foreach($options['buildings'] as $b)
                        <input type="checkbox" class="btn-check" id="dsrB_{{ $b->id }}" name="building[]" value="{{ $b->id }}" @checked(in_array((string) $b->id, $f['building'], true)) autocomplete="off">
                        <label class="dsr-chip" for="dsrB_{{ $b->id }}">{{ $b->tabLabel() }}</label>
                    @endforeach
                </div>
            </fieldset>
        </div>

        <div class="row g-3 mt-0">
            @foreach([['balance', 'Balance', Report::BALANCES, 'Any balance'], ['invoiced', 'Invoiced', Report::INVOICED, 'All'], ['extras', 'Extras', Report::EXTRAS, 'All'], ['method', 'Paid by', $options['methods'], 'Any method']] as [$name, $label, $choices, $any])
                <div class="col-6 col-md-3">
                    <label class="dsr-l" for="dsr_{{ $name }}">{{ $label }}</label>
                    <select class="form-select" id="dsr_{{ $name }}" name="{{ $name }}">
                        <option value="">{{ $any }}</option>
                        @foreach($choices as $k => $l)<option value="{{ $k }}" @selected($f[$name] === (string) $k)>{{ $l }}</option>@endforeach
                    </select>
                </div>
            @endforeach
            <div class="col-md-6 col-xl-4">
                <label class="dsr-l" for="dsrTags">Room tag</label>
                <select class="form-select dsr-multi" id="dsrTags" name="tag[]" multiple data-placeholder="Any room">
                    @foreach($options['tags'] as $t)<option value="{{ $t->id }}" @selected(in_array((string) $t->id, $f['tag'], true))>{{ $t->name }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="dsr-l" for="dsrRateMin">Daily rate from</label>
                <input type="number" step="any" min="0" class="form-control" id="dsrRateMin" name="rate_min" value="{{ $f['rate_min'] }}">
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="dsr-l" for="dsrRateMax">Daily rate to</label>
                <input type="number" step="any" min="0" class="form-control" id="dsrRateMax" name="rate_max" value="{{ $f['rate_max'] }}">
            </div>
            <div class="col-xl-4">
                <label class="dsr-l" for="dsrQ">Search</label>
                <input type="search" class="form-control" id="dsrQ" name="q" value="{{ $f['q'] }}" maxlength="80" placeholder="Guest, room, facture or company">
            </div>
        </div>

        <div class="dsr-foot">
            <div class="form-check form-switch m-0">
                <input class="form-check-input" type="checkbox" role="switch" id="dsrInsightsBox" name="insights" value="1" @checked($f['insights'])>
                <label class="form-check-label" for="dsrInsightsBox">Display insights <small>charts and breakdowns with the list</small></label>
            </div>
            <div class="d-flex gap-2">
                <a href="{{ route('admin.analytics.daily-sheet') }}" class="btn btn-outline-secondary">Clear</a>
                <button class="btn text-white" style="background:#C9A227;border:none;"><i class="bi bi-search me-1"></i>Generate report</button>
            </div>
        </div>
    </div>
</form>

@if($rows !== null)
<div id="dsr-results">
    @if($insights)
        @include('admin.analytics._daily-sheet-insights')
    @endif

    <div class="ax-card dsr-list">
        <div class="ax-card-head">
            <div>
                <div class="ax-card-title">{{ number_format($totals['stays']) }} {{ Str::plural('stay', $totals['stays']) }} · {{ number_format($totals['guests']) }} {{ Str::plural('guest', $totals['guests']) }}</div>
                <div class="ax-card-sub">
                    {{ \Illuminate\Support\Carbon::parse($f['from'])->format('d M Y') }} to {{ \Illuminate\Support\Carbon::parse($f['to'])->format('d M Y') }} ·
                    @if(in_array($f['basis'], ['', 'stayed'], true)) days and billed are counted inside these dates, up to today.
                    @else {{ mb_strtolower(Report::BASES[$f['basis']]) }}; whole stays are counted, up to today. @endif
                    Paid and due are each stay’s balance today.
                </div>
            </div>
            @if($rows->isNotEmpty() && $me->canRoute('admin.analytics.daily-sheet.csv'))
                <a class="btn btn-sm btn-outline-secondary text-nowrap" href="{{ route('admin.analytics.daily-sheet.csv', request()->except('page')) }}"><i class="bi bi-download me-1" aria-hidden="true"></i>Download CSV</a>
            @endif
        </div>
        @if($rows->isEmpty())
            <div class="ax-empty"><i class="bi bi-inbox"></i>No stay matches these filters.</div>
        @else
            @php
                $head = function (string $key, string $label, string $class = '') use ($f) {
                    $on = $f['sort'] === $key;
                    $dir = $on ? ($f['dir'] === 'asc' ? 'desc' : 'asc') : Report::SORTS[$key];
                    $url = request()->fullUrlWithQuery(['sort' => $key, 'dir' => $dir, 'page' => null]);
                    $arrow = $on ? '<i class="bi bi-caret-' . ($f['dir'] === 'asc' ? 'up' : 'down') . '-fill" aria-hidden="true"></i>' : '';

                    return '<th class="' . $class . '"' . ($on ? ' aria-sort="' . ($f['dir'] === 'asc' ? 'ascending' : 'descending') . '"' : '') . '><a href="' . e($url) . '">' . e($label) . ' ' . $arrow . '</a></th>';
                };
            @endphp
            <div class="dsr-scroll mt-2" id="dsrScroll">
                <table class="ax-table dsr-table">
                    <thead>
                        <tr>
                            {!! $head('guest', 'Guest') !!}{!! $head('company', 'Company') !!}{!! $head('room', 'Room') !!}{!! $head('arrival', 'Stay') !!}
                            {!! $head('days', 'Days', 'num') !!}{!! $head('rate', 'Rate', 'num') !!}{!! $head('charge', 'Room', 'num') !!}{!! $head('extras', 'Extras', 'num') !!}
                            {!! $head('billed', 'Billed', 'num') !!}{!! $head('paid', 'Paid', 'num') !!}{!! $head('due', 'Due', 'num') !!}<th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $r)
                            @php $s = $r['stay']; $out = $s->checked_out_on ?? $s->planned_departure; $due = $r['fig']['due']; @endphp
                            <tr>
                                <td>
                                    @if($canGuest)<a class="dsr-link" href="{{ route('admin.sheet.index', ['open' => $s->id]) }}">{{ $s->displayName() }}</a>@else{{ $s->displayName() }}@endif
                                    @if($s->people->isNotEmpty())<div class="dsr-sub">with {{ $s->people->pluck('name')->implode(', ') }}</div>@endif
                                </td>
                                <td>
                                    @if(!$s->company)<span class="dsr-sub">Individual</span>
                                    @elseif($canCompany)<a class="dsr-link" href="{{ route('admin.sheet.companies.show', $s->company) }}">{{ $s->company->name }}</a>
                                    @else{{ $s->company->name }}@endif
                                </td>
                                <td class="text-nowrap">{{ $s->room->building->tabLabel() }} {{ $s->room->number }}</td>
                                <td class="text-nowrap">
                                    {{ $s->arrival_date->format('d/m/y') }} → {{ $out?->format('d/m/y') ?? 'open' }}
                                    @if($s->status !== 'checked_out')<div class="dsr-sub">{{ Stay::STATUS_LABELS[$s->status] ?? $s->status }}</div>@endif
                                </td>
                                <td class="num">{{ $r['p']['days'] }}</td>
                                <td class="num">{{ $money($s->rate) }}</td>
                                <td class="num">{{ $money($r['p']['room']) }}</td>
                                <td class="num" title="Restaurant {{ $money($r['p']['resto']) }} · Laundry {{ $money($r['p']['laundry']) }} · Other {{ $money($r['p']['other']) }}">{{ $money($r['p']['charges']) }}</td>
                                <td class="num fw-semibold">{{ $money($r['p']['total']) }}</td>
                                <td class="num">{{ $money($r['fig']['paid']) }}</td>
                                <td class="num fw-semibold {{ $due > 0.004 ? 'dsr-due' : ($due < -0.004 ? 'dsr-credit' : '') }}">{{ $money($due) }}</td>
                                <td>
                                    <div class="d-flex flex-column align-items-start gap-1">{{-- stacked: side by side they pushed the table past its card --}}
                                        @if($r['room'])<span class="ax-chip" title="Rooms status: {{ $r['room']->name }}"><i class="dot" style="background:{{ $r['room']->color }}"></i><span>{{ $r['room']->name }}</span></span>@endif
                                        @if($r['pay'])<span class="ax-chip" title="Payment status: {{ $r['pay']->name }}"><i class="dot" style="background:{{ $r['pay']->color }}"></i><span>{{ $r['pay']->name }}</span></span>@endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="4">Total of all {{ number_format($totals['stays']) }}</td>
                            <td class="num">{{ number_format($totals['days']) }}</td>
                            <td></td>
                            <td class="num">{{ $money($totals['room']) }}</td>
                            <td class="num">{{ $money($totals['extras']) }}</td>
                            <td class="num">{{ $money($totals['billed']) }}</td>
                            <td class="num">{{ $money($totals['paid']) }}</td>
                            <td class="num">{{ $money($totals['due']) }}</td>
                            <td>@if($totals['credit'] > 0.004)<span class="dsr-sub">after {{ $money($totals['credit']) }} credit</span>@endif</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            @if($rows->hasPages())<div class="px-3 py-2">{{ $rows->links() }}</div>@endif
        @endif
    </div>
</div>
@endif
</div>
@endsection

@push('page_styles')
<style>
    .dsr-l { font-size:.76rem; font-weight:600; color:#4B5563; margin:0 0 .3rem; float:none; width:auto; display:block; }
    .dsr-l small { font-weight:400; color:var(--faint); }
    .dsr-form .form-control, .dsr-form .form-select { font-size:.86rem; border-color:#d5dae1; border-radius:8px; }
    .dsr-form .form-control:focus, .dsr-form .form-select:focus { border-color:var(--gold); box-shadow:0 0 0 3px rgba(201,162,39,.18); }
    .dsr-form fieldset { border:0; margin-bottom:0; min-width:0; }
    .dsr-chips { display:flex; flex-wrap:wrap; gap:.35rem; }
    .dsr-chip { display:inline-flex; align-items:center; gap:.4rem; padding:.3rem .7rem; border:1px solid #d5dae1; border-radius:999px; font-size:.78rem; font-weight:500; color:var(--ink); background:#fff; cursor:pointer; user-select:none; }
    .dsr-chip i { width:8px; height:8px; border-radius:50%; flex:none; }
    .dsr-chip:hover { border-color:var(--gold); }
    .btn-check:checked + .dsr-chip { background:var(--ink); border-color:var(--ink); color:#fff; }
    .btn-check:focus-visible + .dsr-chip { outline:2px solid var(--gold); outline-offset:2px; }
    .dsr-foot { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.75rem; margin-top:1.1rem; padding-top:1rem; border-top:1px solid var(--line); }
    .dsr-foot .form-check-label { font-size:.86rem; font-weight:600; color:var(--ink); }
    .dsr-foot .form-check-label small { font-weight:400; color:var(--muted); margin-left:.35rem; }
    .dsr .select2-container { width:100% !important; }
    .dsr .select2-container--default .select2-selection--multiple { border:1px solid #d5dae1; border-radius:8px; min-height:38px; font-size:.84rem; }
    .dsr .select2-container--default.select2-container--focus .select2-selection--multiple { border-color:var(--gold); box-shadow:0 0 0 3px rgba(201,162,39,.18); }
    .dsr .ax-kpi-v { font-size:clamp(1.05rem, 1.45vw, 1.5rem); overflow-wrap:anywhere; }
    /* .dsr first: the shared .ax-table rules come later in the page and would win otherwise */
    .dsr .dsr-table { font-size:.79rem; }
    .dsr .dsr-table th { white-space:nowrap; font-size:.68rem; letter-spacing:.02em; }
    .dsr .dsr-table th a { color:inherit; text-decoration:none; }
    .dsr .dsr-table th a:hover { color:var(--ink); }
    .dsr .dsr-table th, .dsr .dsr-table td { padding-left:.3rem; padding-right:.3rem; vertical-align:top; }
    .dsr .dsr-table th:first-child, .dsr .dsr-table td:first-child { padding-left:1.1rem; }
    .dsr .dsr-table th:last-child, .dsr .dsr-table td:last-child { padding-right:.9rem; }
    .dsr .dsr-table .num { text-align:right; white-space:nowrap; }
    /* The column names stay put under the page header's breadcrumb row. A table that fits its card does it with sticky alone
       (overflow:clip keeps the card from trapping it). A wider one must scroll sideways, where sticky cannot reach the page,
       so the script below slides the names down instead. */
    .dsr .dsr-list { overflow:clip; }
    .dsr-scroll { overflow-x:auto; }
    .dsr-scroll.is-fit { overflow:visible; }
    .dsr .dsr-table thead th { position:relative; transform:translateY(var(--dsr-slide, 0px)); z-index:2; background:#fff !important; border-bottom:0; box-shadow:inset 0 -1px 0 var(--line); }
    .dsr .dsr-scroll.is-fit thead th { position:sticky; top:calc(var(--topbar-h) + var(--ph-nav-h)); transform:none; }
    .dsr .dsr-table tfoot td { font-weight:700; border-top:2px solid var(--line); border-bottom:0; background:#fafafa; }
    .dsr .dsr-table .ax-chip { font-size:.66rem; padding:.1rem .4rem; gap:.25rem; max-width:7rem; }
    .dsr .dsr-table .ax-chip span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; min-width:0; }
    .dsr-link { color:var(--ink); font-weight:600; text-decoration:none; }
    .dsr-link:hover { color:#8a6d12; text-decoration:underline; }
    .dsr-sub { font-size:.74rem; color:var(--muted); font-weight:400; }
    .dsr-due { color:#b91c1c; }
    .dsr-credit { color:#1d4ed8; }
</style>
@endpush

@push('page_script')
<script>
    (function () {
        var box = document.getElementById('dsrScroll');
        if (!box || !window.ResizeObserver) return;
        var table = box.querySelector('table');
        var nav = document.querySelector('.ph-nav');
        var slide = function () {
            var y = 0;
            if (!box.classList.contains('is-fit') && nav) {
                var t = table.getBoundingClientRect();
                var room = t.height - table.tHead.offsetHeight - (table.tFoot ? table.tFoot.offsetHeight : 0);   // never past the last row
                y = Math.max(0, Math.min(nav.getBoundingClientRect().bottom - t.top, room));
            }
            table.style.setProperty('--dsr-slide', y + 'px');
        };
        var fit = function () {
            box.classList.toggle('is-fit', table.offsetWidth <= box.clientWidth + 1);
            slide();
        };
        var watch = new ResizeObserver(fit);
        watch.observe(box);
        watch.observe(table);
        window.addEventListener('scroll', slide, { passive: true });
        fit();
    })();
    if (window.jQuery && jQuery.fn.select2) {
        jQuery('.dsr-multi').each(function () {
            jQuery(this).select2({ placeholder: this.dataset.placeholder, width: '100%', closeOnSelect: false });
        });
    }
</script>
@endpush
