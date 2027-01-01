@extends('layouts.admin')
@section('page-title', $item->exists ? 'Edit ' . $item->name : 'Add Item')
@section('content')
@include('admin.inventory._assets')
@php $v = fn ($f, $d = null) => old($f, $item->{$f} ?? $d); @endphp
<div class="iv">
@section('page-heading')
    {{ $item->exists ? $item->name : 'Add item' }}
@endsection
    <form method="POST" action="{{ $item->exists ? route('admin.inventory.items.update', $item) : route('admin.inventory.items.store') }}" id="itemForm">
        @csrf @if($item->exists) @method('PUT') @endif
        <div class="row g-3">
            <div class="col-lg-8">
                <div class="iv-card"><div class="iv-card-h">Item</div><div class="iv-card-b iv-grid">
                    <div style="grid-column:1/-1"><label class="l" for="name">Name</label>
                        <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ $v('name') }}" required>@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div><label class="l" for="category_id">Category</label>
                        <select class="form-select @error('category_id') is-invalid @enderror" id="category_id" name="category_id" data-category-picker required @canroute('admin.inventory.setup.categories.store') data-add-label="Add a new category" @endcanroute>
                            <option value="">Choose…</option>
                            @foreach($categories as $c)<option value="{{ $c->id }}" data-group="{{ $c->group }}" @selected($v('category_id') == $c->id)>{{ $c->name }}</option>@endforeach
                            @canroute('admin.inventory.setup.categories.store')<option value="__new">+ Add a new category…</option>@endcanroute
                        </select>@error('category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        @canroute('admin.inventory.setup.index')<div class="hint"><a href="{{ route('admin.inventory.setup.index', ['tab' => 'categories']) }}" target="_blank">Manage categories</a></div>@endcanroute</div>
                    <div><label class="l" for="sku">SKU / code</label><input class="form-control @error('sku') is-invalid @enderror" id="sku" name="sku" value="{{ $v('sku') }}"@unless($item->exists) placeholder="Leave blank to fill automatically"@endunless>@error('sku')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div><label class="l" for="default_supplier_id">Usual supplier</label>
                        <select class="form-select" id="default_supplier_id" name="default_supplier_id"><option value="">—</option>
                            @foreach($suppliers as $s)<option value="{{ $s->id }}" @selected($v('default_supplier_id') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
                    <div class="d-flex gap-3 align-items-end">
                        <label class="iv-check"><input type="hidden" name="is_key_item" value="0"><input type="checkbox" name="is_key_item" value="1" @checked($v('is_key_item'))> Key item</label>
                        <label class="iv-check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($v('is_active', true))> Active</label>
                    </div>
                    <div style="grid-column:1/-1">
                        <span class="l">Departments</span>
                        {{-- The blank first says "the boxes were on the form", so unticking them all is saved too. --}}
                        <input type="hidden" name="departments[]" value="">
                        <div class="d-flex flex-wrap gap-2">
                            @forelse($departments as $d)
                                <label class="iv-check"><input type="checkbox" name="departments[]" value="{{ $d->id }}" @checked(in_array($d->id, $ticked))> {{ $d->name }}</label>
                            @empty
                                <span class="muted">No departments yet.</span>
                            @endforelse
                        </div>
                        <div class="hint">{{ $mustChoose ? 'Tick at least one of your departments, or the item would disappear for you.'
                            : 'Who uses this item. Staff limited to their departments see only the items ticked for one of theirs; with nothing ticked they do not see it.' }}</div>
                        @if($errors->has('departments') || $errors->has('departments.*'))<div class="invalid-feedback d-block">{{ $errors->first('departments') ?: $errors->first('departments.*') }}</div>@endif
                    </div>
                    <div style="grid-column:1/-1">
                        <label class="iv-check"><input type="hidden" name="keeps_record" value="0"><input type="checkbox" name="keeps_record" value="1" @checked($v('keeps_record'))> Keep a warranty record for each piece</label>
                        <div class="hint">For things Engineering installs, such as a fan motor or a television: each piece gets its own serial number and warranty. Only for items counted in pieces (pcs).</div>
                        @error('keeps_record')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </div>
                </div></div>

                <div class="iv-card"><div class="iv-card-h">Units <span class="muted">stock is kept in the base unit; the others convert to it</span></div><div class="iv-card-b iv-grid">
                    <div><label class="l" for="base_unit">Base unit</label>
                        <select class="form-select @error('base_unit') is-invalid @enderror" id="base_unit" name="base_unit">
                            @foreach($item->baseUnitChoices($hasMovements) as $k => $l)<option value="{{ $k }}" @selected($v('base_unit') === $k)>{{ $l }}</option>@endforeach
                        </select>
                        @if($hasMovements)<div class="hint">Stock has moved, so only units of the same size are offered.</div>@endif
                        @error('base_unit')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
                    <div><label class="l" for="purchase_unit_name">Bought in</label><input class="form-control" id="purchase_unit_name" name="purchase_unit_name" value="{{ $v('purchase_unit_name') }}" placeholder="e.g. Case of 12, Bag 25 kg"></div>
                    <div><label class="l" for="purchase_unit_factor">= how many base units</label><input class="form-control" type="number" step="0.001" min="0.001" id="purchase_unit_factor" name="purchase_unit_factor" value="{{ $v('purchase_unit_factor', 1) }}" required></div>
                    <div><label class="l" for="count_unit_name">Counted in</label><input class="form-control" id="count_unit_name" name="count_unit_name" value="{{ $v('count_unit_name') }}" placeholder="e.g. Bottle, kg"></div>
                    <div><label class="l" for="count_unit_factor">= how many base units</label><input class="form-control" type="number" step="0.001" min="0.001" id="count_unit_factor" name="count_unit_factor" value="{{ $v('count_unit_factor', 1) }}" required></div>
                </div></div>

                <div class="iv-card" id="liquorCard"><div class="iv-card-h">
                    <label class="iv-check" style="border:0;padding:0;height:auto"><input type="hidden" name="is_liquor" value="0"><input type="checkbox" name="is_liquor" value="1" id="is_liquor" @checked($v('is_liquor'))> Liquor sold by the peg</label>
                    <span class="muted">base unit becomes ml, counted in bottles</span></div>
                    <div class="iv-card-b iv-grid" id="liquorFields">
                        <div><label class="l" for="bottle_ml">Bottle size (ml)</label><input class="form-control @error('bottle_ml') is-invalid @enderror" type="number" step="0.01" id="bottle_ml" name="bottle_ml" value="{{ $v('bottle_ml') }}">@error('bottle_ml')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div><label class="l" for="peg_small_ml">Small peg (ml)</label><input class="form-control" type="number" step="0.01" id="peg_small_ml" name="peg_small_ml" value="{{ $v('peg_small_ml') }}"></div>
                        <div><label class="l" for="peg_large_ml">Large peg (ml)</label><input class="form-control" type="number" step="0.01" id="peg_large_ml" name="peg_large_ml" value="{{ $v('peg_large_ml') }}"></div>
                        <div><label class="l" for="spillage_pct">Spillage allowance (%)</label><input class="form-control" type="number" step="0.01" id="spillage_pct" name="spillage_pct" value="{{ $v('spillage_pct', 0) }}"></div>
                        <div><label class="l" for="sale_price_small">Sale price small peg</label><input class="form-control" type="number" step="0.01" id="sale_price_small" name="sale_price_small" value="{{ $v('sale_price_small') }}"></div>
                        <div><label class="l" for="sale_price_large">Sale price large peg</label><input class="form-control" type="number" step="0.01" id="sale_price_large" name="sale_price_large" value="{{ $v('sale_price_large') }}"></div>
                        <div><label class="l" for="bottle_empty_g">Empty bottle weight (g)</label><input class="form-control" type="number" step="0.01" id="bottle_empty_g" name="bottle_empty_g" value="{{ $v('bottle_empty_g') }}"></div>
                        <div><label class="l" for="bottle_full_g">Full bottle weight (g)</label><input class="form-control @error('bottle_full_g') is-invalid @enderror" type="number" step="0.01" id="bottle_full_g" name="bottle_full_g" value="{{ $v('bottle_full_g') }}">@error('bottle_full_g')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="hint">With both weights the bar sheet can count the open bottle on a scale.</div></div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="iv-card"><div class="iv-card-h">Reorder</div><div class="iv-card-b">
                    <div class="iv-grid">
                        <div><label class="l" for="reorder_level">Reorder at</label><input class="form-control" type="number" step="0.001" min="0" id="reorder_level" name="reorder_level" value="{{ $v('reorder_level', 0) }}"></div>
                        <div><label class="l" for="par_level">Order up to (par)</label><input class="form-control @error('par_level') is-invalid @enderror" type="number" step="0.001" min="0" id="par_level" name="par_level" value="{{ $v('par_level', 0) }}">@error('par_level')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    </div>
                    <div class="hint">In count units, for the main store. Leave a location blank below to use these.</div>
                    <table class="iv-t mt-3">
                        <thead><tr><th>Location</th><th>Reorder</th><th>Par</th><th>Bin</th></tr></thead>
                        <tbody>
                        @foreach($locations as $l)
                            @php $lv = $item->exists ? $item->levels->firstWhere('location_id', $l->id) : null; @endphp
                            <tr><td>{{ $l->name }}</td>
                                <td><input class="form-control form-control-sm" style="width:70px" type="number" step="0.001" min="0" name="levels[{{ $l->id }}][reorder]" value="{{ old("levels.{$l->id}.reorder", $lv?->reorder_level) }}" aria-label="Reorder level at {{ $l->name }}"></td>
                                <td><input class="form-control form-control-sm" style="width:70px" type="number" step="0.001" min="0" name="levels[{{ $l->id }}][par]" value="{{ old("levels.{$l->id}.par", $lv?->par_level) }}" aria-label="Par level at {{ $l->name }}"></td>
                                <td><input class="form-control form-control-sm" style="width:70px" name="levels[{{ $l->id }}][bin]" value="{{ old("levels.{$l->id}.bin", $lv?->bin) }}" aria-label="Bin at {{ $l->name }}"></td></tr>
                        @endforeach
                        </tbody>
                    </table>
                    <dl class="hint mt-3 mb-0" style="display:grid;grid-template-columns:auto 1fr;gap:4px 10px">
                        <dt>Reorder</dt><dd class="mb-0">When stock falls to this level or below, it's time to order. For the main store, the item then appears on the Reorder list.</dd>
                        <dt>Par</dt><dd class="mb-0">The level to bring stock back up to when you restock. The Reorder list suggests ordering the difference (rounded up to whole purchase units).</dd>
                        <dt>Bin</dt><dd class="mb-0">Where the item sits in that location, e.g. "Shelf B3" or "Dry rack 2", to help people find it.</dd>
                    </dl>
                    <div class="hint mt-2">Levels are in count units ({{ $item->count_unit_name ?: 'the counted unit' }}). Location rows are optional: blank rows use the levels above, and filling any box adds the item to that location's count sheet.</div>
                </div></div>
            </div>
        </div>
        <div class="iv-sticky">
            <a class="iv-btn" href="{{ $item->exists ? route('admin.inventory.items.show', $item) : route('admin.inventory.items.index') }}">Cancel</a>
            @if($item->exists)
                @canroute('admin.inventory.items.destroy')<button class="iv-btn iv-btn-danger" type="submit" form="deleteItem">Delete</button>@endcanroute
            @endif
            <button class="iv-btn iv-btn-gold" type="submit">Save item</button>
        </div>
    </form>
    @if($item->exists)
        <form id="deleteItem" method="POST" action="{{ route('admin.inventory.items.destroy', $item) }}" data-confirm="Delete {{ $item->name }}? Items with stock history are deactivated instead.">@csrf @method('DELETE')</form>
    @endif
</div>
@push('page_script')
<script>
(function () {
    var box = document.getElementById('is_liquor'), fields = document.getElementById('liquorFields');
    function sync() { fields.style.display = box.checked ? '' : 'none'; }
    box.addEventListener('change', sync); sync();
})();
</script>
<script>
/* Searchable category box. For those allowed, the last option asks for a name and report group, creates it (JSON) and selects it. */
(function () {
    var sel = document.getElementById('category_id');
    var $ = window.jQuery, s2 = !!($ && $.fn && $.fn.select2);
    var last = sel.value, typed = '';
    var groups = @json(App\Models\InvCategory::GROUPS);
    function clean(v) { return String(v || '').trim().replace(/\s+/g, ' '); }
    function show(value) { sel.value = value; if (s2) { $(sel).trigger('change.select2'); } }
    if (s2) {
        $(sel).select2({
            width: '100%',
            placeholder: 'Choose…',
            dropdownCssClass: 'iv-s2-drop',
            selectionCssClass: 'iv-s2',
            // The add option stays in the list whatever is typed.
            matcher: function (params, data) {
                typed = clean(params.term);
                if (data.id === '__new' || !typed) { return data; }
                return data.text.toLowerCase().indexOf(typed.toLowerCase()) > -1 ? data : null;
            },
            templateResult: function (r) {
                if (r.id !== '__new') { return r.text; }
                var el = document.createElement('div');
                var exact = typed && Array.prototype.some.call(sel.options, function (o) { return o.text.toLowerCase() === typed.toLowerCase(); });
                el.textContent = typed && !exact ? '+ Add “' + typed + '” as a new category' : '+ ' + sel.dataset.addLabel + '…';
                el.style.fontWeight = '600';
                return el;
            }
        });
        $(sel).on('select2:open', function () { typed = ''; });
    }
    async function changed() {
        if (sel.value !== '__new') { last = sel.value; return; }
        var suggested = Array.prototype.some.call(sel.options, function (o) { return o.text.toLowerCase() === typed.toLowerCase(); }) ? '' : typed;
        show(last);
        var opts = Object.keys(groups).map(function (k) { return '<option value="' + k + '">' + groups[k] + '</option>'; }).join('');
        var res = await Swal.fire({
            title: 'New category', confirmButtonText: 'Add category', showCancelButton: true,
            confirmButtonColor: '#C9A227', cancelButtonColor: '#6B7280', reverseButtons: true,
            html: '<input id="ncName" class="swal2-input" placeholder="Name, e.g. Spices" maxlength="120">' +
                  '<label for="ncGroup" style="display:block;margin-top:12px;font-size:13px;color:#4B5563">Counts as</label>' +
                  '<select id="ncGroup" class="swal2-select" style="display:flex;margin:6px auto 0">' + opts + '</select>',
            focusConfirm: false,
            didOpen: function () { var n = document.getElementById('ncName'); n.value = suggested; n.focus(); },
            preConfirm: async function () {
                var name = document.getElementById('ncName').value.trim();
                if (!name) { Swal.showValidationMessage('Enter a name'); return false; }
                var r = await fetch(@json(route('admin.inventory.setup.categories.store')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                    body: JSON.stringify({ name: name, group: document.getElementById('ncGroup').value })
                });
                var data = await r.json().catch(function () { return {}; });
                if (!r.ok) {
                    Swal.showValidationMessage(data.errors ? Object.values(data.errors)[0][0] : (data.message || 'Could not add the category'));
                    return false;
                }
                return data;
            }
        });
        if (!res.isConfirmed) { return; }
        var o = new Option(res.value.name, res.value.id, true, true);
        o.dataset.group = res.value.group;
        sel.insertBefore(o, sel.querySelector('option[value="__new"]'));
        last = sel.value;
        show(last);
        if (window.appToast) { appToast(res.value.name + ' added'); }
    }
    if (s2) { $(sel).on('change', changed); } else { sel.addEventListener('change', changed); }
})();
</script>
@endpush
@endsection
