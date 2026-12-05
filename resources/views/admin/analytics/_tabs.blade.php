{{-- Shared analytics chrome: styles, section tabs, chart helpers --}}
@once
<style>
    .ax { --gold:#C9A227; --gold-soft:#C9A2271f; --ink:#0D1B2A; --muted:#6b7280; --faint:#9ca3af; --line:#eceef2; --bg:#f6f7f9;
          --s-direct:#2a78d6; --s-organic:#eb6834; --s-social:#1baf7a; --s-referral:#eda100; --s-campaign:#e87ba4; --s-email:#008300; --s-paid:#6250d6;
          --good:#16a34a; --bad:#dc2626; --open:#2a78d6; }
    .ax, .ax * { font-family:'Inter',sans-serif; }
    .ax-head { display:flex; justify-content:space-between; align-items:flex-end; flex-wrap:wrap; gap:1rem; margin-bottom:1.25rem; }
    .ax-h1 { font-size:1.5rem; font-weight:700; color:var(--ink); letter-spacing:-.02em; margin:0; }
    .ax-h1-sub { color:var(--muted); font-size:.85rem; margin-top:.15rem; }
    .ax-nav { display:inline-flex; gap:.25rem; background:#fff; border:1px solid var(--line); border-radius:12px; padding:.25rem; margin-bottom:1.25rem; }
    .ax-nav a { padding:.45rem .9rem; border-radius:9px; font-size:.84rem; font-weight:500; color:var(--muted); text-decoration:none; display:flex; align-items:center; gap:.4rem; }
    .ax-nav a:hover { color:var(--ink); background:var(--bg); }
    .ax-nav a.on { background:var(--ink); color:#fff; }
    .ax-seg { display:inline-flex; background:#fff; border:1px solid var(--line); border-radius:10px; padding:3px; }
    .ax-seg a, .ax-seg button { border:0; background:none; padding:.35rem .75rem; font-size:.8rem; font-weight:500; color:var(--muted); border-radius:7px; text-decoration:none; cursor:pointer; white-space:nowrap; }
    .ax-seg a:hover, .ax-seg button:hover { color:var(--ink); }
    .ax-seg .on { background:var(--gold-soft); color:#8a6d12; font-weight:600; }
    .ax-range { display:flex; gap:.5rem; align-items:center; flex-wrap:wrap; }
    .ax-range input[type=date] { border:1px solid var(--line); border-radius:9px; padding:.3rem .5rem; font-size:.8rem; color:var(--ink); background:#fff; }
    .ax-btn { border:1px solid var(--line); background:#fff; border-radius:9px; padding:.32rem .8rem; font-size:.8rem; font-weight:500; color:var(--ink); }
    .ax-btn:hover { border-color:var(--gold); }
    .ax-card { background:#fff; border:1px solid var(--line); border-radius:14px; box-shadow:0 1px 2px rgba(16,24,40,.04); margin-bottom:1.25rem; overflow:hidden; }
    .ax-card-head { padding:1rem 1.25rem .25rem; display:flex; justify-content:space-between; align-items:flex-start; gap:1rem; flex-wrap:wrap; }
    .ax-card-title { font-weight:600; font-size:.95rem; color:var(--ink); }
    .ax-card-sub { font-size:.78rem; color:var(--faint); margin-top:.1rem; }
    .ax-card-body { padding:.75rem 1.25rem 1.25rem; }
    .ax-kpi { background:#fff; border:1px solid var(--line); border-radius:14px; padding:1rem 1.1rem .5rem; height:100%; display:flex; flex-direction:column; box-shadow:0 1px 2px rgba(16,24,40,.04); }
    .ax-kpi-l { font-size:.75rem; font-weight:500; color:var(--muted); display:flex; align-items:center; gap:.35rem; }
    .ax-kpi-v { font-size:1.65rem; font-weight:700; color:var(--ink); letter-spacing:-.02em; line-height:1.15; margin-top:.35rem; }
    .ax-kpi-f { font-size:.74rem; color:var(--faint); display:flex; align-items:center; gap:.4rem; flex-wrap:wrap; }
    .ax-kpi canvas { margin-top:auto; }
    .ax-delta { display:inline-flex; align-items:center; gap:.15rem; font-size:.72rem; font-weight:600; padding:.08rem .4rem; border-radius:20px; }
    .ax-delta.up { background:#16a34a14; color:#15803d; } .ax-delta.down { background:#dc262614; color:#b91c1c; } .ax-delta.flat { background:#f3f4f6; color:var(--muted); }
    .ax-live { display:inline-flex; align-items:center; gap:.45rem; font-size:.8rem; color:var(--ink); background:#fff; border:1px solid var(--line); border-radius:20px; padding:.3rem .75rem; }
    .ax-live i { width:8px; height:8px; border-radius:50%; background:var(--good); box-shadow:0 0 0 0 #16a34a66; animation:axpulse 2s infinite; }
    @keyframes axpulse { 70% { box-shadow:0 0 0 7px #16a34a00; } 100% { box-shadow:0 0 0 0 #16a34a00; } }
    .ax-bars { list-style:none; margin:0; padding:0; }
    .ax-bars li { padding:.45rem 0; }
    .ax-bars li + li { border-top:1px solid #f3f4f6; }
    .ax-bars .row1 { display:flex; justify-content:space-between; gap:1rem; font-size:.84rem; margin-bottom:.3rem; }
    .ax-bars .lbl { color:var(--ink); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; min-width:0; }
    .ax-bars .lbl a { color:inherit; text-decoration:none; } .ax-bars .lbl a:hover { color:#8a6d12; }
    .ax-bars .val { color:var(--ink); font-weight:600; white-space:nowrap; font-variant-numeric:tabular-nums; }
    .ax-bars .val small { color:var(--faint); font-weight:500; margin-left:.35rem; }
    .ax-bars .track { height:6px; background:#f3f4f6; border-radius:4px; overflow:hidden; }
    .ax-bars .fill { height:100%; border-radius:4px; background:var(--gold); }
    .ax-legend { display:flex; flex-wrap:wrap; gap:.4rem 1rem; font-size:.78rem; color:var(--muted); }
    .ax-legend span { display:inline-flex; align-items:center; gap:.35rem; }
    .ax-legend i { width:10px; height:10px; border-radius:3px; display:inline-block; }
    .ax-meter { display:flex; height:10px; border-radius:6px; overflow:hidden; gap:2px; background:#fff; }
    .ax-meter div { height:100%; }
    .ax-table { width:100%; font-size:.84rem; }
    .ax-table th { font-size:.72rem; font-weight:600; text-transform:uppercase; letter-spacing:.04em; color:var(--faint); padding:.5rem .75rem; border-bottom:1px solid var(--line); background:none !important; }
    .ax-table td { padding:.6rem .75rem; border-bottom:1px solid #f3f4f6; color:var(--ink); font-variant-numeric:tabular-nums; }
    .ax-table tr:last-child td { border-bottom:0; }
    .ax-table tbody tr:hover td { background:#fafafa; }
    .ax-chip { display:inline-flex; align-items:center; gap:.35rem; font-size:.75rem; font-weight:500; padding:.15rem .55rem; border-radius:20px; background:#f3f4f6; color:var(--ink); white-space:nowrap; }
    .ax-chip i.dot { width:7px; height:7px; border-radius:50%; }
    .ax-empty { color:var(--faint); text-align:center; font-size:.85rem; padding:2rem 1rem; }
    .ax-empty i { font-size:1.6rem; display:block; margin-bottom:.4rem; color:#d1d5db; }
    .ax-tip { background:#fffbeb; border:1px solid #fde68a; color:#92400e; border-radius:12px; padding:.75rem 1rem; font-size:.84rem; margin-bottom:1.25rem; }
    .ax-chart { position:relative; }
    .ax code { color:#8a6d12; background:var(--gold-soft); padding:.05rem .35rem; border-radius:5px; font-size:.78rem; }
</style>
@endonce

<div class="ax">
    <div class="ax-nav">
        @php $q = request()->only('range','from','to'); @endphp
        @canroute('admin.analytics.index')
        <a href="{{ route('admin.analytics.index', $q) }}" class="{{ request()->routeIs('admin.analytics.index') ? 'on' : '' }}"><i class="bi bi-graph-up"></i>Traffic</a>
        @endcanroute
        @canroute('admin.analytics.sessions')
        <a href="{{ route('admin.analytics.sessions', $q) }}" class="{{ request()->routeIs('admin.analytics.sessions*') ? 'on' : '' }}"><i class="bi bi-people"></i>Sessions</a>
        @endcanroute
        @canroute('admin.analytics.leads')
        <a href="{{ route('admin.analytics.leads', $q) }}" class="{{ request()->routeIs('admin.analytics.leads') ? 'on' : '' }}"><i class="bi bi-funnel"></i>Leads</a>
        @endcanroute
    </div>
</div>

@once
@push('page_script')
<script>
/* Analytics chart kit — one place for fonts, grid, tooltip and mark styles */
window.AX = (function () {
    const css = getComputedStyle(document.documentElement);
    const C = {
        gold: '#C9A227', goldSoft: 'rgba(201,162,39,.14)', ink: '#0D1B2A', muted: '#6b7280', faint: '#9ca3af', grid: '#f1f2f4',
        good: '#16a34a', bad: '#dc2626', open: '#2a78d6',
        source: { direct: '#2a78d6', organic: '#eb6834', social: '#1baf7a', referral: '#eda100', campaign: '#e87ba4', email: '#008300', paid: '#6250d6' },
        device: { desktop: '#2a78d6', mobile: '#eb6834', tablet: '#1baf7a' },
    };
    if (window.Chart) {
        Chart.defaults.font.family = 'Inter, sans-serif';
        Chart.defaults.font.size = 12;
        Chart.defaults.color = C.muted;
        Chart.defaults.maintainAspectRatio = false;
        Chart.defaults.plugins.legend.display = false;
        Object.assign(Chart.defaults.plugins.tooltip, {
            backgroundColor: C.ink, titleColor: '#fff', bodyColor: '#e5e7eb', padding: 10, cornerRadius: 8,
            titleFont: { weight: '600', size: 12 }, bodyFont: { size: 12 }, boxPadding: 4, usePointStyle: true,
        });
        Chart.defaults.elements.bar.borderRadius = 4;
        Chart.defaults.elements.line.borderWidth = 2;
        Chart.defaults.elements.point.radius = 0;
        Chart.defaults.elements.point.hoverRadius = 5;
        Chart.defaults.elements.point.hitRadius = 12;
    }
    const nf = new Intl.NumberFormat();
    const axes = (opts = {}) => ({
        x: Object.assign({ grid: { display: false }, border: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 16 } }, opts.x || {}),
        y: Object.assign({ beginAtZero: true, grid: { color: C.grid }, border: { display: false }, ticks: { precision: 0, maxTicksLimit: 5, callback: v => opts.money ? opts.money + nf.format(v) : nf.format(v) } }, opts.y || {}),
    });
    function fade(ctx, color) {
        const { chart } = ctx; const { chartArea, ctx: c } = chart;
        if (!chartArea) return color + '22';
        const g = c.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
        g.addColorStop(0, color + '33'); g.addColorStop(1, color + '00');
        return g;
    }
    return {
        C, nf, axes, fade,
        spark(el, data, color = C.gold) {
            if (!el) return;
            new Chart(el, {
                type: 'line',
                data: { labels: data.map((_, i) => i), datasets: [{ data, borderColor: color, borderWidth: 1.75, fill: true, backgroundColor: ctx => fade(ctx, color), tension: .35 }] },
                options: { animation: false, plugins: { tooltip: { enabled: false } }, scales: { x: { display: false }, y: { display: false, beginAtZero: true } }, layout: { padding: { top: 4 } } },
            });
        },
        hbar(el, labels, values, colors, fmt = v => nf.format(v)) {
            if (!el) return;
            return new Chart(el, {
                type: 'bar',
                data: { labels, datasets: [{ data: values, backgroundColor: colors || C.gold, borderSkipped: 'start', barThickness: 14 }] },
                options: {
                    indexAxis: 'y',
                    plugins: { tooltip: { callbacks: { label: c => ' ' + fmt(c.parsed.x) } } },
                    scales: {
                        x: { beginAtZero: true, grid: { color: C.grid }, border: { display: false }, ticks: { precision: 0, maxTicksLimit: 4 } },
                        y: { grid: { display: false }, border: { display: false }, ticks: { color: C.ink } },
                    },
                },
            });
        },
    };
})();
</script>
@endpush
@endonce
