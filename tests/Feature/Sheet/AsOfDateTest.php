<?php

namespace Tests\Feature\Sheet;

use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The date the sheet, the guest drawer and the company statements work from:
 *  - a page left open overnight, or a second computer, must show the same figures as everybody else for the same moment (the drawer's date comes from the
 *    server's day, not from a date the page stamped on itself when it was opened);
 *  - the "As of" box takes any date, also one in the future (a guest who arrived on the 13th and leaves on the 24th is viewable for the whole stay).
 */
class AsOfDateTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Carbon::setTestNow('2026-12-18 18:35:00');   // the hotel clock reads 19:35
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('asof') . '@example.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'permissions' => [], 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function room(string $number): Room
    {
        $b = Building::create(['name' => 'BV' . uniqid()]);

        return $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => $number]);
    }

    /** A guest in the house since the 16th, leaving on the 20th (the guest of the two drawer screenshots). */
    private function inHouse(?Company $c = null, string $arrival = '2026-12-16', ?string $planned = '2026-12-20'): Stay
    {
        return Stay::create(['room_id' => $this->room((string) random_int(100, 999))->id, 'guest_name' => 'Mutela Test', 'company_id' => $c?->id, 'arrival_date' => $arrival, 'planned_departure' => $planned, 'rate' => 90, 'status' => 'in_house']);
    }

    private function company(): Company
    {
        return Company::create(['name' => 'ASOF ' . uniqid(), 'invoice_type' => 'individual', 'is_active' => true]);
    }

    // ---- the stale date (two computers, one page left open overnight)

    public function test_a_sheet_that_is_looking_at_today_pins_no_date(): void
    {
        $u = $this->admin();
        $this->inHouse();

        $this->act($u)->get(route('admin.sheet.index'))->assertOk()->assertSee('data-pinned=""', false);
        $this->act($u)->get(route('admin.sheet.index', ['date' => '2026-12-10']))->assertOk()->assertSee('data-pinned="2026-12-10"', false);
    }

    public function test_the_drawer_follows_the_servers_day_when_no_date_is_sent(): void
    {
        $u = $this->admin();
        $stay = $this->inHouse();

        // the evening of the 18th: day 3 of 16/12
        $this->act($u)->get(route('admin.sheet.stays.show', $stay))->assertOk()
            ->assertSee('figures as of 18/12/2026')->assertSee('day 3');

        // the same address a day later is the next day, with no date in it to go stale
        Carbon::setTestNow('2026-12-19 18:35:00');
        $this->act($u)->get(route('admin.sheet.stays.show', $stay))->assertOk()
            ->assertSee('figures as of 19/12/2026')->assertSee('day 4')->assertDontSee('figures as of 18/12/2026');
    }

    public function test_two_computers_asking_at_the_same_moment_get_the_same_drawer(): void
    {
        $u = $this->admin();
        $stay = $this->inHouse();

        $a = $this->act($u)->get(route('admin.sheet.stays.show', $stay))->assertOk()->getContent();
        $b = $this->act($u)->get(route('admin.sheet.stays.show', $stay))->assertOk()->getContent();

        $this->assertSame(preg_replace('/\s+/', ' ', $a), preg_replace('/\s+/', ' ', $b));
    }

    public function test_the_drawer_is_never_kept_by_a_browser_cache(): void
    {
        $u = $this->admin();
        $stay = $this->inHouse();

        $this->assertStringContainsString('no-store', (string) $this->act($u)->get(route('admin.sheet.stays.show', $stay))->headers->get('Cache-Control'));
    }

    // ---- future dates

    public function test_the_as_of_boxes_take_a_future_date(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $this->inHouse($c);

        // the statement itself has no As of box any more (2026-12-31); the companies list keeps it
        foreach ([route('admin.sheet.companies.index')] as $url) {
            $html = $this->act($u)->get($url)->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<label[^>]*>As of<\/label><input type="date" name="date"[^>]*>/', $html);
            preg_match('/<label[^>]*>As of<\/label><input type="date" name="date"[^>]*>/', $html, $m);
            $this->assertStringNotContainsString('max=', $m[0], 'the As of box must not stop at today');
        }
    }

    public function test_a_guest_who_arrived_on_the_13th_can_be_viewed_for_the_whole_stay_up_to_the_24th(): void
    {
        $u = $this->admin();
        $c = $this->company();
        $stay = $this->inHouse($c, '2026-12-13', '2026-12-24');

        $this->act($u)->get(route('admin.sheet.companies.show', [$c, 'date' => '2026-12-24']))->assertOk()
            ->assertSee('Statement as of 24 December 2026');   // the date in the address still works; the page has no box for it
        // the figures run to the date asked for, not to today: 13th to 24th, both days counted = 12 days
        $this->assertSame(12, $stay->fresh()->figures(Carbon::parse('2026-12-24'))['days']);
        $this->assertSame(6, $stay->fresh()->figures(Carbon::parse('2026-12-18'))['days']);
    }

    public function test_the_drawer_and_the_sheet_take_a_future_date_without_clamping_it(): void
    {
        $u = $this->admin();
        $stay = $this->inHouse(null, '2026-12-13', '2026-12-24');

        $this->act($u)->get(route('admin.sheet.stays.show', [$stay, 'date' => '2026-12-24']))->assertOk()->assertSee('figures as of 24/12/2026');
        $this->act($u)->get(route('admin.sheet.index', ['date' => '2026-12-24']))->assertOk()->assertSee('Thursday, 24 December 2026');
    }

    public function test_a_picked_as_of_date_is_not_remembered_for_the_next_visit(): void
    {
        $u = $this->admin();
        $this->act($u)->get(route('admin.sheet.companies.index', ['date' => '2026-12-10', 'status' => 'owing']))->assertOk();

        // opening the list again from somewhere else brings back the filters, but never the date
        $r = $this->act($u)->get(route('admin.sheet.companies.index'));
        $r->assertRedirect();
        $this->assertStringNotContainsString('date=', (string) $r->headers->get('Location'));
        $this->assertStringContainsString('status=owing', (string) $r->headers->get('Location'));
    }
}
