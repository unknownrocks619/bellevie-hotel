<?php

namespace Tests\Feature\Inventory;

use App\Models\InvItem;
use App\Models\User;

/**
 * Item picker on line editors (purchase orders, issues, wastage, purchases…): a searchable dropdown that asks
 * GET admin.inventory.item-search for matching items, so forms no longer carry every item.
 */
class ItemSearchTest extends InventoryTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->superAdmin();
    }

    private function search(array $q = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->getJson(route('admin.inventory.item-search', $q));
    }

    public function test_search_matches_name_or_sku_and_returns_units(): void
    {
        $liquor = $this->liquor(['sku' => 'BL-750']);
        $this->food();

        $r = $this->search(['q' => 'black'])->assertOk();
        $this->assertSame([$liquor->id], array_column($r->json('results'), 'id'));
        $this->assertSame('Bottle', $r->json('results.0.units.count.label'));
        $this->assertSame('Black Label 750 ml', $r->json('results.0.name'));

        $this->assertSame([$liquor->id], array_column($this->search(['q' => 'bl-75'])->json('results'), 'id'));
    }

    public function test_results_come_in_pages_of_twenty(): void
    {
        foreach (range(1, 25) as $i) {
            $this->food(['name' => sprintf('Spice %02d', $i)]);
        }
        $p1 = $this->search(['q' => 'spice'])->json();
        $this->assertCount(20, $p1['results']);
        $this->assertTrue($p1['more']);
        $p2 = $this->search(['q' => 'spice', 'page' => 2])->json();
        $this->assertCount(5, $p2['results']);
        $this->assertFalse($p2['more']);
    }

    public function test_available_stock_is_for_the_given_location(): void
    {
        $rice = $this->food();
        $this->entry('opening', $rice, 5000, 1, null, 'Main Store');

        $this->assertEqualsWithDelta(5000, $this->search(['q' => 'basmati', 'location' => $this->loc('Main Store')->id])->json('results.0.available'), 0.001);
        $this->assertNull($this->search(['q' => 'basmati'])->json('results.0.available'));
    }

    public function test_inactive_items_are_left_out(): void
    {
        $this->food(['is_active' => false]);
        $this->assertSame([], $this->search(['q' => 'basmati'])->json('results'));
    }

    public function test_costs_are_hidden_from_staff_who_cannot_see_them(): void
    {
        $this->food(['last_cost' => 0.2, 'avg_cost' => 0.2]);
        $staff = $this->staff(['inventory_issues.create']);
        $r = $this->search(['q' => 'basmati'], $staff)->assertOk();
        $this->assertNull($r->json('results.0.price'));
        $this->assertNull($r->json('results.0.cost'));
    }

    public function test_staff_without_any_entry_form_are_refused(): void
    {
        $this->search(['q' => 'x'], $this->staff(['inventory_reports.view']))->assertForbidden();
    }

    public function test_forms_carry_only_the_items_on_their_lines(): void
    {
        $this->liquor();
        $this->actingAs($this->admin)->get(route('admin.inventory.purchase-orders.create'))->assertOk()
            ->assertDontSee('Black Label 750 ml')
            ->assertSee('data-search-url="' . route('admin.inventory.item-search') . '"', false);
        $this->get(route('admin.inventory.issues.create', ['type' => 'issue']))->assertOk()->assertDontSee('Black Label 750 ml');
    }
}
