<?php

namespace Tests\Feature\Sheet;

use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Charge;
use App\Models\Sheet\DayClose;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\Sheet\DayCloser;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Day Close (night audit): the snapshot, the roll-forward check, the schedule, corrections and permissions. */
class DayCloseTest extends TestCase
{
    use DatabaseTransactions;

    private Building $building;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Setting::set('sheet_eod_enabled', '0');
        Setting::set('sheet_eod_time', '03:00');
        Setting::set('sheet_eod_timezone', 'Africa/Kinshasa');
        Setting::set('sheet_eod_retry_after', '0');
        Setting::set('sheet_google_id', '');
        Carbon::setTestNow('2026-12-14 10:00:00');   // 11:00 in Kinshasa: the 14th
        $this->building = Building::create(['name' => 'BV' . uniqid(), 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function closer(): DayCloser
    {
        return app(DayCloser::class);
    }

    private function room(string $number): Room
    {
        $f = $this->building->floors()->firstOrCreate(['number' => 1]);

        return $f->rooms()->create(['building_id' => $this->building->id, 'number' => $number]);
    }

    private function stay(Room $room, array $a = []): Stay
    {
        return Stay::create($a + ['room_id' => $room->id, 'guest_name' => 'Guest ' . uniqid(), 'arrival_date' => '2026-12-12', 'rate' => 100, 'pax' => 1, 'status' => 'in_house']);
    }

    private function charge(Stay $s, float $amount, string $on, string $kind = 'resto'): Charge
    {
        return Charge::create(['stay_id' => $s->id, 'kind' => $kind, 'amount' => $amount, 'charged_on' => $on]);
    }

    private function pay(Stay $s, float $amount, string $on, string $method = 'cash'): Payment
    {
        $p = Payment::create(['method' => $method, 'amount' => $amount, 'paid_on' => $on]);
        $p->allocations()->create(['stay_id' => $s->id, 'amount' => $amount]);

        return $p;
    }

    private function admin(string $role = 'super_admin', array $perms = []): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('dc') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function d(string $date): Carbon
    {
        return Carbon::parse($date)->startOfDay();
    }

    // ---- the snapshot

    public function test_a_close_freezes_the_days_rooms_money_and_guest_lines(): void
    {
        $s = $this->stay($this->room('101'));                          // 12 Dec, 100 a day
        $this->charge($s, 30, '2026-12-14');
        $this->pay($s, 50, '2026-12-14');
        $this->stay($this->room('102'), ['arrival_date' => '2026-12-14', 'pax' => 2]);   // arrives on the 14th
        $this->room('103');                                            // empty

        $c = $this->closer()->close($this->d('2026-12-14'), null, 'auto');

        $this->assertSame(3, $c->rooms_total);
        $this->assertSame(2, $c->rooms_occupied);
        $this->assertSame(1, $c->rooms_empty);
        $this->assertSame(3, $c->pax);
        $this->assertSame(1, $c->arrivals);
        $this->assertEquals(200.0, (float) $c->room_revenue);          // 100 each for the day
        $this->assertEquals(30.0, (float) $c->resto);
        $this->assertEquals(230.0, (float) $c->billed);
        $this->assertEquals(50.0, (float) $c->collected);
        $this->assertEquals(300 + 30 - 50 + 100, (float) $c->closing_due);   // 3 days + resto - paid, plus the new guest's day
        $this->assertSame('live', $c->opening_source);
        $this->assertSame(2, $c->lines()->count());
        $this->assertEquals(['cash' => 50.0], $c->payments_by_method);
        $this->assertSame('closed', $c->status);
        $this->assertSame(1, $c->revisions()->count());
        $this->assertSame('The system', $c->closedByLabel());
    }

    public function test_the_next_close_opens_on_what_the_previous_one_closed_with_and_flags_changes_to_earlier_days(): void
    {
        $s = $this->stay($this->room('101'));
        $this->charge($s, 30, '2026-12-13');
        $one = $this->closer()->close($this->d('2026-12-13'));
        $this->assertEquals(230.0, (float) $one->closing_due);          // two days at 100 + 30

        $two = $this->closer()->close($this->d('2026-12-14'));
        $this->assertSame('frozen', $two->opening_source);
        $this->assertEquals(230.0, (float) $two->opening_due);
        $this->assertEquals(100.0, (float) $two->billed);
        $this->assertEquals(330.0, (float) $two->expected_closing);
        $this->assertEquals(0.0, (float) $two->difference);
        $this->assertSame(0, $two->earlier_changes['count']);
        $this->assertSame('ok', collect($two->checks)->firstWhere('key', 'rollforward')['level']);

        // somebody adds a charge dated the 12th after the 13th was closed
        $this->charge($s, 20, '2026-12-12', 'laundry');
        Carbon::setTestNow('2026-12-15 10:00:00');
        $three = $this->closer()->close($this->d('2026-12-15'));
        $check = collect($three->checks)->firstWhere('key', 'rollforward');

        // opening = the 14th's frozen closing (330); the live closing now includes the extra 20, so the difference is 20
        $this->assertEquals(330.0, (float) $three->opening_due);
        $this->assertEquals(20.0, (float) $three->difference);
        $this->assertSame('bad', $check['level']);
        $this->assertSame(1, $three->earlier_changes['count']);
        $this->assertEquals(20.0, $three->earlier_changes['items'][0]['now'] - $three->earlier_changes['items'][0]['was']);
    }

    public function test_guests_who_left_long_ago_still_count_in_the_balance_without_breaking_the_roll_forward(): void
    {
        $old = $this->stay($this->room('101'), ['arrival_date' => '2026-09-01', 'status' => 'checked_out', 'checked_out_on' => '2026-09-04']);   // 3 days (nights 1, 2 and 3 Sep), 300, nothing paid
        $this->pay($old, 100, '2026-09-03');
        $this->stay($this->room('102'));

        $a = $this->closer()->close($this->d('2026-12-13'));
        $b = $this->closer()->close($this->d('2026-12-14'));

        $this->assertEquals(200.0 + 200.0, (float) $a->closing_due);    // old guest owes 200; the stay in 102 owes 2 days
        $this->assertEquals((float) $a->closing_due + 100, (float) $b->closing_due);
        $this->assertEquals(0.0, (float) $b->difference);
        $this->assertSame(0, $b->lines()->where('room_label', 'like', '%101')->count(), 'the old guest is summed, not loaded');
    }

    public function test_a_payment_on_an_old_guest_is_still_collected_that_day(): void
    {
        $old = $this->stay($this->room('101'), ['arrival_date' => '2026-09-01', 'status' => 'checked_out', 'checked_out_on' => '2026-09-04']);   // 3 days, 300
        $one = $this->closer()->close($this->d('2026-12-13'));
        $this->assertEquals(300.0, (float) $one->closing_due);

        $this->pay($old, 120, '2026-12-14');
        $two = $this->closer()->close($this->d('2026-12-14'));

        $this->assertEquals(120.0, (float) $two->collected);
        $this->assertEquals(180.0, (float) $two->closing_due);
        $this->assertEquals(0.0, (float) $two->difference);
    }

    public function test_a_deposit_for_a_guest_who_has_not_arrived_is_part_of_the_day_and_never_a_surprise_later(): void
    {
        $this->stay($this->room('101'));
        $coming = $this->stay($this->room('102'), ['status' => 'reserved', 'arrival_date' => '2026-12-20']);
        $this->pay($coming, 100, '2026-12-13');

        $one = $this->closer()->close($this->d('2026-12-13'));
        $this->assertEquals(100.0, (float) $one->collected);
        $this->assertEquals(200.0 - 100.0, (float) $one->closing_due);          // 2 days in 101, minus the deposit
        $this->assertSame(0, $one->no_shows, 'a guest who is not due yet is not a no-show');
        $this->assertSame('expected', $one->lines()->where('room_label', 'like', '%102')->first()->state);

        $two = $this->closer()->close($this->d('2026-12-14'));
        $this->assertEquals((float) $one->closing_due, (float) $two->opening_due);
        $this->assertEquals(0.0, (float) $two->difference);
        $this->assertSame(0, $two->earlier_changes['count']);
    }

    // ---- checks

    public function test_checks_flag_double_rooms_late_departures_no_shows_credits_and_stays_without_a_rate(): void
    {
        $r = $this->room('101');
        $this->stay($r);
        $this->stay($r, ['arrival_date' => '2026-12-13']);                                    // a second guest in the same room
        $late = $this->stay($this->room('102'), ['planned_departure' => '2026-12-12']);        // should have left
        $this->stay($this->room('103'), ['status' => 'reserved', 'arrival_date' => '2026-12-14']);   // never came
        $paid = $this->stay($this->room('104'));
        $this->pay($paid, 999, '2026-12-14');                                                  // far more than billed
        $this->stay($this->room('105'), ['rate' => 0]);

        $c = $this->closer()->close($this->d('2026-12-14'));
        $by = collect($c->checks)->keyBy('key');

        $this->assertSame('bad', $by['double']['level']);
        $this->assertSame('warn', $by['overdue']['level']);
        $this->assertSame('warn', $by['noshow']['level']);
        $this->assertSame('warn', $by['credit']['level']);
        $this->assertSame('warn', $by['data']['level']);
        $this->assertSame(1, $c->no_shows);
        $this->assertSame(1, $c->overdue);
        $this->assertGreaterThanOrEqual(5, $c->issues);
        $this->assertNotEmpty($by['double']['examples']);
    }

    public function test_a_clean_day_has_no_checks_to_review(): void
    {
        $this->stay($this->room('101'));
        $c = $this->closer()->close($this->d('2026-12-14'));

        $this->assertSame(0, $c->issues);
    }

    // ---- corrections

    public function test_retaking_a_day_replaces_the_figures_and_keeps_what_changed(): void
    {
        $s = $this->stay($this->room('101'));
        $c = $this->closer()->close($this->d('2026-12-14'));
        $this->assertEquals(0.0, (float) $c->resto);

        $this->charge($s, 40, '2026-12-14');
        $user = $this->admin();
        $c = $this->closer()->retake($c, $user, 'Missed the restaurant bill');

        $this->assertEquals(40.0, (float) $c->resto);
        $this->assertSame(2, $c->revision);
        $this->assertSame($user->id, $c->closed_by);
        $rev = $c->revisions()->first();
        $this->assertSame('retaken', $rev->action);
        $this->assertSame('Missed the restaurant bill', $rev->reason);
        $this->assertEquals(100.0, $rev->before['billed']);
        $this->assertEquals(140.0, $rev->after['billed']);
        $this->assertSame(1, $c->lines()->count(), 'lines were replaced, not added');
    }

    public function test_comparing_with_live_data_shows_what_changed_since_the_close(): void
    {
        $s = $this->stay($this->room('101'));
        $c = $this->closer()->close($this->d('2026-12-14'));
        $this->assertTrue($this->closer()->drift($c)['same']);

        $this->charge($s, 25, '2026-12-14');
        $drift = $this->closer()->drift($c);

        $this->assertFalse($drift['same']);
        $this->assertArrayHasKey('Closing balance', $drift['totals']);
        $this->assertSame(1, $drift['guest_count']);
        $this->assertEquals(25.0, $drift['guests'][0]['now'] - $drift['guests'][0]['was']);
    }

    // ---- schedule

    public function test_the_due_day_follows_the_close_time_on_the_hotel_clock(): void
    {
        // 03:00 in Kinshasa (UTC+1) = 02:00 UTC: after midnight, so it closes the day that just ended
        $this->assertSame('2026-12-14', $this->closer()->dueDate(Carbon::parse('2026-12-15 02:05:00 UTC'))->toDateString());
        $this->assertSame('2026-12-13', $this->closer()->dueDate(Carbon::parse('2026-12-15 01:30:00 UTC'))->toDateString());

        Setting::set('sheet_eod_time', '23:30');   // before midnight: closes the same day
        $this->assertSame('2026-12-15', $this->closer()->dueDate(Carbon::parse('2026-12-15 22:40:00 UTC'))->toDateString());
        $this->assertSame('2026-12-14', $this->closer()->dueDate(Carbon::parse('2026-12-15 10:00:00 UTC'))->toDateString());
        $this->assertSame('2026-12-15 23:30', $this->closer()->nextRun(Carbon::parse('2026-12-15 10:00:00 UTC'))->format('Y-m-d H:i'));
    }

    public function test_the_automatic_close_closes_what_is_due_and_catches_up_missed_days(): void
    {
        $this->stay($this->room('101'));
        $at = Carbon::parse('2026-12-15 02:05:00 UTC');   // 03:05 on the 15th in Kinshasa: the 14th is due

        $this->assertSame([], $this->closer()->runDue($at), 'off: nothing happens');

        Setting::set('sheet_eod_enabled', '1');
        $made = $this->closer()->runDue($at);
        $this->assertCount(1, $made);
        $this->assertSame('2026-12-14', $made[0]->business_date->toDateString());
        $this->assertSame('auto', $made[0]->method);
        $this->assertSame([], $this->closer()->runDue($at), 'already closed');

        $later = Carbon::parse('2026-12-18 02:05:00 UTC');   // the 15th, 16th, 17th were missed; the 17th is due
        Carbon::setTestNow($later);
        $made = $this->closer()->runDue($later);
        $this->assertSame(['2026-12-15', '2026-12-16', '2026-12-17'], array_map(fn ($c) => $c->business_date->toDateString(), $made));
        $this->assertSame(['catchup', 'catchup', 'auto'], array_map(fn ($c) => $c->method, $made));
    }

    public function test_the_command_closes_a_given_date_and_respects_the_off_switch(): void
    {
        $this->stay($this->room('101'));
        $this->artisan('sheet:close-day --scheduled')->assertSuccessful();
        $this->assertSame(0, DayClose::count());

        $this->artisan('sheet:close-day', ['--date' => '2026-12-13'])->assertSuccessful();
        $this->assertSame(1, DayClose::count());
        $this->artisan('sheet:close-day', ['--date' => '2026-12-13'])->assertFailed();
        $this->artisan('sheet:close-day', ['--date' => '2026-12-20'])->assertFailed();
    }

    // ---- screens and permissions

    public function test_the_screens_open_and_the_actions_work(): void
    {
        $s = $this->stay($this->room('101'));
        $this->charge($s, 10, '2026-12-14');
        $u = $this->admin();

        $this->act($u)->get(route('admin.sheet-audit.index'))->assertOk()->assertSee('Day close');
        $this->act($u)->post(route('admin.sheet-audit.store'), ['business_date' => '2026-12-14'])->assertRedirect();
        $close = DayClose::firstOrFail();
        $this->assertSame($u->id, $close->closed_by);
        $this->assertSame('manual', $close->method);

        $this->act($u)->get(route('admin.sheet-audit.show', $close))->assertOk()->assertSee('Roll-forward')->assertSee($s->guest_name);
        $page = $this->act($u)->get(route('admin.sheet-audit.show', $close))->assertOk();
        $page->assertSee('id="auBuilding"', false)->assertSee('id="auFloor"', false)->assertSee('id="auCompany"', false)->assertSee('data-sort="due"', false)->assertSee('id="auTotals"', false)->assertSee('More about this day');
        $this->act($u)->get(route('admin.sheet-audit.insights'))->assertOk()->assertSee('Occupancy');
        $this->act($u)->get(route('admin.sheet-audit.compare', $close))->assertOk()->assertSee('Nothing has changed');
        $this->act($u)->get(route('admin.sheet-audit.export'))->assertOk();
        $this->act($u)->get(route('admin.sheet-audit.export', ['close' => $close->id]))->assertOk();

        // twice, and a future day, are refused
        $this->act($u)->post(route('admin.sheet-audit.store'), ['business_date' => '2026-12-14'])->assertSessionHas('error');
        $this->act($u)->post(route('admin.sheet-audit.store'), ['business_date' => '2026-12-20'])->assertSessionHas('error');

        // a reason is required to reopen / re-take
        $this->act($u)->post(route('admin.sheet-audit.reopen', $close), [])->assertSessionHasErrors('reason');
        $this->act($u)->post(route('admin.sheet-audit.reopen', $close), ['reason' => 'Wrong rate'])->assertRedirect();
        $this->assertTrue($close->fresh()->isReopened());
        $this->act($u)->post(route('admin.sheet-audit.retake', $close), ['reason' => 'Rate fixed'])->assertRedirect();
        $this->assertSame('closed', $close->fresh()->status);

        $this->act($u)->post(route('admin.sheet-audit.review', $close))->assertRedirect();
        $this->assertNotNull($close->fresh()->reviewed_at);
        $this->act($u)->put(route('admin.sheet-audit.note', $close), ['note' => 'All good'])->assertRedirect();
        $this->assertSame('All good', $close->fresh()->note);

        $this->act($u)->delete(route('admin.sheet-audit.destroy', $close))->assertRedirect(route('admin.sheet-audit.index'));
        $this->assertSame(0, DayClose::count());
        $this->assertSame(0, \DB::table('cs_day_close_lines')->count());
    }

    public function test_the_schedule_is_saved_and_validated(): void
    {
        $u = $this->admin();
        $this->act($u)->post(route('admin.sheet-audit.schedule'), ['enabled' => 1, 'time' => '04:15', 'timezone' => 'Africa/Lubumbashi'])->assertRedirect();
        $this->assertTrue(DayCloser::enabled());
        $this->assertSame('04:15', DayCloser::time());
        $this->assertSame('Africa/Lubumbashi', DayCloser::timezone());

        $this->act($u)->post(route('admin.sheet-audit.schedule'), ['time' => '25:99', 'timezone' => 'Nowhere/City'])->assertSessionHasErrors(['time', 'timezone']);
        $this->act($u)->post(route('admin.sheet-audit.schedule'), ['time' => '04:15', 'timezone' => 'UTC'])->assertRedirect();
        $this->assertFalse(DayCloser::enabled(), 'unticked = off');
    }

    public function test_a_company_on_a_closed_day_links_to_its_statement_and_an_individual_does_not(): void
    {
        $acme = \App\Models\Company::create(['name' => 'ACME Mining ' . uniqid(), 'invoice_type' => 'individual', 'is_active' => true]);
        $this->stay($this->room('101'), ['guest_name' => 'Company Guest', 'company_id' => $acme->id]);
        $this->stay($this->room('102'), ['guest_name' => 'Walk In Guest']);
        $close = $this->closer()->close($this->d('2026-12-13'));
        $url = route('admin.sheet.companies.show', $acme);

        $page = $this->act($this->admin())->get(route('admin.sheet-audit.show', $close))->assertOk();

        $page->assertSee('<a href="' . $url . '" class="au-co">' . e($acme->name) . '</a>', false);
        $this->assertSame(1, substr_count($page->getContent(), 'class="au-co"'), 'only the company, not "Individual"');
        $page->assertSee('Individual');
    }

    public function test_the_company_link_needs_permission_to_open_company_statements(): void
    {
        $acme = \App\Models\Company::create(['name' => 'ACME Mining ' . uniqid(), 'invoice_type' => 'individual', 'is_active' => true]);
        $this->stay($this->room('101'), ['company_id' => $acme->id]);
        $close = $this->closer()->close($this->d('2026-12-13'));

        $viewer = $this->admin('staff', ['sheet_audit.view']);
        $this->act($viewer)->get(route('admin.sheet-audit.show', $close))->assertOk()->assertSee($acme->name)->assertDontSee('class="au-co"', false);

        $both = $this->admin('staff', ['sheet_audit.view', 'sheet_companies.view']);
        $this->act($both)->get(route('admin.sheet-audit.show', $close))->assertOk()->assertSee('<a href="' . route('admin.sheet.companies.show', $acme) . '" class="au-co">', false);
    }

    public function test_a_company_name_shared_by_two_companies_or_no_longer_found_stays_plain_text(): void
    {
        $name = 'Twin Name ' . uniqid();
        $a = \App\Models\Company::create(['name' => $name, 'invoice_type' => 'individual', 'is_active' => true]);
        \App\Models\Company::create(['name' => $name, 'invoice_type' => 'individual', 'is_active' => true]);
        $gone = \App\Models\Company::create(['name' => 'Renamed Later ' . uniqid(), 'invoice_type' => 'individual', 'is_active' => true]);
        $this->stay($this->room('101'), ['company_id' => $a->id]);
        $this->stay($this->room('102'), ['company_id' => $gone->id]);
        $close = $this->closer()->close($this->d('2026-12-13'));
        $gone->update(['name' => 'A New Name ' . uniqid()]);

        $page = $this->act($this->admin())->get(route('admin.sheet-audit.show', $close))->assertOk();

        $page->assertSee($name)->assertSee('Renamed Later')->assertDontSee('class="au-co"', false);
    }

    public function test_staff_need_the_right_permission_for_each_part(): void
    {
        $this->stay($this->room('101'));
        $close = $this->closer()->close($this->d('2026-12-13'));

        $none = $this->admin('staff', ['sheet.view']);
        $this->act($none)->get(route('admin.sheet-audit.index'))->assertForbidden();

        $viewer = $this->admin('staff', ['sheet_audit.view']);
        $this->act($viewer)->get(route('admin.sheet-audit.index'))->assertOk()->assertDontSee('Close a day')->assertDontSee('Insights');
        $this->act($viewer)->get(route('admin.sheet-audit.show', $close))->assertOk()->assertDontSee('Re-take');
        $this->act($viewer)->get(route('admin.sheet-audit.compare', $close))->assertOk();
        $this->act($viewer)->get(route('admin.sheet-audit.insights'))->assertForbidden();
        $this->act($viewer)->get(route('admin.sheet-audit.export'))->assertForbidden();
        $this->act($viewer)->post(route('admin.sheet-audit.store'), ['business_date' => '2026-12-14'])->assertForbidden();
        $this->act($viewer)->post(route('admin.sheet-audit.retake', $close), ['reason' => 'x y z'])->assertForbidden();
        $this->act($viewer)->post(route('admin.sheet-audit.review', $close))->assertForbidden();
        $this->act($viewer)->post(route('admin.sheet-audit.schedule'), ['time' => '03:00', 'timezone' => 'UTC'])->assertForbidden();
        $this->act($viewer)->delete(route('admin.sheet-audit.destroy', $close))->assertForbidden();

        $more = $this->admin('staff', ['sheet_audit.view', 'sheet_audit.create', 'sheet_audit.edit', 'sheet_audit.insights', 'sheet_audit.export', 'sheet_audit.review', 'sheet_audit.schedule']);
        $this->act($more)->get(route('admin.sheet-audit.insights'))->assertOk();
        $this->act($more)->get(route('admin.sheet-audit.export'))->assertOk();
        $this->act($more)->post(route('admin.sheet-audit.store'), ['business_date' => '2026-12-14'])->assertRedirect();
        $this->act($more)->post(route('admin.sheet-audit.retake', $close), ['reason' => 'Corrected data'])->assertRedirect();
        $this->act($more)->post(route('admin.sheet-audit.review', $close))->assertRedirect();
        $this->act($more)->delete(route('admin.sheet-audit.destroy', $close))->assertForbidden();

        $deleter = $this->admin('staff', ['sheet_audit.view', 'sheet_audit.delete']);
        $this->act($deleter)->delete(route('admin.sheet-audit.destroy', $close))->assertRedirect();
    }

    public function test_the_menu_link_follows_the_permission(): void
    {
        $this->stay($this->room('101'));
        $withIt = $this->admin('staff', ['sheet.view', 'sheet_audit.view']);
        $without = $this->admin('staff', ['sheet.view']);

        $this->act($withIt)->get(route('admin.sheet.index'))->assertSee(route('admin.sheet-audit.index'), false);
        $this->act($without)->get(route('admin.sheet.index'))->assertDontSee(route('admin.sheet-audit.index'), false);
    }
}
