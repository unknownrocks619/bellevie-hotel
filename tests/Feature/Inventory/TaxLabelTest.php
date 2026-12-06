<?php

namespace Tests\Feature\Inventory;

use App\Models\InvPurchaseOrder;
use App\Models\Setting;

/** Inventory pages name the tax with the label from Settings (vat_label), not a fixed "VAT". */
class TaxLabelTest extends InventoryTestCase
{
    public function test_pages_use_the_tax_label_from_settings(): void
    {
        Setting::set('vat_label', 'TVA', 'pricing');
        $this->actingAs($this->superAdmin());

        $this->get(route('admin.inventory.purchase-orders.create'))->assertOk()
            ->assertSee('Before TVA')->assertDontSee('Before VAT')->assertSee('window.ivTaxLabel = "TVA"', false);
        $this->get(route('admin.inventory.setup.index', ['tab' => 'rules']))->assertOk()
            ->assertSee('TVA on purchases')->assertSee('TVA paid on purchases')->assertDontSee('VAT paid on purchases');
        $this->get(route('admin.inventory.suppliers.create'))->assertOk()->assertSee('PAN / TVA number');
        $this->assertSame('TVA 16%', InvPurchaseOrder::taxLabel(16));
        $this->assertSame('No TVA (0%)', InvPurchaseOrder::taxLabel(0));
    }
}
