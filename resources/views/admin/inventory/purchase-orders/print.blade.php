<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $po->number }} — Purchase order</title>
    <style>
        body { font-family: Inter, Arial, sans-serif; color: #111827; font-size: 13px; margin: 32px; }
        h1 { font-family: 'Playfair Display', Georgia, serif; color: #0D1B2A; margin: 0; font-size: 24px; }
        .top { display: flex; justify-content: space-between; border-bottom: 3px solid #C9A227; padding-bottom: 14px; margin-bottom: 18px; }
        .muted { color: #6B7280; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { padding: 8px 10px; border-bottom: 1px solid #E5E7EB; text-align: left; }
        th { background: #FAFAFA; font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: #4B5563; }
        .n { text-align: right; }
        tfoot td { font-weight: 700; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .sign { margin-top: 60px; display: flex; justify-content: space-between; }
        .sign div { border-top: 1px solid #9CA3AF; width: 200px; padding-top: 6px; text-align: center; font-size: 12px; }
        @media print { .no-print { display: none; } body { margin: 12mm; } }
    </style>
</head>
<body>
<p class="no-print"><button onclick="window.print()">Print</button></p>
<div class="top">
    <div>
        @if($hotel['logo'])<img src="{{ $hotel['logo'] }}" alt="" style="max-height:48px"><br>@endif
        <strong>{{ $hotel['name'] }}</strong><br><span class="muted">{{ $hotel['address'] }}<br>{{ $hotel['phone'] }} {{ $hotel['email'] }}@if($hotel['pan'])<br>PAN {{ $hotel['pan'] }}@endif</span>
    </div>
    <div style="text-align:right">
        <h1>Purchase order</h1>
        <div style="font-size:16px;font-weight:600;margin-top:4px">{{ $po->number }}</div>
        <div class="muted">Date {{ $po->order_date->format('j M Y') }}@if($po->expected_date)<br>Deliver by {{ $po->expected_date->format('j M Y') }}@endif</div>
    </div>
</div>
<div class="grid">
    <div><div class="muted">Supplier</div><strong>{{ $po->supplier?->name }}</strong><br>{{ $po->supplier?->contact_person }}<br>{{ $po->supplier?->phone }} {{ $po->supplier?->email }}<br>{{ $po->supplier?->address }}@if($po->supplier?->pan_number)<br>PAN {{ $po->supplier->pan_number }}@endif</div>
    <div><div class="muted">Deliver to</div><strong>{{ $hotel['name'] }} — {{ $po->location?->name }}</strong></div>
</div>
<table>
    <thead><tr><th>#</th><th>Item</th><th class="n">Quantity</th><th>Unit</th><th class="n">Rate</th><th class="n">Disc.</th><th>Tax</th><th class="n">Amount</th></tr></thead>
    <tbody>
    @foreach($po->lines as $l)
        <tr><td>{{ $loop->iteration }}</td><td>{{ $l->item->name }}@if($l->department)<div style="color:#666;font-size:11px">for {{ $l->department->name }}</div>@endif</td><td class="n">{{ App\Models\InvItem::num($l->qty_entered) }}</td><td>{{ $l->unit_name }}</td>
            <td class="n">{{ number_format($l->unit_price, 2) }}</td><td class="n">{{ $l->discount_pct ? rtrim(rtrim(number_format($l->discount_pct, 2), '0'), '.') . '%' : '—' }}</td>
            <td>{{ App\Models\InvPurchaseOrder::taxLabel($l->tax_rate) }}</td><td class="n">{{ number_format($l->lineTotal(), 2) }}</td></tr>
    @endforeach
    </tbody>
    <tfoot>
        <tr><td colspan="7" class="n" style="font-weight:400">Subtotal</td><td class="n" style="font-weight:400">{{ number_format($po->subtotal, 2) }}</td></tr>
        <tr><td colspan="7" class="n" style="font-weight:400">Discount</td><td class="n" style="font-weight:400">{{ $po->discount_total ? '−' . number_format($po->discount_total, 2) : '—' }}</td></tr>
        <tr><td colspan="7" class="n" style="font-weight:400">{{ $po->prices_include_tax ? $tax . ' included in the prices' : 'Tax' }}</td><td class="n" style="font-weight:400">{{ $po->tax_total ? number_format($po->tax_total, 2) : '—' }}</td></tr>
        <tr><td colspan="7" class="n">Total ({{ $po->currency ?: trim($cur) }})</td><td class="n">{{ number_format($po->total, 2) }}</td></tr>
    </tfoot>
</table>
@if($po->notes)<p style="white-space:pre-line;margin-top:16px">{{ $po->notes }}</p>@endif
<div class="sign"><div>Prepared by{{ $po->creator ? ': ' . $po->creator->name : '' }}</div><div>Approved by{{ $po->approver ? ': ' . $po->approver->name : '' }}</div></div>
</body>
</html>
