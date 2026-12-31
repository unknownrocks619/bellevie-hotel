<?php

namespace Tests\Feature\Engineering;

use App\Models\Eng\Asset;
use App\Models\Eng\Job;
use App\Models\InvBalance;
use App\Models\InvCategory;
use App\Models\InvDocument;
use App\Models\InvItem;
use App\Models\InvLocation;
use App\Models\InvMovement;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Models\Sheet\Building;
use App\Models\Sheet\Room;
use App\Models\User;
use App\Services\Engineering\EngineeringException;
use App\Services\Engineering\Jobs;
use App\Services\Engineering\Stock;
use App\Services\Inventory\PurchaseReceiver;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockPoster;
use App\Services\Inventory\UsageForecast;
use App\Services\TwoFactor;
use Illuminate\Support\Carbon;
use Tests\Feature\Inventory\InventoryTestCase;

/** Engineering's link with purchasing and stock: one record per piece, "Needs details", and putting a piece into use. */
class EngineeringStockTest extends InventoryTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-30 09:00:00');
        $this->admin = $this->superAdmin();
        $this->setting('inventory_po_approval_limit', '1000000');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function as(User $u): static
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function item(array $attrs = []): InvItem
    {
        return InvItem::create($attrs + [
            'category_id' => InvCategory::value('id'), 'name' => 'Fan motor ' . uniqid(), 'base_unit' => 'pcs',
            'purchase_unit_factor' => 1, 'count_unit_factor' => 1, 'keeps_record' => true, 'is_active' => true,
        ]);
    }

    /** An ordered purchase order of $qty $unit of $item at 85 each, delivered to $to, "for" $for. */
    private function order(InvItem $item, float $qty, string $to = 'Main Store', ?string $for = 'Engineering', array $line = [], string $unit = 'base'): InvPurchaseOrder
    {
        $po = InvPurchaseOrder::create([
            'number' => InvPurchaseOrder::nextNumber(), 'supplier_id' => InvSupplier::create(['name' => 'Sample Cooling ' . uniqid()])->id,
            'location_id' => $this->loc($to)->id, 'status' => 'ordered', 'order_date' => now()->toDateString(), 'created_by' => $this->admin->id,
        ]);
        $po->lines()->create($line + [
            'item_id' => $item->id, 'department_id' => $for ? $this->loc($for)->id : null, 'qty_entered' => $qty, 'unit' => $unit,
            'unit_name' => $item->unitLabel($unit), 'unit_factor' => $item->unitFactor($unit), 'qty' => $item->toBase($qty, $unit),
            'unit_price' => 85, 'amount' => $qty * 85, 'eng_make' => 'Frostline', 'eng_model' => 'FM-S12', 'eng_warranty_months' => 24,
        ]);
        $po->recalculateTotal();

        return $po->fresh('lines');
    }

    private function receive(InvPurchaseOrder $po, ?float $qty = null): InvDocument
    {
        $lines = [];
        foreach ($po->lines as $l) {
            $lines[$l->id] = ['qty_entered' => $qty ?? $l->qty_entered, 'unit' => $l->unit];
        }

        return app(PurchaseReceiver::class)->receive($po, ['doc_date' => now()->toDateString()], $lines, $this->admin);
    }

    /** A posted hand entry of $qty pieces. */
    private function move(string $type, InvItem $item, float $qty, ?string $from, ?string $to, array $line = []): InvDocument
    {
        return $this->entry($type, $item, $qty, 0, $from, $to, $line);
    }

    private function reverse(InvDocument $doc): InvDocument
    {
        return app(StockPoster::class)->reverse($doc->fresh(), $this->admin, 'Entered by mistake');
    }

    private function stock(InvItem $item, string $location = 'Engineering'): float
    {
        return (float) InvBalance::where('item_id', $item->id)->where('location_id', $this->loc($location)->id)->value('qty');
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Asset> */
    private function pieces(InvItem $item)
    {
        return Asset::where('item_id', $item->id)->orderBy('id')->get();
    }

    private function fill(Asset $piece, string $serial): Asset
    {
        $piece->fill(['make' => 'Frostline', 'serial' => $serial]);
        $piece->setWarranty(24, Carbon::parse('2026-12-30'));
        $piece->save();

        return $piece;
    }

    private function room(string $number = '204'): Room
    {
        $b = Building::create(['name' => 'ES' . uniqid()]);
        $f = $b->floors()->create(['number' => 2]);

        return $f->rooms()->create(['building_id' => $b->id, 'number' => $number]);
    }

    private function machine(array $attrs = []): Asset
    {
        return Asset::create($attrs + ['type' => 'Air conditioner', 'room_id' => $this->room()->id]);
    }

    /** Assert $do is refused and give back the message. */
    private function refused(\Closure $do, string $class = StockException::class): string
    {
        try {
            $do();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e, $e->getMessage());

            return $e->getMessage();
        }
        $this->fail('It should have been refused.');
    }

    /** Everything a refused action must leave as it was. */
    private function snapshot(InvItem $item): array
    {
        return [
            InvBalance::where('item_id', $item->id)->orderBy('location_id')->pluck('qty', 'location_id')->all(),
            InvMovement::where('item_id', $item->id)->count(),
            InvDocument::orderBy('id')->pluck('status', 'id')->all(),
            Asset::withoutGlobalScopes()->where('item_id', $item->id)->orderBy('id')->get()->map->only(['id', 'parent_id', 'room_id', 'place', 'location_id', 'removed_document_id'])->all(),
        ];
    }

    // ── pieces ──────────────────────────────────────────────────

    public function test_goods_bought_for_engineering_become_pieces_with_order_details(): void
    {
        $item = $this->item();
        $po = $this->order($item, 2);
        $grn = $this->receive($po);

        $pieces = $this->pieces($item);
        $this->assertCount(2, $pieces);
        $p = $pieces->first();
        $this->assertSame([$item->name, 'Frostline', 'FM-S12', 24], [$p->type, $p->make, $p->model, $p->warranty_months]);
        $this->assertSame('2026-12-30', $p->warranty_starts_on->toDateString());
        $this->assertSame('2028-12-30', $p->warranty_ends_on->toDateString());
        $this->assertSame([$po->supplier_id, 85.0, null, $grn->id], [$p->supplier_id, $p->price, $p->currency, $p->document_id]);
        $this->assertSame('2026-12-30', $p->bought_on->toDateString());
        $this->assertSame($this->loc('Engineering')->id, $p->location_id);
        $this->assertSame('stock', $p->state());
        $this->assertNull($p->details_done_at);
        $this->assertSame(2.0, $this->stock($item));
    }

    public function test_cartons_become_one_piece_per_unit(): void
    {
        $item = $this->item(['purchase_unit_name' => 'Carton of 10', 'purchase_unit_factor' => 10]);
        $this->receive($this->order($item, 2, 'Engineering', null, [], 'purchase'));

        $pieces = $this->pieces($item);
        $this->assertCount(20, $pieces);
        $this->assertSame(8.5, $pieces->first()->price);
        $this->assertSame(20.0, $this->stock($item));
    }

    public function test_a_delivery_to_engineering_for_another_department_leaves_the_right_pieces(): void
    {
        $item = $this->item();
        $po = $this->order($item, 1, 'Engineering', 'Kitchen', ['eng_make' => 'For the kitchen']);
        $line = $po->lines->first()->replicate();
        $line->fill(['department_id' => null, 'eng_make' => 'Stays'])->save();
        $this->receive($po->fresh('lines'));

        $this->assertSame(['Stays'], $this->pieces($item)->pluck('make')->all());
        $this->assertSame(1.0, $this->stock($item));
    }

    public function test_untracked_items_make_no_pieces(): void
    {
        $item = $this->item(['keeps_record' => false]);
        $grn = $this->receive($this->order($item, 3));
        $this->move('opening', $item, 2, null, 'Engineering');

        $this->assertCount(0, $this->pieces($item));
        $this->assertSame(5.0, $this->stock($item));
        $this->reverse($grn);
        $this->assertSame(2.0, $this->stock($item));
    }

    public function test_hand_entries_into_engineering_make_pieces_without_purchase_details(): void
    {
        $item = $this->item();
        $this->move('opening', $item, 1, null, 'Engineering', ['unit_price' => 40]);
        $this->move('opening', $item, 2, null, 'Main Store');
        $this->assertCount(1, $this->pieces($item));
        $this->assertSame(40.0, $this->pieces($item)->first()->price);

        $issue = $this->move('issue', $item, 2, 'Main Store', 'Engineering');
        $last = $this->pieces($item)->last();
        $this->assertCount(3, $this->pieces($item));
        $this->assertSame([null, null, null, $issue->id], [$last->supplier_id, $last->price, $last->make, $last->document_id]);
        $this->assertSame('2026-12-30', $last->warranty_starts_on->toDateString());
        $this->assertNull($last->warranty_ends_on);
    }

    public function test_return_to_store_removes_unused_pieces_and_reversing_brings_them_back(): void
    {
        $item = $this->item();
        $this->receive($this->order($item, 3));
        [$a, $b, $c] = $this->pieces($item)->all();
        $this->fill($c, 'FM-3');

        $back = $this->move('transfer', $item, 1, 'Engineering', 'Main Store');
        $this->assertSame([$a->id, $b->id], $this->pieces($item)->pluck('id')->all());   // newest first
        $this->assertSame(2.0, $this->stock($item));

        $this->reverse($back);
        $this->assertSame([$a->id, $b->id, $c->id], $this->pieces($item)->pluck('id')->all());
        $this->assertSame('FM-3', $this->pieces($item)->last()->serial);
        $this->assertSame(3.0, $this->stock($item));
    }

    public function test_wastage_and_returns_to_the_supplier_remove_pieces(): void
    {
        $item = $this->item();
        $this->move('opening', $item, 3, null, 'Engineering');
        [$a] = $this->pieces($item)->all();

        $this->move('wastage', $item, 1, 'Engineering', null, ['reason' => 'damaged']);
        $this->move('purchase_return', $item, 1, 'Engineering', null);

        $this->assertSame([$a->id], $this->pieces($item)->pluck('id')->all());
        $this->assertSame(1.0, $this->stock($item));
    }

    public function test_reversing_an_unused_receipt_removes_its_pieces(): void
    {
        $item = $this->item();
        $grn = $this->receive($this->order($item, 2));
        $direct = $this->receive($this->order($item, 1, 'Engineering', null));

        $this->reverse($grn);
        $this->assertSame([$direct->id], $this->pieces($item)->pluck('document_id')->all());
        $this->assertSame(1.0, $this->stock($item));
        $this->reverse($direct);
        $this->assertCount(0, Asset::withoutGlobalScopes()->where('item_id', $item->id)->get());
        $this->assertSame(0.0, $this->stock($item));
    }

    public function test_reversing_a_later_receipt_keeps_count_with_stock(): void
    {
        $item = $this->item();
        $this->move('opening', $item, 3, null, 'Engineering');
        $second = $this->move('opening', $item, 2, null, 'Engineering');
        $this->move('wastage', $item, 2, 'Engineering', null, ['reason' => 'damaged']);   // takes the two newest
        $this->reverse($second);

        $this->assertSame(1.0, $this->stock($item));
        $this->assertCount(1, $this->pieces($item));
    }

    public function test_reversing_an_entry_that_made_no_pieces_leaves_later_ones_alone(): void
    {
        $item = $this->item(['keeps_record' => false]);
        $before = $this->move('opening', $item, 1, null, 'Engineering');
        $item->update(['keeps_record' => true]);
        $this->move('opening', $item, 1, null, 'Engineering');
        $piece = $this->fill($this->pieces($item)->first(), 'FM-1');

        $this->reverse($before);

        $this->assertSame([$piece->id], $this->pieces($item)->pluck('id')->all());
        $this->assertSame(1.0, $this->stock($item));
    }

    public function test_pieces_move_between_engineering_locations(): void
    {
        InvLocation::create(['name' => 'Workshop', 'type' => 'engineering']);
        $item = $this->item();
        $this->move('opening', $item, 2, null, 'Engineering');
        [$a, $b] = $this->pieces($item)->all();

        $moved = $this->move('transfer', $item, 1, 'Engineering', 'Workshop');
        $this->assertSame([$this->loc('Engineering')->id, $this->loc('Workshop')->id], [$a->fresh()->location_id, $b->fresh()->location_id]);
        $this->assertCount(2, $this->pieces($item));

        $this->reverse($moved);
        $this->assertSame($this->loc('Engineering')->id, $b->fresh()->location_id);
        $this->assertSame(2.0, $this->stock($item));
    }

    public function test_reversing_a_receipt_with_a_fitted_piece_is_refused_and_nothing_changes(): void
    {
        $item = $this->item();
        $machine = $this->machine();
        foreach (['Main Store' => 'Engineering', 'Engineering' => null] as $to => $for) {   // handed over, and straight in
            $grn = $this->receive($this->order($item, 2, $to, $for));
            $piece = $this->fill($this->pieces($item)->firstWhere(fn (Asset $a) => $a->document_id === $grn->id && $a->state() === 'stock'), 'FM-' . $grn->id);
            Stock::putToUse($piece, $machine, null, null, $this->admin);

            $before = $this->snapshot($item);
            $message = $this->refused(fn () => $this->reverse($grn));
            $this->assertStringContainsString($grn->number, $message);
            $this->assertStringContainsString('FM-' . $grn->id, $message);
            $this->assertStringContainsString('Room 204', $message);
            $this->assertSame($before, $this->snapshot($item));
        }
    }

    // ── putting into use ────────────────────────────────────────

    public function test_piece_without_details_cannot_be_fitted(): void
    {
        $item = $this->item();
        $this->receive($this->order($item, 1));
        $piece = $this->pieces($item)->first();
        $before = $this->snapshot($item);

        $this->refused(fn () => Stock::putToUse($piece, $this->machine(), null, null, $this->admin), EngineeringException::class);
        $this->assertSame($before, $this->snapshot($item));
    }

    public function test_fitting_a_piece_takes_it_out_of_stock_once(): void
    {
        $item = $this->item();
        $this->receive($this->order($item, 2));
        $piece = $this->fill($this->pieces($item)->first(), 'FM-1');
        $stale = Asset::find($piece->id);
        $machine = $this->machine();

        Stock::putToUse($piece, $machine, null, null, $this->admin);
        $this->assertSame(1.0, $this->stock($item));
        $this->assertSame(['fitted', $machine->id, null], [$piece->fresh()->state(), $piece->fresh()->parent_id, $piece->fresh()->location_id]);
        $doc = InvDocument::where('type', 'fitted')->latest('id')->first();
        $this->assertSame(['posted', $this->loc('Engineering')->id, 1.0], [$doc->status, $doc->from_location_id, (float) $doc->lines()->value('qty')]);
        $this->assertStringStartsWith('FIT-2026-', $doc->number);
        $this->assertSame('fitted', $doc->movements()->value('kind'));

        $this->refused(fn () => Stock::putToUse($stale, null, null, 'Roof', $this->admin), EngineeringException::class);
        $this->assertSame(1.0, $this->stock($item));
        $this->assertSame(1, InvDocument::where('type', 'fitted')->where('id', '>=', $doc->id)->count());
        $this->assertStringContainsString($doc->number, $this->refused(fn () => $this->reverse($doc)));
        $this->assertSame(1.0, $this->stock($item));
    }

    public function test_nothing_is_fitted_when_the_stock_is_not_there(): void
    {
        $item = $this->item();
        $this->move('opening', $item, 1, null, 'Engineering');
        $piece = $this->fill($this->pieces($item)->first(), 'FM-1');
        // a count found none (counts don't name pieces)
        $count = InvDocument::create(['type' => 'count', 'number' => InvDocument::nextNumber('count'), 'status' => 'draft', 'doc_date' => now()->toDateString(), 'from_location_id' => $this->loc('Engineering')->id]);
        $count->lines()->create(['item_id' => $item->id, 'unit' => 'base', 'unit_factor' => 1, 'qty' => 0, 'qty_entered' => 0, 'counted_qty' => 0]);
        app(StockPoster::class)->post($count, $this->admin);
        $job = Jobs::report(['asset_id' => $this->machine()->id, 'fault' => 'Not cooling'], $this->admin)['job'];
        $before = $this->snapshot($item);

        $message = $this->refused(fn () => Jobs::finish($job, ['done_note' => 'Motor replaced', 'part_stock_id' => $piece->id], $this->admin), EngineeringException::class);
        $this->assertStringContainsString('Not enough stock', $message);
        $this->assertSame($before, $this->snapshot($item));
        $this->assertTrue($job->fresh()->isOpen());
    }

    public function test_finishing_a_job_with_a_piece_from_stock_fits_it_once(): void
    {
        $item = $this->item();
        $this->receive($this->order($item, 2));
        [$one, $two] = $this->pieces($item)->all();
        $this->fill($one, 'FM-1');
        $this->fill($two, 'FM-2');
        $machine = $this->machine();
        $job = Jobs::report(['asset_id' => $machine->id, 'fault' => 'Not cooling'], $this->admin)['job'];

        Jobs::finish($job, ['done_note' => 'Motor replaced', 'part_stock_id' => $one->id], $this->admin);
        $this->assertSame($one->id, $job->fresh()->part_id);
        $this->assertSame($machine->id, $one->fresh()->parent_id);
        $this->refused(fn () => Jobs::finish($job, ['done_note' => 'Again', 'part_stock_id' => $two->id], $this->admin), EngineeringException::class);
        $this->assertSame(1.0, $this->stock($item));
        $this->assertSame('stock', $two->fresh()->state());
    }

    public function test_install_from_the_piece_page_and_from_the_finish_form(): void
    {
        $item = $this->item();
        $this->receive($this->order($item, 2));
        [$one, $two] = $this->pieces($item)->all();
        $this->fill($one, 'FM-1');
        $this->fill($two, 'FM-2');
        $machine = $this->machine();
        $tech = $this->staff(['engineering.view', 'engineering.edit']);

        $this->as($tech)->get(route('admin.engineering.machines.show', $one))->assertOk()->assertSee('Put into use')->assertSee('machine:' . $machine->id);
        $this->as($tech)->post(route('admin.engineering.machines.install', $one), ['where' => 'machine:' . $machine->id])
            ->assertRedirect(route('admin.engineering.machines.show', $machine))->assertSessionHas('success');
        $this->as($tech)->get(route('admin.engineering.machines.show', $machine))->assertOk()->assertSee('Fitted ' . $one->fresh()->name);
        $this->as($tech)->post(route('admin.engineering.machines.install', $one), ['where' => 'place:Roof'])->assertSessionHas('error');

        $job = Jobs::report(['asset_id' => $machine->id, 'fault' => 'Noise'], $this->admin)['job'];
        $this->as($tech)->get(route('admin.engineering.jobs.finish', $job))->assertOk()->assertSee('stock:' . $two->id)->assertDontSee('stock:' . $one->id);
        $this->as($tech)->post(route('admin.engineering.jobs.finish', $job), ['done_note' => 'New motor', 'part' => 'stock:' . $two->id])->assertSessionHas('success');
        $this->assertSame($machine->id, $two->fresh()->parent_id);
        $this->assertSame(0.0, $this->stock($item));
        $this->as($this->staff(['engineering.view']))->post(route('admin.engineering.machines.install', $two), ['where' => 'place:Roof'])->assertForbidden();
    }

    public function test_a_piece_put_into_a_room_has_a_line_of_history(): void
    {
        $item = $this->item();
        $this->move('opening', $item, 1, null, 'Engineering');
        $piece = $this->fill($this->pieces($item)->first(), 'FM-1');
        $room = $this->room('112');

        $this->as($this->admin)->post(route('admin.engineering.machines.install', $piece), ['where' => "room:{$room->id}"])->assertSessionHas('success');

        $this->assertSame(['installed', $room->id], [$piece->fresh()->state(), $piece->fresh()->room_id]);
        $this->assertSame('Put in Room 112', Job::where('asset_id', $piece->id)->value('done_note'));
        $this->assertSame(0.0, $this->stock($item));
    }

    public function test_a_fitted_part_counts_as_used(): void
    {
        $item = $this->item();
        $this->move('opening', $item, 2, null, 'Engineering');
        $piece = $this->fill($this->pieces($item)->first(), 'FM-1');
        Stock::putToUse($piece, null, null, 'Roof', $this->admin);
        $doc = InvDocument::where('type', 'fitted')->latest('id')->first();

        $used = app(UsageForecast::class)->usedByItem(now()->subDay(), now());
        $this->assertSame(1.0, $used[$item->id]['qty']);
        $this->as($this->admin)->get(route('admin.inventory.items.show', $item))->assertOk()
            ->assertViewHas('used30', 1.0)->assertSee($doc->number);
        $this->as($this->admin)->get(route('admin.inventory.entries.index', ['type' => 'fitted']))->assertOk()->assertSee($doc->number);
        $this->as($this->admin)->get(route('admin.inventory.entries.show', $doc))->assertOk()->assertSee('Fitted in a room')
            ->assertDontSee(route('admin.inventory.entries.reverse', $doc));
    }

    // ── needs details ───────────────────────────────────────────

    public function test_needs_details_lists_by_entry_and_item_and_saves_them(): void
    {
        $item = $this->item();
        $grn = $this->receive($this->order($item, 3));
        [$a, $b, $c] = $this->pieces($item)->all();
        $tech = $this->staff(['engineering.view', 'engineering.edit']);

        $this->as($tech)->get(route('admin.engineering.details.index'))->assertOk()
            ->assertSee($item->name)->assertSee($grn->number)->assertSee('3 serial numbers')->assertSee('warranty 24 months');
        $this->as($tech)->get(route('admin.engineering.details.edit', $b))->assertOk()->assertSee('Frostline')->assertSee("pieces[{$c->id}][serial]", false);

        // two of them now, the third later
        $this->as($tech)->put(route('admin.engineering.details.update', $a), [
            'make' => 'Frostline', 'model' => 'FM-S12', 'warranty_months' => 12, 'warranty_starts_on' => '2027-01-02',
            'pieces' => [$a->id => ['serial' => 'S-1'], $b->id => ['no_serial' => 1], $c->id => ['serial' => '']],
        ])->assertRedirect(route('admin.engineering.details.index'))->assertSessionHas('success');

        $this->assertSame('S-1', $a->fresh()->serial);
        $this->assertSame('2028-01-02', $a->fresh()->warranty_ends_on->toDateString());
        $this->assertNotNull($b->fresh()->details_done_at);
        $this->assertNull($c->fresh()->details_done_at);
        $this->assertSame([$c->id], Asset::needsDetails()->where('item_id', $item->id)->pluck('id')->all());

        $this->as($this->staff(['engineering.view']))->get(route('admin.engineering.details.index'))->assertForbidden();
        $this->as($this->staff(['engineering.view']))->put(route('admin.engineering.details.update', $c), ['pieces' => [$c->id => ['serial' => 'X']]])->assertForbidden();
    }

    public function test_blank_fields_keep_what_each_piece_has_and_done_pieces_are_left_alone(): void
    {
        $item = $this->item();
        $this->receive($this->order($item, 2));
        [$a, $b] = $this->pieces($item)->all();
        $this->fill($a, 'KEEP');

        $this->as($this->admin)->put(route('admin.engineering.details.update', $b), ['pieces' => [$a->id => ['serial' => 'CHANGED'], $b->id => ['serial' => 'S-2']]]);

        $this->assertSame('KEEP', $a->fresh()->serial);
        $this->assertSame(['Frostline', 'FM-S12', 24, 'S-2'], [$b->fresh()->make, $b->fresh()->model, $b->fresh()->warranty_months, $b->fresh()->serial]);
        $this->as($this->admin)->get(route('admin.engineering.details.edit', $b))->assertRedirect(route('admin.engineering.details.index'));
    }

    public function test_posting_an_issue_into_engineering_by_hand_leads_to_needs_details(): void
    {
        $item = $this->item();
        $this->move('opening', $item, 3, null, 'Main Store');
        $form = ['type' => 'issue', 'doc_date' => now()->toDateString(), 'from_location_id' => $this->loc('Main Store')->id,
            'to_location_id' => $this->loc('Engineering')->id, 'action' => 'post', 'lines' => [['item_id' => $item->id, 'qty_entered' => 1, 'unit' => 'base']]];

        $this->as($this->admin)->post(route('admin.inventory.issues.store'), $form)
            ->assertRedirect(route('admin.engineering.details.index'))
            ->assertSessionHas('success', fn ($m) => str_contains($m, '1 piece needs details'));

        $store = $this->staff(['inventory_issues.view', 'inventory_issues.create', 'inventory_issues.post']);
        $this->as($store)->post(route('admin.inventory.issues.store'), ['lines' => [['item_id' => $item->id, 'qty_entered' => 2, 'unit' => 'base']]] + $form)
            ->assertRedirect()->assertSessionHas('success', fn ($m) => str_contains($m, '2 pieces need details'));
        $this->assertCount(3, $this->pieces($item));
    }

    // ── item and order forms ────────────────────────────────────

    public function test_keeps_record_needs_base_unit_pcs(): void
    {
        $data = ['name' => 'Coil ' . uniqid(), 'category_id' => InvCategory::value('id'), 'base_unit' => 'g',
            'purchase_unit_factor' => 1, 'count_unit_factor' => 1, 'keeps_record' => '1'];

        $this->as($this->admin)->post(route('admin.inventory.items.store'), $data)->assertSessionHasErrors('keeps_record');
        $this->assertNull(InvItem::where('name', $data['name'])->first());

        $this->as($this->admin)->post(route('admin.inventory.items.store'), ['base_unit' => 'pcs'] + $data)->assertSessionHasNoErrors();
        $item = InvItem::where('name', $data['name'])->first();
        $this->assertTrue($item->keeps_record);
        $this->as($this->admin)->get(route('admin.inventory.items.edit', $item))->assertOk()->assertSee('Keep a warranty record for each piece');
        // a form without the box leaves it as it was
        $this->as($this->admin)->put(route('admin.inventory.items.update', $item), ['base_unit' => 'pcs'] + collect($data)->except('keeps_record')->all())->assertSessionHasNoErrors();
        $this->assertTrue($item->fresh()->keeps_record);
        // a unit changed elsewhere cannot leave the tick behind
        $item->update(['base_unit' => 'box']);
        $this->assertFalse($item->fresh()->keeps_record);
    }

    public function test_the_order_form_saves_machine_details_only_for_tracked_items(): void
    {
        $item = $this->item();
        $plain = $this->item(['keeps_record' => false]);
        $line = ['qty_entered' => 1, 'unit' => 'base', 'unit_price' => 5, 'eng_make' => 'Vista', 'eng_model' => 'V43', 'eng_warranty_months' => 0];

        $this->as($this->admin)->post(route('admin.inventory.purchase-orders.store'), [
            'supplier_id' => InvSupplier::create(['name' => 'S ' . uniqid()])->id, 'location_id' => $this->loc('Main Store')->id,
            'order_date' => now()->toDateString(), 'lines' => [['item_id' => $item->id] + $line, ['item_id' => $plain->id] + $line],
        ])->assertSessionHasNoErrors();

        $po = InvPurchaseOrder::latest('id')->first();
        $this->assertSame([['Vista', 'V43', 0], [null, null, null]], $po->lines->map(fn ($l) => [$l->eng_make, $l->eng_model, $l->eng_warranty_months])->all());
        $this->as($this->admin)->get(route('admin.inventory.purchase-orders.edit', $po))->assertOk()->assertSee('lines[0][eng_make]', false)->assertSee('Vista');
    }

    public function test_po_line_details_can_be_edited_after_approval(): void
    {
        $item = $this->item();
        $po = $this->order($item, 2);
        $line = $po->lines->first();
        $url = route('admin.inventory.purchase-orders.record-details', $po);
        $payload = ['lines' => [$line->id => ['eng_make' => 'Vista', 'eng_model' => '', 'eng_warranty_months' => 36]]];

        $this->as($this->admin)->get(route('admin.inventory.purchase-orders.show', $po))->assertOk()->assertSee($url, false);
        $this->as($this->staff(['inventory_purchases.view']))->get(route('admin.inventory.purchase-orders.show', $po))->assertOk()->assertDontSee($url, false)->assertSee('Frostline');
        $this->as($this->staff(['inventory_purchases.view']))->post($url, $payload)->assertForbidden();
        $this->as($this->staff(['inventory_purchases.view', 'inventory_purchases.po_approve']))->post($url, $payload)->assertSessionHas('success');

        $this->assertSame(['Vista', null, 36], [$line->fresh()->eng_make, $line->fresh()->eng_model, $line->fresh()->eng_warranty_months]);
        $this->assertSame('ordered', $po->fresh()->status);

        $this->receive($po->fresh('lines'));
        $this->assertSame(['Vista', 36], [$this->pieces($item)->first()->make, $this->pieces($item)->first()->warranty_months]);
        // once it is closed there is nothing left to fill in on it
        $this->as($this->admin)->post($url, ['lines' => [$line->id => ['eng_make' => 'Late']]])->assertSessionHas('error');
        $this->assertSame('Vista', $line->fresh()->eng_make);
    }

    // ── undo fitting ────────────────────────────────────────────

    /** A filled-in piece in Engineering stock, received on an order. */
    private function inStock(InvItem $item, string $serial = 'FM-1'): Asset
    {
        $this->receive($this->order($item, 1));

        return $this->fill($this->pieces($item)->last(), $serial);
    }

    private function undo(Asset $piece, ?User $by = null): \Illuminate\Testing\TestResponse
    {
        return $this->as($by ?? $this->admin)->post(route('admin.engineering.machines.undo-fitting', $piece->id));
    }

    public function test_undo_fitting_puts_the_piece_back_in_stock_with_its_details(): void
    {
        $item = $this->item();
        $piece = $this->inStock($item);
        $grn = InvDocument::findOrFail($piece->document_id);
        $machine = $this->machine();
        $job = Jobs::report(['asset_id' => $machine->id, 'fault' => 'Not cooling'], $this->admin)['job'];
        Jobs::finish($job, ['done_note' => 'Motor replaced', 'part_stock_id' => $piece->id], $this->admin);
        $fit = InvDocument::where('type', 'fitted')->latest('id')->first();
        $this->assertSame(0.0, $this->stock($item));
        $editor = $this->staff(['engineering.view', 'engineering.edit']);

        $this->as($editor)->get(route('admin.engineering.machines.show', $machine))->assertOk()->assertSee('Undo fitting');
        $this->undo($piece, $editor)->assertRedirect(route('admin.engineering.machines.show', $machine))->assertSessionHas('success');

        $p = $piece->fresh();
        $this->assertSame(['stock', null, $this->loc('Engineering')->id], [$p->state(), $p->parent_id, $p->location_id]);
        $this->assertSame(['Frostline', 'FM-1', 24, $grn->id, 85.0], [$p->make, $p->serial, $p->warranty_months, $p->document_id, $p->price]);
        $this->assertSame(1.0, $this->stock($item));
        $this->assertSame('reversed', $fit->fresh()->status);
        $this->assertNull($job->fresh()->part_id);
        $this->assertSame('done', $job->fresh()->status);
        $this->assertSame("Fitting undone: {$p->name}", $machine->jobs()->orderByDesc('id')->value('done_note'));
        $used = app(UsageForecast::class)->usedByItem(now()->subDay(), now());
        $this->assertSame(0.0, $used[$item->id]['qty'] ?? 0.0);

        // a second click changes nothing
        $before = $this->snapshot($item);
        $this->undo($piece, $editor)->assertSessionHas('error');
        $this->assertSame($before, $this->snapshot($item));

        // it is an ordinary piece in stock again: it can be fitted again, undone again, and its receipt reversed
        Jobs::install($p, $machine, null, null, $this->admin);
        $this->assertSame(0.0, $this->stock($item));
        $this->undo($piece)->assertSessionHas('success');
        $this->reverse($grn);
        $this->assertCount(0, $this->pieces($item));
        $this->assertSame(0.0, $this->stock($item));
    }

    public function test_undo_fitting_of_a_piece_put_into_a_room(): void
    {
        $item = $this->item();
        $piece = $this->inStock($item);
        $room = $this->room('112');
        Jobs::install($piece, null, $room->id, null, $this->admin);
        $piece->fresh()->update(['check_every_months' => 3, 'next_check_on' => '2027-03-30']);

        $this->as($this->admin)->get(route('admin.engineering.machines.show', $piece))->assertOk()->assertSee('Undo fitting');
        $this->undo($piece)->assertRedirect(route('admin.engineering.machines.show', $piece->id))->assertSessionHas('success');

        $p = $piece->fresh();
        $this->assertSame(['stock', null, null, null], [$p->state(), $p->room_id, $p->check_every_months, $p->next_check_on]);
        $this->assertSame(1.0, $this->stock($item));
        $this->as($this->admin)->get(route('admin.engineering.machines.show', $p))->assertOk()->assertDontSee('Undo fitting')->assertSee('Put into use');

        // the lines of the fitting that was undone don't stand in the way of the next one
        Jobs::install($p, null, null, 'Roof', $this->admin);
        $this->undo($p)->assertSessionHas('success');
        $this->assertSame('stock', $p->fresh()->state());
    }

    public function test_undo_fitting_is_refused_once_the_piece_has_a_life_of_its_own(): void
    {
        $item = $this->item();
        [$moved, $reported, $holds, $retired] = [$this->inStock($item, 'A'), $this->inStock($item, 'B'), $this->inStock($item, 'C'), $this->inStock($item, 'D')];
        $machine = $this->machine();
        Jobs::install($moved, null, null, 'Roof', $this->admin);
        Jobs::move($moved->fresh(), null, 'Kitchen', $this->admin);
        Jobs::install($reported, null, null, 'Roof', $this->admin);
        $report = Jobs::report(['asset_id' => $reported->id, 'fault' => 'Noise'], $this->admin)['job'];
        Jobs::install($holds, null, null, 'Roof', $this->admin);
        Jobs::finish(Jobs::report(['asset_id' => $holds->id, 'fault' => 'Noise'], $this->admin)['job'],
            ['done_note' => 'Belt', 'part_name' => 'Belt'], $this->admin);
        Jobs::install($retired, $machine, null, null, $this->admin);
        $retired->fresh()->update(['retired_at' => now()]);
        $before = $this->snapshot($item);

        foreach ([[$moved, 'since'], [$reported, 'since'], [$holds, 'parts'], [$retired, 'retired']] as [$piece, $word]) {
            $this->undo($piece)->assertSessionHas('error', fn ($m) => str_contains($m, $word));
        }
        $this->assertSame($before, $this->snapshot($item));

        // a report that was cancelled is no reason to refuse
        Jobs::cancel($report, 'Wrong machine', $this->admin);
        $this->undo($reported)->assertSessionHas('success');
    }

    public function test_undo_fitting_removes_a_part_typed_by_hand(): void
    {
        $machine = $this->machine();
        $job = Jobs::report(['asset_id' => $machine->id, 'fault' => 'Not cooling'], $this->admin)['job'];
        Jobs::finish($job, ['done_note' => 'Motor replaced', 'part_name' => 'Fan motor', 'part_serial' => 'FM-9'], $this->admin);
        $part = Asset::findOrFail($job->fresh()->part_id);
        $entries = InvDocument::count();

        $this->as($this->admin)->get(route('admin.engineering.machines.show', $machine))->assertOk()->assertSee('Undo fitting');
        $this->undo($part)->assertRedirect(route('admin.engineering.machines.show', $machine))->assertSessionHas('success');

        $this->assertNull(Asset::find($part->id));
        $this->assertNull($job->fresh()->part_id);
        $this->assertSame('Fitting undone: Fan motor FM-9', $machine->jobs()->orderByDesc('id')->value('done_note'));
        $this->assertSame($entries, InvDocument::count());
    }

    public function test_only_fittings_can_be_undone_and_only_with_engineering_edit(): void
    {
        $item = $this->item();
        $piece = $this->inStock($item);
        $machine = $this->machine();
        $this->undo($machine)->assertSessionHas('error');
        $this->undo($piece)->assertSessionHas('error');
        $this->assertNotNull($machine->fresh()->room_id);

        Jobs::install($piece, $machine, null, null, $this->admin);
        foreach ([['engineering.view'], ['engineering.report'], ['engineering.view', 'engineering.create', 'engineering.delete']] as $ticks) {
            $this->undo($piece, $this->staff($ticks))->assertForbidden();
        }
        $this->as($this->staff(['engineering.view']))->get(route('admin.engineering.machines.show', $machine))->assertOk()->assertDontSee('Undo fitting');
        $this->assertSame(['fitted', 0.0], [$piece->fresh()->state(), $this->stock($item)]);
    }
}
