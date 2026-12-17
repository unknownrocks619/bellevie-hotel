{{-- Shared look of the Invoices and Companies pages (scoped under .fx). Include once per page. --}}
@once
<style>
    .fx, .cl { --line:#ECEEF1; --line2:#E3E6EA; --ink2:#4B5563; --ink3:#9CA3AF; --gold:#C9A227; --gold7:#8A6D12; font-size:.86rem; }
    .fx-card { background:#fff; border:1px solid #CBD2DA; border-radius:12px; margin-bottom:16px; box-shadow:0 1px 2px rgba(13,27,42,.06); }
    .fx-h { display:flex; justify-content:space-between; align-items:center; gap:10px; padding:13px 18px; border-bottom:1px solid #DDE2E8; }
    .fx-h h2 { font-family:'Inter',sans-serif; font-size:.95rem; font-weight:700; letter-spacing:0; text-transform:none; line-height:1.25; font-variant-numeric:lining-nums tabular-nums; color:#0D1B2A; margin:0; padding-left:10px; border-left:3px solid var(--gold); display:flex; align-items:center; gap:8px; }
    .fx-b { padding:16px 18px; }
    .fx-btn { display:inline-flex; align-items:center; justify-content:center; gap:6px; height:34px; padding:0 13px; border-radius:8px; border:1px solid var(--line2); background:#fff; color:#111827; font-weight:500; font-size:.84rem; text-decoration:none; white-space:nowrap; cursor:pointer; }
    .fx-btn:hover { border-color:#cfd4da; color:#111827; background:#FCFCFD; }
    .fx-btn.gold { background:var(--gold); border-color:var(--gold); color:#fff; }
    .fx-btn.gold:hover { background:#b8931f; color:#fff; }
    .fx-btn.dark { background:#0D1B2A; border-color:#0D1B2A; color:#fff; }
    .fx-btn.dark:hover { background:#17293d; color:#fff; }
    .fx-btn.sm { height:30px; padding:0 10px; font-size:.78rem; }
    .fx-btn.danger { color:#B91C1C; }
    .fx-btn:disabled { opacity:.5; cursor:not-allowed; }
    .fx-muted { color:var(--ink3); } .fx-sub { color:var(--ink2); } .fx-small { font-size:.76rem; }
    .fx-crumb { font-size:.78rem; color:var(--ink3); margin-bottom:10px; } .fx-crumb a { color:var(--ink2); text-decoration:none; }

    /* KPI tiles: a link applies the matching filter */
    .fx-kpis { display:grid; grid-template-columns:repeat(5, minmax(0,1fr)); }
    .fx-kpis.k4 { grid-template-columns:repeat(4, minmax(0,1fr)); }
    .fx-kpi { padding:16px 18px; border-right:1px solid var(--line); color:inherit; text-decoration:none; display:block; position:relative; }
    .fx-kpi:last-child { border-right:0; }
    a.fx-kpi:hover { background:#FCFCFD; }
    a.fx-kpi.on { background:#FFFDF5; box-shadow:inset 0 -2px 0 var(--gold); }
    .fx-kpi .l { font-size:.76rem; color:var(--ink2); display:flex; align-items:center; gap:6px; }
    .fx-kpi .v { font-size:1.35rem; font-weight:600; margin-top:6px; color:#111827; line-height:1.2; font-variant-numeric:tabular-nums; }
    .fx-kpi .t { font-size:.72rem; margin-top:4px; color:var(--ink3); }
    .fx-kpi.warn .l, .fx-kpi.warn .v { color:#B45309; } .fx-kpi.bad .l, .fx-kpi.bad .v { color:#B91C1C; }
    .fx-up { color:#15803D; } .fx-down { color:#B91C1C; }
    @media (max-width:991px) { .fx-kpis, .fx-kpis.k4 { grid-template-columns:repeat(2, minmax(0,1fr)); } .fx-kpi { border-bottom:1px solid var(--line); } }

    /* Alerts (collation due / overdue) */
    .fx-alerts { display:grid; grid-template-columns:repeat(auto-fill, minmax(280px, 1fr)); gap:10px; margin-bottom:16px; }
    .fx-alert { display:flex; gap:12px; align-items:flex-start; border-radius:12px; padding:12px 14px; border:1px solid; }
    .fx-alert.overdue { background:#FEF2F2; border-color:#FECACA; color:#991B1B; }
    .fx-alert.due { background:#FEF5E7; border-color:#FCE3B6; color:#92400E; }
    .fx-alert.ok { background:#ECFDF3; border-color:#BBF7D0; color:#166534; }
    .fx-alert .i { font-size:1.15rem; line-height:1; margin-top:2px; }
    .fx-alert b { color:inherit; }
    .fx-note { display:flex; gap:10px; align-items:flex-start; border-radius:10px; padding:10px 14px; margin-bottom:16px; font-size:.84rem; background:#EFF6FF; color:#1E40AF; }

    /* Tabs + filters */
    .fx-tabs { display:flex; gap:2px; border-bottom:1px solid var(--line2); margin-bottom:14px; overflow-x:auto; }
    .fx-tabs a { padding:9px 12px; color:var(--ink2); text-decoration:none; font-weight:500; border-bottom:2px solid transparent; margin-bottom:-1px; white-space:nowrap; display:inline-flex; align-items:center; gap:6px; }
    .fx-tabs a:hover { color:#111827; }
    .fx-tabs a.on { color:#111827; border-bottom-color:var(--gold); }
    .fx-tabs .n { font-size:.72rem; color:var(--ink3); font-weight:600; }
    .fx-tabs a.on .n { color:var(--gold7); background:#FBF6E6; border-radius:999px; padding:0 6px; }
    .fx-tabs a .n.red { color:#B91C1C; }
    .fx-filters { display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin-bottom:12px; }
    .fx-filters .form-control, .fx-filters .form-select { height:34px; min-height:34px; border-color:var(--line2); border-radius:8px; font-size:.84rem; width:auto; flex:0 0 auto; }
    .fx-filters .form-select { max-width:190px; padding-right:2rem; }
    .fx-filters input[type=date] { width:136px; }
    .fx-filters .form-control:focus, .fx-filters .form-select:focus { border-color:var(--gold); box-shadow:0 0 0 3px rgba(201,162,39,.15); }
    .fx-filters .on { border-color:var(--gold); background-color:#FFFDF5; }
    .fx-search { position:relative; flex:1 1 220px; max-width:320px; }
    .fx-search i { position:absolute; left:11px; top:50%; transform:translateY(-50%); color:var(--ink3); }
    .fx-search input { padding-left:32px; width:100% !important; }

    /* Table */
    .fx-table { width:100%; border-collapse:separate; border-spacing:0; }
    .fx-table th { font-size:.72rem; font-weight:500; color:var(--ink3); padding:10px 14px; border-bottom:1px solid var(--line); background:#FCFCFD; white-space:nowrap; }
    .fx-table td { padding:11px 14px; border-bottom:1px solid var(--line); vertical-align:middle; }
    .fx-table tbody tr:last-child td { border-bottom:0; }
    .fx-table tbody tr[data-href] { cursor:pointer; }
    .fx-table tbody tr:hover td { background:#FCFCFD; }
    .fx-table .num { text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; }
    .fx-table tr.gone td { opacity:.55; }
    .fx-table tfoot td { padding:11px 14px; border-top:1px solid var(--line); background:#FCFCFD; font-size:.86rem; }
    .fx-table tfoot .fx-sum td.num { font-weight:700; color:var(--ink, #111827); }
    .fx-table tfoot .fx-sum.page td { font-size:.8rem; color:var(--ink3); background:#fff; }
    .fx-table tfoot .fx-sum.page td.num { font-weight:500; color:var(--ink3); }
    .fx-table tfoot .fx-sum:not(.page) td { border-top:2px solid var(--line); }
    .fx-name { font-weight:600; color:#111827; text-decoration:none; }
    .fx-name:hover { color:var(--gold7); }
    .fx-pill { display:inline-flex; align-items:center; gap:6px; height:22px; padding:0 9px; border-radius:999px; font-size:.72rem; font-weight:600; white-space:nowrap; }
    .fx-pill i.d { width:6px; height:6px; border-radius:50%; background:currentColor; display:inline-block; }
    .fx-tag { display:inline-flex; align-items:center; gap:4px; font-size:.72rem; color:var(--ink2); background:#F3F4F6; border-radius:6px; padding:1px 7px; white-space:nowrap; }
    .fx-missing { display:inline-flex; align-items:center; gap:4px; font-size:.72rem; color:#B45309; background:#FEF5E7; border-radius:6px; padding:1px 7px; white-space:nowrap; border:0; }
    button.fx-missing:hover { background:#FCE9C8; }
    .fx-menu { width:30px; height:30px; border-radius:8px; border:0; background:transparent; color:var(--ink3); }
    .fx-menu:hover { background:#F3F4F6; color:#111827; }
    .fx-drop { border:1px solid var(--line); border-radius:10px; box-shadow:0 10px 30px rgba(17,24,39,.08); padding:6px; font-size:.84rem; }
    .fx-foot { padding:10px 14px; border-top:1px solid var(--line); }
    .fx-foot .pagination { margin:0; }
    .fx-empty { text-align:center; padding:42px 18px; color:var(--ink3); }
    .fx-empty i { font-size:1.8rem; display:block; margin-bottom:8px; color:#D1D5DB; }

    /* Bars (monthly chart) */
    .fx-bars { display:flex; align-items:flex-end; gap:10px; height:120px; padding-top:8px; }
    .fx-bar { flex:1; display:flex; flex-direction:column; align-items:center; gap:6px; min-width:0; height:100%; justify-content:flex-end; }
    .fx-bar .col { width:100%; max-width:42px; background:linear-gradient(180deg, #E5C766, var(--gold)); border-radius:6px 6px 2px 2px; min-height:3px; transition:filter .15s; }
    .fx-bar:hover .col { filter:brightness(.92); }
    .fx-bar .k { font-size:.7rem; color:var(--ink3); }
    .fx-bar.zero .col { background:#EEF0F3; }

    .fx-dl { display:grid; grid-template-columns:130px minmax(0,1fr); gap:8px 12px; margin:0; }
    .fx-dl dt { font-weight:400; color:var(--ink3); font-size:.8rem; }
    .fx-dl dd { margin:0; overflow-wrap:anywhere; }
    .fx-grid { display:grid; grid-template-columns:minmax(0,1fr) 400px; gap:18px; align-items:start; }
    @media (max-width:1199px) { .fx-grid { grid-template-columns:minmax(0,1fr); } }

    /* Choice cards (radio inputs) */
    .fx-choices { display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:8px; }
    .fx-choice { position:relative; display:block; cursor:pointer; margin:0; }
    .fx-choice input { position:absolute; opacity:0; pointer-events:none; }
    .fx-choice .c { display:flex; gap:10px; align-items:flex-start; border:1px solid var(--line2); border-radius:10px; padding:10px 12px; height:100%; background:#fff; transition:border-color .15s, background .15s; }
    .fx-choice .c i { font-size:1.1rem; color:var(--ink3); margin-top:1px; }
    .fx-choice .c b { display:block; font-weight:600; color:#111827; font-size:.85rem; }
    .fx-choice .c span { display:block; font-size:.74rem; color:var(--ink2); margin-top:2px; line-height:1.35; }
    .fx-choice:hover .c { border-color:#cfd4da; }
    .fx-choice input:checked + .c { border-color:var(--gold); background:#FFFDF5; box-shadow:0 0 0 3px rgba(201,162,39,.15); }
    .fx-choice input:checked + .c i { color:var(--gold7); }
    .fx-choice input:focus-visible + .c { outline:2px solid var(--gold); outline-offset:2px; }
</style>
@endonce
