<?php

namespace Tests\Feature\Sheet;

use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Room;
use App\Models\Sheet\Status;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\PaymentProofs;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Company statements and the guest drawer count a guest who is still in the house to their planned departure (Stay::plannedEnd), so a guest here
 * from 14/12 to 21/12 is 7 nights on every day of the stay. The "As of" box is empty by default (every guest to their own end); a picked day cuts
 * the statement at that day. What a payment may cover, and every other screen, stays "so far" (up to the day looked at).
 *
 * The last test is the hotel's own audit sheet of 19/12/2026 (22 guests of one ministry, 90 a night): it adds up to 9,360.00.
 */
class PlannedStayTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Setting::set('check_out_time', '12:00');
        Setting::set('sheet_eod_timezone', 'Africa/Kinshasa');
        Setting::set('doorcards_grace_minutes', '30');
        Setting::set('sheet_auto_continue', '1');
        Carbon::setTestNow('2026-12-19 09:00:00');   // 10:00 at the hotel: before the check-out time
        $this->app->instance(PaymentProofs::class, new class extends PaymentProofs {   // no upload to the cloud from a test
            public function __construct() {}
            protected function push(UploadedFile $file, string $folder): array { return ['public_id' => 'test/proofs/' . uniqid(), 'resource_type' => 'image', 'format' => 'jpg', 'bytes' => 10]; }
            public function signedLink(string $publicId, string $format, string $resourceType = 'image'): string { return 'https://api.cloudinary.test/proof/' . $publicId; }
            protected function remove(string $publicId, string $resourceType): void {}
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('pl') . '@example.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'permissions' => [], 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function company(): Company
    {
        return Company::create(['name' => 'PLAN ' . uniqid(), 'invoice_type' => 'individual', 'is_active' => true]);
    }

    private function room(): Room
    {
        $b = Building::create(['name' => 'BP' . uniqid()]);

        return $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => (string) random_int(100, 999)]);
    }

    private function stay(?Company $c, string $arrival, ?string $planned, ?string $out = null, array $more = []): Stay
    {
        return Stay::create($more + ['room_id' => $this->room()->id, 'guest_name' => 'Guest ' . uniqid(), 'company_id' => $c?->id, 'arrival_date' => $arrival, 'planned_departure' => $planned,
            'checked_out_on' => $out, 'rate' => 90, 'status' => $out ? 'checked_out' : 'in_house']);
    }

    private function day(string $d): Carbon
    {
        return Carbon::parse($d)->startOfDay();
    }

    // ---- the rule

    public function test_a_guest_in_the_house_is_counted_to_the_planned_departure_and_the_extras_stay_up_to_today(): void
    {
        $s = $this->stay(null, '2026-12-14', '2026-12-21');   // room 102 of the owner's screenshot: 14/12 to 21/12
        $s->charges()->create(['kind' => 'other', 'amount' => 40, 'charged_on' => '2026-12-15', 'description' => 'extra']);
        $s = $s->fresh();

        $end = $s->plannedEnd();
        $this->assertSame('2026-12-21', $end->toDateString());

        $whole = $s->figures(today(), $end);
        $this->assertSame(7, $whole['days']);
        $this->assertEquals(630.0, $whole['room']);
        $this->assertEquals(670.0, $whole['total']);
        $this->assertEquals(670.0, $whole['due']);

        $sofar = $s->figures(today());   // what every other screen says, unchanged
        $this->assertSame(6, $sofar['days']);
        $this->assertEquals(580.0, $sofar['total']);
    }

    public function test_a_guest_who_has_left_is_counted_to_the_real_check_out_whatever_was_planned(): void
    {
        $s = $this->stay(null, '2026-12-14', '2026-12-21', '2026-12-17');   // planned 21/12 but left on the 17th
        $this->assertNull($s->plannedEnd());
        $this->assertSame(3, $s->figures(today())['days']);
    }

    public function test_no_planned_date_or_an_overdue_one_counts_up_to_today(): void
    {
        $none = $this->stay(null, '2026-12-17', null);
        $overdue = $this->stay(null, '2026-12-15', '2026-12-18');
        $this->assertNull($none->plannedEnd());
        $this->assertNull($overdue->plannedEnd());
        $this->assertSame(3, $none->figures(today())['days'], '17th, 18th and 19th: they are still here tonight');
        $this->assertSame(5, $overdue->figures(today())['days'], 'overdue: still counted, up to today');
    }

    public function test_a_guest_due_out_today_is_counted_to_today_unless_they_are_staying_on(): void
    {
        $due = $this->stay(null, '2026-12-17', '2026-12-19');
        $this->assertSame('2026-12-19', $due->plannedEnd()?->toDateString(), 'leaving today: the nights up to today');
        $this->assertSame(2, $due->figures(today(), $due->plannedEnd())['days']);

        // CONTINUE picked by hand: they sleep here tonight, so they are counted so far
        $byHand = $this->stay(null, '2026-12-17', '2026-12-19', null, ['status_id' => Status::key('room', 'continue')->id]);
        $this->assertNull($byHand->plannedEnd());

        // still here after the check-out time plus the grace (the sheet moves them to CONTINUE by itself): 14:00 UTC is 15:00 at the hotel
        Carbon::setTestNow('2026-12-19 14:00:00');
        $this->assertNull($due->fresh()->plannedEnd());
        Setting::set('sheet_auto_continue', '0');
        $this->assertSame('2026-12-19', $due->fresh()->plannedEnd()?->toDateString(), 'the automatic CONTINUE is switched off');
    }

    public function test_a_picked_day_is_the_stay_up_to_that_day_and_a_future_day_after_the_departure_is_the_whole_stay(): void
    {
        $s = $this->stay(null, '2026-12-13', '2026-12-24');

        $this->assertNull($s->plannedEnd($this->day('2026-12-15')), 'a past day: the stay up to it');
        $this->assertNull($s->plannedEnd($this->day('2026-12-19')), 'today picked on purpose: up to today');
        $this->assertNull($s->plannedEnd($this->day('2026-12-22')), 'a future day before the departure: up to that day');
        $this->assertSame('2026-12-24', $s->plannedEnd($this->day('2026-12-24'))->toDateString());
        $this->assertSame('2026-12-24', $s->plannedEnd($this->day('2027-01-10'))->toDateString(), 'after the departure: the whole stay');
        $this->assertSame(11, $s->figures(today(), $s->plannedEnd($this->day('2026-12-24')))['days'], '13th to 24th is 11 nights');
        $this->assertSame(10, $s->figures($this->day('2026-12-22'))['days'], 'and up to the 22nd it is 10 days so far');
    }

    public function test_figures_within_a_period_follow_the_planned_end(): void
    {
        $s = $this->stay(null, '2026-12-14', '2026-12-21');
        $w = $s->figuresWithin(today(), null, null, $s->plannedEnd());
        $this->assertSame('2026-12-21', $w['to']->toDateString());
        $this->assertSame(7, $w['days']);
        $cut = $s->figuresWithin(today(), $this->day('2026-12-18'), null, $s->plannedEnd());   // the period starts on the 18th: 18, 19, 20 = 3 nights
        $this->assertSame(3, $cut['days']);
    }

    // ---- the statement pages

    private function ministry(): array
    {
        $c = $this->company();
        $left = $this->stay($c, '2026-12-13', null, '2026-12-18');
        $in = $this->stay($c, '2026-12-14', '2026-12-21');
        $in->charges()->create(['kind' => 'other', 'amount' => 40, 'charged_on' => '2026-12-15', 'description' => 'extra']);

        return [$c, $left, $in->fresh()];
    }

    public function test_the_statement_counts_a_guest_in_the_house_to_the_planned_departure_and_has_no_as_of_box(): void
    {
        [$c, , $in] = $this->ministry();
        $html = $this->act($this->admin())->get(route('admin.sheet.companies.show', $c))->assertOk()->getContent();

        $this->assertStringNotContainsString('<input type="date" name="date"', $html, 'no As of box: every guest is shown to their own end');
        $this->assertStringContainsString('21/12/2026', $html, 'the planned day is in the To column');
        $this->assertStringContainsString('planned', $html);
        $this->assertStringContainsString('6 so far', $html);
        $this->assertStringContainsString('670.00', $html, '7 nights x 90 + 40 extras');
        $this->assertStringContainsString('580.00 so far', $html, 'what is due for the nights up to today');
        // the room total of the page: 5 nights of the guest who left + 7 of the one in the house
        $cur = Setting::get('currency_symbol', '$');
        $this->assertStringContainsString("Room {$cur}1,080", preg_replace('/\s+/', ' ', strip_tags($html)));
    }

    public function test_a_picked_day_cuts_the_statement_there(): void
    {
        [$c, , $in] = $this->ministry();
        $u = $this->admin();

        $today = $this->act($u)->get(route('admin.sheet.companies.show', [$c, 'date' => '2026-12-19']))->assertOk()->getContent();
        $this->assertStringContainsString('value="2026-12-19"', $today);
        $this->assertStringContainsString('580.00', $today, 'picked today: 6 days so far + 40');
        $this->assertStringNotContainsString('670.00', $today);
        $this->assertStringNotContainsString('6 so far', $today, 'nothing is "planned" once a day is picked');

        $future = $this->act($u)->get(route('admin.sheet.companies.show', [$c, 'date' => '2026-12-24']))->assertOk()->getContent();
        $this->assertStringContainsString('670.00', $future, 'a day after the departure: the whole planned stay');
        $this->assertStringContainsString('Statement as of 24 December 2026', $future);

        $mid = $this->act($u)->get(route('admin.sheet.companies.show', [$c, 'date' => '2026-12-20']))->assertOk()->getContent();
        $this->assertStringContainsString('670.00', $mid, 'picked the 20th: 14/12 to 20/12 both counted = 7 days, still before the departure: 7 x 90 + 40');
    }

    public function test_payments_can_only_cover_what_is_due_so_far(): void
    {
        [$c, , $in] = $this->ministry();
        $u = $this->admin();

        $html = $this->act($u)->get(route('admin.sheet.companies.show', $c))->assertOk()->getContent();
        $this->assertStringContainsString('data-due="580"', $html, 'the tick box and the dialog offer the nights up to today');
        $this->assertStringNotContainsString('data-due="670"', $html);

        $pay = ['method' => 'other', 'amount' => 670, 'paid_at' => '2026-12-19', 'details' => ['reference' => 'R-1', 'note' => 'x'], 'proof' => UploadedFile::fake()->image('slip.jpg'), 'apply' => [$in->id => 670]];
        $this->act($u)->post(route('admin.sheet.companies.payments.store', $c), $pay)->assertSessionHasErrors('apply', null, 'payment');
        $this->assertSame(0, $in->fresh()->allocations()->count(), 'the 90 of the night still to come cannot be paid yet');
    }

    public function test_the_csv_and_the_print_follow_the_statement(): void
    {
        [$c] = $this->ministry();
        $u = $this->admin();

        $csv = $this->act($u)->get(route('admin.sheet.companies.csv', $c))->assertOk()->streamedContent();
        $this->assertStringContainsString('2026-12-14,2026-12-21,7,90', $csv, 'From, To, Days and Rate of the guest in the house');
        $this->assertStringContainsString(',670,', $csv);

        $saved = $this->act($u)->post(route('admin.sheet.companies.print', $c))->assertRedirect()->headers->get('Location');
        $print = $this->act($u)->get($saved)->assertOk()->getContent();
        $this->assertStringContainsString('21/12/2026', $print);
        $this->assertStringContainsString('counted to their planned departure', $print);
    }

    public function test_the_companies_list_counts_the_same_way_and_its_as_of_box_is_empty(): void
    {
        [$c] = $this->ministry();
        $u = $this->admin();
        $html = $this->act($u)->get(route('admin.sheet.companies.index', ['q' => $c->name]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="date" value=""/', $html);
        $this->assertStringContainsString('counted to their planned departure', $html);
        $this->assertStringContainsString(Setting::get('currency_symbol', '$') . '1,120', $html, 'the company line: room 450 + 630, extras 40');
    }

    public function test_the_company_page_swaps_its_list_in_place(): void
    {
        [$c] = $this->ministry();
        $html = $this->act($this->admin())->get(route('admin.sheet.companies.show', $c))->assertOk()->getContent();
        foreach (['id="cpRows"', 'id="cpTabsBox"', 'id="cpKpis"', 'id="cpSub"', 'id="cpClear"'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringContainsString("this.form.requestSubmit ? this.form.requestSubmit()", $html, 'the boxes submit through the script, not by reloading');
        $this->assertStringContainsString("form.addEventListener('submit'", $html);
        // the Clear link is there from the start but hidden while nothing is filtered, and shown once a day is picked
        $this->assertMatchesRegularExpression('/id="cpClear"[^>]*display:none/', $html);
        $picked = $this->act($this->admin())->get(route('admin.sheet.companies.show', [$c, 'date' => '2026-12-24']))->getContent();
        $this->assertDoesNotMatchRegularExpression('/id="cpClear"[^>]*display:none/', $picked);
    }

    // ---- the guest drawer

    public function test_the_drawer_shows_the_whole_planned_stay_while_the_payment_limit_stays_so_far(): void
    {
        [, , $in] = $this->ministry();
        $u = $this->admin();

        $html = $this->act($u)->get(route('admin.sheet.stays.show', $in))->assertOk()->getContent();
        $text = preg_replace('/\s+/', ' ', strip_tags($html));
        $this->assertStringContainsString('7 nights', $text);
        $this->assertStringContainsString('planned to 21/12/2026', $text);
        $this->assertStringContainsString('6 days so far', $text);
        $this->assertStringContainsString('whole stay, to 21/12/2026', $text);
        $this->assertStringContainsString('7 nights × $90.00', str_replace(Setting::get('currency_symbol', '$'), '$', $text));
        $this->assertStringContainsString('670.00', $text);
        $this->assertStringContainsString('of it due so far', $text);
        $this->assertStringContainsString('"balance":580', str_replace('&quot;', '"', $html), 'Record payment is limited to what is due so far');
        $this->assertStringContainsString('figures as of 19/12/2026', $text);

        // a day pinned in the past is the stay up to that day, as before
        $past = preg_replace('/\s+/', ' ', strip_tags($this->act($u)->get(route('admin.sheet.stays.show', [$in, 'date' => '2026-12-17']))->assertOk()->getContent()));
        $this->assertStringNotContainsString('the whole stay, to', $past);
        $this->assertStringNotContainsString('Total billed whole stay', $past);
        $this->assertStringNotContainsString('planned to', $past);
        $this->assertStringContainsString('figures as of 17/12/2026', $past);
        $this->assertStringContainsString('4 days', $past, '14th to 17th, both counted');
    }

    // ---- the hotel's own audit sheet

    public function test_the_audit_sheet_of_the_19th_adds_up_to_9360(): void
    {
        $c = $this->company();
        // [arrival, left on | planned departure while still here]  22 guests, 90 a night, as printed on the audit sheet of 19/12/2026
        $left = [['13', '18'], ['13', '18'], ['13', '19'], ['13', '19'], ['14', '19'], ['14', '19'], ['14', '19'], ['15', '19'], ['15', '18'], ['16', '19'], ['16', '19'], ['16', '18'], ['17', '19'], ['17', '19'], ['18', '19']];
        $here = [['13', '20'], ['14', '21'], ['14', '22'], ['14', '20'], ['15', '23'], ['15', '22'], ['16', '20']];
        foreach ($left as [$a, $o]) {
            $this->stay($c, "2026-12-$a", null, "2026-12-$o");
        }
        foreach ($here as [$a, $p]) {
            $this->stay($c, "2026-12-$a", "2026-12-$p");
        }
        $this->assertCount(22, Stay::where('company_id', $c->id)->get());

        $svc = app(\App\Services\Sheet\CompanyStatements::class);
        $rows = $svc->rows($svc->query($c)->get(), today(), true);
        $this->assertEquals(9360.0, $svc->summarise($rows)['room'], 'the audit sheet total');
        $this->assertEquals(9360.0, $svc->summarise($rows)['billed']);

        $sofar = $svc->rows($svc->query($c)->get(), today());
        $this->assertEquals(8640.0, $svc->summarise($sofar)['room'], 'counted so far it is 720 short: the nights the seven guests in the house still have to come');

        $html = $this->act($this->admin())->get(route('admin.sheet.companies.show', $c))->assertOk()->getContent();
        $this->assertStringContainsString('9,360', $html);
    }
}
