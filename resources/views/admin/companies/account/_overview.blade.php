{{-- Overview tab: where the client is in the lifecycle, collation, revenue, stays and invoices; account health and the tax certificate on the right. --}}
@if(!empty($lifecycle))
<section class="fx-card">
    <div class="fx-h"><h2><i class="bi bi-diagram-3"></i>Where this client is</h2><span class="fx-small fx-muted">The client lifecycle, from what the system has recorded. Click a step.</span></div>
    <div class="ac-life">
        @foreach($lifecycle as $g)
            <div class="g" style="flex-grow:{{ count($g['steps']) }};">
                <div class="ac-grp {{ $g['tone'] }}">{{ $g['title'] }}</div>
                <div class="ac-steps" style="--n:{{ count($g['steps']) }};">
                    @foreach($g['steps'] as $s)
                        <a class="ac-step {{ $s['state'] }}" href="{{ route('admin.companies.edit', array_filter(['company' => $company, 'tab' => $s['tab'], 'type' => $s['type']])) }}">
                            <span class="n">@if($s['state'] === 'done')<i class="bi bi-check2"></i>@elseif($s['state'] === 'warn')!@else{{ $s['n'] }}@endif</span>
                            <span class="t">{{ $s['title'] }}</span><small>{{ $s['sub'] }}</small>
                        </a>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
</section>
@endif

<div class="fx-grid">
    <div style="min-width:0;">
        @php $s = $i['status']; @endphp
        @if($s)
            @php $map = ['ok' => ['ok', 'bi-check-circle', 'Collation up to date'], 'due' => ['due', 'bi-hourglass-split', 'Collated invoice due'], 'overdue' => ['overdue', 'bi-exclamation-octagon', 'Collated invoice overdue']][$s['state']]; @endphp
            <div class="fx-alert {{ $map[0] }} mb-3">
                <i class="bi {{ $map[1] }} i"></i>
                <div style="flex:1;min-width:0;"><b>{{ $map[2] }}</b>
                    <div class="fx-small">@if($s['count']){{ $s['count'] }} {{ \Illuminate\Support\Str::plural('stay', $s['count']) }} up to {{ $s['to']->format('M Y') }} not collated @if($s['due']) · due {{ $s['due']->format('d M Y') }}@endif @else Nothing waiting up to {{ $s['to']->format('M Y') }}.@endif</div>
                    @if($i['last_collated'])<div class="fx-small mt-1">Last: {{ $i['last_collated']->number }} ({{ $i['last_collated']->period_from?->format('M Y') }}–{{ $i['last_collated']->period_to?->format('M Y') }})@if($i['last_collated']->normalisee_number) · Normalisée {{ $i['last_collated']->normalisee_number }}@endif</div>@endif
                </div>
                @if($s['count'])@canroute('admin.invoices.collate')<a href="{{ route('admin.invoices.index', ['collate' => $company->id]) }}" class="fx-btn sm">Collate now</a>@endcanroute @endif
            </div>
        @endif

        <section class="fx-card">
            <div class="fx-h"><h2><i class="bi bi-graph-up"></i>Insights</h2><span class="fx-small fx-muted">{{ now()->format('Y') }}</span></div>
            @php $max = max(1, $i['chart']->max('value')); @endphp
            <div class="fx-b">
                <div class="fx-small fx-muted mb-1">Revenue by month (check-out)</div>
                <div class="fx-bars">
                    @foreach($i['chart'] as $bar)
                        <div class="fx-bar {{ $bar['value'] ? '' : 'zero' }}" title="{{ $bar['label'] }}: {{ $fmt($bar['value']) }}"><div class="col" style="height:{{ max(3, round($bar['value'] / $max * 100)) }}%;"></div><div class="k">{{ $bar['label'] }}</div></div>
                    @endforeach
                </div>
            </div>
        </section>

        @if($i['queued']->isNotEmpty())
        <section class="fx-card">
            <div class="fx-h"><h2><i class="bi bi-inboxes"></i>In the collation queue</h2><span class="fx-small fx-muted">{{ $i['queued']->count() }}</span></div>
            @foreach($i['queued'] as $b)
                <a href="{{ route('admin.bookings.show', $b) }}" class="d-flex justify-content-between gap-2 px-3 py-2 text-decoration-none text-reset" style="border-bottom:1px solid var(--line);">
                    <span><b>{{ $b->booking_reference }}</b> <span class="fx-small fx-muted">· {{ $b->guest_name }} · out {{ $b->check_out->format('d M') }}</span></span>
                    <span class="fx-small fw-semibold">{{ $fmt($b->due_amount) }}</span>
                </a>
            @endforeach
        </section>
        @endif

        <section class="fx-card">
            <div class="fx-h"><h2><i class="bi bi-receipt"></i>Recent invoices</h2>@canroute('admin.invoices.index')<a href="{{ route('admin.invoices.index', ['company' => $company->id]) }}" class="fx-btn sm">All</a>@endcanroute</div>
            @forelse($i['invoices'] as $inv)
                @php $ts = $inv->typeStyle(); @endphp
                <div class="d-flex justify-content-between align-items-center gap-2 px-3 py-2" style="border-bottom:1px solid var(--line);">
                    <div style="min-width:0;"><span class="fw-semibold">{{ $inv->displayNumber() }}</span> <span class="fx-pill ms-1" style="background:{{ $ts['bg'] }};color:{{ $ts['fg'] }};">{{ $ts['label'] }}</span>
                        <div class="fx-small fx-muted">{{ $inv->issue_date?->format('d M Y') }}@if($inv->booking) · {{ $inv->booking->booking_reference }}@endif @if($inv->normalisee_number && $inv->number) · Normalisée {{ $inv->normalisee_number }}@endif</div></div>
                    <span class="fx-small fw-semibold">{{ $fmt($inv->total) }}</span>
                </div>
            @empty
                <div class="fx-b fx-small fx-muted">No invoices yet.</div>
            @endforelse
        </section>

        <section class="fx-card">
            <div class="fx-h"><h2><i class="bi bi-calendar-check"></i>Recent stays</h2><a href="{{ route('admin.companies.edit', ['company' => $company, 'tab' => 'timeline', 'type' => 'stay']) }}" class="fx-btn sm">All stays</a></div>
            @forelse($i['recent'] as $r)
                @php $url = $me->canRoute($r['route']) ? route($r['route'], $r['param']) : null; $tag = $url ? 'a' : 'div'; @endphp
                <{{ $tag }} @if($url) href="{{ $url }}" @endif class="d-flex justify-content-between gap-2 px-3 py-2 text-decoration-none text-reset" style="border-bottom:1px solid var(--line);">
                    <span style="min-width:0;"><b>{{ $r['label'] }}</b> <span class="fx-small fx-muted">· {{ $r['who'] }} · {{ $r['from']->format('d M') }}–{{ $r['to']->format('d M') }}</span></span>
                    <span class="fx-small {{ $r['owed'] > 0.009 ? '' : 'fx-up' }}" @if($r['owed'] > 0.009) style="color:#B45309;" @endif>{{ $r['owed'] > 0.009 ? $fmt($r['owed']) . ' due' : 'Paid' }}</span>
                </{{ $tag }}>
            @empty
                <div class="fx-b fx-small fx-muted">No stays billed to this company yet.</div>
            @endforelse
        </section>
    </div>

    <div style="min-width:0;">
        @php [$finLabel, $finFg, $finBg] = $company->financialStyle(); @endphp
        <section class="fx-card">
            <div class="fx-h"><h2><i class="bi bi-heart-pulse"></i>Account health</h2><span class="fx-pill" style="background:{{ $finBg }};color:{{ $finFg }};"><i class="d"></i>{{ $finLabel }}</span></div>
            <div class="fx-b">
                @canroute('admin.companies.financial-status')
                    <form method="POST" action="{{ route('admin.companies.financial-status', $company) }}">@csrf @method('PATCH')
                        <label class="fx-small fx-muted d-block mb-1" for="coFin">Client financial status</label>
                        <div class="d-flex gap-2">
                            <select name="financial_status" id="coFin" class="ac-sel flex-grow-1">
                                @foreach(\App\Models\Company::FINANCIAL_STATUSES as $k => $f)<option value="{{ $k }}" @selected($company->financial_status === $k)>{{ $f['label'] }}</option>@endforeach
                            </select>
                            <button class="fx-btn sm">Save</button>
                        </div>
                    </form>
                    @if($company->financial_status === 'ok' && ($s['state'] ?? null) === 'overdue')
                        <div class="ac-note mt-2"><i class="bi bi-exclamation-triangle" style="color:#B45309;"></i> A collated invoice is overdue: consider "Minor delay".</div>
                    @endif
                @else
                    <div class="fx-small fx-muted">Set by staff who have the "Set client financial status" permission.</div>
                @endcanroute
            </div>
        </section>

        @php
            $certs = $company->documents()->reorder()->latest('id')->get();
            $cert = $company->taxDocument();
            $block = $company->tax_exempt ? $company->taxExemptionBlocker() : null;
        @endphp
        <section class="fx-card">
            <div class="fx-h"><h2><i class="bi bi-patch-check"></i>{{ $taxLabel }} exemption certificate</h2>
                @if($company->tax_exempt && !$block)<span class="fx-small" style="color:#15803D;"><i class="bi bi-check-circle-fill"></i> In order</span>
                @elseif($company->tax_exempt)<span class="fx-small" style="color:#B45309;"><i class="bi bi-exclamation-triangle-fill"></i> Not yet usable</span>
                @else<span class="fx-small fx-muted">Not exempt</span>@endif
            </div>
            <div class="fx-b">
                @if($block)<div class="fx-small mb-2" style="color:#B45309;">{{ $block }}</div>@endif
                @forelse($certs as $d)
                    @php [$dl, $df, $db] = $d->statusStyle(); @endphp
                    <div class="d-flex align-items-center justify-content-between gap-2 py-1">
                        @if($me->canRoute('admin.documents.show'))<a href="{{ route('admin.documents.show', $d) }}" class="text-decoration-none fw-semibold fx-small">{{ $d->title }}</a>@else<span class="fx-small fw-semibold">{{ $d->title }}</span>@endif
                        <span class="fx-small" style="color:{{ $df }};background:{{ $db }};border-radius:20px;padding:1px 8px;">{{ $d->current_version_id ? $dl : 'No PDF yet' }}</span>
                    </div>
                @empty
                    <div class="fx-small fx-muted">No certificate yet.</div>
                @endforelse
                @if(!$cert && $me->canRoute('admin.companies.tax-document') && $me->canRoute('admin.documents.store'))
                    <form method="POST" action="{{ route('admin.companies.tax-document', $company) }}" class="mt-2">@csrf
                        <button class="fx-btn sm gold"><i class="bi bi-upload"></i>Add the certificate</button>
                        <div class="fx-small fx-muted mt-1">Creates the document; then upload its PDF on the next page.</div></form>
                @endif
            </div>
        </section>
    </div>
</div>
