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
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Daily Sheet → Hand over → Housekeeping: a status for every room (CLIENT, EMPTY, CHECK OUT) per building, laid out like the client's Excel room
 * status report, printed with a name and a signature line and kept in History like the Restaurant list. Same permission (sheet.handover).
 */
class HousekeepingHandoverTest extends TestCase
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
        // A Wednesday, 09:00 at the hotel: before the check-out time + grace, so a guest due out today is still "leaving" (CHECK OUT). After that
        // the sheet shows them as CONTINUE by itself (DueTodayStillInHouseTest); these tests are about the list rules, not the conversion.
        Carbon::setTestNow('2026-12-16 08:00:00');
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
        return User::create(['name' => $name, 'email' => uniqid('hk') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function boss(): User
    {
        return $this->user([], 'super_admin', 'Boss Person');
    }

    private function room(Building $b, string $n, int $floor = 1, array $more = []): Room
    {
        return $b->floors()->firstOrCreate(['number' => $floor])->rooms()->create(['building_id' => $b->id, 'number' => $n] + $more);
    }

    private function stay(Room $room, string $name, array $over = []): Stay
    {
        return Stay::create($over + ['room_id' => $room->id, 'guest_name' => $name, 'arrival_date' => '2026-12-10', 'planned_departure' => '2026-12-20', 'rate' => 100, 'pax' => 1, 'status' => 'in_house']);
    }

    private function left(Room $room, string $name, string $on, array $over = []): Stay
    {
        return $this->stay($room, $name, $over + ['arrival_date' => '2026-12-12', 'planned_departure' => $on, 'status' => 'checked_out', 'checked_out_on' => $on]);
    }

    /** room number => status key, for a building block of the housekeeping list. */
    private function statuses(User $u, Building $b): array
    {
        $json = $this->act($u)->getJson(route('admin.sheet.handover.list', ['kind' => 'housekeeping']))->assertOk()->json();
        $block = collect($json['blocks'])->firstWhere('id', $b->id);

        return collect($block['floors'])->flatMap(fn ($f) => $f['rooms'])->pluck('status', 'room')->all();
    }

    private function housekeeping(User $u, array $body = [])
    {
        return $this->act($u)->postJson(route('admin.sheet.handover.store'), $body + ['kind' => 'housekeeping', 'building' => 'all']);
    }

    // ---------------------------------------------------------------- what each room says

    public function test_every_room_says_client_empty_or_check_out_by_the_daily_sheet_rules(): void
    {
        $b = $this->b1;
        $this->stay($this->room($b, '101'), 'In House');                                                           // staying on
        $this->room($b, '102');                                                                                    // nobody
        $this->stay($this->room($b, '103'), 'Leaves Today', ['planned_departure' => '2026-12-16']);                // still here, leaves today
        $this->left($this->room($b, '104'), 'Left Today', '2026-12-16');                                           // already checked out today
        $this->left($this->room($b, '105'), 'Left Yesterday', '2026-12-15');                                       // gone, the room is simply empty
        $this->stay($this->room($b, '106'), 'Stayed On', ['planned_departure' => '2026-12-14']);                   // past the check-out date and still open ("continue")
        $this->stay($this->room($b, '107'), 'Arrives Later', ['arrival_date' => '2026-12-16', 'status' => 'reserved']);   // booked, not here yet
        $this->stay($this->room($b, '108'), 'Arrived Today', ['arrival_date' => '2026-12-16']);                    // checked in today
        $this->room($b, '109', 1, ['status' => 'blocked', 'block_reason' => 'House used']);
        $r = $this->room($b, '110');                                                                               // one leaves, the next is already in
        $this->left($r, 'Gone', '2026-12-16');
        $this->stay($r, 'New Arrival', ['arrival_date' => '2026-12-16']);
        $r = $this->room($b, '111');                                                                               // one leaves, the next is booked but not in yet
        $this->left($r, 'Gone Too', '2026-12-16');
        $this->stay($r, 'Booked', ['arrival_date' => '2026-12-16', 'status' => 'reserved']);
        $this->stay($this->room($b, '112'), 'Not Arrived', ['arrival_date' => '2026-12-14', 'status' => 'reserved']);   // missed its arrival: nobody in the room
        $this->stay($this->room($b, '113'), 'Cancelled', ['status' => 'cancelled']);

        $got = $this->statuses($this->boss(), $b);

        $this->assertSame([
            '101' => 'client', '102' => 'empty', '103' => 'checkout', '104' => 'checkout', '105' => 'empty', '106' => 'checkout', '107' => 'empty',
            '108' => 'client', '110' => 'client', '111' => 'checkout', '112' => 'empty', '113' => 'empty',
        ], $got, 'room 109 is blocked with nobody in it: it is not on the list');
    }

    public function test_blocked_rooms_are_left_off_the_list_and_out_of_the_counts(): void
    {
        $b = $this->b1;
        $this->stay($this->room($b, '101'), 'In House');
        $this->room($b, '102');
        $this->room($b, '103', 1, ['status' => 'blocked', 'block_reason' => 'House used']);
        $this->room($b, '104', 1, ['status' => 'blocked']);
        $this->stay($this->room($b, '105', 1, ['status' => 'blocked']), 'Sleeping In A Blocked Room');   // a guest is in it: the guest decides
        $this->room($b, '901', 9, ['status' => 'blocked']);                                               // a floor of blocked rooms only: nothing to print
        $this->room($this->b2, '201', 1, ['status' => 'blocked']);                                        // a building of blocked rooms only: no block
        $boss = $this->boss();

        $json = $this->act($boss)->getJson(route('admin.sheet.handover.list', ['kind' => 'housekeeping']))->assertOk()->json();

        $this->assertSame(['Building One'], array_column($json['blocks'], 'name'));
        $block = $json['blocks'][0];
        $this->assertCount(1, $block['floors']);
        $this->assertSame(['101' => 'client', '102' => 'empty', '105' => 'client'], collect($block['floors'][0]['rooms'])->pluck('status', 'room')->all());
        $this->assertSame([2, 0, 1], [$block['occupancy'], $block['checkout'], $block['empty']]);
        $this->assertArrayNotHasKey('blocked', $block);
        $this->assertSame(['Building One', 'Building Two'], array_column($json['buildings'], 'name'), 'the building filter still lists both buildings');

        $this->housekeeping($boss)->assertOk();
        $html = $this->act($boss)->get(route('admin.sheet.handover.show', Handover::latest('id')->firstOrFail()))->assertOk()->getContent();
        $this->assertStringNotContainsString('>103<', $html);
        $this->assertStringNotContainsString('>104<', $html);
        $this->assertStringNotContainsString('>901<', $html);
        $this->assertStringNotContainsString('BLOCKED', strtoupper($html));
        $this->assertStringContainsString('>105<', $html);
        $this->assertStringContainsString('OCCUPANCY: 2', $html);
        $this->assertStringNotContainsString('BUILDING TWO', $html);
    }

    public function test_the_list_names_the_statuses_and_counts_occupancy_as_rooms_with_a_client(): void
    {
        $b = $this->b1;
        $this->stay($this->room($b, '101'), 'A');
        $this->stay($this->room($b, '102'), 'B', ['pax' => 3]);                                  // a room is one room, whatever the pax
        $this->stay($this->room($b, '103'), 'C', ['planned_departure' => '2026-12-16']);
        $this->room($b, '104');
        $this->room($b, '105');

        $json = $this->act($this->boss())->getJson(route('admin.sheet.handover.list', ['kind' => 'housekeeping']))->assertOk()->json();
        $block = collect($json['blocks'])->firstWhere('id', $b->id);

        $this->assertSame('housekeeping', $json['kind']);
        $this->assertSame('16/12/2026', $json['date']);
        $this->assertSame('Wednesday', $json['weekday']);
        $this->assertSame(['client' => 'CLIENT', 'checkout' => 'CHECK OUT', 'empty' => 'EMPTY'], $json['statuses']);
        $this->assertSame(2, $block['occupancy'], 'CLIENT rooms only: the room that leaves today is not counted');
        $this->assertSame(1, $block['checkout']);
        $this->assertSame(2, $block['empty']);
        $this->assertSame('Building One', $block['name']);
    }

    public function test_rooms_and_floors_come_from_the_hotels_data_in_order_and_only_active_buildings_are_listed(): void
    {
        foreach (['10', '2', '1'] as $n) {
            $this->room($this->b1, $n, 0);
        }
        foreach (['201', '101'] as $n) {
            $this->room($this->b1, $n, $n[0] === '1' ? 1 : 2);
        }
        $this->b1->floors()->create(['number' => 3]);                                      // a floor with no room prints nothing
        $this->room($this->b2, '301', 3);
        $hidden = Building::create(['name' => 'Old Wing', 'sort_order' => 3, 'is_active' => false]);
        $this->room($hidden, '901', 1);

        $json = $this->act($this->boss())->getJson(route('admin.sheet.handover.list', ['kind' => 'housekeeping']))->assertOk()->json();

        $this->assertSame(['Building One', 'Building Two'], array_column($json['blocks'], 'name'), 'active buildings in the Daily Sheet order');
        $floors = $json['blocks'][0]['floors'];
        $this->assertCount(3, $floors, 'the empty floor is left out');
        $this->assertSame([['1', '2', '10'], ['101'], ['201']], array_map(fn ($f) => array_column($f['rooms'], 'room'), $floors), 'floors by number, rooms in natural order');
        $this->assertSame(['Building One', 'Building Two'], array_column($json['buildings'], 'name'));
    }

    public function test_an_unknown_list_is_refused_and_no_kind_still_means_the_restaurant_list(): void
    {
        $boss = $this->boss();
        $this->act($boss)->getJson(route('admin.sheet.handover.list', ['kind' => 'laundry']))->assertStatus(422);
        $this->housekeeping($boss, ['kind' => 'laundry'])->assertStatus(422);
        $json = $this->act($boss)->getJson(route('admin.sheet.handover.list'))->assertOk()->json();
        $this->assertArrayHasKey('rows', $json);
        $this->assertArrayNotHasKey('blocks', $json);
    }

    // ---------------------------------------------------------------- permission

    public function test_it_uses_the_same_hand_over_permission_and_no_new_one(): void
    {
        $this->room($this->b1, '101');
        $none = $this->user(['sheet.view', 'sheet.create']);
        $this->act($none)->getJson(route('admin.sheet.handover.list', ['kind' => 'housekeeping']))->assertForbidden();
        $this->housekeeping($none)->assertForbidden();
        $this->assertSame(0, Handover::count());

        $ok = $this->user(['sheet.view', 'sheet.handover']);
        $this->act($ok)->getJson(route('admin.sheet.handover.list', ['kind' => 'housekeeping']))->assertOk();
        $this->housekeeping($ok)->assertOk();
        $this->assertSame([], array_values(array_filter(\App\Support\Permissions::all(), fn ($p) => str_contains($p, 'housekeeping'))), 'no permission of its own');
    }

    // ---------------------------------------------------------------- the print is recorded

    public function test_printing_records_who_what_building_and_the_day(): void
    {
        $this->stay($this->room($this->b1, '101'), 'A');
        $this->stay($this->room($this->b1, '102'), 'B', ['planned_departure' => '2026-12-16']);
        $this->room($this->b1, '103');
        $this->stay($this->room($this->b2, '201'), 'C');
        $u = $this->user(['sheet.view', 'sheet.handover'], 'staff', 'Amina Okello');

        $res = $this->housekeeping($u, ['building' => $this->b1->id])->assertOk();
        $h = Handover::latest('id')->firstOrFail();

        $this->assertStringContainsString(route('admin.sheet.handover.show', $h), $res->json('url'));
        $this->assertStringContainsString('print=1', $res->json('url'));
        $this->assertSame('housekeeping', $h->kind);
        $this->assertSame('Amina Okello', $h->user_name);
        $this->assertSame($u->id, $h->user_id);
        $this->assertSame($this->b1->id, $h->building_id);
        $this->assertSame('Building One', $h->building_label);
        $this->assertSame('2026-12-16', $h->for_date->toDateString());
        $this->assertSame([1, 1, 0, 0], [$h->rooms, $h->others, $h->pax, $h->others_pax], 'rooms = rooms with a client, others = check outs');
        $this->assertCount(1, $h->rows, 'one block: the chosen building');
        $this->assertSame('Building One', $h->rows[0]['name']);
    }

    public function test_all_buildings_records_every_active_building_and_a_bad_building_is_refused(): void
    {
        $this->stay($this->room($this->b1, '101'), 'A');
        $this->stay($this->room($this->b2, '201'), 'B');
        $this->stay($this->room($this->b2, '202'), 'C');
        $old = Building::create(['name' => 'Old Wing', 'is_active' => false]);
        $this->room($old, '901');

        $this->housekeeping($this->boss())->assertOk();
        $h = Handover::latest('id')->firstOrFail();
        $this->assertSame('All buildings', $h->building_label);
        $this->assertNull($h->building_id);
        $this->assertSame(['Building One', 'Building Two'], array_column($h->rows, 'name'));
        $this->assertSame(3, $h->rooms);

        $count = Handover::count();
        $this->housekeeping($this->boss(), ['building' => 99999])->assertStatus(422);
        $this->housekeeping($this->boss(), ['building' => $old->id])->assertStatus(422);
        $this->assertSame($count, Handover::count(), 'nothing recorded for a bad request');
    }

    public function test_nothing_to_print_when_there_are_no_rooms(): void
    {
        $this->housekeeping($this->boss())->assertStatus(422);
        $this->assertSame(0, Handover::count());
    }

    public function test_the_restaurant_list_is_unchanged_and_says_restaurant(): void
    {
        $a = $this->stay($this->room($this->b1, '101'), 'Mr Mike Zunguluka');
        $this->act($this->boss())->postJson(route('admin.sheet.handover.store'), ['building' => 'all', 'stays' => [$a->id]])->assertOk();

        $h = Handover::latest('id')->firstOrFail();
        $this->assertSame('restaurant', $h->kind);
        $this->assertSame('Restaurant, All buildings, 1 room, 1 pax', $h->title);
        $this->act($this->boss())->get(route('admin.sheet.handover.show', $h))->assertOk()->assertSee('HAND OVER LIST')->assertDontSee('ROOM STATUS REPORT');
    }

    public function test_history_says_which_list_and_which_building(): void
    {
        $this->stay($this->room($this->b1, '101'), 'A');
        $this->stay($this->room($this->b1, '102'), 'B', ['planned_departure' => '2026-12-16']);
        $a = $this->stay($this->room($this->b2, '201'), 'C');
        $u = $this->user(['sheet.view', 'sheet.handover'], 'staff', 'Amina Okello');

        $this->housekeeping($u, ['building' => $this->b1->id])->assertOk();
        $log = ActivityLog::where('route', 'admin.sheet.handover.store')->latest('id')->firstOrFail();
        $this->assertSame($u->id, $log->user_id);
        $this->assertStringStartsWith('Printed handover', $log->description);
        $this->assertStringContainsString('Housekeeping', $log->description);
        $this->assertStringContainsString('Building One', $log->description);
        $this->assertStringContainsString('1 occupied', $log->description);
        $this->assertStringContainsString('1 check out', $log->description);
        $this->assertStringNotContainsString('CHECK OUT', json_encode($log->changes), 'the room list lives in the record, not in every history row');

        $this->act($u)->postJson(route('admin.sheet.handover.store'), ['building' => 'all', 'stays' => [$a->id]])->assertOk();
        $log = ActivityLog::where('route', 'admin.sheet.handover.store')->latest('id')->firstOrFail();
        $this->assertStringContainsString('Restaurant', $log->description);
    }

    public function test_a_housekeeping_print_can_be_printed_again_and_is_recorded_as_a_reprint(): void
    {
        $this->stay($this->room($this->b1, '101'), 'A');
        $first = $this->user(['sheet.view', 'sheet.handover'], 'staff', 'Amina Okello');
        $second = $this->user(['sheet.view', 'sheet.handover'], 'staff', 'Balchandra');
        $this->housekeeping($first)->assertOk();
        $h = Handover::latest('id')->firstOrFail();

        $page = $this->act($second)->get(route('admin.sheet.handover.show', $h))->assertOk();
        $page->assertSee(route('admin.sheet.handover.reprint', $h), false)->assertDontSee('data-autoprint', false);
        $this->act($second)->postJson(route('admin.sheet.handover.reprint', $h))->assertOk();

        $log = ActivityLog::where('route', 'admin.sheet.handover.reprint')->firstOrFail();
        $this->assertSame($second->id, $log->user_id);
        $this->assertStringStartsWith('Reprinted handover', $log->description);
        $this->assertStringContainsString('Housekeeping', $log->description);
    }

    public function test_past_hand_overs_say_which_list_they_were(): void
    {
        $a = $this->stay($this->room($this->b1, '101'), 'A');
        $this->stay($this->room($this->b1, '102'), 'B', ['planned_departure' => '2026-12-16']);
        $boss = $this->boss();
        $this->act($boss)->postJson(route('admin.sheet.handover.store'), ['building' => 'all', 'stays' => [$a->id]])->assertOk();
        $this->housekeeping($boss, ['building' => $this->b1->id])->assertOk();

        $list = $this->act($boss)->getJson(route('admin.sheet.handover.history'))->assertOk()->json('handovers');

        $this->assertSame(['housekeeping', 'restaurant'], array_column($list, 'kind'));
        $this->assertSame(['Housekeeping', 'Restaurant'], array_column($list, 'kind_label'));
        $this->assertSame(['Building One', 'All buildings'], array_column($list, 'filter'));
        $this->assertSame('1 occupied · 1 check out', $list[0]['summary']);
        $this->assertSame('1 room · 1 pax', $list[1]['summary']);
    }

    // ---------------------------------------------------------------- the printed page

    public function test_the_printed_page_is_the_room_status_report(): void
    {
        $this->stay($this->room($this->b1, '101'), 'A');
        $this->stay($this->room($this->b1, '102'), 'B');
        $this->stay($this->room($this->b1, '103'), 'C', ['planned_departure' => '2026-12-16']);
        $this->room($this->b1, '104');
        $u = $this->user(['sheet.view', 'sheet.handover'], 'staff', 'Amina Okello');
        $this->housekeeping($u, ['building' => $this->b1->id])->assertOk();
        $h = Handover::latest('id')->firstOrFail();

        $html = $this->act($u)->get(route('admin.sheet.handover.show', $h) . '?print=1')->assertOk()->getContent();

        $this->assertStringContainsString('ROOM STATUS REPORT', $html);
        $this->assertStringContainsString('BUILDING ONE', $html);
        $this->assertStringContainsString('Wednesday 16/12/2026', $html);
        $this->assertStringContainsString('OCCUPANCY: 2', $html);
        $this->assertStringContainsString('ROOM NO.', $html);
        $this->assertSame(1, substr_count($html, '>CHECK OUT<'));
        $this->assertSame(2, substr_count($html, '>CLIENT<'));
        $this->assertSame(1, substr_count($html, '>EMPTY<'));
        $this->assertStringContainsString('class="co"', $html, 'a check out cell carries the shading class');
        $this->assertStringContainsString('print-color-adjust:exact', str_replace(' ', '', $html), 'the shading is printed');
        $this->assertStringContainsString('Printed By: Amina Okello', $html);
        $this->assertStringContainsString('Verified By:', $html);
        $this->assertStringContainsString('Signature:', $html);
        $this->assertStringContainsString('data-autoprint="1"', $html);
        $this->assertStringNotContainsString('HAND OVER LIST', $html);
    }

    public function test_floors_are_columns_three_to_a_row_like_the_excel_sheet_and_each_building_is_its_own_page(): void
    {
        // BV2-like: five floors (3 + 2), BV3-like: three floors (3)
        foreach ([0 => ['1', '2'], 1 => ['101', '102'], 2 => ['201'], 30 => ['3001', '3002'], 40 => ['4001']] as $floor => $rooms) {
            foreach ($rooms as $n) {
                $this->room($this->b1, $n, $floor);
            }
        }
        foreach ([1 => ['101'], 2 => ['201'], 3 => ['301']] as $floor => $rooms) {
            foreach ($rooms as $n) {
                $this->room($this->b2, $n, $floor);
            }
        }
        $this->housekeeping($this->boss())->assertOk();
        $h = Handover::latest('id')->firstOrFail();

        $html = $this->act($this->boss())->get(route('admin.sheet.handover.show', $h))->assertOk()->getContent();

        $this->assertSame(3, substr_count($html, '<table class="g"'), 'building one: two grids (3 floors, then 2); building two: one grid (3 floors)');
        $this->assertSame(8, substr_count($html, '>ROOM NO.<'), 'one ROOM NO. / STATUS pair per floor');
        $this->assertSame(2, substr_count($html, '<section class="bld'), 'one block per building');
        $this->assertSame(1, substr_count($html, '<section class="bld pb"'), 'a page break after the first building, none after the last one');
        $this->assertSame(1, substr_count($html, '<section class="bld"'));
        $this->assertSame(2, substr_count($html, 'ROOM STATUS REPORT'));
        $this->assertLessThan(strpos($html, 'BUILDING TWO'), strpos($html, 'BUILDING ONE'));
    }

    public function test_the_printed_page_is_the_snapshot_not_todays_rooms(): void
    {
        $s = $this->stay($this->room($this->b1, '101'), 'A');
        $this->room($this->b1, '102');
        $this->housekeeping($this->boss())->assertOk();
        $h = Handover::latest('id')->firstOrFail();

        $s->update(['status' => 'checked_out', 'checked_out_on' => '2026-12-16']);
        $this->room($this->b1, '103');
        $html = $this->act($this->boss())->get(route('admin.sheet.handover.show', $h))->assertOk()->getContent();

        $this->assertStringContainsString('OCCUPANCY: 1', $html);
        $this->assertStringNotContainsString('>103<', $html);
        $this->assertSame(1, substr_count($html, '>CLIENT<'));
    }

    // ---------------------------------------------------------------- the dialog

    public function test_the_dialog_offers_both_lists_with_restaurant_first(): void
    {
        $u = $this->user(['sheet.view', 'sheet.handover']);
        $html = $this->act($u)->get(route('admin.sheet.index'))->assertOk()->getContent();

        $this->assertStringContainsString('data-ho-kind="restaurant"', $html);
        $this->assertStringContainsString('data-ho-kind="housekeeping"', $html);
        $this->assertLessThan(strpos($html, 'data-ho-kind="housekeeping"'), strpos($html, 'data-ho-kind="restaurant"'));
        $this->assertStringContainsString('Housekeeping', $html);
    }
}
