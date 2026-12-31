{{-- The fields of "About this machine", for adding and editing. $asset: the machine, or null for a new one. --}}
@php $v = fn (string $field, $default = null) => old($field, $asset?->{$field} ?? $default); @endphp
<div class="iv-grid">
    <div>
        <label class="l" for="type">Type</label>
        <input class="form-control @error('type') is-invalid @enderror" id="type" name="type" list="engTypes" value="{{ $v('type') }}" maxlength="255" required placeholder="Air conditioner, Water filter…">
        <datalist id="engTypes">@foreach($types as $t)<option value="{{ $t }}">@endforeach</datalist>
    </div>
    <div><label class="l" for="make">Make</label><input class="form-control" id="make" name="make" value="{{ $v('make') }}" maxlength="120"></div>
    <div><label class="l" for="model">Model</label><input class="form-control" id="model" name="model" value="{{ $v('model') }}" maxlength="120"></div>
    <div>
        <label class="l" for="serial">Serial number</label>
        <input class="form-control" id="serial" name="serial" value="{{ $v('serial') }}" maxlength="120">
        <label class="eng-check mt-1"><input type="checkbox" name="no_serial" value="1" @checked($v('no_serial'))> No serial number</label>
    </div>
    <div>
        <label class="l" for="supplier_id">Bought from</label>
        <select class="form-select" id="supplier_id" name="supplier_id">
            <option value="">—</option>
            @foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((string) $v('supplier_id') === (string) $s->id)>{{ $s->name }}</option>@endforeach
        </select>
    </div>
    <div><label class="l" for="bought_on">Bought on</label><input class="form-control" type="date" id="bought_on" name="bought_on" value="{{ old('bought_on', $asset?->bought_on?->format('Y-m-d')) }}"></div>
    @if($seeCosts)
        <div><label class="l" for="price">Price ({{ trim($asset?->currency ?: $currency) }})</label><input class="form-control @error('price') is-invalid @enderror" type="number" min="0" step="0.01" id="price" name="price" value="{{ old('price', $asset?->price !== null ? round($asset->price, 2) : null) }}"></div>
    @endif
    <div>
        <label class="l" for="warranty_months">Warranty (months)</label>
        <input class="form-control @error('warranty_months') is-invalid @enderror" type="number" min="0" max="600" id="warranty_months" name="warranty_months" value="{{ $v('warranty_months') }}">
        <div class="hint">0 = none. Empty = not known.</div>
    </div>
    <div>
        <label class="l" for="warranty_starts_on">Warranty starts</label>
        <input class="form-control" type="date" id="warranty_starts_on" name="warranty_starts_on" value="{{ old('warranty_starts_on', $asset?->warranty_starts_on?->format('Y-m-d')) }}">
        <div class="hint">Empty = the day it was bought.</div>
    </div>
</div>
