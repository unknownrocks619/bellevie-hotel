<?php

namespace Tests\Feature\Sheet;

use App\Models\Invoice;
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

/** Room history → Edit on a guest who has left: dates, days and total kept consistent, behind sheet.edit_checkout. */
class CheckoutEditTest extends TestCase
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

    private function user(array $perms, string $role = 'staff'): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('co') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function room(): Room
    {
        $b = Building::create(['name' => 'BV' . uniqid()]);

        return $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => '407']);
    }

    /** Left on 13 Dec after arriving 10 Dec: 3 days (nights 10, 11 and 12) at 100 = 300, plus 20 of resto = 320. */
    private function left(Room $room, array $a = []): Stay
    {
        $s = Stay::create($a + ['room_id' => $room->id, 'guest_name' => 'Joelle T', 'arrival_date' => '2026-12-10', 'checked_out_on' => '2026-12-13', 'rate' => 100, 'status' => 'checked_out']);
        $s->charges()->create(['kind' => 'resto', 'amount' => 20, 'charged_on' => '2026-12-11']);

        return $s->fresh();
    }

    private function edit(User $u, Stay $s, array $over = [])
    {
        return $this->act($u)->from(route('admin.sheet.rooms.history', $s->room_id))->put(route('admin.sheet.stays.checkout-details', $s), $over + [
            'arrival_date' => '2026-12-10', 'checked_out_on' => '2026-12-13', 'days' => 3, 'total' => 320,
        ]);
    }

    private function editor(): User
    {
        return $this->user(['sheet.view', 'sheet.edit_checkout']);
    }

    public function test_it_is_a_permission_in_the_staff_matrix_and_needs_it(): void
    {
        $this->assertArrayHasKey('edit_checkout', \App\Support\Permissions::EXTRAS['sheet']);
        $this->assertSame(['sheet', 'edit_checkout'], \App\Support\Permissions::forRoute('admin.sheet.stays.checkout-details'));

        $s = $this->left($this->room());
        $this->edit($this->user(['sheet.view', 'sheet.edit', 'sheet.status']), $s, ['days' => 5])->assertForbidden();
        $this->assertSame('2026-12-13', $s->fresh()->checked_out_on->toDateString());

        $this->edit($this->editor(), $s)->assertRedirect()->assertSessionHas('success');
        $this->edit($this->user([], 'super_admin'), $s)->assertRedirect()->assertSessionHas('success');
    }

    public function test_changed_dates_give_the_days_and_the_total_follows_the_rate(): void
    {
        $s = $this->left($this->room());
        // arrived a day earlier: 4 days now, 4 x 100 + 20 extras (the form fills the new days and total in as the dates change)
        $this->edit($this->editor(), $s, ['arrival_date' => '2026-12-09', 'days' => 4, 'total' => 420])->assertSessionHas('success');

        $f = $s->fresh();
        $this->assertSame('2026-12-09', $f->arrival_date->toDateString());
        $this->assertSame(4, $f->figures(today())['days']);
        $this->assertSame(420.0, $f->figures(today())['total']);
        $this->assertSame(100.0, (float) $f->rate);
    }

    public function test_keeping_the_old_total_while_the_dates_change_lowers_the_rate_to_match(): void
    {
        $s = $this->left($this->room());
        // 4 days, but the total stays 320: (320 - 20 extras) / 4 = 75
        $this->edit($this->editor(), $s, ['arrival_date' => '2026-12-09', 'days' => 4, 'total' => 320])->assertSessionHas('success');

        $f = $s->fresh();
        $this->assertSame(75.0, (float) $f->rate);
        $this->assertSame(4, $f->figures(today())['days']);
        $this->assertSame(320.0, $f->figures(today())['total']);
    }

    public function test_changed_days_move_the_check_out_date(): void
    {
        $s = $this->left($this->room());
        $this->edit($this->editor(), $s, ['days' => 2, 'total' => 220])->assertSessionHas('success'); // the form shows 2 x 100 + 20 as the days change

        $f = $s->fresh();
        $this->assertSame('2026-12-12', $f->checked_out_on->toDateString(), 'arrival 10 Dec + 2 nights = out on 12 Dec');
        $this->assertSame(2, $f->figures(today())['days']);
        $this->assertSame(100.0, (float) $f->rate);
        $this->assertSame(220.0, $f->figures(today())['total']);
    }

    public function test_a_new_total_changes_the_rate_and_nothing_else_disagrees(): void
    {
        $s = $this->left($this->room());
        $this->edit($this->editor(), $s, ['total' => 470])->assertSessionHas('success'); // 3 days, extras 20 -> (470 - 20) / 3 = 150

        $f = $s->fresh();
        $this->assertSame(150.0, (float) $f->rate);
        $this->assertSame(3, $f->figures(today())['days']);
        $this->assertSame(470.0, $f->figures(today())['total']);
        $this->assertSame('2026-12-13', $f->checked_out_on->toDateString());
    }

    public function test_the_check_out_day_is_not_a_day_and_a_same_day_stay_is_one(): void
    {
        $s = $this->left($this->room());
        // 15/12 to 16/12 style: arrive 10 Dec, leave 11 Dec = 1 day; the form sends the days it worked out
        $this->edit($this->editor(), $s, ['checked_out_on' => '2026-12-11', 'days' => 1, 'total' => 120])->assertSessionHas('success');
        $f = $s->fresh();
        $this->assertSame(1, $f->figures(today())['days']);
        $this->assertSame(120.0, $f->figures(today())['total']);   // 1 x 100 + 20 extras
        $this->assertSame(100.0, (float) $f->rate);

        $this->edit($this->editor(), $s, ['checked_out_on' => '2026-12-10', 'days' => 1, 'total' => 120])->assertSessionHas('success');
        $this->assertSame(1, $s->fresh()->figures(today())['days'], 'leaving the day you arrive is still 1 day');
    }

    public function test_dates_and_a_typed_total_together_set_the_rate_for_the_new_days(): void
    {
        $s = $this->left($this->room());
        $this->edit($this->editor(), $s, ['checked_out_on' => '2026-12-14', 'days' => 4, 'total' => 820])->assertSessionHas('success'); // 10 to 14 Dec = 4 days: (820 - 20) / 4 = 200

        $f = $s->fresh();
        $this->assertSame(200.0, (float) $f->rate);
        $this->assertSame(820.0, $f->figures(today())['total']);
    }

    public function test_a_total_below_the_extras_or_a_clashing_room_is_refused(): void
    {
        $room = $this->room();
        $s = $this->left($room);
        $this->edit($this->editor(), $s, ['total' => 10])->assertSessionHas('error');
        $this->assertSame(100.0, (float) $s->fresh()->rate);

        Stay::create(['room_id' => $room->id, 'guest_name' => 'Next Guest', 'arrival_date' => '2026-12-12', 'rate' => 90, 'status' => 'in_house']);
        $this->edit($this->editor(), $s, ['checked_out_on' => '2026-12-14', 'days' => 4, 'total' => 420])->assertSessionHas('error');
        $this->assertSame('2026-12-13', $s->fresh()->checked_out_on->toDateString());
    }

    public function test_a_guest_who_has_left_cannot_have_left_after_today(): void
    {
        $s = $this->left($this->room());   // today is 14 Dec in these tests
        $this->edit($this->editor(), $s, ['checked_out_on' => '2026-12-15', 'days' => 5, 'total' => 520])->assertSessionHasErrors('checked_out_on');
        $this->assertSame('2026-12-13', $s->fresh()->checked_out_on->toDateString());

        // days that would carry the check-out past today are refused too (10 Dec + 9 nights = 19 Dec)
        $this->edit($this->editor(), $s, ['days' => 9, 'total' => 920])->assertSessionHas('error');
        $this->assertSame('2026-12-13', $s->fresh()->checked_out_on->toDateString());

        $this->edit($this->editor(), $s, ['checked_out_on' => '2026-12-14', 'days' => 4, 'total' => 420])->assertSessionHas('success'); // today itself is fine
        $this->assertSame('2026-12-14', $s->fresh()->checked_out_on->toDateString());
    }

    public function test_only_a_guest_who_has_left_and_has_no_invoice_can_be_edited_here(): void
    {
        $room = $this->room();
        $open = Stay::create(['room_id' => $room->id, 'guest_name' => 'Still Here', 'arrival_date' => '2026-12-12', 'rate' => 90, 'status' => 'in_house']);
        $this->edit($this->editor(), $open, ['arrival_date' => '2026-12-12', 'checked_out_on' => '2026-12-13', 'days' => 2, 'total' => 180])->assertSessionHas('error');
        $this->assertNull($open->fresh()->checked_out_on);

        $s = $this->left($this->room());
        $i = Invoice::create(['type' => 'stay', 'issue_date' => '2026-12-12', 'items' => [], 'subtotal' => 320, 'total' => 320, 'discount' => 0, 'service_charge' => 0, 'service_charge_rate' => 0, 'tax' => 0, 'tax_rate' => 0]);
        $i->stays()->attach($s->id, ['amount' => 320, 'days' => 3, 'room_amount' => 300, 'charges' => json_encode(['resto' => 20])]);
        $this->edit($this->editor(), $s, ['total' => 999])->assertSessionHas('error');
        $this->assertSame(100.0, (float) $s->fresh()->rate);
    }

    public function test_the_edit_button_shows_only_with_the_permission_on_a_guest_who_left(): void
    {
        $room = $this->room();
        $s = $this->left($room);
        $url = route('admin.sheet.rooms.history', $room);

        $this->act($this->user(['sheet.view', 'sheet.history']))->get($url)->assertOk()->assertDontSee('data-edit-stay=', false);
        $this->act($this->editor())->get($url)->assertDontSee('data-edit-stay=', false); // History itself is a separate permission

        $with = $this->user(['sheet.view', 'sheet.history', 'sheet.edit_checkout']);
        $this->act($with)->get($url)->assertOk()->assertSee('data-edit-stay="' . route('admin.sheet.stays.checkout-details', $s) . '"', false)->assertSee('id="rhEdit"', false);
    }
}
