<style>
    .bk, .modal { --line:#ECEEF1; --line2:#E3E6EA; --ink2:#4B5563; --ink3:#9CA3AF; --gold:#C9A227; --gold7:#8A6D12; }  /* modals sit outside .bk */
    .bk { font-size:.86rem; }
    .bk-card { background:#fff; border:1px solid #CBD2DA; border-radius:12px; margin-bottom:20px; box-shadow:0 1px 2px rgba(13,27,42,.06); }
    .bk-h { display:flex; justify-content:space-between; align-items:center; gap:10px; padding:16px 22px; border-bottom:1px solid #DDE2E8; }
    .bk-h h2 { font-family:'Inter',sans-serif; font-size:.95rem; font-weight:700; letter-spacing:0; text-transform:none; line-height:1.25; font-variant-numeric:lining-nums tabular-nums; color:#0D1B2A; margin:0; padding-left:10px; border-left:3px solid var(--gold); display:flex; align-items:center; gap:8px; }
    .bk-b { padding:20px 22px; }
    .bk-btn { display:inline-flex; align-items:center; justify-content:center; gap:6px; height:34px; padding:0 13px; border-radius:8px; border:1px solid var(--line2); background:#fff; color:#111827; font-weight:500; font-size:.84rem; text-decoration:none; white-space:nowrap; }
    .bk-btn:hover { border-color:#cfd4da; color:#111827; background:#FCFCFD; }
    .bk-btn.icon { width:34px; padding:0; }
    .bk-btn.gold { background:var(--gold); border-color:var(--gold); color:#fff; }
    .bk-btn.gold:hover { background:#b8931f; color:#fff; }
    .bk-btn.dark { background:#0D1B2A; border-color:#0D1B2A; color:#fff; }
    .bk-btn.dark:hover { background:#17293d; color:#fff; }
    .bk-btn.sm { height:30px; padding:0 10px; font-size:.78rem; }
    .bk-muted { color:var(--ink3); } .bk-sub { color:var(--ink2); } .bk-small { font-size:.76rem; }
    .bk-crumb { font-size:.78rem; color:var(--ink3); margin-bottom:18px; }
    .bk-crumb a { color:var(--ink2); text-decoration:none; }
    .bk-name { font-family:'Inter',sans-serif; font-size:1.4rem; font-weight:600; margin:0; letter-spacing:-.01em; color:#111827; }
    .bk-pill { display:inline-flex; align-items:center; gap:6px; height:22px; padding:0 9px; border-radius:999px; font-size:.72rem; font-weight:600; white-space:nowrap; }
    .bk-pill-btn { border:0; cursor:pointer; transition:filter .15s; } .bk-pill-btn:hover { filter:brightness(.95); } .bk-pill-btn .caret { font-size:.62rem; opacity:.7; margin-left:2px; }
    .bk-st-menu { width:320px; max-width:calc(100vw - 32px); padding:8px; border:1px solid var(--line); border-radius:14px; box-shadow:0 12px 32px rgba(16,24,40,.14), 0 2px 6px rgba(16,24,40,.06); margin-top:8px !important; }
    .bk-st-h { padding:6px 10px 8px; font-size:.68rem; text-transform:uppercase; letter-spacing:.07em; font-weight:700; color:var(--ink3); }
    .bk-st-sep { margin:6px 10px 2px; padding-top:8px; border-top:1px solid var(--line); font-size:.66rem; text-transform:uppercase; letter-spacing:.07em; font-weight:700; color:var(--ink3); }
    .bk-st-opt { display:flex; align-items:center; gap:12px; width:100%; padding:9px 10px; border:0; background:transparent; border-radius:10px; text-align:left; cursor:pointer; color:#111827; }
    .bk-st-opt:hover { background:#F5F6F8; }
    .bk-st-opt.is-now { background:#F5F6F8; cursor:default; }
    .bk-st-opt .ic { width:34px; height:34px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:1rem; flex:none; }
    .bk-st-opt .tx { display:flex; flex-direction:column; min-width:0; flex:1; }
    .bk-st-opt .tx b { font-size:.88rem; font-weight:600; line-height:1.25; }
    .bk-st-opt .tx small { font-size:.75rem; color:var(--ink3); line-height:1.3; }
    .bk-st-opt .ok { color:var(--gold); font-size:1.05rem; }
    .bk-st-f { display:flex; gap:8px; margin:8px 2px 2px; padding:10px; border-radius:10px; background:#FAFAFB; font-size:.73rem; color:var(--ink3); line-height:1.4; }
    .bk-st-f i { color:var(--gold); margin-top:1px; }
    .bk-pill i.d { width:6px; height:6px; border-radius:50%; background:currentColor; display:inline-block; }
    .bk-meta { display:flex; flex-wrap:wrap; gap:4px 14px; color:var(--ink3); font-size:.76rem; margin-top:6px; }


    /* Hero */
    .bk-hero { margin-bottom:0; }
    .bk-hero-top { display:flex; justify-content:space-between; align-items:flex-start; gap:16px; flex-wrap:wrap; }
    .bk-title { font-family:'Inter',sans-serif; font-size:1.5rem; font-weight:600; margin:0; letter-spacing:-.015em; color:#111827; line-height:1.25; }
    .bk-actions { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
    /* The booking's key facts and where it stands, in one card so it reads as the heart of the page */
    .bk-sum { background:#fff; border:1px solid var(--line); border-radius:12px; margin:14px 0 16px; overflow:visible; box-shadow:0 1px 2px rgba(16,24,40,.04); container-type:inline-size; }
    .bk-metas { display:grid; grid-template-columns:1.5fr 1.15fr 1.15fr 1fr; }
    .bk-mb { padding:10px 16px; min-width:0; }
    .bk-mb + .bk-mb { border-left:1px solid var(--line); }
    .bk-mb .k { display:flex; align-items:center; gap:5px; font-size:.7rem; color:var(--ink3); text-transform:uppercase; letter-spacing:.05em; font-weight:600; line-height:1.2; margin-bottom:3px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .bk-mb .k i { color:var(--gold); font-size:.78rem; }
    .bk-mb .v { font-size:.94rem; color:#111827; font-weight:600; overflow-wrap:anywhere; line-height:1.3; }
    .bk-mb .s { font-size:.75rem; line-height:1.3; color:var(--ink3); margin-top:1px; overflow-wrap:anywhere; }
    .bk-mb.stay .v { font-size:1.06rem; letter-spacing:-.01em; }
    .bk-mb.stay .s { color:#374151; font-weight:500; }
    @media (max-width:991px) {
        .bk-metas { grid-template-columns:repeat(2, minmax(0,1fr)); }
        .bk-mb + .bk-mb { border-left:0; } .bk-mb:nth-child(2n) { border-left:1px solid var(--line); } .bk-mb:nth-child(n+3) { border-top:1px solid var(--line); }
    }
    @media (max-width:575px) {
        .bk-metas { grid-template-columns:minmax(0,1fr); } .bk-mb:nth-child(2n) { border-left:0; } .bk-mb + .bk-mb { border-top:1px solid var(--line); }
        .bk-title { font-size:1.25rem; }
    }
    .bk-btn.main { background:#0D1B2A; border-color:#0D1B2A; color:#fff; height:38px; padding:0 18px; font-weight:600; }
    .bk-btn.main:hover { background:#17293d; color:#fff; }
    .bk-btn.icon { width:38px; height:38px; }

    /* Progress: one slim row. The steps you can move to are buttons (they change the status); Invoiced and Paid follow by themselves. */
    .bk-prog { display:flex; align-items:center; height:44px; padding:0 16px; background:#FAFAFB; border-top:1px solid var(--line); border-radius:0 0 11px 11px; user-select:none; overflow:hidden; }
    .bk-ps { flex:0 0 auto; display:flex; align-items:center; gap:6px; appearance:none; background:none; border:0; padding:0; margin:0; font-family:inherit; text-align:left; font-size:.78rem; color:var(--ink3); white-space:nowrap; }
    .bk-ln { flex:1 1 14px; min-width:14px; height:2px; background:var(--line2); margin:0 8px; border-radius:2px; } .bk-ln.on { background:var(--gold); }
    .bk-ps .dot { flex:none; width:16px; height:16px; border-radius:50%; background:#fff; border:2px solid var(--line2); display:flex; align-items:center; justify-content:center; font-size:.55rem; color:#fff; transition:transform .12s, border-color .12s; }
    .bk-ps.done .dot { background:var(--gold); border-color:var(--gold); }
    .bk-ps.cur .dot { border-color:#0D1B2A; box-shadow:0 0 0 3px #0D1B2A14; }
    .bk-ps.cur .dot::after { content:''; width:6px; height:6px; border-radius:50%; background:#0D1B2A; }
    .bk-ps .l { font-weight:600; color:var(--ink2); } .bk-ps.done .l, .bk-ps.cur .l { color:#111827; }
    .bk-ps .n { font-size:.7rem; color:var(--ink3); }
    .bk-ps.is-click { cursor:pointer; border-radius:6px; }
    .bk-ps.is-click:hover .dot, .bk-ps.is-click:focus-visible .dot { border-color:#0D1B2A; transform:scale(1.15); }
    .bk-ps.is-click:hover .l, .bk-ps.is-click:focus-visible .l { color:#111827; text-decoration:underline; text-underline-offset:3px; }
    .bk-ps.is-click:focus-visible { outline:2px solid var(--gold); outline-offset:3px; }
    .bk-ps.is-off { cursor:default; }
    .bk-prog.closed { opacity:.55; }
    @container (max-width:1000px) { .bk-ps .n { display:none; } }
    @container (max-width:520px) { .bk-ps .l { font-size:.7rem; } .bk-ln { margin:0 4px; min-width:8px; } .bk-prog { padding:0 10px; } }

    /* Tabs */
    .bk-tabs { display:flex; gap:4px; border-bottom:1px solid var(--line); margin-bottom:22px; overflow-x:auto; scrollbar-width:none; }
    .bk-tabs::-webkit-scrollbar { display:none; }
    .bk-tab { flex:none; border:0; background:transparent; padding:11px 16px; font-size:.86rem; font-weight:500; color:var(--ink2); border-bottom:2px solid transparent; margin-bottom:-1px; white-space:nowrap; }
    .bk-tab:hover { color:#111827; }
    .bk-tab.on { color:#111827; font-weight:600; border-bottom-color:var(--gold); }
    .bk-pane[hidden] { display:none; }
    .bk-lazy { padding:44px 0; text-align:center; color:var(--ink3); }
    .bk-lazy .spinner-border { width:1.2rem; height:1.2rem; border-width:2px; }

    /* KPI tiles */
    .bk-kpis { display:grid; grid-template-columns:repeat(4, minmax(0,1fr)); gap:16px; margin-bottom:20px; }
    .bk-kpi { background:#fff; border:1px solid var(--line); border-radius:12px; padding:16px 20px; }
    .bk-kpi .k { font-size:.68rem; color:var(--ink3); text-transform:uppercase; letter-spacing:.06em; font-weight:600; }
    .bk-kpi .v { font-size:1.35rem; font-weight:600; color:#111827; margin-top:6px; font-variant-numeric:tabular-nums; letter-spacing:-.01em; }
    @media (max-width:767px) { .bk-kpis { grid-template-columns:repeat(2, minmax(0,1fr)); } }
    .bk-link { background:none; border:0; padding:0; color:var(--gold7); font-size:.78rem; font-weight:600; text-decoration:none; }
    .bk-link:hover { text-decoration:underline; color:var(--gold7); }
    .bk-two { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr); gap:20px; align-items:start; }
    @media (max-width:991px) { .bk-two { grid-template-columns:minmax(0,1fr); } }
    @media (max-width:699px) { .bk-b { padding:16px; } .bk-h { padding:14px 16px; } }


    /* Needs-attention banner under the summary: says what is wrong and offers the fix */
    .bk-attn { display:flex; align-items:center; gap:16px; flex-wrap:wrap; background:#fff; border:1px solid var(--tone-line); border-left:5px solid var(--tone); border-radius:12px; padding:16px 20px; margin:0 0 20px; box-shadow:0 1px 2px rgba(16,24,40,.04); --tone:#DC2626; --tone-line:#FECACA; --tone-bg:#FEF2F2; --tone-ink:#991B1B; }
    .bk-attn.info { --tone:#2563EB; --tone-line:#BFDBFE; --tone-bg:#EFF6FF; --tone-ink:#1E40AF; }
    .bk-attn.sm { padding:12px 14px; gap:12px; margin-bottom:0; } .bk-attn.sm .ic { width:32px; height:32px; font-size:1rem; } .bk-attn.sm .h { font-size:.9rem; } .bk-attn.sm .d { font-size:.82rem; }
    .bk-attn.warn { --tone:#D97706; --tone-line:#FDE2B3; --tone-bg:#FEF5E7; --tone-ink:#92400E; }
    .bk-attn .ic { width:40px; height:40px; border-radius:50%; background:var(--tone-bg); color:var(--tone); display:flex; align-items:center; justify-content:center; font-size:1.15rem; flex:none; }
    .bk-attn .t { flex:1 1 260px; min-width:0; }
    .bk-attn .h { font-weight:700; color:var(--tone-ink); font-size:.98rem; }
    .bk-attn .d { color:#374151; font-size:.86rem; margin-top:2px; }
    .bk-attn .a { display:flex; gap:8px; flex-wrap:wrap; align-items:center; }
    .bk-grid { display:grid; grid-template-columns:minmax(0,1fr) 380px; gap:20px; align-items:start; }
    @media (max-width:1199px) { .bk-grid { grid-template-columns:minmax(0,1fr); } }

    /* Stay */
    .bk-dates { display:grid; grid-template-columns:minmax(0,1fr) auto minmax(0,1fr); align-items:center; gap:14px; background:#F7F8FA; border-radius:12px; padding:18px 20px; }
    .bk-dates .k { font-size:.7rem; color:var(--ink3); text-transform:uppercase; letter-spacing:.05em; }
    .bk-dates .v { font-family:Georgia,'Times New Roman',serif; font-size:1.45rem; font-weight:600; color:#0D1B2A; line-height:1.2; margin-top:4px; }
    .bk-nights { text-align:center; min-width:110px; }
    .bk-nights b { display:block; font-size:1.2rem; color:#111827; }
    .bk-line { height:2px; background:linear-gradient(90deg, transparent, var(--gold), transparent); margin-top:6px; }
    .bk-room { display:flex; gap:14px; align-items:center; margin-top:16px; }
    .bk-room img, .bk-room .ph { width:96px; height:72px; border-radius:10px; object-fit:cover; flex:none; background:#F3F4F6; display:flex; align-items:center; justify-content:center; color:var(--ink3); font-size:1.3rem; }
    @media (max-width:575px) { .bk-dates { padding:14px; gap:8px; } .bk-dates .v { font-size:1.1rem; white-space:nowrap; } .bk-nights { min-width:56px; } .bk-room { flex-wrap:wrap; } }
    .bk-note { border:1px solid var(--line); border-radius:10px; padding:10px 14px; margin-top:12px; white-space:pre-line; overflow-wrap:anywhere; }
    .bk-note .k { font-size:.72rem; color:var(--ink3); display:block; margin-bottom:2px; white-space:normal; }
    .bk-note.staff { background:#FFFDF5; border-color:#F0E4BC; }

    .bk-rows { width:100%; }
    .bk-rows td { padding:7px 0; vertical-align:top; }
    .bk-rows td:last-child { text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; }
    .bk-rows tr.total td { border-top:1px solid var(--line); padding-top:12px; font-weight:700; font-size:1rem; color:#111827; }

    .bk-dl { display:grid; grid-template-columns:96px minmax(0,1fr); gap:8px 12px; margin:0; }
    .bk-dl dt { font-weight:400; color:var(--ink3); font-size:.8rem; }
    .bk-dl dd { margin:0; overflow-wrap:anywhere; }
    .bk-dl a { color:#111827; }

    .bk-mail { padding:11px 18px; border-bottom:1px solid var(--line); }
    .bk-mail:last-child { border-bottom:0; }
    .bk-paybar { margin-top:14px; padding:14px 16px; background:#F7F8FA; border-radius:12px; }
    .bk-progress { height:6px; background:#E5E7EB; border-radius:999px; overflow:hidden; }
    .bk-progress span { display:block; height:100%; background:linear-gradient(90deg, #16A34A, #22C55E); border-radius:999px; transition:width .4s; }
    .bk-pay { display:flex; gap:12px; align-items:flex-start; padding:12px 0; border-bottom:1px solid var(--line); }
    .bk-pay:last-of-type { border-bottom:0; }
    .bk-pay .ic { width:34px; height:34px; border-radius:10px; background:#FBF6E6; color:var(--gold7); display:flex; align-items:center; justify-content:center; flex:none; }
    .bk-inv { display:flex; gap:12px; align-items:center; flex-wrap:wrap; padding:12px 14px; border:1px solid var(--line); border-radius:10px; margin-bottom:10px; }
    .bk-inv .ic { width:36px; height:36px; border-radius:10px; display:flex; align-items:center; justify-content:center; flex:none; font-size:1.05rem; }
    .bk-nrow { display:flex; gap:10px; align-items:center; padding:10px 14px; border-radius:10px; background:#ECFDF3; color:#166534; margin-bottom:10px; }
    .bk-tl { list-style:none; margin:0; padding:0; }
    .bk-tl li { position:relative; padding:0 0 12px 20px; }
    .bk-tl li:last-child { padding-bottom:0; }
    .bk-tl li::before { content:''; position:absolute; left:3px; top:5px; width:8px; height:8px; border-radius:50%; background:var(--gold); }
    .bk-tl li:not(:last-child)::after { content:''; position:absolute; left:6.5px; top:16px; bottom:2px; width:1px; background:var(--line2); }
</style>
