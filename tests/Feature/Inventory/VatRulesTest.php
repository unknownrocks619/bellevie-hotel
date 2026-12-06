<?php

namespace Tests\Feature\Inventory;

use App\Http\Controllers\Admin\Inventory\SetupController;
use App\Models\InvPurchaseOrder;
use App\Models\Setting;

/** The VAT rules in Inventory Setup are plain choices, not 1 / 0 numbers. */
class VatRulesTest extends InventoryTestCase
{
    private function rules(array $vat): array
    {
        return collect(SetupController::RULES)->map(fn ($r) => $r[1])->all() + $vat;
    }

    public function test_the_vat_rules_are_choices_with_plain_labels(): void
    {
        $this->actingAs($this->superAdmin());
        $html = $this->get(route('admin.inventory.setup.index', ['tab' => 'rules']))->assertOk()
            ->assertSee('Before VAT')->assertSee('Include VAT')->assertSee('Claimed back')->assertSee('type="radio"', false)
            ->getContent();
        $this->assertStringNotContainsString('1 = yes', $html);
        $this->assertStringContainsString('name="inventory_tax_rates[]"', $html);
    }

    public function test_saving_the_choices_and_the_tax_rate_list(): void
    {
        $this->actingAs($this->superAdmin());
        $this->put(route('admin.inventory.setup.rules.update'), $this->rules([
            'inventory_prices_include_vat' => '1', 'inventory_vat_in_cost' => '0', 'inventory_tax_rates' => ['16', '0', '8', '16'],
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('1', (string) Setting::get('inventory_prices_include_vat'));
        $this->assertSame([0.0, 8.0, 16.0], InvPurchaseOrder::taxRates());
    }

    public function test_bad_values_are_refused(): void
    {
        $this->actingAs($this->superAdmin());
        $this->put(route('admin.inventory.setup.rules.update'), $this->rules([
            'inventory_prices_include_vat' => '7', 'inventory_vat_in_cost' => '0', 'inventory_tax_rates' => ['abc', '120'],
        ]))->assertSessionHasErrors(['inventory_prices_include_vat', 'inventory_tax_rates.0', 'inventory_tax_rates.1']);
    }
}
