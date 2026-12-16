<?php

namespace Tests\Feature\Sheet;

use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\Sheet\Status;
use App\Models\User;
use App\Services\Sheet\SheetPush;
use App\Services\Sheet\SheetService;
use App\Services\Sheet\StayService;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Hotel counting and late check-out. A guest who has left is billed by nights (15/12 to 16/12 is 1 day). A guest who checks out after the
 * hotel's check-out time (Settings) is checked out all the same (the room is freed, nothing is charged) but is marked and shown as LATE CHECKOUT.
 * The hotel's clock is Africa/Kinshasa (UTC+1) by default, so 10:30 UTC is 11:30 at the hotel.
 */
class LateCheckoutTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Setting::set('check_out_time', '11:00');
        Setting::set('sheet_eod_timezone', 'Africa/Kinshasa');
        Carbon::setTestNow('2026-12-16 09:00:00');   // 10:00 at the hotel
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('lc') . '@example.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function room(string $n = '101'): Room
    {
        $b = Building::create(['name' => 'BV' . uniqid()]);

        return $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => $n]);
    }

    private function inHouse(?Room $room = null): Stay
    {
        return Stay::create(['room_id' => ($room ?? $this->room())->id, 'guest_name' => 'Late Guest', 'arrival_date' => '2026-12-15', 'planned_departure' => '2026-12-16', 'rate' => 100, 'pax' => 1, 'status' => 'in_house']);
    }

    private function checkOut(User $u, Stay $s, array $data = [])
    {
        return $this->act($u)->post(route('admin.sheet.stays.check-out', $s), $data);
    }

    private function pick(User $u, Stay $s, string $key)
    {
        return $this->act($u)->postJson(route('admin.sheet.stays.status', $s), ['status_id' => Status::key('room', $key)->id]);
    }

    public function test_15_to_16_is_one_day_and_the_hotel_check_out_day_adds_nothing(): void
    {
        $s = $this->inHouse();
        $this->assertSame(2, $s->days(today()), 'still in the house on 16/12: the arrival day and today both count');

        $this->checkOut($this->admin(), $s)->assertSessionHas('success');
        $f = $s->fresh(['charges', 'allocations.payment']);
        $this->assertSame('checked_out', $f->status);
        $this->assertSame(1, $f->days(today()));
        $this->assertSame(100.0, $f->figures(today())['total']);
    }

    public function test_a_check_out_after_the_check_out_time_is_marked_late_and_still_frees_the_room(): void
    {
        Carbon::setTestNow('2026-12-16 10:30:00');   // 11:30 at the hotel, check-out time is 11:00
        $room = $this->room();
        $s = $this->inHouse($room);
        $this->checkOut($this->admin(), $s)->assertSessionHas('success', fn ($m) => str_contains($m, 'late check-out'));

        $f = $s->fresh();
        $this->assertSame('checked_out', $f->status);
        $this->assertTrue($f->late_checkout);
        $this->assertSame('2026-12-16 10:30:00', $f->checked_out_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(1, $f->days(today()), 'late or not, nothing extra is billed');
        $this->assertSame(100.0, $f->figures(today())['total']);

        // the room is free for the next guest the same day, exactly as after a normal check-out
        app(StayService::class)->assertRoomFree($room, today(), null);
        $this->assertTrue(Stay::active()->where('room_id', $room->id)->doesntExist());
        // the Google Sheet only knows CHECKOUT
        $this->assertSame('CHECKOUT', app(SheetPush::class)->wordFor($f));
    }

    public function test_on_time_and_back_dated_check_outs_are_not_late(): void
    {
        $admin = $this->admin();

        Carbon::setTestNow('2026-12-16 10:00:00');   // 11:00 at the hotel: exactly the check-out time is on time
        $a = $this->inHouse($this->room('201'));
        $this->checkOut($admin, $a);
        $this->assertFalse($a->fresh()->late_checkout);

        Carbon::setTestNow('2026-12-16 12:00:00');   // 13:00, late today, but the check-out is recorded for yesterday: the time of day is unknown
        $b = $this->inHouse($this->room('202'));
        $this->checkOut($admin, $b, ['date' => '2026-12-15']);
        $this->assertFalse($b->fresh()->late_checkout);

        Setting::set('check_out_time', '14:00');     // the hotel moved its check-out time: 13:00 is on time now
        $c = $this->inHouse($this->room('203'));
        $this->checkOut($admin, $c);
        $this->assertFalse($c->fresh()->late_checkout);
    }

    public function test_the_late_mark_is_kept_when_the_check_out_time_changes_later_and_undo_clears_it(): void
    {
        Carbon::setTestNow('2026-12-16 10:30:00');
        $s = $this->inHouse();
        $this->checkOut($this->admin(), $s);
        $this->assertTrue($s->fresh()->late_checkout);

        Setting::set('check_out_time', '18:00');
        $this->assertTrue($s->fresh()->late_checkout, 'history is not rewritten');

        $this->act($this->admin())->post(route('admin.sheet.stays.reopen', $s))->assertSessionHas('success');
        $f = $s->fresh();
        $this->assertSame('in_house', $f->status);
        $this->assertFalse($f->late_checkout);
        $this->assertNull($f->checked_out_at);
    }

    public function test_a_check_out_read_from_the_google_sheet_has_no_time_so_it_is_never_late(): void
    {
        Carbon::setTestNow('2026-12-16 15:00:00');
        $s = $this->inHouse();
        app(StayService::class)->checkOut($s, today());
        $f = $s->fresh();
        $this->assertSame('checked_out', $f->status);
        $this->assertFalse($f->late_checkout);
        $this->assertNull($f->checked_out_at);
    }

    public function test_late_checkout_is_a_room_status_that_checks_the_guest_out(): void
    {
        $st = Status::key('room', 'latecheckout');
        $this->assertSame('LATE CHECKOUT', $st->name);
        $this->assertTrue($st->isSystem());
        $this->assertContains($st->id, Status::pickable()->pluck('id')->all());

        $room = $this->room();
        $s = $this->inHouse($room);
        $this->pick($this->admin(), $s, 'latecheckout')->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'late check-out'));

        $f = $s->fresh();
        $this->assertSame('checked_out', $f->status, 'a late check-out is a check-out');
        $this->assertTrue($f->late_checkout, 'picked by hand, so it is marked late even before the time');
        $this->assertSame(1, $f->days(today()));
        app(StayService::class)->assertRoomFree($room, today(), null);

        // it cannot be picked again for a guest who has left
        $this->pick($this->admin(), $f, 'latecheckout')->assertStatus(422);
    }

    public function test_the_plain_checkout_choice_after_the_time_is_recorded_as_late(): void
    {
        Carbon::setTestNow('2026-12-16 10:30:00');
        $s = $this->inHouse();
        $this->pick($this->admin(), $s, 'checkout')->assertOk();
        $this->assertTrue($s->fresh()->late_checkout);

        Carbon::setTestNow('2026-12-17 08:00:00');
        $t = $this->inHouse($this->room('301'));
        $t->update(['arrival_date' => '2026-12-16']);
        $this->pick($this->admin(), $t, 'checkout')->assertOk();
        $this->assertFalse($t->fresh()->late_checkout, 'before 11:00 at the hotel');
    }

    public function test_the_rooms_status_and_its_menu_say_late_checkout(): void
    {
        Carbon::setTestNow('2026-12-16 10:30:00');
        $sheet = app(SheetService::class);
        $s = $this->inHouse();
        $row = fn (Stay $x) => ['stay' => $x, 'state' => $x->state(today()), 'fig' => $x->figures(today())];

        $this->assertNotSame('LATE CHECKOUT', $sheet->roomStatus($row($s))->name);
        $items = collect($sheet->roomMenu($row($s)))->keyBy('name');
        $this->assertSame('ok', $items['CHECKOUT']['state'], 'a guest who leaves today still has to be checked out: the label is not the action');
        $this->assertSame('ok', $items['LATE CHECKOUT']['state'], 'offered for a guest in the house');
        $this->assertStringContainsString('room is freed', $items['LATE CHECKOUT']['hint']);

        $this->checkOut($this->admin(), $s);
        $left = $s->fresh();
        $this->assertSame('LATE CHECKOUT', $sheet->roomStatus($row($left))->name);
        $menu = collect($sheet->roomMenu($row($left)))->keyBy('name');
        $this->assertSame('current', $menu['LATE CHECKOUT']['state']);
        $this->assertNotSame('current', $menu['CHECKOUT']['state']);

        // a normal check-out keeps showing CHECKOUT
        $early = $this->inHouse($this->room('401'));
        $early->update(['status' => 'checked_out', 'checked_out_on' => '2026-12-16']);
        $this->assertSame('CHECKOUT', $sheet->roomStatus($row($early->fresh()))->name);
    }

    public function test_the_daily_sheet_and_the_guest_panel_show_late_checkout(): void
    {
        Carbon::setTestNow('2026-12-16 10:30:00');
        $admin = $this->admin();
        $s = $this->inHouse();

        // before checking out: the panel warns that checking out now is late (only for today's date)
        $html = $this->act($admin)->get(route('admin.sheet.stays.show', $s))->assertOk()->getContent();
        $this->assertStringContainsString('data-late-now', $html);
        $this->assertStringContainsString('check-out time', $html);
        $this->assertMatchesRegularExpression('/data-late-now style="[^"]*"/', $html);
        $this->assertStringNotContainsString('display:none;" title="It is past', explode('data-late-now', $html)[1] ?? '', 'the badge is visible while it is past the check-out time');

        $this->checkOut($admin, $s);
        $panel = $this->act($admin)->get(route('admin.sheet.stays.show', $s))->assertOk()->getContent();
        $this->assertStringContainsString('LATE CHECKOUT · 11:30', $panel);   // 10:30 UTC is 11:30 at the hotel

        // a guest who has left is listed under the Check-out filter (the room itself shows as empty), tagged with the late status
        $this->act($admin)->get(route('admin.sheet.index', ['date' => '2026-12-16', 'building' => 'all', 'f' => 'leaving']))->assertOk()->assertSee('LATE CHECKOUT');
        $this->act($admin)->get(route('admin.sheet.index', ['date' => '2026-12-16', 'building' => 'all']))->assertOk()->assertDontSee('Late Guest');
    }

    public function test_before_the_check_out_time_the_panel_does_not_warn(): void
    {
        $s = $this->inHouse();   // 10:00 at the hotel
        $html = $this->act($this->admin())->get(route('admin.sheet.stays.show', $s))->assertOk()->getContent();
        $this->assertStringContainsString('data-late-now style="--rs:#C2410C;display:none;"', $html);
    }

    public function test_the_still_due_warning_before_a_check_out_is_what_will_be_due_once_they_have_left(): void
    {
        Setting::set('currency_symbol', '$');
        $s = $this->inHouse();   // 15/12 to 16/12 at 100
        $this->assertEquals(200, $s->figures(today())['due'], 'still in the house: both days count');
        $this->assertEquals(100, $s->figuresIfLeftOn(today())['due'], 'once they have left it is 1 night');
        $this->assertSame('in_house', $s->fresh()->status, 'nothing is saved');

        $html = $this->act($this->admin())->get(route('admin.sheet.stays.show', $s))->assertOk()->getContent();
        $this->assertStringContainsString('$100.00 is still due', $html);
        $this->assertStringNotContainsString('$200.00 is still due', $html);

        $row = ['stay' => $s, 'state' => $s->state(today()), 'fig' => $s->figures(today())];
        $menu = collect(app(SheetService::class)->roomMenu($row))->keyBy('name');
        $this->assertStringContainsString('$100.00 is still due', $menu['CHECKOUT']['confirm']);
        $this->assertStringContainsString('$100.00 is still due', $menu['LATE CHECKOUT']['confirm']);

        $this->checkOut($this->admin(), $s)->assertSessionHas('success', fn ($m) => str_contains($m, '$100.00 is still due'));
    }

    public function test_the_hotel_check_out_time_defaults_to_eleven_and_ignores_rubbish(): void
    {
        Setting::set('check_out_time', '09:30');
        $this->assertSame('09:30', StayService::checkOutTime());
        Setting::set('check_out_time', '');
        $this->assertSame('11:00', StayService::checkOutTime());
        Setting::set('check_out_time', 'noon');
        $this->assertSame('11:00', StayService::checkOutTime());
    }

    public function test_hotel_time_not_server_time_decides_what_is_late(): void
    {
        Setting::set('check_out_time', '11:00');
        $on = Carbon::parse('2026-12-16')->startOfDay();
        $this->assertFalse(StayService::isLate($on, Carbon::parse('2026-12-16 09:59:00')));   // 10:59 in Kinshasa
        $this->assertTrue(StayService::isLate($on, Carbon::parse('2026-12-16 10:01:00')));    // 11:01 in Kinshasa
        $this->assertFalse(StayService::isLate($on, null));
        $this->assertFalse(StayService::isLate($on, Carbon::parse('2026-12-17 10:30:00')), 'a different day than the check-out date');
    }

    public function test_nights_counting_is_off_when_the_setting_counts_nights_already(): void
    {
        Setting::set('sheet_inclusive_days', '0');
        $s = Stay::create(['room_id' => $this->room()->id, 'guest_name' => 'N', 'arrival_date' => '2026-12-15', 'checked_out_on' => '2026-12-16', 'rate' => 100, 'status' => 'checked_out']);
        $this->assertFalse($s->countsNights());
        $this->assertSame(1, $s->days(today()));
        $this->assertSame(2, (int) Stay::create(['room_id' => $this->room('9')->id, 'guest_name' => 'M', 'arrival_date' => '2026-12-14', 'checked_out_on' => '2026-12-16', 'rate' => 100, 'status' => 'checked_out'])->days(today()));
    }
}
