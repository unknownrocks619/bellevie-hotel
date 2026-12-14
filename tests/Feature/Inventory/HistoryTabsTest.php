<?php

namespace Tests\Feature\Inventory;

use App\Models\InvDocument;
use App\Models\User;

/**
 * The "<record> | History" tabs on inventory pages: the record tab must open the record's own page
 * (a bar sheet → its bar and day, a count → its count sheet), and inventory history pages keep the inventory links.
 */
class HistoryTabsTest extends InventoryTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->superAdmin();
    }

    private function doc(string $type, string $location): InvDocument
    {
        return InvDocument::create([
            'type' => $type, 'number' => InvDocument::nextNumber($type), 'status' => 'draft', 'doc_date' => '2026-12-05',
            'from_location_id' => $this->loc($location)->id, 'created_by' => $this->admin->id,
        ]);
    }

    private function historyUrl(InvDocument $doc): string
    {
        return route('admin.history.index', ['module' => 'inventory_counts', 'subject_type' => InvDocument::class, 'subject_id' => $doc->id]);
    }

    public function test_bar_sheet_page_tabs_belong_to_that_days_sheet(): void
    {
        $doc = $this->doc('bar_sheet', 'Bar');
        $this->actingAs($this->admin)->get(route('admin.inventory.bar-sheet.show', [$this->loc('Bar'), '2026-12-05']))
            ->assertOk()->assertSee($doc->number)->assertSee(e($this->historyUrl($doc)), false);
    }

    public function test_bar_sheet_day_without_a_sheet_has_no_history_tab(): void
    {
        $this->actingAs($this->admin)->get(route('admin.inventory.bar-sheet.show', [$this->loc('Bar'), '2026-12-04']))
            ->assertOk()->assertDontSee('subject_type=', false);
    }

    public function test_bar_sheet_history_links_back_to_the_sheet_and_keeps_inventory_links(): void
    {
        $doc = $this->doc('bar_sheet', 'Bar');
        $sheetUrl = route('admin.inventory.bar-sheet.show', [$this->loc('Bar'), '2026-12-05']);
        $this->actingAs($this->admin)->get($this->historyUrl($doc))
            ->assertOk()->assertSee('href="' . $sheetUrl . '"', false)->assertSee('tn-nav', false);
        $this->get($sheetUrl)->assertOk();
    }

    public function test_count_history_links_back_to_the_count_sheet(): void
    {
        $doc = $this->doc('count', 'Main Store');
        $this->actingAs($this->admin)->get($this->historyUrl($doc))
            ->assertOk()->assertSee('href="' . route('admin.inventory.counts.show', $doc) . '"', false);
    }

    public function test_other_history_pages_have_no_inventory_links(): void
    {
        $this->actingAs($this->admin)->get(route('admin.history.index', ['module' => 'rooms']))->assertOk()->assertDontSee('aria-label="Inventory"', false);
    }
}
