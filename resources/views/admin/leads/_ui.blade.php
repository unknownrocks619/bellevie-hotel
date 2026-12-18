{{-- Shared look for the lead form and lead page (white cards, thin borders, soft pills). --}}
@once
<style>
    .lx { --lx-line:#ECEEF1; --lx-line2:#E3E6EA; --lx-ink:#111827; --lx-ink2:#4B5563; --lx-ink3:#9CA3AF; --lx-gold:#C9A227; --lx-gold50:#FBF6E6; --lx-gold100:#F3E6B8; --lx-gold700:#8A6D12; --lx-navy:#0D1B2A; font-size:.86rem; color:var(--lx-ink); }
    .lx .lx-card { background:#fff; border:1px solid #CBD2DA; border-radius:12px; box-shadow:0 1px 2px rgba(13,27,42,.06); }
    .lx .lx-sub { color:var(--lx-ink2); }
    .lx .lx-muted { color:var(--lx-ink3); }
    .lx .lx-small { font-size:.76rem; }
    .lx .lx-btn { display:inline-flex; align-items:center; justify-content:center; gap:6px; height:34px; padding:0 13px; border-radius:8px; border:1px solid var(--lx-line2); background:#fff; color:var(--lx-ink); font-weight:500; font-size:.85rem; text-decoration:none; white-space:nowrap; cursor:pointer; }
    .lx .lx-btn:hover { border-color:#cfd4da; color:var(--lx-ink); }
    .lx .lx-btn.gold { background:var(--lx-gold); border-color:var(--lx-gold); color:#fff; }
    .lx .lx-btn.gold:hover { background:#b8931f; }
    .lx .lx-btn.dark { background:var(--lx-navy); border-color:var(--lx-navy); color:#fff; }
    .lx .lx-btn.ghost { border-color:transparent; background:transparent; color:var(--lx-ink2); }
    .lx .lx-btn.sm { height:28px; padding:0 10px; font-size:.78rem; }
    .lx .lx-btn.icon { width:34px; padding:0; }
    .lx .lx-btn:disabled { opacity:.5; cursor:not-allowed; }
    .lx .lx-pill { display:inline-flex; align-items:center; gap:6px; height:22px; padding:0 9px; border-radius:999px; font-size:.72rem; font-weight:600; white-space:nowrap; }
    .lx .lx-pill i.d { width:6px; height:6px; border-radius:50%; background:currentColor; display:inline-block; }
    .lx .lx-tag { display:inline-flex; align-items:center; gap:4px; font-size:.74rem; color:var(--lx-ink2); background:#F3F4F6; border-radius:6px; padding:2px 7px; white-space:nowrap; }
    .lx .lx-sec { padding:18px 22px; }
    .lx .lx-sec + .lx-sec { border-top:1px solid var(--lx-line); }
    .lx .lx-sec-h { display:flex; align-items:center; justify-content:space-between; gap:10px; margin-bottom:12px; }
    .lx .lx-sec-h .t { font-size:.9rem; font-weight:600; margin:0; }
    .lx .lx-hint { color:var(--lx-ink3); font-size:.78rem; margin:2px 0 14px; }
    .lx .form-control, .lx .form-select { border-color:var(--lx-line2); border-radius:8px; font-size:.86rem; min-height:38px; }
    .lx .form-control:focus, .lx .form-select:focus { border-color:var(--lx-gold); box-shadow:0 0 0 3px rgba(201,162,39,.15); }
    .lx .form-label { font-size:.78rem; font-weight:500; color:var(--lx-ink2); margin-bottom:5px; }
    .lx .form-check-input:checked { background-color:var(--lx-gold); border-color:var(--lx-gold); }
    .lx .form-check-input:focus { box-shadow:0 0 0 3px rgba(201,162,39,.15); border-color:var(--lx-gold); }
    .lx .lx-kv { display:flex; justify-content:space-between; gap:12px; padding:6px 0; font-size:.84rem; }
    .lx .lx-kv .k { color:var(--lx-ink3); white-space:nowrap; }
    .lx .lx-kv .v { text-align:right; min-width:0; }
    .lx .lx-chips { display:flex; flex-wrap:wrap; gap:6px; }
    .lx .lx-chip-radio { position:absolute; opacity:0; pointer-events:none; width:1px; height:1px; }
    .lx .lx-chips > span { position:relative; }
    .lx .lx-chip { height:30px; padding:0 11px; border:1px solid var(--lx-line2); border-radius:999px; display:inline-flex; align-items:center; gap:6px; font-size:.8rem; color:var(--lx-ink2); background:#fff; cursor:pointer; margin:0; user-select:none; }
    .lx .lx-chip:hover { border-color:#c8cdd3; color:var(--lx-ink); }
    .lx .lx-chip-radio:checked + .lx-chip { background:var(--lx-navy); border-color:var(--lx-navy); color:#fff; }
    .lx .lx-chip-radio:focus-visible + .lx-chip { box-shadow:0 0 0 3px rgba(201,162,39,.35); }
    .lx .lx-due-over { color:#DC2626; font-weight:600; }
    .lx .lx-alert { display:flex; gap:10px; align-items:flex-start; padding:11px 14px; border-radius:10px; font-size:.84rem; margin-bottom:12px; }
    .lx .lx-alert.warn { background:#FEF5E7; color:#92400E; }
    .lx .lx-alert.danger { background:#FEF2F2; color:#991B1B; }
    .lx .lx-alert.info { background:#EFF4FF; color:#1E40AF; }
    .lx .lx-alert a { color:inherit; text-decoration:underline; }
    .lx .lx-crumb { color:var(--lx-ink3); font-size:.78rem; margin-bottom:10px; display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
    .lx .lx-crumb .lx-back { display:inline-flex; align-items:center; gap:6px; height:30px; padding:0 12px; border:1px solid var(--lx-line2); border-radius:8px; background:#fff; color:var(--lx-ink); font-weight:500; font-size:.8rem; }
    .lx .lx-crumb .lx-back:hover { border-color:#cfd4da; background:#FAFAFB; }
    .lx .lx-crumb a { color:var(--lx-ink2); text-decoration:none; }
    .lx .lx-crumb a:hover { color:var(--lx-ink); }
</style>
@endonce
