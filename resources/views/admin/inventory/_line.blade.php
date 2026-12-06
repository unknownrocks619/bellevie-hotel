{{--
    One row of the line editor (public/js/inventory.js). $n = row key (or __N__ in the template),
    $line = ['item_id','qty_entered','unit','unit_price','reason','note','expiry_date'], $items = itemOptions() (only the
    items already on the form's lines: other items are found by typing in the item box, a Select2 search),
    flags: $priced, $reasons (list of reason keys or null), $expiry; $departments (locations) adds a "For" column;
    $taxRates (list of %) adds Discount % and Tax columns after the price (the amount is then the line total with tax).
--}}
@php $line = (array) $line; @endphp
<tr data-line>
    <td style="min-width:220px">
        <select class="form-select form-select-sm" name="lines[{{ $n }}][item_id]" data-item data-placeholder="Search item or SKU…" required aria-label="Item">
            <option value="">Choose item…</option>
            @foreach($items as $it)<option value="{{ $it['id'] }}" @selected(($line['item_id'] ?? null) == $it['id'])>{{ $it['name'] }}</option>@endforeach
        </select>
        <div class="warn" data-warn></div>
    </td>
    @if(!empty($departments))
    <td><select class="form-select form-select-sm" name="lines[{{ $n }}][department_id]" aria-label="For department" style="min-width:130px">
        <option value="">Store</option>
        @foreach($departments as $d)<option value="{{ $d->id }}" @selected(($line['department_id'] ?? null) == $d->id)>{{ $d->name }}</option>@endforeach
    </select></td>
    @endif
    <td class="text-nowrap">
        <input class="form-control form-control-sm d-inline-block q" type="number" step="0.001" min="0.001" name="lines[{{ $n }}][qty_entered]" value="{{ $line['qty_entered'] ?? '' }}" data-qty required aria-label="Quantity">
        <div class="muted" data-base></div>
    </td>
    <td><select class="form-select form-select-sm" name="lines[{{ $n }}][unit]" data-unit data-value="{{ $line['unit'] ?? '' }}" aria-label="Unit">
        @if(!empty($line['unit']))<option value="{{ $line['unit'] }}" selected>{{ $line['unit_name'] ?? $line['unit'] }}</option>@endif
    </select></td>
    @if($priced)
        <td><input class="form-control form-control-sm p" type="number" step="0.01" min="0" name="lines[{{ $n }}][unit_price]" value="{{ $line['unit_price'] ?? '' }}" data-price aria-label="Price per unit"></td>
        @if(!empty($taxRates))
            <td><input class="form-control form-control-sm" style="width:80px;text-align:right" type="number" step="0.01" min="0" max="100" name="lines[{{ $n }}][discount_pct]" value="{{ (float) ($line['discount_pct'] ?? 0) ?: '' }}" placeholder="0" data-disc aria-label="Discount %"></td>
            <td><select class="form-select form-select-sm" style="min-width:120px" name="lines[{{ $n }}][tax_rate]" data-tax aria-label="Tax">
                @foreach($taxRates as $r)<option value="{{ $r }}" @selected((float) ($line['tax_rate'] ?? 0) === (float) $r)>{{ App\Models\InvPurchaseOrder::taxLabel($r) }}</option>@endforeach
            </select></td>
        @endif
        <td class="n text-nowrap" data-amount></td>
    @endif
    @if($reasons)
        <td><select class="form-select form-select-sm" name="lines[{{ $n }}][reason]" aria-label="Reason">
            <option value="">Reason…</option>
            @foreach($reasons as $r)<option value="{{ $r }}" @selected(($line['reason'] ?? null) === $r)>{{ App\Models\InvDocument::REASONS[$r] }}</option>@endforeach
        </select></td>
    @endif
    @if(!empty($expiry))
        <td><input class="form-control form-control-sm" type="date" name="lines[{{ $n }}][expiry_date]" value="{{ $line['expiry_date'] ?? '' }}" aria-label="Expiry date"></td>
    @endif
    @if($note ?? true)<td><input class="form-control form-control-sm" name="lines[{{ $n }}][note]" value="{{ $line['note'] ?? '' }}" placeholder="Note" aria-label="Note" style="min-width:120px"></td>@endif
    <td class="text-end"><button class="iv-btn iv-btn-sm" type="button" data-remove-line aria-label="Remove line"><i class="bi bi-x-lg"></i></button></td>
</tr>
