{{-- Help & docs (App\Support\Docs): the index and the article page. --}}
<style>
    .hd-search { position:relative; max-width:640px; margin-bottom:22px; }
    .hd-search i { position:absolute; left:15px; top:50%; transform:translateY(-50%); color:#8a99ab; }
    .hd-search input { width:100%; height:48px; padding:0 16px 0 42px; border:1.5px solid #DDE2E8; border-radius:11px; font-size:15px; background:#fff; }
    .hd-search input:focus { outline:none; border-color:var(--admin-gold); }
    .hd-groups { columns:3 320px; column-gap:18px; }
    .hd-group { break-inside:avoid; background:#fff; border:1px solid #E5E9EF; border-radius:12px; padding:14px 8px 8px; margin-bottom:18px; }
    .hd-group h2 { font-family:Inter,sans-serif; font-size:11.5px; font-weight:700; letter-spacing:.09em; text-transform:uppercase; color:#8A6D12; margin:0 10px 8px; }
    .hd-item { display:flex; gap:11px; padding:8px 10px; border-radius:9px; text-decoration:none; color:#0D1B2A; }
    .hd-item:hover, .hd-item:focus-visible { background:#F5F7FA; color:#0D1B2A; }
    .hd-item > i { color:#7f90a3; font-size:16px; margin-top:1px; }
    .hd-item b { display:block; font-size:14px; font-weight:600; }
    .hd-item span { display:block; font-size:12.5px; color:#6B7280; line-height:1.4; }
    .hd-results { max-width:860px; background:#fff; border:1px solid #E5E9EF; border-radius:12px; padding:8px; }
    .hd-results .hd-item + .hd-item { border-top:1px solid #EEF1F5; border-radius:0; }
    .hd-results .hd-item span.where { font-size:11.5px; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:#8A6D12; }
    .hd-results mark { background:#FFF1B8; padding:0; }
    .hd-none { color:#6B7280; }
    .hd-wrap { display:grid; grid-template-columns:240px minmax(0,1fr); gap:24px; align-items:start; }
    .hd-side { position:sticky; top:calc(var(--topbar-h) + var(--ph-nav-h, 65px) + 16px); max-height:calc(100vh - var(--topbar-h) - var(--ph-nav-h, 65px) - 32px); overflow-y:auto; font-size:13.5px; scrollbar-width:thin; }
    .hd-side h3 { font-family:Inter,sans-serif; font-size:11.5px; font-weight:700; letter-spacing:.09em; text-transform:uppercase; color:#6B7280; margin:0 0 8px; }
    .hd-side a { display:flex; justify-content:space-between; gap:8px; padding:5px 10px; border-left:2px solid #E5E9EF; color:#374151; text-decoration:none; line-height:1.35; }
    .hd-side a:hover { border-color:var(--admin-gold); color:#0D1B2A; }
    .hd-side a i { color:#9CA3AF; }
    .hd-side section { margin-bottom:22px; }
    .hd-body { background:#fff; border:1px solid #E5E9EF; border-radius:12px; padding:30px 36px; max-width:920px; font-size:15px; line-height:1.65; color:#1F2937; overflow-wrap:break-word; }
    .hd-body h2 { font-size:22px; margin:30px 0 12px; padding-top:6px; }
    .hd-body > h2:first-child { margin-top:0; }
    .hd-body h3 { font-family:Inter,sans-serif; font-size:15.5px; font-weight:700; margin:20px 0 8px; }
    .hd-body figure { margin:18px 0; }
    .hd-body figure img { max-width:100%; border:1px solid #cfd6de; border-radius:10px; box-shadow:0 5px 16px rgba(13,27,42,.10); }
    .hd-body figcaption { font-size:12.5px; color:#6B7280; margin-top:6px; }
    .hd-scroll { overflow-x:auto; margin:12px 0 18px; }
    .hd-body table { width:100%; border-collapse:collapse; font-size:14px; }
    .hd-body th, .hd-body td { border:1px solid #E5E9EF; padding:8px 11px; text-align:left; vertical-align:top; }
    .hd-body th { background:#F8F9FB; font-weight:600; }
    .hd-body li { margin-bottom:4px; }
    .hd-body details { border:1px solid #E5E9EF; border-radius:9px; padding:0 14px; margin-bottom:8px; }
    .hd-body summary { cursor:pointer; font-weight:600; padding:10px 0; }
    .hd-body details[open] summary { border-bottom:1px solid #E5E9EF; margin-bottom:10px; }
    .hd-locked { display:flex; gap:12px; align-items:center; border:1px dashed #C9CFD8; background:#FAFBFC; border-radius:10px; padding:12px 16px; margin:16px 0; color:#4B5563; }
    .hd-locked > i { font-size:18px; color:#9CA3AF; }
    .hd-locked b { display:block; color:#111827; font-size:14.5px; }
    .hd-locked span { font-size:13px; }
    /* Narrow screens: "On this page", the article, then the other articles of the group. */
    @media (max-width:991px) { .hd-wrap { display:flex; flex-direction:column; align-items:stretch; gap:16px; } .hd-side { display:contents; } .hd-side section { margin:0; }
        .hd-body { order:1; padding:20px 16px; } .hd-side .hd-also { order:2; } }
    @media print { .hd-side { display:none; } .hd-wrap { display:block; } .hd-body { border:0; padding:0; max-width:none; } }
</style>
