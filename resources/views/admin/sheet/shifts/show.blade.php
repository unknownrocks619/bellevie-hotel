@extends('layouts.admin')
@section('page-title', 'Shift close')
@section('content')
@include('admin.sheet._ui')
@include('admin.sheet.audit._ui')
@php
    $sm = fn ($v) => ((float) $v < 0 ? '−' : '') . $currency . number_format(abs((float) $v), 2);
    $local = fn ($t) => $t ? $t->copy()->setTimezone($timezone)->format('d M Y H:i') : '–';
    $snap = $close->snapshot ?? [];
@endphp
<div class="cs au">
@section('page-heading')
    {{ $close->title }}
@endsection
@section('page-sub')
<div class="ph-scope cs au">
    Closed by {{ $close->closed_by_name }} on {{ $local($close->closed_at) }} · covers {{ $local($close->from_at) }} to {{ $local($close->closed_at) }}
    @if($close->note)<div class="mt-1"><i class="bi bi-chat-left-text"></i> {{ $close->note }}</div>@endif
</div>
@endsection
@section('page-actions')
<div class="ph-scope cs au">
    @if($canUndo)
    <form method="POST" action="{{ route('admin.sheet-shifts.destroy', $close) }}" data-confirm="Undo this shift close? Its payments go back to waiting and the frozen figures are removed.">
        @csrf @method('DELETE')<button class="cs-btn"><i class="bi bi-arrow-counterclockwise"></i>Undo close</button>
    </form>
    @endif
</div>
@endsection

    @if($changes)
    <div class="cs-card"><div class="au-result warn">
        <i class="bi bi-exclamation-triangle"></i>
        <div>{{ count($changes) }} payment{{ count($changes) === 1 ? ' has' : 's have' }} been removed or changed since this shift closed. The figures below stay as they were.
            @foreach($changes as $c)<div class="cs-small">{{ $c['room'] }} · {{ $c['guest'] }} · {{ $sm($c['was']) }} → {{ $c['kind'] === 'removed' ? 'removed' : $sm($c['now']) }}</div>@endforeach
        </div>
    </div></div>
    @endif

    <div class="cs-card"><div class="cs-kpis k6">
        <div class="cs-kpi"><div class="l">Net collected</div><div class="v">{{ $sm($close->net) }}</div><div class="t">{{ $close->payments_count }} payments</div></div>
        <div class="cs-kpi"><div class="l">Received</div><div class="v">{{ $sm($close->collected) }}</div></div>
        <div class="cs-kpi"><div class="l">Refunded</div><div class="v">{{ $sm($close->refunded) }}</div></div>
        <div class="cs-kpi"><div class="l">Charges added</div><div class="v">{{ $sm($close->charged) }}</div></div>
        <div class="cs-kpi"><div class="l">Rooms occupied</div><div class="v">{{ $close->rooms_occupied }} <span class="cs-muted" style="font-size:.85rem">/ {{ $close->rooms_total }}</span></div><div class="t">{{ $close->pax }} guests</div></div>
        <div class="cs-kpi"><div class="l">Check-ins · check-outs</div><div class="v">{{ count($snap['checkins'] ?? []) }} · {{ count($snap['checkouts'] ?? []) }}</div></div>
    </div></div>

    <div class="au-grid2 mb-3">
        <div class="cs-card"><div class="cs-h"><h2>By method</h2></div>
            <table class="au-table"><tbody>@forelse($close->by_method ?? [] as $k => $v)<tr><td>{{ $methods[$k] ?? ucfirst($k) }}</td><td class="r num">{{ $sm($v) }}</td></tr>@empty<tr><td class="au-empty-row">No payments</td></tr>@endforelse</tbody></table></div>
        <div class="cs-card"><div class="cs-h"><h2>By person</h2></div>
            <table class="au-table"><tbody>@forelse($close->by_person ?? [] as $p)<tr><td>{{ $p['name'] }}</td><td class="r mute">{{ $p['count'] }}</td><td class="r num">{{ $sm($p['net']) }}</td></tr>@empty<tr><td class="au-empty-row">No payments</td></tr>@endforelse</tbody></table></div>
    </div>

    <div class="cs-card"><div class="cs-h"><h2>Payments</h2></div>
        @if(!empty($snap['payments']))@include('admin.sheet.shifts._payments', ['lines' => $snap['payments']])@else<div class="au-empty-row">No payments in this shift.</div>@endif
    </div>

    @if(!empty($snap['charges']))
    <div class="cs-card"><div class="cs-h"><h2>Charges added</h2></div><div class="au-wrap au-scroll"><table class="au-table">
        <thead><tr><th>Room</th><th>Guest</th><th>Kind</th><th>Added by</th><th class="r">Amount</th></tr></thead>
        <tbody>@foreach($snap['charges'] as $c)<tr><td>{{ $c['room'] }}</td><td>{{ $c['guest'] }}</td><td>{{ ucfirst($c['kind']) }}</td><td>{{ $c['by'] ?? 'Unknown' }}</td><td class="r num">{{ $sm($c['amount']) }}</td></tr>@endforeach</tbody>
    </table></div></div>
    @endif

    <div class="au-grid2 mb-3">
        @foreach(['checkins' => 'Check-ins entered', 'checkouts' => 'Check-outs'] as $key => $title)
        <div class="cs-card"><div class="cs-h"><h2>{{ $title }}</h2></div>
            <div class="au-scroll"><table class="au-table"><tbody>@forelse($snap[$key] ?? [] as $s)<tr><td>{{ $s['room'] }}</td><td>{{ $s['guest'] }}</td><td class="r num">{{ $sm($s['rate']) }}</td></tr>@empty<tr><td class="au-empty-row">None</td></tr>@endforelse</tbody></table></div></div>
        @endforeach
    </div>

    <div class="cs-card"><div class="cs-h"><h2>Rooms at handover</h2></div>
        <div class="au-wrap au-scroll"><table class="au-table">
            <thead><tr><th>Room</th><th>Guest</th><th>Company</th><th class="r">Pax</th><th class="r">Rate</th><th class="r">Total</th><th class="r">Paid</th><th class="r">Due</th></tr></thead>
            <tbody>@foreach($snap['rooms'] ?? [] as $r)<tr><td>{{ $r['room'] }}</td><td>{{ $r['guest'] }}</td><td>{{ $r['company'] ?: 'Individual' }}</td><td class="r">{{ $r['pax'] }}</td><td class="r num">{{ $sm($r['rate']) }}</td><td class="r num">{{ $sm($r['total']) }}</td><td class="r num">{{ $sm($r['paid']) }}</td><td class="r num">{{ $sm($r['due']) }}</td></tr>@endforeach</tbody>
        </table></div>
    </div>
</div>
@endsection
