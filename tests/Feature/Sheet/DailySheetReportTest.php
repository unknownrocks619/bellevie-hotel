<?php

namespace Tests\Feature\Sheet;

use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Payment;
use App\Models\Sheet\PaymentAllocation;
use App\Models\Sheet\Status;
use App\Models\Sheet\Stay;
use App\Models\Sheet\Tag;
use App\Models\User;
use App\Services\TwoFactor;
use App\Support\AdminNav;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Analytics → Daily Sheet report.
 *
 * Today is Sunday 20 December 2026. Two buildings (RA, RB). Rates and money:
 *
 *  Alice  individual  RA 101  10/12 → 13/12, left    3 days × 100 = 300 + resto 20 = 320, paid 320 cash on 13/12        due   0
 *  Bob    MSF         RA 102  15/12 → in house       6 days   ×  80 = 480 + laundry 10 = 490, paid 100 transfer on 16/12  due 390
 *  Carol  WHO         RB 201  22/12, reserved        nothing billed yet
 *  Dan    MSF         RB 202  01/11 → 04/11, left    3 days   ×  50 = 150, unpaid                                         due 150
 *  Eve    individual  RB 203  12/12, cancelled
 */
class DailySheetReportTest extends TestCase
{
    use DatabaseTransactions;

    private Company $msf;
    private Company $who;
    private Building $ra;
    private Building $rb;

    /** @var array<string, Stay> */
    private array $s = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Setting::set('sheet_auto_continue', '0');
        Setting::set('currency_symbol', '$');
        Carbon::setTestNow('2026-12-20 10:00:00');
        Status::flush();
        Stay::query()->delete();   // inside the transaction: only the fixture counts
        $this->fixture();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function fixture(): void
    {
        $this->msf = Company::create(['name' => 'MSF ' . uniqid(), 'invoice_type' => 'individual', 'is_active' => true]);
        $this->who = Company::create(['name' => 'WHO ' . uniqid(), 'invoice_type' => 'individual', 'is_active' => true]);
        $this->ra = Building::create(['name' => 'Report A ' . uniqid(), 'code' => 'RA', 'is_active' => true, 'sort_order' => 1]);
        $this->rb = Building::create(['name' => 'Report B ' . uniqid(), 'code' => 'RB', 'is_active' => true, 'sort_order' => 2]);
        $fa = $this->ra->floors()->create(['number' => 1]);
        $fb = $this->rb->floors()->create(['number' => 2]);
        $rooms = [];
        foreach ([['101', $this->ra, $fa], ['102', $this->ra, $fa], ['201', $this->rb, $fb], ['202', $this->rb, $fb], ['203', $this->rb, $fb]] as [$n, $b, $f]) {
            $rooms[$n] = $f->rooms()->create(['building_id' => $b->id, 'number' => $n]);
        }
        $rooms['102']->tags()->attach(Tag::create(['name' => 'Suite ' . uniqid(), 'color' => '#000000'])->id);

        $make = fn (string $key, string $room, array $more) => $this->s[$key] = Stay::create(array_merge(['room_id' => $rooms[$room]->id, 'guest_name' => ucfirst($key) . ' Guest', 'pax' => 1], $more));
        $make('alice', '101', ['arrival_date' => '2026-12-10', 'planned_departure' => '2026-12-13', 'checked_out_on' => '2026-12-13', 'status' => 'checked_out', 'rate' => 100]);
        $make('bob', '102', ['arrival_date' => '2026-12-15', 'planned_departure' => '2026-12-25', 'status' => 'in_house', 'rate' => 80, 'pax' => 2, 'company_id' => $this->msf->id]);
        $make('carol', '201', ['arrival_date' => '2026-12-22', 'planned_departure' => '2026-12-24', 'status' => 'reserved', 'rate' => 90, 'company_id' => $this->who->id]);
        $make('dan', '202', ['arrival_date' => '2026-11-01', 'planned_departure' => '2026-11-04', 'checked_out_on' => '2026-11-04', 'status' => 'checked_out', 'rate' => 50, 'company_id' => $this->msf->id]);
        $make('eve', '203', ['arrival_date' => '2026-12-12', 'status' => 'cancelled', 'rate' => 70]);

        $this->charge('alice', 'resto', 20, '2026-12-11');
        $this->charge('bob', 'laundry', 10, '2026-12-17');
        $this->payment('alice', 320, 'cash', '2026-12-13');
        $this->payment('bob', 100, 'bank_transfer', '2026-12-16');
    }

    private function charge(string $who, string $kind, float $amount, string $on): void
    {
        Charge::create(['stay_id' => $this->s[$who]->id, 'kind' => $kind, 'amount' => $amount, 'charged_on' => $on]);
    }

    private function payment(string $who, float $amount, string $method, string $on): void
    {
        $p = Payment::create(['method' => $method, 'amount' => $amount, 'paid_on' => $on, 'company_id' => $this->s[$who]->company_id]);
        PaymentAllocation::create(['payment_id' => $p->id, 'stay_id' => $this->s[$who]->id, 'amount' => $amount]);
    }

    private function user(array $perms = [], string $role = 'staff'): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('dsr') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(User $u): static
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function page(array $query = [], ?User $u = null)
    {
        return $this->act($u ?? $this->user([], 'super_admin'))->get(route('admin.analytics.daily-sheet', $query));
    }

    /** A generated report for December, unless the query says otherwise. */
    private function report(array $query = [], ?User $u = null)
    {
        return $this->page($query + ['run' => 1, 'from' => '2026-12-01', 'to' => '2026-12-31'], $u)->assertOk();
    }

    /** @return string[] the fixture keys of the listed guests, sorted */
    private function listed(array $query = []): array
    {
        $names = $this->report($query)->viewData('rows')->getCollection()->map(fn ($r) => strtolower(explode(' ', $r['stay']->guest_name)[0]))->all();
        sort($names);

        return $names;
    }

    private function row(array $query, string $who): array
    {
        $r = $this->report($query)->viewData('rows')->getCollection()->first(fn ($r) => $r['stay']->id === $this->s[$who]->id);
        $this->assertNotNull($r, "$who is not listed");

        return $r;
    }

    public function test_it_is_a_menu_item_of_its_own_that_staff_need_ticked(): void
    {
        $labels = fn (User $u) => array_column(AdminNav::menu($u)['Report and Analytics'] ?? [], 'label');

        $none = $this->user(['sheet.view', 'analytics_leads.view']);
        $this->page([], $none)->assertForbidden();
        $this->assertNotContains('Daily Sheet Report', $labels($none));

        $ticked = $this->user(['analytics_sheet.view']);
        $this->page([], $ticked)->assertOk();
        $this->assertSame(['Daily Sheet Report'], $labels($ticked));
        $this->assertSame(['analytics_sheet', 'view'], Permissions::forRoute('admin.analytics.daily-sheet'));

        $this->assertContains('Daily Sheet Report', $labels($this->user([], 'super_admin')));
    }

    public function test_the_page_opens_with_the_filters_only(): void
    {
        $res = $this->page()->assertOk()->assertSee('name="from"', false)->assertSee('name="to"', false)->assertSee('name="companies[]"', false)
            ->assertSee('Individual guests (no company)')->assertSee($this->msf->name)->assertSee('name="insights"', false)
            ->assertSee('name="stay[]"', false)->assertSee('name="room_status[]"', false)->assertSee('name="pay_status[]"', false)
            ->assertDontSee('Alice Guest')->assertDontSee('dsr-results', false)->assertDontSee('dsr-insights', false);

        $this->assertNull($res->viewData('rows'));
    }

    public function test_a_report_lists_the_stays_of_the_period_with_their_figures(): void
    {
        $this->assertSame(['alice', 'bob'], $this->listed());   // Dan is November, Carol only reserved, Eve cancelled

        $res = $this->report();
        $t = $res->viewData('totals');
        $this->assertEquals([2, 9, 810.0, 420.0, 390.0], [$t['stays'], $t['days'], $t['billed'], $t['paid'], $t['due']]);
        $res->assertSee('Alice Guest')->assertSee('Bob Guest')->assertDontSee('Dan Guest')->assertSee('$810.00');
    }

    public function test_billed_and_days_are_cut_to_the_period_and_the_balance_is_not(): void
    {
        $r = $this->row(['from' => '2026-12-16', 'to' => '2026-12-18'], 'bob');

        $this->assertSame(3, $r['p']['days']);
        $this->assertEquals(250.0, $r['p']['total']);      // 3 × 80 + the laundry of the 17th
        $this->assertEquals([100.0, 390.0], [$r['fig']['paid'], $r['fig']['due']]);
        $this->assertSame(['bob'], $this->listed(['from' => '2026-12-16', 'to' => '2026-12-18']));
    }

    public function test_the_dates_can_mean_arrived_or_checked_out_and_then_whole_stays_are_counted(): void
    {
        $this->assertSame(['bob'], $this->listed(['basis' => 'arrived', 'from' => '2026-12-14', 'to' => '2026-12-18']));
        $this->assertSame(6, $this->row(['basis' => 'arrived', 'from' => '2026-12-14', 'to' => '2026-12-18'], 'bob')['p']['days']);

        $this->assertSame(['alice'], $this->listed(['basis' => 'left', 'from' => '2026-12-13', 'to' => '2026-12-13']));
        $this->assertSame([], $this->listed(['basis' => 'stayed', 'from' => '2026-12-13', 'to' => '2026-12-13']));   // she left on the 13th, so no billed day of hers is the 13th
    }

    public function test_companies_and_individual_guests_alone_or_together(): void
    {
        $all = ['from' => '2026-11-01', 'to' => '2026-12-31', 'stay' => ['in_house', 'checked_out', 'reserved', 'cancelled']];

        $this->assertSame(['alice', 'bob', 'carol', 'dan', 'eve'], $this->listed($all));
        $this->assertSame(['alice', 'eve'], $this->listed($all + ['companies' => ['individual']]));
        $this->assertSame(['bob', 'carol', 'dan'], $this->listed($all + ['companies' => ['companies']]));
        $this->assertSame(['bob', 'dan'], $this->listed($all + ['companies' => [(string) $this->msf->id]]));
        $this->assertSame(['bob', 'carol', 'dan'], $this->listed($all + ['companies' => [(string) $this->msf->id, (string) $this->who->id]]));
        $this->assertSame(['alice', 'carol', 'eve'], $this->listed($all + ['companies' => ['individual', (string) $this->who->id]]));
    }

    public function test_the_three_statuses_filter_as_the_daily_sheet_words_them(): void
    {
        $this->assertSame(['carol'], $this->listed(['stay' => ['reserved']]));
        $this->assertSame(['eve'], $this->listed(['stay' => ['cancelled']]));
        $this->assertSame(['alice'], $this->listed(['stay' => ['checked_out']]));

        $this->assertSame(['bob'], $this->listed(['room_status' => ['continue']]));
        $this->assertSame(['alice'], $this->listed(['room_status' => ['checkout']]));
        $this->assertSame(['carol'], $this->listed(['stay' => ['reserved'], 'room_status' => ['checkin']]));   // expected on the 22nd, not "not arrived"

        $this->assertSame(['bob'], $this->listed(['pay_status' => ['due']]));
        $this->assertSame(['alice'], $this->listed(['pay_status' => ['paid']]));
        $this->assertSame([], $this->listed(['stay' => ['reserved'], 'pay_status' => ['paid']]));   // nothing billed yet is neither due nor paid
    }

    public function test_a_status_put_on_a_guest_by_hand_can_be_picked(): void
    {
        $vip = Status::create(['kind' => 'room', 'name' => 'VIP', 'color' => '#123456', 'sort_order' => 50, 'is_active' => true]);
        $hold = Status::create(['kind' => 'payment', 'name' => 'ON HOLD', 'color' => '#654321', 'sort_order' => 50, 'is_active' => true]);
        $this->s['bob']->update(['status_id' => $vip->id, 'payment_status_id' => $hold->id]);
        Status::flush();

        $this->assertSame(['bob'], $this->listed(['room_status' => [(string) $vip->id]]));
        $this->assertSame(['bob'], $this->listed(['pay_status' => [(string) $hold->id]]));
        $this->assertSame([], $this->listed(['pay_status' => ['due']]));
        $this->page()->assertSee('ON HOLD')->assertSee('VIP');
    }

    public function test_every_other_filter_narrows_the_list(): void
    {
        $tag = $this->s['bob']->room->tags->first()->id;

        $this->assertSame(['bob'], $this->listed(['balance' => 'owing']));
        $this->assertSame(['alice'], $this->listed(['balance' => 'settled']));
        $this->assertSame([], $this->listed(['balance' => 'credit']));
        $this->assertSame(['alice'], $this->listed(['method' => 'cash']));
        $this->assertSame(['bob'], $this->listed(['method' => 'bank_transfer']));
        $this->assertSame(['alice'], $this->listed(['extras' => 'resto']));
        $this->assertSame(['bob'], $this->listed(['extras' => 'laundry']));
        $this->assertSame(['alice', 'bob'], $this->listed(['extras' => 'any']));
        $this->assertSame([], $this->listed(['extras' => 'none']));
        $this->assertSame([], $this->listed(['invoiced' => 'full']));
        $this->assertSame(['alice', 'bob'], $this->listed(['invoiced' => 'none']));
        $this->assertSame(['alice', 'bob'], $this->listed(['building' => [(string) $this->ra->id]]));
        $this->assertSame([], $this->listed(['building' => [(string) $this->rb->id]]));
        $this->assertSame(['bob'], $this->listed(['tag' => [(string) $tag]]));
        $this->assertSame(['alice'], $this->listed(['rate_min' => 90]));
        $this->assertSame(['bob'], $this->listed(['rate_max' => 90]));
        $this->assertSame(['bob'], $this->listed(['q' => 'bob']));
        $this->assertSame(['alice'], $this->listed(['q' => '101']));
        $this->assertSame(['bob'], $this->listed(['q' => 'msf']));
        $this->assertSame([], $this->listed(['q' => 'bob', 'balance' => 'settled']));   // filters add up
    }

    public function test_dates_that_make_no_sense_give_no_report(): void
    {
        foreach ([['from' => '2026-12-10', 'to' => '2026-12-01'], ['from' => '', 'to' => '2026-12-01'], ['from' => 'nonsense', 'to' => '2026-12-01'], ['from' => '2020-01-01', 'to' => '2026-12-01']] as $dates) {
            $res = $this->page(['run' => 1] + $dates)->assertOk()->assertDontSee('dsr-results', false);
            $this->assertNull($res->viewData('rows'));
            $this->assertTrue($res->viewData('problems')->isNotEmpty());
        }
        // values that are not offered are ignored, not obeyed
        $this->assertSame(['alice', 'bob'], $this->listed(['stay' => ['nonsense'], 'balance' => 'x', 'method' => 'x', 'sort' => 'x', 'dir' => 'x', 'companies' => ['x']]));
    }

    public function test_insights_are_shown_only_when_ticked(): void
    {
        $off = $this->report()->assertDontSee('dsr-insights', false);
        $this->assertNull($off->viewData('insights'));

        $on = $this->report(['insights' => 1])->assertSee('dsr-insights', false)->assertSee('dsrBilled', false)->assertSee('dsrRooms', false);
        $i = $on->viewData('insights');

        $this->assertSame([9, 810.0, 390.0], [$i['kpi']['days'], $i['kpi']['billed'], $i['kpi']['due']]);
        $this->assertEquals(86.67, $i['kpi']['rate']);                            // room (300 + 480) ÷ 9 days
        $this->assertEquals(810.0, array_sum($i['series']['room']) + array_sum($i['series']['extras']));   // the days add up to the total
        $this->assertCount(20, $i['series']['labels']);                           // 1 to 20 December: nothing after today
        $this->assertSame(1, $i['series']['rooms'][9]);                           // 10/12: Alice
        $this->assertSame(0, $i['series']['rooms'][12]);                          // 13/12: she left, Bob not yet in
        $this->assertSame(['Room' => 780.0, 'Restaurant' => 20.0, 'Laundry' => 10.0], collect($i['mix'])->pluck('value', 'label')->all());
        $this->assertEquals(['Individual guests' => 320.0, $this->msf->name => 490.0], collect($i['companies'])->pluck('value', 'label')->all());
        $this->assertEquals(['Cash' => 320.0, 'Bank transfer' => 100.0], collect($i['methods'])->pluck('value', 'label')->all());
    }

    public function test_long_periods_are_drawn_by_week_or_month(): void
    {
        $unit = fn (string $from) => $this->report(['insights' => 1, 'from' => $from, 'to' => '2026-12-20'])->viewData('insights')['series']['unit'];

        $this->assertSame('day', $unit('2026-12-01'));
        $this->assertSame('week', $unit('2026-09-01'));
        $this->assertSame('month', $unit('2026-01-01'));
    }

    public function test_the_list_sorts_and_keeps_the_filters(): void
    {
        $first = fn (array $q) => $this->report($q)->viewData('rows')->getCollection()->first()['stay']->id;

        $this->assertSame($this->s['bob']->id, $first(['sort' => 'due', 'dir' => 'desc']));
        $this->assertSame($this->s['alice']->id, $first(['sort' => 'due', 'dir' => 'asc']));
        $this->assertSame($this->s['alice']->id, $first([]));                       // by arrival

        $this->report(['q' => 'guest', 'insights' => 1])->assertSee('q=guest', false)->assertSee('insights=1', false);
    }

    public function test_the_dates_meaning_starts_on_all_which_takes_every_case(): void
    {
        $this->assertMatchesRegularExpression('/name="basis">\s*<option value=""\s*selected>All<\/option>/', $this->page()->getContent());

        $res = $this->report(['from' => '2026-12-13', 'to' => '2026-12-13', 'insights' => 1]);
        $this->assertSame('', $res->viewData('f')['basis']);
        $this->assertSame(['alice'], $this->listed(['from' => '2026-12-13', 'to' => '2026-12-13']));   // she checked out that day, though no billed day of hers is it
        $this->assertNotNull($res->viewData('insights')['kpi']['occupancy']);
        $this->assertSame(3, $this->row(['from' => '2026-12-16', 'to' => '2026-12-18'], 'bob')['p']['days']);   // still cut to the dates
    }

    public function test_the_blank_choice_of_invoiced_and_extras_reads_all(): void
    {
        $html = $this->page()->getContent();

        foreach (['invoiced', 'extras'] as $name) {
            $this->assertMatchesRegularExpression('/name="' . $name . '">\s*<option value="">All<\/option>/', $html);
        }
        $this->assertStringNotContainsString('Invoiced or not', $html);
        $this->assertStringNotContainsString('With or without', $html);
    }

    public function test_a_page_holds_a_hundred_stays(): void
    {
        $this->moreStays(99);

        $res = $this->report();
        $this->assertSame([100, 101], [$res->viewData('rows')->count(), $res->viewData('rows')->total()]);
        $this->assertSame(1, $this->report(['page' => 2])->viewData('rows')->count());
        $this->assertSame(101, $res->viewData('totals')['stays']);
    }

    public function test_the_csv_holds_every_filtered_stay_with_its_figures(): void
    {
        $this->moreStays(99);
        $lines = $this->csv([]);

        $this->assertCount(102, $lines);   // the head and all 101, not only a page
        $this->assertSame(['Guest', 'Also in the room', 'Company', 'Building', 'Room', 'Arrival', 'Checked out', 'Planned departure', 'Stay', 'Days', 'Rate',
            'Room charge', 'Restaurant', 'Laundry', 'Other', 'Extras', 'Billed', 'Paid', 'Due', 'Rooms status', 'Payment status', 'Factures'], $lines[0]);

        $bob = $this->csv(['q' => 'bob']);
        $this->assertCount(2, $bob);
        $r = array_combine($bob[0], $bob[1]);
        $this->assertSame(['Bob Guest', $this->msf->name, 'RA', '102', '2026-12-15', '', '2026-12-25', 'In house', '6', '80.00', '480.00', '10.00', '490.00', '100.00', '390.00', 'CONTINUE', 'DUE'], [
            $r['Guest'], $r['Company'], $r['Building'], $r['Room'], $r['Arrival'], $r['Checked out'], $r['Planned departure'], $r['Stay'], $r['Days'], $r['Rate'],
            $r['Room charge'], $r['Laundry'], $r['Billed'], $r['Paid'], $r['Due'], $r['Rooms status'], $r['Payment status'],
        ]);
    }

    public function test_the_csv_needs_its_own_tick(): void
    {
        $url = route('admin.analytics.daily-sheet.csv', ['run' => 1, 'from' => '2026-12-01', 'to' => '2026-12-31', 'q' => 'bob']);
        $viewer = $this->user(['analytics_sheet.view']);

        $this->report(['q' => 'bob'], $viewer)->assertDontSee('Download CSV');
        $this->act($viewer)->get($url)->assertForbidden();

        $exporter = $this->user(['analytics_sheet.view', 'analytics_sheet.export']);
        $html = $this->report(['q' => 'bob'], $exporter)->assertSee('Download CSV')->getContent();
        $this->assertMatchesRegularExpression('#href="[^"]*/analytics/daily-sheet/csv\?q=bob[^"]*"#', $html);   // the filters go with it
        $this->act($exporter)->get($url)->assertOk()->assertDownload('daily-sheet-report-2026-12-01-to-2026-12-31.csv');
        $this->assertSame(['analytics_sheet', 'export'], Permissions::forRoute('admin.analytics.daily-sheet.csv'));
    }

    public function test_a_name_that_reads_like_a_formula_is_only_text_in_the_csv(): void
    {
        $this->s['bob']->update(['guest_name' => '=HYPERLINK("http://x")']);

        $this->assertStringStartsWith("'=", $this->csv(['q' => 'hyperlink'])[1][0]);
    }

    public function test_bad_dates_give_no_csv(): void
    {
        $query = ['run' => 1, 'from' => '2026-12-10', 'to' => '2026-12-01'];

        $this->act($this->user([], 'super_admin'))->get(route('admin.analytics.daily-sheet.csv', $query))
            ->assertRedirect(route('admin.analytics.daily-sheet', $query));
    }

    /** More guests of December, so the list runs past a page. */
    private function moreStays(int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            Stay::create(['room_id' => $this->s['alice']->room_id, 'guest_name' => "Extra $i", 'pax' => 1, 'arrival_date' => '2026-12-02', 'planned_departure' => '2026-12-03', 'checked_out_on' => '2026-12-03', 'status' => 'checked_out', 'rate' => 10]);
        }
    }

    /** @return array[] the lines of the downloaded file, the head first */
    private function csv(array $query): array
    {
        $body = $this->act($this->user([], 'super_admin'))
            ->get(route('admin.analytics.daily-sheet.csv', $query + ['run' => 1, 'from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);   // so Excel reads the accents

        $f = fopen('php://memory', 'w+');
        fwrite($f, substr($body, 3));
        rewind($f);
        $lines = [];
        while (($line = fgetcsv($f)) !== false) {
            $lines[] = $line;
        }

        return $lines;
    }

    public function test_the_report_has_no_tab_strip_and_the_other_analytics_pages_have_no_tab_for_it(): void
    {
        $this->page()->assertDontSee('<div class="ax-nav">', false);
        $this->report()->assertDontSee('<div class="ax-nav">', false);

        $traffic = $this->act($this->user([], 'super_admin'))->get(route('admin.analytics.index'))->assertOk()->getContent();
        $strip = \Illuminate\Support\Str::between($traffic, '<div class="ax-nav">', '</div>');
        $this->assertStringContainsString('Traffic', $strip);
        $this->assertStringNotContainsString('daily-sheet', $strip);
    }

    public function test_the_staff_permission_form_offers_the_report_and_saves_it(): void
    {
        $boss = $this->user([], 'super_admin');
        $staff = $this->user(['sheet.view']);

        $this->act($boss)->get(route('admin.staff.edit', $staff))->assertOk()
            ->assertSee('Report and Analytics')->assertSee('Daily Sheet report')
            ->assertSee('value="analytics_sheet.view"', false)->assertSee('value="analytics_sheet.export"', false)->assertSee('Download CSV');

        $this->act($boss)->put(route('admin.staff.update', $staff), [
            'name' => $staff->name, 'login_type' => 'email', 'email' => $staff->email, 'role' => 'staff', 'is_active' => '1', 'permissions' => ['analytics_sheet.export'],
        ])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['analytics_sheet.view', 'analytics_sheet.export'], $staff->fresh()->permissions);   // the download includes View
    }

    public function test_links_to_other_pages_only_for_those_who_may_open_them(): void
    {
        $guest = route('admin.sheet.index', ['open' => $this->s['bob']->id]);
        $company = route('admin.sheet.companies.show', $this->msf);

        $this->report([], $this->user(['analytics_sheet.view']))->assertSee('Bob Guest')->assertDontSee($guest, false)->assertDontSee($company, false);
        $this->report([], $this->user(['analytics_sheet.view', 'sheet.view', 'sheet_companies.view']))->assertSee($guest, false)->assertSee($company, false);
    }
}
