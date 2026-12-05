{{-- One added line in the "Generate invoice" form. $i = row index, $x = values to prefill. --}}
<tr>
    <td><select name="items[{{ $i }}][category]" data-f="category" class="form-select form-select-sm" aria-label="Item type">
        @foreach(\App\Models\LeadItem::CATEGORIES as $key => $c)<option value="{{ $key }}" data-qty="{{ $c['qty'] }}" data-dur="{{ $c['dur'] }}" @selected(($x['category'] ?? '') === $key)>{{ $c['label'] }}</option>@endforeach
    </select></td>
    <td><input type="text" name="items[{{ $i }}][description]" data-f="description" class="form-control form-control-sm" maxlength="255" required value="{{ $x['description'] ?? '' }}" placeholder="What was provided" aria-label="Description"></td>
    <td><input type="number" name="items[{{ $i }}][quantity]" data-f="quantity" class="form-control form-control-sm" step="0.01" min="0.01" required value="{{ $x['quantity'] ?? 1 }}" aria-label="Quantity"><div class="q-unit text-muted" style="font-size:.68rem;"></div></td>
    <td><input type="number" name="items[{{ $i }}][duration]" data-f="duration" class="form-control form-control-sm" step="0.01" min="0.01" required value="{{ $x['duration'] ?? 1 }}" aria-label="Days or times"><div class="d-unit text-muted" style="font-size:.68rem;"></div></td>
    <td><input type="number" name="items[{{ $i }}][unit_price]" data-f="unit_price" class="form-control form-control-sm" step="0.01" min="0" required value="{{ $x['unit_price'] ?? '' }}" placeholder="0.00" aria-label="Rate"></td>
    <td class="amt"></td>
    <td><button type="button" class="btn btn-sm btn-link text-danger p-0" data-remove title="Remove item" aria-label="Remove item"><i class="bi bi-x-lg"></i></button></td>
</tr>
