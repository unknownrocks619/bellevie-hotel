<?php

namespace Tests\Feature\Sheet;

use App\Models\Sheet\Building;
use App\Models\Sheet\Change;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Payment;
use App\Models\Sheet\PaymentAllocation;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\Sheet\ChangeFeed;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The Daily Sheet poll (admin.sheet.pulse) answers "what changed since the version I have?", and a light render of the page
 * (header X-Live-Refresh) gives the open sheet just the part it patches.
 */
class LiveUpdatesPollTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        ChangeFeed::reset();
        Change::query()->delete();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        ChangeFeed::reset();
        parent::tearDown();
    }

    private function admin(string $role = 'super_admin', array $perms = []): User
    {
        return User::create(['name' => 'Rita ' . uniqid(), 'email' => uniqid('lp') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function stay(string $number = '101'): Stay
    {
        $b = Building::create(['name' => 'LP' . uniqid(), 'code' => 'LP' . random_int(10, 99)]);
        $f = $b->floors()->create(['number' => 1]);
        $room = $f->rooms()->create(['building_id' => $b->id, 'number' => $number, 'status' => 'active']);
        $stay = Stay::create(['room_id' => $room->id, 'guest_name' => 'Guest', 'arrival_date' => now()->subDays(3)->toDateString(), 'rate' => 95, 'status' => 'in_house']);
        ChangeFeed::flush();
        Change::query()->delete();

        return $stay;
    }

    private function line(array $a = []): Change
    {
        return Change::create($a + ['kind' => 'charge', 'text' => 'changed the charges', 'user_name' => 'Rita', 'stay_id' => 1, 'room_id' => 1]);
    }

    private function pulse(User $u, array $query = [])
    {
        return $this->act($u)->getJson(route('admin.sheet.pulse', $query));
    }

    // ---- the poll

    public function test_a_first_poll_without_a_version_is_a_reset(): void
    {
        $this->line();

        $this->pulse($this->admin())->assertOk()
            ->assertJsonPath('live.reset', true)
            ->assertJsonPath('live.changes', [])
            ->assertJsonPath('live.v', ChangeFeed::version());
    }

    public function test_nothing_new_is_an_empty_answer_with_the_same_version(): void
    {
        $v = $this->line()->id;

        $this->pulse($this->admin(), ['since' => $v])->assertOk()
            ->assertJsonPath('live.reset', false)
            ->assertJsonPath('live.changes', [])
            ->assertJsonPath('live.v', $v);
    }

    public function test_changes_after_the_version_come_oldest_first_with_who_and_when_on_the_hotel_clock(): void
    {
        $seen = $this->line()->id;
        $a = $this->line(['kind' => 'check_out', 'text' => 'checked out', 'user_name' => 'Rita', 'stay_id' => 5, 'room_id' => 9]);
        $b = $this->line(['kind' => 'move', 'text' => 'moved from room 1 to room 2', 'user_name' => null, 'stay_id' => 6, 'room_id' => 2, 'prev_room_id' => 1]);
        Change::whereKey($a->id)->update(['created_at' => '2026-12-18 12:03:00']);   // UTC; the hotel clock is one hour ahead

        $r = $this->pulse($this->admin(), ['since' => $seen])->assertOk()->assertJsonPath('live.reset', false)->assertJsonPath('live.v', $b->id);

        $rows = $r->json('live.changes');
        $this->assertSame([$a->id, $b->id], array_column($rows, 'id'));
        $this->assertSame(['id' => $a->id, 'stay' => 5, 'room' => 9, 'room_no' => null, 'prev_room' => null, 'into' => null, 'kind' => 'check_out', 'text' => 'checked out', 'by' => 'Rita', 'at' => '13:03'], $rows[0]);
        $this->assertSame(['System', 1], [$rows[1]['by'], $rows[1]['prev_room']]);
    }

    public function test_a_change_names_its_room_by_number_for_the_toast(): void
    {
        $stay = $this->stay('216');
        $seen = ChangeFeed::version();
        $this->line(['stay_id' => $stay->id, 'room_id' => $stay->room_id]);

        $r = $this->pulse($this->admin(), ['since' => $seen])->assertOk();

        $this->assertSame('216', $r->json('live.changes.0.room_no'));
    }

    public function test_a_tabs_own_changes_are_left_out_but_the_version_moves_past_them(): void
    {
        $seen = $this->line()->id;
        $mine = $this->line(['client' => 'tab-mine1']);
        $theirs = $this->line(['client' => 'tab-other', 'kind' => 'payment']);

        $r = $this->pulse($this->admin(), ['since' => $seen, 'client' => 'tab-mine1'])->assertOk();

        $this->assertSame([$theirs->id], array_column($r->json('live.changes'), 'id'));
        $this->assertSame($theirs->id, $r->json('live.v'));

        $own = $this->pulse($this->admin(), ['since' => $seen, 'client' => 'tab-other'])->assertOk();
        $this->assertSame([$mine->id], array_column($own->json('live.changes'), 'id'), 'only a line with that tab\'s id is left out');
    }

    public function test_a_tab_that_made_the_only_change_still_moves_its_version(): void
    {
        $seen = $this->line()->id;
        $mine = $this->line(['client' => 'tab-mine1']);

        $this->pulse($this->admin(), ['since' => $seen, 'client' => 'tab-mine1'])->assertOk()
            ->assertJsonPath('live.changes', [])
            ->assertJsonPath('live.v', $mine->id);
    }

    public function test_more_than_fifty_new_lines_is_a_reset_not_a_list(): void
    {
        $seen = $this->line()->id;
        Change::insert(array_fill(0, 51, ['kind' => 'other', 'text' => 'changed the sheet', 'created_at' => now()]));

        $this->pulse($this->admin(), ['since' => $seen])->assertOk()
            ->assertJsonPath('live.reset', true)
            ->assertJsonPath('live.changes', [])
            ->assertJsonPath('live.v', ChangeFeed::version());
    }

    public function test_a_version_beyond_the_newest_is_a_reset(): void
    {
        $this->line();

        $this->pulse($this->admin(), ['since' => ChangeFeed::version() + 500])->assertOk()->assertJsonPath('live.reset', true);
        $this->pulse($this->admin(), ['since' => 'abc'])->assertOk()->assertJsonPath('live.reset', true);
    }

    public function test_an_empty_log_gives_version_zero(): void
    {
        $this->pulse($this->admin(), ['since' => 0])->assertOk()
            ->assertJsonPath('live.v', 0)
            ->assertJsonPath('live.reset', false)
            ->assertJsonPath('live.changes', []);
    }

    public function test_the_poll_still_carries_the_sync_and_clock_tokens(): void
    {
        $this->pulse($this->admin(), ['since' => 0])->assertOk()->assertJsonStructure(['token', 'clock', 'tip', 'bad', 'on', 'live' => ['v', 'reset', 'changes']]);
    }

    public function test_the_poll_carries_the_current_form_token_and_who_is_signed_in(): void
    {
        $u = $this->admin();

        $r = $this->act($u)->withSession(['_token' => 'fresh-token-after-sign-in'])->getJson(route('admin.sheet.pulse', ['since' => 0]))->assertOk();

        $r->assertJsonPath('csrf', 'fresh-token-after-sign-in');   // a sheet left open across a sign-in goes on with this one
        $r->assertJsonPath('me', $u->id);
    }

    public function test_the_page_says_whose_sheet_it_is(): void
    {
        $u = $this->admin();

        $this->act($u)->get(route('admin.sheet.index'))->assertOk()->assertSee('data-live-me="' . $u->id . '"', false);
    }

    public function test_the_poll_is_never_cached(): void
    {
        $this->assertStringContainsString('no-store', $this->pulse($this->admin())->headers->get('Cache-Control'));
    }

    public function test_the_kill_switch_makes_live_null(): void
    {
        config(['sheet.live.enabled' => false]);

        $this->pulse($this->admin(), ['since' => 0])->assertOk()->assertJsonPath('live', null)->assertJsonStructure(['token', 'clock']);
    }

    public function test_the_poll_needs_daily_sheet_view(): void
    {
        $this->pulse($this->admin('staff', ['sheet.view']))->assertOk();
        $this->pulse($this->admin('staff', []))->assertForbidden();
    }

    public function test_a_signed_out_poll_is_sent_to_the_login_page(): void
    {
        $this->getJson(route('admin.sheet.pulse'))->assertRedirect(route('admin.login'));   // the page reads a redirect as "Signed out"
    }

    public function test_a_real_check_out_and_a_real_payment_show_up_in_the_poll_without_amounts(): void
    {
        $stay = $this->stay('216');
        $seen = ChangeFeed::version();
        $rita = $this->admin();

        $this->act($rita)->withHeader('X-Live-Client', 'tab-rita01')->post(route('admin.sheet.stays.check-out', $stay), ['date' => now()->toDateString()])->assertSessionHas('success');
        $pay = Payment::create(['amount' => 123.45, 'paid_on' => now()->toDateString(), 'method' => 'bank_transfer', 'notes' => 'secret note']);
        PaymentAllocation::create(['payment_id' => $pay->id, 'stay_id' => $stay->id, 'amount' => 123.45]);
        ChangeFeed::flush();

        $other = $this->admin();
        $r = $this->pulse($other, ['since' => $seen, 'client' => 'tab-bob0001'])->assertOk();

        $kinds = array_column($r->json('live.changes'), 'kind');
        $this->assertContains('check_out', $kinds);
        $this->assertContains('payment', $kinds);
        $this->assertSame($stay->id, $r->json('live.changes.0.stay'));
        $this->assertSame($rita->name, $r->json('live.changes.0.by'));
        $json = $r->getContent();
        $this->assertStringNotContainsString('123.45', $json);
        $this->assertStringNotContainsString('bank_transfer', $json);
        $this->assertStringNotContainsString('secret', $json);

        // the tab that checked the guest out does not hear about its own change
        $mine = $this->pulse($rita, ['since' => $seen, 'client' => 'tab-rita01'])->assertOk();
        $this->assertNotContains('check_out', array_column($mine->json('live.changes'), 'kind'));
    }

    // ---- the page and its light render

    public function test_the_light_render_is_just_the_sheet_page(): void
    {
        $this->stay('216');
        $u = $this->admin();

        $light = $this->act($u)->get(route('admin.sheet.index', ['building' => 'all']), ['X-Live-Refresh' => '1'])->assertOk();
        $light->assertSee('id="sxPage"', false)->assertSee('id="sxMain"', false)->assertSee('data-live-version="', false)
            ->assertDontSee('id="csPanel"', false)->assertDontSee('<html', false)->assertDontSee('id="csNewStayModal"', false);

        $full = $this->act($u)->get(route('admin.sheet.index', ['building' => 'all']))->assertOk();
        $full->assertSee('id="sxPage"', false)->assertSee('id="csPanel"', false)->assertSee('<html', false);
    }

    public function test_the_page_carries_the_version_it_was_drawn_at(): void
    {
        $this->stay();
        $this->line();
        $v = ChangeFeed::version();

        $this->act($this->admin())->get(route('admin.sheet.index'))->assertSee('data-live-version="' . $v . '"', false);
    }

    public function test_the_version_is_read_before_the_page_is_drawn(): void
    {
        // a change that lands while the page is being drawn must be reported by the next poll, not swallowed: the page carries the version it started from
        $this->stay();
        $this->line();
        $v = ChangeFeed::version();
        $u = $this->admin();

        $html = $this->act($u)->get(route('admin.sheet.index'))->getContent();
        preg_match('/data-live-version="(\d+)"/', $html, $m);

        $this->assertSame($v, (int) $m[1]);
        $this->assertLessThanOrEqual(ChangeFeed::version(), (int) $m[1]);
    }

    public function test_the_light_render_follows_the_viewers_permissions(): void
    {
        $this->stay('216');
        $url = route('admin.sheet.index', ['building' => 'all']);
        $none = $this->admin('staff', ['sheet.view', 'sheet.kpi_rooms']);
        $money = $this->admin('staff', ['sheet.view', 'sheet.kpi_money']);

        $this->act($none)->get($url, ['X-Live-Refresh' => '1'])->assertSee('Check-in</div>', false)->assertDontSee('Billed')->assertDontSee('Still due');
        $this->act($money)->get($url, ['X-Live-Refresh' => '1'])->assertSee('Billed')->assertSee('Still due')->assertDontSee('Check-in</div>', false);   // the rooms figures are the other permission
    }

    // ---- the page: pill, attributes, script

    public function test_the_sheet_page_carries_the_live_pill_the_attributes_and_the_script(): void
    {
        $this->stay('216');

        $page = $this->act($this->admin())->get(route('admin.sheet.index'))->assertOk();
        $page->assertSee('id="sxLive"', false)->assertSee('data-live-poll="3"', false)->assertSee('data-live-on="1"', false)
            ->assertSee('window.sxLive', false)->assertSee('X-Live-Client', false)->assertSee('X-Live-Refresh', false);
        $this->assertSame(1, substr_count($page->getContent(), 'id="sxLive"'));
        $this->assertSame(1, substr_count($page->getContent(), 'var loginUrl = '), 'the live script is on the page once');
    }

    public function test_with_the_kill_switch_off_the_page_has_no_pill_and_does_not_poll_for_changes(): void
    {
        config(['sheet.live.enabled' => false]);
        $this->stay('216');

        $this->act($this->admin())->get(route('admin.sheet.index'))->assertOk()
            ->assertSee('data-live-on="0"', false)->assertDontSee('id="sxLive"', false);
    }
}
