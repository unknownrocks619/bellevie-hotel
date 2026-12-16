<?php

namespace Tests\Feature\Sheet;

use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Room history: everyone who has stayed in one room. */
class RoomHistoryTest extends TestCase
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

    private function admin(string $role = 'super_admin', array $perms = []): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('rh') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function room(string $number = '101'): Room
    {
        $b = Building::create(['name' => 'BV' . uniqid()]);

        return $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => $number]);
    }

    private function stay(Room $room, string $guest, string $from, ?string $out, array $more = []): Stay
    {
        return Stay::create($more + ['room_id' => $room->id, 'guest_name' => $guest, 'arrival_date' => $from, 'checked_out_on' => $out ? \Illuminate\Support\Carbon::parse($out)->addDay()->toDateString() : null, 'rate' => 100, 'status' => $out ? 'checked_out' : 'in_house']);
    }

    /** Three past guests (one with a company, extras and a payment), one in house now, one cancelled, plus a guest in another room. */
    private function fixture(): array
    {
        $room = $this->room();
        $acme = Company::create(['name' => 'ACME ' . uniqid(), 'invoice_type' => 'individual', 'is_active' => true]);
        $a = $this->stay($room, 'Alice Old', '2026-09-01', '2026-09-03', ['company_id' => $acme->id]);   // 3 days = 300
        $b = $this->stay($room, 'Bob Mid', '2026-10-10', '2026-10-11');                                 // 2 days = 200
        $c = $this->stay($room, 'Carol Recent', '2026-11-20', '2026-11-25');                            // 6 days = 600
        $now = $this->stay($room, 'Dave Here', '2026-12-12', null);                                      // 3 days = 300
        $x = $this->stay($room, 'Cancelled Cat', '2026-08-01', null, ['status' => 'cancelled']);
        Charge::create(['stay_id' => $a->id, 'kind' => 'resto', 'amount' => 50, 'charged_on' => '2026-09-02']);
        $p = Payment::create(['company_id' => $acme->id, 'method' => 'other', 'amount' => 350, 'paid_on' => '2026-09-04']);
        $p->allocations()->create(['stay_id' => $a->id, 'amount' => 350]);
        $other = $this->stay($this->room('202'), 'Elsewhere Eve', '2026-11-01', '2026-11-02');

        return compact('room', 'acme', 'a', 'b', 'c', 'now', 'x', 'other');
    }

    public function test_the_page_lists_everyone_who_stayed_newest_first_without_other_rooms_or_cancelled(): void
    {
        $w = $this->fixture();
        $res = $this->act($this->admin())->get(route('admin.sheet.rooms.history', $w['room']))->assertOk();
        $res->assertSeeInOrder(['Dave Here', 'Carol Recent', 'Bob Mid', 'Alice Old']);
        $res->assertDontSee('Elsewhere Eve')->assertDontSee('Cancelled Cat');
        $res->assertSee('Room 101');
    }

    public function test_the_summary_adds_up_the_visible_stays(): void
    {
        $w = $this->fixture();
        $rows = $this->act($this->admin())->get(route('admin.sheet.rooms.history', $w['room']))->viewData('sum');
        $this->assertSame(4, $rows['stays']);
        $this->assertSame(4, $rows['guests']);
        $this->assertSame(14, $rows['days']);          // 3 + 2 + 6 + 3
        $this->assertSame(1450.0, $rows['total']);      // 300 + 50 extras + 200 + 600 + 300
        $this->assertSame(350.0, $rows['paid']);
        $this->assertSame(1100.0, $rows['due']);
        $this->assertSame(0, $rows['cancel']);
    }

    public function test_right_now_shows_the_guest_in_the_room_or_when_it_was_last_used(): void
    {
        $w = $this->fixture();
        $res = $this->act($this->admin())->get(route('admin.sheet.rooms.history', $w['room']));
        $this->assertSame($w['now']->id, $res->viewData('current')['stay']->id);

        $w['now']->update(['status' => 'checked_out', 'checked_out_on' => '2026-12-13']);
        $res = $this->act($this->admin())->get(route('admin.sheet.rooms.history', $w['room']))->assertSee('Empty');
        $this->assertNull($res->viewData('current'));
        $this->assertSame($w['now']->id, $res->viewData('last')['stay']->id);
    }

    public function test_filters_search_company_status_and_overlapping_dates(): void
    {
        $w = $this->fixture();
        $u = $this->admin();
        $url = route('admin.sheet.rooms.history', $w['room']);
        $this->act($u)->get($url . '?q=bob')->assertSee('Bob Mid')->assertDontSee('Alice Old');
        $this->act($u)->get($url . '?company=' . $w['acme']->id)->assertSee('Alice Old')->assertDontSee('Bob Mid');
        $this->act($u)->get($url . '?company=none')->assertDontSee('Alice Old')->assertSee('Bob Mid');
        $this->act($u)->get($url . '?status=in_house')->assertSee('Dave Here')->assertDontSee('Carol Recent');
        $names = fn ($q) => collect($this->act($u)->get($url . $q)->viewData('rows')->items())->map(fn ($r) => $r['stay']->guest_name)->all();
        $this->assertSame(['Cancelled Cat'], $names('?status=cancelled'));
        $this->assertCount(5, $names('?status=all'));
        // stayed between 2026-10-11 and 2026-11-21: Bob (leaves 11 Oct) and Carol (arrives 20 Nov)
        $this->assertEqualsCanonicalizing(['Bob Mid', 'Carol Recent'], $names('?from=2026-10-11&to=2026-11-21'));
    }

    public function test_sorting_by_total_and_guest(): void
    {
        $w = $this->fixture();
        $u = $this->admin();
        $url = route('admin.sheet.rooms.history', $w['room']);
        $this->act($u)->get($url . '?sort=total&dir=desc')->assertSeeInOrder(['Carol Recent', 'Alice Old', 'Dave Here', 'Bob Mid']);
        $this->act($u)->get($url . '?sort=guest&dir=asc')->assertSeeInOrder(['Alice Old', 'Bob Mid', 'Carol Recent', 'Dave Here']);
    }

    public function test_occupancy_counts_the_days_the_room_had_a_guest_in_the_last_year(): void
    {
        $w = $this->fixture();
        $occ = $this->act($this->admin())->get(route('admin.sheet.rooms.history', $w['room']))->viewData('occupancy');
        $this->assertSame(14, $occ['days']);
        $this->assertSame((int) round(14 / 365 * 100), $occ['pct']);
    }

    public function test_csv_downloads_the_filtered_history(): void
    {
        $w = $this->fixture();
        $res = $this->act($this->admin())->get(route('admin.sheet.rooms.history.csv', $w['room']) . '?q=alice');
        $res->assertOk();
        $body = $res->streamedContent();
        $this->assertStringContainsString('Alice Old', $body);
        $this->assertStringNotContainsString('Bob Mid', $body);
        $this->assertStringContainsString('Guest,Company', $body);
    }

    public function test_it_needs_the_daily_sheet_history_permission_and_links_from_the_sheet(): void
    {
        $w = $this->fixture();
        $url = route('admin.sheet.rooms.history', $w['room']);
        $this->act($this->admin('staff', []))->get($url)->assertForbidden();

        // View alone: the sheet works, but no history link, no history page and no Google Sheet change log on a guest
        $viewer = $this->admin('staff', ['sheet.view']);
        $this->act($viewer)->get($url)->assertForbidden();
        $this->act($viewer)->get(route('admin.sheet.rooms.history.csv', $w['room']))->assertForbidden();
        $this->act($viewer)->get(route('admin.sheet.index', ['building' => 'all']))->assertOk()->assertDontSee($url, false);
        $this->act($viewer)->get(route('admin.sheet.stays.show', $w['now']))->assertOk()->assertDontSee($url, false)->assertDontSee('Google Sheet history');

        $reader = $this->admin('staff', ['sheet.view', 'sheet.history']);
        $this->act($reader)->get($url)->assertOk()->assertDontSee(route('admin.sheet.rooms.history.csv', $w['room']), false);
        $this->act($reader)->get(route('admin.sheet.rooms.history.csv', $w['room']))->assertForbidden();   // the CSV is its own permission
        $exporter = $this->admin('staff', ['sheet.view', 'sheet.history', 'sheet.history_export']);
        $this->act($exporter)->get($url)->assertOk()->assertSee(route('admin.sheet.rooms.history.csv', $w['room']), false);
        $this->act($exporter)->get(route('admin.sheet.rooms.history.csv', $w['room']))->assertOk();
        $this->act($reader)->get(route('admin.sheet.index', ['building' => 'all']))->assertSee($url, false);
        $this->act($reader)->get(route('admin.sheet.stays.show', $w['now']))->assertSee($url, false);
    }

    public function test_the_google_sheet_change_log_needs_excel_data_history(): void
    {
        $viewer = $this->admin('staff', ['sheet_data.view']);
        $this->act($viewer)->get(route('admin.sheet-setup.data.index'))->assertOk()->assertDontSee(route('admin.sheet-setup.data.sync.index'), false);
        $this->act($viewer)->get(route('admin.sheet-setup.data.sync.index'))->assertForbidden();
        $this->act($viewer)->get(route('admin.sheet-setup.data.sync.csv'))->assertForbidden();

        $reader = $this->admin('staff', ['sheet_data.view', 'sheet_data.history']);
        $this->act($reader)->get(route('admin.sheet-setup.data.sync.index'))->assertOk();
    }

    public function test_an_empty_room_says_nobody_has_stayed(): void
    {
        $room = $this->room('303');
        $this->act($this->admin())->get(route('admin.sheet.rooms.history', $room))->assertOk()->assertSee('Nobody has stayed in this room yet');
    }
}
