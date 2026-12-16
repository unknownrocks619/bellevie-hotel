{{-- Day Close (night audit) styles, scoped under .cs / .au. Include once per page, after admin.sheet._ui. --}}
@once
<style>
    .au { --au-navy:#0D1B2A; --au-gold:#C9A227; --au-room:#0D1B2A; --au-resto:#C9A227; --au-laundry:#60A5FA; --au-other:#CBD5E1; --au-ok:#16A34A; --au-warn:#D97706; --au-bad:#DC2626; }
    .au .num { font-variant-numeric:tabular-nums; }
    .au-seg { display:inline-flex; background:#F3F4F6; border-radius:10px; padding:3px; gap:2px; flex-wrap:wrap; }
    .au-seg a, .au-seg button { border:0; background:transparent; padding:6px 12px; border-radius:8px; font-size:.8rem; color:var(--ink2); text-decoration:none; cursor:pointer; white-space:nowrap; }
    .au-seg a:hover, .au-seg button:hover { color:var(--ink); }
    .au-seg .on { background:#fff; color:var(--ink); font-weight:600; box-shadow:0 1px 2px rgba(0,0,0,.08); }

    /* schedule banner */
    .au-sched { display:flex; align-items:center; gap:16px; padding:16px 20px; flex-wrap:wrap; }
    .au-sched .ic { width:44px; height:44px; border-radius:12px; display:flex; align-items:center; justify-content:center; font-size:1.25rem; background:#E8EDF3; color:var(--au-navy); flex:none; }
    .au-sched.off .ic { background:#FEF5E7; color:#B45309; }
    .au-sched .t { font-weight:600; } .au-sched .s { color:var(--ink2); font-size:.82rem; margin-top:2px; }
    .au-sched .grow { flex:1; min-width:240px; }

    /* two weeks strip */
    .au-strip { display:grid; grid-template-columns:repeat(14, minmax(0,1fr)); gap:6px; padding:14px 18px; }
    .au-day { border:1px solid var(--line); border-radius:10px; padding:8px 4px; text-align:center; background:#fff; text-decoration:none; color:inherit; display:block; position:relative; }
    .au-day .w { font-size:.66rem; text-transform:uppercase; letter-spacing:.04em; color:var(--ink3); }
    .au-day .n { font-size:1.05rem; font-weight:600; line-height:1.3; }
    .au-day .m { font-size:.64rem; color:var(--ink3); }
    .au-day .d { width:7px; height:7px; border-radius:50%; margin:5px auto 0; background:#D1D5DB; }
    .au-day.closed .d { background:var(--au-ok); } .au-day.issues .d { background:var(--au-warn); } .au-day.reopened .d { background:var(--au-bad); } .au-day.missing .d { background:var(--au-bad); box-shadow:0 0 0 3px #FEE2E2; }
    .au-day.open { background:#FAFAFB; } .au-day.open .n, .au-day.open .w { color:var(--ink3); }
    .au-day.missing { border-color:#FECACA; background:#FFF7F7; }
    a.au-day:hover, button.au-day:hover { border-color:var(--au-gold); } button.au-day { width:100%; cursor:pointer; }
    @media (max-width:991px) { .au-strip { grid-template-columns:repeat(7, minmax(0,1fr)); } }
    .au-legend { display:flex; gap:14px; flex-wrap:wrap; font-size:.74rem; color:var(--ink2); padding:0 18px 14px; }
    .au-legend i { display:inline-block; width:8px; height:8px; border-radius:50%; margin-right:5px; }

    /* table */
    .au-table { width:100%; border-collapse:separate; border-spacing:0; }
    .au-table th { font-size:.7rem; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:var(--ink3); padding:10px 12px; border-bottom:1px solid var(--line); background:#FAFAFB; white-space:nowrap; position:sticky; top:0; }
    .au-table td { white-space:nowrap; padding:11px 12px; border-bottom:1px solid #F3F4F6; vertical-align:middle; }
    .au-table tr:last-child td { border-bottom:0; }
    .au-table tbody tr:hover td { background:#FCFCFD; }
    .au-table .r { text-align:right; } .au-table .c { text-align:center; }
    .au-table td.mute, .au-table .mute { color:var(--ink3); }
    .au-table a.au-co { color:inherit; text-decoration:none; border-bottom:1px dotted var(--ink3); } .au-table a.au-co:hover { color:#8A6D12; border-bottom-color:#8A6D12; }
    .au-link { color:var(--ink); font-weight:600; text-decoration:none; } .au-link:hover { color:var(--au-gold); }
    .au-wrap { overflow:auto; }
    .au-scroll { max-height:430px; overflow-y:auto; overscroll-behavior:contain; }
    .au-scroll::-webkit-scrollbar { width:8px; } .au-scroll::-webkit-scrollbar-thumb { background:#D9DCE3; border-radius:8px; }
    .au-sel { align-items:flex-end; background:#FAFAFB; } .au-sel > div { min-width:140px; } .au-sel .cs-l { margin-bottom:3px; }
    .au-table th.sortable { cursor:pointer; user-select:none; } .au-table th.sortable i { font-size:.7rem; opacity:.35; margin-left:4px; } .au-table th.sortable:hover { color:var(--ink); } .au-table th.sortable.on { color:var(--ink); } .au-table th.sortable.on i { opacity:1; color:var(--gold7,#8A6D12); }
    .au-table tfoot td { position:sticky; bottom:0; background:#F7F4E8; border-top:1px solid #EADFB6; font-weight:600; padding:11px 12px; white-space:nowrap; }
    .au-sortbar { display:flex; align-items:center; gap:8px; padding:8px 18px; background:#FBF6E6; border-bottom:1px solid #EFE6C8; font-size:.8rem; color:var(--ink2); } .au-sortbar .cs-btn { margin-left:auto; }
    .au-dotmark { display:inline-block; width:6px; height:6px; border-radius:50%; background:var(--gold,#C9A227); margin-left:4px; vertical-align:middle; }
    .au-diff-ok { color:var(--au-ok); } .au-diff-bad { color:var(--au-bad); font-weight:600; }
    .au-dot { display:inline-block; width:8px; height:8px; border-radius:50%; background:#D1D5DB; margin-right:6px; }
    .au-dot.ok { background:var(--au-ok); } .au-dot.warn { background:var(--au-warn); } .au-dot.bad { background:var(--au-bad); }

    /* roll-forward */
    .au-roll { display:grid; grid-template-columns:1fr auto 1fr auto 1fr auto 1fr; gap:6px; align-items:center; padding:18px; }
    .au-roll .tile { border:1px solid var(--line); border-radius:12px; padding:12px 14px; background:#fff; min-width:0; }
    .au-roll .tile .l { font-size:.72rem; color:var(--ink2); }
    .au-roll .tile .v { font-size:1.15rem; font-weight:600; margin-top:3px; font-variant-numeric:tabular-nums; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .au-roll .tile .t { font-size:.68rem; color:var(--ink3); margin-top:2px; }
    .au-roll .op { color:var(--ink3); font-size:1.1rem; text-align:center; }
    .au-roll .tile.res { background:#F8FAFC; }
    .au-result { display:flex; align-items:center; gap:12px; padding:12px 18px; border-top:1px solid var(--line); font-size:.84rem; flex-wrap:wrap; }
    .au-result.ok { background:#F0FDF4; color:#166534; } .au-result.bad { background:#FEF2F2; color:#991B1B; } .au-result.warn { background:#FFFBEB; color:#92400E; }
    @media (max-width:1100px) { .au-roll { grid-template-columns:1fr 1fr; } .au-roll .op { display:none; } }

    /* checks */
    .au-check { display:flex; gap:12px; padding:12px 18px; border-bottom:1px solid #F3F4F6; align-items:flex-start; }
    .au-check:last-child { border-bottom:0; }
    .au-check .ic { width:26px; height:26px; border-radius:50%; display:flex; align-items:center; justify-content:center; flex:none; font-size:.85rem; margin-top:1px; }
    .au-check.ok .ic { background:#ECFDF3; color:var(--au-ok); } .au-check.warn .ic { background:#FEF5E7; color:var(--au-warn); } .au-check.bad .ic { background:#FEF2F2; color:var(--au-bad); }
    .au-check .t { font-weight:600; font-size:.86rem; } .au-check .d { font-size:.8rem; color:var(--ink2); margin-top:1px; }
    .au-check details { margin-top:6px; } .au-check summary { font-size:.76rem; color:var(--ink3); cursor:pointer; }
    .au-check ul { margin:6px 0 0; padding-left:18px; font-size:.78rem; color:var(--ink2); }

    /* breakdown bars */
    .au-hbar { display:grid; grid-template-columns:130px 1fr 96px; gap:10px; align-items:center; padding:7px 0; font-size:.82rem; }
    .au-hbar .track { height:8px; background:#F3F4F6; border-radius:99px; overflow:hidden; } .au-hbar .track i { display:block; height:100%; background:var(--au-navy); border-radius:99px; }
    .au-hbar .track i.gold { background:var(--au-gold); } .au-hbar .v { text-align:right; font-variant-numeric:tabular-nums; }
    .au-mix { display:flex; height:12px; border-radius:99px; overflow:hidden; background:#F3F4F6; }
    .au-mix i { display:block; height:100%; }
    .au-key { display:flex; gap:14px; flex-wrap:wrap; font-size:.76rem; color:var(--ink2); margin-top:10px; } .au-key span::before { content:''; display:inline-block; width:9px; height:9px; border-radius:3px; background:var(--c); margin-right:6px; }

    /* column charts */
    .au-cols { display:flex; align-items:flex-end; gap:3px; height:150px; padding-top:8px; }
    .au-cols .col { flex:1; min-width:3px; height:100%; display:flex; flex-direction:column-reverse; position:relative; }
    .au-cols .col i { display:block; width:100%; } .au-cols .col i:first-child { border-radius:0 0 2px 2px; } .au-cols .col i:last-child { border-radius:3px 3px 0 0; }
    .au-cols .col:hover { opacity:.78; }
    .au-cols.few { justify-content:flex-start; gap:6px; } .au-cols.few .col { max-width:44px; }
    .au-xaxis.few { justify-content:flex-start; gap:6px; } .au-xaxis.few span { flex:1; max-width:44px; text-align:center; }
    .au-xaxis { display:flex; justify-content:space-between; font-size:.7rem; color:var(--ink3); margin-top:6px; }
    .au-grid2 { display:grid; grid-template-columns:repeat(2, minmax(0,1fr)); gap:16px; } .au-grid2 > .cs-card { margin-bottom:0; }
    .au-grid3 { display:grid; grid-template-columns:repeat(3, minmax(0,1fr)); gap:16px; } .au-grid3 > .cs-card { margin-bottom:0; }
    .au-main { display:grid; grid-template-columns:minmax(0,1.6fr) minmax(0,1fr); gap:16px; align-items:start; } .au-main > div > .cs-card:last-child { margin-bottom:0; }
    @media (max-width:1199px) { .au-grid2, .au-grid3, .au-main { grid-template-columns:1fr; } }
    .au-rev { padding:3px 0 3px 20px; border-left:2px solid var(--line); margin-left:6px; position:relative; font-size:.82rem; }
    .au-rev::before { content:''; position:absolute; left:-6px; top:8px; width:10px; height:10px; border-radius:50%; background:#fff; border:2px solid var(--au-navy); }
    .au-rev.retaken::before { border-color:var(--au-warn); } .au-rev.reopened::before { border-color:var(--au-bad); } .au-rev.reviewed::before { border-color:var(--au-ok); } .au-rev.note::before { border-color:#9CA3AF; }
    .au-rev + .au-rev { margin-top:12px; }
    .au-filters { display:flex; gap:10px; flex-wrap:wrap; align-items:flex-end; padding:14px 18px; border-bottom:1px solid var(--line); }
    .au-search { position:relative; } .au-search input { padding-left:30px; width:220px; } .au-search i { position:absolute; left:10px; top:50%; transform:translateY(-50%); color:var(--ink3); }
    .au-empty-row { text-align:center; color:var(--ink3); padding:26px; }
</style>
@endonce
