{{--
    A printed company statement (Company statement page → Print), in the look of the collated invoice: hotel and company header, the same columns as the
    statement table, totals, and who printed it. It shows a SAVED print (cs_statement_prints.snapshot), not today's figures, so what is on screen is what
    was on paper. Standalone page (no admin layout): the shielded admin pages block printing, this one allows it. With ?print=1 (what Print on the
    statement opens) the print dialog opens by itself.
    Vars: $print (the row opened), $first (the row that holds the page: the same one, or the print it is a reprint of), $snap (its snapshot), $company (may be gone),
    $hotel (Setting::hotelProfile), $autoprint.
--}}
@php
    $money = fn ($v) => number_format((float) $v, 2);
    $date = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y');
    $cur = $snap['currency'];
    $co = $snap['company'];
    $t = $snap['totals'];
    $lines = $snap['lines'];
    $by = $snap['by'];
    $when = $first->printedAt();
    $billTo = ($co['legal_name'] ?? null) ?: ($co['name'] ?? $first->company_name);
    $win = $snap['window'] ?? null;
    $asOfShown = $first->as_of_picked ? $first->as_of->format('d F Y') : null;
    $font = "'Inter', Arial, sans-serif";
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>Statement — {{ $billTo }} — {{ $when->format('d/m/Y H:i') }}</title>
@include('admin.invoices._print-styles', ['pdf' => false, 'font' => $font])
<style>
    .sheet { padding:14mm 12mm; }
    .doc-title h1 { font-size:20px; }
    .doc-title .filters { margin:6px 0 4px auto; max-width:92mm; font-size:11.5px; color:#444; line-height:1.5; }
    .doc-title .filters b { color:#0D1B2A; }
    table.items { font-size:11px; }
    table.items th, table.items td { padding:5px 4px; }
    table.items td.g { font-weight:600; }
    table.items td.nw { white-space:nowrap; }
    table.items tfoot td { font-weight:700; border-top:2px solid #0D1B2A; border-bottom:0; padding-top:8px; }
    .tag { font-size:9.5px; color:#777; text-transform:uppercase; letter-spacing:.05em; font-weight:400; }
    div.tag { display:block; }
    .note { margin:10px 0 0; padding:7px 10px; background:#f7f5ef; color:#444; font-size:11.5px; line-height:1.5; }
    .red { color:#B91C1C; }
    .tool-note { display:block; margin-top:8px; color:#6b7280; font-size:12px; }
    @media print {
        table.items thead { display:table-header-group; }
        table.items tr { break-inside:avoid; page-break-inside:avoid; }
        .prepared, .totals { break-inside:avoid; page-break-inside:avoid; }
        table.items th { -webkit-print-color-adjust:exact; print-color-adjust:exact; }
    }
</style>
</head>
<body @if($autoprint) data-autoprint="1" @else data-reprint="{{ route('admin.sheet.companies.prints.reprint', $print) }}" @endif>
@include('partials.protect', ['printable' => true])
<div class="toolbar">
    @if($company)<a class="grey" href="{{ route('admin.sheet.companies.show', $company) }}">&larr; Back to the statement</a>@endif
    <button type="button" onclick="window.print()">Print</button>
    @if($print->isReprint())<span class="tool-note">Saved print made by {{ $first->user_name }} on {{ $when->format('d/m/Y H:i') }}. Printing it again is added to the list.</span>@endif
</div>

<div class="sheet">
    <table class="head">
        <tr>
            <td>
                @if($hotel['logo'])<img src="{{ $hotel['logo'] }}" alt="" style="max-height:56px;max-width:220px;">@else<div class="brand">{{ $hotel['name'] }}<span>.</span></div>@endif
                <div class="hotel-info">
                    @if($hotel['logo'])<strong>{{ $hotel['name'] }}</strong><br>@endif
                    {{ $hotel['address'] }}<br>
                    {{ collect([$hotel['phone'], $hotel['email']])->filter()->join(' · ') }}
                    @if($hotel['pan'])<br>Tax No: <strong>{{ $hotel['pan'] }}</strong>@endif
                </div>
            </td>
            <td class="doc-title">
                <h1>Statement</h1>
                <div class="filters">{{ $first->filters_label }}</div>
                <table class="meta">
                    <tr><td>Date</td><td>{{ $when->format('d M Y') }}</td></tr>
                    <tr><td>{{ $asOfShown ? 'As of' : 'Counted to' }}</td><td>{{ $asOfShown ?? 'each guest\'s own end' }}</td></tr>
                    <tr><td>Stays</td><td>{{ $t['stays'] }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="parties">
        <tr>
            <td class="p">
                <div class="lbl">Account</div>
                <strong>{{ $billTo }}</strong><br>
                @if(!empty($co['contact_name']))Attn: {{ $co['contact_name'] }}<br>@endif
                @if(!empty($co['address'])){{ $co['address'] }}@if(!empty($co['city'])), {{ $co['city'] }}@endif<br>@endif
                {{ collect([$co['phone'] ?? null, $co['email'] ?? null])->filter()->join(' · ') }}
            </td>
            <td class="gap"></td>
            <td class="p">
                <div class="lbl">Company details</div>
                @if(!empty($co['tax_number']))Tax No: <strong>{{ $co['tax_number'] }}</strong><br>@endif
                @if(!empty($co['rccm']))RCCM: {{ $co['rccm'] }}<br>@endif
                @if(!empty($co['id_nat']))ID Nat.: {{ $co['id_nat'] }}<br>@endif
                Accommodation and extras of the stays below
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr><th style="width:18px;">#</th><th>Guest</th><th>Room</th><th>From</th><th>To</th><th class="num">Days</th><th class="num">Rate</th><th class="num">Billed ({{ $cur }})</th><th class="num">Paid ({{ $cur }})</th><th class="num">Due ({{ $cur }})</th><th>Factures</th></tr>
        </thead>
        <tbody>
        @foreach($lines as $i => $l)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td class="g">{{ $l['guest'] }}@if($l['in_house'])<div class="tag">in house</div>@endif</td>
                <td class="nw">{{ $l['room'] }} <span class="tag">{{ $l['building'] }}</span></td>
                <td class="nw">{{ $date($l['from']) }}</td>
                <td class="nw">{{ $date($l['to']) }}@if($l['planned'])<div class="tag">planned</div>@endif</td>
                <td class="num">{{ $l['days'] }}</td>
                <td class="num">{{ $money($l['rate']) }}</td>
                <td class="num">{{ $money($l['billed']) }}@if($l['extras'] > 0.004)<div class="cat" style="text-transform:none;">incl. {{ $money($l['extras']) }} extras</div>@endif</td>
                <td class="num">{{ $money($l['paid']) }}</td>
                <td class="num"><strong @if($l['due'] > 0.004) class="red" @endif>{{ $money($l['due']) }}</strong></td>
                <td>{{ $l['factures'] }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot>
            <tr><td colspan="7">{{ $t['stays'] }} {{ $t['stays'] === 1 ? 'stay' : 'stays' }}</td><td class="num">{{ $money($t['billed']) }}</td><td class="num">{{ $money($t['paid']) }}</td><td class="num">{{ $money($t['due']) }}</td><td></td></tr>
        </tfoot>
    </table>

    @if($snap['planned'])<div class="note">Guests still in the house are counted to their planned departure (marked “planned”).</div>@endif
    @if($win)<div class="note">Period {{ ($win['from'] ?? null) ? $date($win['from']) . ' to ' . ($win['to'] ? $date($win['to']) : $first->as_of->format('d/m/Y')) : 'up to ' . $date($win['to']) }}: From, To, Days and Billed count only this period. Paid and Due are each stay's real balance.</div>@endif

    <table class="totals">
        <tr><td>Billed</td><td class="v">{{ $cur }} {{ $money($t['billed']) }}</td></tr>
        <tr><td>Paid</td><td class="v">− {{ $cur }} {{ $money($t['paid']) }}</td></tr>
        <tr class="grand"><td>Balance due</td><td class="v">{{ $cur }} {{ $money($t['due']) }}</td></tr>
        @if($t['credit'] > 0.004)<tr><td class="cat" style="text-transform:none;">of which in credit</td><td class="v cat" style="text-transform:none;">{{ $cur }} {{ $money($t['credit']) }}</td></tr>@endif
        @if($t['overdue'] > 0.004)<tr><td class="red">Overdue (left over {{ \App\Services\Sheet\CompanyStatements::OVERDUE_DAYS }} days ago)</td><td class="v red">{{ $cur }} {{ $money($t['overdue']) }}</td></tr>@endif
    </table>

    @if($hotel['bank'])
        <div class="block"><h4>Bank Details</h4><div>{{ $hotel['bank'] }}</div></div>
    @endif

    <div class="prepared">
        Printed by <strong>{{ $by['name'] }}</strong>@if(!empty($by['job_title'])), {{ $by['job_title'] }}@endif @if(!empty($by['role']))({{ $by['role'] }})@endif on {{ $when->format('d/m/Y') }} at {{ $when->format('H:i') }}
    </div>
</div>

@if($autoprint)
<script>
    // opened by Print on the statement: the print is already recorded, so open the print dialog as soon as the page is ready. Any print after that one
    // (the button above, Ctrl+P) is recorded as a print again.
    window.__autoPrinting = true;
    window.addEventListener('load', function () { setTimeout(function () { window.focus(); window.print(); }, 150); });
</script>
@endif
<script>
    // every print of this page after the first is added to the Printed statements list (who, when): the button above and Ctrl+P both fire beforeprint
    (function () {
        var url = {!! json_encode(route('admin.sheet.companies.prints.reprint', $print)) !!}, tok = document.querySelector('meta[name="csrf-token"]').content, last = 0;
        window.addEventListener('beforeprint', function () {
            if (window.__autoPrinting) { window.__autoPrinting = false; return; }   // the print the page opened by itself: already recorded
            var now = Date.now(); if (now - last < 3000) return; last = now;         // one print, one entry, even if the browser fires the event twice
            fetch(url, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'X-CSRF-TOKEN': tok, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        });
    })();
</script>
</body>
</html>
