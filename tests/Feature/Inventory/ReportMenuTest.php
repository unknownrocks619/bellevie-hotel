<?php

namespace Tests\Feature\Inventory;

use App\Http\Controllers\Admin\Inventory\ReportController;
use App\Models\UserPreference;

/** Inventory reports open as a grid of reports; a report shows only itself. */
class ReportMenuTest extends InventoryTestCase
{
    private const AREA = 'admin.inventory.reports.index';

    private function url(array $query = []): string
    {
        return route(self::AREA, $query);
    }

    /** The addresses of the cards in the grid, by report. */
    private function cards(string $html): array
    {
        preg_match_all('/<a class="sg-card" href="([^"]+)"/', $html, $found);
        $out = [];
        foreach ($found[1] as $href) {
            parse_str((string) parse_url(html_entity_decode($href), PHP_URL_QUERY), $query);
            $out[$query['report']] = $query;
        }

        return $out;
    }

    public function test_the_bare_page_is_a_grid_of_every_report_and_shows_no_report(): void
    {
        $this->actingAs($this->superAdmin());

        $page = $this->get($this->url())->assertOk()
            ->assertSee('Choose a report')
            ->assertDontSee('class="iv-tabs"', false)
            ->assertDontSee('Food consumption')
            ->assertDontSee('Export CSV');
        foreach (ReportController::REPORTS as $label) {
            $page->assertSee($label);
        }
        $this->assertSame(array_keys(ReportController::REPORTS), array_keys($this->cards($page->getContent())));
        // every report has its own picture and a line saying what it shows
        $this->assertSame(array_keys(ReportController::REPORTS), array_keys(ReportController::CARDS));

        $this->get($this->url(['report' => 'nonsense']))->assertOk()->assertSee('Choose a report');
    }

    public function test_an_opened_report_shows_only_itself_and_goes_back_to_the_grid(): void
    {
        $this->actingAs($this->superAdmin());

        foreach (ReportController::REPORTS as $key => $label) {
            $html = $this->get($this->url(['report' => $key]))->assertOk()
                ->assertDontSee('class="iv-tabs"', false)
                ->assertDontSee('Choose a report')
                ->assertSee('<a href="' . $this->url() . '" class="ph-back"', false)
                ->assertSee('<a href="' . $this->url() . '">Inventory reports</a>', false)
                ->assertSee('<span class="here" aria-current="page">' . e($label) . '</span>', false)
                ->getContent();
            $this->assertSame([], $this->cards($html));
        }
    }

    public function test_the_grid_never_jumps_to_the_last_report_and_keeps_the_chosen_dates(): void
    {
        $this->actingAs($user = $this->superAdmin());
        $dates = ['from' => '2026-10-01', 'to' => '2026-10-31'];
        $report = $this->url(['report' => 'purchases'] + $dates);
        $this->get($report)->assertOk();

        // Back from the report, a sidebar click with the old restore flag, and a visit from elsewhere
        $back = $this->get($this->url(), ['referer' => $report])->assertOk()->assertSee('Choose a report');
        $this->get($this->url(['restore' => 1]))->assertOk()->assertSee('Choose a report');
        $this->get($this->url(), ['referer' => url('/admin')])->assertOk()->assertSee('Choose a report');

        $this->assertEquals(['report' => 'purchases'] + $dates, UserPreference::read($user, self::AREA));
        $cards = $this->cards($back->getContent());
        // the other reports about buying open on the same dates; a monthly one has no use for them
        $this->assertEquals(['report' => 'purchased'] + $dates, $cards['purchased']);
        $this->assertSame(['report' => 'consumption'], $cards['consumption']);
    }

    public function test_the_chosen_month_and_location_are_carried_by_the_cards_that_use_them(): void
    {
        $this->actingAs($this->superAdmin());
        $location = (string) $this->loc('Main Store')->id;
        $this->get($this->url(['report' => 'wastage', 'month' => '2026-11', 'location' => $location]))->assertOk();

        $cards = $this->cards($this->get($this->url())->assertOk()->getContent());

        $this->assertEquals(['report' => 'loss', 'month' => '2026-11', 'location' => $location], $cards['loss']);
        $this->assertEquals(['report' => 'valuation', 'location' => $location], $cards['valuation']);
        $this->assertEquals(['report' => 'orders', 'location' => $location], $cards['orders']);
    }
}
