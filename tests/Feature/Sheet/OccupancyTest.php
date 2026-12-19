<?php

namespace Tests\Feature\Sheet;

use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\Sheet\Status;
use App\Models\User;
use App\Services\DashboardInsights;
use App\Services\Sheet\HousekeepingList;
use App\Services\Sheet\SheetService;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * "Rooms occupied" on the Daily Sheet: the top card, every floor line ("Rooms occupied n · Pax n") and the table footer all come from
 * SheetService::occupancy(), so they cannot disagree. A room is occupied when a guest is in it on the day looked at: arrived today, staying
 * on, due out today and not left yet, or overdue. A guest who has already checked out, a booking that has not arrived (expected / not
 * arrived), a cancelled stay and an empty or blocked room with nobody in it are not. Each room counts once, whatever the stays on it.
 *
 * Saturday 19 December 2026, 09:00 UTC (10:00 at the hotel). BV2 and BV3 are the only active buildings.
 *
 *  BV2 · Ground  1 stays on · 2 checked in today · 3 due out today, still here · 4 left today · 5 left today and the next guest is in · 6 empty
 *  BV2 · Floor 1 101 overdue · 102 expected today (not checked in) · 103 never arrived · 104 blocked, empty · 105 blocked with a guest · 106 two stays in one room
 *  BV3 · Floor 3 301 stays on (3 people) · 302 left yesterday · 303 empty
 *  BV3 · Floor 4 401 arrived and left today · 402 stays on · 403 cancelled
 *
 * Occupied: BV2 1, 2, 3, 5, 101, 105, 106 = 7 rooms (9 pax: 2+1+1+1+1+1+2) and BV3 301, 402 = 2 rooms (4 pax) = 9 rooms, 13 pax.
 */
class OccupancyTest extends TestCase
{
    use DatabaseTransactions;

    private array $bv2 = [];
    private array $bv3 = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Setting::set('sheet_eod_timezone', 'Africa/Kinshasa');
        Setting::set('check_out_time', '12:00');
        Setting::set('sheet_auto_continue', '0');
        Carbon::setTestNow('2026-12-19 09:00:00');
        Status::flush();
        Building::query()->update(['is_active' => false]);   // the test database may hold other buildings: only the fixture counts
        $this->fixture();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('oc') . '@example.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'permissions' => [], 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function stay(string $number, array $b, array $more = []): Stay
    {
        return Stay::create(array_merge([
            'room_id' => $b[$number]->id, 'guest_name' => 'G' . $number . ' ' . uniqid(), 'arrival_date' => '2026-12-17', 'planned_departure' => '2026-12-22',
            'rate' => 100, 'pax' => 1, 'status' => 'in_house',
        ], $more));
    }

    private function fixture(): void
    {
        $b2 = Building::create(['name' => 'Belle Vie Two', 'code' => 'BV2', 'is_active' => true, 'sort_order' => 1]);
        $ground = $b2->floors()->create(['number' => 0]);
        $first = $b2->floors()->create(['number' => 1]);
        foreach (['1', '2', '3', '4', '5', '6'] as $n) {
            $this->bv2[$n] = $ground->rooms()->create(['building_id' => $b2->id, 'number' => $n]);
        }
        foreach (['101', '102', '103', '104', '106'] as $n) {
            $this->bv2[$n] = $first->rooms()->create(['building_id' => $b2->id, 'number' => $n]);
        }
        $this->bv2['105'] = $first->rooms()->create(['building_id' => $b2->id, 'number' => '105', 'status' => 'blocked', 'block_reason' => 'Leak']);
        $this->bv2['104']->update(['status' => 'blocked', 'block_reason' => 'Repairs']);

        $b3 = Building::create(['name' => 'Belle Vie Three', 'code' => 'BV3', 'is_active' => true, 'sort_order' => 2]);
        $f3 = $b3->floors()->create(['number' => 3]);
        $f4 = $b3->floors()->create(['number' => 4]);
        foreach (['301', '302', '303'] as $n) {
            $this->bv3[$n] = $f3->rooms()->create(['building_id' => $b3->id, 'number' => $n]);
        }
        foreach (['401', '402', '403'] as $n) {
            $this->bv3[$n] = $f4->rooms()->create(['building_id' => $b3->id, 'number' => $n]);
        }

        // BV2 ground
        $this->stay('1', $this->bv2, ['pax' => 2]);                                                                                   // stays on
        $this->stay('2', $this->bv2, ['arrival_date' => '2026-12-19']);                                                               // checked in today
        $this->stay('3', $this->bv2, ['planned_departure' => '2026-12-19']);                                                          // due out today, still here
        $this->stay('4', $this->bv2, ['planned_departure' => '2026-12-19', 'status' => 'checked_out', 'checked_out_on' => '2026-12-19']);   // left today
        $this->stay('5', $this->bv2, ['planned_departure' => '2026-12-19', 'status' => 'checked_out', 'checked_out_on' => '2026-12-19']);   // left today ...
        $this->stay('5', $this->bv2, ['arrival_date' => '2026-12-19']);                                                               // ... and the next guest is already in
        // BV2 floor 1
        $this->stay('101', $this->bv2, ['planned_departure' => '2026-12-17']);                                                         // overdue
        $this->stay('102', $this->bv2, ['arrival_date' => '2026-12-19', 'status' => 'reserved']);                                      // expected today
        $this->stay('103', $this->bv2, ['arrival_date' => '2026-12-17', 'status' => 'reserved']);                                      // never arrived
        $this->stay('105', $this->bv2);                                                                                                // blocked room with a guest
        $this->stay('106', $this->bv2);                                                                                                // two stays on one room
        $this->stay('106', $this->bv2);
        // BV3
        $this->stay('301', $this->bv3, ['pax' => 3]);
        $this->stay('302', $this->bv3, ['planned_departure' => '2026-12-18', 'status' => 'checked_out', 'checked_out_on' => '2026-12-18']);   // left yesterday: not on today's sheet
        $this->stay('401', $this->bv3, ['arrival_date' => '2026-12-19', 'planned_departure' => '2026-12-19', 'status' => 'checked_out', 'checked_out_on' => '2026-12-19']);
        $this->stay('402', $this->bv3);
        $this->stay('403', $this->bv3, ['status' => 'cancelled']);
    }

    /** Everything the page works from, all buildings, no filter. */
    private function page(array $q = [])
    {
        return $this->act($this->admin())->get(route('admin.sheet.index', ['building' => 'all'] + $q))->assertOk();
    }

    private function floorLines($response): array
    {
        return collect($response->viewData('pageBlocks'))->map(fn ($b) => ['floor' => $b['floor']->heading(), 'occupied' => $b['occupied'], 'pax' => $b['pax']])->all();
    }

    public function test_the_top_card_the_floor_lines_and_the_footer_count_the_same_rooms(): void
    {
        $page = $this->page();
        $summary = $page->viewData('summary');
        $lines = collect($this->floorLines($page));

        $this->assertSame(9, $summary['occupied'], 'rooms with a guest in them');
        $this->assertSame(13, $summary['pax']);
        $this->assertSame($summary['occupied'], $lines->sum('occupied'), 'the top card is the sum of the floor lines');
        $this->assertSame($summary['pax'], $lines->sum('pax'));

        // and it is what the page prints
        $html = $page->getContent();
        $this->assertMatchesRegularExpression('/Rooms occupied<\/div><div class="v">9<span[^>]*> \/ 18<\/span><\/div><div class="t">13 guests/', $html);
        foreach (['Rooms occupied 4 · Pax 5', 'Rooms occupied 3 · Pax 4', 'Rooms occupied 1 · Pax 3', 'Rooms occupied 1 · Pax 1'] as $line) {
            $this->assertStringContainsString($line, $html);   // ground and first floor of BV2, floors 3 and 4 of BV3
        }
        $this->assertSame([4, 3, 1, 1], $lines->pluck('occupied')->all());
        $this->assertStringContainsString('9 rooms occupied · Pax 13', $html);  // the footer says the same
    }

    public function test_the_card_counts_rooms_not_stays_and_not_guests_who_have_left(): void
    {
        $summary = $this->page()->viewData('summary');

        // what the old card counted: every in-house or checked-out stay on the sheet (10 in house + 3 who left today)
        $mine = app(SheetService::class)->stays(today())->whereIn('room_id', collect($this->bv2)->merge($this->bv3)->pluck('id'));
        $this->assertSame(13, $mine->whereIn('status', ['in_house', 'checked_out'])->count());
        $this->assertSame(9, $summary['occupied']);
        // the rooms the floor map and the ledger show with a guest in them: not arrived, expected, left, blocked-and-empty and empty rooms are not there
        $occupied = collect($this->page()->viewData('mapBlocks'))->flatMap(fn ($b) => $b['rooms'])
            ->filter(fn ($r) => collect($r['rows'])->contains(fn ($row) => in_array($row['state'], SheetService::OCCUPYING, true)))
            ->map(fn ($r) => (string) $r['room']->number)->all();
        $this->assertEqualsCanonicalizing(['1', '2', '3', '5', '101', '105', '106', '301', '402'], $occupied);
        $this->assertCount($summary['occupied'], $occupied);
    }

    public function test_the_card_splits_the_total_per_building(): void
    {
        $page = $this->page();
        $by = collect($page->viewData('summary')['buildings'])->keyBy('name');

        $this->assertSame(7, $by['BV2']['occupied']);
        $this->assertSame(2, $by['BV3']['occupied']);
        $this->assertSame(12, $by['BV2']['rooms']);
        $this->assertSame(6, $by['BV3']['rooms']);
        $this->assertStringContainsString('BV2 7 · BV3 2', $page->getContent());
        // the building tabs show the same numbers
        $this->assertSame([7, 2], collect($page->viewData('perBuilding'))->values()->all());
    }

    public function test_the_footer_follows_the_filters_and_still_matches_the_floor_lines(): void
    {
        // one building: its two floor lines and the footer, the card stays the whole hotel
        $page = $this->act($this->admin())->get(route('admin.sheet.index', ['building' => Building::where('code', 'BV3')->value('id')]))->assertOk();
        $this->assertSame(9, $page->viewData('summary')['occupied']);
        $this->assertSame(2, collect($this->floorLines($page))->sum('occupied'));
        $this->assertStringContainsString('2 rooms occupied · Pax 4', $page->getContent());

        // a quick filter shows other rows: the lines and the footer are worked out from what is shown, by the same rule
        $page = $this->page(['f' => 'leaving']);
        $lines = collect($this->floorLines($page));
        $this->assertSame(1, $lines->sum('occupied'), 'only room 3 is still in the house and leaving');
        $this->assertStringContainsString('1 room occupied · Pax 1', $page->getContent());
        $this->assertSame(9, $page->viewData('summary')['occupied'], 'the card is not a filter result');
    }

    public function test_a_past_day_counts_the_guests_who_were_in_house_then_and_have_left_since(): void
    {
        // 18 December: rooms 4 and 5 still had the guests who checked out on the 19th; 2, 5 (new guest), 102 and 401 had not arrived; 302 left that day
        $page = $this->page(['date' => '2026-12-18']);
        $summary = $page->viewData('summary');
        $lines = collect($this->floorLines($page));

        $this->assertSame(9, $summary['occupied']);   // 1, 3, 4, 5, 101, 105, 106, 301, 402
        $this->assertSame($summary['occupied'], $lines->sum('occupied'));
        $this->assertSame($summary['pax'], $lines->sum('pax'));
    }

    public function test_the_check_in_and_check_out_cards_count_the_same_rows_as_the_chips(): void
    {
        $page = $this->page();
        $summary = $page->viewData('summary');
        $counts = $page->viewData('counts');

        $this->assertSame(3, $summary['arrivals'], 'rooms 2, 5 and 401 got a guest today (401 left again)');
        $this->assertSame(4, $summary['departures'], 'room 3 leaves, 4, 5 and 401 left');
        $this->assertSame($summary['departures'], $counts['leaving']);
    }

    public function test_an_automatic_continue_after_check_out_time_does_not_change_the_count(): void
    {
        Setting::set('sheet_auto_continue', '1');
        Setting::set('doorcards_grace_minutes', '30');
        Carbon::setTestNow('2026-12-19 14:00:00');   // 15:00 at the hotel: past 12:00 + 30 minutes, room 3's guest is shown as CONTINUE
        Status::flush();
        $page = $this->page();

        $this->assertSame('continue', collect($page->viewData('mapBlocks'))->flatMap(fn ($b) => $b['rooms'])->first(fn ($r) => $r['room']->number === '3')['rows'][0]['state']);
        $this->assertSame(9, $page->viewData('summary')['occupied']);
        $this->assertSame(9, collect($this->floorLines($page))->sum('occupied'));
    }

    public function test_the_dashboard_the_week_before_and_the_sheet_use_the_same_rule(): void
    {
        $u = $this->admin();
        $sheet = (new DashboardInsights($u))->rightNow()['sheet'];

        $this->assertSame(9, $sheet['occupied']);
        $this->assertSame(13, $sheet['pax']);
        $this->assertSame(10, $sheet['stays'], 'stays in those 9 rooms (room 106 has two)');
        $this->assertSame(['BV2' => 7, 'BV3' => 2], collect($sheet['buildings'])->pluck('occupied', 'name')->sortKeys()->all());
        // blocked rooms are not lettable: 104 is blocked and empty, 105 is blocked but has a guest
        $this->assertSame(2, $sheet['blocked']);
    }

    public function test_the_housekeeping_occupancy_is_the_rooms_that_stay_on_and_the_difference_is_the_rooms_being_left(): void
    {
        $day = today();
        $hk = collect(app(HousekeepingList::class)->blocks($day))->keyBy('name');
        $sheet = app(SheetService::class);
        $stays = $sheet->stays($day)->whereIn('room_id', collect($this->bv2)->merge($this->bv3)->pluck('id'));
        $byRoom = $stays->groupBy('room_id');

        // The housekeeping sheet's OCCUPANCY counts CLIENT rooms (a guest who stays on, or arrived today); a room being left is CHECK OUT.
        // So it is the sheet's rooms occupied minus the occupied rooms whose guest leaves or is overdue.
        $leavingButHere = 0;
        foreach (['3', '101'] as $n) {   // due out today and overdue: occupied on the sheet, CHECK OUT on the housekeeping sheet
            $leavingButHere++;
            $this->assertSame('checkout', HousekeepingList::status($this->bv2[$n], $byRoom->get($this->bv2[$n]->id, collect()), $day));
        }
        $sheetOccupied = $sheet->occupancyOnDay($stays, $day)['rooms'];
        $this->assertSame(9, $sheetOccupied);
        $this->assertSame($sheetOccupied - $leavingButHere, HousekeepingList::totals($hk)['occupancy']);
    }
}
