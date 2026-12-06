<?php

namespace Tests\Feature\Inventory;

use App\Models\InvAttachment;
use App\Models\InvDocument;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Services\Inventory\ReceiptStore;
use Illuminate\Http\UploadedFile;

/** Supplier bills / receipts attached to goods received, stored as private Cloudinary assets. */
class ReceiptUploadTest extends InventoryTestCase
{
    /** Records what would go to Cloudinary instead of uploading. */
    private object $cloud;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cloud = new class extends ReceiptStore {
            public array $pushed = [];
            public array $removed = [];
            public bool $fail = false;

            protected function push(UploadedFile $file, string $folder): array
            {
                if ($this->fail) {
                    throw new \RuntimeException('Cloudinary is down');
                }
                $this->pushed[] = ['name' => $file->getClientOriginalName(), 'folder' => $folder, 'type' => self::DELIVERY_TYPE];
                return ['public_id' => $folder . '/r' . count($this->pushed), 'resource_type' => str_ends_with($file->getClientOriginalName(), '.pdf') ? 'image' : 'image',
                    'format' => pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION), 'bytes' => $file->getSize()];
            }

            protected function remove(InvAttachment $a): void
            {
                $this->removed[] = $a->public_id;
            }

            public function signedUrl(InvAttachment $a, bool $download = false): string
            {
                return 'https://api.cloudinary.test/download?public_id=' . urlencode($a->public_id) . '&expires_at=' . (time() + self::LINK_SECONDS);
            }
        };
        $this->app->instance(ReceiptStore::class, $this->cloud);
    }

    private function po(): InvPurchaseOrder
    {
        $rice = $this->food();
        $po = InvPurchaseOrder::create([
            'number' => InvPurchaseOrder::nextNumber(), 'supplier_id' => InvSupplier::create(['name' => 'Fresh Foods'])->id,
            'location_id' => $this->loc('Main Store')->id, 'status' => 'draft', 'order_date' => now()->toDateString(), 'created_by' => $this->superAdmin()->id,
        ]);
        $po->lines()->create(['item_id' => $rice->id, 'qty_entered' => 1, 'unit' => 'purchase', 'unit_name' => 'Bag', 'unit_factor' => 25000,
            'qty' => 25000, 'unit_price' => 10, 'amount' => 10]);
        $po->recalculateTotal();
        $po->submit($this->superAdmin());
        return $po->fresh('lines');
    }

    private function receive(InvPurchaseOrder $po, array $files)
    {
        return $this->post(route('admin.inventory.purchase-orders.receive-store', $po), [
            'doc_date' => now()->toDateString(), 'bill_number' => 'B-77',
            'lines' => [$po->lines->first()->id => ['qty_entered' => 1, 'unit' => 'purchase']],
            'receipts' => $files,
        ]);
    }

    public function test_several_receipts_are_uploaded_privately_with_the_goods_received(): void
    {
        $this->actingAs($this->superAdmin());
        $po = $this->po();
        $this->get(route('admin.inventory.purchase-orders.receive', $po))->assertOk()->assertSee('enctype="multipart/form-data"', false)->assertSee('receipts[]', false);

        $this->receive($po, [UploadedFile::fake()->image('bill-page-1.jpg'), UploadedFile::fake()->create('bill.pdf', 200, 'application/pdf')])
            ->assertRedirect()->assertSessionHas('success');

        $grn = InvDocument::where('purchase_order_id', $po->id)->first();
        $this->assertSame(['bill-page-1.jpg', 'bill.pdf'], $grn->attachments->pluck('original_name')->all());
        $this->assertSame(['private', 'private'], array_column($this->cloud->pushed, 'type'));
        $this->assertStringContainsString('inventory-receipts', $this->cloud->pushed[0]['folder']);
    }

    public function test_a_receipt_opens_through_a_short_lived_signed_link_only(): void
    {
        $this->actingAs($this->superAdmin());
        $po = $this->po();
        $this->receive($po, [UploadedFile::fake()->image('bill.jpg')]);
        $att = InvAttachment::latest('id')->first();

        $page = $this->get(route('admin.inventory.entries.show', $att->document_id))->assertOk()->assertSee('bill.jpg');
        $this->assertStringNotContainsString('res.cloudinary.com', $page->getContent());
        $this->get(route('admin.inventory.purchases.attachments.show', [$att->document_id, $att]))
            ->assertRedirect()->assertRedirectContains('expires_at=');

        // staff without access to purchases can't open it
        $this->actingAs($this->staff(['inventory_stock.view']));
        $this->get(route('admin.inventory.purchases.attachments.show', [$att->document_id, $att]))->assertForbidden();
    }

    public function test_only_images_and_pdfs_up_to_10_mb_are_accepted(): void
    {
        $this->actingAs($this->superAdmin());
        $po = $this->po();
        $this->receive($po, [UploadedFile::fake()->create('virus.exe', 10)])->assertSessionHasErrors('receipts.0');
        $this->receive($po, [UploadedFile::fake()->create('huge.pdf', 11000, 'application/pdf')])->assertSessionHasErrors('receipts.0');
        $this->assertSame(0, InvDocument::where('purchase_order_id', $po->id)->count());
    }

    public function test_receipts_can_be_added_later_and_removed(): void
    {
        $this->actingAs($this->superAdmin());
        $po = $this->po();
        $this->receive($po, []);
        $grn = InvDocument::where('purchase_order_id', $po->id)->first();

        $this->post(route('admin.inventory.purchases.attachments.store', $grn), ['receipts' => [UploadedFile::fake()->image('late.png')]])->assertRedirect();
        $att = $grn->attachments()->first();
        $this->assertSame('late.png', $att->original_name);

        $this->delete(route('admin.inventory.purchases.attachments.destroy', [$grn, $att]))->assertRedirect();
        $this->assertSame(0, $grn->attachments()->count());
        $this->assertSame([$att->public_id], $this->cloud->removed);
    }

    public function test_a_failed_upload_does_not_undo_the_goods_received(): void
    {
        $this->actingAs($this->superAdmin());
        $this->cloud->fail = true;
        $po = $this->po();

        $this->receive($po, [UploadedFile::fake()->image('bill.jpg')])->assertRedirect()->assertSessionHas('error');
        $this->assertSame('posted', InvDocument::where('purchase_order_id', $po->id)->first()->status);
        $this->assertSame(0, InvAttachment::count());
    }

    public function test_the_receive_form_starts_with_the_pending_quantity_and_the_ordered_price(): void
    {
        $this->actingAs($this->superAdmin());
        $po = $this->po();
        $line = $po->lines->first();
        $line->update(['discount_pct' => 10]);

        $html = $this->get(route('admin.inventory.purchase-orders.receive', $po))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="lines\\[' . $line->id . '\\]\\[arrived\\]" value="1"/', $html);
        $this->assertMatchesRegularExpression('/name="lines\\[' . $line->id . '\\]\\[unit_price\\]" value="9.00"/', $html);   // 10 less 10%
    }

    public function test_a_direct_purchase_takes_receipts_too(): void
    {
        $this->actingAs($this->superAdmin());
        $rice = $this->food();
        $this->get(route('admin.inventory.purchases.create', ['type' => 'purchase']))->assertOk()->assertSee('receipts[]', false);
        $this->post(route('admin.inventory.purchases.store'), [
            'type' => 'purchase', 'doc_date' => now()->toDateString(), 'to_location_id' => $this->loc('Main Store')->id,
            'supplier_id' => InvSupplier::create(['name' => 'Market'])->id,
            'lines' => [['item_id' => $rice->id, 'qty_entered' => 1, 'unit' => 'purchase', 'unit_price' => 10]],
            'receipts' => [UploadedFile::fake()->image('market-bill.jpg')],
        ])->assertRedirect();

        $this->assertSame('market-bill.jpg', InvDocument::where('type', 'purchase')->latest('id')->first()->attachments()->value('original_name'));
    }

    public function test_deleting_a_draft_purchase_removes_its_files(): void
    {
        $this->actingAs($this->superAdmin());
        $rice = $this->food();
        $this->post(route('admin.inventory.purchases.store'), [
            'type' => 'purchase', 'doc_date' => now()->toDateString(), 'to_location_id' => $this->loc('Main Store')->id,
            'supplier_id' => InvSupplier::create(['name' => 'Market'])->id,
            'lines' => [['item_id' => $rice->id, 'qty_entered' => 1, 'unit' => 'purchase', 'unit_price' => 10]],
            'receipts' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ]);
        $doc = InvDocument::where('type', 'purchase')->latest('id')->first();
        $ids = $doc->attachments()->pluck('public_id')->all();

        $this->delete(route('admin.inventory.purchases.destroy', $doc))->assertRedirect();
        $this->assertSame($ids, $this->cloud->removed);
    }
}
