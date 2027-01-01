<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Models\InvItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Item search for the line editor's dropdown (Select2, public/js/inventory.js): active items whose name or SKU
 * matches ?q, 20 per ?page, with the same data the editor needs (units, stock available at ?location, prices).
 * Open to anyone who can open one of the forms with a line editor (route listed in Permissions::ALWAYS_ALLOWED).
 */
class ItemSearchController extends InventoryController
{
    public const PER_PAGE = 20;

    /** Forms that use the line editor: being allowed to open one of them is enough to search items. */
    public const FORMS = [
        'admin.inventory.purchase-orders.create', 'admin.inventory.purchase-orders.edit',
        'admin.inventory.purchases.create', 'admin.inventory.issues.create', 'admin.inventory.wastage.create', 'admin.inventory.opening.create',
    ];

    public function __invoke(Request $request): JsonResponse
    {
        $user = $this->user();
        abort_unless(collect(self::FORMS)->contains(fn ($name) => Route::has($name) && $user->canRoute($name)), 403);
        $data = $request->validate(['q' => 'nullable|string|max:100', 'page' => 'nullable|integer|min:1', 'location' => 'nullable|integer|exists:inv_locations,id',
            'department' => 'nullable|integer|exists:inv_locations,id']);

        $term = trim((string) ($data['q'] ?? ''));
        $page = (int) ($data['page'] ?? 1);
        $items = $this->limit()->items(InvItem::active())->with('category')
            // The order form narrows the search to the line's department.
            ->when($data['department'] ?? null, fn ($q, $id) => $q->whereHas('departments', fn ($d) => $d->where('inv_locations.id', $id)))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%' . addcslashes($term, '%_\\') . '%')
                ->orWhere('sku', 'like', '%' . addcslashes($term, '%_\\') . '%')))
            // Names starting with the term first, then alphabetical.
            ->when($term !== '', fn ($q) => $q->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', [addcslashes($term, '%_\\') . '%']))
            ->orderBy('name')
            ->skip(($page - 1) * self::PER_PAGE)->take(self::PER_PAGE + 1)->get();

        $more = $items->count() > self::PER_PAGE;
        // Prices for those who see costs, or who order goods (the order form shows last prices to them anyway).
        $costs = $this->seeCosts() || $user->canRoute('admin.inventory.purchase-orders.create');
        return response()->json([
            'results' => $this->itemPayloads($items->take(self::PER_PAGE), isset($data['location']) ? (int) $data['location'] : null, $costs),
            'more' => $more,
        ]);
    }
}
