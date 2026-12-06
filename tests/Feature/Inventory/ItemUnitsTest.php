<?php

namespace Tests\Feature\Inventory;

class ItemUnitsTest extends InventoryTestCase
{
    public function test_liquor_quantities_convert_to_ml(): void
    {
        $item = $this->liquor();

        $this->assertSame(18000.0, $item->toBase(2, 'purchase'));
        $this->assertSame(2250.0, $item->toBase(3, 'count'));
        $this->assertSame(120.0, $item->toBase(120, 'base'));
    }

    public function test_liquor_is_shown_as_bottles_and_ml(): void
    {
        $item = $this->liquor();

        $this->assertSame('2 btl + 120 ml', $item->formatQty(1620));
        $this->assertSame('3 btl', $item->formatQty(2250));
        $this->assertSame('0 btl + 640 ml', $item->formatQty(640));
    }

    public function test_weight_items_are_shown_in_their_count_unit(): void
    {
        $item = $this->food();

        $this->assertSame('42.5 kg', $item->formatQty(42500));
        $this->assertSame(50000.0, $item->reorderBase());
    }

    public function test_unit_choices_list_base_count_and_purchase_units(): void
    {
        $choices = $this->liquor()->unitChoices();

        $this->assertSame(['base', 'count', 'purchase'], array_keys($choices));
        $this->assertSame(750.0, $choices['count']['factor']);
        $this->assertSame('Case of 12', $choices['purchase']['label']);
    }
}
