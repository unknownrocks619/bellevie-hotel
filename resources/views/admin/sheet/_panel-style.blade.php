{{-- Styles of the guest panel (_panel and the partials it includes). Everything is scoped under .dx; strong borders and titles on white on purpose. --}}
<style>
    #csPanelBody { display:flex; flex-direction:column; }
    #csPanelBody > .dx { flex:1 0 auto; }
    .dx {
        --b1:#B8C0CA;      /* card and control borders: strong enough to see on white */
        --b2:#CBD2DA;      /* dividers between big blocks */
        --b3:#DDE2E8;      /* dividers between rows */
        --t1:#0D1B2A;      /* titles, figures */
        --t2:#374151;      /* labels */
        --t3:#556070;      /* secondary text (6:1 on white) */
        --red:#B91C1C;  --redbg:#FEF2F2;  --redbd:#F2B4B4;
        --grn:#15803D;  --grnbg:#ECFDF3;  --grnbd:#9FD9B5;
        --amb:#B45309;  --ambbg:#FFF6E5;  --ambbd:#F0C27A;
        --blu:#1D4ED8;  --blubg:#EFF6FF;  --blubd:#B3CBF6;
        --pur:#6D28D9;  --purbg:#F4EFFE;  --purbd:#CDBBF3;
        font-size:.9rem; color:var(--t1); position:relative; display:flex; flex-direction:column;
    }
    .dx *, .dx *::before, .dx *::after { box-sizing:border-box; }
    .dx button { font-family:inherit; }
    .dx .num { font-variant-numeric:tabular-nums; }
    .dx .muted { color:var(--t3); }
    .dx .sm { font-size:.8rem; }

    /* ---------- header ---------- */
    .dx-head { padding:16px 24px 14px; background:#fff; border-bottom:1px solid var(--b2); }
    .dx-crumb { display:flex; justify-content:space-between; align-items:center; font-size:.8rem; color:var(--t3); min-height:22px; }
    .dx-crumb a { color:var(--t2) !important; font-weight:600; text-decoration:underline; text-underline-offset:2px; }
    .dx-id { display:flex; align-items:center; gap:12px; margin:8px 0 11px; }
    .dx-room, a.dx-room, a.dx-room:hover { background:var(--t1); color:#fff !important; border-radius:10px; padding:3px 13px; font-weight:700; font-size:1.2rem; line-height:1.4; flex:none; text-decoration:none; }
    .dx-name { font-size:1.4rem; font-weight:700; line-height:1.2; min-width:0; overflow-wrap:anywhere; }
    .dx-chips { display:flex; flex-wrap:wrap; gap:8px; align-items:center; }
    .dx-chip { display:inline-flex; align-items:center; gap:6px; height:26px; padding:0 11px; border-radius:999px; font-size:.78rem; font-weight:700; border:1px solid var(--b1); background:#fff; color:var(--t2); white-space:nowrap; }
    .dx-chip.navy  { background:#E8EDF3; border-color:#B6C2D0; color:var(--t1); }
    .dx-chip.blue  { background:var(--blubg); border-color:var(--blubd); color:var(--blu); }
    .dx-chip.amber { background:var(--ambbg); border-color:var(--ambbd); color:#7C3A0A; }
    .dx-chip.grey  { background:#F1F3F5; border-color:var(--b1); color:var(--t2); }
    .dx-chip.red   { background:var(--redbg); border-color:var(--redbd); color:var(--red); }
    .dx-chip .dot { width:8px; height:8px; border-radius:50%; background:currentColor; }
    .dx-co { display:inline-flex; align-items:center; height:26px; padding:0 11px; border-radius:7px; font-size:.78rem; font-weight:700; letter-spacing:.02em; }
    .dx-x { border:0; background:none; width:32px; height:32px; border-radius:8px; color:var(--t2); font-size:1.1rem; display:inline-flex; align-items:center; justify-content:center; padding:0; }
    .dx-x:hover { background:#EEF1F4; color:var(--t1); }

    /* ---------- alerts ---------- */
    .dx-alert { display:flex; gap:12px; align-items:flex-start; padding:12px 24px; border-bottom:1px solid; font-size:.86rem; line-height:1.4; }
    .dx-alert > i { font-size:1.15rem; margin-top:1px; flex:none; }
    .dx-alert b { font-weight:700; }
    .dx-alert.amber { background:var(--ambbg); border-color:var(--ambbd); color:#7C3A0A; }
    .dx-alert.red   { background:var(--redbg); border-color:var(--redbd); color:#7F1D1D; }
    .dx-alert .go { margin-left:auto; flex:none; }

    /* ---------- stay strip ---------- */
    .dx-stay { display:grid; grid-template-columns:1.15fr 1fr 1.2fr 1fr .7fr; background:#F5F7F9; border-bottom:1px solid var(--b2); }
    .dx-stay > div { padding:12px 16px; border-right:1px solid var(--b2); min-width:0; }
    .dx-stay > div:first-child { padding-left:24px; } .dx-stay > div:last-child { border-right:0; padding-right:24px; }
    .dx-stay .l { font-size:.7rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:var(--t3); }
    .dx-stay .v { font-weight:700; font-size:1rem; margin-top:3px; white-space:nowrap; }
    .dx-stay .s { font-size:.76rem; color:var(--t3); margin-top:1px; line-height:1.25; }

    /* ---------- the bill card ---------- */
    .dx-bill { display:grid; grid-template-columns:1.5fr 1fr; margin:18px 24px 6px; border:1px solid var(--b1); border-radius:14px; overflow:hidden; background:#fff; box-shadow:0 1px 2px rgba(13,27,42,.07); }
    .dx-bill .l { padding:14px 18px 12px; }
    .dx-bill .r { padding:14px 18px; border-left:1px solid var(--b1); display:flex; flex-direction:column; justify-content:center; gap:4px; }
    .dx-cap { font-size:.72rem; font-weight:700; letter-spacing:.07em; text-transform:uppercase; color:var(--t2); display:flex; justify-content:space-between; align-items:center; margin-bottom:6px; }
    .dx-cap .asof { text-transform:none; letter-spacing:0; font-weight:600; color:var(--t3); }
    .dx-ln { display:flex; justify-content:space-between; align-items:baseline; gap:10px; padding:6px 0; border-bottom:1px solid var(--b3); font-size:.92rem; }
    .dx-ln .n { color:var(--t1); font-weight:600; display:flex; align-items:center; gap:7px; min-width:0; flex-wrap:wrap; }
    .dx-ln .n small { font-weight:500; color:var(--t3); font-size:.78rem; }
    .dx-ln .a { font-weight:700; font-variant-numeric:tabular-nums; }
    .dx-ln .a.zero { color:var(--t3); font-weight:500; }
    .dx-ln.tot { border-bottom:0; border-top:2px solid var(--t1); margin-top:4px; padding-top:8px; font-size:1rem; }
    .dx-ln.tot .n, .dx-ln.tot .a { font-weight:800; }
    .dx-ln.paid { border-bottom:0; padding-top:4px; } .dx-ln.paid .n, .dx-ln.paid .a { color:var(--grn); }
    .dx-plus { border:1px solid var(--b1); background:#fff; color:var(--t2); width:22px; height:22px; border-radius:6px; display:inline-flex; align-items:center; justify-content:center; font-size:.8rem; padding:0; cursor:pointer; }
    .dx-plus:hover { background:var(--t1); color:#fff; border-color:var(--t1); }
    .dx-bal .k { font-size:.74rem; font-weight:800; letter-spacing:.08em; text-transform:uppercase; }
    .dx-bal .v { font-size:2.1rem; font-weight:800; line-height:1.1; font-variant-numeric:tabular-nums; }
    .dx-bal .s { font-size:.82rem; font-weight:500; }
    .dx-bill .r.due    { background:var(--redbg); } .dx-bill .r.due .k, .dx-bill .r.due .v { color:var(--red); } .dx-bill .r.due .s { color:#7F1D1D; }
    .dx-bill .r.paid   { background:var(--grnbg); } .dx-bill .r.paid .k, .dx-bill .r.paid .v { color:var(--grn); } .dx-bill .r.paid .s { color:#14532D; }
    .dx-bill .r.credit { background:var(--blubg); } .dx-bill .r.credit .k, .dx-bill .r.credit .v { color:var(--blu); } .dx-bill .r.credit .s { color:#1E3A8A; }
    .dx-bill .r.zero { background:#F5F7F9; }
    .dx-meter { height:8px; border-radius:99px; background:rgba(0,0,0,.12); overflow:hidden; margin:8px 0 4px; }
    .dx-meter i { display:block; height:100%; background:var(--grn); border-radius:99px; }
    .dx-bill .r.due .dx-meter i { background:#E25555; }
    .dx-link { border:0; background:none; padding:0; font-size:.8rem; font-weight:700; color:var(--t1); text-decoration:underline; text-underline-offset:2px; cursor:pointer; text-align:left; }
    .dx-link:hover { color:#000; }

    /* ---------- tabs ---------- */
    .dx-tabs { position:sticky; top:0; z-index:5; display:flex; gap:2px; padding:0 24px; margin-top:12px; background:#fff; border-bottom:2px solid var(--b2); overflow-x:auto; }
    .dx-tab { position:relative; border:0; background:none; padding:12px 14px 11px; font-weight:700; font-size:.9rem; color:var(--t3); white-space:nowrap; display:inline-flex; align-items:center; gap:7px; border-bottom:3px solid transparent; margin-bottom:-2px; cursor:pointer; }
    .dx-tab:hover { color:var(--t1); }
    .dx-tab.on { color:var(--t1); border-bottom-color:var(--t1); }
    .dx-tab .n { background:#E8EDF3; color:var(--t1); border-radius:99px; font-size:.72rem; padding:0 8px; line-height:19px; font-weight:700; }
    .dx-tab .n.red { background:var(--red); color:#fff; } .dx-tab .n.amber { background:var(--amb); color:#fff; }
    .dx-panes { padding:18px 24px 24px; flex:1; }
    .dx-pane[hidden], .dx-panel[hidden] { display:none; }

    /* ---------- pane content ---------- */
    .dx-h { display:flex; align-items:center; gap:10px; margin:0 0 8px; flex-wrap:wrap; }
    .dx-h .t { font-size:1rem; font-weight:800; color:var(--t1); display:flex; align-items:center; gap:8px; }
    .dx-h .t i { color:var(--t2); }
    .dx-h .c { background:#E8EDF3; color:var(--t1); border-radius:99px; padding:0 9px; font-size:.74rem; font-weight:700; line-height:20px; }
    .dx-h .sub { margin-left:auto; font-weight:700; font-variant-numeric:tabular-nums; }
    .dx-h .btn-r { margin-left:auto; display:flex; gap:8px; align-items:center; }
    .dx-h .sub + .btn-r { margin-left:12px; }
    .dx-gap { height:22px; }
    .dx-hint { margin-top:8px; }
    .dx-hint .dx-link { font-size:inherit; }
    .dx-list { border:1px solid var(--b1); border-radius:12px; background:#fff; overflow:hidden; }
    .dx-row { display:flex; align-items:center; gap:10px; padding:10px 14px; border-bottom:1px solid var(--b3); font-size:.9rem; min-height:46px; }
    .dx-row:last-child { border-bottom:0; }
    .dx-row .d { color:var(--t3); width:46px; flex:none; font-variant-numeric:tabular-nums; font-weight:600; }
    .dx-row .t { flex:1; min-width:0; overflow-wrap:anywhere; }
    .dx-row .t small { display:block; color:var(--t3); font-size:.78rem; }
    .dx-row .t small.dx-by { color:var(--t2); font-weight:600; }
    .dx-row .a { font-weight:700; font-variant-numeric:tabular-nums; white-space:nowrap; }
    .dx-row .a.in { color:var(--grn); } .dx-row .a.out { color:var(--pur); }
    .dx-row form { margin:0; }
    .dx-ic { border:0; background:none; width:28px; height:28px; border-radius:7px; color:var(--t3); display:inline-flex; align-items:center; justify-content:center; font-size:.95rem; padding:0; text-decoration:none; cursor:pointer; flex:none; }
    .dx-ic:hover { background:#EEF1F4; color:var(--t1); } .dx-ic.del:hover { background:var(--redbg); color:var(--red); } .dx-ic.sp:hover { background:var(--blubg); color:var(--blu); }
    .dx-empty { border:1px dashed var(--b1); border-radius:12px; padding:16px; color:var(--t2); background:#FAFBFC; font-size:.88rem; }
    .dx-kind { display:inline-flex; align-items:center; gap:4px; height:22px; padding:0 9px; border-radius:6px; font-size:.72rem; font-weight:700; background:#E8EDF3; color:var(--t1); white-space:nowrap; flex:none; }
    .dx-kind.green { background:var(--grnbg); color:var(--grn); border:1px solid var(--grnbd); } .dx-kind.purple { background:var(--purbg); color:var(--pur); border:1px solid var(--purbd); }
    .dx-kind.red { background:var(--redbg); color:var(--red); border:1px solid var(--redbd); } .dx-kind.amber { background:var(--ambbg); color:var(--amb); border:1px solid var(--ambbd); } .dx-kind.navy { background:#E8EDF3; color:var(--t1); border:1px solid #B6C2D0; }
    .cp-sig { display:block; height:34px; max-width:150px; margin-top:4px; border:1px solid var(--b3); border-radius:6px; background:#fff; }

    /* buttons: the same family as the sheet's cs-btn, a little bigger for the actions of the moment */
    .dx-btn, .dx .cs-btn { display:inline-flex; align-items:center; justify-content:center; gap:7px; height:38px; padding:0 16px; border-radius:9px; border:1px solid var(--b1); background:#fff; color:var(--t1); font-weight:700; font-size:.88rem; white-space:nowrap; cursor:pointer; text-decoration:none; }
    .dx-btn:hover, .dx .cs-btn:hover { background:#F5F7F9; border-color:#8E99A6; color:var(--t1); }
    .dx-btn.sm, .dx .cs-btn.sm { height:30px; padding:0 11px; font-size:.8rem; border-radius:8px; }
    .dx-btn.gold, .dx .cs-btn.gold { background:#C9A227; border-color:#C9A227; color:#fff; } .dx-btn.gold:hover, .dx .cs-btn.gold:hover { background:#B8931F; border-color:#B8931F; color:#fff; }
    .dx-btn.dark, .dx .cs-btn.dark { background:var(--t1); border-color:var(--t1); color:#fff; } .dx-btn.dark:hover, .dx .cs-btn.dark:hover { background:#17293d; color:#fff; }
    .dx-btn.red { background:var(--red); border-color:var(--red); color:#fff; } .dx-btn.red:hover { background:#991B1B; border-color:#991B1B; color:#fff; }
    .dx-btn.danger, .dx .cs-btn.danger { color:var(--red); border-color:var(--redbd); } .dx-btn.danger:hover, .dx .cs-btn.danger:hover { background:var(--redbg); }
    .dx-btn[disabled], .dx .cs-btn:disabled { opacity:.5; cursor:not-allowed; }
    .dx .cs-pill { height:24px; font-weight:700; }

    /* ---------- people ---------- */
    .dx-person { display:flex; align-items:center; gap:12px; padding:12px 14px; border-bottom:1px solid var(--b3); }
    .dx-person:last-child { border-bottom:0; }
    .dx-person .who { flex:1; min-width:0; overflow-wrap:anywhere; }
    .dx-person form { margin:0; }
    .dx-av { width:36px; height:36px; border-radius:50%; background:#E8EDF3; color:var(--t1); font-weight:800; display:flex; align-items:center; justify-content:center; flex:none; }
    .dx-note { display:flex; gap:10px; align-items:flex-start; border:1px solid var(--ambbd); background:var(--ambbg); color:#7C3A0A; border-radius:10px; padding:10px 12px; font-size:.85rem; margin-top:12px; }
    .dx-person-form { padding:0 14px 12px; border-bottom:1px solid var(--b3); }
    .dx-person-form[hidden] { display:none; }

    /* ---------- forms: the 12-column grid the guest fields, the move form and the invoice form are built on ---------- */
    .dx .cp-form, .dx-form { display:grid; grid-template-columns:repeat(12,1fr); gap:12px 14px; align-items:start; }
    .dx .cp-form { margin:12px 0 4px; padding:16px; background:#FAFBFC; border:1px solid var(--b1); border-radius:12px; }
    .dx .cp-form .cp-add-t { grid-column:1 / -1; font-weight:800; font-size:.9rem; color:var(--t1); margin-bottom:-2px; }
    .cp-f, .dx-f { min-width:0; display:flex; flex-direction:column; gap:5px; }
    .cp-f.cs-small, .cp-f.cs-muted { display:block; }   /* a hint line with an icon in front of its text, not a field */
    .dx .cp-form .cs-small.cs-muted { line-height:1.4; }
    .dx-f { grid-column:span 6; }
    .cp-f.c4, .dx-f.c4 { grid-column:span 4; } .cp-f.c6 { grid-column:span 6; } .cp-f.c8, .dx-f.c8 { grid-column:span 8; } .cp-f.c12, .dx-f.c12 { grid-column:1 / -1; } .cp-f.end, .dx-f.end { justify-content:flex-end; align-self:end; }
    .dx .cs-l, .dx-f label, .dx-lab { font-size:.78rem; font-weight:700; color:var(--t2); margin:0; }
    .dx-f label small, .dx-lab small { font-weight:500; color:var(--t3); }
    .dx .form-control, .dx .form-select { height:40px; border:1px solid var(--b1); border-radius:8px; font-size:.92rem; color:var(--t1); background-color:#fff; }
    .dx textarea.form-control { height:auto; }
    .dx .form-control:focus, .dx .form-select:focus { border-color:#C9A227; box-shadow:0 0 0 3px rgba(201,162,39,.2); }
    .dx .input-group-text { border:1px solid var(--b1); background:#F1F3F5; color:var(--t2); font-weight:700; }
    .dx .cp-form .cs-btn { height:40px; }
    .dx .cs-hint, .dx .cs-small { color:var(--t3); }
    .dx-seg { display:flex; border:1px solid var(--b1); border-radius:9px; overflow:hidden; background:#fff; }
    .dx-seg label { flex:1; margin:0; position:relative; }
    .dx-seg input { position:absolute; opacity:0; inset:0; margin:0; cursor:pointer; }
    .dx-seg label span { display:flex; align-items:center; justify-content:center; gap:6px; height:40px; font-weight:700; font-size:.86rem; color:var(--t2); background:#fff; border-right:1px solid var(--b1); }
    .dx-seg label:last-child span { border-right:0; }
    .dx-seg input:checked + span { background:var(--t1); color:#fff; }
    .dx-seg input:focus-visible + span { outline:2px solid #C9A227; outline-offset:-2px; }
    .dx-btns { display:flex; gap:8px; justify-content:flex-end; margin-top:14px; flex-wrap:wrap; }
    .dx-add > summary { list-style:none; margin-top:12px; width:max-content; } .dx-add > summary::-webkit-details-marker { display:none; }
    .cp-roomrow { display:flex; align-items:center; gap:12px; flex-wrap:wrap; min-height:40px; }
    .cp-keycard { display:grid; gap:8px; } .cp-keycard[hidden] { display:none; }
    .cp-kc { border:1px solid var(--b2); border-radius:10px; padding:9px 12px; background:#FCFCFD; display:grid; gap:2px; }

    /* ---------- manage rows (native <details>) ---------- */
    .dx-act { border:1px solid var(--b1); border-radius:12px; background:#fff; margin-bottom:10px; overflow:hidden; }
    .dx-act > .hd, .dx-act > summary.hd { display:flex; align-items:center; gap:12px; padding:12px 14px; cursor:pointer; width:100%; border:0; background:#fff; text-align:left; list-style:none; }
    .dx-act > summary.hd::-webkit-details-marker { display:none; }
    .dx-act > .hd:hover { background:#FAFBFC; }
    .dx-act > .hd.static { cursor:default; } .dx-act > .hd.static:hover { background:#fff; }
    .dx-act .ico { width:36px; height:36px; border-radius:9px; background:#E8EDF3; color:var(--t1); display:flex; align-items:center; justify-content:center; font-size:1.05rem; flex:none; }
    .dx-act .tt { flex:1; min-width:0; } .dx-act .tt b { display:block; font-size:.92rem; } .dx-act .tt span { display:block; color:var(--t3); font-size:.8rem; }
    .dx-act .hd form { margin:0; flex:none; }
    .dx-act .ch { color:var(--t2); transition:transform .15s; } .dx-act[open] > summary .ch { transform:rotate(180deg); }
    .dx-act > .bd { padding:14px 16px 16px; border-top:1px solid var(--b3); }
    .dx-act > .bd[hidden] { display:none; }
    .dx-act .bd .cp-form { margin:0; padding:0; background:none; border:0; }
    .dx-act.dis > .hd { opacity:.8; } .dx-act.dis .ico { background:#F1F3F5; color:var(--t3); }
    .dx-act.danger .ico { background:var(--redbg); color:var(--red); }

    /* ---------- history timeline ---------- */
    .dx-tl { position:relative; margin:4px 0 0 8px; padding-left:22px; border-left:2px solid var(--b2); }
    .dx-ev { position:relative; padding:0 0 16px; }
    .dx-ev::before { content:""; position:absolute; left:-29px; top:3px; width:12px; height:12px; border-radius:50%; background:#fff; border:3px solid var(--t1); }
    .dx-ev.green::before { border-color:var(--grn); } .dx-ev.red::before { border-color:var(--red); } .dx-ev.amber::before { border-color:var(--amb); } .dx-ev.blue::before { border-color:var(--blu); } .dx-ev.purple::before { border-color:var(--pur); } .dx-ev.grey::before { border-color:#8E99A6; }
    .dx-ev .w { font-size:.78rem; color:var(--t3); font-weight:600; font-variant-numeric:tabular-nums; }
    .dx-ev .x { font-size:.9rem; margin-top:2px; overflow-wrap:anywhere; }

    /* ---------- the bar at the bottom: forms of the moment open above it ---------- */
    .dx-dock { position:sticky; bottom:0; z-index:8; margin-top:auto; background:#fff; box-shadow:0 -8px 24px rgba(13,27,42,.14); }
    .dx-panel { border-top:3px solid var(--t1); background:#fff; padding:16px 24px 18px; max-height:62vh; overflow:auto; }
    .dx-panel .ph { display:flex; align-items:center; justify-content:space-between; margin-bottom:12px; }
    .dx-panel .ph b { font-size:1.05rem; font-weight:800; } .dx-panel .ph b .muted { font-weight:600; font-size:.9rem; }
    .dx-datebar { display:flex; align-items:center; gap:10px; margin-bottom:12px; flex-wrap:wrap; } .dx-datebar label { white-space:nowrap; } .dx-datebar input { max-width:170px; }
    .dx-cap2 { margin-bottom:6px; text-transform:uppercase; letter-spacing:.06em; font-size:.72rem; }
    .dx-will { list-style:none; margin:0 0 4px; padding:0; border:1px solid var(--b1); border-radius:12px; overflow:hidden; }
    .dx-will li { display:flex; gap:12px; padding:10px 14px; border-bottom:1px solid var(--b3); font-size:.88rem; line-height:1.4; align-items:flex-start; }
    .dx-will li:last-child { border-bottom:0; }
    .dx-will li > i { font-size:1.1rem; flex:none; margin-top:1px; color:var(--t2); }
    .dx-will li.warn { background:var(--ambbg); } .dx-will li.warn > i { color:var(--amb); }
    .dx-will li.bad  { background:var(--redbg); } .dx-will li.bad > i { color:var(--red); }
    .dx-will li.good { background:var(--grnbg); } .dx-will li.good > i { color:var(--grn); }
    .dx-will .fig { margin-left:auto; font-weight:800; white-space:nowrap; font-variant-numeric:tabular-nums; }
    .dx-bar { display:flex; align-items:center; gap:10px; padding:12px 24px; border-top:1px solid var(--b1); background:#fff; flex-wrap:wrap; }
    .dx-bar .say { flex:1; min-width:150px; line-height:1.25; }
    .dx-bar .say b { font-size:.95rem; font-weight:800; display:block; }
    .dx-bar .say span { font-size:.78rem; color:var(--t3); }
    .dx-bar.due .say b { color:var(--red); } .dx-bar.paid .say b { color:var(--grn); } .dx-bar.credit .say b { color:var(--blu); }
    .dx-dock.due .dx-bar { border-top:3px solid var(--red); } .dx-dock.paid .dx-bar { border-top:3px solid var(--grn); } .dx-dock.credit .dx-bar { border-top:3px solid var(--blu); } .dx-dock.neutral .dx-bar { border-top:3px solid var(--b1); }

    /* ---------- the invoices block (_panel-invoices) ---------- */
    .dx .cp-ic { display:inline-flex; align-items:center; justify-content:center; text-decoration:none; }
    .cp-warn { color:#7C3A0A; background:var(--ambbg); border:1px solid var(--ambbd); border-radius:10px; padding:9px 12px; margin:10px 0; }
    .cp-left { display:flex; align-items:baseline; gap:10px; margin:12px 0 10px; } .cp-left span { font-weight:700; color:var(--t2); } .cp-left b { font-size:1.15rem; font-variant-numeric:tabular-nums; } .cp-left small { color:var(--t3); }
    .cp-new > summary { list-style:none; display:inline-flex; width:max-content; } .cp-new > summary::-webkit-details-marker { display:none; }
    .cp-item { background:#fff; border:1px solid var(--b1); border-radius:10px; padding:4px 12px; gap:0 !important; }
    .cp-tick { display:flex; align-items:flex-start; gap:10px; padding:7px 0; margin:0; font-size:.9rem; cursor:pointer; }
    .cp-tick input { flex:none; margin-top:3px; } .cp-tick span { flex:1; min-width:0; } .cp-tick b { font-variant-numeric:tabular-nums; }
    .cp-upto { display:flex; align-items:center; gap:8px; padding:0 0 8px 28px; } .cp-upto .cs-l { white-space:nowrap; } .cp-upto input { max-width:170px; height:34px !important; }
    .cp-consent { color:#7C3A0A; background:var(--ambbg); border:1px solid var(--ambbd); border-radius:10px; padding:9px 11px; }
    .cp-sum div { display:flex; justify-content:space-between; font-variant-numeric:tabular-nums; } .cp-sum .grand { border-top:1px solid var(--b1); padding-top:6px; font-size:1.05rem; }
    .cp-unnamed { margin-top:12px; font-size:.85rem; color:#7C3A0A; background:var(--ambbg); border:1px solid var(--ambbd); border-radius:10px; padding:10px 12px; }

    @media (max-width: 700px) {
        .dx-stay { grid-template-columns:1fr 1fr; } .dx-stay > div:last-child { grid-column:1 / -1; } .dx-stay > div { border-bottom:1px solid var(--b2); } .dx-stay > div:first-child { padding-left:16px; } .dx-stay > div:last-child { padding-right:16px; }
        .dx-bill { grid-template-columns:1fr; margin-left:16px; margin-right:16px; } .dx-bill .r { border-left:0; border-top:1px solid var(--b1); }
        .dx-head, .dx-alert, .dx-panel, .dx-bar { padding-left:16px; padding-right:16px; } .dx-tabs { padding:0 16px; } .dx-panes { padding:16px; }
        .cp-f.c4, .cp-f.c6, .cp-f.c8, .dx-f.c4, .dx-f.c8, .dx-f { grid-column:1 / -1; }
    }
</style>
