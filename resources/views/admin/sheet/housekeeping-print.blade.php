{{-- A recorded Housekeeping hand-over (Daily Sheet → Hand over → Housekeeping): the room status report, laid out like the hotel's Excel sheet. One block per
     building, one page each; per block the floors run in columns (ROOM NO. | STATUS), three floors to a row, the rest on the next row. Standalone page (no
     admin layout): the shielded admin pages block printing, this one allows it. With ?print=1 (what Print in the dialog opens, in a hidden frame) it opens the
     print dialog by itself. $blocks is the recorded snapshot (Handover::rows), not today's rooms. --}}
@php
    $when = $handover->printedAt();
    $day = $handover->day();
    $last = count($blocks) - 1;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>Housekeeping — {{ $handover->building_label }} — {{ $when->format('d/m/Y H:i') }}</title>
<style>
    * { box-sizing:border-box; }
    body { font-family:Arial, Helvetica, sans-serif; color:#000; background:#e9ecef; margin:0; font-size:12px; }
    .toolbar { text-align:center; padding:14px; } .toolbar button { background:#C9A227; color:#fff; border:none; padding:8px 18px; border-radius:6px; font-weight:600; cursor:pointer; font-size:13px; }
    .toolbar .note { display:block; margin-top:8px; color:#6b7280; font-size:12px; }
    .bld { width:210mm; min-height:297mm; margin:0 auto 22px; background:#fff; padding:12mm; box-shadow:0 2px 12px rgba(0,0,0,.12); }
    .hotel { font-size:12px; font-weight:700; margin-bottom:2px; }
    h1 { margin:0; font-size:18px; letter-spacing:.04em; text-transform:uppercase; }
    table.meta { width:100%; border-collapse:collapse; margin:8px 0 10px; } table.meta td { padding:2px 0; font-size:14px; font-weight:700; } table.meta td.r { text-align:right; }
    .counts { font-size:11px; color:#444; margin:-4px 0 10px; }
    table.g { border-collapse:collapse; table-layout:fixed; margin-bottom:14px; }
    table.g th, table.g td { border:1px solid #000; padding:3px 7px; height:22px; }
    table.g th { background:#d9d9d9; font-weight:700; text-align:left; white-space:nowrap; }
    table.g td { font-weight:700; font-style:italic; }
    table.g td.none { border:0; }
    table.g td.co { background:#BDD7EE; }
    table.g .gs { border-left:2px solid #000; }
    .sign { display:flex; justify-content:space-between; gap:12px; margin-top:20px; font-size:13px; break-inside:avoid; page-break-inside:avoid; }
    .sign .blank { display:inline-block; width:150px; border-bottom:1px solid #000; height:1em; vertical-align:bottom; margin-left:6px; }
    .stamp { margin-top:10px; font-size:10px; color:#666; }
    @media print {
        body { background:#fff; } .toolbar { display:none; }
        .bld { box-shadow:none; margin:0; width:auto; min-height:0; padding:0; }
        .bld.pb { break-after:page; page-break-after:always; }
        @page { size:A4 portrait; margin:12mm; }
        table.g thead { display:table-header-group; } table.g tr { break-inside:avoid; page-break-inside:avoid; }
        table.g th, table.g td.co { -webkit-print-color-adjust:exact; print-color-adjust: exact; }
    }
</style>
</head>
<body @if($autoprint) data-autoprint="1" @else data-reprint="{{ route('admin.sheet.handover.reprint', $handover) }}" @endif>
@include('partials.protect', ['printable' => true])
<div class="toolbar"><button type="button" onclick="window.print()">Print / save as PDF</button>@unless($autoprint)<span class="note">This is the list as it was recorded on {{ $when->format('d/m/Y H:i') }}. Printing it again is recorded in History as a reprint; the name below stays the one of who first printed it.</span>@endunless</div>

@foreach($blocks as $i => $b)
    @php
        $floors = collect($b['floors']);
        $perRow = max(1, (int) $perRow);
    @endphp
    <section class="bld{{ $i < $last ? ' pb' : '' }}">
        <div class="hotel">{{ $hotel }}</div>
        <h1>ROOM STATUS REPORT / {{ mb_strtoupper($b['name']) }}</h1>
        <table class="meta"><tr><td>{{ $day->format('l d/m/Y') }}</td><td class="r">OCCUPANCY: {{ $b['occupancy'] }}</td></tr></table>
        <div class="counts">Rooms being checked out: {{ $b['checkout'] }} · Empty: {{ $b['empty'] }}</div>

        @foreach($floors->chunk($perRow) as $row)
            @php $n = $row->count(); $deepest = $row->map(fn ($f) => count($f['rooms']))->max(); @endphp
            <table class="g" style="width:{{ round(100 * $n / $perRow, 2) }}%">
                <colgroup>@foreach($row as $f)<col style="width:{{ round(40 / $n, 3) }}%"><col style="width:{{ round(60 / $n, 3) }}%">@endforeach</colgroup>
                <thead><tr>@foreach($row as $f)<th class="{{ $loop->first ? '' : 'gs' }}">ROOM NO.</th><th>STATUS</th>@endforeach</tr></thead>
                <tbody>
                @for($k = 0; $k < $deepest; $k++)
                    <tr>
                        @foreach($row as $f)
                            @php $r = $f['rooms'][$k] ?? null; @endphp
                            @if($r)
                                <td class="{{ $loop->first ? '' : 'gs' }}">{{ $r['room'] }}</td>
                                @if($r['status'] === 'checkout')<td class="co">{{ $statuses['checkout'] }}</td>
                                @else<td>{{ $statuses[$r['status']] ?? strtoupper($r['status']) }}</td>@endif
                            @else
                                <td class="none"></td><td class="none"></td>
                            @endif
                        @endforeach
                    </tr>
                @endfor
                </tbody>
            </table>
        @endforeach

        {{-- who printed it and who verified it; under every building so each page can be handed on by itself --}}
        <div class="sign">
            <span>Printed By: {{ $handover->user_name }}</span>
            <span>Verified By: <span class="blank"></span></span>
            <span>Signature: <span class="blank"></span></span>
        </div>
        <div class="stamp">Housekeeping list · printed {{ $when->format('d/m/Y H:i') }}</div>
    </section>
@endforeach
@include('admin.sheet._handover-print-js')
</body>
</html>
