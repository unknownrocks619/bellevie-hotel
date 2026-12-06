<?php

namespace Tests\Feature\Inventory;

use App\Models\InvBalance;
use App\Models\InvDocument;
use App\Models\InvItem;
use App\Models\InvMovement;
use App\Models\User;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockPoster;
use LogicException;

class StockPosterTest extends InventoryTestCase
{
    private User $user;
    private StockPoster $poster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->superAdmin();
        $this->poster = app(StockPoster::class);
    }

    /** Draft document with lines [item, base qty, unit price per base unit (purchases)]. */
    private function doc(string $type, ?string $from, ?string $to, array $lines, array $extra = []): InvDocument
    {
        $doc = InvDocument::create($extra + [
            'type' => $type, 'number' => InvDocument::nextNumber($type), 'status' => 'draft', 'doc_date' => now()->toDateString(),
            'from_location_id' => $from ? $this->loc($from)->id : null, 'to_location_id' => $to ? $this->loc($to)->id : null,
            'created_by' => $this->user->id,
        ]);
        foreach ($lines as [$item, $qty, $price]) {
            $doc->lines()->create(['item_id' => $item->id, 'qty_entered' => $qty, 'unit' => 'base', 'unit_factor' => 1, 'qty' => $qty, 'unit_price' => $price]);
        }
        return $doc;
    }

    private function balance(InvItem $item, string $loc): array
    {
        $b = InvBalance::where('item_id', $item->id)->where('location_id', $this->loc($loc)->id)->first();
        return [(float) ($b->qty ?? 0), (float) ($b->value ?? 0)];
    }

    public function test_purchase_sets_average_cost(): void
    {
        $item = $this->liquor();
        $this->poster->post($this->doc('purchase', null, 'Main Store', [[$item, 100, 2]]), $this->user);
        $this->poster->post($this->doc('purchase', null, 'Main Store', [[$item, 100, 4]]), $this->user);

        $item->refresh();
        $this->assertEqualsWithDelta(3.0, $item->avg_cost, 0.0001);
        $this->assertEqualsWithDelta(4.0, $item->last_cost, 0.0001);
        $this->assertSame([200.0, 600.0], $this->balance($item, 'Main Store'));
    }

    public function test_issue_moves_quantity_and_value_between_locations(): void
    {
        $item = $this->liquor();
        $this->poster->post($this->doc('purchase', null, 'Main Store', [[$item, 1500, 8]]), $this->user);
        $issue = $this->poster->post($this->doc('issue', 'Main Store', 'Bar', [[$item, 750, null]]), $this->user);

        $this->assertSame('posted', $issue->status);
        $this->assertSame([750.0, 6000.0], $this->balance($item, 'Main Store'));
        $this->assertSame([750.0, 6000.0], $this->balance($item, 'Bar'));
        $this->assertEqualsWithDelta(6000.0, $issue->total_value, 0.01);
        $this->assertSame(2, InvMovement::where('document_id', $issue->id)->count());
    }

    public function test_outgoing_beyond_available_is_refused(): void
    {
        $item = $this->liquor();
        $this->poster->post($this->doc('purchase', null, 'Main Store', [[$item, 500, 8]]), $this->user);
        $issue = $this->doc('issue', 'Main Store', 'Bar', [[$item, 750, null]]);

        try {
            $this->poster->post($issue, $this->user);
            $this->fail('Expected StockException');
        } catch (StockException $e) {
            $this->assertStringContainsString('Black Label 750 ml at Main Store', $e->getMessage());
        }
        $this->assertSame('draft', $issue->fresh()->status);
        $this->assertSame(0, InvMovement::where('document_id', $issue->id)->count());
        $this->assertSame([500.0, 4000.0], $this->balance($item, 'Main Store'));
    }

    public function test_allows_negative_location_can_go_below_zero(): void
    {
        $item = $this->liquor();
        $this->poster->post($this->doc('wastage', 'Banquet', null, [[$item, 100, null]], ['reason' => 'spilled']), $this->user);

        $this->assertSame(-100.0, $this->balance($item, 'Banquet')[0]);
    }

    public function test_user_with_negative_permission_can_go_below_zero(): void
    {
        $item = $this->liquor();
        $staff = $this->staff(['inventory_stock.negative']);
        $this->poster->post($this->doc('wastage', 'Bar', null, [[$item, 100, null]], ['reason' => 'spilled']), $staff);

        $this->assertSame(-100.0, $this->balance($item, 'Bar')[0]);
    }

    public function test_posting_twice_is_refused(): void
    {
        $item = $this->liquor();
        $doc = $this->doc('purchase', null, 'Main Store', [[$item, 100, 2]]);
        $this->poster->post($doc, $this->user);

        $this->expectException(StockException::class);
        try {
            $this->poster->post(InvDocument::find($doc->id), $this->user);
        } finally {
            $this->assertSame([100.0, 200.0], $this->balance($item, 'Main Store'));
        }
    }

    public function test_reverse_restores_balances(): void
    {
        $item = $this->liquor();
        $this->poster->post($this->doc('purchase', null, 'Main Store', [[$item, 1500, 8]]), $this->user);
        $issue = $this->poster->post($this->doc('issue', 'Main Store', 'Bar', [[$item, 750, null]]), $this->user);

        $rev = $this->poster->reverse($issue, $this->user, 'wrong location');

        $this->assertSame('reversal', $rev->type);
        $this->assertSame('posted', $rev->status);
        $this->assertSame('reversed', $issue->fresh()->status);
        $this->assertSame([1500.0, 12000.0], $this->balance($item, 'Main Store'));
        $this->assertSame([0.0, 0.0], $this->balance($item, 'Bar'));
    }

    public function test_reverse_refused_when_stock_already_issued_out(): void
    {
        $item = $this->liquor();
        $grn = $this->poster->post($this->doc('purchase', null, 'Main Store', [[$item, 750, 8]]), $this->user);
        $this->poster->post($this->doc('issue', 'Main Store', 'Bar', [[$item, 750, null]]), $this->user);

        try {
            $this->poster->reverse($grn, $this->user, 'mistake');
            $this->fail('Expected StockException');
        } catch (StockException) {
        }
        $this->assertSame('posted', $grn->fresh()->status);
        $this->assertSame(0, InvDocument::where('type', 'reversal')->count());
    }

    public function test_posted_document_cannot_be_edited(): void
    {
        $item = $this->liquor();
        $doc = $this->poster->post($this->doc('purchase', null, 'Main Store', [[$item, 100, 2]]), $this->user);

        $this->expectException(LogicException::class);
        $doc->update(['notes' => 'changed']);
    }
}
