@extends('layouts.admin')
@section('page-title', $po->number)
@section('content')
@include('admin.inventory._assets')
@php
    $u = auth()->user();
    $mayChange = $mayChange ?? true;   // false: other departments also have items on this order
@endphp
<div class="iv">
@section('page-badges')
<div class="ph-scope iv">
    @include('admin.inventory._status', ['label' => $po->status_label, 'style' => $po->status_style])
</div>
@endsection
@section('page-sub')
    {{ $po->supplier?->name }} → {{ $po->location?->name }} · ordered {{ $po->order_date->format('j M Y') }}@if($po->expected_date) · expected {{ $po->expected_date->format('j M Y') }}@endif
    @if($po->isOverdue())<span class="iv-pill iv-pill-low">Overdue</span>@endif
@endsection
@section('page-actions')
<div class="ph-scope iv">
    @if($mayChange)
    <a class="iv-btn" href="{{ route('admin.inventory.purchase-orders.print', $po) }}" target="_blank"><i class="bi bi-printer"></i> Print</a>
    @if($po->status !== 'draft' && $po->isEditable())
        @canroute('admin.inventory.purchase-orders.edit')<a class="iv-btn" href="{{ route('admin.inventory.purchase-orders.edit', $po) }}" title="Saving changes puts the order back to draft"><i class="bi bi-pencil"></i> Edit</a>@endcanroute
    @endif
    @if($po->status === 'draft')
        @canroute('admin.inventory.purchase-orders.edit')<a class="iv-btn" href="{{ route('admin.inventory.purchase-orders.edit', $po) }}"><i class="bi bi-pencil"></i> Edit</a>@endcanroute
        @canroute('admin.inventory.purchase-orders.submit')
        <form method="POST" action="{{ route('admin.inventory.purchase-orders.submit', $po) }}">@csrf<button class="iv-btn iv-btn-gold"><i class="bi bi-send"></i> Submit order</button></form>
        @endcanroute
    @endif
    @if($po->status === 'pending_approval')
        @canroute('admin.inventory.purchase-orders.approve')
        <button class="iv-btn" type="button" data-bs-toggle="modal" data-bs-target="#rejectModal">Send back</button>
        <form method="POST" action="{{ route('admin.inventory.purchase-orders.approve', $po) }}" data-confirm="Approve {{ $po->number }} for {{ $po->currency }} {{ number_format($po->total, 2) }}{{ $po->isForeign() && $po->homeTotal() !== null ? ' (about ' . $cur . number_format($po->homeTotal(), 2) . ')' : '' }}?">@csrf<button class="iv-btn iv-btn-gold"><i class="bi bi-check2"></i> Approve</button></form>
        @endcanroute
    @endif
    @if($po->isReceivable())
        @if(!$po->sent_at)@canroute('admin.inventory.purchase-orders.send')
        <form method="POST" action="{{ route('admin.inventory.purchase-orders.send', $po) }}">@csrf<button class="iv-btn">Mark as sent</button></form>
        @endcanroute @endif
        @canroute('admin.inventory.purchase-orders.close')<button class="iv-btn" type="button" data-bs-toggle="modal" data-bs-target="#closeModal">Close short</button>@endcanroute
    @endif
    @endif
    @if($po->isReceivable())
        @canroute('admin.inventory.purchase-orders.receive')<a class="iv-btn iv-btn-gold" href="{{ route('admin.inventory.purchase-orders.receive', $po) }}"><i class="bi bi-box-arrow-in-down"></i> Receive goods</a>@endcanroute
    @endif
    @if($mayChange)
    @if(in_array($po->status, ['draft', 'pending_approval', 'ordered'], true) && $po->receivedPercent() === 0)
        @canroute('admin.inventory.purchase-orders.cancel')
        <form method="POST" action="{{ route('admin.inventory.purchase-orders.cancel', $po) }}" data-confirm="Cancel {{ $po->number }}?">@csrf<button class="iv-btn iv-btn-danger">Cancel order</button></form>
        @endcanroute
    @endif
    @endif
</div>
@endsection

    @unless($mayChange)
        <div class="iv-notice iv-notice-info">Other departments also have items on this order. You see only yours. Only someone who can see the whole order can change, approve or print it.</div>
    @endunless
    {{-- What actually happened, in order: no fixed list of steps (see InvPurchaseOrder::timeline()). --}}
    @if($mayChange)<ol class="iv-timeline" aria-label="Order history">
        @foreach($po->timeline() as $e)
            <li class="{{ $e['state'] }}" @if($e['state'] === 'now') aria-current="step" @endif>
                <i class="bi {{ $e['icon'] }}" aria-hidden="true"></i>
                <div><div class="t">{{ $e['label'] }}@if($e['state'] === 'next')<span class="visually-hidden"> (next)</span>@endif</div><small>{{ $e['sub'] }}</small></div>
            </li>
        @endforeach
    </ol>@endif
    @if($po->rejected_note && $po->status === 'draft')<div class="iv-notice iv-notice-red"><strong>Sent back:</strong> {{ $po->rejected_note }}</div>@endif
    @if($po->closed_note)<div class="iv-notice iv-notice-warn"><strong>Closed short:</strong> {{ $po->closed_note }}</div>@endif

    <div class="iv-main-side">
        <div class="iv-main">
            <div class="iv-card"><div class="iv-card-h">Items</div>
                <div class="iv-scroll"><table class="iv-t">
                    <thead><tr><th>Item</th><th class="n">Ordered</th><th class="n">Received</th><th class="n">Rejected</th><th class="n">Pending</th>@if($seeCosts)<th class="n">Price</th><th class="n">Disc.</th><th>Tax</th><th class="n">Line total</th>@endif<th></th></tr></thead>
                    <tbody>
                    @foreach($po->lines as $l)
                        @php $st = $l->lineStatus(); @endphp
                        <tr>
                            <td style="font-weight:600">{{ $l->item->name }}@if($l->department)<div class="muted"><i class="bi bi-arrow-return-right"></i> for {{ $l->department->name }}</div>@endif</td>
                            <td class="n">{{ App\Models\InvItem::num($l->qty_entered) }} {{ $l->unit_name }}@if($l->unit !== 'count')<div class="muted">{{ $l->item->formatQty($l->qty) }}</div>@endif</td>
                            <td class="n">{{ $l->received_qty ? $l->item->formatQty($l->received_qty) : '—' }}</td>
                            <td class="n {{ $l->rejected_qty ? 'iv-neg' : '' }}">{{ $l->rejected_qty ? $l->item->formatQty($l->rejected_qty) : '—' }}</td>
                            <td class="n">{{ $l->pendingQty() ? $l->item->formatQty($l->pendingQty()) : '—' }}</td>
                            @if($seeCosts)<td class="n">{{ number_format($l->unit_price, 2) }}</td><td class="n">{{ $l->discount_pct ? rtrim(rtrim(number_format($l->discount_pct, 2), '0'), '.') . '%' : '—' }}</td>
                                <td class="text-nowrap">{{ App\Models\InvPurchaseOrder::taxLabel($l->tax_rate) }}</td><td class="n">{{ number_format($l->lineTotal(), 2) }}</td>@endif
                            <td>@if($st === 'full')<span class="iv-pill iv-pill-ok">Complete</span>@elseif($st === 'part')<span class="iv-pill" style="background:#EFF6FF;color:#1D4ED8">Part</span>@endif</td>
                        </tr>
                        @if($l->item->keeps_record)
                            <tr>
                                <td colspan="{{ $seeCosts ? 10 : 6 }}" style="background:#FAFAFA">
                                    @if($canRecordDetails)
                                        <div class="muted mb-1">Machine details of {{ $l->item->name }}: optional here, also at approval or after delivery.</div>
                                        <div class="d-flex flex-wrap gap-2 align-items-center">
                                            <input class="form-control form-control-sm" style="width:160px" form="recordDetails" name="lines[{{ $l->id }}][eng_make]" value="{{ $l->eng_make }}" maxlength="120" placeholder="Make" aria-label="Make">
                                            <input class="form-control form-control-sm" style="width:160px" form="recordDetails" name="lines[{{ $l->id }}][eng_model]" value="{{ $l->eng_model }}" maxlength="120" placeholder="Model" aria-label="Model">
                                            <input class="form-control form-control-sm" style="width:160px" form="recordDetails" type="number" min="0" max="600" name="lines[{{ $l->id }}][eng_warranty_months]" value="{{ $l->eng_warranty_months }}" placeholder="Warranty (months)" aria-label="Warranty (months)">
                                            <button class="iv-btn iv-btn-sm" form="recordDetails" type="submit">Save details</button>
                                        </div>
                                    @else
                                        <span class="muted">Machine details: make {{ $l->eng_make ?: '—' }}, model {{ $l->eng_model ?: '—' }}, warranty {{ $l->eng_warranty_months === null ? '—' : $l->eng_warranty_months . ' months' }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endif
                    @endforeach
                    </tbody>
                    @if($seeCosts)<tfoot>
                        @if($po->prices_include_tax)<tr class="muted" style="font-weight:400"><td colspan="10">Prices include {{ $tax }}.</td></tr>@endif
                        @if($po->discount_total || $po->tax_total)
                            <tr class="muted" style="font-weight:400"><td colspan="8" class="n">Subtotal</td><td class="n">{{ number_format($po->subtotal, 2) }}</td><td></td></tr>
                            @if($po->discount_total)<tr class="muted" style="font-weight:400"><td colspan="8" class="n">Discount</td><td class="n">−{{ number_format($po->discount_total, 2) }}</td><td></td></tr>@endif
                            @if($po->tax_total)<tr class="muted" style="font-weight:400"><td colspan="8" class="n">{{ $po->prices_include_tax ? $tax . ' included' : 'Tax' }}</td><td class="n">{{ number_format($po->tax_total, 2) }}</td><td></td></tr>@endif
                        @endif
                        <tr><td colspan="8">Total ({{ $po->currency ?: trim($cur) }})</td><td class="n">{{ number_format($po->total, 2) }}</td><td></td></tr>
                        @if($po->isForeign())<tr><td colspan="8" class="muted" style="font-weight:400">@if($po->exchange_rate !== null)About {{ $cur }}{{ number_format($po->homeTotal(), 2) }} at the official rate on {{ $po->order_date->format('j M') }} (1 {{ $po->currency }} = {{ rtrim(rtrim(number_format($po->exchange_rate, 6), '0'), '.') }} {{ app(\App\Services\Inventory\ExchangeRates::class)->home() }}). Stock is valued at the rate on the day goods arrive.@else No official rate for {{ $po->currency }} yet: sync the rates in Inventory Setup → Currencies.@endif</td><td></td><td></td></tr>@endif
                        </tfoot>@endif
                </table></div>
                @if($canRecordDetails && $po->lines->contains(fn ($l) => $l->item->keeps_record))
                    <form id="recordDetails" method="POST" action="{{ route('admin.inventory.purchase-orders.record-details', $po) }}">@csrf</form>
                @endif
            </div>
            <div class="iv-card"><div class="iv-card-h">Goods received</div>
                @if($po->receipts->isEmpty())
                    <div class="iv-empty">Nothing received yet.</div>
                @else
                <table class="iv-t"><thead><tr><th>Entry</th><th>Date</th><th>Bill</th><th class="n">Lines</th>@if($seeCosts)<th class="n">Value</th>@endif<th>Status</th><th>By</th></tr></thead><tbody>
                @foreach($po->receipts as $r)
                    <tr><td>@if($u->canRoute('admin.inventory.entries.show'))<a href="{{ route('admin.inventory.entries.show', $r) }}">{{ $r->number }}</a>@else{{ $r->number }}@endif</td>
                        <td>{{ $r->doc_date->format('j M Y') }}</td><td class="muted">{{ $r->bill_number }}</td><td class="n">{{ $r->lines->count() }}</td>
                        @if($seeCosts)<td class="n">{{ number_format($r->total_value, 2) }}</td>@endif
                        <td>@include('admin.inventory._status', ['label' => $r->status_label, 'style' => $r->status_style])</td><td class="muted">{{ $r->creator?->name }}</td></tr>
                @endforeach
                </tbody></table>
                @endif
            </div>
        </div>
        <div class="iv-side">
            <div class="iv-card"><div class="iv-card-b"><dl class="iv-dl">
                <dt>Supplier</dt><dd>{{ $po->supplier?->name }}@if($po->supplier?->phone)<div class="muted">{{ $po->supplier->phone }}</div>@endif</dd>
                <dt>Deliver to</dt><dd>{{ $po->location?->name }}</dd>
                <dt>Created</dt><dd>{{ $po->created_at->format('j M, g:i A') }}@if($po->creator) by {{ $po->creator->name }}@endif</dd>
                @if($po->submitted_at)<dt>Submitted</dt><dd>{{ $po->submitted_at->format('j M, g:i A') }}</dd>@endif
                @if($po->approver)<dt>Approved</dt><dd>{{ $po->approved_at?->format('j M, g:i A') }} by {{ $po->approver->name }}</dd>@endif
                <dt>Received</dt><dd><div class="d-flex align-items-center gap-2"><div class="iv-progress flex-grow-1"><span style="width:{{ $po->receivedPercent() }}%"></span></div>{{ $po->receivedPercent() }}%</div></dd>
            </dl>
            @if($po->notes)<hr><div style="white-space:pre-line">{{ $po->notes }}</div>@endif
            </div></div>
            @if($po->status === 'draft' && $mayChange)
                @canroute('admin.inventory.purchase-orders.destroy')
                <form method="POST" action="{{ route('admin.inventory.purchase-orders.destroy', $po) }}" data-confirm="Delete draft {{ $po->number }}?">@csrf @method('DELETE')
                    <button class="iv-link-btn iv-neg"><i class="bi bi-trash"></i> Delete draft</button></form>
                @endcanroute
            @endif
        </div>
    </div>
</div>

@push('modals')
@if($mayChange)
@foreach(['reject' => ['Send back to draft', 'admin.inventory.purchase-orders.reject', 'What needs to change?', 'Send back'], 'close' => ['Close short', 'admin.inventory.purchase-orders.close', "Why won't the rest arrive?", 'Close order']] as $k => [$title, $route, $q, $btn])
<div class="modal fade" id="{{ $k }}Modal" tabindex="-1" aria-labelledby="{{ $k }}Title" aria-hidden="true">
    <div class="modal-dialog"><form class="modal-content" method="POST" action="{{ route($route, $po) }}">@csrf
        <div class="modal-header"><h5 class="modal-title" id="{{ $k }}Title">{{ $title }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body"><label class="form-label" for="{{ $k }}Note">{{ $q }}</label><textarea class="form-control" id="{{ $k }}Note" name="note" rows="3" required></textarea>
            @if($k === 'close')<p class="small text-muted mt-2 mb-0">Pending quantities are dropped. What was received stays in stock.</p>@endif</div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn text-white" style="background:#0D1B2A">{{ $btn }}</button></div>
    </form></div>
</div>
@endforeach
@endif
@endpush
@endsection
