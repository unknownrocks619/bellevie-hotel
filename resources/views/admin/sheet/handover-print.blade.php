{{-- A recorded hand-over list (Daily Sheet → Hand over), laid out like the client's Excel hand-over sheet. Standalone page (no admin layout): the shielded
     admin pages block printing, this one allows it. With ?print=1 (what Print in the dialog opens, in a hidden frame) it opens the print dialog by itself. --}}
@php
    $when = $handover->printedAt();
    $many = $sections->count() > 1;
    $notIn = fn (array $rows) => collect($rows)->where('state', '!=', 'in_house')->pluck('state')->unique()->map(fn ($k) => $states[$k] ?? $k)->implode(' / ');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>Hand over — {{ $handover->building_label }} — {{ $when->format('d/m/Y H:i') }}</title>
<style>
    * { box-sizing:border-box; }
    body { font-family:Arial, Helvetica, sans-serif; color:#000; background:#e9ecef; margin:0; font-size:12px; }
    .toolbar { text-align:center; padding:14px; } .toolbar button { background:#C9A227; color:#fff; border:none; padding:8px 18px; border-radius:6px; font-weight:600; cursor:pointer; font-size:13px; }
    .toolbar .note { display:block; margin-top:8px; color:#6b7280; font-size:12px; }
    .sheet { width:210mm; min-height:297mm; margin:0 auto 30px; background:#fff; padding:12mm; box-shadow:0 2px 12px rgba(0,0,0,.12); }
    h1 { margin:0; font-size:18px; letter-spacing:.04em; } .hotel { font-size:13px; font-weight:700; margin-bottom:2px; }
    table.meta { width:100%; border-collapse:collapse; margin:10px 0 14px; } table.meta td { padding:2px 0; vertical-align:top; } table.meta td.r { text-align:right; }
    .bname { font-size:13px; font-weight:700; text-transform:uppercase; margin:14px 0 4px; }
    table.t { width:100%; border-collapse:collapse; margin-bottom:6px; }
    table.t th, table.t td { border:1px solid #000; padding:3px 6px; }
    table.t th { background:#d9d9d9; font-weight:700; text-align:left; white-space:nowrap; }
    table.t .c { text-align:center; } table.t td.nm { font-weight:700; text-transform:uppercase; }
    table.t td.nm small { font-weight:400; text-transform:none; font-style:italic; margin-left:6px; }
    table.t tr.tot td { background:#f2f2f2; font-weight:700; } table.t tr.tot2 td { font-weight:700; font-style:italic; } table.t tr.grand td { background:#d9d9d9; font-weight:700; }
    table.t tr.tot td.lbl, table.t tr.tot2 td.lbl, table.t tr.grand td.lbl { text-transform:uppercase; }
    .sign { margin-top:30px; font-size:14px; } .sign .sum { font-size:12px; } .sign .line { margin-top:26px; } .sign .blank { display:inline-block; width:260px; border-bottom:1px solid #000; height:1em; vertical-align:bottom; margin-left:6px; }
    @media print {
        body { background:#fff; } .toolbar { display:none; } .sheet { box-shadow:none; margin:0; width:auto; min-height:0; padding:0; }
        @page { size:A4 portrait; margin:12mm; }
        table.t thead { display:table-header-group; } table.t tr { break-inside:avoid; page-break-inside:avoid; } .bname { break-after:avoid; page-break-after:avoid; } .sign { break-inside:avoid; page-break-inside:avoid; }
        table.t th, table.t tr.tot td, table.t tr.grand td { -webkit-print-color-adjust:exact; print-color-adjust:exact; }
    }
</style>
</head>
<body @if($autoprint) data-autoprint="1" @else data-reprint="{{ route('admin.sheet.handover.reprint', $handover) }}" @endif>
@include('partials.protect', ['printable' => true])
<div class="toolbar"><button type="button" onclick="window.print()">Print / save as PDF</button>@unless($autoprint)<span class="note">This is the list as it was recorded on {{ $when->format('d/m/Y H:i') }}. Printing it again is recorded in History as a reprint; the name below stays the one of who first printed it.</span>@endunless</div>
<div class="sheet">
    <div class="hotel">{{ $hotel }}</div>
    <h1>HAND OVER LIST</h1>
    <table class="meta">
        <tr><td>Date and time: <b>{{ $when->format('d/m/Y H:i') }}</b></td><td class="r">Building: <b>{{ $handover->building_label }}</b>@if($handover->everything) · everything on the Daily Sheet @endif</td></tr>
        <tr><td>Total occupied rooms: <b>{{ $grand['rooms'] }}</b> · Pax: <b>{{ $grand['pax'] }}</b></td><td class="r">@if($grand['others'])Also listed, not in the house: <b>{{ $grand['others'] }}</b> ({{ $grand['others_pax'] }} pax)@endif</td></tr>
    </table>

    @foreach($sections as $s)
        <div class="bname">{{ $s['name'] }}</div>
        <table class="t">
            <thead><tr><th style="width:11%">R.NO.</th><th>CLIENT NAME</th><th class="c" style="width:8%">OCC</th><th class="c" style="width:13%">NO. OF PAX</th><th style="width:15%">DATE FROM</th></tr></thead>
            <tbody>
                @foreach($s['rows'] as $r)
                    <tr>
                        <td>{{ $r['room'] }}</td>
                        <td class="nm">{{ $r['name'] }}@if($r['state'] === 'left')<small>({{ $states['left'] }})</small>@endif</td>
                        <td class="c">{{ $r['state'] === 'in_house' ? 1 : 0 }}</td>
                        <td class="c">{{ $r['pax'] }}</td>
                        <td>{{ $r['from'] }}</td>
                    </tr>
                @endforeach
                <tr class="tot"><td class="lbl" colspan="2">TOTAL OCCUPIED ROOMS</td><td class="c">{{ $s['totals']['rooms'] }}</td><td class="c">{{ $s['totals']['pax'] }}</td><td></td></tr>
                @if($s['totals']['others'])
                    <tr class="tot2"><td class="lbl" colspan="2">Not in the house: {{ $notIn($s['rows']) }}</td><td class="c">{{ $s['totals']['others'] }}</td><td class="c">{{ $s['totals']['others_pax'] }}</td><td></td></tr>
                @endif
            </tbody>
        </table>
    @endforeach

    @if($many)
        <table class="t" style="margin-top:12px">
            <tbody>
                <tr class="grand"><td class="lbl" colspan="2" style="width:70%">GRAND TOTAL OCCUPIED ROOMS ({{ $handover->building_label }})</td><td class="c" style="width:8%">{{ $grand['rooms'] }}</td><td class="c" style="width:13%">{{ $grand['pax'] }}</td><td style="width:15%"></td></tr>
                @if($grand['others'])
                    <tr class="tot2"><td class="lbl" colspan="2">Not in the house: {{ $notIn($handover->rows) }}</td><td class="c">{{ $grand['others'] }}</td><td class="c">{{ $grand['others_pax'] }}</td><td></td></tr>
                @endif
            </tbody>
        </table>
    @endif

    {{-- the end of the page: the totals again, then who printed it and who verified it; kept together so the signature never sits alone on a page of its own --}}
    <div class="sign">
        <div class="sum">Total occupied rooms: <b>{{ $grand['rooms'] }}</b> · Pax: <b>{{ $grand['pax'] }}</b>@if($grand['others']) · Also listed, not in the house: <b>{{ $grand['others'] }}</b> ({{ $grand['others_pax'] }} pax)@endif</div>
        <div class="line">Printed By: {{ $handover->user_name }}</div>
        <div class="line">Verified By: <span class="blank"></span></div>
        <div class="line">Signature: <span class="blank"></span></div>
    </div>
</div>
@unless($autoprint)
<script>
    // the saved page opened on its own (View, Open the page): every print of it, by the button above or Ctrl+P, is kept in History as "Reprinted"
    (function () {
        var url = document.body.dataset.reprint, tok = document.querySelector('meta[name="csrf-token"]').content, last = 0;
        window.addEventListener('beforeprint', function () {
            var now = Date.now(); if (now - last < 3000) return; last = now;   // one print, one entry, even if the browser fires the event twice
            fetch(url, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'X-CSRF-TOKEN': tok, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        });
    })();
</script>
@endunless
@if($autoprint)
<script>
    // opened by Print in the Hand over dialog: the hand-over is already recorded, so open the print dialog as soon as the page is ready
    window.addEventListener('load', function () { setTimeout(function () { window.focus(); window.print(); }, 150); });
</script>
@endif
</body>
</html>
