<?php

namespace Tests\Feature\Sheet;

use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Room;
use App\Models\Sheet\ShiftClose;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\Sheet\ShiftCloser;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Shift close: each shift freezes the money recorded since the last handover. */
class ShiftCloseTest extends TestCase
{
    use DatabaseTransactions;

    private Building $building;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        DB::table('cs_shift_closes')->delete();
        DB::table('cs_payments')->update(['shift_close_id' => null]);
        Setting::set('sheet_eod_timezone', 'Africa/Kinshasa');
        Setting::set('sheet_shifts', '["Day","Night"]');
        Setting::set('sheet_google_id', '');
        Carbon::setTestNow('2026-12-14 06:00:00');
        Setting::set('sheet_shift_since', now()->toDateTimeString());
        Carbon::setTestNow('2026-12-14 10:00:00');   // 11:00 in Kinshasa
        $this->building = Building::create(['name' => 'BV' . uniqid(), 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function closer(): ShiftCloser
    {
        return app(ShiftCloser::class);
    }

    private function room(string $number): Room
    {
        $f = $this->building->floors()->firstOrCreate(['number' => 1]);

        return $f->rooms()->create(['building_id' => $this->building->id, 'number' => $number]);
    }

    private function stay(string $number = '101', array $a = []): Stay
    {
        return Stay::create($a + ['room_id' => $this->room($number)->id, 'guest_name' => 'Guest ' . $number, 'arrival_date' => '2026-12-12', 'rate' => 100, 'pax' => 1, 'status' => 'in_house']);
    }

    private function pay(Stay $s, float $amount, string $method = 'cash', ?User $by = null, array $a = []): Payment
    {
        $p = Payment::create($a + ['method' => $method, 'amount' => $amount, 'paid_on' => '2026-12-14', 'created_by' => $by?->id]);
        $p->allocations()->create(['stay_id' => $s->id, 'amount' => $amount]);

        return $p;
    }

    private function user(array $perms = [], string $role = 'staff'): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('sc') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function d(string $date): Carbon
    {
        return Carbon::parse($date)->startOfDay();
    }

    public function test_each_shift_takes_only_what_was_recorded_since_the_last_handover(): void
    {
        $s = $this->stay();
        $night = $this->user();
        $day = $this->user();
        $this->pay($s, 50, 'cash', $night);
        $first = $this->closer()->close($this->d('2026-12-13'), 'Night', $night);

        $this->pay($s, 30, 'cash', $day);
        $this->pay($s, 20, 'card', $day);
        $this->pay($s, -10, 'cash', $day);                                 // a refund
        $second = $this->closer()->close($this->d('2026-12-14'), 'Day', $day, 'all counted');

        $this->assertEquals(50.0, (float) $first->net);
        $this->assertEquals(50.0, (float) $second->collected);
        $this->assertEquals(10.0, (float) $second->refunded);
        $this->assertEquals(40.0, (float) $second->net);
        $this->assertSame(3, $second->payments_count);
        $this->assertEquals(['cash' => 20.0, 'card' => 20.0], $second->by_method);
        $this->assertSame($day->name, $second->by_person[0]['name']);
        $this->assertSame('all counted', $second->note);
        $this->assertSame(1, $second->rooms_occupied);
        $this->assertSame('Guest 101', $second->snapshot['rooms'][0]['guest']);
        $this->assertCount(3, $second->snapshot['payments']);
        $this->assertSame(0, $this->closer()->open()['count']);
    }

    public function test_back_dated_money_is_taken_and_older_than_install_or_sheet_money_is_not(): void
    {
        $s = $this->stay();
        $this->pay($s, 40, 'cash', null, ['paid_on' => '2026-12-01']);                       // back-dated, typed now
        $this->pay($s, 70, 'cash', null, ['from_sheet' => true]);                             // Google Sheet
        $old = $this->pay($s, 90);
        DB::table('cs_payments')->where('id', $old->id)->update(['created_at' => '2026-12-10 10:00:00']);

        $c = $this->closer()->close($this->d('2026-12-14'), 'Day', $this->user());

        $this->assertEquals(40.0, (float) $c->net);
    }

    public function test_charges_and_check_ins_belong_to_the_shift_that_entered_them(): void
    {
        $by = $this->user();
        $s = $this->stay();
        Charge::create(['stay_id' => $s->id, 'kind' => 'resto', 'amount' => 25, 'charged_on' => '2026-12-14']);
        $first = $this->closer()->close($this->d('2026-12-13'), 'Night', $by);

        Carbon::setTestNow('2026-12-14 18:00:00');
        $this->stay('102', ['arrival_date' => '2026-12-14']);
        $second = $this->closer()->close($this->d('2026-12-14'), 'Day', $by);

        $this->assertEquals(25.0, (float) $first->charged);
        $this->assertEquals(0.0, (float) $second->charged);
        $this->assertCount(1, $second->snapshot['checkins']);
    }

    public function test_one_close_per_date_and_shift_no_future_dates_and_known_shifts_only(): void
    {
        $by = $this->user();
        $this->closer()->close($this->d('2026-12-14'), 'Day', $by);
        foreach ([['2026-12-14', 'Day'], ['2026-12-20', 'Night'], ['2026-12-14', 'Evening']] as [$date, $shift]) {
            try {
                $this->closer()->close($this->d($date), $shift, $by);
                $this->fail("$date $shift should be refused");
            } catch (\DomainException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(1, ShiftClose::count());
    }

    public function test_the_snapshot_stays_and_later_changes_are_reported(): void
    {
        $s = $this->stay();
        $p = $this->pay($s, 60);
        $c = $this->closer()->close($this->d('2026-12-14'), 'Day', $this->user());
        $this->assertSame([], $this->closer()->changes($c));

        $p->delete();

        $this->assertEquals(60.0, (float) $c->fresh()->net);
        $this->assertSame('removed', $this->closer()->changes($c->fresh())[0]['kind']);
    }

    public function test_only_the_newest_close_can_be_undone_and_its_money_opens_again(): void
    {
        $s = $this->stay();
        $by = $this->user();
        $this->pay($s, 10);
        $first = $this->closer()->close($this->d('2026-12-13'), 'Night', $by);
        $this->pay($s, 15);
        $second = $this->closer()->close($this->d('2026-12-14'), 'Day', $by);

        try {
            $this->closer()->undo($first);
            $this->fail('an older close must not be undone');
        } catch (\DomainException) {
        }
        $this->closer()->undo($second);

        $this->assertEquals(15.0, $this->closer()->open()['net']);
        $this->assertSame(1, ShiftClose::count());
    }

    public function test_the_suggested_shift_follows_the_hotel_clock_and_the_last_close(): void
    {
        $this->assertSame(['2026-12-13', 'Night'], $this->closer()->suggest());       // 11:00
        Carbon::setTestNow('2026-12-14 18:30:00');
        $this->assertSame(['2026-12-14', 'Day'], $this->closer()->suggest());
        $this->closer()->close($this->d('2026-12-14'), 'Day', $this->user());
        $this->assertSame(['2026-12-14', 'Night'], $this->closer()->suggest());
    }

    public function test_the_day_view_adds_the_shifts_up(): void
    {
        $s = $this->stay();
        $by = $this->user();
        $this->pay($s, 100);
        $this->closer()->close($this->d('2026-12-14'), 'Day', $by);
        $this->pay($s, 40, 'card');
        $this->closer()->close($this->d('2026-12-14'), 'Night', $by);

        $days = $this->closer()->days();

        $this->assertEquals(140.0, $days[0]['net']);
        $this->assertEquals(100.0, (float) $days[0]['shifts']['Day']->net);
        $this->assertEquals(40.0, (float) $days[0]['shifts']['Night']->net);
    }

    public function test_the_pages_need_their_own_permissions(): void
    {
        $this->act($this->user())->get(route('admin.sheet-shifts.index'))->assertForbidden();

        $clerk = $this->user(['sheet_shifts.view', 'sheet_shifts.create']);
        $other = $this->user(['sheet_shifts.view']);
        $this->pay($this->stay(), 33, 'cash', $clerk);
        $this->act($other)->post(route('admin.sheet-shifts.store'), ['business_date' => '2026-12-14', 'shift' => 'Day'])->assertForbidden();
        $this->act($clerk)->post(route('admin.sheet-shifts.store'), ['business_date' => '2026-12-14', 'shift' => 'Day'])->assertRedirect();
        $close = ShiftClose::firstOrFail();

        $this->act($clerk)->get(route('admin.sheet-shifts.show', $close))->assertOk()->assertSee('33.00');
        $this->act($clerk)->get(route('admin.sheet-shifts.index'))->assertOk()->assertDontSee('By day');
        $this->act($other)->get(route('admin.sheet-shifts.show', $close))->assertForbidden();   // not their close
        $this->act($clerk)->delete(route('admin.sheet-shifts.destroy', $close))->assertForbidden();

        $boss = $this->user(['sheet_shifts.view', 'sheet_shifts.all', 'sheet_shifts.delete']);
        $this->act($boss)->get(route('admin.sheet-shifts.index'))->assertOk()->assertSee('By day');
        $this->act($boss)->get(route('admin.sheet-shifts.show', $close))->assertOk();
        $this->act($boss)->post(route('admin.sheet-shifts.setup'), ['shifts' => 'A, B'])->assertForbidden();
        $this->act($boss)->delete(route('admin.sheet-shifts.destroy', $close))->assertRedirect();
        $this->assertSame(0, ShiftClose::count());
    }

    public function test_the_shifts_can_be_changed(): void
    {
        $admin = $this->user([], 'super_admin');
        $this->act($admin)->post(route('admin.sheet-shifts.setup'), ['shifts' => 'Morning, Evening, Night'])->assertRedirect();

        $this->assertSame(['Morning', 'Evening', 'Night'], ShiftCloser::shifts());
    }
}
