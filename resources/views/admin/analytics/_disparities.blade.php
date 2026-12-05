{{-- Super admin: proforma vs actual invoice. Not limited by the report's date range. --}}
@php
    $m = fn ($v) => $currency . number_format((float) $v, 2);
    $signed = fn ($v) => ((float) $v > 0 ? '+' : '−') . $currency . number_format(abs((float) $v), 2);
    $chart = $disparities['chart']->map(fn ($d) => [
        'label' => $d->lead->reference ?? $d->invoice_numbers,
        'quoted' => (float) $d->quoted_total,
        'invoiced' => (float) $d->invoiced_total,
        'status' => \App\Models\InvoiceDisparity::STATUSES[$d->status]['label'],
    ])->values();
@endphp
<div class="ax-card" id="disparities">
    <div class="ax-card-head">
        <div><div class="ax-card-title">Proforma vs invoice</div><div class="ax-card-sub">Deals invoiced differently from what was quoted. Only super admins see this.</div></div>
        @if($chart->isNotEmpty())<div class="ax-legend"><span><i style="background:#2a78d6"></i>Proforma</span><span><i style="background:#C9A227"></i>Invoiced</span></div>@endif
    </div>
    <div class="ax-card-body">
        <div class="row g-3 mb-3">
            @foreach([
                ['Open differences', $disparities['open'], 'waiting for you'],
                ['Invoiced above quote', $m($disparities['over']), 'open and resolved'],
                ['Invoiced below quote', $m($disparities['under']), 'open and resolved'],
            ] as [$label, $value, $foot])
                <div class="col-md-4"><div class="ax-kpi" style="padding-bottom:1rem;"><div class="ax-kpi-l">{{ $label }}</div><div class="ax-kpi-v">{{ $value }}</div><div class="ax-kpi-f">{{ $foot }}</div></div></div>
            @endforeach
        </div>
        @if($chart->isNotEmpty())
            <div class="ax-chart" style="height:240px;max-width:{{ max(320, $chart->count() * 130) }}px;"><canvas id="disparityChart" aria-label="Proforma and invoiced totals per lead" role="img"></canvas></div>
        @endif
    </div>
    <div class="ax-card-body p-0 table-responsive">
        <table class="ax-table">
            <thead><tr><th>Lead</th><th>Documents</th><th class="text-end">Proforma</th><th class="text-end">Invoiced</th><th class="text-end">Difference</th><th>What differs</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($disparities['latest'] as $d)
                @php $s = \App\Models\InvoiceDisparity::STATUSES[$d->status]; @endphp
                <tr>
                    <td>@if($d->lead && !$d->lead->trashed())<a href="{{ route('admin.leads.show', $d->lead) }}" class="fw-semibold" style="color:#8A6D12;">{{ $d->lead->reference }}</a>@endif<div style="font-size:.76rem;color:var(--faint);">{{ $d->lead->contact_name ?? '' }}</div></td>
                    <td style="font-size:.8rem;">{{ $d->proforma_number }}<div>{{ $d->invoice_numbers }}</div><div style="color:var(--faint);">{{ $d->created_at->format('d M Y') }}</div></td>
                    <td class="text-end text-nowrap">{{ $m($d->quoted_total) }}</td>
                    <td class="text-end text-nowrap">{{ $m($d->invoiced_total) }}</td>
                    <td class="text-end text-nowrap fw-semibold">{{ abs((float) $d->difference) < 0.05 ? 'Same total' : $signed($d->difference) }}</td>
                    <td style="font-size:.78rem;min-width:210px;">@foreach(collect($d->breakdown)->except('Total') as $label => [$q, $a])<div>{{ $label === 'Tax' ? \App\Models\Setting::vatLabel() : $label }}: {{ $m($q) }} → <b>{{ $m($a) }}</b></div>@endforeach</td>
                    <td style="max-width:220px;"><span class="ax-chip" style="background:{{ $s['bg'] }};color:{{ $s['color'] }};">{{ $s['label'] }}</span>
                        @if($d->note)<div style="font-size:.76rem;margin-top:.25rem;">{{ $d->note }}</div><div style="font-size:.72rem;color:var(--faint);">{{ $d->handler->name ?? '—' }}, {{ $d->handled_at?->format('d M Y') }}</div>@endif</td>
                    <td class="text-end text-nowrap">
                        @if($d->status === 'open')
                            <form method="POST" action="{{ route('admin.disparities.resolve', $d) }}" class="d-inline" data-note="Why is this difference fine?" data-title="Resolve difference" data-button="Mark resolved">@csrf<input type="hidden" name="note"><button class="btn btn-sm btn-outline-success">Resolve</button></form>
                            <form method="POST" action="{{ route('admin.disparities.reject', $d) }}" class="d-inline" data-note="Why is {{ $d->invoice_numbers }} rejected? It will be deleted and the booking unlocked." data-title="Reject invoice" data-button="Reject and delete invoice" data-danger="1">@csrf<input type="hidden" name="note"><button class="btn btn-sm btn-outline-danger">Reject</button></form>
                        @endif
                    </td>
                </tr>
            @empty<tr><td colspan="8" class="ax-empty">No differences between proformas and invoices.</td></tr>@endforelse
            </tbody>
        </table>
    </div>
</div>
@push('page_script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('form[data-note]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            appPopup({
                title: form.dataset.title, input: 'textarea', inputLabel: form.dataset.note, showCancelButton: true,
                confirmButtonText: form.dataset.button, confirmButtonColor: form.dataset.danger ? '#DC2626' : '#C9A227',
                inputValidator: function (v) { return v.trim() ? null : 'Write a short reason.'; }
            }).then(function (r) {
                if (!r.isConfirmed) return;
                form.querySelector('[name=note]').value = r.value.trim();
                form.submit();
            });
        });
    });

    var rows = @json($chart);
    if (!rows.length) return;
    var money = @json($currency), set = function (label, key, color) {
        return { label: label, data: rows.map(function (r) { return r[key]; }), backgroundColor: color, borderRadius: 4, borderSkipped: 'start', maxBarThickness: 40, categoryPercentage: .6, barPercentage: .95 };
    };
    new Chart(document.getElementById('disparityChart'), {
        type: 'bar',
        data: { labels: rows.map(function (r) { return r.label; }), datasets: [set('Proforma', 'quoted', '#2a78d6'), set('Invoiced', 'invoiced', '#C9A227')] },
        options: {
            interaction: { mode: 'index', intersect: false },
            plugins: { tooltip: { callbacks: {
                label: function (c) { return ' ' + c.dataset.label + ': ' + money + AX.nf.format(c.parsed.y); },
                footer: function (items) { var r = rows[items[0].dataIndex]; return 'Difference: ' + money + AX.nf.format(Math.round((r.invoiced - r.quoted) * 100) / 100) + ' · ' + r.status; }
            } } },
            scales: AX.axes({ money: money }),
        },
    });
});
</script>
@endpush
