<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Models\InvItem;
use App\Models\InvLocation;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Services\Inventory\ReorderPlanner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Items at or below reorder level, grouped by default supplier; one click turns a group into a draft PO. */
class ReorderController extends InventoryController
{
    public function index(ReorderPlanner $planner)
    {
        return view('admin.inventory.reorder.index', [
            'groups' => $planner->suggestions(), 'store' => InvLocation::defaultStore(), 'seeCosts' => $this->seeCosts(),
            'suppliers' => InvSupplier::active()->orderBy('name')->get(),
        ]);
    }

    /** supplier_id + items[item_id] = quantity in purchase units → draft purchase order. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'supplier_id' => 'required|exists:inv_suppliers,id',
            'items' => 'required|array', 'items.*' => 'nullable|numeric|min:0',
        ]);
        $qtys = array_filter($data['items'], fn ($q) => (float) $q > 0);
        if (!$qtys) {
            return back()->with('error', 'Enter a quantity for at least one item.');
        }
        $store = InvLocation::defaultStore();
        $po = DB::transaction(function () use ($data, $qtys, $store) {
            $po = InvPurchaseOrder::create([
                'number' => InvPurchaseOrder::nextNumber(), 'supplier_id' => $data['supplier_id'], 'location_id' => $store->id,
                'status' => 'draft', 'order_date' => now()->toDateString(), 'expected_date' => now()->addDays(2)->toDateString(),
                'notes' => 'From the reorder list.', 'created_by' => $this->user()->id,
            ]);
            foreach (InvItem::whereIn('id', array_keys($qtys))->get() as $item) {
                $qty = (float) $qtys[$item->id];
                $unit = $item->purchase_unit_name ? 'purchase' : 'count';
                $price = round(($item->last_cost ?: $item->avg_cost) * $item->unitFactor($unit), 2);
                $po->lines()->create([
                    'item_id' => $item->id, 'qty_entered' => $qty, 'unit' => $unit, 'unit_name' => $item->unitLabel($unit),
                    'unit_factor' => $item->unitFactor($unit), 'qty' => $item->toBase($qty, $unit),
                    'unit_price' => $price, 'amount' => round($qty * $price, 2),
                ]);
            }
            $po->recalculateTotal();
            return $po;
        });
        return redirect()->route('admin.inventory.purchase-orders.edit', $po)->with('success', "Draft {$po->number} created — check the prices and submit it.");
    }
}
