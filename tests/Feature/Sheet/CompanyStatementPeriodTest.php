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
 * Company statement: "Stays in" (last 7 days...) and "Arrived from / to" cut each stay to that period. The list is the stays that were
 * in the house in it; From, To, Days and Billed count only the part inside it (a guest of 53 days shows 7 under "Last 7 days"), while Paid
 * and Due stay the stay's real balance. The screen, the print and the CSV agree.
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

    public function test_last_7_days_counts_only_the_days_inside_the_period_and_leaves_the_balance_alone(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $s = $this->stay($c, 'Long Stayer', '2026-10-25');
        Payment::create(['amount' => 285, 'paid_on' => '2026-11-02', 'method' => 'cash'])->allocations()->create(['stay_id' => $s->id, 'amount' => 285]);

        $whole = $this->rows($u, $c)['Long Stayer'];
        $week = $this->rows($u, $c, ['period' => '7'])['Long Stayer'];

        $this->assertSame(51, $whole['fig']['days'], '25/10 to 14/12, both days counted');
        $this->assertSame(7, $week['p']['days']);
        $this->assertSame('2026-12-08', $week['p']['from']->toDateString(), 'From starts with the period, not the arrival');
        $this->assertSame('2026-12-14', $week['p']['to']->toDateString());
        $this->assertEquals(700, $week['p']['total'], 'Billed = the 7 days only');
        $this->assertEquals($whole['fig']['paid'], $week['fig']['paid']);
        $this->assertEquals($whole['fig']['due'], $week['fig']['due'], 'Paid and Due are the real balance');
        $this->assertEquals($whole['unbilled'], $week['unbilled'], 'what can still be invoiced is not cut either');
        $this->assertSame(4815.0, (float) $week['fig']['due']);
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
        $this->stay($c, 'Early', '2026-12-01');
        $this->stay($c, 'Recent', '2026-12-10');

        $this->assertSame(['Recent'], array_keys($this->rows($u, $c, ['period' => '7', 'from' => '2026-12-09'])), 'in the last 7 days AND arrived from 9/12');
        $both = $this->rows($u, $c, ['period' => '7', 'from' => '2026-12-01', 'to' => '2026-12-11']);
        $this->assertEqualsCanonicalizing(['Early', 'Recent'], array_keys($both));
        $this->assertSame('2026-12-11', $both['Early']['p']['to']->toDateString(), 'the window is where both end: 8/12 to 11/12');
        $this->assertSame('2026-12-08', $both['Early']['p']['from']->toDateString());
        $this->assertSame(4, $both['Early']['p']['days']);
    }

    public function test_extras_count_only_when_charged_inside_the_period(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $s = $this->stay($c, 'Big Spender', '2026-11-20');
        Charge::create(['stay_id' => $s->id, 'kind' => 'resto', 'amount' => 30, 'charged_on' => '2026-11-25']);
        Charge::create(['stay_id' => $s->id, 'kind' => 'laundry', 'amount' => 12, 'charged_on' => '2026-12-10']);

        $p = $this->rows($u, $c, ['period' => '7'])['Big Spender']['p'];

        $this->assertEquals(12, $p['charges'], 'only the laundry of 10/12');
        $this->assertEquals(0, $p['resto']);
        $this->assertEquals(700 + 12, $p['total']);
        $this->assertEquals(42, $this->rows($u, $c)['Big Spender']['fig']['charges'], 'both, without a period');
    }

    public function test_a_guest_who_left_inside_the_period_stops_at_their_last_night_and_one_who_left_before_it_is_not_listed(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $this->stay($c, 'Left Inside', '2026-12-05', '2026-12-09');     // last night 8/12
        $this->stay($c, 'Left Before', '2026-12-01', '2026-12-08');     // last night 7/12: nothing on 8/12 to 14/12
        $this->stay($c, 'Still Here', '2026-12-12');

        $rows = $this->rows($u, $c, ['period' => '7']);

        $this->assertEqualsCanonicalizing(['Left Inside', 'Still Here'], array_keys($rows));
        $in = $rows['Left Inside']['p'];
        $this->assertSame('2026-12-08', $in['from']->toDateString());
        $this->assertSame('2026-12-09', $in['to']->toDateString(), 'the check-out day, as the page shows it for a guest who left');
        $this->assertSame(1, $in['days']);
        $this->assertEquals(100, $in['total']);
        $this->assertSame(3, $rows['Still Here']['p']['days']);
    }

    public function test_the_screen_says_what_is_cut_and_totals_the_period_billed(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $this->stay($c, 'Long Stayer', '2026-10-25');
        $this->stay($c, 'Other Guest', '2026-12-01');
        $act = fn (array $q) => $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get(route('admin.sheet.companies.show', [$c] + $q + ['status' => 'all']))->assertOk();

        $page = $act(['period' => '7']);
        $page->assertSee('count only this period', false)->assertSee('08/12/2026')->assertSee('14/12/2026');
        $this->assertEquals(700 + 700, $page->viewData('shown')['billed'], 'the footer adds the period figures');
        $this->assertEquals(5100 + 1400, $page->viewData('sum')['billed'], 'the cards at the top stay the real totals');

        $act([])->assertDontSee('count only this period', false);
    }

    public function test_the_csv_and_the_print_follow_the_period(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $this->stay($c, 'Long Stayer', '2026-10-25');
        $act = fn (string $route, array $q) => $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get(route($route, [$c] + $q + ['status' => 'all']));

        $csv = $act('admin.sheet.companies.csv', ['period' => '7'])->assertOk()->streamedContent();
        $line = collect(preg_split('/\r?\n/', trim($csv)))->first(fn ($l) => str_contains($l, 'Long Stayer'));
        $cols = str_getcsv($line);
        $this->assertSame(['2026-12-08', '2026-12-14', '7'], [$cols[3], $cols[4], $cols[5]], 'From, To and Days of the period');
        $this->assertSame('700', (string) (float) $cols[11], 'Billed of the period');

        $saved = $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->post(route('admin.sheet.companies.print', [$c, 'period' => '7', 'status' => 'all']))->assertRedirect()->headers->get('Location');
        $print = $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get($saved)->assertOk();
        $print->assertSee('08/12/2026')->assertSee('count only this period', false);
        $this->assertStringNotContainsString('25/10/2026', $print->getContent());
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
