{{--
    Collated invoice: one invoice for a company's stays over a period (Invoices → Collate invoice).
    One template for the screen (print / Download PDF toolbar) and the PDF ($pdf = true, rendered by dompdf, so tables and plain CSS only).
    Vars: $invoice (with company, creator, bookings.payments), $currency, $hotel (Setting::hotelProfile, logo may be a data URI), $pdf.
--}}
@php
    $money = fn ($v) => number_format((float) $v, 2);
    $co = $invoice->company_snapshot ?? [];
    $taxLabel = $invoice->tax_label ?: 'VAT';
    $items = $invoice->items ?? [];
    $rate = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
    $words = null;
    if (class_exists(\NumberFormatter::class)) {
        try { $words = ucfirst((new \NumberFormatter('en', \NumberFormatter::SPELLOUT))->format(floor($invoice->total))); } catch (\Throwable $e) {}
    }
    $billTo = ($co['legal_name'] ?? null) ?: ($co['name'] ?? $invoice->company?->name);
    $sum = $invoice->paidSummary();
    $paid = $sum['paid'];
    $balance = $sum['balance'];
    $font = $pdf ? "'DejaVu Sans', sans-serif" : "'Inter', Arial, sans-serif";
    $period = $invoice->period_from?->format('M Y') . ($invoice->period_from && $invoice->period_to && !$invoice->period_from->isSameMonth($invoice->period_to) ? ' – ' . $invoice->period_to->format('M Y') : '');
    $me = auth()->user();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Invoice {{ $invoice->number }} — {{ $billTo }}</title>
@unless($pdf)<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">@endunless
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
</head>
<body>
@unless($pdf)@include('partials.protect', ['printable' => true])@endunless
@unless($pdf)
<div class="toolbar">
    @if($me?->canRoute('admin.invoices.pdf'))<a class="navy" href="{{ route('admin.invoices.pdf', $invoice) }}">Download PDF</a>@endif
    <button onclick="window.print()">Print</button>
    <a class="grey" href="{{ route('admin.invoices.index', ['restore' => 1]) }}">Back to Invoices</a>
</div>
@endunless

<div class="sheet">
    <table class="head">
        <tr>
            <td>
                @if($hotel['logo'])<img src="{{ $hotel['logo'] }}" alt="" style="max-height:56px;max-width:220px;">@else<div class="brand">{{ $hotel['name'] }}<span>.</span></div>@endif
                <div class="hotel-info">
                    @if($hotel['logo'])<strong>{{ $hotel['name'] }}</strong><br>@endif
                    {{ $hotel['address'] }}<br>
                    {{ collect([$hotel['phone'], $hotel['email']])->filter()->join(' · ') }}
                    @if($hotel['pan'])<br>{{ $taxLabel }} No: <strong>{{ $hotel['pan'] }}</strong>@endif
                </div>
            </td>
            <td class="doc-title">
                <h1>Invoice</h1>
                <table class="meta">
                    <tr><td>No.</td><td><strong>{{ $invoice->number }}</strong></td></tr>
                    @if($invoice->normalisee_number)<tr><td>Normalisée</td><td><strong>{{ $invoice->normalisee_number }}</strong></td></tr>@endif
                    <tr><td>Date</td><td>{{ $invoice->issue_date->format('d M Y') }}</td></tr>
                    <tr><td>Period</td><td>{{ $period }}</td></tr>
                    <tr><td>Stays</td><td>{{ count($items) }}</td></tr>
                </table>
                @if($invoice->trashed())<div class="void">VOID</div>@endif
            </td>
        </tr>
    </table>

    <table class="parties">
        <tr>
            <td class="p">
                <div class="lbl">Bill To</div>
                <strong>{{ $billTo }}</strong><br>
                @if(!empty($co['contact_name']))Attn: {{ $co['contact_name'] }}<br>@endif
                @if(!empty($co['address'])){{ $co['address'] }}@if(!empty($co['city'])), {{ $co['city'] }}@endif<br>@endif
                {{ collect([$co['phone'] ?? null, $co['email'] ?? null])->filter()->join(' · ') }}
            </td>
            <td class="gap"></td>
            <td class="p">
                <div class="lbl">Company details</div>
                @if(!empty($co['tax_number'])){{ $taxLabel }} / tax No: <strong>{{ $co['tax_number'] }}</strong><br>@endif
                @if(!empty($co['rccm']))RCCM: {{ $co['rccm'] }}<br>@endif
                @if(!empty($co['id_nat']))ID Nat.: {{ $co['id_nat'] }}<br>@endif
                Accommodation for the period <strong>{{ $period }}</strong>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr><th style="width:24px;">#</th><th>Booking</th><th>Guest · room</th><th>Stay</th><th class="num">Amount ({{ $currency }})</th><th class="num">Total ({{ $currency }})</th></tr>
        </thead>
        <tbody>
        @foreach($items as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td><strong>{{ $item['booking_ref'] ?? '' }}</strong>@if(!empty($item['own_invoice']))<div class="cat" style="text-transform:none;">invoice {{ $item['own_invoice'] }}</div>@endif</td>
                <td>{{ $item['description'] }}</td>
                <td>{{ \Illuminate\Support\Carbon::parse($item['check_in'])->format('d M') }} – {{ \Illuminate\Support\Carbon::parse($item['check_out'])->format('d M Y') }}<div class="cat" style="text-transform:none;">{{ $item['qty_label'] }} × {{ $money($item['unit_price']) }}@if(!empty($item['extras'])) + extras {{ $money($item['extras']) }}@endif</div></td>
                <td class="num">{{ $money($item['money']['subtotal'] - $item['money']['discount']) }}</td>
                <td class="num">{{ $money($item['money']['total']) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Subtotal{{ $invoice->tax > 0 ? ' (excl. ' . $taxLabel . ')' : '' }}</td><td class="v">{{ $currency }} {{ $money($invoice->subtotal) }}</td></tr>
        @if($invoice->discount > 0)<tr><td>Discount</td><td class="v">− {{ $currency }} {{ $money($invoice->discount) }}</td></tr>@endif
        @if($invoice->service_charge > 0)<tr><td>Service Charge</td><td class="v">{{ $currency }} {{ $money($invoice->service_charge) }}</td></tr>@endif
        @if($invoice->tax > 0)<tr><td>{{ $taxLabel }}</td><td class="v">{{ $currency }} {{ $money($invoice->tax) }}</td></tr>@endif
        <tr class="grand"><td>Total</td><td class="v">{{ $currency }} {{ $money($invoice->total) }}</td></tr>
        @if($paid > 0)
            <tr><td>Paid</td><td class="v">− {{ $currency }} {{ $money($paid) }}</td></tr>
            <tr><td><strong>Balance due</strong></td><td class="v"><strong>{{ $currency }} {{ $money($balance) }}</strong></td></tr>
        @endif
    </table>
    @if($words)<div class="words">In words: {{ $words }} only.</div>@endif

    @if($invoice->notes)
        <div class="block"><h4>Notes</h4><div>{{ $invoice->notes }}</div></div>
    @endif
    @if($hotel['bank'])
        <div class="block"><h4>Bank Details</h4><div>{{ $hotel['bank'] }}</div></div>
    @endif
    @if($invoice->terms)
        <div class="block"><h4>Terms &amp; Conditions</h4><div>{{ $invoice->terms }}</div></div>
    @endif

    @if($invoice->creator)
    <div class="prepared">
        Prepared by: <strong>{{ $invoice->creator->name }}</strong>@if($invoice->creator->job_title), {{ $invoice->creator->job_title }}@endif
        @if($invoice->creator->phone)<br>{{ $invoice->creator->phone }}@endif
        @if($invoice->creator->email) · {{ $invoice->creator->email }}@endif
    </div>
    @endif
    <div class="foot">Thank you for your business.</div>
</div>
</body>
</html>
