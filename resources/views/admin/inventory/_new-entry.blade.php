{{-- "New entry" dropdown: only the kinds this user may create. --}}
@php
    $__u = auth()->user();
    $__limit = App\Support\DepartmentLimit::for($__u);
    $__bar = \App\Models\InvLocation::where('type', 'bar')->pluck('id')->first(fn ($id) => $__limit->has((int) $id));
    $__kinds = collect([
        ['admin.inventory.issues.create', ['type' => 'issue'], 'bi-box-arrow-right', 'Issue to a department'],
        ['admin.inventory.issues.create', ['type' => 'transfer'], 'bi-arrow-left-right', 'Transfer between locations'],
        ['admin.inventory.wastage.create', ['type' => 'wastage'], 'bi-trash3', 'Wastage'],
        ['admin.inventory.wastage.create', ['type' => 'complimentary'], 'bi-gift', 'Complimentary / staff meal'],
        ['admin.inventory.purchase-orders.create', [], 'bi-cart3', 'Purchase order'],
        ['admin.inventory.purchases.create', ['type' => 'purchase'], 'bi-bag-check', 'Direct purchase (no PO)'],
        ['admin.inventory.purchases.create', ['type' => 'purchase_return'], 'bi-arrow-return-left', 'Return to supplier'],
        ['admin.inventory.counts.create', [], 'bi-clipboard-check', 'Stock count'],
        ['admin.inventory.bar-sheet.show', ['location' => $__bar ?? 0, 'date' => now()->toDateString()], 'bi-cup-straw', 'Bar closing sheet'],
        ['admin.inventory.opening.create', [], 'bi-box2', 'Opening stock'],
    ])->filter(function ($k) use ($__u, $__limit, $__bar) {
        if ($k[0] === 'admin.inventory.bar-sheet.show' && !$__bar && $__limit->active()) {
            return false;
        }
        // One tick per option under Stock entries (the typed routes serve two options each).
        $type = $k[1]['type'] ?? null;
        $tick = $type ? App\Support\Permissions::ENTRY_TICKS[$type] : ['admin.inventory.purchase-orders.create' => 'new_po',
            'admin.inventory.counts.create' => 'new_count', 'admin.inventory.bar-sheet.show' => 'new_bar_sheet', 'admin.inventory.opening.create' => 'new_opening'][$k[0]];

        return $__u->canRoute($k[0]) && $__u->hasPermission('inventory_entries', $tick);
    });
@endphp
@if($__kinds->isNotEmpty())
<div class="dropdown">
    <button class="iv-btn iv-btn-gold dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-plus-lg"></i> New entry</button>
    <ul class="dropdown-menu dropdown-menu-end">
        @foreach($__kinds as [$__r, $__p, $__i, $__l])
            <li><a class="dropdown-item" href="{{ route($__r, $__p) }}"><i class="bi {{ $__i }} me-2"></i>{{ $__l }}</a></li>
        @endforeach
    </ul>
</div>
@endif
