@extends('layouts.admin')
@section('page-title', 'Check the upload')
@section('content')
@include('admin.inventory._assets')
<div class="iv bu">
@section('page-sub')
    Step 2 of 2: {{ $source }}. Fill in anything marked red, untick what you don't want, then run the import.
@endsection
@section('page-actions')
<div class="ph-scope iv">
    <a class="iv-btn" href="{{ route('admin.bulk-upload.inventory') }}"><i class="bi bi-arrow-left"></i> Another file</a>
</div>
@endsection
    @if($errorsList)
        <div class="iv-notice iv-notice-red" role="alert"><strong>Nothing was imported.</strong>
            <ul class="mb-0 mt-1">@foreach(array_slice($errorsList, 0, 40) as $e)<li>{{ $e }}</li>@endforeach</ul>
            @if(count($errorsList) > 40)<div class="muted">and {{ count($errorsList) - 40 }} more.</div>@endif</div>
    @endif

    <div class="iv-filters">
        <input class="iv-in" style="width:240px" type="search" id="buSearch" placeholder="Search item" aria-label="Search items">
        <select class="iv-in" id="buSheet" aria-label="Sheet">
            <option value="">All sheets</option>
            @foreach(collect($items)->pluck('sheet')->unique() as $s)<option>{{ $s }}</option>@endforeach
        </select>
        <select class="iv-in" id="buShow" aria-label="Show">
            <option value="">All items</option>
            <option value="missing">Missing information</option>
            <option value="check">With a note to check</option>
            <option value="exists">Already in the system</option>
        </select>
        <span class="muted" id="buCount" aria-live="polite"></span>
    </div>

    <div class="iv-card iv-scroll bu-scroll">
        <table class="iv-t bu-t">
            <thead><tr>
                <th><input type="checkbox" id="buAll" checked aria-label="Tick all shown"></th>
                <th>Item</th><th>SKU</th><th>Category</th><th>Base unit</th><th>Bought in</th><th>Size</th><th>Counted in</th><th>Size</th>
                <th>Supplier</th><th>Location</th><th class="n">Bought</th><th class="n">Total</th>
            </tr></thead>
            <tbody>
            @foreach($items as $it)
                @php $old = (bool) $it['exists']; @endphp
                <tr data-i="{{ $it['i'] }}" data-sheet="{{ $it['sheet'] }}" data-exists="{{ $old ? 1 : 0 }}" data-check="{{ $it['to_check'] !== '' ? 1 : 0 }}" data-group="{{ $it['category_group'] }}">
                    <td><input type="checkbox" data-f="include" @checked($it['include'] ?? true) aria-label="Import {{ $it['name'] }}"></td>
                    <td class="bu-name"><strong>{{ $it['name'] }}</strong>
                        @if($old)<div><span class="iv-pill iv-pill-low">{{ !empty($it['hidden']) ? 'Already in the system, not set up for your department: untick it' : 'Already in system (' . $it['exists'] . '): kept as it is' }}</span></div>@endif
                        @if($it['to_check'] !== '')<div class="bu-note"><i class="bi bi-exclamation-triangle"></i> {{ $it['to_check'] }}</div>@endif</td>
                    <td><input class="iv-in bu-sku" data-f="sku" value="{{ $it['sku'] }}" placeholder="{{ $it['suggested_sku'] }}" title="Leave blank to use the suggested code" @disabled($old) aria-label="SKU"></td>
                    <td><input class="iv-in bu-cat" data-f="category" data-req list="buCats" value="{{ $it['category'] }}" @disabled($old) aria-label="Category"></td>
                    <td><select class="iv-in bu-base" data-f="base_unit" data-req @disabled($old) aria-label="Base unit"><option value="">?</option>
                        @foreach($baseUnits as $k => $l)<option value="{{ $k }}" @selected(strtolower($it['base_unit']) === $k)>{{ $k }}</option>@endforeach</select></td>
                    <td><input class="iv-in bu-unit" data-f="bought_in" data-req value="{{ $it['bought_in'] }}" @disabled($old) aria-label="Bought in"></td>
                    <td><input class="iv-in bu-num" data-f="bought_in_size" data-req inputmode="decimal" value="{{ $it['bought_in_size'] }}" title="How many base units (g, ml, pcs) in one" aria-label="Bought in size"></td>
                    <td><input class="iv-in bu-unit" data-f="counted_in" data-req value="{{ $it['counted_in'] }}" @disabled($old) aria-label="Counted in"></td>
                    <td><input class="iv-in bu-num" data-f="counted_in_size" data-req inputmode="decimal" value="{{ $it['counted_in_size'] }}" @disabled($old) title="How many base units in one" aria-label="Counted in size"></td>
                    <td><input class="iv-in bu-sup" data-f="supplier" list="buSups" value="{{ $it['supplier'] }}" @disabled($old) aria-label="Supplier"></td>
                    <td><input class="iv-in bu-loc" data-f="location" list="buLocs" value="{{ $it['location'] }}" aria-label="Location"></td>
                    <td class="n">@if($it['purchases']){{ \App\Models\InvItem::num($it['qty_bought']) }}<div class="muted">{{ $it['purchases'] }}×</div>@else<span class="muted">none</span>@endif</td>
                    <td class="n">{{ $it['purchases'] ? number_format($it['total'], 2) : '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <datalist id="buCats">@foreach($categories->merge(collect($items)->pluck('category'))->filter()->unique() as $c)<option value="{{ $c }}">@endforeach</datalist>
    <datalist id="buSups">@foreach($suppliers->merge(collect($items)->pluck('supplier'))->filter()->unique() as $s)<option value="{{ $s }}">@endforeach</datalist>
    <datalist id="buLocs">@foreach($locations as $l)<option value="{{ $l }}">@endforeach</datalist>

    <form method="POST" action="{{ route('admin.bulk-upload.store', $token) }}" id="buForm" class="iv-card bu-run">
        @csrf
        <input type="hidden" name="items" id="buItems">
        <div class="iv-card-b d-flex flex-wrap align-items-center gap-3">
            @if($purchaseCount)
                <label class="d-flex align-items-start gap-2">
                    <input type="checkbox" name="purchases" value="1" checked class="mt-1">
                    <span><strong>Record the {{ number_format($purchaseCount) }} purchases</strong><br>
                        <span class="muted">Goods-received entries by supplier and day. They add to stock and are locked once posted.</span></span>
                </label>
            @else
                <span class="muted">This file has no Purchases sheet: items only.</span>
            @endif
            <div class="ms-auto d-flex align-items-center gap-3">
                <span id="buState" class="muted" aria-live="polite"></span>
                <button class="iv-btn iv-btn-gold" type="submit" id="buRun"><i class="bi bi-upload"></i> Run import</button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('page_styles')
<style>
    .bu-scroll { max-height: 66vh; overflow: auto; }
    .bu-t thead th { position: sticky; top: 0; z-index: 2; background: #F8FAFC; }
    .bu-t td { padding: 8px 6px; vertical-align: top; }
    .bu-t .iv-in { height: 32px; padding: 0 8px; }
    .bu-name { min-width: 230px; }
    .bu-t th:first-child, .bu-t td:first-child { width: 40px; min-width: 40px; position: sticky; left: 0; background: #fff; z-index: 1; }
    .bu-t th:nth-child(2), .bu-t td:nth-child(2) { position: sticky; left: 40px; background: #fff; z-index: 1; }
    .bu-t thead th:nth-child(-n+2) { z-index: 3; background: #F8FAFC; }
    .bu-note { font-size: 11.5px; color: #B45309; max-width: 320px; }
    .bu-sku { width: 96px; } .bu-cat { width: 150px; } .bu-base { width: 64px; } .bu-unit { width: 128px; }
    .bu-num { width: 74px; } .bu-sup { width: 160px; } .bu-loc { width: 110px; }
    .bu-t .iv-in.bu-bad { border-color: #DC2626; background: #FEF2F2; }
    .bu-t tr.bu-off td { opacity: .45; }
    .bu-run { margin-top: 14px; }
</style>
@endpush

@push('page_script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const rows = Array.from(document.querySelectorAll('.bu-t tbody tr'));
    const get = (r, f) => r.querySelector('[data-f="' + f + '"]');
    const search = document.getElementById('buSearch'), sheet = document.getElementById('buSheet'), show = document.getElementById('buShow');

    function check(r) {
        const on = get(r, 'include').checked;
        let missing = 0;
        r.querySelectorAll('.iv-in').forEach(function (el) {
            const f = el.dataset.f;
            const need = on && !el.disabled && el.hasAttribute('data-req');
            const num = f.endsWith('_size') && el.value.trim() !== '' && !(parseFloat(el.value.replace(/,/g, '')) > 0);
            const bad = on && !el.disabled && ((need && el.value.trim() === '') || num);
            el.classList.toggle('bu-bad', bad);
            if (bad) missing++;
        });
        r.classList.toggle('bu-off', !on);
        r.dataset.missing = missing ? 1 : 0;
    }

    function totals() {
        const ticked = rows.filter(r => get(r, 'include').checked);
        const missing = ticked.filter(r => r.dataset.missing === '1').length;
        document.getElementById('buState').textContent = ticked.length + ' items ticked' + (missing ? ', ' + missing + ' with missing information' : '');
        document.getElementById('buRun').disabled = !ticked.length || missing > 0;
    }

    function filter() {
        const q = search.value.trim().toLowerCase();
        let n = 0;
        rows.forEach(function (r) {
            const ok = (!q || r.querySelector('.bu-name').textContent.toLowerCase().includes(q))
                && (!sheet.value || r.dataset.sheet === sheet.value)
                && (!show.value || r.dataset[show.value] === '1');
            r.hidden = !ok;
            if (ok) n++;
        });
        document.getElementById('buCount').textContent = n + ' of ' + rows.length + ' shown';
    }

    rows.forEach(function (r) {
        check(r);
        r.addEventListener('input', function () { check(r); totals(); });
        r.addEventListener('change', function () { check(r); totals(); });
    });
    [search, sheet, show].forEach(el => el.addEventListener('input', filter));
    document.getElementById('buAll').addEventListener('change', function () {
        rows.filter(r => !r.hidden).forEach(r => { get(r, 'include').checked = this.checked; check(r); });
        totals();
    });
    document.getElementById('buForm').addEventListener('submit', function () {
        document.getElementById('buItems').value = JSON.stringify(rows.map(function (r) {
            const o = { i: Number(r.dataset.i), category_group: r.dataset.group };
            r.querySelectorAll('[data-f]').forEach(el => { o[el.dataset.f] = el.type === 'checkbox' ? el.checked : el.value; });
            return o;
        }));
        const b = document.getElementById('buRun');
        setTimeout(() => { b.disabled = true; b.textContent = 'Importing… this can take a few minutes'; });
    });
    filter();
    totals();
});
</script>
@endpush
