<?php

namespace Tests\Feature\Sheet;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Handover;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\TwoFactor;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Daily Sheet → Hand over: the list of guests in the house (and arriving today) per building, printed with a name and a signature line.
 * Every print is kept (cs_handovers) and goes to History. Permission sheet.handover is an opt-in extra.
 */
class HandoverTest extends TestCase
{
    use DatabaseTransactions;

    private Building $b1;
    private Building $b2;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Setting::set('sheet_eod_timezone', 'Africa/Kinshasa');
        Carbon::setTestNow('2026-12-16 17:30:00');   // 18:30 at the hotel
        $this->b1 = Building::create(['name' => 'Building One', 'sort_order' => 1]);
        $this->b2 = Building::create(['name' => 'Building Two', 'sort_order' => 2]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(array $perms = [], string $role = 'staff', string $name = 'Amina Okello'): User
    {
        return User::create(['name' => $name, 'email' => uniqid('ho') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function room(Building $b, string $n): Room
    {
        $floor = $b->floors()->firstOrCreate(['number' => 1]);

        return $floor->rooms()->create(['building_id' => $b->id, 'number' => $n]);
    }

    private function stay(Room $room, string $name, array $over = []): Stay
    {
        return Stay::create($over + ['room_id' => $room->id, 'guest_name' => $name, 'arrival_date' => '2026-12-10', 'planned_departure' => '2026-12-20', 'rate' => 100, 'pax' => 1, 'status' => 'in_house']);
    }

    private function boss(): User
    {
        return $this->user([], 'super_admin', 'Boss Person');
    }

    // ---------------------------------------------------------------- permission

    public function test_the_extra_is_registered_and_nobody_but_the_super_admin_has_it_by_default(): void
    {
        $this->assertArrayHasKey('handover', Permissions::EXTRAS['sheet']);
        $this->assertContains('sheet.handover', Permissions::all());
        foreach (['list', 'history', 'store', 'show'] as $r) {
            $this->assertSame(['sheet', 'handover'], Permissions::forRoute('admin.sheet.handover.' . $r), $r);
        }

        $everythingElse = array_values(array_diff(array_filter(Permissions::all(), fn ($p) => str_starts_with($p, 'sheet.')), ['sheet.handover']));
        $staff = $this->user($everythingElse);
        $this->assertFalse($staff->hasPermission('sheet', 'handover'), 'a new extra is never granted along with the others');
        $this->assertTrue($this->boss()->hasPermission('sheet', 'handover'));
    }

    public function test_without_the_permission_every_route_is_refused_and_the_button_is_missing(): void
    {
        $u = $this->user(['sheet.view', 'sheet.create']);
        $room = $this->room($this->b1, '101');
        $this->stay($room, 'Seen Guest');

        $this->act($u)->get(route('admin.sheet.index'))->assertOk()->assertDontSee('data-handover-open', false)->assertDontSee('csHandover', false);
        $this->act($u)->getJson(route('admin.sheet.handover.list'))->assertForbidden();
        $this->act($u)->getJson(route('admin.sheet.handover.history'))->assertForbidden();
        $this->act($u)->postJson(route('admin.sheet.handover.store'), ['stays' => [Stay::first()->id]])->assertForbidden();
        $this->assertSame(0, Handover::count());

        $h = $this->makeHandover($this->boss());
        $this->act($u)->get(route('admin.sheet.handover.show', $h))->assertForbidden();
        $this->act($u)->postJson(route('admin.sheet.handover.reprint', $h))->assertForbidden();
        $this->assertSame(0, ActivityLog::where('route', 'admin.sheet.handover.reprint')->count());
    }

    public function test_with_the_permission_the_button_sits_next_to_new_check_in_and_the_list_opens(): void
    {
        $u = $this->user(['sheet.view', 'sheet.create', 'sheet.handover']);
        $this->stay($this->room($this->b1, '101'), 'Seen Guest');

        $html = $this->act($u)->get(route('admin.sheet.index'))->assertOk()->assertSee('data-handover-open', false)->assertSee('id="csHandover"', false)->getContent();
        $this->assertLessThan(strpos($html, 'data-handover-open'), strpos($html, 'data-new-stay-any'), 'Hand over comes right after New check-in');
        $this->act($u)->getJson(route('admin.sheet.handover.list'))->assertOk();

        // the super admin always has it, even with an empty permission list
        $this->act($this->boss())->get(route('admin.sheet.index'))->assertSee('data-handover-open', false);
    }

    public function test_the_button_is_only_on_todays_sheet(): void
    {
        $this->stay($this->room($this->b1, '101'), 'Seen Guest');
        // the dialog is on the page (the sheet can be moved to today without reloading), the button that opens it is not
        $this->act($this->boss())->get(route('admin.sheet.index', ['date' => '2026-12-14']))->assertOk()->assertSee('id="csHandover"', false)->assertDontSee('class="cs-btn" data-handover-open', false);
        $this->act($this->boss())->get(route('admin.sheet.index'))->assertOk()->assertSee('class="cs-btn" data-handover-open', false);
    }

    // ---------------------------------------------------------------- the list

    public function test_the_list_is_the_guests_in_house_plus_those_arriving_today(): void
    {
        $r = fn (string $n) => $this->room($this->b1, $n);
        $in      = $this->stay($r('101'), 'In House');
        $leaving = $this->stay($r('102'), 'Leaves Today', ['planned_departure' => '2026-12-16']);
        $coming  = $this->stay($r('103'), 'Arrives Today', ['status' => 'reserved', 'arrival_date' => '2026-12-16']);
        $this->stay($r('104'), 'Not Arrived', ['status' => 'reserved', 'arrival_date' => '2026-12-14']);
        $this->stay($r('105'), 'Later', ['status' => 'reserved', 'arrival_date' => '2026-12-20']);
        $this->stay($r('106'), 'Left Today', ['status' => 'checked_out', 'checked_out_on' => '2026-12-16']);
        $this->stay($r('107'), 'Left Long Ago', ['status' => 'checked_out', 'checked_out_on' => '2026-12-12']);
        $this->stay($r('108'), 'Cancelled', ['status' => 'cancelled']);

        $rows = $this->act($this->boss())->getJson(route('admin.sheet.handover.list'))->assertOk()->json('rows');

        $this->assertSame(['101', '102', '103'], array_column($rows, 'room'));
        $this->assertSame(['in_house', 'in_house', 'arriving'], array_column($rows, 'state'));
        $this->assertEqualsCanonicalizing([$in->id, $leaving->id, $coming->id], array_column($rows, 'id'));
    }

    public function test_everything_on_the_sheet_adds_not_arrived_and_left_today(): void
    {
        $r = fn (string $n) => $this->room($this->b1, $n);
        $this->stay($r('101'), 'In House');
        $this->stay($r('104'), 'Not Arrived', ['status' => 'reserved', 'arrival_date' => '2026-12-14']);
        $this->stay($r('106'), 'Left Today', ['status' => 'checked_out', 'arrival_date' => '2026-12-12', 'checked_out_on' => '2026-12-16']);
        $this->stay($r('107'), 'Left Long Ago', ['status' => 'checked_out', 'arrival_date' => '2026-12-08', 'checked_out_on' => '2026-12-12']);
        $this->stay($r('105'), 'Later', ['status' => 'reserved', 'arrival_date' => '2026-12-20']);

        $rows = $this->act($this->boss())->getJson(route('admin.sheet.handover.list', ['everything' => 1]))->assertOk()->json('rows');

        $this->assertSame(['101', '104', '106'], array_column($rows, 'room'), 'what the Daily Sheet of today shows: not the guest who left earlier, not a booking for later');
        $this->assertSame(['in_house', 'not_arrived', 'left'], array_column($rows, 'state'));
    }

    public function test_rows_carry_room_name_pax_and_arrival_date_and_buildings_are_loaded_from_the_database(): void
    {
        $this->stay($this->room($this->b2, '7'), 'Joelle Tshimbalanga', ['guest_initials' => 'Mrs', 'pax' => 2, 'arrival_date' => '2026-11-06']);
        $inactive = Building::create(['name' => 'Old Wing', 'sort_order' => 3, 'is_active' => false]);
        $this->stay($this->room($inactive, '1'), 'Hidden Guest');

        $json = $this->act($this->boss())->getJson(route('admin.sheet.handover.list'))->assertOk()->json();

        $this->assertSame(['Building One', 'Building Two'], array_column($json['buildings'], 'name'), 'active buildings only, in the sheet\'s order');
        $this->assertCount(1, $json['rows']);
        $this->assertEquals([
            'room' => '7', 'name' => 'Mrs Joelle Tshimbalanga', 'pax' => 2, 'from' => '06/11/2026', 'building_id' => $this->b2->id, 'building' => 'Building Two', 'state' => 'in_house',
        ], collect($json['rows'][0])->only(['room', 'name', 'pax', 'from', 'building_id', 'building', 'state'])->all());
        $this->assertSame('16/12/2026', $json['date']);
    }

    public function test_rooms_are_in_building_order_then_room_number_order(): void
    {
        foreach ([[$this->b2, '3'], [$this->b1, '316'], [$this->b1, '25'], [$this->b2, '12'], [$this->b1, '4']] as [$b, $n]) {
            $this->stay($this->room($b, $n), 'Guest ' . $n);
        }

        $rows = $this->act($this->boss())->getJson(route('admin.sheet.handover.list'))->json('rows');

        $this->assertSame(['Building One:4', 'Building One:25', 'Building One:316', 'Building Two:3', 'Building Two:12'], array_map(fn ($r) => $r['building'] . ':' . $r['room'], $rows));
    }

    // ---------------------------------------------------------------- pax

    public function test_pax_is_the_whole_room_and_never_below_the_guests_named_on_the_stay(): void
    {
        $three = $this->stay($this->room($this->b1, '1'), 'Main One', ['pax' => 1]);
        $three->people()->create(['name' => 'Second Person']);
        $three->people()->create(['name' => 'Third Person']);   // pax says 1 but 3 are named: the Google Sheet only gives a number
        $four = $this->stay($this->room($this->b1, '2'), 'Main Two', ['pax' => 4]);
        $four->people()->create(['name' => 'Only Named']);      // 4 in the room, one other named: 4
        $zero = $this->stay($this->room($this->b1, '3'), 'Main Three', ['pax' => 0]);

        $rows = collect($this->act($this->boss())->getJson(route('admin.sheet.handover.list'))->json('rows'))->pluck('pax', 'room');

        $this->assertEquals(['1' => 3, '2' => 4, '3' => 1], $rows->all());
        $this->assertSame(3, \App\Services\Sheet\HandoverList::pax($three->fresh('people')));
        $this->assertSame(1, \App\Services\Sheet\HandoverList::pax($zero));
    }

    // ---------------------------------------------------------------- printing = recording

    /** @return array{0: Stay, 1: Stay, 2: Stay, 3: Stay} two in building one, one in building two, one arriving in building one */
    private function house(): array
    {
        $a = $this->stay($this->room($this->b1, '316'), 'Mike Zunguluka', ['guest_initials' => 'Mr', 'pax' => 1, 'arrival_date' => '2026-11-24']);
        $b = $this->stay($this->room($this->b1, '317'), 'Ebal Aby Isaac', ['guest_initials' => 'Mr', 'pax' => 2, 'arrival_date' => '2026-11-03']);
        $c = $this->stay($this->room($this->b2, '1'), 'Joelle Tshimbalanga', ['guest_initials' => 'Mrs', 'pax' => 3, 'arrival_date' => '2026-12-15']);
        $d = $this->stay($this->room($this->b1, '320'), 'Coming Today', ['status' => 'reserved', 'pax' => 2, 'arrival_date' => '2026-12-16']);

        return [$a, $b, $c, $d];
    }

    private function makeHandover(User $by): Handover
    {
        return Handover::create(['user_id' => $by->id, 'user_name' => $by->name, 'building_label' => 'All buildings', 'rooms' => 1, 'pax' => 1, 'others' => 0, 'others_pax' => 0, 'rows' => [
            ['id' => 1, 'building_id' => $this->b1->id, 'building' => 'Building One', 'room' => '101', 'name' => 'Mr Snapshot Guest', 'pax' => 1, 'from' => '10/12/2026', 'state' => 'in_house'],
        ]]);
    }

    public function test_printing_records_the_selected_rows_with_totals_who_and_when(): void
    {
        [$a, $b, $c, $d] = $this->house();
        $u = $this->user(['sheet.view', 'sheet.handover'], 'staff', 'Amina Okello');

        $res = $this->act($u)->postJson(route('admin.sheet.handover.store'), ['building' => 'all', 'stays' => [$a->id, $b->id, $c->id, $d->id]])->assertOk();

        $h = Handover::latest('id')->firstOrFail();
        $this->assertStringContainsString(route('admin.sheet.handover.show', $h), $res->json('url'));
        $this->assertStringContainsString('print=1', $res->json('url'));
        $this->assertSame($u->id, $h->user_id);
        $this->assertSame('Amina Okello', $h->user_name);
        $this->assertNull($h->building_id);
        $this->assertSame('All buildings', $h->building_label);
        $this->assertSame([3, 6], [$h->rooms, $h->pax], 'occupied rooms and the pax in them: 1+2+3 = 6, the guest still to arrive is counted apart');
        $this->assertSame([1, 2], [$h->others, $h->others_pax]);
        $this->assertSame(['316', '317', '320', '1'], array_column($h->rows, 'room'), 'building one first, rooms in number order');
        $this->assertSame('Mr Mike Zunguluka', $h->rows[0]['name']);
        $this->assertSame('24/11/2026', $h->rows[0]['from']);
        $this->assertSame('2026-12-16 17:30:00', $h->created_at->format('Y-m-d H:i:s'));
        $this->assertSame('16/12/2026 18:30', $h->printedAt()->format('d/m/Y H:i'), 'shown on the hotel clock');
    }

    public function test_the_building_filter_keeps_only_that_building_whatever_is_posted(): void
    {
        [$a, $b, $c, $d] = $this->house();

        $this->act($this->boss())->postJson(route('admin.sheet.handover.store'), ['building' => $this->b1->id, 'stays' => [$a->id, $b->id, $c->id]])->assertOk();

        $h = Handover::latest('id')->firstOrFail();
        $this->assertSame($this->b1->id, $h->building_id);
        $this->assertSame('Building One', $h->building_label);
        $this->assertSame(['316', '317'], array_column($h->rows, 'room'), 'the building two guest is not on a building one hand-over');
        $this->assertSame([2, 3], [$h->rooms, $h->pax]);
    }

    public function test_deselected_rows_are_not_printed_and_the_totals_follow_the_selection(): void
    {
        [$a, $b, $c, $d] = $this->house();

        $this->act($this->boss())->postJson(route('admin.sheet.handover.store'), ['building' => 'all', 'stays' => [$a->id, $c->id]])->assertOk();

        $h = Handover::latest('id')->firstOrFail();
        $this->assertSame(['316', '1'], array_column($h->rows, 'room'));
        $this->assertSame([2, 4, 0, 0], [$h->rooms, $h->pax, $h->others, $h->others_pax]);
    }

    public function test_rows_outside_the_list_are_ignored_and_an_empty_selection_prints_nothing(): void
    {
        [$a] = $this->house();
        $left = $this->stay($this->room($this->b1, '9'), 'Left Today', ['status' => 'checked_out', 'arrival_date' => '2026-12-12', 'checked_out_on' => '2026-12-16']);
        $boss = $this->boss();

        $this->act($boss)->postJson(route('admin.sheet.handover.store'), ['building' => 'all', 'stays' => [$a->id, $left->id, 999999]])->assertOk();
        $this->assertSame(['316'], array_column(Handover::latest('id')->first()->rows, 'room'), 'a guest who already left is only printable with "everything on the sheet"');

        $count = Handover::count();
        $this->act($boss)->postJson(route('admin.sheet.handover.store'), ['building' => 'all', 'stays' => [$left->id]])->assertStatus(422);
        $this->act($boss)->postJson(route('admin.sheet.handover.store'), ['building' => 'all', 'stays' => []])->assertStatus(422);
        $this->act($boss)->postJson(route('admin.sheet.handover.store'), ['building' => 'all'])->assertStatus(422);
        $this->assertSame($count, Handover::count(), 'nothing is recorded when nothing is printed');

        $this->act($boss)->postJson(route('admin.sheet.handover.store'), ['building' => 'all', 'everything' => 1, 'stays' => [$left->id]])->assertOk();
        $h = Handover::latest('id')->first();
        $this->assertTrue($h->everything);
        $this->assertSame([['9', 'left']], array_map(fn ($r) => [$r['room'], $r['state']], $h->rows));
        $this->assertSame([0, 0, 1, 1], [$h->rooms, $h->pax, $h->others, $h->others_pax], 'a guest who left is not an occupied room');
    }

    public function test_an_unknown_or_inactive_building_is_refused(): void
    {
        [$a] = $this->house();
        $old = Building::create(['name' => 'Old Wing', 'is_active' => false]);

        $this->act($this->boss())->postJson(route('admin.sheet.handover.store'), ['building' => 99999, 'stays' => [$a->id]])->assertStatus(422);
        $this->act($this->boss())->postJson(route('admin.sheet.handover.store'), ['building' => $old->id, 'stays' => [$a->id]])->assertStatus(422);
        $this->assertSame(0, Handover::count());
    }

    public function test_printing_is_in_history(): void
    {
        [$a, $b] = $this->house();
        $u = $this->user(['sheet.view', 'sheet.handover'], 'staff', 'Amina Okello');

        $this->act($u)->postJson(route('admin.sheet.handover.store'), ['building' => $this->b1->id, 'stays' => [$a->id, $b->id]])->assertOk();

        $log = ActivityLog::where('route', 'admin.sheet.handover.store')->latest('id')->firstOrFail();
        $this->assertSame('sheet', $log->module);
        $this->assertSame($u->id, $log->user_id);
        $this->assertSame('Amina Okello', $log->user_name);
        $this->assertStringStartsWith('Printed handover', $log->description);
        $this->assertStringContainsString('Building One', $log->description);
        $this->assertStringContainsString('2 rooms', $log->description);
        $this->assertStringContainsString('3 pax', $log->description);
        $this->assertSame(Handover::class, $log->subject_type);
        $this->assertStringNotContainsString('Zunguluka', json_encode($log->changes), 'the guest list lives in the hand-over record, not in every history row');
    }

    public function test_printing_a_saved_hand_over_again_is_recorded_in_history_as_a_reprint(): void
    {
        [$a, $b] = $this->house();
        $first = $this->user(['sheet.view', 'sheet.handover'], 'staff', 'Amina Okello');
        $second = $this->user(['sheet.view', 'sheet.handover'], 'staff', 'Balchandra');
        $this->act($first)->postJson(route('admin.sheet.handover.store'), ['building' => $this->b1->id, 'stays' => [$a->id, $b->id]])->assertOk();
        $h = Handover::latest('id')->firstOrFail();

        $this->act($second)->postJson(route('admin.sheet.handover.reprint', $h))->assertOk();
        $this->act($second)->postJson(route('admin.sheet.handover.reprint', $h))->assertOk();

        $logs = ActivityLog::where('route', 'admin.sheet.handover.reprint')->orderBy('id')->get();
        $this->assertCount(2, $logs, 'every print is kept, not only the first');
        $this->assertSame('sheet', $logs[0]->module);
        $this->assertSame($second->id, $logs[0]->user_id, 'the person who printed it again, not the one who first printed it');
        $this->assertSame('Balchandra', $logs[0]->user_name);
        $this->assertStringStartsWith('Reprinted handover', $logs[0]->description);
        $this->assertStringContainsString('Building One, 2 rooms, 3 pax', $logs[0]->description);
        $this->assertSame(Handover::class, $logs[0]->subject_type);
        $this->assertSame($h->id, (int) $logs[0]->subject_id);
        $this->assertSame(1, Handover::count(), 'a reprint is not a new hand-over');
        $this->assertSame('Amina Okello', $h->fresh()->user_name, 'the saved page keeps the name of who first printed it');
    }

    public function test_the_saved_page_records_a_reprint_when_printed_but_the_page_that_was_just_recorded_does_not(): void
    {
        [$a] = $this->house();
        $this->act($this->boss())->postJson(route('admin.sheet.handover.store'), ['building' => 'all', 'stays' => [$a->id]])->assertOk();
        $h = Handover::latest('id')->firstOrFail();
        $url = route('admin.sheet.handover.reprint', $h);

        $opened = $this->act($this->boss())->get(route('admin.sheet.handover.show', $h))->assertOk();
        $opened->assertSee($url, false)->assertSee('name="csrf-token"', false);
        $this->assertStringContainsString('Printing it again is recorded in History', $opened->getContent());

        $this->act($this->boss())->get(route('admin.sheet.handover.show', ['handover' => $h, 'print' => 1]))->assertOk()->assertDontSee($url, false);
    }

    // ---------------------------------------------------------------- the printed page

    public function test_the_print_page_shows_the_list_totals_filter_time_name_and_signature(): void
    {
        [$a, $b, $c, $d] = $this->house();
        $u = $this->user(['sheet.view', 'sheet.handover'], 'staff', 'Amina Okello');
        $this->act($u)->postJson(route('admin.sheet.handover.store'), ['building' => 'all', 'stays' => [$a->id, $b->id, $c->id, $d->id]])->assertOk();
        $h = Handover::latest('id')->firstOrFail();

        $html = $this->act($u)->get(route('admin.sheet.handover.show', $h) . '?print=1')->assertOk()->getContent();

        foreach (['Building One', 'Building Two', 'Mr Mike Zunguluka', 'Mrs Joelle Tshimbalanga', '24/11/2026', 'R.NO.', 'CLIENT NAME', 'OCC', 'NO. OF PAX', 'DATE FROM', 'TOTAL OCCUPIED ROOMS', 'All buildings', '16/12/2026 18:30', 'Printed By: Amina Okello', 'Verified By:', 'Signature:'] as $needle) {
            $this->assertStringContainsString($needle, $html, $needle);
        }
        $this->assertStringContainsString('data-autoprint="1"', $html, 'print=1 opens the print dialog');
        $this->assertStringContainsString('@media print', $html);
        $this->assertLessThan(strpos($html, 'Verified By:'), strpos($html, 'Printed By: Amina Okello'), 'printed by, then verified by');
        $this->assertLessThan(strpos($html, 'Signature:'), strpos($html, 'Verified By:'), 'then the signature');
        $this->assertGreaterThan(strpos($html, 'TOTAL OCCUPIED ROOMS'), strpos($html, 'Printed By: Amina Okello'), 'the sign-off closes the page');
        $this->assertStringNotContainsString('Name:', $html);

        $this->assertStringNotContainsString('data-autoprint="1"', $this->act($u)->get(route('admin.sheet.handover.show', $h))->getContent(), 'opening a past hand-over does not print by itself');
    }

    public function test_the_print_page_is_the_snapshot_not_the_live_sheet(): void
    {
        [$a] = $this->house();
        $this->act($this->boss())->postJson(route('admin.sheet.handover.store'), ['building' => 'all', 'stays' => [$a->id]])->assertOk();
        $h = Handover::latest('id')->firstOrFail();

        $a->update(['guest_name' => 'Someone Else', 'status' => 'checked_out', 'checked_out_on' => '2026-12-16']);

        $this->act($this->boss())->get(route('admin.sheet.handover.show', $h))->assertOk()->assertSee('Mr Mike Zunguluka')->assertDontSee('Someone Else');
    }

    public function test_guest_names_are_escaped_on_the_print_page(): void
    {
        $s = $this->stay($this->room($this->b1, '1'), '<script>alert(1)</script> Guest');
        $this->act($this->boss())->postJson(route('admin.sheet.handover.store'), ['building' => 'all', 'stays' => [$s->id]])->assertOk();

        $html = $this->act($this->boss())->get(route('admin.sheet.handover.show', Handover::latest('id')->first()))->getContent();
        $this->assertStringNotContainsString('<script>alert(1)', $html);
    }

    // ---------------------------------------------------------------- past hand-overs

    public function test_past_hand_overs_are_listed_newest_first_with_who_when_filter_and_totals(): void
    {
        [$a, $b, $c] = $this->house();
        $boss = $this->boss();
        $this->act($this->user(['sheet.view', 'sheet.handover'], 'staff', 'Amina Okello'))->postJson(route('admin.sheet.handover.store'), ['building' => $this->b1->id, 'stays' => [$a->id, $b->id]])->assertOk();
        Carbon::setTestNow('2026-12-16 19:00:00');
        $this->act($boss)->postJson(route('admin.sheet.handover.store'), ['building' => 'all', 'stays' => [$a->id, $b->id, $c->id]])->assertOk();

        $list = $this->act($boss)->getJson(route('admin.sheet.handover.history'))->assertOk()->json('handovers');

        $this->assertCount(2, $list);
        $this->assertSame(['Boss Person', 'Amina Okello'], array_column($list, 'by'));
        $this->assertSame(['All buildings', 'Building One'], array_column($list, 'filter'));
        $this->assertSame([3, 2], array_column($list, 'rooms'));
        $this->assertSame([6, 3], array_column($list, 'pax'));
        $this->assertSame('16/12/2026 20:00', $list[0]['when']);
        $this->assertSame(route('admin.sheet.handover.show', Handover::latest('id')->first()), $list[0]['url']);
    }

    public function test_past_hand_overs_show_the_last_thirty_only(): void
    {
        $boss = $this->boss();
        for ($i = 0; $i < 32; $i++) {
            $this->makeHandover($boss);
        }

        $this->assertCount(30, $this->act($boss)->getJson(route('admin.sheet.handover.history'))->json('handovers'));
    }
}
