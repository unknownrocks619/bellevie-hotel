<?php

namespace Tests\Feature\Sheet;

use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Company statement. "Stays in" has two kinds of choice:
 *  - "At least", "At most" and "Exactly" a number of days list the stays by how long they lasted (arrival and departure day both
 *    counted); each row is the whole stay.
 *  - "This month" / "Last month", like "Arrived to", cut each stay to that period: From, To, Days and Billed count only the part
 *    inside it, while Paid and Due stay the stay's real balance.
 * The screen, the print and the CSV agree.
 */
class CompanyStatementPeriodTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Carbon::setTestNow('2026-12-14 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::create(['name' => 'Super ' . uniqid(), 'email' => uniqid('cp') . '@example.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'is_active' => true]);
    }

    private function company(): Company
    {
        return Company::create(['name' => 'TMB ' . uniqid(), 'invoice_type' => 'collate', 'is_active' => true]);
    }

    /** In the house since $from (or checked out on $out, the day they leave), 100 a night. */
    private function stay(Company $c, string $guest, string $from, ?string $out = null, array $more = []): Stay
    {
        $b = Building::create(['name' => 'BV' . uniqid()]);
        $room = $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => (string) random_int(100, 999)]);

        return Stay::create($more + ['room_id' => $room->id, 'guest_name' => $guest, 'company_id' => $c->id, 'arrival_date' => $from, 'rate' => 100, 'pax' => 1,
            'status' => $out ? 'checked_out' : 'in_house', 'checked_out_on' => $out]);
    }

    private function rows(User $u, Company $c, array $q = []): array
    {
        $page = $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get(route('admin.sheet.companies.show', [$c] + $q + ['status' => 'all']))->assertOk();

        return collect($page->viewData('rows')->items())->mapWithKeys(fn ($r) => [$r['stay']->guest_name => $r])->all();
    }

    public function test_at_least_30_days_lists_the_stays_that_lasted_that_long(): void
    {
        $u = $this->admin();
        $c = $this->company();
        // the hotel's examples, counting the day of arrival and the day of departure
        $this->stay($c, 'Fourth Of November', '2026-11-04', '2026-12-03');   // 30 days
        $this->stay($c, 'Eleventh To Tenth', '2026-11-11', '2026-12-10');    // 30 days
        $this->stay($c, 'Eleventh To Fifth', '2026-11-11', '2026-12-05');    // 25 days
        $this->stay($c, 'Long Ago', '2026-08-01', '2026-10-15');             // long enough, however long ago

        $rows = $this->rows($u, $c, ['period' => 'at_least', 'days' => '30']);

        $this->assertEqualsCanonicalizing(['Fourth Of November', 'Eleventh To Tenth', 'Long Ago'], array_keys($rows));
        $p = $rows['Fourth Of November']['p'];
        $this->assertFalse($p['cut'], 'the row is the whole stay, not a slice of it');
        $this->assertSame('2026-11-04', $p['from']->toDateString());
        $this->assertSame('2026-12-03', $p['to']->toDateString());
        $this->assertSame(29, $p['days'], 'the Days column still counts nights for a guest who has left');

        $page = $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get(route('admin.sheet.companies.show', [$c, 'period' => 'at_least', 'days' => '30', 'status' => 'all']))->assertOk();
        $page->assertSee('At least')->assertSee('At most')->assertSee('Exactly')->assertSee('id="cpDays"', false)->assertDontSee('Last 30 days')->assertDontSee('count only this period', false);
        $this->assertSame(3, $page->viewData('counts')['all'], 'the tabs count what is listed');
    }

    public function test_at_most_and_exactly_take_the_number_of_days_typed(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $this->stay($c, 'Fourth Of November', '2026-11-04', '2026-12-03');   // 30 days
        $this->stay($c, 'Eleventh To Fifth', '2026-11-11', '2026-12-05');    // 25 days
        $this->stay($c, 'Long Ago', '2026-08-01', '2026-10-15');             // 76 days
        $names = fn (array $q) => array_keys($this->rows($u, $c, $q));

        $this->assertEqualsCanonicalizing(['Fourth Of November', 'Eleventh To Fifth'], $names(['period' => 'at_most', 'days' => '30']), '30 days is "at most 30"');
        $this->assertSame(['Fourth Of November'], $names(['period' => 'exactly', 'days' => '30']));
        $this->assertSame(['Eleventh To Fifth'], $names(['period' => 'exactly', 'days' => '25']), 'any number, not only the old presets');
        $this->assertSame(['Long Ago'], $names(['period' => 'at_least', 'days' => '31']));
        $this->assertCount(3, $names(['period' => 'at_least']), 'no number typed: nothing is filtered yet');
        $this->assertCount(3, $names(['period' => 'at_least', 'days' => '0']), 'nonsense is no number');
    }

    public function test_the_days_box_is_always_there_blank_and_open_only_for_a_length_choice(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $this->stay($c, 'Somebody', '2026-11-04');
        $page = fn (array $q) => $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get(route('admin.sheet.companies.show', [$c] + $q + ['status' => 'all']))->assertOk()->getContent();
        $box = function (array $q) use ($page): array {
            preg_match('/<input[^>]*id="cpDays"[^>]*>/', $page($q), $m);
            preg_match('/value="([^"]*)"/', $m[0] ?? '', $v);

            return [$v[1] ?? null, str_contains($m[0] ?? '', ' disabled')];
        };

        $this->assertSame(['', true], $box([]), 'there from the start, blank, closed');
        $this->assertSame(['', true], $box(['period' => 'this_month', 'days' => '30']), 'a month takes no number');
        $this->assertSame(['', false], $box(['period' => 'at_most']), 'open and still blank: the number is the hotel\'s to type');
        $this->assertSame(['45', false], $box(['period' => 'exactly', 'days' => '45']));
        // picking a choice does not run the filter by itself
        preg_match('/<select id="cpPeriod"[^>]*>/', $page([]), $select);
        $this->assertStringContainsString('cpStaysIn(this)', $select[0]);
    }

    public function test_there_is_no_as_of_box_on_the_statement(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $this->stay($c, 'Somebody', '2026-11-04');

        $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get(route('admin.sheet.companies.show', $c))->assertOk()
            ->assertDontSee('<input type="date" name="date"', false)->assertDontSee('As of</label>', false);
    }

    public function test_a_guest_still_here_is_counted_only_for_the_days_already_spent(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $this->stay($c, 'Thirty Today', '2026-11-15');        // 15/11 to 14/12
        $this->stay($c, 'One Day Short', '2026-11-16');
        $this->stay($c, 'Booked For Long', '2026-12-01', null, ['planned_departure' => '2026-12-31']);   // 14 days so far
        $names = fn (array $q) => array_keys($this->rows($u, $c, $q));

        $this->assertSame(['Thirty Today'], $names(['period' => 'at_least', 'days' => '30']), 'a planned departure does not make the stay longer');
        $this->assertSame(['Booked For Long'], $names(['period' => 'exactly', 'days' => '14']));
        $this->assertCount(3, $names(['period' => 'at_least', 'days' => '14']));
        $this->assertCount(0, $names(['period' => 'at_least', 'days' => '60']));
        // "As of" a day ahead draws the figures to that day, but those days have not been spent yet
        $this->assertSame(['Thirty Today'], $names(['period' => 'at_least', 'days' => '30', 'date' => '2026-12-31']));
        // "As of" a day behind counts up to that day
        $this->assertSame([], $names(['period' => 'at_least', 'days' => '30', 'date' => '2026-12-13']));
    }

    public function test_this_month_counts_only_the_days_inside_the_period_and_leaves_the_balance_alone(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $s = $this->stay($c, 'Long Stayer', '2026-10-25');
        Payment::create(['amount' => 285, 'paid_on' => '2026-11-02', 'method' => 'cash'])->allocations()->create(['stay_id' => $s->id, 'amount' => 285]);

        $whole = $this->rows($u, $c)['Long Stayer'];
        $month = $this->rows($u, $c, ['period' => 'this_month'])['Long Stayer'];

        $this->assertSame(51, $whole['fig']['days'], '25/10 to 14/12, both days counted');
        $this->assertSame(14, $month['p']['days']);
        $this->assertSame('2026-12-01', $month['p']['from']->toDateString(), 'From starts with the period, not the arrival');
        $this->assertSame('2026-12-14', $month['p']['to']->toDateString());
        $this->assertEquals(1400, $month['p']['total'], 'Billed = the 14 days only');
        $this->assertEquals($whole['fig']['paid'], $month['fig']['paid']);
        $this->assertEquals($whole['fig']['due'], $month['fig']['due'], 'Paid and Due are the real balance');
        $this->assertEquals($whole['unbilled'], $month['unbilled'], 'what can still be invoiced is not cut either');
        $this->assertSame(4815.0, (float) $month['fig']['due']);
    }

    public function test_arrived_to_stops_the_stay_at_that_date_and_arrived_from_keeps_the_arrival(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $this->stay($c, 'November Guest', '2026-11-01');
        $this->stay($c, 'October Guest', '2026-10-25');

        $rows = $this->rows($u, $c, ['from' => '2026-11-01', 'to' => '2026-12-10']);

        $this->assertSame(['November Guest'], array_keys($rows), 'arrived inside the dates');
        $p = $rows['November Guest']['p'];
        $this->assertSame('2026-11-01', $p['from']->toDateString());
        $this->assertSame('2026-12-10', $p['to']->toDateString(), 'not 14/12: the stay is cut where the dates end');
        $this->assertSame(40, $p['days'], '1/11 to 10/12 with both days');
        $this->assertEquals(4000, $p['total']);
    }

    public function test_without_a_period_the_rows_are_the_whole_stay_as_before(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $this->stay($c, 'Whole Stay', '2026-12-01');

        $r = $this->rows($u, $c)['Whole Stay'];

        $this->assertFalse($r['p']['cut']);
        $this->assertSame('2026-12-01', $r['p']['from']->toDateString());
        $this->assertSame('2026-12-14', $r['p']['to']->toDateString());
        $this->assertSame($r['fig']['days'], $r['p']['days']);
        $this->assertEquals($r['fig']['total'], $r['p']['total']);
    }

    public function test_arrived_from_alone_cuts_nothing_and_arrived_to_alone_says_up_to(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $this->stay($c, 'November Guest', '2026-11-01');
        $act = fn (array $q) => $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get(route('admin.sheet.companies.show', [$c] + $q + ['status' => 'all']))->assertOk();

        $from = $act(['from' => '2026-10-01']);
        $from->assertDontSee('count only this period', false);
        $r = $from->viewData('rows')->items()[0];
        $this->assertFalse($r['p']['cut']);
        $this->assertSame($r['fig']['days'], $r['p']['days']);

        $act(['to' => '2026-12-10'])->assertSee('Up to 10/12/2026')->assertSee('count only this period', false);
    }

    public function test_the_period_and_the_dates_work_together_as_and(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $this->stay($c, 'Early', '2026-10-20');
        $this->stay($c, 'Recent', '2026-11-10');

        $this->assertSame(['Recent'], array_keys($this->rows($u, $c, ['period' => 'last_month', 'from' => '2026-11-05'])), 'in November AND arrived from 5/11');
        $both = $this->rows($u, $c, ['period' => 'last_month', 'from' => '2026-10-01', 'to' => '2026-11-25']);
        $this->assertEqualsCanonicalizing(['Early', 'Recent'], array_keys($both));
        $this->assertSame('2026-11-25', $both['Early']['p']['to']->toDateString(), 'the window is where both end: 1/11 to 25/11');
        $this->assertSame('2026-11-01', $both['Early']['p']['from']->toDateString());
        $this->assertSame(25, $both['Early']['p']['days']);
    }

    public function test_extras_count_only_when_charged_inside_the_period(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $s = $this->stay($c, 'Big Spender', '2026-11-20');
        Charge::create(['stay_id' => $s->id, 'kind' => 'resto', 'amount' => 30, 'charged_on' => '2026-11-25']);
        Charge::create(['stay_id' => $s->id, 'kind' => 'laundry', 'amount' => 12, 'charged_on' => '2026-12-10']);

        $p = $this->rows($u, $c, ['period' => 'this_month'])['Big Spender']['p'];

        $this->assertEquals(12, $p['charges'], 'only the laundry of 10/12');
        $this->assertEquals(0, $p['resto']);
        $this->assertEquals(1400 + 12, $p['total']);
        $this->assertEquals(42, $this->rows($u, $c)['Big Spender']['fig']['charges'], 'both, without a period');
    }

    public function test_a_guest_who_left_inside_the_period_stops_at_their_last_night_and_one_who_left_before_it_is_not_listed(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $this->stay($c, 'Left Inside', '2026-11-28', '2026-12-09');     // last night 8/12
        $this->stay($c, 'Left Before', '2026-11-20', '2026-12-01');     // last night 30/11: nothing in December
        $this->stay($c, 'Still Here', '2026-12-12');

        $rows = $this->rows($u, $c, ['period' => 'this_month']);

        $this->assertEqualsCanonicalizing(['Left Inside', 'Still Here'], array_keys($rows));
        $in = $rows['Left Inside']['p'];
        $this->assertSame('2026-12-01', $in['from']->toDateString());
        $this->assertSame('2026-12-09', $in['to']->toDateString(), 'the check-out day, as the page shows it for a guest who left');
        $this->assertSame(8, $in['days']);
        $this->assertEquals(800, $in['total']);
        $this->assertSame(3, $rows['Still Here']['p']['days']);
    }

    public function test_the_screen_says_what_is_cut_and_totals_the_period_billed(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $this->stay($c, 'Long Stayer', '2026-10-25');
        $this->stay($c, 'Other Guest', '2026-12-01');
        $act = fn (array $q) => $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get(route('admin.sheet.companies.show', [$c] + $q + ['status' => 'all']))->assertOk();

        $page = $act(['period' => 'this_month']);
        $page->assertSee('count only this period', false)->assertSee('01/12/2026')->assertSee('14/12/2026');
        $this->assertEquals(1400 + 1400, $page->viewData('shown')['billed'], 'the footer adds the period figures');
        $this->assertEquals(5100 + 1400, $page->viewData('sum')['billed'], 'the cards at the top stay the real totals');

        $act([])->assertDontSee('count only this period', false);
    }

    public function test_the_csv_and_the_print_follow_the_period(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $this->stay($c, 'Long Stayer', '2026-10-25');
        $act = fn (string $route, array $q) => $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get(route($route, [$c] + $q + ['status' => 'all']));

        $csv = $act('admin.sheet.companies.csv', ['period' => 'this_month'])->assertOk()->streamedContent();
        $line = collect(preg_split('/\r?\n/', trim($csv)))->first(fn ($l) => str_contains($l, 'Long Stayer'));
        $cols = str_getcsv($line);
        $this->assertSame(['2026-12-01', '2026-12-14', '14'], [$cols[3], $cols[4], $cols[5]], 'From, To and Days of the period');
        $this->assertSame('1400', (string) (float) $cols[11], 'Billed of the period');

        $saved = $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->post(route('admin.sheet.companies.print', [$c, 'period' => 'this_month', 'status' => 'all']))->assertRedirect()->headers->get('Location');
        $print = $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get($saved)->assertOk();
        $print->assertSee('01/12/2026')->assertSee('count only this period', false);
        $this->assertStringNotContainsString('25/10/2026', $print->getContent());

        // a length is not a period: the print says it in words and keeps each stay whole
        $saved = $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->post(route('admin.sheet.companies.print', [$c, 'period' => 'at_most', 'days' => '60', 'status' => 'all']))->assertRedirect()->headers->get('Location');
        $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get($saved)->assertOk()
            ->assertSee('Stayed at most 60 days')->assertSee('25/10/2026')->assertDontSee('count only this period', false);

        // a choice with no number filtered nothing, so the print does not claim it did
        $saved = $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->post(route('admin.sheet.companies.print', [$c, 'period' => 'at_least', 'status' => 'all']))->assertRedirect()->headers->get('Location');
        $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get($saved)->assertOk()->assertDontSee('Stays in At least')->assertDontSee('Stayed at least');
    }

    public function test_due_is_green_for_guests_in_house_red_for_checked_out_and_the_total_is_split(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $here = $this->stay($c, 'Still Here', '2026-12-10');                        // 5 days so far, 500 due
        $owes = $this->stay($c, 'Left Owing', '2026-11-20', '2026-11-22');          // 200 due
        $paid = $this->stay($c, 'Left Paid', '2026-12-01', '2026-12-05');           // 400, all paid
        Payment::create(['amount' => 400, 'paid_on' => '2026-12-06', 'method' => 'cash'])->allocations()->create(['stay_id' => $paid->id, 'amount' => 400]);
        $act = fn (array $q) => $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get(route('admin.sheet.companies.show', [$c] + $q + ['status' => 'all']))->assertOk()->getContent();
        $due = function (string $html, Stay $s): array {
            preg_match('#<tr data-stay="' . $s->id . '".*?</tr>#s', $html, $row);
            preg_match('#<td class="r fw-bold" style="color:(\#[0-9A-F]{6})">([\d,.\-]+)#', $row[0] ?? '', $m);

            return [$m[1] ?? null, $m[2] ?? null];
        };
        $split = function (string $html, string $which): array {
            preg_match('#<tr class="cp-split" data-split="' . $which . '">(.*?)</tr>#s', $html, $row);
            preg_match_all('#<td[^>]*>(.*?)</td>#s', $row[1] ?? '', $cells);

            return array_values(array_filter(array_map(fn ($v) => trim(strip_tags($v)), $cells[1]), fn ($v) => $v !== ''));
        };

        $html = $act([]);
        $this->assertSame(['#15803D', '500.00'], $due($html, $here), 'in house: green');
        $this->assertSame(['#B91C1C', '200.00'], $due($html, $owes), 'checked out: red');
        $this->assertSame(['#B91C1C', '0.00'], $due($html, $paid), 'checked out stays red when nothing is owed');
        $this->assertSame(['In house · 1', '500.00', '0.00', '500.00'], $split($html, 'in'), 'billed, paid, due');
        $this->assertSame(['Checked out · 2', '600.00', '400.00', '200.00'], $split($html, 'out'));

        // the breakdown follows the filters like the total above it
        $filtered = $act(['q' => 'Left Owing']);
        $this->assertSame(['In house · 0', '0.00', '0.00', '0.00'], $split($filtered, 'in'));
        $this->assertSame(['Checked out · 1', '200.00', '0.00', '200.00'], $split($filtered, 'out'));
    }

    public function test_figures_within_with_no_limits_is_the_stays_figures(): void
    {
        $c = $this->company();
        $s = $this->stay($c, 'Plain', '2026-12-01');
        Charge::create(['stay_id' => $s->id, 'kind' => 'resto', 'amount' => 25, 'charged_on' => '2026-12-05']);
        $s->load('charges');
        $asOf = Carbon::parse('2026-12-14');

        $w = $s->figuresWithin($asOf, null, null);
        $f = $s->figures($asOf);

        $this->assertSame($f['days'], $w['days']);
        foreach (['room', 'resto', 'laundry', 'other', 'charges', 'total'] as $k) {
            $this->assertEquals($f[$k], $w[$k], $k);
        }
        $this->assertSame(0, $s->figuresWithin($asOf, Carbon::parse('2026-12-20'), Carbon::parse('2026-12-25'))['days'], 'a period after today has no days yet');
    }
}
