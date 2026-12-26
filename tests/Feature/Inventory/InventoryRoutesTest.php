<?php

namespace Tests\Feature\Inventory;

use App\Support\Permissions;
use Illuminate\Support\Facades\Route;

class InventoryRoutesTest extends InventoryTestCase
{
    private function inventoryRoutes(): array
    {
        return collect(Route::getRoutes()->getRoutesByName())
            ->filter(fn ($r, $name) => str_starts_with($name, 'admin.inventory.'))
            ->all();
    }

    public function test_every_inventory_route_maps_to_a_permission(): void
    {
        $routes = $this->inventoryRoutes();
        $this->assertGreaterThan(40, count($routes));

        foreach (array_keys($routes) as $name) {
            $this->assertTrue(
                // ALWAYS_ALLOWED routes check access in their controller (item-search: ItemSearchTest).
                Permissions::forRoute($name) !== null || Permissions::isSuperAdminOnly($name) || Permissions::isAlwaysAllowed($name),
                "$name is not mapped to a permission"
            );
        }
    }

    public function test_special_actions_need_their_extra_permission(): void
    {
        $this->assertSame(['inventory_purchases', 'po_approve'], Permissions::forRoute('admin.inventory.purchase-orders.approve'));
        $this->assertSame(['inventory_purchases', 'receive'], Permissions::forRoute('admin.inventory.purchase-orders.receive-store'));
        $this->assertSame(['inventory_purchases', 'direct_purchase'], Permissions::forRoute('admin.inventory.purchases.store'));
        $this->assertSame(['inventory_issues', 'post'], Permissions::forRoute('admin.inventory.issues.post'));
        $this->assertSame(['inventory_wastage', 'approve'], Permissions::forRoute('admin.inventory.wastage.approve'));
        $this->assertSame(['inventory_counts', 'post'], Permissions::forRoute('admin.inventory.bar-sheet.post'));
        $this->assertSame(['inventory_entries', 'view'], Permissions::forRoute('admin.inventory.entries.show'));
        $this->assertTrue(Permissions::isSuperAdminOnly('admin.inventory.entries.reverse'));
    }

    public function test_super_admin_can_open_every_list_page(): void
    {
        $this->actingAs($this->superAdmin());

        foreach ($this->inventoryRoutes() as $name => $route) {
            if (!in_array('GET', $route->methods(), true) || $route->parameterNames()) {
                continue;
            }
            $this->get(route($name))->assertOk();
        }
    }

    public function test_staff_without_inventory_permission_is_refused(): void
    {
        $this->actingAs($this->staff(['dashboard.view']));

        $this->get(route('admin.inventory.stock.index'))->assertForbidden();
    }
}
