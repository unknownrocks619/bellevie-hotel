{{-- One editable line in the lead page's "Requirements and rates" card. $i = row index (or "__I__" in the template), $item = LeadItem|null --}}
@php
    $cat = $item->category ?? 'room';
    $num = fn ($x) => $x === null ? '' : rtrim(rtrim(number_format((float) $x, 2, '.', ''), '0'), '.');
@endphp
<tr data-item-row>
    <td>
        <select name="items[{{ $i }}][category]" class="form-select" data-item-cat aria-label="Type">
            @foreach(\App\Models\LeadItem::CATEGORIES as $k => $c)<option value="{{ $k }}" @selected($cat === $k)>{{ $c['label'] }}</option>@endforeach
        </select>
    </td>
    <td>
        <div class="d-flex gap-1">
            <select class="form-select" data-item-room aria-label="Room" style="max-width:170px;{{ $cat === 'room' ? '' : 'display:none;' }}">
                <option value="">Pick a room…</option>
                @foreach($rooms as $r)
                    <option value="{{ $r->id }}" data-type="{{ $r->room_type_id }}" data-rate="{{ (float) $r->price_per_night }}" data-name="{{ $r->name }}" @selected($item && $item->room_id === $r->id)>{{ $r->name }}{{ $r->room_number ? ' #' . $r->room_number : '' }}{{ $r->is_active ? '' : ' (inactive)' }}</option>
                @endforeach
            </select>
            <input name="items[{{ $i }}][description]" class="form-control" value="{{ $item->description ?? '' }}" placeholder="Description" aria-label="Description">
        </div>
        <input type="hidden" name="items[{{ $i }}][room_id]" value="{{ $item->room_id ?? '' }}" data-item-room-id>
        <input type="hidden" name="items[{{ $i }}][room_type_id]" value="{{ $item->room_type_id ?? '' }}" data-item-type-id>
    </td>
    <td><input type="number" step="any" min="0" name="items[{{ $i }}][quantity]" class="form-control" value="{{ $item ? $num($item->quantity) : 1 }}" data-item-calc aria-label="Quantity"></td>
    <td><input type="number" step="any" min="0" name="items[{{ $i }}][duration]" class="form-control" value="{{ $item ? $num($item->duration) : 1 }}" data-item-calc aria-label="Nights or days"></td>
    <td><input type="number" step="0.01" min="0" name="items[{{ $i }}][unit_price]" class="form-control" value="{{ $item ? $num($item->unit_price) : '' }}" data-item-calc aria-label="Rate"></td>
    <td class="amt" data-item-amount></td>
    <td><button type="button" class="lx-btn ghost icon sm" data-item-remove aria-label="Remove line" style="color:#DC2626;"><i class="bi bi-x-lg"></i></button></td>
</tr>
@php $own = (bool) $item?->hasOwnStay(); @endphp
<tr class="ov-stay-row" data-line-stay @if($cat !== 'room') hidden @endif>
    <td></td>
    <td colspan="6">
        <div class="ov-stay">
            <button type="button" class="ov-stay-btn" data-stay-open @if($own) hidden @endif><i class="bi bi-calendar-plus"></i> Different dates for this room</button>
            <div class="ov-stay-fields" data-stay-fields @if(!$own) hidden @endif>
                <i class="bi bi-calendar3 lx-muted"></i>
                <input type="date" name="items[{{ $i }}][check_in]" class="form-control" value="{{ $own ? $item->check_in->format('Y-m-d') : '' }}" data-line-in aria-label="Check-in for this room">
                <span class="lx-muted">to</span>
                <input type="date" name="items[{{ $i }}][check_out]" class="form-control" value="{{ $own ? $item->check_out->format('Y-m-d') : '' }}" data-line-out aria-label="Check-out for this room">
                <span class="lx-muted lx-small" data-line-note></span>
                <button type="button" class="ov-stay-btn" data-stay-clear title="Use the lead's dates"><i class="bi bi-arrow-counterclockwise"></i> Same as lead</button>
            </div>
        </div>
    </td>
</tr>
