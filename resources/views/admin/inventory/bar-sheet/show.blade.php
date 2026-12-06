@extends('layouts.admin')
@section('page-title', 'Bar Sheet · ' . $location->name)
@section('content')
@include('admin.inventory._assets')
@php
    $posted = $doc && !$doc->isEditable();
    $editable = !$posted && auth()->user()->canRoute('admin.inventory.bar-sheet.update');
    $soldTotal = $rows->sum(fn ($r) => $r['calc']['sold']);
@endphp
<div class="iv">
    <div class="iv-head has-ic">
        <div>@include('admin.inventory._head-icon')<div class="iv-crumb"><a href="{{ route('admin.inventory.bar-sheet.index') }}">Bar closing sheets</a></div>
            <h1 class="iv-title">{{ $location->name }} · {{ $day->format('D j M Y') }}
                @if($doc)@include('admin.inventory._status', ['label' => $doc->status_label, 'style' => $doc->status_style])@endif</h1>
            <div class="iv-sub">Sold = pegs × peg size. Expected = balance − sold − complimentary. Variance = counted − expected. Red rows are short by more than twice the spillage allowance and need a note.</div></div>
        <div class="iv-actions">
            <a class="iv-btn" href="{{ route('admin.inventory.bar-sheet.show', [$location->id, $prev]) }}" aria-label="Previous day"><i class="bi bi-chevron-left"></i></a>
            @if($next <= now()->toDateString())<a class="iv-btn" href="{{ route('admin.inventory.bar-sheet.show', [$location->id, $next]) }}" aria-label="Next day"><i class="bi bi-chevron-right"></i></a>@endif
            @if($bars->count() > 1)
                <select class="iv-in" aria-label="Bar" onchange="location.href=this.value">
                    @foreach($bars as $b)<option value="{{ route('admin.inventory.bar-sheet.show', [$b->id, $day->toDateString()]) }}" @selected($b->id === $location->id)>{{ $b->name }}</option>@endforeach</select>
            @endif
            @if($posted)<a class="iv-btn" href="{{ route('admin.inventory.entries.show', $doc) }}">View entry</a>@endif
        </div>
    </div>

    @if($rows->isEmpty())
        <div class="iv-card"><div class="iv-empty">No liquor or beverage items at {{ $location->name }} yet. Issue stock to the bar first.</div></div>
    @else
    <form method="POST" action="{{ route('admin.inventory.bar-sheet.update', [$location->id, $day->toDateString()]) }}">@csrf @method('PUT')
        <div class="iv-card iv-scroll">
            <table class="iv-t" data-bar-sheet>
                <thead><tr>
                    <th>Item</th>@if($seeExpected)<th class="n">Opening</th>@endif
                    <th>Small pegs</th><th>Large pegs / units</th><th class="n">Sold</th><th>Comp (base)</th>
                    @if($seeExpected)<th class="n">Expected</th>@endif
                    <th>Full</th><th>Open ml</th><th>or weight g</th>@if($seeExpected)<th class="n">Variance</th>@endif<th>Note</th>
                </tr></thead>
                <tbody>
                @foreach($rows as $r)
                    @php $item = $r['item']; $l = $r['line']; $c = $r['calc']; $n = "lines[{$item->id}]"; $peg = $item->soldByPeg(); $hasWeight = $item->bottle_empty_g && $item->bottle_full_g; @endphp
                    <tr data-bar data-balance="{{ $r['balance'] }}" data-peg="{{ $peg ? 1 : 0 }}" data-peg-small="{{ (float) $item->peg_small_ml }}" data-peg-large="{{ (float) $item->peg_large_ml }}"
                        data-bottle="{{ $item->is_liquor ? (float) $item->bottle_ml : 0 }}" data-factor="{{ (float) ($item->count_unit_factor ?: 1) }}" data-spill="{{ (float) $item->spillage_pct }}"
                        data-empty="{{ (float) $item->bottle_empty_g }}" data-full="{{ (float) $item->bottle_full_g }}" class="{{ $c['red'] ? 'red' : '' }}">
                        <td style="font-weight:600">{{ $item->name }}<div class="muted">{{ $item->category?->name }}@if($peg) · {{ (float) $item->peg_small_ml }}/{{ (float) $item->peg_large_ml }} ml @endif</div></td>
                        @if($seeExpected)<td class="n">{{ $item->formatQty($r['balance']) }}</td>@endif
                        <td>@if($peg)<input class="form-control form-control-sm q" type="number" step="1" min="0" name="{{ $n }}[sold_small]" value="{{ $l->sold_small !== null ? (float) $l->sold_small : '' }}" @disabled(!$editable) aria-label="Small pegs sold of {{ $item->name }}">@else<span class="muted">—</span>@endif</td>
                        <td><input class="form-control form-control-sm q" type="number" step="1" min="0" name="{{ $n }}[sold_large]" value="{{ $l->sold_large !== null ? (float) $l->sold_large : '' }}" @disabled(!$editable) aria-label="{{ $peg ? 'Large pegs' : 'Units' }} sold of {{ $item->name }}"></td>
                        <td class="n" data-out="sold">{{ $c['sold'] ? App\Models\InvItem::num($c['sold']) : '' }}</td>
                        <td><input class="form-control form-control-sm q" type="number" step="1" min="0" name="{{ $n }}[comp_qty]" value="{{ $l->comp_qty !== null ? (float) $l->comp_qty : '' }}" @disabled(!$editable) aria-label="Complimentary {{ $item->base_unit }} of {{ $item->name }}"></td>
                        @if($seeExpected)<td class="n" data-out="expected">{{ App\Models\InvItem::num($c['expected']) }}</td>@endif
                        <td><input class="form-control form-control-sm" style="width:64px;text-align:right" type="number" step="1" min="0" name="{{ $n }}[full_bottles]" value="{{ $l->full_bottles !== null ? (float) $l->full_bottles : '' }}" @disabled(!$editable) aria-label="Full {{ $item->is_liquor ? 'bottles' : 'units' }} of {{ $item->name }}"></td>
                        <td>@if($item->is_liquor)<input class="form-control form-control-sm" style="width:76px;text-align:right" type="number" step="1" min="0" max="{{ (float) $item->bottle_ml }}" name="{{ $n }}[open_ml]" value="{{ $l->open_ml !== null ? (float) $l->open_ml : '' }}" @disabled(!$editable) aria-label="Open bottle ml of {{ $item->name }}">@else<span class="muted">—</span>@endif</td>
                        <td>@if($hasWeight)<input class="form-control form-control-sm" style="width:76px;text-align:right" type="number" step="1" min="0" name="{{ $n }}[open_weight_g]" value="{{ $l->open_weight_g !== null ? (float) $l->open_weight_g : '' }}" @disabled(!$editable) aria-label="Open bottle weight of {{ $item->name }}">@else<span class="muted">—</span>@endif</td>
                        @if($seeExpected)<td class="n" data-out="variance">{{ $c['variance'] === null ? '' : ($c['variance'] > 0 ? '+' : '') . App\Models\InvItem::num($c['variance']) }}</td>@endif
                        <td><input class="form-control form-control-sm" style="min-width:140px" name="{{ $n }}[note]" value="{{ $l->note }}" @disabled(!$editable) @required($c['red']) placeholder="{{ $c['red'] ? 'Required: explain the shortage' : 'Note' }}" aria-label="Note for {{ $item->name }}"></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if($editable)
        <div class="iv-sticky">
            <span class="muted me-auto align-self-center">Quantities in the item's base unit (ml for liquor). Items with nothing typed are skipped.</span>
            <button class="iv-btn" type="submit" name="action" value="save">Save</button>
            @canroute('admin.inventory.bar-sheet.post')
            <button class="iv-btn iv-btn-gold" type="submit" name="action" value="post" data-confirm="Post tonight's sheet? Sold, complimentary and variance are written to stock.">Save &amp; post</button>
            @endcanroute
        </div>
        @endif
    </form>
    @endif
</div>
@endsection
