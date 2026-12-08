@once
@push('page_styles')
<style>
.dx { --dx-gold:#C9A227; --dx-navy:#0D1B2A; --dx-line:#e6e8ec; --dx-muted:#6b7280; --dx-soft:#f7f8fa; }
.dx .dx-head { display:flex; flex-wrap:wrap; gap:12px; align-items:flex-start; justify-content:space-between; margin-bottom:18px; }
.dx .dx-head h1 { font-size:1.35rem; font-weight:700; color:var(--dx-navy); margin:0 0 4px; }
.dx .dx-sub { color:var(--dx-muted); font-size:.85rem; }
.dx .dx-card { background:#fff; border:1px solid var(--dx-line); border-radius:12px; box-shadow:0 1px 2px rgba(16,24,40,.04); margin-bottom:16px; }
.dx .dx-card > .dx-card-h { display:flex; align-items:center; justify-content:space-between; gap:8px; padding:12px 16px; border-bottom:1px solid var(--dx-line); }
.dx .dx-card > .dx-card-h h2 { font-size:.95rem; font-weight:700; margin:0; color:var(--dx-navy); }
.dx .dx-card > .dx-card-b { padding:14px 16px; }
.dx .dx-pill { display:inline-flex; align-items:center; gap:6px; font-size:.75rem; font-weight:600; padding:3px 10px; border-radius:999px; white-space:nowrap; }
.dx .dx-pill::before { content:''; width:6px; height:6px; border-radius:50%; background:currentColor; }
.dx .dx-chip { display:inline-block; font-size:.75rem; padding:2px 8px; border-radius:6px; background:#C9A22718; color:#8A6D12; border:1px solid #C9A22740; }
.dx .dx-table { width:100%; }
.dx .dx-table th { font-size:.72rem; text-transform:uppercase; letter-spacing:.04em; color:var(--dx-muted); font-weight:600; border-bottom:1px solid var(--dx-line); padding:10px 12px; background:var(--dx-soft); }
.dx .dx-table td { padding:12px; border-bottom:1px solid var(--dx-line); vertical-align:middle; font-size:.88rem; }
.dx .dx-table tr:last-child td { border-bottom:0; }
.dx .dx-table a.dx-title { font-weight:600; color:var(--dx-navy); text-decoration:none; }
.dx .dx-table a.dx-title:hover { color:var(--dx-gold); }
.dx .dx-desc { color:var(--dx-muted); font-size:.8rem; max-width:520px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.dx .dx-filters { display:flex; flex-wrap:wrap; gap:8px; align-items:center; padding:12px 16px; }
.dx .dx-filters .dx-filter-lead { width:260px; max-width:100%; }
.dx .dx-filters .form-control, .dx .dx-filters .form-select { max-width:220px; }
.dx .dx-dl { display:grid; grid-template-columns:140px 1fr; gap:6px 12px; font-size:.88rem; margin:0; }
.dx .dx-dl dt { color:var(--dx-muted); font-weight:500; }
.dx .dx-dl dd { margin:0; }
.dx .dx-btn-gold { background:var(--dx-gold); border:none; color:#fff; }
.dx .dx-btn-gold:hover { background:#b08d1f; color:#fff; }
.dx .dx-tabs { display:flex; gap:4px; border-bottom:1px solid var(--dx-line); margin-bottom:14px; }
.dx .dx-tabs a { padding:8px 14px; font-size:.88rem; font-weight:500; color:var(--dx-muted); text-decoration:none; border-bottom:2px solid transparent; margin-bottom:-1px; }
.dx .dx-tabs a.active { color:#0D1B2A; border-bottom-color:#C9A227; }
.dx .dx-tabs .n { display:inline-block; min-width:20px; padding:0 6px; margin-left:4px; border-radius:999px; background:#f1f5f9; font-size:.72rem; text-align:center; }
.dx .dx-deleted-note { display:flex; flex-wrap:wrap; gap:12px; align-items:center; justify-content:space-between; padding:12px 16px; border:1px solid #fecaca; background:#fef2f2; color:#991b1b; border-radius:10px; margin-bottom:14px; }
.dx .dx-empty { text-align:center; color:var(--dx-muted); padding:36px 12px; }
.dx .dx-empty i { font-size:2rem; color:#cbd5e1; display:block; margin-bottom:8px; }
.dx .dx-grid { display:grid; grid-template-columns:minmax(0,1fr) 360px; gap:16px; }
@media (max-width: 1199px) { .dx .dx-grid { grid-template-columns:1fr; } }
.dx .dx-muted { color:var(--dx-muted); }
.dx .dx-small { font-size:.8rem; }
.dx .dx-list { list-style:none; margin:0; padding:0; }
.dx .dx-list > li { padding:10px 0; border-bottom:1px solid var(--dx-line); }
.dx .dx-list > li:last-child { border-bottom:0; }
.dx .dx-timeline { list-style:none; margin:0; padding:0 0 0 18px; border-left:2px solid var(--dx-line); }
.dx .dx-timeline li { position:relative; padding:0 0 12px 10px; font-size:.85rem; }
.dx .dx-timeline li::before { content:''; position:absolute; left:-25px; top:4px; width:12px; height:12px; border-radius:50%; background:#fff; border:2px solid var(--dx-gold); }
</style>
@endpush
@endonce
