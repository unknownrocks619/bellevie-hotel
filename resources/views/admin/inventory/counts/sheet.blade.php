@extends('layouts.admin')
@section('page-title', 'Count ' . $doc->number)
@section('content')
@include('admin.inventory._assets')
@php $editable = $doc->isEditable(); $counted = $doc->lines->whereNotNull('counted_qty')->count(); @endphp
<div class="iv">
    <div class="iv-head has-ic">
        <div>@include('admin.inventory._head-icon')<div class="iv-crumb"><a href="{{ route('admin.inventory.counts.index') }}">Stock counts</a></div>
            <h1 class="iv-title">{{ $doc->number }} @include('admin.inventory._status', ['label' => $editable ? 'In progress' : $doc->status_label, 'style' => $doc->status_style])</h1>
            <div class="iv-sub">{{ $doc->fromLocation?->name }} · {{ $doc->doc_date->format('l j M Y') }} · {{ $counted }} of {{ $doc->lines->count() }} counted
                @unless($seeExpected) · blind count: system quantities are hidden @endunless</div></div>
        <div class="iv-actions">
            <button class="iv-btn" type="button" onclick="window.print()"><i class="bi bi-printer"></i> Print sheet</button>
            @if($editable && $doc->status === 'draft')
                @canroute('admin.inventory.counts.destroy')<form method="POST" action="{{ route('admin.inventory.counts.destroy', $doc) }}" data-confirm="Delete this count sheet?">@csrf @method('DELETE')<button class="iv-btn iv-btn-danger">Delete</button></form>@endcanroute
            @endif
            @if(!$editable)<a class="iv-btn" href="{{ route('admin.inventory.entries.show', $doc) }}">View entry</a>@endif
        </div>
    </div>
    <form method="POST" action="{{ route('admin.inventory.counts.update', $doc) }}" id="countForm">@csrf @method('PUT')
        <div class="iv-card iv-scroll">
            <table class="iv-t">
                <thead><tr><th>Item</th><th>Category</th>@if($seeExpected)<th class="n">System</th>@endif<th>Counted</th>@if($seeExpected)<th class="n">Variance</th>@endif @if($seeCosts && $seeExpected)<th class="n">Value</th>@endif<th>Note</th></tr></thead>
                <tbody>
                @foreach($doc->lines as $l)
                    @php
                        $item = $l->item;
                        $system = $editable ? (float) ($balances[$item->id] ?? 0) : (float) $l->system_qty;
                        $variance = $l->counted_qty === null ? null : ($editable ? $l->counted_qty - $system : (float) $l->variance_qty);
                    @endphp
                    <tr class="{{ $variance !== null && $variance < 0 ? 'amber' : '' }}">
                        <td style="font-weight:600">{{ $item->name }}</td>
                        <td class="muted">{{ $item->category?->name }}</td>
                        @if($seeExpected)<td class="n">{{ $item->formatQty($system) }}</td>@endif
                        <td class="text-nowrap">@if($editable)
                            <input class="form-control form-control-sm d-inline-block" style="width:100px;text-align:right" type="number" step="0.001" min="0" name="lines[{{ $l->id }}][counted]" value="{{ $l->counted_qty === null ? '' : $item->inCountUnits($l->counted_qty) }}" aria-label="Counted {{ $item->name }}"> {{ $item->count_unit_name ?: $item->base_unit }}
                            @else {{ $item->formatQty($l->counted_qty) }} @endif</td>
                        @if($seeExpected)<td class="n {{ $variance < 0 ? 'iv-neg' : ($variance > 0 ? 'iv-pos' : '') }}">{{ $variance === null ? '—' : ($variance > 0 ? '+' : '') . $item->formatQty($variance) }}</td>@endif
                        @if($seeCosts && $seeExpected)<td class="n">{{ $variance === null ? '—' : number_format($variance * ($editable ? $item->avg_cost : $l->unit_cost), 2) }}</td>@endif
                        <td>@if($editable)<input class="form-control form-control-sm" name="lines[{{ $l->id }}][note]" value="{{ $l->note }}" aria-label="Note for {{ $item->name }}">@else<span class="muted">{{ $l->note }}</span>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if($editable)
        <div class="iv-sticky">
            <span class="muted me-auto align-self-center">Blank lines are not adjusted when you post.</span>
            <button class="iv-btn" type="submit">Save counts</button>
            @canroute('admin.inventory.counts.post')
            <button class="iv-btn iv-btn-gold" type="submit" formaction="{{ route('admin.inventory.counts.post', $doc) }}" name="_method" value="POST" data-confirm="Post the count? Balances will be set to what you counted.">Post count</button>
            @endcanroute
        </div>
        @endif
    </form>
</div>
@endsection
