{{-- The CSS of the room grid (tiles, legend, building headings, segmented switch) and of the room drawer. Shared by the super admin's Mockup and the Live cards tab of the Door cards page, so both look the same. --}}
<style>
    .mk-seg { display:inline-flex; border:1px solid #CBD2DA; border-radius:8px; overflow:hidden; background:#fff; } .mk-seg button { border:0; background:#fff; height:32px; padding:0 12px; font-size:.78rem; font-weight:600; color:var(--ink2); cursor:pointer; display:inline-flex; gap:6px; align-items:center; } .mk-seg button.on { background:var(--navy); color:#fff; }
    .mk-info { font-size:.8rem; color:var(--ink2); display:flex; gap:10px; align-items:center; flex-wrap:wrap; min-height:24px; }
    .mk-legend { display:flex; gap:14px; flex-wrap:wrap; font-size:.74rem; color:var(--ink2); margin:2px 0 14px; align-items:center; }
    .mk-legend .sw { width:14px; height:14px; border-radius:4px; display:inline-block; vertical-align:-2px; margin-right:5px; border:1px solid transparent; }
    .mk-bsec { margin-bottom:20px; } .mk-bhead { display:flex; align-items:baseline; gap:10px; margin:0 0 8px; font-weight:700; font-size:.92rem; } .mk-bhead span { font-weight:500; font-size:.76rem; color:var(--ink3); }
    .mk-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(98px, 1fr)); gap:8px; }
    .mk-tile { position:relative; text-align:left; border:1px solid var(--line2); background:#F6F7F9; border-radius:10px; padding:8px 9px 7px; min-height:62px; cursor:pointer; display:flex; flex-direction:column; gap:2px; font:inherit; color:var(--ink); transition:transform .08s, box-shadow .12s; overflow:hidden; }
    .mk-tile:hover { transform:translateY(-1px); box-shadow:0 3px 10px rgba(13,27,42,.10); }
    .mk-tile .no { font-weight:700; font-size:1rem; line-height:1.1; font-variant-numeric:tabular-nums; }
    .mk-tile .who { font-size:.7rem; color:var(--ink2); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .mk-tile .ft { display:flex; gap:6px; align-items:center; font-size:.68rem; color:var(--ink2); margin-top:auto; min-height:14px; }
    .mk-tile.v-ok { background:#ECFDF3; border-color:#86D6A4; }
    .mk-tile.v-check { background:#FFF3D6; border-color:#F2B544; box-shadow:inset 3px 0 0 #D97706; }
    .mk-tile.v-ready, .mk-tile.v-waiting { background:#EAF3FF; border-color:#9CC4F7; }
    .mk-tile.v-no_door { background:#fff; border:1px dashed #BFC6CE; }
    .mk-tile.v-idle, .mk-tile.v-pending, .mk-tile.v-blocked { background:#F3F4F6; }
    .mk-tile.v-pending .who, .mk-tile.v-idle .who { color:var(--ink2); }
    .mk-tile .badge-q, .mk-tile .badge-t { position:absolute; top:5px; right:5px; width:18px; height:18px; border-radius:50%; font-size:.68rem; display:inline-flex; align-items:center; justify-content:center; }
    .mk-tile .badge-q { background:#7C3AED; color:#fff; font-weight:700; } .mk-tile .badge-t { background:#D97706; color:#fff; }
    .mk-tile .badge-q + .badge-t { right:27px; }
    .mk-tile.sel { outline:2px solid var(--navy); outline-offset:1px; }
    .mk-tile.hit { outline:3px solid var(--gold); outline-offset:1px; box-shadow:0 0 0 6px rgba(201,162,39,.22); }
    .mk-tile.cur { outline-color:#B45309; }
    body.mk-searching .mk-tile:not(.hit) { opacity:.28; }
    .mk-hide { display:none !important; }
    .mk-why { font-size:.8rem; color:var(--ink2); line-height:1.4; margin-top:6px; }
    .mk-pill-grey { background:#F3F4F6; color:var(--ink2); }
    /* the drawer */
    .mk-veil { position:fixed; inset:0; background:rgba(13,27,42,.35); z-index:1040; opacity:0; pointer-events:none; transition:opacity .15s; }
    .mk-drawer { position:fixed; top:0; right:0; bottom:0; width:470px; max-width:100%; background:#fff; z-index:1041; box-shadow:-8px 0 30px rgba(13,27,42,.18); transform:translateX(105%); transition:transform .18s ease; overflow-y:auto; padding:0 0 30px; }
    body.mk-open .mk-veil { opacity:1; pointer-events:auto; } body.mk-open .mk-drawer { transform:none; }
    .mk-d-head { position:sticky; top:0; background:#fff; z-index:2; display:flex; align-items:center; gap:12px; padding:16px 20px; border-bottom:1px solid var(--line); }
    .mk-d-room { font-family:'Inter', sans-serif; font-size:1.35rem; font-weight:700; line-height:1.15; } .mk-d-head > div:first-child { flex:1 1 auto; }
    .mk-d-x { border:0; background:#F3F4F6; width:32px; height:32px; border-radius:8px; cursor:pointer; }
    .mk-d-nav { display:flex; gap:4px; } .mk-d-nav button { border:1px solid var(--line2); background:#fff; width:32px; height:32px; border-radius:8px; cursor:pointer; }
    .mk-d-x-abs { position:absolute; top:14px; right:16px; }
    .mk-d-load { padding:90px 24px 24px; text-align:center; color:var(--ink2); }
    .mk-spin { width:26px; height:26px; border-radius:50%; border:3px solid #E3E6EA; border-top-color:var(--gold); margin:0 auto 12px; animation:mkspin .8s linear infinite; }
    @keyframes mkspin { to { transform:rotate(360deg); } }
    .mk-more { padding:2px 0 12px; }
    .mk-d-sec { padding:16px 20px 4px; }
    .mk-d-sec h4 { font-family:'Inter', sans-serif; font-size:.84rem; font-weight:700; margin:0 0 9px; display:flex; align-items:center; gap:7px; padding-left:9px; border-left:3px solid var(--gold); color:var(--navy); }
    .mk-d-door { display:flex; justify-content:space-between; align-items:center; gap:8px; padding:8px 0; border-bottom:1px dashed var(--line); flex-wrap:wrap; }
    .mk-d-card { border:1px solid #D5DBE2; border-radius:12px; padding:11px 13px; margin-bottom:9px; }
    .mk-d-no { font-weight:700; font-size:1.02rem; font-variant-numeric:tabular-nums; }
    .mk-d-row { display:flex; justify-content:space-between; gap:12px; font-size:.8rem; padding:3px 0; } .mk-d-row span { color:var(--ink3); } .mk-d-row b { font-weight:600; text-align:right; }
    .mk-tl { display:flex; gap:11px; padding:9px 0; border-bottom:1px dashed var(--line); } .mk-tl:last-child { border-bottom:0; }
    .mk-tl .dot { width:28px; height:28px; border-radius:50%; background:#F3F4F6; color:var(--ink2); display:inline-flex; align-items:center; justify-content:center; flex:0 0 auto; font-size:.85rem; }
    .mk-tl.green .dot { background:#ECFDF3; color:#15803D; } .mk-tl.blue .dot { background:#EFF6FF; color:#1D4ED8; } .mk-tl.amber .dot { background:#FEF5E7; color:#B45309; } .mk-tl.red .dot { background:#FEF2F2; color:#B91C1C; }
    @media (max-width:575px) { .mk-drawer { width:100%; } }
</style>
