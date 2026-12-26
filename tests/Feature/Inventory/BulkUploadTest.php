<?php

namespace Tests\Feature\Inventory;

use App\Models\InvDocument;
use App\Models\InvItem;
use App\Models\InvSupplier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class BulkUploadTest extends InventoryTestCase
{
    /** A minimal .xlsx: sheet name => rows of cells. */
    private function xlsx(array $sheets): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'bulk') . '.xlsx';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        $names = $rels = '';
        $i = 0;
        foreach ($sheets as $name => $rows) {
            $i++;
            $xml = '';
            foreach ($rows as $r => $cells) {
                $xml .= '<row r="' . ($r + 1) . '">';
                foreach (array_values($cells) as $c => $v) {
                    $xml .= '<c r="' . chr(65 + $c) . ($r + 1) . '" t="inlineStr"><is><t>' . htmlspecialchars((string) $v, ENT_XML1) . '</t></is></c>';
                }
                $xml .= '</row>';
            }
            $zip->addFromString("xl/worksheets/sheet{$i}.xml", '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $xml . '</sheetData></worksheet>');
            $names .= '<sheet name="' . $name . '" sheetId="' . $i . '" r:id="r' . $i . '"/>';
            $rels .= '<Relationship Id="r' . $i . '" Target="worksheets/sheet' . $i . '.xml"/>';
        }
        $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $names . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>');
        $zip->close();

        return new UploadedFile($path, 'stock.xlsx', null, null, true);
    }

    private function file(string $tag): UploadedFile
    {
        $head = ['name', 'sku', 'category', 'category_group', 'base_unit', 'bought_in', 'bought_in_size', 'counted_in', 'counted_in_size', 'supplier', 'location', 'to_check'];
        $buy = ['item', 'date', 'supplier', 'location', 'qty', 'price_fc', 'rate', 'price_usd'];

        return $this->xlsx([
            'Restaurant' => [$head,
                ["Sugar {$tag}", '', "Zzqsweet {$tag}", 'food', 'g', 'Bag 5 kg', 5000, 'Bag 5 kg', 5000, "Grain {$tag}", 'Main Store', ''],
                ["Salt {$tag}", '', "Zzqsweet {$tag}", 'food', '', '', '', '', '', '', 'Main Store', 'No size in the name'],
            ],
            'Purchases' => [$buy,
                ["Sugar {$tag}", now()->subDays(3)->toDateString(), "Grain {$tag}", 'Main Store', 2, 17250, 2300, 7.5],
                ["Sugar {$tag}", now()->subDays(1)->toDateString(), "Grain {$tag}", 'Main Store', 1, 18400, 2300, 8],
            ],
            'Suppliers' => [['name', 'pays_in'], ["Grain {$tag}", 'CDF'], ["Listed only {$tag}", 'USD']],
        ]);
    }

    /** Upload the file and return the preview token. */
    private function upload(UploadedFile $file): string
    {
        $location = $this->post(route('admin.bulk-upload.read'), ['file' => $file])->assertRedirect()->headers->get('Location');

        return Str::afterLast($location, '/');
    }

    private function rows(array $over = []): string
    {
        $tag = 'zq';
        $sugar = ['i' => 0, 'include' => true, 'sku' => '', 'category' => "Zzqsweet {$tag}", 'category_group' => 'food', 'base_unit' => 'g',
            'bought_in' => 'Bag 5 kg', 'bought_in_size' => '5000', 'counted_in' => 'Bag 5 kg', 'counted_in_size' => '5000', 'supplier' => "Grain {$tag}", 'location' => 'Main Store'];
        $salt = array_merge($sugar, ['i' => 1, 'base_unit' => 'g', 'bought_in' => 'kg', 'bought_in_size' => '1000', 'counted_in' => 'kg', 'counted_in_size' => '1000', 'supplier' => ''], $over);

        return json_encode([$sugar, $salt]);
    }

    public function test_upload_previews_then_imports_items_with_skus_and_purchases_once(): void
    {
        $this->actingAs($this->superAdmin());
        $token = $this->upload($this->file('zq'));
        $this->get(route('admin.bulk-upload.preview', $token))->assertOk()
            ->assertSee('Sugar zq')->assertSee('No size in the name')->assertSee('ZZQ-0001')->assertSee('Record the 2 purchases');
        $this->assertSame(0, InvItem::where('name', 'Sugar zq')->count());

        $this->post(route('admin.bulk-upload.store', $token), ['items' => $this->rows(), 'purchases' => 1])
            ->assertRedirect(route('admin.bulk-upload.inventory'))->assertSessionHas('success');

        $sugar = InvItem::where('name', 'Sugar zq')->firstOrFail();
        $this->assertSame('ZZQ-0001', $sugar->sku);
        $this->assertSame('ZZQ-0002', InvItem::where('name', 'Salt zq')->value('sku'));
        $this->assertSame(15000.0, $sugar->totalQty());
        $this->assertEqualsWithDelta(8 / 5000, $sugar->last_cost, 0.000001);
        $supplier = InvSupplier::where('name', 'Grain zq')->firstOrFail();
        $this->assertSame('CDF', $supplier->currency);
        $this->assertSame(2, InvDocument::where('supplier_id', $supplier->id)->where('status', 'posted')->count());

        // A name on the suppliers sheet is saved even with no items of its own.
        $this->assertSame(1, InvSupplier::where('name', 'Listed only zq')->count());

        // The same file again adds no items and no stock.
        $token = $this->upload($this->file('zq'));
        $this->post(route('admin.bulk-upload.store', $token), ['items' => $this->rows(), 'purchases' => 1])->assertSessionHas('success');
        $this->assertSame(15000.0, $sugar->fresh()->totalQty());
        $this->assertSame(1, InvItem::where('name', 'Sugar zq')->count());
    }

    public function test_missing_information_imports_nothing(): void
    {
        $this->actingAs($this->superAdmin());
        $token = $this->upload($this->file('zq'));
        $this->post(route('admin.bulk-upload.store', $token), ['items' => $this->rows(['base_unit' => '']), 'purchases' => 1])
            ->assertRedirect(route('admin.bulk-upload.preview', $token))->assertSessionHas('bulk_errors');
        $this->assertSame(0, InvItem::where('name', 'like', '% zq')->count());
    }

    public function test_permissions(): void
    {
        $this->actingAs($this->staff())->get(route('admin.bulk-upload.index'))->assertForbidden();
        $this->actingAs($this->staff(['bulk_upload.view']))->get(route('admin.bulk-upload.inventory'))->assertOk();
        $this->actingAs($this->staff(['bulk_upload.view']))->post(route('admin.bulk-upload.read'), ['file' => $this->file('zq')])->assertForbidden();

        // May upload, but not add items: told so, nothing saved.
        $this->actingAs($this->staff(['bulk_upload.view', 'bulk_upload.create']));
        $token = $this->upload($this->file('zq'));
        $this->post(route('admin.bulk-upload.store', $token), ['items' => $this->rows()])->assertSessionHas('bulk_errors');
        $this->assertSame(0, InvItem::where('name', 'like', '% zq')->count());
    }

    public function test_supplier_can_be_added_from_the_picker(): void
    {
        $this->actingAs($this->superAdmin());
        $id = $this->postJson(route('admin.inventory.suppliers.store'), ['name' => '  Newlys   zq '])->assertCreated()->assertJsonPath('name', 'Newlys zq')->json('id');
        $this->postJson(route('admin.inventory.suppliers.store'), ['name' => 'NEWLYS ZQ'])->assertOk()->assertJsonPath('id', $id);
        $this->get(route('admin.inventory.purchase-orders.create'))->assertOk()->assertSee('data-supplier-picker', false)->assertSee('data-add-url', false);
    }
}
