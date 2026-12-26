<?php

namespace Tests\Feature\Inventory;

use App\Models\InvBalance;
use App\Models\InvCategory;
use App\Models\InvDocument;
use App\Models\InvItem;
use App\Models\InvLocation;
use App\Models\InvSupplier;
use App\Services\Inventory\ImportException;
use App\Services\Inventory\ItemImporter;
use App\Services\Inventory\SupplierImporter;
use Illuminate\Http\UploadedFile;

/**
 * Importing items and suppliers from CSV. Item rows may carry opening stock and a location:
 * a location is matched by name (case and spaces ignored) and created once when new.
 */
class ImportTest extends InventoryTestCase
{
    private function csv(string $text): string
    {
        $path = tempnam(sys_get_temp_dir(), 'imp') . '.csv';
        file_put_contents($path, $text);
        return $path;
    }

    private const HEAD = "name,sku,category,base_unit,count_unit,count_unit_size,purchase_unit,purchase_unit_size,reorder_level,par_level,supplier,opening_qty,unit_cost,location\n";

    public function test_items_with_opening_stock_and_locations(): void
    {
        $food = InvCategory::where('group', 'food')->first();
        $path = $this->csv(self::HEAD
            . "Sugar,SUG-1," . strtoupper($food->name) . ",g,kg,1000,Bag 50 kg,50000,5,20,Sweet Co,12,1.5,  main   store \n"
            . "Sugar,SUG-1,,,,,,,,,,3,1.5,Pool Bar\n"
            . "Tonic water,TON-1,Mixers,pcs,,,Crate of 24,24,,,Sweet Co,48,0.8,pool bar\n"
            . "Napkins,,Housekeeping supplies,pcs,,,,,,,,,,\n");

        $result = app(ItemImporter::class)->import($path, $this->superAdmin(), now()->toDateString());

        $this->assertSame(3, $result['created']);
        $sugar = InvItem::where('sku', 'SUG-1')->firstOrFail();
        $this->assertSame($food->id, $sugar->category_id);
        $this->assertSame('g', $sugar->base_unit);
        $this->assertEqualsWithDelta(1000, $sugar->count_unit_factor, 0.001);
        $this->assertSame('Sweet Co', $sugar->supplier->name);
        $this->assertSame(1, InvSupplier::where('name', 'Sweet Co')->count());

        // "pool bar" and "Pool Bar" are one new location, a bar; " main   store " is the existing Main Store.
        $this->assertSame(1, InvLocation::whereRaw('LOWER(name) = ?', ['pool bar'])->count());
        $pool = InvLocation::where('name', 'Pool Bar')->firstOrFail();
        $this->assertSame('bar', $pool->type);
        $this->assertSame(['Pool Bar'], $result['locations']);

        // Opening stock in the count unit (kg), cost per count unit.
        $this->assertEqualsWithDelta(12000, InvBalance::where('item_id', $sugar->id)->where('location_id', $this->loc('Main Store')->id)->value('qty'), 0.001);
        $this->assertEqualsWithDelta(3000, InvBalance::where('item_id', $sugar->id)->where('location_id', $pool->id)->value('qty'), 0.001);
        $this->assertEqualsWithDelta(0.0015, $sugar->fresh()->avg_cost, 0.000001);
        $tonic = InvItem::where('sku', 'TON-1')->first();
        $this->assertEqualsWithDelta(48, InvBalance::where('item_id', $tonic->id)->where('location_id', $pool->id)->value('qty'), 0.001);
        $this->assertSame('Mixers', $tonic->category->name);              // new category
        $this->assertCount(2, $result['entries']);                         // one opening entry per location
        $this->assertSame(2, InvDocument::where('type', 'opening')->where('status', 'posted')->whereIn('number', $result['entries'])->count());
    }

    public function test_existing_items_are_not_duplicated_or_restocked(): void
    {
        $rice = $this->food(['sku' => 'RICE-1']);
        $this->entry('opening', $rice, 5000, 0, null, 'Main Store');
        $path = $this->csv(self::HEAD
            . "Something else,rice-1,Food,g,,,,,,,,10,1,Main Store\n"      // same SKU (case ignored)
            . "basmati RICE,,Food,g,,,,,,,,10,1,Kitchen\n");               // same name, no stock at Kitchen yet

        $result = app(ItemImporter::class)->import($path, $this->superAdmin(), now()->toDateString());

        $this->assertSame(0, $result['created']);
        $this->assertSame(1, InvItem::where('name', 'Basmati rice')->count());
        $this->assertEqualsWithDelta(5000, InvBalance::where('item_id', $rice->id)->where('location_id', $this->loc('Main Store')->id)->value('qty'), 0.001);
        // 10 in the count unit (kg) = 10000 g.
        $this->assertEqualsWithDelta(10000, InvBalance::where('item_id', $rice->id)->where('location_id', $this->loc('Kitchen')->id)->value('qty'), 0.001);
        $this->assertNotEmpty($result['skipped']);
    }

    public function test_a_bad_file_imports_nothing(): void
    {
        $before = InvItem::count();
        $path = $this->csv(self::HEAD
            . "Good item,,Food,g,,,,,,,,,,\n"
            . ",,Food,g,,,,,,,,,,\n"
            . "Bad unit,,Food,gallon,,,,,,,,,,\n"
            . "No cost,,Food,g,,,,,,,,5,,Main Store\n");
        try {
            app(ItemImporter::class)->import($path, $this->superAdmin(), now()->toDateString());
            $this->fail('Expected an import error.');
        } catch (ImportException $e) {
            $text = implode("\n", $e->errors);
            $this->assertStringContainsString('Row 3', $text);
            $this->assertStringContainsString('Row 4', $text);
            $this->assertStringContainsString('Row 5', $text);
        }
        $this->assertSame($before, InvItem::count());
    }

    public function test_switched_off_location_is_refused_not_duplicated(): void
    {
        InvLocation::create(['name' => 'Old Bar', 'type' => 'bar', 'is_active' => false, 'sort_order' => 99]);
        $path = $this->csv(self::HEAD . "Lime,,Food,pcs,,,,,,,,10,0.1,OLD BAR\n");
        $this->expectException(ImportException::class);
        try {
            app(ItemImporter::class)->import($path, $this->superAdmin(), now()->toDateString());
        } finally {
            $this->assertSame(1, InvLocation::whereRaw('LOWER(name) = ?', ['old bar'])->count());
        }
    }

    public function test_suppliers_import_skips_duplicates(): void
    {
        InvSupplier::create(['name' => 'Grain Co']);
        $path = $this->csv("name,contact_person,phone,email,tax_number,currency,address,notes\n"
            . "grain co,,,,,,,\n"
            . "Fresh Farms,Marie,0990,orders@fresh.test,A123,cdf,Kinshasa,Veg\n"
            . "FRESH FARMS,,,,,,,\n");

        $result = app(SupplierImporter::class)->import($path);

        $this->assertSame(1, $result['created']);
        $this->assertCount(2, $result['skipped']);
        $s = InvSupplier::where('name', 'Fresh Farms')->firstOrFail();
        $this->assertSame('A123', $s->pan_number);
        $this->assertSame('CDF', $s->currency);
        $this->assertSame(1, InvSupplier::whereRaw('LOWER(name) = ?', ['grain co'])->count());
    }

    public function test_pages_template_and_upload(): void
    {
        $this->actingAs($this->superAdmin());
        $this->get(route('admin.inventory.items.import'))->assertOk()->assertSee('Import items');
        $this->get(route('admin.inventory.suppliers.import'))->assertOk()->assertSee('Import suppliers');
        $tpl = $this->get(route('admin.inventory.items.import-template'))->assertOk()->streamedContent();
        $this->assertStringContainsString('opening_qty', $tpl);
        $this->assertStringContainsString('location', $tpl);

        $file = UploadedFile::fake()->createWithContent('items.csv', self::HEAD . "Paprika,PAP-9,Food,g,,,,,,,,,,\n");
        $this->post(route('admin.inventory.items.import-store'), ['file' => $file, 'date' => now()->toDateString()])
            ->assertRedirect(route('admin.inventory.items.index'));
        $this->assertTrue(InvItem::where('sku', 'PAP-9')->exists());

        $file = UploadedFile::fake()->createWithContent('suppliers.csv', "name\nSpice Hub\n");
        $this->post(route('admin.inventory.suppliers.import-store'), ['file' => $file])->assertRedirect(route('admin.inventory.suppliers.index'));
        $this->assertTrue(InvSupplier::where('name', 'Spice Hub')->exists());
    }

    public function test_staff_needs_setup_rights_for_stock_and_new_locations(): void
    {
        $staff = $this->staff(['inventory_items.view', 'inventory_items.create']);
        $this->actingAs($staff);
        $file = UploadedFile::fake()->createWithContent('items.csv', self::HEAD . "Salt,,Food,g,,,,,,,,10,1,Main Store\n");
        $this->post(route('admin.inventory.items.import-store'), ['file' => $file, 'date' => now()->toDateString()])
            ->assertRedirect()->assertSessionHas('import_errors');
        $this->assertFalse(InvItem::where('name', 'Salt')->exists());

        $this->actingAs($this->staff(['inventory_items.view']));
        $this->get(route('admin.inventory.items.import'))->assertForbidden();
    }
}
