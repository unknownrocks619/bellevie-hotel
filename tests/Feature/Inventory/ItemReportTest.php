<?php

namespace Tests\Feature\Inventory;

use App\Models\InvItem;
use App\Services\Inventory\StockPoster;

/** The item report: what is on the shelf and what each item costs, for working out what a dish costs to make. */
class ItemReportTest extends InventoryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->superAdmin());
    }

    private function url(array $query = []): string
    {
        return route('admin.inventory.reports.index', ['report' => 'item_costs'] + $query);
    }

    private function row(InvItem $item, array $query = []): array
    {
        return $this->get($this->url(['q' => $item->name] + $query))->assertOk()->viewData('data')['rows']->sole();
    }

    private function buy(InvItem $item, float $bags, float $price, int $daysAgo)
    {
        return $this->entry('purchase', $item, $bags * 25000, $daysAgo, null, 'Main Store',
            ['qty_entered' => $bags, 'unit' => 'purchase', 'unit_name' => 'Bag 25 kg', 'unit_factor' => 25000, 'unit_price' => $price]);
    }

    public function test_it_shows_the_stock_and_what_one_kilo_costs(): void
    {
        $rice = $this->food(['name' => 'Zz cost rice']);   // kept in grams, bought by the 25 kg bag
        $this->buy($rice, 1, 25, 10);
        $this->buy($rice, 1, 35, 2);

        $row = $this->row($rice);
        $this->assertSame('kg', $row['unit']);
        $this->assertEqualsWithDelta(50000, $row['stock'], 0.001);
        $this->assertEqualsWithDelta(1.40, $row['last'], 0.0001);
        $this->assertEqualsWithDelta(1.20, $row['avg'], 0.0001);
        $this->assertEqualsWithDelta(16.7, $row['change'], 0.01);
        $this->assertSame(now()->subDays(2)->toDateString(), $row['last_date']->toDateString());
        $this->assertSame('Bag 25 kg', $row['bought_as']);
        $this->assertEqualsWithDelta(35, $row['bought_price'], 0.0001);

        $this->get($this->url(['q' => 'Zz cost']))->assertOk()
            ->assertSee('Zz cost rice')->assertSee('50 kg')->assertSee('1.40')->assertSee('1.20')->assertSee('+16.7%')
            ->assertSee('Bag 25 kg')->assertSee('35.00');
    }

    public function test_a_reversed_purchase_is_not_the_last_cost(): void
    {
        $rice = $this->food(['name' => 'Zz reversed rice']);
        $this->buy($rice, 1, 25, 10);
        $dear = $this->buy($rice, 1, 35, 2);
        app(StockPoster::class)->reverse($dear, $this->superAdmin(), 'Wrong price');

        $row = $this->row($rice);
        $this->assertEqualsWithDelta(1.00, $row['last'], 0.0001);
        $this->assertSame(now()->subDays(10)->toDateString(), $row['last_date']->toDateString());
    }

    public function test_an_item_never_bought_is_still_listed_without_made_up_prices(): void
    {
        $item = $this->food(['name' => 'Zz never bought']);

        $row = $this->row($item);
        $this->assertNull($row['last']);
        $this->assertNull($row['avg']);
        $this->assertNull($row['change']);
        $this->assertNull($row['bought_price']);
        $this->get($this->url(['q' => $item->name]))->assertOk()->assertSee('Not bought yet');
    }

    public function test_liquor_also_says_what_a_peg_costs(): void
    {
        $whisky = $this->liquor(['name' => 'Zz peg whisky']);   // millilitres, 30 and 60 ml pegs
        $this->entry('purchase', $whisky, 9000, 3, null, 'Main Store',
            ['qty_entered' => 1, 'unit' => 'purchase', 'unit_name' => 'Case of 12', 'unit_factor' => 9000, 'unit_price' => 180]);

        $row = $this->row($whisky);
        $this->assertSame('L', $row['unit']);
        $this->assertEqualsWithDelta(20.00, $row['avg'], 0.0001);
        $this->assertEquals([30 => 0.60, 60 => 1.20], $row['pegs']);
        $this->get($this->url(['q' => $whisky->name]))->assertOk()->assertSee('30 ml 0.60', false)->assertSee('60 ml 1.20', false);
    }

    public function test_it_can_be_narrowed_to_a_location_a_category_or_a_name(): void
    {
        $rice = $this->food(['name' => 'Zz narrow rice']);
        $whisky = $this->liquor(['name' => 'Zz narrow whisky']);
        $this->buy($rice, 1, 25, 1);

        $this->assertEqualsWithDelta(25000, $this->row($rice, ['location' => $this->loc('Main Store')->id])['stock'], 0.001);
        $this->assertEqualsWithDelta(0, $this->row($rice, ['location' => $this->loc('Bar')->id])['stock'], 0.001);

        $names = $this->get($this->url(['q' => 'Zz narrow', 'category' => $whisky->category_id]))->assertOk()
            ->viewData('data')['rows']->pluck('item.name')->all();
        $this->assertSame(['Zz narrow whisky'], $names);
        // the figures are of today: there is no month to pick
        $this->get($this->url())->assertOk()->assertDontSee('type="month"', false);
    }

    public function test_the_csv_carries_the_figures_a_dish_is_worked_out_from(): void
    {
        $rice = $this->food(['name' => 'Zz csv rice']);
        $this->buy($rice, 2, 25, 4);

        $csv = $this->get(route('admin.inventory.reports.export', ['report' => 'item_costs', 'q' => 'Zz csv']))->assertOk()->streamedContent();
        $lines = array_map('str_getcsv', array_values(array_filter(explode("\n", $csv))));
        $this->assertCount(2, $lines);
        $row = array_combine($lines[0], $lines[1]);
        $this->assertSame('Zz csv rice', $row['Item']);
        $this->assertSame('kg', $row['Unit']);
        $this->assertEquals(50, $row['In stock']);
        $this->assertEquals(1, $row['Last purchase cost per unit']);
        $this->assertEquals(1, $row['Average cost per unit']);
        $this->assertSame('Bag 25 kg', $row['Bought as']);
        $this->assertEquals(25, $row['Units in one']);
        $this->assertEquals(25, $row['Price of one']);
    }
}
