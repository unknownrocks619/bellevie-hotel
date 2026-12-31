{{-- Styles and helpers shared by the company statement pages (list and one company). Include once. --}}
<style>
    .cs-t2 { width:100%; min-width:900px; font-size:.83rem; border-collapse:collapse; }
    .cs-t2 th { font-size:.68rem; text-transform:uppercase; letter-spacing:.05em; color:var(--ink3); font-weight:700; padding:10px 12px; border-bottom:1px solid var(--line); background:#FAFBFC; white-space:nowrap; }
    .cs-t2 th a { color:inherit; text-decoration:none; display:inline-flex; align-items:center; gap:3px; } .cs-t2 th a:hover { color:var(--ink); } .cs-t2 th a.on { color:var(--gold7); }
    .cs-t2 td { padding:9px 12px; border-bottom:1px solid #F1F3F5; vertical-align:middle; } .cs-t2 .r { text-align:right; font-variant-numeric:tabular-nums; } .cs-t2 .c { text-align:center; }
    .cs-t2 tfoot td { background:#FAFBFC; border-top:1px solid var(--line); }
    .cs-t2 tfoot tr.cp-split td { border-top:0; padding-top:3px; padding-bottom:5px; font-size:.77rem; color:var(--ink2); }
    .cs-t2 tbody tr:hover td { background:#FCFCFD; } .cs-t2 tr.sel td { background:#FFFBEB; }
    .cp-tabs { display:flex; gap:6px; flex-wrap:wrap; padding:12px 16px; border-bottom:1px solid var(--line); }
    .cp-top { display:flex; align-items:flex-start; justify-content:space-between; gap:8px 12px; flex-wrap:wrap; border-bottom:1px solid var(--line); }
    .cp-top .cp-tabs { border-bottom:0; flex:1 1 auto; } .cp-acts { display:flex; gap:8px; align-items:center; padding:9px 16px 9px 0; margin-left:auto; } .cp-acts .cs-btn b { font-weight:600; color:var(--ink2); }
    .cp-tab { display:inline-flex; align-items:center; gap:6px; padding:5px 12px; border-radius:999px; border:1px solid var(--line); background:#fff; color:var(--ink2); font-size:.8rem; text-decoration:none; }
    .cp-tab b { font-weight:600; color:var(--ink); } .cp-tab:hover { background:#F7F8FA; } .cp-tab.on { background:var(--navy); border-color:var(--navy); color:#fff; } .cp-tab.on b { color:#fff; }
    .cp-fil { display:flex; gap:8px; flex-wrap:wrap; align-items:end; padding:12px 16px; }
    .cp-fil label { font-size:.7rem; color:var(--ink3); display:block; margin-bottom:2px; text-transform:uppercase; letter-spacing:.04em; }
    .cp-fil .form-control, .cp-fil .form-select { height:34px; font-size:.83rem; }
    .age { display:flex; height:12px; border-radius:6px; overflow:hidden; background:#F1F3F5; }
    .age i { display:block; height:100%; } .age-0 { background:#60A5FA; } .age-1 { background:#FBBF24; } .age-2 { background:#FB923C; } .age-3 { background:#F87171; } .age-4 { background:#B91C1C; }
    .age-key { display:flex; flex-wrap:wrap; gap:6px 18px; margin-top:10px; font-size:.78rem; color:var(--ink2); } .age-key span::before { content:''; display:inline-block; width:9px; height:9px; border-radius:3px; margin-right:6px; background:var(--c); }
    .mini { display:flex; align-items:flex-end; gap:8px; height:96px; } .mini div { flex:1; text-align:center; font-size:.68rem; color:var(--ink3); } .mini i { display:block; background:var(--gold); border-radius:4px 4px 0 0; min-height:2px; margin-bottom:4px; }
    .hbar { height:6px; border-radius:3px; background:#F1F3F5; overflow:hidden; } .hbar i { display:block; height:100%; background:var(--gold); }
    .ins { display:grid; grid-template-columns:repeat(auto-fit,minmax(300px,1fr)); gap:16px; } .ins .cs-card { margin:0; } .ins-b { padding:14px 18px; }
    .kv { display:grid; grid-template-columns:auto 1fr; gap:6px 14px; font-size:.84rem; margin:0; } .kv dt { color:var(--ink3); font-weight:500; } .kv dd { margin:0; }
</style>
