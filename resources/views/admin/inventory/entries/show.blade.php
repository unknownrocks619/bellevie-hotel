@extends('layouts.admin')
@section('page-title', $doc->number)
@section('content')
@include('admin.inventory._assets')
@php
    use App\Models\InvDocument;
    $u = auth()->user();
    $group = $doc->routeGroup();
    $isDoc = in_array($group, ['purchases', 'issues', 'wastage', 'opening'], true) && !($doc->type === 'purchase' && $doc->purchase_order_id);
    $isBar = $doc->type === 'bar_sheet';
    $isCount = $doc->type === 'count';
    $mayChange = $mayChange ?? true;   // false: other departments have a part in this entry
@endphp
<div class="iv">
@section('page-badges')
<div class="ph-scope iv">
    @include('admin.inventory._status', ['label' => $doc->type_label, 'style' => $doc->type_style])
    @include('admin.inventory._status', ['label' => $doc->status_label, 'style' => $doc->status_style])
</div>
@endsection
@section('page-sub')
    {{ $doc->doc_date->format('l j M Y') }} · {{ $doc->route_text }}@if($doc->supplier) · {{ $doc->supplier->name }}@endif
@endsection
@section('page-actions')
<div class="ph-scope iv">
    @if($mayChange)
    @if($doc->isEditable() && $doc->editUrl())
        <a class="iv-btn" href="{{ $doc->editUrl() }}"><i class="bi bi-pencil"></i> {{ $isBar || $isCount ? 'Open sheet' : 'Edit' }}</a>
    @endif
    @if($doc->status === 'pending_approval' && $group === 'wastage')
        @canroute('admin.inventory.wastage.approve')
        <form method="POST" action="{{ route('admin.inventory.wastage.approve', $doc) }}" data-confirm="Approve and post {{ $doc->number }}?">@csrf
            <button class="iv-btn iv-btn-gold"><i class="bi bi-check2"></i> Approve &amp; post</button></form>
        @endcanroute
    @endif
    @if($doc->status === 'draft' && $isDoc)
        @canroute("admin.inventory.{$group}.post")
        <form method="POST" action="{{ route("admin.inventory.{$group}.post", $doc) }}" data-confirm="Post {{ $doc->number }}? Posted entries can't be edited.">@csrf
            <button class="iv-btn iv-btn-gold"><i class="bi bi-check2-circle"></i> Post</button></form>
        @endcanroute
    @endif
    @if($doc->status === 'posted' && !in_array($doc->type, ['reversal', 'fitted'], true) && $u->canRoute('admin.inventory.entries.reverse'))
        <button class="iv-btn iv-btn-danger" type="button" data-bs-toggle="modal" data-bs-target="#reverseModal"><i class="bi bi-arrow-counterclockwise"></i> Reverse</button>
    @endif
    @endif
</div>
@endsection

    @unless($mayChange)
        <div class="iv-notice iv-notice-info">Other departments also have a part in this entry. You see only yours.</div>
    @endunless
    @if($doc->reverses)
        <div class="iv-notice iv-notice-info">This entry reverses <a href="{{ route('admin.inventory.entries.show', $doc->reverses) }}">{{ $doc->reverses->number }}</a>@if($doc->notes): “{{ $doc->notes }}”@endif</div>
    @endif
    @if($doc->parent)
        <div class="iv-notice iv-notice-info">Made automatically when <a href="{{ route('admin.inventory.entries.show', $doc->parent) }}">{{ $doc->parent->number }}</a> was received: these goods were bought for {{ $doc->toLocation?->name }}. To undo it, reverse {{ $doc->parent->number }}.</div>
    @endif
    @if($doc->handovers->isNotEmpty())
        <div class="iv-notice iv-notice-info">Handed over to departments on receipt:
            @foreach($doc->handovers as $h)
                <a href="{{ route('admin.inventory.entries.show', $h) }}">{{ $h->number }}</a> ({{ $h->toLocation?->name }}{{ $h->status === 'reversed' ? ', reversed' : '' }}){{ $loop->last ? '' : ',' }}
            @endforeach
        </div>
    @endif
    @if($doc->reversedBy)
        <div class="iv-notice iv-notice-warn">Reversed by <a href="{{ route('admin.inventory.entries.show', $doc->reversedBy) }}">{{ $doc->reversedBy->number }}</a> — its stock movements were undone.</div>
    @endif
    @if($doc->status === 'pending_approval')
        <div class="iv-notice iv-notice-red">Waiting for approval: its value is above the wastage approval limit. Nothing has moved yet.</div>
    @endif

    <div class="iv-main-side">
        <div class="iv-main">
            <div class="iv-card">
                <div class="iv-card-h">Items</div>
                <div class="iv-scroll">
                <table class="iv-t">
                    <thead><tr><th>Item</th>
                        @if($isCount || $isBar)<th class="n">System</th><th class="n">Counted</th>@endif
                        @if($isBar)<th class="n">Sold</th><th class="n">Comp</th>@endif
                        <th class="n">{{ $isCount || $isBar ? 'Variance' : 'Quantity' }}</th>
                        @if($doc->type === 'purchase')<th class="n">Rejected</th>@endif
                        @if($seeCosts)<th class="n">Unit cost</th><th class="n">Amount</th>@endif
                        <th>Reason / note</th></tr></thead>
                    <tbody>
                    @foreach($doc->lines as $l)
                        <tr>
                            <td style="font-weight:600">{{ $l->item->name }}@if($l->department)<div class="muted"><i class="bi bi-arrow-return-right"></i> for {{ $l->department->name }}</div>@endif @if($l->expiry_date)<div class="muted">Expires {{ $l->expiry_date->format('j M Y') }}</div>@endif</td>
                            @if($isCount || $isBar)
                                <td class="n">{{ $l->item->formatQty($l->system_qty) }}</td>
                                <td class="n">{{ $l->item->formatQty($l->counted_qty) }}</td>
                            @endif
                            @if($isBar)
                                <td class="n">{{ $l->item->formatQty($l->qty) }}<div class="muted">{{ (float) $l->sold_small }} S · {{ (float) $l->sold_large }} L</div></td>
                                <td class="n">{{ $l->comp_qty ? $l->item->formatQty($l->comp_qty) : '—' }}</td>
                            @endif
                            @if($isCount || $isBar)
                                <td class="n {{ $l->variance_qty < 0 ? 'iv-neg' : ($l->variance_qty > 0 ? 'iv-pos' : '') }}">{{ $l->variance_qty === null ? '—' : ($l->variance_qty > 0 ? '+' : '') . $l->item->formatQty($l->variance_qty) }}</td>
                            @else
                                <td class="n">{{ App\Models\InvItem::num($l->qty_entered) }} {{ $l->unit_name }}@if($l->unit !== 'base')<div class="muted">{{ $l->item->formatQty($l->qty) }}</div>@endif</td>
                            @endif
                            @if($doc->type === 'purchase')<td class="n">{{ $l->rejected_qty ? $l->item->formatQty($l->rejected_qty) : '—' }}</td>@endif
                            @if($seeCosts)
                                <td class="n">{{ $l->unit_cost ? number_format($l->unit_cost * ($l->unit_factor ?: 1), 2) : ($l->unit_price ? number_format($l->unit_price, 2) : '—') }}</td>
                                <td class="n">{{ $l->amount ? number_format($l->amount, 2) : '—' }}</td>
                            @endif
                            <td class="muted">{{ $l->reason ? (InvDocument::REASONS[$l->reason] ?? $l->reason) : '' }}{{ $l->reason && $l->note ? ' · ' : '' }}{{ $l->note }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    @if($seeCosts && in_array($doc->status, ['posted', 'reversed'], true))
                    <tfoot><tr><td colspan="{{ 2 + ($isCount || $isBar ? 2 : 0) + ($isBar ? 2 : 0) + ($doc->type === 'purchase' ? 1 : 0) }}">Entry value</td><td class="n">{{ number_format($doc->total_value, 2) }}</td><td></td></tr></tfoot>
                    @endif
                </table>
                </div>
            </div>

            @if($doc->movements->isNotEmpty())
            <div class="iv-card">
                <div class="iv-card-h">Stock movements <span class="muted">written when it was posted</span></div>
                <div class="iv-scroll">
                <table class="iv-t">
                    <thead><tr><th>Item</th><th>Location</th><th>Kind</th><th class="n">Qty</th>@if($seeCosts)<th class="n">Value</th>@endif<th class="n">Balance after</th></tr></thead>
                    <tbody>
                    @foreach($doc->movements as $m)
                        @php $it = $doc->lines->firstWhere('item_id', $m->item_id)?->item ?? $m->item; @endphp
                        <tr><td>{{ $it->name }}</td><td>{{ $m->location->name }}</td><td class="muted">{{ str_replace('_', ' ', $m->kind) }}</td>
                            <td class="n {{ $m->qty < 0 ? 'iv-neg' : 'iv-pos' }}">{{ $m->qty > 0 ? '+' : '' }}{{ $it->formatQty($m->qty) }}</td>
                            @if($seeCosts)<td class="n">{{ number_format($m->value, 2) }}</td>@endif
                            <td class="n">{{ $it->formatQty($m->balance_after) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            </div>
            @endif
        </div>
        <div class="iv-side">
            <div class="iv-card"><div class="iv-card-b">
                <dl class="iv-dl">
                    <dt>Type</dt><dd>{{ $doc->type_label }}</dd>
                    <dt>Date</dt><dd>{{ $doc->doc_date->format('j M Y') }}</dd>
                    @if($doc->fromLocation)<dt>From</dt><dd>{{ $doc->fromLocation->name }}</dd>@endif
                    @if($doc->toLocation)<dt>To</dt><dd>{{ $doc->toLocation->name }}</dd>@endif
                    @if($doc->supplier)<dt>Supplier</dt><dd>{{ $doc->supplier->name }}</dd>@endif
                    @if($doc->purchaseOrder)<dt>Purchase order</dt><dd><a href="{{ route('admin.inventory.purchase-orders.show', $doc->purchaseOrder) }}">{{ $doc->purchaseOrder->number }}</a></dd>@endif
                    @if($doc->bill_number)<dt>Bill</dt><dd>{{ $doc->bill_number }}@if($seeCosts && $doc->bill_amount) · {{ $cur }}{{ number_format($doc->bill_amount, 2) }}@endif</dd>@endif
                    @if($doc->reason)<dt>Reason</dt><dd>{{ InvDocument::REASONS[$doc->reason] ?? $doc->reason }}</dd>@endif
                    <dt>Created</dt><dd>{{ $doc->created_at->format('j M, g:i A') }}@if($doc->creator) by {{ $doc->creator->name }}@endif</dd>
                    @if($doc->approver)<dt>Approved</dt><dd>{{ $doc->approved_at?->format('j M, g:i A') }} by {{ $doc->approver->name }}</dd>@endif
                    @if($doc->poster)<dt>Posted</dt><dd>{{ $doc->posted_at?->format('j M, g:i A') }} by {{ $doc->poster->name }}</dd>@endif
                </dl>
                @if($doc->notes && !$doc->reverses)<hr><div style="white-space:pre-line">{{ $doc->notes }}</div>@endif
            </div></div>
            @if($mayChange && in_array($doc->type, App\Http\Controllers\Admin\Inventory\AttachmentController::TYPES, true) && $u->canRoute('admin.inventory.purchases.attachments.show'))
                @include('admin.inventory.entries._receipts')
            @endif
        </div>
    </div>
</div>

@if($mayChange && $doc->status === 'posted' && $doc->type !== 'fitted' && $u->canRoute('admin.inventory.entries.reverse'))
@push('modals')
<div class="modal fade" id="reverseModal" tabindex="-1" aria-labelledby="reverseTitle" aria-hidden="true">
    <div class="modal-dialog"><form class="modal-content" method="POST" action="{{ route('admin.inventory.entries.reverse', $doc) }}">@csrf
        <div class="modal-header"><h5 class="modal-title" id="reverseTitle">Reverse {{ $doc->number }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <p class="small text-muted">A reversal entry undoes every stock movement of this entry at its original cost. The entry itself stays on record, marked Reversed.@if($doc->purchase_order_id) The purchase order goes back to waiting for these goods.@endif</p>
            <label class="form-label" for="revNote">Why?</label>
            <textarea class="form-control" id="revNote" name="note" rows="3" required></textarea>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger">Reverse entry</button></div>
    </form></div>
</div>
@endpush
@endif
@endsection
