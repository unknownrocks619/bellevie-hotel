{{-- Base unit, "bought in" and "counted in" of one item as inputs. Needs $item (with movements_exists) and $canEdit. --}}
@php
    $n = "items[{$item->id}]";
    $choices = $item->baseUnitChoices((bool) $item->movements_exists);
    // Stocked items may also be converted to the bigger or smaller unit (super admin only).
    $scales = $item->movements_exists && !$item->is_liquor && auth()->user()->isSuperAdmin() ? (App\Services\Inventory\UnitConverter::SCALES[$item->base_unit] ?? []) : [];
@endphp
<td><select class="iv-in" style="width:128px" name="{{ $n }}[base_unit]" data-base @disabled(!$canEdit || $item->is_liquor) aria-label="Base unit of {{ $item->name }}"
        @if($item->is_liquor) title="Liquor is kept in ml" @elseif($item->movements_exists) title="Stock has moved: converting changes every recorded quantity and cost" @endif>
    @foreach($choices as $k => $l)<option value="{{ $k }}" @selected(old("items.{$item->id}.base_unit", $item->base_unit) === $k)>{{ $l }}</option>@endforeach
    @foreach($scales as $k => $f)<option value="{{ $k }}" data-scale="{{ $f }}">{{ App\Models\InvItem::BASE_UNITS[$k] }}: convert</option>@endforeach
</select></td>
@foreach(['purchase' => 'Bought in', 'count' => 'Counted in'] as $u => $label)
    @php $name = old("items.{$item->id}.{$u}_unit_name", $item->{"{$u}_unit_name"}); @endphp
    <td class="text-nowrap">
        <input class="iv-in" style="width:105px;{{ $name ? '' : 'border-color:#F59E0B;background:#FFFBEB' }}" name="{{ $n }}[{{ $u }}_unit_name]" value="{{ $name }}" list="unitNames" maxlength="60" data-name @disabled(!$canEdit) aria-label="{{ $label }} for {{ $item->name }}" placeholder="Missing">
        <input class="iv-in" style="width:76px" type="number" step="0.001" min="0.001" name="{{ $n }}[{{ $u }}_unit_factor]" value="{{ (float) old("items.{$item->id}.{$u}_unit_factor", $item->{"{$u}_unit_factor"} ?: 1) }}" data-size @disabled(!$canEdit) @readonly($u === 'count' && $item->is_liquor) aria-label="{{ $label }} size for {{ $item->name }}" title="How many base units are in one">
    </td>
@endforeach
