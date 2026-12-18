{{-- Look of a company's account page (header, lifecycle strip, timeline). Scoped under .fx; include once per page, after admin.invoices._ui. --}}
@once
<style>
    .ac-head { padding:18px; display:flex; gap:16px; align-items:center; flex-wrap:wrap; }
    .ac-logo { width:52px; height:52px; border-radius:12px; background:#FBF6E6; color:#8A6D12; display:flex; align-items:center; justify-content:center; font-weight:700; font-size:1.05rem; flex:none; }
    .ac-title { font-family:'Playfair Display',serif; font-size:1.4rem; margin:0; line-height:1.2; }
    .ac-sub { color:var(--ink3); font-size:.8rem; margin-top:2px; }
    .ac-badges { display:flex; flex-wrap:wrap; gap:6px; margin-top:8px; }
    .ac-actions { margin-left:auto; display:flex; gap:8px; flex-wrap:wrap; }

    /* lifecycle strip */
    .ac-life { display:flex; gap:18px; padding:14px 16px 16px; flex-wrap:wrap; }
    .ac-life .g { flex:1 1 300px; min-width:0; }
    .ac-grp { font-size:.68rem; text-transform:uppercase; letter-spacing:.05em; font-weight:600; border-bottom:2px solid var(--line2); padding-bottom:5px; margin-bottom:8px; }
    .ac-grp.lead { border-color:#BFDBFE; color:#1D4ED8; } .ac-grp.account { border-color:#BBF7D0; color:#15803D; }
    .ac-steps { display:grid; gap:6px; grid-template-columns:repeat(var(--n), minmax(0,1fr)); }
    .ac-step { border:1px solid var(--line2); background:#fff; border-radius:10px; padding:9px 8px 8px; text-align:left; display:flex; flex-direction:column; gap:3px; min-width:0; text-decoration:none; color:inherit; transition:border-color .15s, box-shadow .15s; }
    .ac-step:hover { border-color:#cfd4da; box-shadow:0 2px 8px rgba(17,24,39,.06); color:inherit; }
    .ac-step .n { width:20px; height:20px; border-radius:50%; background:#F3F4F6; color:#6B7280; display:inline-flex; align-items:center; justify-content:center; font-size:.68rem; font-weight:700; }
    .ac-step .t { font-size:.74rem; font-weight:600; color:#111827; line-height:1.2; }
    .ac-step small { font-size:.68rem; color:var(--ink3); line-height:1.25; }
    .ac-step.done .n { background:#DCFCE7; color:#15803D; }
    .ac-step.now { border-color:var(--gold); background:#FFFDF5; box-shadow:0 0 0 3px rgba(201,162,39,.14); }
    .ac-step.now .n { background:var(--gold); color:#fff; }
    .ac-step.warn { border-color:#FCE3B6; background:#FFFBF2; }
    .ac-step.warn .n { background:#F59E0B; color:#fff; }
    .ac-step.warn small { color:#B45309; font-weight:600; }
    @media (max-width:700px) { .ac-steps { grid-template-columns:repeat(2, minmax(0,1fr)); } }

    /* timeline */
    .ac-chips { display:flex; flex-wrap:wrap; gap:6px; padding:12px 18px; border-bottom:1px solid var(--line); }
    .ac-chip { border:1px solid var(--line2); background:#fff; border-radius:999px; height:28px; padding:0 11px; font-size:.78rem; color:var(--ink2); display:inline-flex; align-items:center; gap:6px; text-decoration:none; }
    .ac-chip:hover { border-color:#cfd4da; color:#111827; }
    .ac-chip.on { border-color:var(--gold); background:#FFFDF5; color:#111827; font-weight:600; }
    .ac-chip .c { font-size:.7rem; color:var(--ink3); }
    .ac-month { padding:8px 18px; font-size:.7rem; text-transform:uppercase; letter-spacing:.06em; color:var(--ink3); font-weight:600; background:#FCFCFD; border-bottom:1px solid var(--line); }
    .ac-tl { display:flex; gap:12px; padding:12px 18px; border-bottom:1px solid var(--line); align-items:flex-start; }
    .ac-tl:last-child { border-bottom:0; }
    .ac-tl:hover { background:#FCFCFD; }
    .ac-dot { width:32px; height:32px; border-radius:50%; display:flex; align-items:center; justify-content:center; flex:none; font-size:.95rem; }
    .ac-tl .body { flex:1; min-width:0; }
    .ac-tl .top { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }
    .ac-tl .amt { margin-left:auto; font-weight:600; font-variant-numeric:tabular-nums; }
    .ac-tl a.t { color:inherit; text-decoration:none; font-weight:600; } .ac-tl a.t:hover { color:var(--gold7); }
    .ac-tl span.t { font-weight:600; }

    .ac-row { display:flex; justify-content:space-between; align-items:center; gap:10px; padding:10px 18px; border-bottom:1px solid var(--line); }
    .ac-row:last-child { border-bottom:0; }
    .ac-sel { height:32px; border:1px solid var(--line2); border-radius:8px; font-size:.82rem; padding:0 28px 0 10px; background:#fff; }
    .ac-note { font-size:.74rem; color:var(--ink3); }
</style>
@endonce
