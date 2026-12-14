<?php

namespace Tests\Feature\Inventory;

/** Inventory pages carry the inventory links in the top bar. */
class TopNavTest extends InventoryTestCase
{
    public function test_every_inventory_page_shows_the_inventory_links_in_the_header(): void
    {
        $this->actingAs($this->superAdmin());

        $html = $this->get(route('admin.inventory.items.index'))->assertOk()->getContent();
        $this->assertStringContainsString('class="tn-nav"', $html);
        $this->assertMatchesRegularExpression('/class="on"\s+aria-current="page"[^>]*>\s*<i[^>]*><\/i>Items/', $html);
        $this->get(route('admin.inventory.reports.index'))->assertOk()->assertSee('tn-nav', false)->assertSee('Bar sheet');
    }

    public function test_staff_only_see_the_inventory_pages_they_may_open(): void
    {
        $this->actingAs($this->staff(['inventory_stock.view', 'inventory_items.view']));

        $html = $this->get(route('admin.inventory.items.index'))->assertOk()->getContent();
        $nav = substr($html, strpos($html, '<nav class="tn-nav"'));
        $nav = substr($nav, 0, strpos($nav, '</nav>'));
        $this->assertStringContainsString('Stock', $nav);
        $this->assertStringNotContainsString('Orders', $nav);
        $this->assertStringNotContainsString('Setup', $nav);
    }

    public function test_other_admin_pages_have_no_inventory_header(): void
    {
        $this->actingAs($this->superAdmin());
        $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('aria-label="Inventory"', false);
    }
}
