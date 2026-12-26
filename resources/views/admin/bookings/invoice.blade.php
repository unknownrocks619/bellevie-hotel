{{-- One template for the screen (print toolbar) and the PDF emailed to the guest ($pdf = true, dompdf: tables and plain CSS only, no flexbox). --}}
@php
    $pdf = $pdf ?? false;
    $money = fn($v) => number_format((float) $v, 2);
    $taxLabel = $invoice->tax_label ?: 'VAT';
    $snap = $invoice->booking_snapshot;
    $words = null;
    if (class_exists(\NumberFormatter::class)) {
        try { $words = ucfirst((new \NumberFormatter('en', \NumberFormatter::SPELLOUT))->format(floor($invoice->total))); } catch (\Throwable $e) {}
    }
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Invoice {{ $invoice->number }} — {{ $snap['name'] }}</title>
@unless($pdf)<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Playfair+Display:wght@700&display=swap" rel="stylesheet">@endunless
<style>
    * { box-sizing:border-box; }
    body { font-family:{!! $pdf ? "'DejaVu Sans', sans-serif" : "'Inter',Arial,sans-serif" !!}; color:#222; background:{{ $pdf ? '#fff' : '#e9ecef' }}; margin:0; font-size:{{ $pdf ? '10.5px' : '13px' }}; }
    @if($pdf) @page { size:A4; margin:14mm 13mm; } @endif
    .toolbar { text-align:center; padding:14px; }
    .toolbar button, .toolbar a { background:#C9A227; color:#fff; border:none; padding:8px 18px; border-radius:6px; font-weight:600; cursor:pointer; text-decoration:none; font-size:13px; margin:0 4px; }
    .toolbar a { background:#6c757d; }
    .sheet { {{ $pdf ? '' : 'width:210mm; min-height:297mm; margin:0 auto 30px; background:#fff; padding:16mm 15mm; box-shadow:0 2px 12px rgba(0,0,0,.12);' }} }
    table.head, table.parties { width:100%; border-collapse:collapse; }
    table.head { border-bottom:3px solid #0D1B2A; }
    table.head td { vertical-align:top; padding-bottom:12px; }
    .brand { font-family:{!! $pdf ? "'DejaVu Serif', serif" : "'Playfair Display',serif" !!}; font-size:26px; color:#0D1B2A; }
    .brand span { color:#C9A227; }
    .hotel-info { font-size:11.5px; color:#555; line-height:1.55; margin-top:4px; }
    .doc-title { text-align:right; }
    .doc-title h1 { margin:0; font-size:22px; letter-spacing:.12em; color:#C9A227; text-transform:uppercase; }
    .doc-title table td { padding:1px 0 1px 12px; font-size:12px; }
    .doc-title table td:first-child { color:#777; }
    table.parties { margin:18px 0; }
    table.parties td.party { width:49%; vertical-align:top; background:#f7f5ef; padding:12px 14px; line-height:1.6; }
    table.parties td.gap { width:2%; }
    .party .lbl { font-size:10px; text-transform:uppercase; letter-spacing:.1em; color:#999; font-weight:700; margin-bottom:2px; }
    table.items { width:100%; border-collapse:collapse; margin-top:6px; }
    table.items th { background:#0D1B2A; color:#fff; font-weight:600; font-size:11.5px; padding:8px; text-align:left; }
    table.items td { padding:8px; border-bottom:1px solid #eee; vertical-align:top; }
    table.items .num { text-align:right; white-space:nowrap; }
    .cat { font-size:10px; color:#999; text-transform:uppercase; letter-spacing:.05em; }
    .totals { width:46%; margin-left:54%; margin-top:10px; border-collapse:collapse; }
    .totals td { padding:5px 8px; }
    .totals td:last-child { text-align:right; white-space:nowrap; }
    .totals .grand td { border-top:2px solid #0D1B2A; font-weight:700; font-size:15px; padding-top:8px; }
    .words { font-style:italic; color:#555; margin-top:6px; text-align:right; font-size:12px; }
    .block { margin-top:18px; }
    .block h4 { font-size:11px; text-transform:uppercase; letter-spacing:.1em; color:#C9A227; margin:0 0 6px; }
    .block div { white-space:pre-line; line-height:1.6; color:#444; }
    .exempt { display:inline-block; border:1px solid #198754; color:#198754; padding:2px 8px; border-radius:4px; font-size:11px; font-weight:600; }
    .prepared { margin-top:28px; font-size:12px; color:#444; line-height:1.6; }
    .foot { margin-top:30px; text-align:center; font-size:10.5px; color:#999; }
    @media print {
        body { background:#fff; }
        .toolbar { display:none; }
        .sheet { box-shadow:none; margin:0; width:auto; min-height:auto; padding:0; }
        @page { size:A4; margin:14mm 12mm; }
    }
</style>
</head>
<body>
@unless($pdf)
@include('partials.protect', ['printable' => true])
<div class="toolbar">
    <a href="{{ route('admin.bookings.show', $booking) }}">&larr; Back to Booking</a>
    <button onclick="window.print()">Print / Save as PDF</button>
</div>
@endunless

<div class="sheet">
    <table class="head"><tr>
        <td>
            @if($hotel['logo'])<img src="{{ $hotel['logo'] }}" alt="" style="max-height:56px;max-width:220px;">@else<div class="brand">{{ $hotel['name'] }}<span>.</span></div>@endif
            <div class="hotel-info">
                @if($hotel['logo'])<strong>{{ $hotel['name'] }}</strong><br>@endif
                {{ $hotel['address'] }}<br>
                {{ collect([$hotel['phone'], $hotel['email']])->filter()->join(' · ') }}
                @if($hotel['pan'])<br>PAN / {{ $taxLabel }} No: <strong>{{ $hotel['pan'] }}</strong>@endif
            </div>
        </td>
        <td class="doc-title">
            <h1>Invoice</h1>
            <table style="margin-left:auto;margin-top:6px;border-collapse:collapse;">
                <tr><td>No.</td><td><strong>{{ $invoice->number }}</strong></td></tr>
                <tr><td>Date</td><td>{{ $invoice->issue_date->format('d M Y') }}</td></tr>
                <tr><td>Booking ref.</td><td>{{ $snap['reference'] }}</td></tr>
            </table>
        </td>
    </tr></table>

    <table class="parties"><tr>
        <td class="party">
            <div class="lbl">Bill To</div>
            {{-- One invoice for the whole booking: made out to the company when there is one, else to the primary contact. --}}
            @if(!empty($snap['company']))<strong>{{ $snap['company_legal'] ?: $snap['company'] }}</strong><br>@if(!empty($snap['company_tax_number'])){{ $taxLabel }} / tax No: <strong>{{ $snap['company_tax_number'] }}</strong><br>@endif
            Attn: {{ $snap['name'] }}<br>
            @else<strong>{{ $snap['name'] }}</strong><br>@endif
            {{ collect([$snap['phone'] ?? null, $snap['email'] ?? null])->filter()->join(' · ') }}
            @if($invoice->tax_exempt)<div style="margin-top:4px;"><span class="exempt">{{ strtoupper($taxLabel) }} EXEMPT</span></div>@endif
        </td>
        <td class="gap"></td>
        <td class="party">
            <div class="lbl">Stay</div>
            <strong>{{ \Carbon\Carbon::parse($snap['check_in'])->format('d M Y') }}</strong> to <strong>{{ \Carbon\Carbon::parse($snap['check_out'])->format('d M Y') }}</strong> ({{ $snap['nights'] }} {{ \Illuminate\Support\Str::plural('night', (int) $snap['nights']) }}{{ count($snap['people'] ?? []) > 1 ? ' in total' : '' }})<br>
            @if(count($snap['people'] ?? []) > 1)
                @foreach($snap['people'] as $pp)<span style="color:#555;">{{ $pp['name'] }}: {{ $pp['room'] }}, {{ \Carbon\Carbon::parse($pp['check_in'])->format('d M') }} – {{ \Carbon\Carbon::parse($pp['check_out'])->format('d M Y') }} ({{ $pp['nights'] }} {{ \Illuminate\Support\Str::plural('night', $pp['nights']) }})</span><br>@endforeach
            @endif
            Guests: {{ $snap['adults'] }} adults{{ !empty($snap['children']) ? ', ' . $snap['children'] . ' children' : '' }}<br>
            Payment: {{ \App\Models\Booking::PAYMENT_STYLES[$snap['payment_status']]['label'] ?? ucfirst($snap['payment_status']) }}@if(!empty($snap['payment_method'])) · {{ \App\Models\Booking::PAYMENT_METHODS[$snap['payment_method']] ?? \Illuminate\Support\Str::headline($snap['payment_method']) }}@endif
        </td>
    </tr></table>

    <table class="items">
        <thead><tr><th style="width:28px;">#</th><th>Description</th><th>Quantity</th><th class="num">Rate ({{ $currency }})</th><th class="num">Amount ({{ $currency }})</th></tr></thead>
        <tbody>
        @foreach($invoice->items as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td><div class="cat">{{ \App\Models\LeadItem::CATEGORIES[$item['category'] ?? 'room']['label'] ?? 'Other' }}</div>{{ \App\Models\LeadItem::printedDescription($item) }}@if($stay = \App\Models\LeadItem::stayText($item['check_in'] ?? null, $item['check_out'] ?? null))<div class="cat" style="text-transform:none;">{{ $stay }}</div>@endif</td>
                <td>{{ $item['qty_label'] }}</td>
                <td class="num">{{ $money($item['unit_price']) }}@if(!empty($item['vat_inclusive']))<div class="cat">incl. {{ $taxLabel }}: {{ $money($item['gross_unit_price']) }}</div>@endif</td>
                <td class="num">{{ $money($item['amount']) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Subtotal{{ $invoice->tax > 0 ? ' (excl. ' . $taxLabel . ')' : '' }}</td><td>{{ $currency }} {{ $money($invoice->subtotal) }}</td></tr>
        @if($invoice->discount > 0)<tr><td>Discount</td><td>− {{ $currency }} {{ $money($invoice->discount) }}</td></tr>@endif
        @if($invoice->service_charge_rate > 0)<tr><td>Service Charge ({{ (float) $invoice->service_charge_rate }}%)</td><td>{{ $currency }} {{ $money($invoice->service_charge) }}</td></tr>@endif
        @if($invoice->tax_exempt)<tr><td>{{ $taxLabel }}</td><td>Exempt</td></tr>
        @elseif($invoice->tax_rate > 0)<tr><td>{{ $taxLabel }} ({{ (float) $invoice->tax_rate }}%)</td><td>{{ $currency }} {{ $money($invoice->tax) }}</td></tr>@endif
        <tr class="grand"><td>Gross Total</td><td>{{ $currency }} {{ $money($invoice->total) }}</td></tr>
    </table>
    @if($words)<div class="words">In words: {{ $words }} only.</div>@endif

    @if($invoice->notes)<div class="block"><h4>Notes</h4><div>{{ $invoice->notes }}</div></div>@endif
    @if($hotel['bank'])<div class="block"><h4>Bank Details</h4><div>{{ $hotel['bank'] }}</div></div>@endif
    @if($invoice->terms)<div class="block"><h4>Terms</h4><div>{{ $invoice->terms }}</div></div>@endif

    @if($invoice->creator)
    <div class="prepared">Prepared by: <strong>{{ $invoice->creator->name }}</strong>@if($invoice->creator->job_title), {{ $invoice->creator->job_title }}@endif</div>
    @endif
</div>
</body>
</html>
