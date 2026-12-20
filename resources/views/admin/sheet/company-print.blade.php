{{-- Printable statement of one company. Standalone page (no admin layout); the shielded admin pages block printing, this one allows it. --}}
@php
    $m = fn ($v) => number_format((float) $v, 2);
    $total = fn ($rows, $key) => $rows->sum(fn ($r) => in_array($key, ['room', 'resto', 'laundry', 'other', 'total'], true) ? $r['p'][$key] : $r['fig'][$key]);   // what was billed is the period's; paid and due are the real balance
    $owed = round($rows->sum(fn ($r) => max(0, $r['fig']['due'])), 2);
    $credit = round($rows->sum(fn ($r) => min(0, $r['fig']['due'])) * -1, 2);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Statement — {{ $company->name }} — {{ $asOf->format('d M Y') }}</title>
<style>
    * { box-sizing:border-box; }
    body { font-family:'Inter',Arial,sans-serif; color:#222; background:#e9ecef; margin:0; font-size:12px; }
    .toolbar { text-align:center; padding:14px; } .toolbar button, .toolbar a { background:#C9A227; color:#fff; border:none; padding:8px 18px; border-radius:6px; font-weight:600; cursor:pointer; text-decoration:none; font-size:13px; } .toolbar a { background:#6c757d; }
    .sheet { width:297mm; min-height:210mm; margin:0 auto 30px; background:#fff; padding:12mm 12mm; box-shadow:0 2px 12px rgba(0,0,0,.12); }
    table { width:100%; border-collapse:collapse; } table.head { border-bottom:3px solid #0D1B2A; margin-bottom:14px; } table.head td { vertical-align:top; padding-bottom:10px; }
    h1 { margin:0; font-size:20px; color:#0D1B2A; } .muted { color:#6b7280; } .gold { color:#8A6D12; }
    table.t th { background:#0D1B2A; color:#fff; font-size:10px; text-transform:uppercase; letter-spacing:.04em; padding:6px 8px; text-align:left; } table.t th.r, table.t td.r { text-align:right; }
    table.t td { padding:5px 8px; border-bottom:1px solid #E5E7EB; } table.t tfoot td { font-weight:700; border-top:2px solid #0D1B2A; border-bottom:0; }
    .sum { margin:14px 0; } .sum td { padding:4px 10px 4px 0; } .big { font-size:15px; font-weight:700; }
    .red { color:#B91C1C; } h2 { font-size:12px; text-transform:uppercase; letter-spacing:.06em; color:#8A6D12; margin:18px 0 6px; }
    @media print { body { background:#fff; } .toolbar { display:none; } .sheet { box-shadow:none; margin:0; width:auto; padding:0; } @page { size:A4 landscape; margin:10mm; } }
</style>
</head>
<body>
@include('partials.protect', ['printable' => true])
<div class="toolbar"><button onclick="window.print()">Print / save as PDF</button> <a href="{{ route('admin.sheet.companies.show', $company) }}">Back</a></div>
<div class="sheet">
    <table class="head"><tr>
        <td>@if($hotel['logo'])<img src="{{ $hotel['logo'] }}" alt="" style="max-height:44px;margin-bottom:6px"><br>@endif<b>{{ $hotel['name'] }}</b><div class="muted">{{ $hotel['address'] }}@if($hotel['phone']) · {{ $hotel['phone'] }}@endif @if($hotel['email']) · {{ $hotel['email'] }}@endif</div>@if($hotel['pan'])<div class="muted">Tax no. {{ $hotel['pan'] }}</div>@endif</td>
        <td style="text-align:right"><h1>Statement of account</h1><div class="muted">As of {{ $asOf->format('d F Y') }}</div>@if($rows->contains(fn ($r) => $r['end']))<div class="muted">Guests still in the house are counted to their planned departure (marked “planned”).</div>@endif<div class="muted">{{ $statuses[$f['status']] ?? '' }}@if($f['from'] || $f['to']) · arrivals {{ $f['from'] ?: '…' }} to {{ $f['to'] ?: '…' }}@endif</div>@if($win)<div class="muted">Period {{ ($win['from'] ?? null) ? $win['from']->format('d/m/Y') . ' to ' . (($win['to'] ?? null) ?: $asOf)->format('d/m/Y') : 'up to ' . $win['to']->format('d/m/Y') }}: From, To, Days and Billed count only this period. Paid and Due are each stay's real balance.</div>@endif</td>
    </tr></table>

    <table class="sum"><tr>
        <td style="width:50%"><div class="muted">Account</div><div class="big">{{ $company->legal_name ?: $company->name }}</div>
            @if($company->tax_number)<div>Tax no. {{ $company->tax_number }}</div>@endif
            @if($company->address || $company->city)<div>{{ collect([$company->address, $company->city, $company->country])->filter()->implode(', ') }}</div>@endif
            @if($company->contact_name)<div>Attn: {{ $company->contact_name }}</div>@endif</td>
        <td style="text-align:right">
            <div>Billed <b>{{ $currency }}{{ $m($total($rows, 'total')) }}</b> · Paid <b>{{ $currency }}{{ $m($total($rows, 'paid')) }}</b></div>
            <div class="big {{ $owed > 0 ? 'red' : '' }}">Amount due {{ $currency }}{{ $m($owed) }}</div>
            @if($credit > 0.004)<div class="muted">In credit {{ $currency }}{{ $m($credit) }}</div>@endif
            @if($sum['overdue'] > 0.004)<div class="red">Overdue (left over {{ \App\Services\Sheet\CompanyStatements::OVERDUE_DAYS }} days ago): {{ $currency }}{{ $m($sum['overdue']) }}</div>@endif
        </td>
    </tr></table>

    <table class="t">
        <thead><tr><th>Guest</th><th>Room</th><th>From</th><th>To</th><th class="r">Days</th><th class="r">Rate</th><th class="r">Room</th><th class="r">Resto</th><th class="r">Laundry</th><th class="r">Other</th><th class="r">Billed</th><th class="r">Paid</th><th class="r">Due</th><th>Factures</th></tr></thead>
        <tbody>@foreach($rows as $r) @php $s = $r['stay']; $g = $r['fig']; $pp = $r['p']; @endphp
            <tr><td>{{ $s->guest_name }}</td><td>{{ $s->room->number }}</td><td>{{ $pp['from']->format('d/m/Y') }}</td><td>{{ $pp['to']->format('d/m/Y') }}@if($r['end']) <span class="muted">planned</span>@endif</td><td class="r">{{ $pp['days'] }}</td><td class="r">{{ $m($s->rate) }}</td><td class="r">{{ $m($pp['room']) }}</td><td class="r">{{ $pp['resto'] ? $m($pp['resto']) : '' }}</td><td class="r">{{ $pp['laundry'] ? $m($pp['laundry']) : '' }}</td><td class="r">{{ $pp['other'] ? $m($pp['other']) : '' }}</td><td class="r">{{ $m($pp['total']) }}</td><td class="r">{{ $m($g['paid']) }}</td><td class="r"><b>{{ $m($g['due']) }}</b></td><td>{{ $s->factures->pluck('number')->implode(' ') }}</td></tr>
        @endforeach</tbody>
        <tfoot><tr><td colspan="6">{{ $rows->count() }} stays</td><td class="r">{{ $m($total($rows, 'room')) }}</td><td class="r">{{ $m($total($rows, 'resto')) }}</td><td class="r">{{ $m($total($rows, 'laundry')) }}</td><td class="r">{{ $m($total($rows, 'other')) }}</td><td class="r">{{ $m($total($rows, 'total')) }}</td><td class="r">{{ $m($total($rows, 'paid')) }}</td><td class="r">{{ $m($total($rows, 'due')) }}</td><td></td></tr></tfoot>
    </table>

    @if($payments->isNotEmpty())
    <h2>Payments received</h2>
    <table class="t"><thead><tr><th>Date</th><th>Method</th><th>Reference</th><th class="r">Amount</th></tr></thead>
        <tbody>@foreach($payments as $p)<tr><td>{{ $p->paid_on->format('d/m/Y') }}</td><td>{{ $p->methodLabel() }}</td><td>{{ collect([$p->reference, $p->bank_name])->filter()->unique()->implode(' · ') }}</td><td class="r">{{ $m($p->amount) }}</td></tr>@endforeach</tbody></table>
    @endif
    @if($hotel['bank'])<h2>Pay to</h2><div style="white-space:pre-line">{{ $hotel['bank'] }}</div>@endif

    @php $by = auth()->user(); @endphp
    <div class="muted" style="margin-top:22px;padding-top:8px;border-top:1px solid #E5E7EB;font-size:11px;">
        Printed by <strong style="color:#222">{{ $by->name }}</strong>@if($by->job_title), {{ $by->job_title }}@endif
        ({{ $by->role_label }}) · {{ now()->format('d M Y, H:i') }}
    </div>
</div>
</body>
</html>
