<?php

namespace Tests\Feature\Inventory;

use App\Models\InvDocument;
use App\Models\InvPurchaseOrder;
use App\Models\User;
use App\Services\Inventory\BulkItemUpload;
use App\Services\Inventory\ImportException;
use App\Support\Permissions;
use Illuminate\Http\UploadedFile;

/**
 * A limited person orders and enters stock only for their own departments. With one department it is filled in
 * for them; with several they choose.
 */
class DepartmentLimitWriteTest extends DepartmentLimitTestCase
{
    private function signIn(array $departments): User
    {
        $all = array_values(array_filter(Permissions::all(), fn ($p) => str_starts_with($p, 'inventory_') && !in_array($p, [self::TICK, 'inventory_stock.negative'], true)));
        $user = $this->limited($departments, $all);
        $this->actingAs($user);

        return $user;
    }

    private function line(string $item, ?string $department = null): array
    {
        return ['item_id' => $this->thing($item)->id, 'qty_entered' => 2, 'unit' => 'count', 'unit_price' => 100]
            + ($department ? ['department_id' => $this->loc($department)->id] : []);
    }

    private function orderForm(array $lines, string $deliverTo = 'Main Store')
    {
        return $this->post(route('admin.inventory.purchase-orders.store'), [
            'supplier_id' => $this->supplier()->id, 'location_id' => $this->loc($deliverTo)->id,
            'order_date' => now()->toDateString(), 'lines' => $lines,
        ]);
    }

    private function enter(string $group, string $type, ?string $from, ?string $to, array $lines)
    {
        return $this->post(route("admin.inventory.{$group}.store"), array_filter([
            'type' => $type, 'doc_date' => now()->toDateString(), 'reason' => in_array($type, ['wastage', 'complimentary'], true) ? 'spoiled' : null,
            'from_location_id' => $from ? $this->loc($from)->id : null, 'to_location_id' => $to ? $this->loc($to)->id : null,
            'supplier_id' => $type === 'purchase' ? $this->supplier()->id : null, 'lines' => $lines,
        ]));
    }

    private function lastOrder(): InvPurchaseOrder
    {
        return InvPurchaseOrder::with('lines')->latest('id')->firstOrFail();
    }

    private function lastEntry(string $type): ?InvDocument
    {
        return InvDocument::with('lines')->where('type', $type)->latest('id')->first();
    }

    public function test_with_one_department_the_order_is_for_it_without_asking(): void
    {
        $this->signIn(['Kitchen']);

        $this->orderForm([$this->line('Flour')])->assertSessionHasNoErrors();

        $this->assertSame([$this->loc('Kitchen')->id], $this->lastOrder()->lines->pluck('department_id')->all());
    }

    public function test_with_several_departments_one_must_be_chosen(): void
    {
        $this->signIn(['Kitchen', 'Bar']);
        $before = InvPurchaseOrder::count();

        $this->orderForm([$this->line('Flour')])->assertSessionHasErrors('lines.0.department_id');
        $this->assertSame($before, InvPurchaseOrder::count());

        $this->orderForm([$this->line('Flour', 'Bar'), $this->line('Sugar', 'Kitchen')])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([$this->loc('Bar')->id, $this->loc('Kitchen')->id], $this->lastOrder()->lines->pluck('department_id')->all());
    }

    public function test_nothing_can_be_ordered_for_or_delivered_to_another_department(): void
    {
        $this->signIn(['Kitchen']);
        $before = InvPurchaseOrder::count();

        $this->orderForm([$this->line('Flour', 'Bar')])->assertSessionHasErrors('lines.0.department_id');
        $this->orderForm([$this->line('Flour', 'Kitchen')], 'Bar')->assertSessionHasErrors('location_id');
        $this->assertSame($before, InvPurchaseOrder::count());
    }

    public function test_an_order_of_their_own_cannot_be_changed_into_anothers(): void
    {
        $mine = $this->order(['Kitchen' => ['Flour', 100]], 'Main Store', 'draft');
        $this->signIn(['Kitchen']);

        $this->put(route('admin.inventory.purchase-orders.update', $mine), [
            'supplier_id' => $mine->supplier_id, 'location_id' => $mine->location_id, 'order_date' => now()->toDateString(),
            'lines' => [$this->line('Flour', 'Bar')],
        ])->assertSessionHasErrors('lines.0.department_id');

        $this->assertSame([$this->loc('Kitchen')->id], $mine->lines()->pluck('department_id')->all());
    }

    public function test_a_direct_purchase_follows_the_same_rule(): void
    {
        $this->signIn(['Kitchen']);

        $this->enter('purchases', 'purchase', null, 'Main Store', [$this->line('Flour')])->assertSessionHasNoErrors();
        $this->assertSame([$this->loc('Kitchen')->id], $this->lastEntry('purchase')->lines->pluck('department_id')->all());

        $this->enter('purchases', 'purchase', null, 'Main Store', [$this->line('Flour', 'Bar')])->assertSessionHasErrors('lines.0.department_id');
    }

    public function test_issues_run_between_a_store_and_their_own_department(): void
    {
        $this->signIn(['Kitchen']);

        $this->enter('issues', 'issue', 'Main Store', null, [$this->line('Flour')])->assertSessionHasNoErrors();
        $this->assertSame($this->loc('Kitchen')->id, $this->lastEntry('issue')->to_location_id);

        $this->enter('issues', 'transfer', 'Kitchen', 'Main Store', [$this->line('Flour')])->assertSessionHasNoErrors();

        $this->enter('issues', 'issue', 'Main Store', 'Bar', [$this->line('Flour')])->assertSessionHasErrors('to_location_id');
        $this->enter('issues', 'transfer', 'Bar', 'Kitchen', [$this->line('Flour')])->assertSessionHasErrors('from_location_id');
    }

    public function test_wastage_is_only_at_their_own_department(): void
    {
        $this->signIn(['Kitchen']);

        $this->enter('wastage', 'wastage', null, null, [$this->line('Flour')])->assertSessionHasNoErrors();
        $this->assertSame($this->loc('Kitchen')->id, $this->lastEntry('wastage')->from_location_id);

        $this->enter('wastage', 'wastage', 'Bar', null, [$this->line('Flour')])->assertSessionHasErrors('from_location_id');
        $this->enter('wastage', 'wastage', 'Main Store', null, [$this->line('Flour')])->assertSessionHasErrors('from_location_id');
    }

    public function test_a_count_is_only_of_their_own_department(): void
    {
        $this->posted($this->draft('opening', null, 'Bar', ['Lemons' => null]));
        $this->signIn(['Kitchen']);

        $this->post(route('admin.inventory.counts.store'), ['location_id' => $this->loc('Bar')->id, 'doc_date' => now()->toDateString(), 'scope' => 'all'])
            ->assertSessionHasErrors('location_id');
        $this->put(route('admin.inventory.bar-sheet.update', [$this->loc('Bar')->id, now()->toDateString()]), ['lines' => []])->assertForbidden();
    }

    public function test_a_person_with_no_department_cannot_enter_anything(): void
    {
        $this->signIn([]);

        $this->orderForm([$this->line('Flour')])->assertSessionHasErrors('lines');
        $this->enter('wastage', 'wastage', 'Kitchen', null, [$this->line('Flour')])->assertSessionHasErrors('lines');
    }

    public function test_receiving_a_shared_order_takes_only_their_lines_and_cannot_close_it(): void
    {
        $shared = $this->order(['Kitchen' => ['Flour', 100], 'Bar' => ['Lemons', 200]]);
        [$mine, $theirs] = [$shared->lines[0], $shared->lines[1]];
        $this->signIn(['Kitchen']);

        $this->get(route('admin.inventory.purchase-orders.receive', $shared))->assertOk()->assertSee('Flour')->assertDontSee('Lemons');

        $this->post(route('admin.inventory.purchase-orders.receive-store', $shared), [
            'doc_date' => now()->toDateString(), 'close_short' => 1,
            'lines' => [$mine->id => ['arrived' => 4, 'unit' => 'count'], $theirs->id => ['arrived' => 10, 'unit' => 'count']],
        ])->assertSessionHasNoErrors();

        $this->assertSame(4000.0, (float) $mine->fresh()->received_qty);
        $this->assertSame(0.0, (float) $theirs->fresh()->received_qty);
        $this->assertSame('partial', $shared->fresh()->status);
    }

    public function test_the_forms_offer_only_their_departments(): void
    {
        $this->signIn(['Kitchen']);

        $po = $this->get(route('admin.inventory.purchase-orders.create'))->assertOk();
        $this->assertSame([$this->loc('Kitchen')->id], $po->viewData('departments')->pluck('id')->all());
        $this->assertNotContains($this->loc('Bar')->id, $po->viewData('locations')->pluck('id')->all());
        $po->assertDontSee('>Store</option>', false);

        $issue = $this->get(route('admin.inventory.issues.create', ['type' => 'issue']))->assertOk();
        $this->assertNotContains($this->loc('Bar')->id, $issue->viewData('toLocations')->pluck('id')->all());
        $this->assertSame($this->loc('Kitchen')->id, (int) $issue->viewData('doc')->to_location_id);

        $waste = $this->get(route('admin.inventory.wastage.create', ['type' => 'wastage', 'from' => $this->loc('Bar')->id]))->assertOk();
        $this->assertSame([$this->loc('Kitchen')->id], $waste->viewData('fromLocations')->pluck('id')->all());
        $this->assertSame($this->loc('Kitchen')->id, (int) $waste->viewData('doc')->from_location_id);
    }

    public function test_a_shortage_in_the_store_does_not_say_how_much_it_holds(): void
    {
        $this->posted($this->draft('opening', null, 'Main Store', ['Flour' => null]));
        $this->signIn(['Kitchen']);

        $this->post(route('admin.inventory.issues.store'), [
            'type' => 'issue', 'doc_date' => now()->toDateString(), 'from_location_id' => $this->loc('Main Store')->id,
            'to_location_id' => $this->loc('Kitchen')->id, 'action' => 'post',
            'lines' => [['item_id' => $this->thing('Flour')->id, 'qty_entered' => 50, 'unit' => 'count']],
        ])->assertSessionHas('error');

        $this->assertStringContainsString('Flour', session('error'));
        $this->assertStringNotContainsString('available', session('error'));
        $this->assertStringNotContainsString('5 kg', session('error'));
    }

    public function test_importing_stock_into_another_department_is_refused(): void
    {
        $this->signIn(['Kitchen']);
        $csv = "name,sku,category,category_group,base_unit,stock,unit_cost,location\n"
            . "Imported rice,IMP-1,Dry goods,food,g,5,2,Bar\n";

        $this->post(route('admin.inventory.items.import-store'), [
            'date' => now()->toDateString(), 'file' => UploadedFile::fake()->createWithContent('items.csv', $csv),
        ]);

        $this->assertStringContainsString('your own departments', json_encode(session()->all()));
        $this->assertDatabaseMissing('inv_items', ['name' => 'Imported rice']);
    }

    public function test_a_bulk_upload_cannot_bring_goods_into_another_department(): void
    {
        $this->signIn(['Kitchen']);
        $items = [['include' => 1, 'name' => 'Bulk rice', 'category' => 'Dry goods', 'category_group' => 'food', 'base_unit' => 'g',
            'bought_in' => 'sack', 'bought_in_size' => 1000, 'counted_in' => 'kg', 'counted_in_size' => 1000, 'location' => 'Bar']];
        $buys = [['item' => 'Bulk rice', 'row' => 2, 'date' => now()->toDateString(), 'qty' => 1, 'price_usd' => 5, 'price_fc' => 5,
            'supplier' => 'Fresh Foods', 'location' => 'Bar', 'rate' => null]];

        try {
            app(BulkItemUpload::class)->import($items, $buys, true, auth()->user(), 'book.xlsx');
            $this->fail('The upload should have been refused.');
        } catch (ImportException $e) {
            $this->assertStringContainsString('your own departments', implode(' ', $e->errors));
        }
        $this->assertDatabaseMissing('inv_items', ['name' => 'Bulk rice']);
    }

    public function test_someone_not_limited_can_still_order_for_the_store_and_any_department(): void
    {
        $this->actingAs($this->superAdmin());

        $this->orderForm([$this->line('Flour'), $this->line('Lemons', 'Bar')])->assertSessionHasNoErrors();

        $this->assertSame([null, $this->loc('Bar')->id], $this->lastOrder()->lines->pluck('department_id')->all());
    }

    public function test_a_draft_cannot_be_moved_to_another_department_by_naming_another_type(): void
    {
        $this->signIn(['Kitchen']);
        $this->enter('purchases', 'purchase', null, 'Kitchen', [$this->line('Flour')])->assertSessionHasNoErrors();
        $draft = $this->lastEntry('purchase');

        $this->put(route('admin.inventory.purchases.update', $draft), [
            'type' => 'purchase_return', 'doc_date' => now()->toDateString(), 'from_location_id' => $this->loc('Kitchen')->id,
            'supplier_id' => $this->supplier()->id, 'lines' => [$this->line('Flour', 'Bar')],
        ]);

        $after = $draft->fresh('lines');
        $this->assertSame($this->loc('Kitchen')->id, $after->to_location_id);
        $this->assertNotContains($this->loc('Bar')->id, $after->lines->pluck('department_id')->all());
    }

    public function test_a_bulk_upload_is_not_skipped_because_another_department_bought_the_same(): void
    {
        $upload = function (string $at, User $by) {
            $items = [['include' => 1, 'name' => 'Bulk rice', 'category' => 'Dry goods', 'category_group' => 'food', 'base_unit' => 'g',
                'bought_in' => 'sack', 'bought_in_size' => 1000, 'counted_in' => 'kg', 'counted_in_size' => 1000, 'location' => $at]];
            $buys = [['item' => 'Bulk rice', 'row' => 2, 'date' => now()->toDateString(), 'qty' => 1, 'price_usd' => 5, 'price_fc' => 5,
                'supplier' => 'Fresh Foods', 'location' => $at, 'rate' => null]];
            $done = app(BulkItemUpload::class)->import($items, $buys, true, $by, 'book.xlsx');

            return [$done['lines'], $done['skipped']];
        };
        $this->assertSame([1, 0], $upload('Kitchen', $this->superAdmin()));
        // The bar uses it too, or they could not see the item at all.
        \App\Models\InvItem::where('name', 'Bulk rice')->firstOrFail()->departments()->sync([$this->loc('Bar')->id]);
        $cook = $this->signIn(['Bar']);

        $this->assertSame([1, 0], $upload('Bar', $cook));
        $this->assertSame([0, 1], $upload('Bar', $cook));
    }
}
