{{-- Scoped styles of the lead page (.ld-*, the in-place edit cards .ov-*, the email composer .em-*). Shared base: admin/leads/_ui. --}}
<style>
    .lx, .modal { --lx-line:#ECEEF1; --lx-line2:#E3E6EA; --lx-ink:#111827; --lx-ink2:#4B5563; --lx-ink3:#9CA3AF; --lx-gold:#C9A227; --lx-gold50:#FBF6E6; --lx-gold100:#F3E6B8; --lx-gold700:#8A6D12; --lx-navy:#0D1B2A; }  /* modals sit outside the page wrapper in some layouts */

    /* Top line and hero */
    .ld-top { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; font-size:.78rem; color:var(--lx-ink3); margin-bottom:10px; }
    .ld-top a { color:var(--lx-ink2); text-decoration:none; } .ld-top a:hover { color:var(--lx-ink); }
    /* The header is one card with the facts and the progress strip (same look as the company account header): who and the actions on top */
    .ld-hero { display:flex; justify-content:space-between; align-items:center; gap:14px 20px; flex-wrap:wrap; padding:18px; }
    .ld-who { display:flex; gap:16px; align-items:center; min-width:0; flex:1 1 420px; }
    .ld-logo { width:52px; height:52px; border-radius:12px; background:var(--lx-gold50); color:var(--lx-gold700); display:flex; align-items:center; justify-content:center; font-weight:700; font-size:1.05rem; flex:none; }
    .ld-name { font-family:'Playfair Display',serif; font-size:1.4rem; margin:0; line-height:1.2; overflow-wrap:anywhere; }
    .ld-subline { color:var(--lx-ink3); margin-top:2px; font-size:.8rem; }
    .ld-badges { display:flex; flex-wrap:wrap; align-items:center; gap:6px; margin-top:8px; }
    .ld-tag { display:inline-flex; align-items:center; gap:4px; font-size:.72rem; color:var(--lx-ink2); background:#F3F4F6; border-radius:6px; padding:1px 7px; white-space:nowrap; text-decoration:none; }
    a.ld-tag:hover { background:#E9EBEE; color:var(--lx-ink); }
    .ld-actions { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
    .lx .lx-btn.main { background:var(--lx-navy); border-color:var(--lx-navy); color:#fff; height:36px; padding:0 16px; font-weight:600; }
    .lx .lx-btn.main:hover { background:#17293d; color:#fff; }
    .lx .ld-actions .lx-btn.icon { width:36px; height:36px; }
    .lx .ld-actions .lx-btn:not(.main) { height:36px; }
    .lx .lx-btn.is-off { opacity:.45; cursor:not-allowed; }
    .lx .lx-btn.success { color:#15803D; border-color:#BBE5C8; }
    .ld-pill-btn { border:0; cursor:pointer; transition:filter .15s, box-shadow .15s; } .ld-pill-btn:hover, .ld-pill-btn[aria-expanded="true"] { filter:brightness(.96); box-shadow:0 0 0 2px #fff, 0 0 0 3px currentColor; } .ld-pill-btn .caret { font-size:.62rem; opacity:.75; margin-left:2px; }
    .ld-st-menu { width:320px; max-width:calc(100vw - 32px); padding:8px; border:1px solid var(--lx-line); border-radius:14px; box-shadow:0 12px 32px rgba(16,24,40,.14), 0 2px 6px rgba(16,24,40,.06); margin-top:8px !important; }
    .ld-st-h, .ld-st-sep { padding:6px 10px 8px; font-size:.68rem; text-transform:uppercase; letter-spacing:.07em; font-weight:700; color:var(--lx-ink3); }
    .ld-st-sep { margin:6px 0 0; padding:8px 10px 6px; border-top:1px solid var(--lx-line); }
    .ld-st-opt { display:flex; align-items:center; gap:12px; width:100%; padding:8px 10px; border:0; background:transparent; border-radius:10px; text-align:left; cursor:pointer; color:var(--lx-ink); }
    .ld-st-opt:hover { background:#F5F6F8; }
    .ld-st-opt.is-now, .ld-st-opt.ld-own-now { background:#F5F6F8; cursor:default; }
    .ld-st-opt.is-off { opacity:.5; cursor:not-allowed; } .ld-st-opt.is-off:hover { background:transparent; }
    .ld-st-opt .ic { width:32px; height:32px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:.95rem; flex:none; }
    .ld-st-opt .tx { display:flex; flex-direction:column; min-width:0; flex:1; }
    .ld-st-opt .tx b { font-size:.88rem; font-weight:600; line-height:1.25; }
    .ld-st-opt .tx small { font-size:.75rem; color:var(--lx-ink3); line-height:1.3; }
    .ld-st-opt .ok { color:var(--lx-gold); font-size:1.05rem; }
    .ld-st-f { display:flex; gap:8px; margin:8px 2px 2px; padding:10px; border-radius:10px; background:#FAFAFB; font-size:.73rem; color:var(--lx-ink3); line-height:1.4; }
    .ld-st-f i { color:var(--lx-gold); margin-top:1px; }
    .ld-menu { border-radius:10px; font-size:.85rem; min-width:250px; }
    .ld-menu .dropdown-item { display:flex; align-items:center; gap:0; }
    .ld-menu .dropdown-item.now { font-weight:600; background:#F3F4F6; color:#111827; }
    .ld-menu form { margin:0; }

    /* The card: hero on top, the five facts in one row (label, big value, small note), the display-only progress strip as its bottom row */
    .ld-sum { background:#fff; border:1px solid #CBD2DA; border-radius:12px; margin:0 0 16px; overflow:visible; box-shadow:0 1px 2px rgba(13,27,42,.06); container-type:inline-size; }
    .ld-facts { display:grid; grid-template-columns:1.4fr 1fr 1fr 1.3fr 1.2fr; border-top:1px solid var(--lx-line); }
    .ld-fact { padding:16px 18px; min-width:0; }
    .ld-fact + .ld-fact { border-left:1px solid var(--lx-line); }
    .ld-fact .k { display:flex; align-items:center; gap:6px; font-size:.76rem; color:var(--lx-ink2); line-height:1.2; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .ld-fact .v { font-size:1.15rem; font-weight:600; line-height:1.25; margin-top:6px; overflow-wrap:anywhere; font-variant-numeric:tabular-nums; }
    .ld-fact .s { font-size:.72rem; line-height:1.3; color:var(--lx-ink3); margin-top:4px; overflow-wrap:anywhere; }
    .ld-fact.fu.over .k, .ld-fact.fu.over .v, .ld-fact.fu.over .s { color:#B91C1C; } .ld-fact.fu.over .s { font-weight:600; }
    .ld-fact.fu.soon .s { color:#B45309; font-weight:600; } .ld-fact.fu.none .v { color:var(--lx-ink3); font-weight:500; } .ld-fact.fu.ok .v { color:#15803D; }
    .ld-fact .own { display:flex; align-items:center; gap:6px; min-height:29px; font-size:1rem; }
    .ld-fact .own .dropdown { margin-left:-2px; min-width:0; max-width:100%; }   /* the pull-left sits on the wrapper: on the button it squeezed the name to "Ad…" */
    .ld-fact .own form { margin:0; display:flex; align-items:center; gap:6px; min-width:0; }
    .ld-fact .own .lx-btn.sm { height:26px; padding:0 10px; font-size:.75rem; }
    .ld-own-btn { display:inline-flex; align-items:center; gap:6px; max-width:100%; height:28px; padding:0 6px 0 2px; border:0; background:transparent; border-radius:8px; font:inherit; font-weight:600; font-size:1rem; color:var(--lx-ink); cursor:pointer; transition:background .12s; }
    .ld-own-btn:hover, .ld-own-btn[aria-expanded="true"] { background:#F3F4F6; }
    .ld-own-btn .nm { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; } .ld-own-btn .caret { font-size:.65rem; color:var(--lx-ink3); }
    .ld-own-none { width:24px; height:24px; border-radius:50%; background:#F3F4F6; color:var(--lx-ink3); display:inline-flex; align-items:center; justify-content:center; font-size:.8rem; flex:none; }
    .ld-own-menu { width:280px; } .ld-own-list { max-height:300px; overflow-y:auto; }
    .ld-own-menu .ld-st-opt { padding:7px 10px; gap:10px; } .ld-own-menu .ld-st-opt .tx b { font-size:.86rem; }
    .ld-chips { display:flex; flex-wrap:wrap; align-items:center; gap:6px 8px; padding:4px 18px; min-height:32px; border-top:1px solid var(--lx-line); font-size:.75rem; }
    .ld-chips .lx-btn.sm { height:24px; padding:0 8px; font-size:.75rem; }
    .ld-chip-inv { background:var(--lx-navy); color:#fff; border-radius:999px; padding:2px 10px; font-size:.75rem; font-weight:600; display:inline-flex; align-items:center; gap:5px; line-height:1.5; }
    .ld-prog { border-radius:0 0 11px 11px; display:flex; align-items:center; gap:0; height:44px; padding:0 18px; background:#FAFAFB; border-top:1px solid var(--lx-line); cursor:default; user-select:none; overflow:hidden; }
    .ld-prog .ld-ps-lost { order:99; }
    .ld-ps { flex:0 0 auto; display:flex; appearance:none; background:none; border:0; padding:0; margin:0; font-family:inherit; text-align:left;  align-items:center; gap:6px; font-size:.78rem; color:var(--lx-ink3); white-space:nowrap; }
    .ld-ln { flex:1 1 14px; min-width:14px; height:2px; background:var(--lx-line2); margin:0 8px; border-radius:2px; } .ld-ln.on { background:var(--lx-gold); }
    .ld-ps.is-click { cursor:pointer; border-radius:6px; }
    .ld-ps.is-click:hover .dot, .ld-ps.is-click:focus-visible .dot { border-color:var(--lx-navy); transform:scale(1.15); }
    .ld-ps.is-click:hover .l, .ld-ps.is-click:focus-visible .l { color:var(--lx-ink); text-decoration:underline; text-underline-offset:3px; }
    .ld-ps.is-click:focus-visible { outline:2px solid var(--lx-gold); outline-offset:3px; }
    .ld-ps .dot { transition:transform .12s, border-color .12s; }
    .ld-ps.is-off { cursor:not-allowed; }
    .ld-ps-lost { flex:none; display:inline-flex; align-items:center; gap:4px; margin-left:12px; height:26px; padding:0 9px; border:1px solid var(--lx-line2); background:#fff; border-radius:999px; font-size:.75rem; font-weight:600; color:var(--lx-ink2); cursor:pointer; }
    .ld-ps-lost:hover { color:#B91C1C; border-color:#F1B8B8; background:#FEF2F2; }
    .ld-ps .dot { flex:none; width:16px; height:16px; border-radius:50%; background:#fff; border:2px solid var(--lx-line2); display:flex; align-items:center; justify-content:center; font-size:.55rem; color:#fff; }
    .ld-ps.done .dot { background:var(--lx-gold); border-color:var(--lx-gold); }
    .ld-ps.cur .dot { border-color:var(--lx-navy); box-shadow:0 0 0 3px #0D1B2A14; }
    .ld-ps.cur .dot::after { content:''; width:6px; height:6px; border-radius:50%; background:var(--lx-navy); }
    .ld-ps.won .dot { background:#16A34A; border-color:#16A34A; }
    .ld-ps.lost .dot { background:#DC2626; border-color:#DC2626; }
    .ld-ps.lost .l { color:#B91C1C; }
    .ld-ps .l { font-weight:600; color:var(--lx-ink2); } .ld-ps.done .l, .ld-ps.cur .l { color:var(--lx-ink); }
    .ld-ps .n { font-size:.7rem; color:var(--lx-ink3); }
    /* Sized by the card's own width, so it also holds when the sidebar or a narrow window squeezes the page */
    @container (max-width:1000px) { .ld-ps .n { display:none; } }
    @container (max-width:900px) {
        .ld-facts { grid-template-columns:repeat(2, minmax(0,1fr)); }
        .ld-fact + .ld-fact { border-left:0; } .ld-fact:nth-child(2n) { border-left:1px solid var(--lx-line); } .ld-fact:nth-child(n+3) { border-top:1px solid var(--lx-line); }
        .ld-fact:last-child:nth-child(odd) { grid-column:1 / -1; border-left:0; }
        .ld-ps { font-size:.72rem; gap:4px; } .ld-ln { margin:0 5px; min-width:8px; flex-basis:8px; }
    }
    @container (max-width:480px) {
        .ld-ps-lost span { display:none; } .ld-ps-lost { margin-left:6px; padding:0 7px; }
        .ld-hero { padding:14px; } .ld-logo { width:44px; height:44px; font-size:.95rem; }
        .ld-facts { grid-template-columns:minmax(0,1fr); } .ld-fact:nth-child(2n) { border-left:0; } .ld-fact + .ld-fact { border-top:1px solid var(--lx-line); }
        .ld-prog { padding:0 10px; } .ld-ps .l { font-size:.66rem; } .ld-ps .dot { width:14px; height:14px; } .ld-ps.cur .l { display:inline; } .ld-ps:not(.cur):not(.done) .l { display:none; }
    }
    @media (max-width:575px) { .ld-name { font-size:1.25rem; } }

    /* Needs-attention banners, under the facts card on every tab */
    .ld-attn { display:flex; align-items:center; gap:16px; flex-wrap:wrap; background:#fff; border:1px solid var(--tone-line); border-left:5px solid var(--tone); border-radius:12px; padding:16px 20px; margin:0 0 14px; box-shadow:0 1px 2px rgba(16,24,40,.04); --tone:#DC2626; --tone-line:#FECACA; --tone-bg:#FEF2F2; --tone-ink:#991B1B; }
    .ld-attn.warn { --tone:#D97706; --tone-line:#FDE2B3; --tone-bg:#FEF5E7; --tone-ink:#92400E; }
    .ld-attn.ok { --tone:#16A34A; --tone-line:#BBE5C8; --tone-bg:#ECFDF3; --tone-ink:#15803D; }
    .ld-attn.grey { --tone:#6B7280; --tone-line:#E5E7EB; --tone-bg:#F3F4F6; --tone-ink:#374151; }
    .ld-attn.info { --tone:#2563EB; --tone-line:#DCE6FB; --tone-bg:#EFF4FF; --tone-ink:#1E40AF; }
    .ld-attn .ic { width:40px; height:40px; border-radius:50%; background:var(--tone-bg); color:var(--tone); display:flex; align-items:center; justify-content:center; font-size:1.15rem; flex:none; }
    .ld-attn .t { flex:1 1 260px; min-width:0; }
    .ld-attn .h { font-weight:700; color:var(--tone-ink); font-size:.98rem; }
    .ld-attn .d { color:#374151; font-size:.86rem; margin-top:2px; }
    .ld-attn .d a { color:inherit; text-decoration:underline; }
    .ld-attn .a { display:flex; gap:8px; flex-wrap:wrap; align-items:center; }
    .ld-attn .a form { margin:0; }

    /* Tabs and panes */
    .ld-tabs { display:flex; gap:4px; border-bottom:1px solid var(--lx-line); margin:22px 0; overflow-x:auto; scrollbar-width:none; }
    .ld-tabs::-webkit-scrollbar { display:none; }
    .ld-tabs button { flex:none; padding:11px 16px; color:var(--lx-ink2); font-weight:500; border:0; background:none; border-bottom:2px solid transparent; margin-bottom:-1px; white-space:nowrap; font-size:.86rem; }
    .ld-tabs button:hover { color:var(--lx-ink); }
    .ld-tabs button.active { color:var(--lx-ink); font-weight:600; border-bottom-color:var(--lx-gold); }
    .ld-tabs .n { color:var(--lx-ink3); font-size:.74rem; margin-left:4px; font-weight:500; }
    .ld-lazy { padding:44px 0; text-align:center; color:var(--lx-ink3); }
    .ld-lazy .spinner-border { width:1.2rem; height:1.2rem; border-width:2px; }

    /* Cards */
    .ld-two { display:grid; grid-template-columns:minmax(0,1.5fr) minmax(0,1fr); gap:20px; align-items:start; }
    .ld-pair { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr); gap:20px; align-items:start; }
    /* A card being edited stays in its own half: the fields stack in one column instead of the card growing across the row */
    .ld-pair .ov-form .row > * { flex:0 0 auto; width:100%; max-width:100%; }
    .ld-pair .ov-form .actions { flex-wrap:wrap; }
    .ld-pair .ld-card-h { flex-wrap:nowrap; padding:14px 16px; } .ld-pair .ld-card-h h3 { min-width:0; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; } .ld-pair .ld-card-b { padding:16px; }
    .ld-pair .ov-row { grid-template-columns:96px minmax(0,1fr); gap:10px; }
    @media (max-width:1199px) { .ld-pair { grid-template-columns:minmax(0,1fr); } }
    .ld-col { display:flex; flex-direction:column; gap:20px; min-width:0; }
    @media (max-width:899px) { .ld-two { grid-template-columns:minmax(0,1fr); } }
    .ld-card { background:#fff; border:1px solid #CBD2DA; border-radius:12px; min-width:0; scroll-margin-top:80px; box-shadow:0 1px 2px rgba(13,27,42,.06); }
    .ld-card.editing { border-color:var(--lx-gold100); box-shadow:0 0 0 3px rgba(201,162,39,.10); }
    .ld-card-h { display:flex; align-items:center; justify-content:space-between; gap:10px; padding:16px 22px; border-bottom:1px solid #DDE2E8; min-height:58px; flex-wrap:wrap; }
    .ld-card-h h3 { font-family:'Inter',sans-serif; font-size:.95rem; font-weight:700; letter-spacing:0; text-transform:none; line-height:1.25; font-variant-numeric:lining-nums tabular-nums; color:#0D1B2A; margin:0; padding-left:10px; border-left:3px solid var(--lx-gold700); display:flex; align-items:center; gap:8px; }
    .ld-card-b { padding:20px 22px; }
    .ld-sm { font-size:.76rem; color:var(--lx-ink3); }
    @media (max-width:699px) { .ld-card-b { padding:16px; } .ld-card-h { padding:14px 16px; } }

    /* Their enquiry */
    .ld-story { font-size:1rem; line-height:1.55; color:var(--lx-ink); }
    .ld-story-chips { display:flex; flex-wrap:wrap; gap:6px; margin-top:12px; }
    .ld-story-chips span { display:inline-flex; align-items:center; gap:6px; font-size:.78rem; color:var(--lx-ink2); background:#fff; border:1px solid var(--lx-line2); border-radius:999px; padding:3px 10px; }
    .ld-story-chips i { color:var(--lx-gold700); }
    .ld-quote { margin-top:16px; padding:12px 16px; border-left:3px solid var(--lx-gold100); background:#FCFCFD; border-radius:0 8px 8px 0; font-size:.9rem; color:var(--lx-ink2); }
    .ld-quote .m { font-size:.72rem; color:var(--lx-ink3); margin-bottom:4px; }
    .ld-quote .t { white-space:pre-line; overflow-wrap:break-word; }
    .ld-quote .acts { margin-top:10px; display:flex; gap:6px; }

    /* What is next */
    .ld-next { list-style:none; margin:0; padding:0; }
    .ld-next li { display:flex; gap:12px; align-items:flex-start; padding:9px 0; border-bottom:1px dashed var(--lx-line); }
    .ld-next li:last-child { border-bottom:0; }
    .ld-next .box { flex:none; width:20px; height:20px; border-radius:50%; border:2px solid var(--lx-line2); display:flex; align-items:center; justify-content:center; font-size:.65rem; color:#fff; margin-top:1px; }
    .ld-next .done .box { background:var(--lx-gold); border-color:var(--lx-gold); }
    .ld-next .cur .box { border-color:var(--lx-navy); }
    .ld-next .t { font-weight:600; } .ld-next .done .t { color:var(--lx-ink3); font-weight:500; }
    .ld-next .h { font-size:.78rem; color:var(--lx-ink3); }

    /* Quote tab */
    .ld-rates { width:100%; border-collapse:collapse; }
    .ld-rates td { padding:10px 0; border-bottom:1px dashed var(--lx-line); vertical-align:top; }
    .ld-rates tr:last-child td { border-bottom:0; }
    .ld-rates td + td { padding-left:12px; }
    .ld-rates .num { text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; }
    .ld-pf { display:flex; align-items:center; gap:12px; padding:10px 12px; border:1px solid var(--lx-line); border-radius:10px; }
    .ld-pf .ic { width:34px; height:34px; border-radius:8px; background:var(--lx-gold50); color:var(--lx-gold700); display:flex; align-items:center; justify-content:center; flex:none; }
    .ld-pf.old { opacity:.7; }
    .ld-pf form { margin:0; }
    .ld-inv-pdf { font-size:.72rem; }
    .ld-stack { display:flex; flex-direction:column; gap:20px; }

    /* Activity tab */
    .ld-linkbtn { border:0; background:none; padding:0 0 0 4px; color:var(--lx-gold700); font-weight:600; font-size:inherit; cursor:pointer; } .ld-linkbtn:hover { text-decoration:underline; }
    .ld-composer { border:1px solid var(--lx-line2); border-radius:10px; overflow:hidden; }
    .ld-composer .types { position:relative; display:flex; flex-wrap:wrap; gap:2px; padding:6px; border-bottom:1px solid var(--lx-line); background:#FCFCFD; }
    .ld-composer .types label { height:28px; padding:0 9px; border-radius:6px; color:var(--lx-ink2); display:flex; gap:5px; align-items:center; font-size:.78rem; cursor:pointer; margin:0; white-space:nowrap; }
    .ld-composer .types input:checked + label { background:#fff; color:var(--lx-ink); box-shadow:0 0 0 1px var(--lx-line2); font-weight:600; }
    .ld-composer .types input:focus-visible + label { box-shadow:0 0 0 3px rgba(201,162,39,.35); }
    .ld-composer textarea { width:100%; border:0; resize:vertical; padding:10px 12px; font:inherit; font-size:.86rem; min-height:72px; outline:none; display:block; }
    .ld-composer .bar { display:flex; align-items:center; gap:6px; padding:8px; border-top:1px solid var(--lx-line); flex-wrap:wrap; }
    .ld-composer .bar input[type=datetime-local] { height:28px; font-size:.76rem; border:1px solid var(--lx-line2); border-radius:6px; padding:0 6px; min-width:0; }
    .ld-composer .ld-files { display:flex; flex-wrap:wrap; gap:6px; padding:0 12px 8px; }
    .ld-composer .ld-files .f { display:inline-flex; align-items:center; gap:6px; font-size:.76rem; background:#F6F7F9; border:1px solid var(--lx-line2); border-radius:6px; padding:3px 4px 3px 8px; max-width:100%; }
    .ld-composer .ld-files .f span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; max-width:200px; }
    .ld-composer .ld-files .f button { border:0; background:none; color:var(--lx-ink3, #94A3B8); padding:0 4px; line-height:1; }
    .ld-tl { position:relative; padding-left:28px; margin-top:22px; }
    .ld-tl:before { content:''; position:absolute; left:10px; top:6px; bottom:6px; width:1px; background:var(--lx-line2); }
    .ld-att { display:flex; flex-wrap:wrap; gap:6px; margin-top:6px; }
    .ld-att a { display:inline-flex; align-items:center; gap:6px; font-size:.76rem; background:#F6F7F9; border:1px solid var(--lx-line2); border-radius:6px; padding:3px 8px; color:var(--lx-ink2); text-decoration:none; max-width:100%; }
    .ld-att a:hover { background:var(--lx-gold50); border-color:var(--lx-gold100); color:var(--lx-gold700); }
    .ld-att a em { font-style:normal; color:#94A3B8; }
    .ld-ti { position:relative; margin-bottom:16px; }
    .ld-ti .dot { position:absolute; left:-28px; top:0; width:21px; height:21px; border-radius:50%; background:#fff; border:1px solid var(--lx-line2); display:flex; align-items:center; justify-content:center; font-size:.62rem; color:var(--lx-ink2); }
    .ld-ti .dot.gold { background:var(--lx-gold50); border-color:var(--lx-gold100); color:var(--lx-gold700); }
    .ld-ti .dot.green { background:#ECFDF3; border-color:#BBF7D0; color:#16A34A; }
    .ld-ti .dot.grey { background:#F7F8FA; color:var(--lx-ink3); }
    .ld-ti .who { font-size:.8rem; }
    .ld-ti .when { color:var(--lx-ink3); font-size:.72rem; }
    .ld-ti .body { margin-top:3px; color:var(--lx-ink2); line-height:1.5; white-space:pre-line; font-size:.84rem; overflow-wrap:anywhere; }
    .ld-tl.collapsed .ld-ti.extra { display:none; }
    .ld-ti.flash, .ld-card.flash { animation:ldFlash 2.4s ease-out; border-radius:8px; }
    @keyframes ldFlash { 0%, 40% { background:var(--lx-gold50); box-shadow:0 0 0 6px var(--lx-gold50); } 100% { background:transparent; box-shadow:0 0 0 6px transparent; } }
    .ld-ti .subj { font-weight:600; color:var(--lx-ink); margin-top:3px; font-size:.84rem; }
    .ld-ti .to { color:var(--lx-ink3); font-size:.72rem; }
    .ld-ti .acts { display:flex; gap:4px; margin-top:6px; }
    .ld-ti .acts .lx-btn { height:26px; font-size:.74rem; padding:0 8px; }

    /* Overview cards edited in place */
    .ov-row { display:grid; grid-template-columns:112px minmax(0,1fr); gap:12px; padding:8px 0; border-bottom:1px dashed var(--lx-line); font-size:.86rem; }
    .ov-row:last-child { border-bottom:0; }
    .ov-row .k { color:var(--lx-ink3); }
    .ov-row .v { overflow-wrap:break-word; white-space:pre-line; }
    .ov-row .v a { color:var(--lx-ink); text-decoration:underline; text-decoration-color:var(--lx-line2); text-underline-offset:3px; }
    .ov-row .v a:hover { text-decoration-color:var(--lx-gold); }
    .ov-row.can-edit { cursor:pointer; border-radius:6px; }
    .ov-row.can-edit:hover { background:#FAFAFB; box-shadow:-6px 0 0 #FAFAFB, 6px 0 0 #FAFAFB; }
    .ov-empty-v { color:#C3C8CF; }
    .ov-card .ov-form { display:none; }
    .ov-card.editing .ov-view { display:none; }
    .ov-card.editing .ov-form { display:block; }
    .ov-card.editing .ov-edit-btn { display:none; }
    .ov-form .form-label { margin-bottom:3px; }
    .ov-form .actions { display:flex; gap:8px; align-items:center; margin-top:14px; padding-top:12px; border-top:1px solid var(--lx-line); }
    .ov-none { color:var(--lx-ink3); font-size:.84rem; padding:4px 0; }
    .ov-items { width:100%; min-width:680px; }
    .ov-items th { font-size:.72rem; font-weight:500; color:var(--lx-ink3); padding:0 6px 6px 0; white-space:nowrap; }
    .ov-items td { padding:0 6px 6px 0; vertical-align:top; }
    .ov-items .form-control, .ov-items .form-select { min-height:34px; font-size:.82rem; }
    .ov-stay-row[hidden] { display:none; }
    .ov-items .ov-stay-row td { padding:0 0 10px; }
    .ov-stay { margin-top:-2px; }
    .ov-stay-fields { display:flex; flex-wrap:wrap; align-items:center; gap:6px; font-size:.78rem; }
    .ov-stay-fields[hidden] { display:none; }
    .ov-items .ov-stay-fields .form-control { width:142px; min-height:30px; padding-top:2px; padding-bottom:2px; font-size:.78rem; }
    .ov-stay-btn { border:0; background:none; padding:0; font-size:.74rem; color:var(--lx-gold700); }
    .ov-stay-btn:hover { text-decoration:underline; }
    .ov-items input[readonly] { background:#F7F8FA; color:var(--lx-ink3); }
    .ov-items .amt { text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; padding-top:8px; font-weight:600; }
    @media (max-width:767px) { .ov-row { grid-template-columns:96px minmax(0,1fr); } }

    /* Email composer and viewer */
    .em-modal .modal-content { border-radius:14px; overflow:hidden; }
    .em-modal .em-grid { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr); min-height:560px; }
    .em-modal .em-form { padding:18px 20px; border-right:1px solid var(--lx-line); display:flex; flex-direction:column; gap:10px; }
    .em-modal .em-field { display:grid; grid-template-columns:62px minmax(0,1fr); align-items:center; gap:8px; }
    .em-modal .em-field > label { font-size:.78rem; color:var(--lx-ink3); margin:0; }
    .em-modal textarea { min-height:260px; flex:1; resize:vertical; }
    .em-modal .em-preview { background:#F4F4F4; display:flex; flex-direction:column; }
    .em-modal .em-preview .h { padding:10px 16px; font-size:.74rem; color:var(--lx-ink3); display:flex; justify-content:space-between; border-bottom:1px solid var(--lx-line); background:#fff; }
    .em-modal iframe { border:0; width:100%; flex:1; min-height:500px; background:#F4F4F4; }
    @media (max-width: 991px) { .em-modal .em-grid { grid-template-columns:1fr; } .em-modal .em-preview { display:none; } }
</style>
