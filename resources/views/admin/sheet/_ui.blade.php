{{-- Shared look of the Client Sheet pages (scoped under .cs). Include once per page. --}}
@once
<style>
    /* Variables live on the modals too: Bootstrap moves dialogs outside .cs */
    .cs, .cs-modal { --line:#ECEEF1; --line2:#E3E6EA; --ink:#111827; --ink2:#4B5563; --ink3:#9CA3AF; --gold:#C9A227; --gold7:#8A6D12; --navy:#0D1B2A; font-size:.86rem; color:var(--ink); }
    .cs a { color:inherit; }
    .cs-card { background:#fff; border:1px solid #CBD2DA; border-radius:12px; margin-bottom:16px; box-shadow:0 1px 2px rgba(13,27,42,.06); }
    .cs-h { display:flex; justify-content:space-between; align-items:center; gap:10px; padding:13px 18px; border-bottom:1px solid #DDE2E8; flex-wrap:wrap; }
    /* Section titles: dark, bold, plain sans (the old gold serif small caps were hard to see on white, and drew a zero as "o"), with a gold bar so a section is easy to spot */
    .cs-h h2 { font-family:'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif; font-size:.95rem; font-weight:700; letter-spacing:0; text-transform:none; line-height:1.25; font-variant-numeric:lining-nums tabular-nums; color:var(--navy); margin:0; padding-left:10px; border-left:3px solid var(--gold); display:flex; align-items:center; gap:8px; }
    .cs-h h2 > i:first-child { font-size:1.05rem; opacity:.85; }
    .cs-b { padding:16px 18px; }
    .cs-chip { display:inline-flex; align-items:center; gap:4px; padding:3px 10px; border-radius:999px; background:#F3F4F6; border:1px solid var(--line); font-size:.78rem; color:var(--ink); }
    .cs-btn { display:inline-flex; align-items:center; justify-content:center; gap:6px; height:34px; padding:0 13px; border-radius:8px; border:1px solid var(--line2); background:#fff; color:var(--ink); font-weight:500; font-size:.84rem; text-decoration:none; white-space:nowrap; cursor:pointer; }
    .cs-btn:hover { border-color:#cfd4da; background:#FCFCFD; color:var(--ink); }
    .cs-btn.gold { background:var(--gold); border-color:var(--gold); color:#fff; } .cs-btn.gold:hover { background:#b8931f; color:#fff; }
    .cs-btn.dark { background:var(--navy); border-color:var(--navy); color:#fff; } .cs-btn.dark:hover { background:#17293d; color:#fff; }
    .cs-btn.sm { height:30px; padding:0 10px; font-size:.78rem; }
    .cs-btn.icon { width:30px; padding:0; }
    .cs-btn.danger { color:#B91C1C; }
    .cs-btn:disabled { opacity:.5; cursor:not-allowed; }
    .cs-muted { color:var(--ink3); } .cs-sub { color:var(--ink2); } .cs-small { font-size:.76rem; }
    .cs-crumb { font-size:.78rem; color:var(--ink3); margin-bottom:10px; display:flex; gap:6px; align-items:center; flex-wrap:wrap; } .cs-crumb a { color:var(--ink2); text-decoration:none; } .cs-crumb a:hover { color:var(--ink); }
    .cs-title { font-size:1.35rem; font-weight:700; margin:0; display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
    .cs-pill { display:inline-flex; align-items:center; gap:5px; height:22px; padding:0 9px; border-radius:999px; font-size:.72rem; font-weight:600; background:#F3F4F6; color:var(--ink2); white-space:nowrap; }
    .cs-pill.gold { background:#FBF6E6; color:var(--gold7); } .cs-pill.red { background:#FEF2F2; color:#B91C1C; } .cs-pill.green { background:#ECFDF3; color:#15803D; }
    .cs-pill.amber { background:#FEF5E7; color:#B45309; } .cs-pill.blue { background:#EFF6FF; color:#1D4ED8; } .cs-pill.navy { background:#E8EDF3; color:var(--navy); }
    .cs .form-control, .cs .form-select, .cs-modal .form-control, .cs-modal .form-select { border-color:var(--line2); border-radius:8px; font-size:.86rem; }
    .cs .form-control:focus, .cs .form-select:focus, .cs-modal .form-control:focus, .cs-modal .form-select:focus { border-color:var(--gold); box-shadow:0 0 0 3px rgba(201,162,39,.15); }
    .cs label.cs-l, .cs-modal label.cs-l { font-size:.76rem; font-weight:600; color:var(--ink2); margin-bottom:4px; display:block; }
    .cs-hint { font-size:.76rem; color:var(--ink3); margin-top:4px; }

    /* KPI strip */
    .cs-kpis { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); }
    .cs-kpis.k3 { grid-template-columns:repeat(3, minmax(0,1fr)); } .cs-kpis.k5 { grid-template-columns:repeat(5, minmax(0,1fr)); } .cs-kpis.k6 { grid-template-columns:repeat(6, minmax(0,1fr)); }
    .cs-kpi { padding:15px 18px; border-right:1px solid var(--line); display:block; color:inherit; text-decoration:none; }
    .cs-kpi:last-child { border-right:0; }
    .cs-kpi .l { font-size:.76rem; color:var(--ink2); display:flex; align-items:center; gap:6px; }
    .cs-kpi .v { font-size:1.3rem; font-weight:600; margin-top:5px; line-height:1.2; font-variant-numeric:tabular-nums; }
    .cs-kpi .t { font-size:.72rem; margin-top:3px; color:var(--ink3); }
    .cs-kpi.bad .v, .cs-kpi.bad .l { color:#B91C1C; } .cs-kpi.warn .v, .cs-kpi.warn .l { color:#B45309; }
    @media (max-width:991px) { .cs-kpis, .cs-kpis.k5, .cs-kpis.k6 { grid-template-columns:repeat(2, minmax(0,1fr)); } .cs-kpi { border-bottom:1px solid var(--line); } }

    /* Tag chips + tag input */
    .cs-tag { display:inline-flex; align-items:center; gap:4px; height:20px; padding:0 8px; border-radius:999px; font-size:.7rem; font-weight:600; border:1px solid transparent; white-space:nowrap; }
    .cs-taginput { display:flex; flex-wrap:wrap; gap:5px; align-items:center; border:1px solid var(--line2); border-radius:8px; padding:5px 7px; min-height:38px; background:#fff; cursor:text; }
    .cs-taginput:focus-within { border-color:var(--gold); box-shadow:0 0 0 3px rgba(201,162,39,.15); }
    .cs-taginput select { border:0; outline:0; flex:1 1 170px; min-width:170px; font-size:.84rem; padding:3px 2px; background:transparent; color:var(--ink2); cursor:pointer; }
    .cs-taginput input { border:0; outline:0; flex:1 1 90px; min-width:90px; font-size:.84rem; padding:2px; background:transparent; }
    .cs-taginput .cs-tag button { border:0; background:none; padding:0; line-height:1; color:inherit; opacity:.65; cursor:pointer; } .cs-taginput .cs-tag button:hover { opacity:1; }

    /* Empty state */
    .cs-empty { text-align:center; padding:46px 20px; color:var(--ink2); }
    .cs-empty .ic { width:54px; height:54px; border-radius:16px; background:#FBF6E6; color:var(--gold7); display:inline-flex; align-items:center; justify-content:center; font-size:1.5rem; margin-bottom:12px; }
    .cs-empty h3 { font-size:1rem; font-weight:600; color:var(--ink); margin-bottom:4px; }
</style>
@endonce
