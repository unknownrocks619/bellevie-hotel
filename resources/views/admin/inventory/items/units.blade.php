@extends('layouts.admin')
@section('page-title', $all ? 'Edit units' : 'Items missing units')
@section('content')
@include('admin.inventory._assets')
<div class="iv">
@section('page-back', route('admin.inventory.items.index'))
@section('page-back-label', 'items')
@section('page-heading')
    {{ $all ? 'Edit units' : 'Items missing units' }}
@endsection
@section('page-sub')
    @if($all)
        Change the units of any items and save them together.
    @else
        {{ $missingCount }} {{ Str::plural('item', $missingCount) }} without a "bought in" or "counted in" unit. Fill in what you can and save; finished items leave the list.
    @endif
@endsection
@section('page-actions')
<div class="ph-scope iv">
    <a class="iv-btn" href="{{ route('admin.inventory.items.index') }}"><i class="bi bi-arrow-left"></i> All items</a>
</div>
@endsection
    @php $canEdit = auth()->user()->canRoute('admin.inventory.items.units'); @endphp
    @if($errors->any())<div class="alert alert-danger">Nothing was saved. {{ $errors->first() }}</div>@endif
    <style>.iv .iv-units th, .iv .iv-units td { padding-left: 8px; padding-right: 8px; } .iv .iv-sticky[hidden] { display: none; }</style>
    <p class="muted small">"Size" is how many base units are in one. For an item kept in grams, a 25 kg bag is 25000.</p>
    @if($items->isNotEmpty())
        <input type="search" class="iv-in mb-2" style="max-width:320px" id="unitFind" placeholder="Find an item, SKU or category" aria-label="Find an item">
    @endif
    <form method="POST" action="{{ route('admin.inventory.items.units') }}" data-unit-form>
        @csrf
        <div class="iv-card iv-scroll">
            <table class="iv-t iv-units">
                <thead><tr><th>Item</th><th>Base unit</th><th>Bought in · size</th><th>Counted in · size</th></tr></thead>
                <tbody>
                @forelse($items as $item)
                    <tr data-unit-row="{{ $item->id }}">
                        <td style="min-width:150px"><a href="{{ route('admin.inventory.items.show', $item) }}" style="font-weight:600;color:#111827;text-decoration:none">{{ $item->name }}</a>
                            <div class="muted">{{ collect([$item->sku, $item->category?->name])->filter()->implode(' · ') }}</div></td>
                        @include('admin.inventory.items._unit-cells')
                    </tr>
                @empty
                    <tr><td colspan="4" class="iv-empty">{{ $all ? 'No items yet.' : 'Every item has its units.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @include('admin.inventory.items._unit-names')
        @if($canEdit && $items->isNotEmpty())
            <div class="iv-sticky" id="unitBar" hidden>
                <span class="me-auto fw-semibold" id="unitCount"></span>
                <button class="iv-btn" type="button" data-unit-discard>Discard</button>
                <button class="iv-btn iv-btn-gold" type="submit">Save changes</button>
            </div>
        @endif
    </form>
</div>
@include('admin.inventory.items._units-js')
@push('page_script')
<script>
document.getElementById('unitFind')?.addEventListener('input', function () {
    var words = this.value.toLowerCase().split(/\s+/);
    document.querySelectorAll('[data-unit-row]').forEach(function (row) {
        var text = row.cells[0].textContent.toLowerCase();
        row.hidden = !words.every(function (w) { return text.indexOf(w) > -1; });
    });
});
</script>
@endpush
@endsection
