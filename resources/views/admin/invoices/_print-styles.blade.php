{{-- Print / PDF styles of the invoices that have their own page (collated and guest stay). Vars: $pdf, $font. --}}
<style>
    * { box-sizing:border-box; }
    body { font-family:{!! $font !!}; color:#222; margin:0; font-size:{{ $pdf ? '10.5px' : '13px' }}; background:{{ $pdf ? '#fff' : '#e9ecef' }}; }
    @if($pdf) @page { size:A4; margin:14mm 13mm; } @endif
    .toolbar { text-align:center; padding:14px; }
    .toolbar a, .toolbar button { display:inline-block; background:#C9A227; color:#fff; border:none; padding:8px 18px; border-radius:6px; font-weight:600; cursor:pointer; text-decoration:none; font-size:13px; margin:0 4px; font-family:inherit; }
    .toolbar .grey { background:#6c757d; }
    .toolbar .navy { background:#0D1B2A; }
    .sheet { {{ $pdf ? '' : 'width:210mm; min-height:297mm; margin:0 auto 30px; background:#fff; padding:16mm 15mm; box-shadow:0 2px 12px rgba(0,0,0,.12);' }} }
    table { border-collapse:collapse; }
    .head { width:100%; border-bottom:3px solid #0D1B2A; }
    .head td { vertical-align:top; padding-bottom:12px; }
    .brand { font-family:{!! $pdf ? "'DejaVu Serif', serif" : "'Playfair Display', serif" !!}; font-size:24px; color:#0D1B2A; font-weight:bold; }
    .brand span { color:#C9A227; }
    .hotel-info { font-size:{{ $pdf ? '9.5px' : '11.5px' }}; color:#555; line-height:1.55; margin-top:4px; }
    .doc-title { text-align:right; }
    .doc-title h1 { margin:0; font-size:{{ $pdf ? '19px' : '22px' }}; letter-spacing:.12em; color:#C9A227; text-transform:uppercase; }
    .meta { margin-left:auto; margin-top:6px; }
    .meta td { padding:1px 0 1px 12px; font-size:{{ $pdf ? '10px' : '12px' }}; text-align:right; }
    .meta td:first-child { color:#777; text-align:left; }
    .parties { width:100%; margin:16px 0; }
    .parties td.p { width:50%; vertical-align:top; background:#f7f5ef; padding:10px 12px; line-height:1.6; }
    .parties td.gap { width:16px; }
    .lbl { font-size:{{ $pdf ? '8.5px' : '10px' }}; text-transform:uppercase; letter-spacing:.1em; color:#999; font-weight:bold; margin-bottom:2px; }
    table.items { width:100%; margin-top:6px; }
    table.items th { background:#0D1B2A; color:#fff; font-weight:bold; font-size:{{ $pdf ? '9.5px' : '11.5px' }}; padding:7px 8px; text-align:left; }
    table.items td { padding:7px 8px; border-bottom:1px solid #eee; vertical-align:top; }
    .num, table.items th.num { text-align:right; white-space:nowrap; }
    .cat { font-size:{{ $pdf ? '8.5px' : '10px' }}; color:#999; text-transform:uppercase; letter-spacing:.05em; }
    .totals { width:46%; margin-left:54%; margin-top:10px; }
    .totals td { padding:4px 8px; }
    .totals td.v { text-align:right; white-space:nowrap; }
    .totals tr.grand td { border-top:2px solid #0D1B2A; font-weight:bold; font-size:{{ $pdf ? '13px' : '15px' }}; padding-top:8px; }
    .words { font-style:italic; color:#555; margin-top:6px; text-align:right; }
    .block { margin-top:16px; }
    .block h4 { font-size:{{ $pdf ? '9.5px' : '11px' }}; text-transform:uppercase; letter-spacing:.1em; color:#C9A227; margin:0 0 5px; }
    .block div { white-space:pre-line; line-height:1.6; color:#444; }
    .exempt { display:inline-block; border:1px solid #198754; color:#198754; padding:1px 7px; border-radius:4px; font-size:{{ $pdf ? '9px' : '11px' }}; font-weight:bold; }
    .prepared { margin-top:24px; color:#444; line-height:1.6; }
    .foot { margin-top:26px; text-align:center; font-size:{{ $pdf ? '8.5px' : '10.5px' }}; color:#999; }
    .void { border:2px solid #DC2626; color:#DC2626; display:inline-block; padding:2px 10px; font-weight:bold; letter-spacing:.1em; margin-top:6px; }
    @media print {
        body { background:#fff; }
        .toolbar { display:none; }
        .sheet { box-shadow:none; margin:0; width:auto; min-height:auto; padding:0; }
        @page { size:A4; margin:14mm 12mm; }
    }
</style>
