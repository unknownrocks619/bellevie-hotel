<?php

namespace Tests\Feature\Sheet;

use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Floor;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Models\UserPreference;
use App\Support\Permissions;
use App\Services\TwoFactor;
use App\Services\PaymentProofs;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Client Sheet: buildings → floors → rooms with tags, then stays with charges, payments and company settlement. */
class ClientSheetTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Carbon::setTestNow('2026-12-14 10:00:00');
        // proofs go to private Cloudinary storage: never from tests
        $this->app->instance(PaymentProofs::class, new class extends PaymentProofs {
            public function __construct() {}
            protected function push(UploadedFile $file, string $folder): array { return ['public_id' => 'test/proofs/' . uniqid(), 'resource_type' => 'image', 'format' => 'jpg', 'bytes' => 10]; }
            public function signedLink(string $publicId, string $format, string $resourceType = 'image'): string { return 'https://api.cloudinary.test/proof/' . $publicId; }
            protected function remove(string $publicId, string $resourceType): void {}
        });
    }

    /** What the shared payment dialog posts (the "Other" method keeps the test free of bank settings). */
    private function pay(float $amount, array $more = []): array
    {
        return $more + ['method' => 'other', 'amount' => $amount, 'paid_at' => '2026-12-13', 'details' => ['reference' => 'R-' . uniqid(), 'note' => 'Settlement'], 'proof' => UploadedFile::fake()->image('slip.jpg')];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(string $role = 'super_admin', array $perms = []): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('cs') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function room(string $number = '101'): Room
    {
        $b = Building::create(['name' => 'BV' . uniqid()]);
        $f = $b->floors()->create(['number' => 1]);

        return $f->rooms()->create(['building_id' => $b->id, 'number' => $number]);
    }

    private function stay(Room $room, array $a = []): Stay
    {
        return Stay::create($a + ['room_id' => $room->id, 'guest_name' => 'Guest', 'arrival_date' => '2026-11-14', 'rate' => 95, 'status' => 'in_house']);
    }

    // ---- setup

    public function test_the_totals_strip_needs_its_own_permissions(): void
    {
        $b = Building::create(['name' => 'Building 2', 'code' => 'BV2']);
        $floor = $b->floors()->create(['number' => 0]);
        $floor->rooms()->create(['building_id' => $b->id, 'number' => '101', 'status' => 'active']);
        $url = route('admin.sheet.index', ['building' => 'all']);

        $none = $this->admin('staff', ['sheet.view']);
        $this->act($none)->get($url)->assertOk()->assertDontSee('Rooms occupied')->assertDontSee('Still due')->assertDontSee('Billed')->assertSee('sx-map tall', false);

        $rooms = $this->admin('staff', ['sheet.view', 'sheet.kpi_rooms']);
        $this->act($rooms)->get($url)->assertSee('Rooms occupied')->assertSee('Check-in')->assertDontSee('Still due')->assertDontSee('Billed')->assertDontSee('sx-map tall', false);

        $money = $this->admin('staff', ['sheet.view', 'sheet.kpi_money']);
        $this->act($money)->get($url)->assertSee('Still due')->assertSee('Billed')->assertDontSee('Check-in</div>', false);

        $this->act($this->admin('super_admin'))->get($url)->assertSee('Rooms occupied')->assertSee('Still due');
    }

    public function test_floors_are_generated_in_one_go_from_a_start_number_and_count(): void
    {
        $b = Building::create(['name' => 'Building 3', 'code' => 'BV3']);
        $this->act($this->admin())->post(route('admin.sheet-setup.floors.generate', $b), ['start' => 1, 'count' => 3])->assertRedirect();
        $this->assertSame([1, 2, 3], $b->floors()->pluck('number')->all());

        // running again over an overlapping range only adds the missing floors
        $this->act($this->admin())->post(route('admin.sheet-setup.floors.generate', $b), ['start' => 2, 'count' => 3]);
        $this->assertSame([1, 2, 3, 4], $b->floors()->pluck('number')->all());
        $this->assertSame('Floor 2', $b->floors()->where('number', 2)->first()->heading());
    }

    /** The hotel's own rooms list (website Rooms): the only names a sheet room may be tagged with. */
    private function hotelRooms(array $names): void
    {
        $type = \App\Models\RoomType::first() ?? \App\Models\RoomType::create(['name' => 'Test type', 'slug' => 'test-type-' . uniqid()]);
        foreach ($names as $i => $n) {
            \Illuminate\Support\Facades\DB::table('rooms')->insert(['room_type_id' => $type->id, 'name' => $n, 'slug' => \Illuminate\Support\Str::slug($n) . '-' . uniqid(), 'room_number' => 'T' . $i, 'description' => 'x', 'price_per_night' => 90, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_floors_belong_to_a_building_and_rooms_are_generated_with_tags(): void
    {
        $this->hotelRooms(['Double bed', 'Balcony']);
        $b = Building::create(['name' => 'B']);
        $f = $b->floors()->create(['number' => 1]);
        $this->act($this->admin())->post(route('admin.sheet-setup.rooms.generate', $f), ['first' => 101, 'count' => 4, 'tags' => ['Double bed', 'double bed', 'Balcony'], 'default_rate' => 95])->assertRedirect();

        $rooms = $f->rooms()->get();
        $this->assertSame(['101', '102', '103', '104'], $rooms->pluck('number')->all());
        $this->assertEqualsCanonicalizing(['Balcony', 'Double bed'], $rooms->first()->tags->pluck('name')->all()); // same tag in two cases = one tag
        $this->assertSame(1, \App\Models\Sheet\Tag::where('name', 'Double bed')->count());

        // a number that exists in the building is skipped, in any floor
        $f2 = $b->floors()->create(['number' => 2]);
        $this->act($this->admin())->post(route('admin.sheet-setup.rooms.generate', $f2), ['first' => 103, 'count' => 3]);
        $this->assertSame(['105'], $f2->rooms()->get()->pluck('number')->map(fn ($n) => (string) $n)->all());
    }

    public function test_a_room_can_be_retagged_and_bulk_tagged(): void
    {
        $this->hotelRooms(['Double bed', 'Twin']);
        $r = $this->room('101');
        $r2 = $r->floor->rooms()->create(['building_id' => $r->building_id, 'number' => '102']);
        $this->act($this->admin())->put(route('admin.sheet-setup.rooms.update', $r), ['number' => '101', 'status' => 'active', 'tags' => ['Double bed']])->assertRedirect();
        $this->assertSame(['Double bed'], $r->fresh()->tags->pluck('name')->all());

        $this->act($this->admin())->post(route('admin.sheet-setup.rooms.bulk-tags', $r->building), ['rooms' => [$r->id, $r2->id], 'tag' => 'Twin', 'mode' => 'add']);
        $this->assertCount(2, $r->fresh()->tags);
        $this->assertCount(1, $r2->fresh()->tags);
        $this->act($this->admin())->post(route('admin.sheet-setup.rooms.bulk-tags', $r->building), ['rooms' => [$r->id], 'tag' => 'twin', 'mode' => 'remove']);
        $this->assertSame(['Double bed'], $r->fresh()->tags->pluck('name')->all());
    }

    public function test_amounts_carry_the_currency_symbol_on_the_sheet_and_in_the_guest_panel(): void
    {
        \App\Models\Setting::set('currency_symbol', '€');
        $s = $this->stay($this->room('101'), ['rate' => 80, 'arrival_date' => today()->toDateString(), 'status' => 'in_house']);
        $page = $this->act($this->admin())->get(route('admin.sheet.index'))->assertOk();
        $page->assertSee('€80.00', false)->assertDontSee('<td class="r">80.00</td>', false);
        $panel = $this->act($this->admin())->get(route('admin.sheet.stays.show', $s))->assertOk();
        $panel->assertSee('<span class="input-group-text">€</span>', false);
    }

    public function test_tags_can_only_come_from_the_hotels_rooms_list(): void
    {
        $this->hotelRooms(['Executive Suite']);
        $a = $this->room('101');
        $b = $a->floor->rooms()->create(['building_id' => $a->building_id, 'number' => '120']);
        // typing anything else is refused everywhere
        $this->act($this->admin())->put(route('admin.sheet-setup.rooms.update', $a), ['number' => '101', 'status' => 'active', 'tags' => ['Made up']])->assertSessionHasErrors('tags.0');
        $this->act($this->admin())->post(route('admin.sheet-setup.rooms.bulk-tags', $a->building), ['rooms' => [$a->id], 'tag' => 'Made up', 'mode' => 'add'])->assertSessionHas('error');
        $this->assertCount(0, $a->fresh()->tags);
        // several rooms in one go: Executive Suite → 101, 120 (any case)
        $this->act($this->admin())->post(route('admin.sheet-setup.rooms.bulk-tags', $a->building), ['rooms' => [$a->id, $b->id], 'tag' => 'executive suite', 'mode' => 'add'])->assertSessionHas('success');
        $this->assertSame(['Executive Suite'], $a->fresh()->tags->pluck('name')->all());
        $this->assertSame(['Executive Suite'], $b->fresh()->tags->pluck('name')->all());
        // an older free-text tag the room already has may stay when the room is saved
        $a->tags()->attach(\App\Models\Sheet\Tag::named('Balcony')->id);
        $this->act($this->admin())->put(route('admin.sheet-setup.rooms.update', $a), ['number' => '101', 'status' => 'active', 'tags' => ['Executive Suite', 'Balcony']])->assertSessionHasNoErrors();
        $this->assertCount(2, $a->fresh()->tags);
        // the building page offers the list in the bulk bar
        $this->act($this->admin())->get(route('admin.sheet-setup.buildings.show', $a->building))->assertOk()->assertSee('<option value="Executive Suite">', false)->assertDontSee('placeholder="Tag, e.g. Double bed"', false);
    }

    public function test_a_room_with_a_guest_cannot_be_blocked_or_deleted(): void
    {
        $r = $this->room();
        $this->stay($r);
        $this->act($this->admin())->put(route('admin.sheet-setup.rooms.update', $r), ['number' => '101', 'status' => 'blocked'])->assertSessionHas('error');
        $this->assertSame('active', $r->fresh()->status);
        $this->act($this->admin())->delete(route('admin.sheet-setup.rooms.destroy', $r))->assertSessionHas('error');
        $this->assertNotNull(Room::find($r->id));
    }

    public function test_setup_pages_render(): void
    {
        $r = $this->room();
        $this->act($this->admin())->get(route('admin.sheet-setup.buildings.index'))->assertOk()->assertSee($r->building->name);
        $this->act($this->admin())->get(route('admin.sheet-setup.buildings.show', $r->building))->assertOk()->assertSee('Generate floors')->assertSee('101');
    }

    // ---- figures

    public function test_figures_follow_their_sheet(): void
    {
        $r = $this->room();
        // arrived 14 Nov, as of 14 Dec: both days count = 31 days × 95
        $s = $this->stay($r);
        $s->charges()->create(['kind' => 'resto', 'amount' => 124, 'charged_on' => '2026-12-01']);
        $s->charges()->create(['kind' => 'laundry', 'amount' => 70, 'charged_on' => '2026-12-05']);
        $p = Payment::create(['amount' => 152, 'paid_on' => '2026-12-10', 'method' => 'cash']);
        $p->allocations()->create(['stay_id' => $s->id, 'amount' => 152]);

        $f = $s->fresh(['charges', 'allocations.payment'])->figures(today());
        $this->assertSame(31, $f['days']);
        $this->assertEquals(2945, $f['room']);
        $this->assertEquals(194, $f['charges']);
        $this->assertEquals(2945 + 194 - 152, $f['due']);
        $this->assertSame('due', $f['pay']);

        // as of an earlier day the later entries are not counted yet
        $earlier = $s->fresh(['charges', 'allocations.payment'])->figures(Carbon::parse('2026-12-02'));
        $this->assertSame(19, $earlier['days']);
        $this->assertEquals(124, $earlier['charges']);
        $this->assertEquals(0, $earlier['paid']);
    }

    public function test_days_can_be_counted_as_nights_and_stop_at_check_out(): void
    {
        $r = $this->room();
        $s = $this->stay($r, ['arrival_date' => '2026-12-12', 'status' => 'checked_out', 'checked_out_on' => '2026-12-13']);
        $this->assertSame(1, $s->days(today())); // hotel counting: the check-out day is not a day, 12/12 to 13/12 is 1
        $this->assertTrue($s->countsNights());
        Setting::set('sheet_inclusive_days', '0');
        $this->assertSame(1, $s->days(today()));
        $this->assertFalse($s->countsNights());
        $this->assertEquals(95, $s->roomTotal(today()));
    }

    public function test_a_guest_who_has_left_is_counted_by_nights_and_one_still_in_the_house_by_days(): void
    {
        $r = $this->room();
        $left = $this->stay($r, ['arrival_date' => '2026-12-10', 'status' => 'checked_out', 'checked_out_on' => '2026-12-13']);
        $this->assertSame(3, $left->days(today()));                                  // nights: 10, 11, 12
        $this->assertSame(3, $left->days(Carbon::parse('2026-12-20')));               // frozen once left
        $this->assertSame(2, $left->days(Carbon::parse('2026-12-11')));               // still in the house on 11/12: both ends count
        $this->assertSame(3, $left->days(Carbon::parse('2026-12-12')));
        $this->assertSame(3, $left->days(Carbon::parse('2026-12-13')));               // the check-out day adds nothing
        $this->assertEquals('2026-12-13', $left->countedUntil(today())->toDateString()); // screens still show the check-out date after the arrow

        $same = $this->stay($this->room('2'), ['arrival_date' => '2026-12-12', 'status' => 'checked_out', 'checked_out_on' => '2026-12-12']);
        $this->assertSame(1, $same->days(today()));                                  // a same-day stay is 1

        $in = $this->stay($this->room('3'), ['arrival_date' => '2026-12-10']);
        $this->assertSame(5, $in->days(Carbon::parse('2026-12-14')));                // in the house: both the arrival day and the day looked at
    }

    public function test_overpaying_shows_as_credit_not_paid(): void
    {
        $r = $this->room();
        $s = $this->stay($r, ['arrival_date' => '2026-12-12']);
        $p = Payment::create(['amount' => 400, 'paid_on' => '2026-12-12', 'method' => 'cash']);
        $p->allocations()->create(['stay_id' => $s->id, 'amount' => 400]);
        $f = $s->fresh(['charges', 'allocations.payment'])->figures(today());
        $this->assertSame('credit', $f['pay']);
        $this->assertEquals(-115, $f['due']);
    }

    public function test_row_states(): void
    {
        $r = $this->room();
        $d = today();
        $this->assertSame('checkin', $this->stay($r, ['arrival_date' => $d])->state($d));
        $this->assertSame('continue', $this->stay($this->room('2'), ['arrival_date' => '2026-12-01'])->state($d));
        $this->assertSame('departing', $this->stay($this->room('3'), ['arrival_date' => '2026-12-01', 'planned_departure' => $d])->state($d));
        $this->assertSame('overdue', $this->stay($this->room('4'), ['arrival_date' => '2026-12-01', 'planned_departure' => '2026-12-10'])->state($d));
        $this->assertSame('checkout', $this->stay($this->room('5'), ['arrival_date' => '2026-12-01', 'status' => 'checked_out', 'checked_out_on' => $d])->state($d));
        $this->assertSame('noshow', $this->stay($this->room('6'), ['arrival_date' => '2026-12-12', 'status' => 'reserved'])->state($d));
        $this->assertSame('expected', $this->stay($this->room('7'), ['arrival_date' => $d, 'status' => 'reserved'])->state($d));
    }

    // ---- guests who have left, room moves

    public function test_a_guest_who_checked_out_leaves_the_ledger_and_is_listed_only_under_check_out(): void
    {
        $r = $this->room('102');
        $d = today();
        // checked out today with no payments at all (a guest that came from the Google Sheet), and another guest staying on
        $this->stay($r, ['guest_name' => 'MR LEFT TODAY', 'arrival_date' => $d->copy()->subDays(2), 'status' => 'checked_out', 'checked_out_on' => $d]);
        $this->stay($r->floor->rooms()->create(['building_id' => $r->building_id, 'number' => '103']), ['guest_name' => 'MS STILL HERE', 'arrival_date' => $d->copy()->subDays(2)]);
        $u = $this->admin();

        $all = route('admin.sheet.index', ['building' => $r->building_id]);
        $this->act($u)->get($all)->assertOk()->assertDontSee('MR LEFT TODAY')->assertSee('MS STILL HERE');
        $this->act($u)->get($all . '&f=leaving')->assertOk()->assertSee('MR LEFT TODAY');
        $this->act($u)->get($all . '&f=owing')->assertOk()->assertDontSee('MR LEFT TODAY');
        $this->act($u)->get($all . '&q=LEFT')->assertOk()->assertSee('MR LEFT TODAY');   // a search still finds them

        // looking at the day before, the guest was still in the room
        $this->act($u)->get($all . '&date=' . $d->copy()->subDay()->toDateString())->assertOk()->assertSee('MR LEFT TODAY');
        // the day after, they are gone from the sheet altogether
        $this->act($u)->get($all . '&f=leaving&date=' . $d->copy()->addDay()->toDateString())->assertOk()->assertDontSee('MR LEFT TODAY');
    }

    public function test_the_counts_keep_check_out_and_leave_the_checked_out_guest_out_of_the_rest(): void
    {
        $r = $this->room('102');
        $this->stay($r, ['arrival_date' => today()->subDays(2), 'status' => 'checked_out', 'checked_out_on' => today()]);
        $this->stay($r->floor->rooms()->create(['building_id' => $r->building_id, 'number' => '103']), ['arrival_date' => today()->subDays(2)]);
        $blocks = app(\App\Services\Sheet\SheetService::class)->board($r->building->load('floors.rooms'), today(), app(\App\Services\Sheet\SheetService::class)->stays(today()));
        $c = app(\App\Services\Sheet\SheetService::class)->counts($blocks);
        $this->assertSame(1, $c['leaving']);
        $this->assertSame(1, $c['empty']);   // the room of the guest who left
    }

    public function test_a_guest_can_be_moved_to_another_building_floor_and_room_with_a_reason(): void
    {
        $from = $this->room('1');
        $to = $this->room('101');
        $stay = $this->stay($from, ['guest_name' => 'MR MOVER', 'arrival_date' => today()->subDays(5), 'planned_departure' => today()->addDays(3)]);
        $stay->charges()->create(['kind' => 'resto', 'amount' => 20, 'charged_on' => today()->subDay()]);
        $u = $this->admin();

        // a reason is required
        $this->act($u)->post(route('admin.sheet.stays.move', $stay), ['to_room_id' => $to->id, 'moved_on' => today()->toDateString(), 'reason' => ''])->assertSessionHasErrors('reason');
        $this->assertSame($from->id, $stay->fresh()->room_id);

        $this->act($u)->post(route('admin.sheet.stays.move', $stay), ['to_room_id' => $to->id, 'moved_on' => today()->toDateString(), 'reason' => 'Air conditioning broke'])->assertRedirect();
        $stay->refresh();
        $this->assertSame($to->id, $stay->room_id);
        $this->assertSame(today()->subDays(5)->toDateString(), $stay->arrival_date->toDateString());   // one continuous stay
        $this->assertSame('in_house', $stay->status);
        $this->assertSame(1, $stay->charges()->count());
        $mv = $stay->moves()->first();
        $this->assertSame([$from->id, $to->id, 'Air conditioning broke'], [$mv->from_room_id, $mv->to_room_id, $mv->reason]);
        $this->assertStringContainsString('Room 1', $mv->from_label);
        $this->assertStringContainsString('Room 101', $mv->to_label);
        $this->assertSame($u->id, $mv->user_id);

        // the old room is free for the next guest from now on
        $this->stay($from, ['guest_name' => 'NEXT', 'arrival_date' => today()]);
        $this->assertSame(1, Stay::where('room_id', $from->id)->where('status', 'in_house')->count());
    }

    public function test_a_move_is_refused_into_a_taken_or_blocked_room_and_without_permission(): void
    {
        $a = $this->room('1');
        $b = $this->room('2');
        $stay = $this->stay($a, ['arrival_date' => today()->subDays(2)]);
        $this->stay($b, ['guest_name' => 'TAKEN', 'arrival_date' => today()->subDay()]);
        $u = $this->admin();
        $body = fn ($room) => ['to_room_id' => $room->id, 'moved_on' => today()->toDateString(), 'reason' => 'Noise'];

        $this->act($u)->post(route('admin.sheet.stays.move', $stay), $body($b))->assertSessionHas('error');
        $this->assertSame($a->id, $stay->fresh()->room_id);

        $blocked = $this->room('3');
        $blocked->update(['status' => 'blocked', 'block_reason' => 'Repairs']);
        $this->act($u)->post(route('admin.sheet.stays.move', $stay), $body($blocked))->assertSessionHas('error');

        $free = $this->room('4');
        $this->act($this->admin('staff', ['sheet.view', 'sheet.edit']))->post(route('admin.sheet.stays.move', $stay), $body($free))->assertForbidden();
        $this->act($this->admin('staff', ['sheet.view', 'sheet.move']))->post(route('admin.sheet.stays.move', $stay), $body($free))->assertRedirect();
        $this->assertSame($free->id, $stay->fresh()->room_id);
    }

    public function test_editing_a_stay_changes_only_the_stay_never_the_guest_list(): void
    {
        $r = $this->room('1');
        $other = $this->room('2');
        $guest = \App\Models\Guest::create(['initials' => 'Mr', 'first_name' => 'Test', 'last_name' => 'Guest', 'email' => 'test@test.com', 'phone' => '9999999', 'source' => 'staff']);
        $stay = $this->stay($r, ['guest_name' => 'Test Guest', 'guest_initials' => 'Mr', 'guest_id' => $guest->id, 'guest_email' => 'test@test.com', 'guest_phone' => '9999999', 'arrival_date' => today()->subDay()]);
        $u = $this->admin();
        $base = ['guest_initials' => 'Mr', 'guest_name' => 'Test Guest', 'pax' => 1, 'arrival_date' => today()->subDay()->toDateString(), 'rate' => 95, 'company_id' => '', 'planned_departure' => '', 'notes' => '', 'room_id' => $other->id];

        $this->act($u)->put(route('admin.sheet.stays.update', $stay), $base + ['email' => 'test@test.com', 'phone' => '9999999'])->assertSessionHasNoErrors();
        $this->assertSame($r->id, $stay->fresh()->room_id);   // the room only changes through a move

        // changes made on the stay stay on the stay
        $this->act($u)->put(route('admin.sheet.stays.update', $stay), ['guest_initials' => 'Dr', 'guest_name' => 'NEW NAME', 'email' => 'Other@Example.test', 'phone' => '+243 99 000', 'special_requests' => 'Quiet room'] + $base)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $stay->refresh();
        $this->assertSame(['Dr', 'New Name', 'other@example.test', '+243 99 000', 'Quiet room', $guest->id], [$stay->guest_initials, $stay->guest_name, $stay->guest_email, $stay->guest_phone, $stay->special_requests, $stay->guest_id]);
        $g = $guest->fresh();
        $this->assertSame(['Mr', 'Test', 'Guest', 'test@test.com', '9999999'], [$g->initials, $g->first_name, $g->last_name, $g->email, $g->phone]);

        // and the other way round: changing the guest does not change the stay
        $guest->update(['first_name' => 'Changed', 'email' => 'changed@example.test']);
        $this->assertSame(['New Name', 'other@example.test'], [$stay->fresh()->guest_name, $stay->fresh()->guest_email]);

        // "Yes, use this guest": the guest's details are copied onto the stay (the guest is not changed)
        $web = \App\Models\Guest::create(['initials' => 'Mrs', 'first_name' => 'WEB', 'last_name' => 'guest', 'email' => 'web@example.test', 'phone' => '+243 81 234 5678', 'special_requests' => 'Sea view', 'source' => 'frontend']);
        $this->assertSame('Web', $web->first_name);   // names are always stored in Title Case
        $this->act($u)->put(route('admin.sheet.stays.update', $stay), ['guest_id' => $web->id, 'guest_name' => 'typed over', 'email' => 'web@example.test'] + $base)->assertSessionHasNoErrors()->assertSessionMissing('error');
        $stay->refresh();
        $this->assertSame([$web->id, 'Mrs', 'Web Guest', 'web@example.test', '+243 81 234 5678', 'Sea view'], [$stay->guest_id, $stay->guest_initials, $stay->guest_name, $stay->guest_email, $stay->guest_phone, $stay->special_requests]);
        $this->assertSame('Web', $web->fresh()->first_name);

        // staff who cannot see contacts keep the stored email / phone when they leave them blank
        $masked = $this->admin('staff', ['sheet.view', 'sheet.edit']);
        $this->act($masked)->put(route('admin.sheet.stays.update', $stay), ['guest_name' => 'Web Guest', 'email' => '', 'phone' => ''] + $base)->assertSessionHasNoErrors();
        $this->assertSame(['web@example.test', '+243 81 234 5678'], [$stay->fresh()->guest_email, $stay->fresh()->guest_phone]);
    }

    public function test_the_floor_map_amounts_need_their_own_permission(): void
    {
        $r = $this->room('5');
        $this->stay($r, ['guest_name' => 'Owes Money', 'arrival_date' => today()->subDays(3), 'rate' => 123]);
        $url = route('admin.sheet.index', ['building' => $r->building_id]);

        $this->act($this->admin('staff', ['sheet.view']))->get($url)->assertOk()->assertDontSee('due $492.00', false);   // the cell tooltip has no amount
        $with = $this->act($this->admin('staff', ['sheet.view', 'sheet.map_amounts']))->get($url)->assertOk();
        $this->assertStringContainsString('due $492.00', $with->getContent());   // 4 days x 123, in the cell's tooltip
        $this->assertStringContainsString('class="sx-cell', $with->getContent());
    }

    public function test_the_header_has_a_new_check_in_button_that_picks_a_room_from_a_map_of_free_rooms(): void
    {
        $free = $this->room('21');
        $taken = $this->room('22');
        $blocked = $this->room('23');
        $later = $this->room('24');
        $blocked->update(['status' => 'blocked', 'block_reason' => 'Repairs']);
        $this->stay($taken, ['arrival_date' => today()->subDay(), 'planned_departure' => today()->addDays(3)]);
        $this->stay($later, ['arrival_date' => today()->addDays(10), 'planned_departure' => today()->addDays(12), 'status' => 'reserved']);
        $u = $this->admin();
        $btn = 'class="cs-btn gold" data-new-stay-any';

        $this->act($u)->get(route('admin.sheet.index', ['building' => $free->building_id]))->assertOk()->assertSee($btn, false)->assertSee('New check-in')->assertSee('id="csNSMap"', false)->assertSee('id="csNSSearch"', false)->assertSee('id="csNSAll"', false);
        // looking back at an earlier day, or without permission to check in, there is no button
        $this->act($u)->get(route('admin.sheet.index', ['building' => $free->building_id, 'date' => today()->subDays(2)->toDateString()]))->assertDontSee($btn, false);
        $view = $this->admin('staff', ['sheet.view']);
        $this->act($view)->get(route('admin.sheet.index', ['building' => $free->building_id]))->assertOk()->assertDontSee($btn, false);
        $this->act($view)->getJson(route('admin.sheet.availability', ['from' => today()->toDateString()]))->assertForbidden();

        $cells = fn ($q) => collect($this->act($u)->getJson(route('admin.sheet.availability', $q))->assertOk()->json('floors'))->pluck('rooms')->flatten(1);
        $ids = fn ($q) => $cells($q)->where('free', true)->pluck('number')->all();
        // today to +2 days: 22 is in use, 23 is blocked, 24 is only booked later
        $this->assertEqualsCanonicalizing(['21', '24'], $ids(['from' => today()->toDateString(), 'to' => today()->addDays(2)->toDateString()]));
        // a stay that runs into the booking on the 10th loses room 24 (22 has left by then); open ended from tomorrow loses both
        $this->assertEqualsCanonicalizing(['21', '22'], $ids(['from' => today()->addDays(8)->toDateString(), 'to' => today()->addDays(11)->toDateString()]));
        $this->assertEqualsCanonicalizing(['21'], $ids(['from' => today()->addDay()->toDateString()]));
        // after the guest in 22 leaves (planned day) it is free again; the check-out day itself is free for a new arrival
        $this->assertContains('22', $ids(['from' => today()->addDays(3)->toDateString(), 'to' => today()->addDays(5)->toDateString()]));
        $this->assertNotContains('23', $ids(['from' => today()->addDays(30)->toDateString(), 'to' => today()->addDays(31)->toDateString()]));

        // every room comes back for the "show all" switch, with the reason it can't be picked
        $all = $cells(['from' => today()->toDateString(), 'to' => today()->addDays(2)->toDateString()]);
        $this->assertSame(['21', '22', '23', '24'], $all->pluck('number')->all());
        $this->assertStringContainsString('Blocked', $all->firstWhere('number', '23')['reason']);
        $this->assertStringContainsString('Taken by', $all->firstWhere('number', '22')['reason']);
        $this->assertNull($all->firstWhere('number', '21')['reason']);

        $this->act($u)->getJson(route('admin.sheet.availability', ['from' => today()->toDateString(), 'to' => today()->subDay()->toDateString()]))->assertStatus(422);

        // the picked room's own address takes the check-in
        $this->act($u)->post(route('admin.sheet.stays.store', $free), ['guest_name' => 'Pick Test', 'pax' => 1, 'arrival_date' => today()->toDateString(), 'rate' => 50, 'arrived' => 1])->assertSessionHas('success');
        $this->assertSame('Pick Test', $free->stays()->first()->guest_name);
    }

    public function test_an_empty_room_has_a_visible_check_in_button_here_and_on_its_history_page(): void
    {
        $r = $this->room('7');
        $u = $this->admin();
        $ledger = route('admin.sheet.index', ['building' => $r->building_id, 'f' => 'empty']);

        // the empty row carries a visible Check in button (not hidden)
        $html = $this->act($u)->get($ledger)->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<button type="button" class="cs-btn sm" data-new-stay data-room="' . $r->id . '"/', $html);

        // the room's history page offers it too and opens the form on the sheet
        $hist = $this->act($u)->get(route('admin.sheet.rooms.history', $r))->assertOk()->assertSee('Check in a guest');
        $url = route('admin.sheet.index', ['building' => $r->building_id, 'checkin' => $r->id]);
        $hist->assertSee(e($url), false);
        $this->act($u)->get($url)->assertOk()->assertSee('id="sxAutoCheckin"', false);

        // not when someone is in the room, when it is blocked, or without permission to check guests in
        $this->stay($r, ['arrival_date' => today()->subDay()]);
        $this->act($u)->get(route('admin.sheet.rooms.history', $r))->assertDontSee('Check in a guest');
        $b = $this->room('8');
        $b->update(['status' => 'blocked', 'block_reason' => 'Repairs']);
        $this->act($u)->get(route('admin.sheet.rooms.history', $b))->assertDontSee('Check in a guest');
        $free = $this->room('9');
        $this->act($this->admin('staff', ['sheet.view', 'sheet.history']))->get(route('admin.sheet.rooms.history', $free))->assertOk()->assertDontSee('Check in a guest');
    }

    public function test_the_guest_lookup_finds_a_guest_by_email_or_by_the_digits_of_a_phone_number(): void
    {
        $g = \App\Models\Guest::create(['initials' => 'Mr', 'first_name' => 'Jean', 'last_name' => 'Kasongo', 'email' => 'jean@example.test', 'phone' => '+243 (0) 81-234-5678', 'source' => 'frontend']);
        $u = $this->admin();
        $url = route('admin.sheet.guests.lookup');

        $this->act($u)->getJson($url . '?email=JEAN@example.test')->assertOk()->assertJsonPath('matches.0.id', $g->id)->assertJsonPath('matches.0.by', 'email')->assertJsonPath('matches.0.display', 'Mr Jean Kasongo');
        $this->act($u)->getJson($url . '?phone=0812345678')->assertJsonPath('matches.0.id', $g->id)->assertJsonPath('matches.0.by', 'phone');
        $this->act($u)->getJson($url . '?phone=999 000 111')->assertJsonCount(0, 'matches');
        $this->act($u)->getJson($url . '?email=jean@example.test&except=' . $g->id)->assertJsonCount(0, 'matches');
        // staff who may not see contacts get them masked
        $this->act($this->admin('staff', ['sheet.view']))->getJson($url . '?email=jean@example.test')->assertJsonPath('see', false)->assertJsonPath('matches.0.email', \App\Support\Contact::email('jean@example.test', $this->admin('staff', ['sheet.view'])));
    }

    public function test_a_new_check_in_is_saved_in_the_guest_list_first_and_names_follow_one_standard(): void
    {
        $r = $this->room('1');
        $u = $this->admin();
        $post = ['guest_initials' => '', 'guest_name' => 'Mr. NWANZIA MOSES WAMBUA', 'email' => 'Nwanzia@Example.test', 'phone' => '+243 99 111 2222', 'company_id' => '', 'pax' => 1, 'arrival_date' => today()->toDateString(), 'planned_departure' => '', 'rate' => 80, 'arrived' => 1, 'notes' => ''];
        $this->act($u)->post(route('admin.sheet.stays.store', $r), $post)->assertSessionHasNoErrors();

        $stay = Stay::latest('id')->first();
        $g = \App\Models\Guest::find($stay->guest_id);
        $this->assertSame(['Mr', 'Nwanzia Moses Wambua'], [$stay->guest_initials, $stay->guest_name]);
        $this->assertSame(['Mr', 'Nwanzia', 'Moses Wambua', 'nwanzia@example.test', 'staff'], [$g->initials, $g->first_name, $g->last_name, $g->email, $g->source]);
        $this->assertSame(['nwanzia@example.test', '+243 99 111 2222'], [$stay->guest_email, $stay->guest_phone]);   // copied onto the stay

        // the same email again, without choosing the existing guest, is refused (no second copy)
        $r2 = $this->room('2');
        $this->act($u)->post(route('admin.sheet.stays.store', $r2), ['guest_name' => 'Someone Else'] + $post)->assertSessionHasErrors(null, 'stay');
        $this->assertSame(1, \App\Models\Guest::where('email', 'nwanzia@example.test')->count());
        // choosing the existing guest uses their details
        $this->act($u)->post(route('admin.sheet.stays.store', $r2), ['guest_id' => $g->id, 'guest_name' => 'whatever'] + $post)->assertSessionHasNoErrors();
        $second = Stay::latest('id')->first();
        $this->assertSame([$g->id, 'Mr', 'Nwanzia Moses Wambua'], [$second->guest_id, $second->guest_initials, $second->guest_name]);
        $this->assertSame(1, \App\Models\Guest::count());
    }

    // ---- stays

    public function test_a_room_holds_one_guest_at_a_time_but_allows_same_day_turnover(): void
    {
        $r = $this->room();
        $u = $this->admin();
        $this->stay($r, ['arrival_date' => '2026-12-10', 'planned_departure' => '2026-12-14']);

        // overlapping stay refused
        $this->act($u)->post(route('admin.sheet.stays.store', $r), ['guest_name' => 'B', 'pax' => 1, 'arrival_date' => '2026-12-12', 'rate' => 80])->assertSessionHasErrors('room_id', null, 'stay');
        // arriving the day the other leaves is fine
        $resp = $this->act($u)->post(route('admin.sheet.stays.store', $r), ['guest_name' => 'C', 'pax' => 1, 'arrival_date' => '2026-12-14', 'rate' => 80]);
        $resp->assertSessionHasNoErrors();
        $this->assertSame(2, $r->stays()->count());
    }

    public function test_check_out_and_undo(): void
    {
        $r = $this->room();
        $u = $this->admin();
        $s = $this->stay($r, ['arrival_date' => '2026-12-10']);
        $this->act($u)->post(route('admin.sheet.stays.check-out', $s), ['date' => '2026-12-13'])->assertSessionHas('success');
        $s->refresh();
        $this->assertSame('checked_out', $s->status);
        $this->assertSame(3, $s->days(today())); // frozen at check-out: nights 10, 11 and 12 (the check-out day is not a day)
        $this->act($u)->post(route('admin.sheet.stays.reopen', $s));
        $this->assertSame('in_house', $s->fresh()->status);
    }

    public function test_check_out_before_arrival_is_refused(): void
    {
        $r = $this->room();
        $s = $this->stay($r, ['arrival_date' => '2026-12-10']);
        $this->act($this->admin())->post(route('admin.sheet.stays.check-out', $s), ['date' => '2026-12-09'])->assertSessionHas('error');
        $this->assertSame('in_house', $s->fresh()->status);
    }

    public function test_charges_payments_and_factures_are_entries_on_a_stay(): void
    {
        $r = $this->room();
        $u = $this->admin();
        $s = $this->stay($r, ['arrival_date' => '2026-12-12']);
        $this->act($u)->post(route('admin.sheet.charges.store', $s), ['kind' => 'resto', 'amount' => 37, 'charged_on' => '2026-12-12'])->assertRedirect();
        $this->act($u)->post(route('admin.sheet.payments.store', $s), $this->pay(100))->assertRedirect();
        $this->act($u)->post(route('admin.sheet.factures.store', $s), ['number' => '8458', 'note' => 'first week'])->assertRedirect();
        $this->act($u)->post(route('admin.sheet.factures.store', $s), ['number' => '8902'])->assertRedirect();

        $s = $s->fresh(['charges', 'allocations.payment', 'factures']);
        $f = $s->figures(today());
        $this->assertEquals(285 + 37 - 100, $f['due']);
        $this->assertSame(['8458', '8902'], $s->factures->pluck('number')->all());

        $this->act($u)->delete(route('admin.sheet.charges.destroy', $s->charges->first()));
        $this->assertSame(0, $s->charges()->count());
    }

    public function test_a_stay_with_money_on_it_cannot_be_removed(): void
    {
        $r = $this->room();
        $s = $this->stay($r);
        $s->factures()->create(['number' => '1']);
        $this->act($this->admin())->delete(route('admin.sheet.stays.destroy', $s))->assertSessionHas('error');
        $this->assertNotNull(Stay::find($s->id));
    }

    // ---- company settlement

    public function test_a_company_payment_is_spread_over_its_stays(): void
    {
        $tmb = Company::create(['name' => 'TMB ' . uniqid(), 'invoice_type' => 'collate', 'is_active' => true]);
        $r1 = $this->room('101');
        $r2 = $this->room('102');
        $a = $this->stay($r1, ['company_id' => $tmb->id, 'arrival_date' => '2026-12-12']); // 3 days = 285
        $b = $this->stay($r2, ['company_id' => $tmb->id, 'arrival_date' => '2026-12-13']); // 2 days = 190
        $u = $this->admin();

        // amounts that do not add up are refused
        $this->act($u)->post(route('admin.sheet.companies.payments.store', $tmb), $this->pay(300, ['apply' => [$a->id => 285, $b->id => 10]]))->assertSessionHasErrors('apply', null, 'payment');
        // nor more than a stay owes
        $this->act($u)->post(route('admin.sheet.companies.payments.store', $tmb), $this->pay(300, ['apply' => [$a->id => 300]]))->assertSessionHasErrors('apply', null, 'payment');
        $this->assertSame(0, Payment::count());

        $this->act($u)->post(route('admin.sheet.companies.payments.store', $tmb), $this->pay(300, ['apply' => [$a->id => 285, $b->id => 15]]))->assertRedirect();
        $this->assertTrue(Payment::first()->hasProof());
        $this->assertEquals(0, $a->fresh(['charges', 'allocations.payment'])->figures(today())['due']);
        $this->assertEquals(175, $b->fresh(['charges', 'allocations.payment'])->figures(today())['due']);

        // removing the payment puts both back
        $this->act($u)->delete(route('admin.sheet.payments.destroy', Payment::first()));
        $this->assertEquals(285, $a->fresh(['charges', 'allocations.payment'])->figures(today())['due']);
    }

    public function test_the_guest_panel_and_page_use_the_shared_payment_dialog_and_proofs_open_signed(): void
    {
        $u = $this->admin();
        $s = $this->stay($this->room(), ['arrival_date' => '2026-12-12']);
        $this->act($u)->get(route('admin.sheet.stays.show', $s))->assertOk()->assertSee('data-pay=', false)->assertSee('Record payment');
        $this->act($u)->get(route('admin.sheet.index'))->assertOk()->assertSee('id="paymentModal"', false)->assertSee('pm:configure', false);

        $this->act($u)->post(route('admin.sheet.payments.store', $s), $this->pay(60))->assertRedirect();
        $p = Payment::first();
        $this->assertSame('other', $p->method);
        $this->assertTrue($p->hasProof());
        $this->assertSame(['reference' => $p->reference, 'note' => 'Settlement'], $p->details);
        $this->act($u)->get(route('admin.sheet.payments.proof', $p))->assertRedirectContains('api.cloudinary.test/proof/');

        // a refused payment (here: no proof from someone who has "Require proof of payment" ticked) reopens the dialog on the same guest
        $bad = $this->pay(10);
        unset($bad['proof']);
        $must = $this->admin('staff', ['sheet.view', 'sheet.payments', 'sheet.payment_proof_required']);
        $this->act($must)->from(route('admin.sheet.index'))->post(route('admin.sheet.payments.store', $s), $bad + ['_stay' => $s->id])->assertSessionHasErrors('proof', null, 'payment');
        $this->assertSame(1, Payment::count());
        $this->act($must)->get(route('admin.sheet.index'))->assertOk()->assertSee('const proofRequired = true;', false);

        // without the tick, and for a super admin, the proof is optional (the company statement's dialog follows the same Daily Sheet tick)
        $this->act($this->admin('staff', ['sheet.view', 'sheet.payments']))->post(route('admin.sheet.payments.store', $s), $bad + ['_stay' => $s->id])->assertSessionHasNoErrors();
        $this->act($u)->post(route('admin.sheet.payments.store', $s), $this->pay(5, ['proof' => null]) + ['_stay' => $s->id])->assertSessionHasNoErrors();
        $this->assertSame(3, Payment::count());
        $this->assertSame(1, Payment::whereNotNull('proof_public_id')->count());
    }

    public function test_a_company_payment_follows_the_daily_sheet_require_proof_tick(): void
    {
        $company = Company::create(['name' => 'Proof Co ' . uniqid(), 'invoice_type' => 'individual', 'collate_day' => 5, 'is_active' => true]);
        $s = $this->stay($this->room(), ['arrival_date' => '2026-12-12', 'company_id' => $company->id]);
        $data = $this->pay(50, ['apply' => [$s->id => 50]]);
        unset($data['proof']);

        $must = $this->admin('staff', ['sheet_companies.view', 'sheet_companies.payments', 'sheet.payment_proof_required']);
        $this->act($must)->post(route('admin.sheet.companies.payments.store', $company), $data)->assertSessionHasErrors('proof', null, 'payment');
        $this->assertSame(0, Payment::count());
        $this->act($this->admin('staff', ['sheet_companies.view', 'sheet_companies.payments']))->post(route('admin.sheet.companies.payments.store', $company), $data)->assertSessionHasNoErrors();
        $this->assertSame(1, Payment::count());
    }

    public function test_a_cash_voucher_number_cannot_be_reused_across_sheet_and_bookings(): void
    {
        $u = $this->admin();
        $s = $this->stay($this->room(), ['arrival_date' => '2026-12-12']);
        $cash = fn ($ref) => ['method' => 'cash', 'amount' => 20, 'paid_at' => '2026-12-13', 'details' => ['voucher_number' => $ref], 'proof' => UploadedFile::fake()->image('v.jpg')];
        $this->act($u)->post(route('admin.sheet.payments.store', $s), $cash('V-77'))->assertRedirect();
        $this->act($u)->post(route('admin.sheet.payments.store', $s), $cash('v-77'))->assertSessionHasErrors('details.voucher_number', null, 'payment');
        $this->assertSame(1, Payment::count());
    }

    public function test_a_company_cannot_pay_for_another_companys_stay(): void
    {
        $x = Company::create(['name' => 'X ' . uniqid(), 'invoice_type' => 'individual', 'is_active' => true]);
        $y = Company::create(['name' => 'Y ' . uniqid(), 'invoice_type' => 'individual', 'is_active' => true]);
        $s = $this->stay($this->room(), ['company_id' => $y->id, 'arrival_date' => '2026-12-12']);
        $this->stay($this->room('102'), ['company_id' => $x->id, 'arrival_date' => '2026-12-12']); // X owes something too, so the amount itself is fine
        $this->act($this->admin())->post(route('admin.sheet.companies.payments.store', $x), $this->pay(50, ['apply' => [$s->id => 50]]))->assertSessionHasErrors('apply', null, 'payment');
        $this->assertSame(0, Payment::count());
    }

    // ---- pages and permissions

    public function test_the_sheet_company_pages_and_panel_render(): void
    {
        $co = Company::create(['name' => 'TMB ' . uniqid(), 'invoice_type' => 'individual', 'is_active' => true]);
        $r = $this->room('101');
        $s = $this->stay($r, ['company_id' => $co->id, 'guest_name' => 'MS SOKI', 'arrival_date' => '2026-11-06', 'planned_departure' => '2026-12-10']);
        $u = $this->admin();

        $this->act($u)->get(route('admin.sheet.index', ['building' => $r->building_id]))->assertOk()->assertSee('MS SOKI')->assertSee('Should have left');
        $this->act($u)->get(route('admin.sheet.stays.show', $s))->assertOk()->assertSee('MS SOKI')->assertSee('Facture');
        $this->act($u)->get(route('admin.sheet.companies.index'))->assertOk()->assertSee($co->name);
        $this->act($u)->get(route('admin.sheet.companies.show', $co))->assertOk()->assertSee('MS SOKI');
    }

    public function test_the_sheet_renders_every_kind_of_row(): void
    {
        $b = Building::create(['name' => 'Wing', 'code' => 'W1']);
        $f = $b->floors()->create(['number' => 1]);
        $mk = fn ($n, $attrs = []) => $f->rooms()->create(['building_id' => $b->id, 'number' => $n] + $attrs);
        $vacant = $mk('101');
        $blocked = $mk('102', ['status' => 'blocked', 'block_reason' => 'House used']);
        $left = $mk('103');
        $turn = $mk('104');
        $reserved = $mk('105');
        $day = today();
        $this->stay($left, ['guest_name' => 'LEFT TODAY', 'arrival_date' => $day->copy()->subDays(4), 'status' => 'checked_out', 'checked_out_on' => $day]);
        $this->stay($turn, ['guest_name' => 'GONE', 'arrival_date' => $day->copy()->subDays(4), 'status' => 'checked_out', 'checked_out_on' => $day]);
        $this->stay($turn, ['guest_name' => 'NEWCOMER', 'arrival_date' => $day]);
        $this->stay($reserved, ['guest_name' => 'LATE ONE', 'arrival_date' => $day->copy()->subDays(2), 'status' => 'reserved']);

        $html = $this->act($this->admin())->get(route('admin.sheet.index', ['building' => $b->id]))->assertOk()
            ->assertSee('House used')->assertSee('NEWCOMER')->assertDontSee('LEFT TODAY')->assertDontSee('GONE')
            ->assertSee('NOT ARRIVED')->assertSee('BLOCK')->assertSee('CHECKIN')->getContent();
        // the guests who left are listed under Check-out, with their status
        $this->act($this->admin())->get(route('admin.sheet.index', ['building' => $b->id, 'f' => 'leaving']))->assertOk()->assertSee('LEFT TODAY')->assertSee('GONE')->assertSee('CHECKOUT');

        // a past day opens too, and shows the guest as they were
        $this->act($this->admin())->get(route('admin.sheet.index', ['building' => $b->id, 'date' => $day->copy()->subDays(3)->toDateString()]))->assertOk()->assertSee('Looking back')->assertSee('LEFT TODAY');
    }

    /** A building with: overdue TMB guest, a settled BRALIMA guest, a not-arrived individual, one vacant and one blocked room. */
    private function filterFixture(): array
    {
        $tmb = Company::create(['name' => 'TMB ' . uniqid(), 'invoice_type' => 'collate', 'is_active' => true]);
        $bra = Company::create(['name' => 'BRALIMA ' . uniqid(), 'invoice_type' => 'individual', 'is_active' => true]);
        $b = Building::create(['name' => 'Wing ' . uniqid()]);
        $f = $b->floors()->create(['number' => 1]);
        $mk = fn ($n, $a = []) => $f->rooms()->create(['building_id' => $b->id, 'number' => $n] + $a);
        $over = $this->stay($mk('101'), ['guest_name' => 'OVERDUE ONE', 'company_id' => $tmb->id, 'arrival_date' => '2026-12-05', 'planned_departure' => '2026-12-10']);
        $ok = $mk('102');
        $paid = $this->stay($ok, ['guest_name' => 'SETTLED TWO', 'company_id' => $bra->id, 'arrival_date' => '2026-12-12', 'rate' => 10]);
        $p = Payment::create(['amount' => 30, 'paid_on' => '2026-12-14', 'method' => 'other']);
        $p->allocations()->create(['stay_id' => $paid->id, 'amount' => 30]);
        $late = $this->stay($mk('103'), ['guest_name' => 'LATE THREE', 'arrival_date' => '2026-12-12', 'status' => 'reserved']);
        $vacant = $mk('104');
        $blocked = $mk('105', ['status' => 'blocked', 'block_reason' => 'Repairs']);
        $ok->syncTagNames(['Double bed']);

        return compact('b', 'tmb', 'bra', 'over', 'paid', 'late', 'vacant', 'blocked', 'f');
    }

    public function test_the_ledger_filters_by_quick_filter_company_floor_tag_and_search(): void
    {
        $x = $this->filterFixture();
        $u = $this->admin();
        UserPreference::write($u, 'admin.sheet.index', ['empty' => true], 'ui'); // empty rooms are hidden by default
        // the floor map lists every room whatever the filter, so look at the ledger only
        $get = function (array $q) use ($u, $x) {
            $html = $this->act($u)->get(route('admin.sheet.index', ['building' => $x['b']->id] + $q))->assertOk()->getContent();
            $table = substr($html, strpos($html, 'id="sxTable"'));

            return new class($table) {
                public function __construct(private string $t) {}
                public function assertSee(string $v): static { \PHPUnit\Framework\Assert::assertStringContainsString($v, $this->t); return $this; }
                public function assertDontSee(string $v): static { \PHPUnit\Framework\Assert::assertStringNotContainsString($v, $this->t); return $this; }
            };
        };

        $get([])->assertSee('OVERDUE ONE')->assertSee('SETTLED TWO')->assertSee('LATE THREE')->assertSee('EMPTY')->assertSee('Repairs');
        $get(['f' => 'action'])->assertSee('OVERDUE ONE')->assertSee('LATE THREE')->assertDontSee('SETTLED TWO')->assertDontSee('EMPTY');
        $get(['f' => 'owing'])->assertSee('OVERDUE ONE')->assertDontSee('SETTLED TWO');
        $get(['f' => 'empty'])->assertSee('EMPTY')->assertDontSee('OVERDUE ONE')->assertDontSee('Repairs'); // blocked rooms are not "empty"
        $get(['company' => $x['bra']->id])->assertSee('SETTLED TWO')->assertDontSee('OVERDUE ONE')->assertDontSee('EMPTY');
        $get(['company' => 'none'])->assertSee('LATE THREE')->assertDontSee('SETTLED TWO');
        $get(['tag' => 'double bed'])->assertSee('SETTLED TWO')->assertDontSee('OVERDUE ONE');
        $get(['q' => 'overdue'])->assertSee('OVERDUE ONE')->assertDontSee('SETTLED TWO');
        $get(['q' => '104'])->assertSee('EMPTY')->assertDontSee('OVERDUE ONE');
        $get(['floor' => $x['f']->id])->assertSee('OVERDUE ONE');
        $get(['floor' => 999999])->assertSee('Nothing matches');
        $get(['f' => 'nonsense', 'company' => 'abc'])->assertSee('OVERDUE ONE'); // junk values are ignored, not an error

        // chip counts come from the same rows
        $c = app(\App\Services\Sheet\SheetService::class);
        $this->assertSame(2, $c->counts($c->board($x['b']->load('floors.rooms.tags'), today(), $c->stays(today())))['action']);
    }

    public function test_the_ledger_lists_every_room_on_one_page_with_floor_totals_at_the_bottom_of_each_floor(): void
    {
        // Rooms 114 and 115 were hidden on "page 2" of a 24-rooms-a-page list. There is no paging: every room of the building
        // (or of every building when "All" is picked) is in the list, floor by floor.
        $b = Building::create(['name' => 'Big ' . uniqid()]);
        $f1 = $b->floors()->create(['number' => 1]);
        $f2 = $b->floors()->create(['number' => 2]);
        foreach (range(1, 30) as $n) {
            $room = $f1->rooms()->create(['building_id' => $b->id, 'number' => (string) (100 + $n)]);
            $this->stay($room, ['guest_name' => 'GUEST ' . (100 + $n), 'rate' => 10]);
        }
        $last = $f2->rooms()->create(['building_id' => $b->id, 'number' => '201']);
        $u = $this->admin();
        UserPreference::write($u, 'admin.sheet.index', ['empty' => true], 'ui'); // empty rooms are hidden by default; this test counts them
        $get = fn (array $q = []) => $this->act($u)->get(route('admin.sheet.index', ['building' => $b->id] + $q))->assertOk();
        $table = fn ($r) => substr($r->getContent(), strpos($r->getContent(), 'id="sxTable"'), strpos($r->getContent(), 'id="sxLoader"') - strpos($r->getContent(), 'id="sxTable"'));

        $all = $table($get());
        $this->assertSame(30, substr_count($all, 'class="stay'));        // all 30 guests, not 24
        $this->assertStringContainsString('GUEST 101', $all);
        $this->assertStringContainsString('GUEST 124', $all);
        $this->assertStringContainsString('GUEST 125', $all);            // the 25th room is no longer on a "page 2"
        $this->assertStringContainsString('GUEST 130', $all);
        $this->assertStringContainsString('id="room-' . $last->id . '"', $all);    // floor 2's empty room
        $this->assertSame(2, substr_count($all, 'class="sx-sub"'));      // a totals row under the last room of each floor
        $this->assertStringContainsString('Rooms occupied 30', $all);
        $this->assertTrue(strpos($all, 'GUEST 130') < strpos($all, 'class="sx-sub"'));
        $this->get(route('admin.sheet.index', ['building' => $b->id]))->assertSee('31 rooms listed', false)->assertDontSee('aria-label="Pages"', false);

        // no pager and no page numbers: the floor map no longer needs to load a page for a room, and an old ?page=2 link is ignored
        $this->assertStringNotContainsString('data-room-page', $get()->getContent());
        $this->assertStringContainsString('GUEST 101', $table($get(['page' => 2])));
        $this->assertStringContainsString('GUEST 130', $table($get(['page' => 2])));
        $this->assertArrayNotHasKey('page', UserPreference::read($u, 'admin.sheet.index') ?? []);
    }

    public function test_all_buildings_lists_every_room_of_every_building_and_one_building_lists_all_its_floors(): void
    {
        $x = Building::create(['name' => 'Alpha ' . uniqid()]);
        $y = Building::create(['name' => 'Beta ' . uniqid()]);
        foreach ([$x, $y] as $i => $bld) {
            foreach ([1, 2] as $fl) {
                $floor = $bld->floors()->create(['number' => $fl]);
                foreach (range(1, 15) as $n) {
                    $room = $floor->rooms()->create(['building_id' => $bld->id, 'number' => (string) (($i + 1) * 1000 + $fl * 100 + $n)]);
                    $this->stay($room, ['guest_name' => 'G' . $room->number, 'rate' => 10]);
                }
            }
        }
        $u = $this->admin();
        $table = fn ($r) => substr($r->getContent(), strpos($r->getContent(), 'id="sxTable"'), strpos($r->getContent(), 'id="sxLoader"') - strpos($r->getContent(), 'id="sxTable"'));

        $one = $table($this->act($u)->get(route('admin.sheet.index', ['building' => $x->id]))->assertOk());
        $this->assertSame(30, substr_count($one, 'class="stay'));         // both floors of the one building, 30 rooms (more than 24)
        $this->assertStringContainsString('G1215', $one);
        $this->assertStringNotContainsString('G2115', $one);               // the other building is not in it

        $every = $table($this->act($u)->get(route('admin.sheet.index', ['building' => 'all']))->assertOk());
        $this->assertSame(60, substr_count($every, 'class="stay'));       // 60 rooms from both buildings on one page
        $this->assertStringContainsString('G1101', $every);
        $this->assertStringContainsString('G2215', $every);
    }

    private function sheetStatus(string $key, string $kind = 'room'): \App\Models\Sheet\Status
    {
        return \App\Models\Sheet\Status::where('kind', $kind)->where('key', $key)->firstOrFail();
    }

    public function test_the_ledger_sorts_by_any_column_with_empty_rooms_last_and_no_floor_grouping(): void
    {
        $x = $this->filterFixture();
        $u = $this->admin();
        UserPreference::write($u, 'admin.sheet.index', ['merge' => true], 'ui'); // "Merge floors when sorting": one flat table
        $order = function (array $q) use ($u, $x) {
            $html = $this->act($u)->get(route('admin.sheet.index', ['building' => $x['b']->id] + $q))->assertOk()->getContent();
            $t = substr($html, strpos($html, 'id="sxTable"'), strpos($html, 'id="sxLoader"') - strpos($html, 'id="sxTable"'));
            preg_match_all('/OVERDUE ONE|SETTLED TWO|LATE THREE|class="vac[^"]*" id="room-\d+"/', $t, $m);

            return array_values(array_unique(array_map(fn ($v) => str_starts_with($v, 'class="vac') ? 'EMPTYROOM' : $v, $m[0])));
        };

        $asc = $order(['sort' => 'guest']);
        $this->assertSame(['LATE THREE', 'OVERDUE ONE', 'SETTLED TWO'], array_slice($asc, 0, 3));
        $this->assertSame(['SETTLED TWO', 'OVERDUE ONE', 'LATE THREE'], array_slice($order(['sort' => 'guest', 'dir' => 'desc']), 0, 3));
        $this->assertSame('EMPTYROOM', end($asc)); // vacant and blocked rooms last
        $this->assertSame('EMPTYROOM', end($asc));
        $this->assertSame('EMPTYROOM', $order(['sort' => 'guest', 'dir' => 'desc'])[3]); // also when descending

        $due = $order(['sort' => 'due', 'dir' => 'desc']);
        $this->assertSame('OVERDUE ONE', $due[0]); // 8 days at the default rate, nothing paid: the biggest balance
        $this->assertSame(['OVERDUE ONE', 'SETTLED TWO', 'LATE THREE'], array_slice($order(['sort' => 'status']), 0, 3)); // there is no payment-status column to sort by: the old parameter is ignored (room order)
        $this->assertSame(['OVERDUE ONE', 'SETTLED TWO', 'LATE THREE'], array_slice($order(['sort' => 'room']), 0, 3));

        $html = $this->act($u)->get(route('admin.sheet.index', ['building' => $x['b']->id, 'sort' => 'due', 'dir' => 'desc']))->getContent();
        $this->assertStringContainsString('Sorted by', $html);
        $this->assertStringNotContainsString('class="sx-sub"', $html);
        $this->assertStringNotContainsString('<tr class="sx-grp">', $html);     // flat list
        $this->assertMatchesRegularExpression('/class="sx-sort on"[^>]*>Due/', $html); // the active header is marked
        // junk sort values are ignored, a sort is remembered like any filter and saved with a view
        $this->act($u)->get(route('admin.sheet.index', ['sort' => 'nonsense']))->assertOk()->assertDontSee('Sorted by');
        $this->act($u)->post(route('admin.sheet.views.store'), ['name' => 'Biggest balances', 'query' => ['sort' => 'due', 'dir' => 'desc']]);
        $this->assertSame(['dir' => 'desc', 'sort' => 'due'], UserPreference::read($u, 'admin.sheet.index', 'views')[0]['query']);
    }

    public function test_the_status_menu_moves_a_stay_and_custom_statuses_are_labels(): void
    {
        $x = $this->filterFixture();
        $u = $this->admin();
        $url = fn ($stay) => route('admin.sheet.stays.status', $stay);
        $custom = \App\Models\Sheet\Status::create(['kind' => 'room', 'name' => 'LATE CHECKOUT', 'color' => '#7C3AED', 'sort_order' => 20]);

        // a guest who has not arrived: CHECKIN checks them in, CHECKOUT is refused
        $this->act($u)->postJson($url($x['late']), ['status_id' => $this->sheetStatus('checkout')->id])->assertStatus(422);
        $this->act($u)->postJson($url($x['late']), ['status_id' => $this->sheetStatus('checkin')->id])->assertOk()->assertJsonFragment(['message' => 'LATE THREE checked in.']);
        $this->assertSame('in_house', $x['late']->fresh()->status);
        $this->act($u)->postJson($url($x['late']), ['status_id' => $this->sheetStatus('checkin')->id])->assertStatus(422); // already in

        // a custom status is a label: it shows on the row and the guest stays in the house
        $this->act($u)->postJson($url($x['late']), ['status_id' => $custom->id])->assertOk();
        $this->assertSame($custom->id, $x['late']->fresh()->status_id);
        $this->assertSame('in_house', $x['late']->fresh()->status);
        $page = $this->act($u)->get(route('admin.sheet.index', ['building' => $x['b']->id]))->assertOk();
        $page->assertSee('LATE CHECKOUT')->assertSee('--rs:#7C3AED;', false);
        // CONTINUE clears the label
        $this->act($u)->postJson($url($x['late']), ['status_id' => $this->sheetStatus('continue')->id])->assertOk();
        $this->assertNull($x['late']->fresh()->status_id);

        // CHECKOUT closes the stay, a label can't be put on a guest who left, CONTINUE undoes the check-out
        $this->act($u)->postJson($url($x['over']), ['status_id' => $this->sheetStatus('checkout')->id])->assertOk();
        $this->assertSame('checked_out', $x['over']->fresh()->status);
        $this->assertSame(today()->toDateString(), $x['over']->fresh()->checked_out_on->toDateString());
        $this->act($u)->postJson($url($x['over']), ['status_id' => $custom->id])->assertStatus(422);
        $this->act($u)->postJson($url($x['over']), ['status_id' => $this->sheetStatus('continue')->id])->assertOk();
        $this->assertSame('in_house', $x['over']->fresh()->status);

        // statuses that are not for picking, or that don't exist, are refused
        $this->act($u)->postJson($url($x['over']), ['status_id' => $this->sheetStatus('empty')->id])->assertStatus(422);
        $this->act($u)->postJson($url($x['over']), ['status_id' => $this->sheetStatus('due', 'payment')->id])->assertStatus(422);
        $this->act($u)->postJson($url($x['over']), ['status_id' => 999999])->assertStatus(422);

        // a view-only user cannot change anything
        $staff = $this->admin('staff', ['sheet.view']);
        $this->act($staff)->postJson($url($x['over']), ['status_id' => $this->sheetStatus('checkout')->id])->assertForbidden();
    }

    public function test_the_sheet_offers_each_row_its_own_status_menu_and_tints_it(): void
    {
        $x = $this->filterFixture();
        $u = $this->admin();
        $co = $this->sheetStatus('checkout');
        $co->update(['name' => 'LEAVING', 'color' => '#0EA5E9']);
        $html = $this->act($u)->get(route('admin.sheet.index', ['building' => $x['b']->id]))->assertOk()->getContent();
        $this->assertStringContainsString('data-st-menu=', $html);
        $this->assertStringContainsString('class="stay tinted', $html);
        // the ledger has no payment-status column any more: the only menu on a row is the room status one
        $this->assertStringNotContainsString('data-st-menu="{&quot;kind&quot;:&quot;pay', $html);
        $this->assertStringNotContainsString('>Status<i class="bi', $html);
        // the overdue guest's menu: CHECKIN is out of reach (already in), CHECKOUT is offered
        preg_match('/data-stay="' . $x['over']->id . '".*?data-st-menu="(\{&quot;kind&quot;:&quot;room[^"]*)"/s', $html, $m2);
        $room = json_decode(html_entity_decode($m2[1]), true);
        $byName = collect($room['items'])->keyBy('name');
        $this->assertSame('off', $byName['CHECKIN']['state']);
        $this->assertSame('ok', $byName['LEAVING']['state']);
        // CONTINUE is only a label and never moves the planned departure (10/12), so it cannot keep a guest who is already overdue: the menu says why
        $this->assertSame('off', $byName['CONTINUE']['state']);
        $this->assertStringContainsString('10/12', $byName['CONTINUE']['why']);
        $this->assertStringNotContainsString('>CHECKOUT<', $html); // renamed everywhere
        $this->assertStringContainsString('--rs:#DC2626;', $html);   // OVERDUE's red tints that row
    }

    public function test_statuses_can_be_renamed_recoloured_defaulted_added_and_deleted(): void
    {
        $u = $this->admin();
        // the screen moved to Settings → Statuses; the old address redirects there
        $this->act($u)->get(route('admin.sheet-setup.statuses.index'))->assertRedirect(route('admin.settings.index') . '#statuses');
        $this->act($u)->get(route('admin.settings.index'))->assertOk()->assertSee('CHECKIN')->assertSee('DUE')->assertSee('Add a room status');

        $all = \App\Models\Sheet\Status::query()->get();
        $post = [];
        foreach ($all as $st) {
            $post[$st->id] = ['name' => $st->name, 'color' => $st->color];
        }
        $in = $this->sheetStatus('checkin');
        $post[$in->id] = ['name' => 'ARRIVAL', 'color' => '#16A34A'];
        $cont = $this->sheetStatus('continue');
        $this->act($u)->put(route('admin.sheet-setup.statuses.update'), ['statuses' => $post, 'default' => $cont->id])->assertRedirect();
        $in->refresh();
        $this->assertSame('ARRIVAL', $in->name);
        $this->assertSame('#16A34A', $in->color);

        // the default moves, and only one status is the default
        $co = $this->sheetStatus('checkout');
        $this->act($u)->put(route('admin.sheet-setup.statuses.update'), ['statuses' => $post, 'default' => $co->id])->assertRedirect();
        $this->assertSame([$co->id], \App\Models\Sheet\Status::where('is_default', true)->pluck('id')->all());
        // EMPTY / BLOCK can't be the default; names must be different; colours must be hex
        // (errors go to the "sheetStatuses" bag so the Settings → Statuses tab can show them)
        $this->act($u)->put(route('admin.sheet-setup.statuses.update'), ['statuses' => $post, 'default' => $this->sheetStatus('block')->id])->assertSessionHasErrors('default', null, 'sheetStatuses');
        $dup = $post; $dup[$in->id]['name'] = 'continue';
        $this->act($u)->put(route('admin.sheet-setup.statuses.update'), ['statuses' => $dup, 'default' => $co->id])->assertSessionHasErrors(["statuses.{$in->id}.name"], null, 'sheetStatuses');
        $bad = $post; $bad[$in->id]['color'] = 'red';
        $this->act($u)->put(route('admin.sheet-setup.statuses.update'), ['statuses' => $bad, 'default' => $co->id])->assertSessionHasErrors(["statuses.{$in->id}.color"], null, 'sheetStatuses');
        $this->act($u)->put(route('admin.sheet-setup.statuses.update'), ['statuses' => $post, 'default' => $cont->id]);

        // custom statuses: add, switch off, delete (stays that carried it go back to normal); system ones can't be deleted
        $this->act($u)->post(route('admin.sheet-setup.statuses.store'), ['name' => 'DEPOSIT PENDING', 'color' => '#7C3AED'])->assertRedirect();
        $custom = \App\Models\Sheet\Status::where('name', 'DEPOSIT PENDING')->firstOrFail();
        $this->assertNull($custom->key);
        $this->act($u)->post(route('admin.sheet-setup.statuses.store'), ['name' => 'deposit pending', 'color' => '#7C3AED'])->assertSessionHasErrors('name', null, 'sheetStatuses');
        $stay = $this->stay($this->room('301'), ['guest_name' => 'LABELLED']);
        $stay->update(['status_id' => $custom->id]);
        $this->act($u)->delete(route('admin.sheet-setup.statuses.destroy', $custom))->assertRedirect();
        $this->assertNull($stay->fresh()->status_id);
        $this->assertNull(\App\Models\Sheet\Status::find($custom->id));
        $this->act($u)->delete(route('admin.sheet-setup.statuses.destroy', $in))->assertSessionHas('error');
        $this->assertNotNull(\App\Models\Sheet\Status::find($in->id));

        // staff need the setup permission
        $staff = $this->admin('staff', ['sheet.view']);
        $this->act($staff)->get(route('admin.sheet-setup.statuses.index'))->assertForbidden();
    }

    /** A row with more cells than the header leaves a blank strip on the right, so every row must add up to the header. */
    public function test_every_ledger_row_has_as_many_columns_as_the_header_in_both_extras_modes(): void
    {
        $x = $this->filterFixture();
        $this->stay($x['vacant'], ['guest_name' => 'LEFT EARLIER', 'arrival_date' => today()->subDays(3)->toDateString(), 'status' => 'checked_out', 'checked_out_on' => today()->toDateString()]);
        $u = $this->admin();
        foreach (['sum' => 11, 'split' => 13] as $mode => $expected) {   // no payment-status column since 2026-12-19
            $this->act($u)->postJson(route('admin.sheet.preferences.update'), ['extras' => $mode])->assertOk();
            foreach ([[], ['f' => 'empty'], ['f' => 'owing'], ['sort' => 'due'], ['q' => 'zzzz-nothing']] as $q) {
                $html = $this->act($u)->get(route('admin.sheet.index', ['building' => $x['b']->id] + $q))->assertOk()->getContent();
                $table = substr($html, strpos($html, '<table class="cs-t sx-t"'), strpos($html, '</table>', strpos($html, '<table class="cs-t sx-t"')) - strpos($html, '<table class="cs-t sx-t"') + 8);
                $dom = new \DOMDocument();
                @$dom->loadHTML('<?xml encoding="utf-8"?>' . $table);
                foreach ($dom->getElementsByTagName('tr') as $tr) {
                    $n = 0;
                    foreach ($tr->childNodes as $c) {
                        if ($c instanceof \DOMElement && in_array($c->tagName, ['td', 'th'], true)) {
                            $n += (int) ($c->getAttribute('colspan') ?: 1);
                        }
                    }
                    $this->assertSame($expected, $n, "$mode " . json_encode($q) . ' row: ' . substr(trim(preg_replace('/\s+/', ' ', $tr->textContent)), 0, 50));
                }
            }
        }
    }

    public function test_the_floor_map_leaves_out_floors_without_rooms_and_scrolls(): void
    {
        $x = $this->filterFixture();
        foreach (range(1, 6) as $n) {
            $x['b']->floors()->create(['number' => 40 + $n]);
        }
        $html = $this->act($this->admin())->get(route('admin.sheet.index', ['building' => $x['b']->id]))->assertOk()->getContent();
        $map = substr($html, strpos($html, 'id="sxMapCard"'), strpos($html, 'Quick filters') - strpos($html, 'id="sxMapCard"'));
        $this->assertStringNotContainsString('No rooms yet', $map);
        $this->assertStringContainsString('6 floors without rooms yet', $map);
        $this->assertStringContainsString('class="sx-map"', $map);
        $this->assertStringContainsString('max-height:230px', $html);
    }

    public function test_the_chosen_sort_is_remembered_and_reopened_with_the_sidebar_link(): void
    {
        $x = $this->filterFixture();
        $u = $this->admin();
        $area = 'admin.sheet.index';
        $b = (string) $x['b']->id;

        $this->act($u)->get(route($area, ['building' => $b, 'sort' => 'due', 'dir' => 'desc']))->assertOk();
        $this->assertSame(['building' => $b, 'dir' => 'desc', 'sort' => 'due'], collect(UserPreference::read($u, $area))->sortKeys()->all());
        // the sidebar / top-bar link reopens the list in that order
        $this->act($u)->get(route($area, ['restore' => 1]))->assertRedirect(route($area, ['building' => $b, 'dir' => 'desc', 'sort' => 'due']));
        // choosing another column replaces it; clearing the sort forgets it but keeps the other filters
        $this->act($u)->get(route($area, ['building' => $b, 'sort' => 'guest']))->assertOk();
        $this->assertSame('guest', UserPreference::read($u, $area)['sort']);
        $this->act($u)->get(route($area, ['building' => $b, 'f' => 'owing']))->assertOk();
        $this->assertArrayNotHasKey('sort', UserPreference::read($u, $area));
        $this->assertSame('owing', UserPreference::read($u, $area)['f']);
    }

    public function test_each_view_keeps_its_own_filters_and_sorting_and_everything_keeps_its_own(): void
    {
        $x = $this->filterFixture();
        $u = $this->admin();
        $area = 'admin.sheet.index';
        $b = (string) $x['b']->id;

        // Everything: filter + sort, remembered for Everything
        $this->act($u)->get(route($area, ['building' => $b, 'f' => 'owing', 'sort' => 'due', 'dir' => 'desc']))->assertOk();
        $this->assertSame(['building' => $b, 'dir' => 'desc', 'f' => 'owing', 'sort' => 'due'], collect(UserPreference::read($u, $area))->sortKeys()->all());

        // save two views out of different filters
        $this->act($u)->post(route('admin.sheet.views.store'), ['name' => 'Owing', 'query' => ['building' => $b, 'f' => 'owing', 'sort' => 'due', 'dir' => 'desc']])->assertRedirect();
        $this->act($u)->post(route('admin.sheet.views.store'), ['name' => 'By guest', 'query' => ['building' => $b, 'sort' => 'guest']])->assertRedirect();
        [$owing, $byGuest] = UserPreference::read($u, $area, 'views');

        // changing filters and sorting inside a view is saved in that view only
        $this->act($u)->get(route($area, ['view' => $owing['id'], 'sync' => 1, 'building' => $b, 'f' => 'leaving', 'sort' => 'room']))->assertOk();
        $views = collect(UserPreference::read($u, $area, 'views'))->keyBy('name');
        $this->assertSame(['building' => $b, 'f' => 'leaving', 'sort' => 'room'], $views['Owing']['query']);
        $this->assertSame(['building' => $b, 'sort' => 'guest'], $views['By guest']['query'], 'the other view is untouched');
        $this->assertSame(['building' => $b, 'dir' => 'desc', 'f' => 'owing', 'sort' => 'due'], collect(UserPreference::read($u, $area))->sortKeys()->all(), 'Everything is untouched');

        // clearing the filters inside a view clears them in that view (not in Everything)
        $this->act($u)->get(route($area, ['view' => $owing['id'], 'sync' => 1]))->assertOk();
        $this->assertSame([], collect(UserPreference::read($u, $area, 'views'))->keyBy('name')['Owing']['query']);
        $this->assertSame('owing', UserPreference::read($u, $area)['f']);

        // opening a view by its bare address shows it as saved
        $this->act($u)->get(route($area, ['view' => $byGuest['id']]))->assertRedirect(route($area, ['view' => $byGuest['id'], 'sync' => 1, 'building' => $b, 'sort' => 'guest']));

        // the sidebar link reopens the view that was open last; "Everything" reopens Everything's own filters
        $this->act($u)->get(route($area, ['view' => $byGuest['id'], 'sync' => 1, 'building' => $b, 'sort' => 'guest']))->assertOk();
        $this->act($u)->get(route($area, ['restore' => 1]))->assertRedirect(route($area, ['view' => $byGuest['id'], 'sync' => 1, 'building' => $b, 'sort' => 'guest']));
        $page = $this->act($u)->get(route($area, ['building' => $b, 'dir' => 'desc', 'f' => 'owing', 'sort' => 'due']))->assertOk();
        $this->assertMatchesRegularExpression('/<a href="[^"]*f=owing[^"]*sort=due[^"]*" class="sx-view on"/', $page->getContent());
        $this->act($u)->get(route($area, ['restore' => 1]))->assertRedirect(route($area, ['building' => $b, 'dir' => 'desc', 'f' => 'owing', 'sort' => 'due']));

        // another user's views are theirs
        $this->act($this->admin())->get(route($area, ['view' => $byGuest['id']]))->assertRedirect(route($area));
    }

    public function test_sorting_works_inside_each_floor_unless_floors_are_merged(): void
    {
        $x = $this->filterFixture();
        $f2 = $x['b']->floors()->create(['number' => 2]);
        $r2 = $f2->rooms()->create(['building_id' => $x['b']->id, 'number' => '201']);
        $this->stay($r2, ['guest_name' => 'AAA UPSTAIRS', 'arrival_date' => '2026-12-13', 'rate' => 10]);
        $u = $this->admin();
        $q = ['building' => $x['b']->id, 'sort' => 'guest'];
        $table = function () use ($u, $q) {
            $html = $this->act($u)->get(route('admin.sheet.index', $q))->assertOk()->getContent();

            return substr($html, strpos($html, 'id="sxTable"'), strpos($html, 'id="sxLoader"') - strpos($html, 'id="sxTable"'));
        };

        // default: every floor is its own block (heading + totals), sorted inside, and the floors keep their order
        $t = $table();
        $this->assertSame(2, substr_count($t, '<tbody class="sx-fl"'), 'one body per floor');
        $this->assertSame(2, substr_count($t, 'data-floor-toggle'));
        $this->assertSame(2, substr_count($t, 'class="sx-sub"'));
        $this->assertStringContainsString('each floor is sorted on its own', $t . $this->act($u)->get(route('admin.sheet.index', $q))->getContent());
        preg_match_all('/LATE THREE|OVERDUE ONE|SETTLED TWO|AAA UPSTAIRS/', $t, $m);
        $this->assertSame(['LATE THREE', 'OVERDUE ONE', 'SETTLED TWO', 'AAA UPSTAIRS'], array_values(array_unique($m[0])), 'floor 2 guest is not pulled up into floor 1');
        $this->assertStringContainsString('class="sx-gap"', $t); // a gap between the floors

        // merged: one flat table, A first
        UserPreference::write($u, 'admin.sheet.index', ['merge' => true], 'ui');
        $t = $table();
        $this->assertSame(0, substr_count($t, 'data-floor-toggle'));
        preg_match_all('/LATE THREE|OVERDUE ONE|SETTLED TWO|AAA UPSTAIRS/', $t, $m);
        $this->assertSame('AAA UPSTAIRS', array_values(array_unique($m[0]))[0]);

        // the setting is saved from the Display menu
        $this->act($u)->postJson(route('admin.sheet.preferences.update'), ['merge' => false, 'empty' => false])->assertOk()->assertJson(['merge' => false, 'empty' => false]);
        $this->assertFalse(UserPreference::read($u, 'admin.sheet.index', 'ui')['merge']);
    }

    public function test_empty_rooms_can_be_hidden_but_blocked_rooms_and_searches_still_show(): void
    {
        $x = $this->filterFixture();
        $u = $this->admin();
        $rows = function (array $q = []) use ($u, $x) {
            $html = $this->act($u)->get(route('admin.sheet.index', ['building' => $x['b']->id] + $q))->assertOk()->getContent();
            $t = substr($html, strpos($html, 'id="sxTable"'), strpos($html, 'id="sxLoader"') - strpos($html, 'id="sxTable"'));
            preg_match_all('/id="room-(\d+)"/', $t, $m);

            return array_unique($m[1]);
        };
        $hidden = $rows();
        $this->assertNotContains((string) $x['vacant']->id, $hidden, 'hidden by default');
        UserPreference::write($u, 'admin.sheet.index', ['empty' => true], 'ui');
        $this->assertContains((string) $x['vacant']->id, $rows(), 'shown once switched on');
        UserPreference::write($u, 'admin.sheet.index', ['empty' => false], 'ui');
        $this->assertNotContains((string) $x['vacant']->id, $hidden);
        $this->assertContains((string) $x['blocked']->id, $hidden, 'a blocked room is information, it stays');
        $this->assertContains((string) $x['over']->room_id, $hidden);
        $this->assertContains((string) $x['vacant']->id, $rows(['f' => 'empty']), 'the Empty filter still lists them');
        $this->assertContains((string) $x['vacant']->id, $rows(['q' => '104']), 'so does a search');
        // the floor map keeps every room
        $html = $this->act($u)->get(route('admin.sheet.index', ['building' => $x['b']->id]))->getContent();
        $this->assertStringContainsString('data-cell-room="' . $x['vacant']->id . '"', $html);
    }

    public function test_all_buildings_shows_every_floor(): void
    {
        $x = $this->filterFixture();
        $other = $this->room('201');
        $this->stay($other, ['guest_name' => 'ELSEWHERE']);
        $u = $this->admin();
        $this->act($u)->get(route('admin.sheet.index', ['building' => $x['b']->id]))->assertDontSee('ELSEWHERE');
        $this->act($u)->get(route('admin.sheet.index', ['building' => 'all']))->assertSee('ELSEWHERE')->assertSee('OVERDUE ONE')->assertSee('All buildings');
    }

    public function test_filters_are_remembered_but_the_date_is_not_and_saved_views_work(): void
    {
        $x = $this->filterFixture();
        $u = $this->admin();
        $area = 'admin.sheet.index';

        $this->act($u)->get(route($area, ['building' => $x['b']->id, 'f' => 'owing', 'date' => '2026-12-10']))->assertOk();
        $this->assertSame(['building' => (string) $x['b']->id, 'f' => 'owing'], UserPreference::read($u, $area)); // no date, no search
        // the sidebar link reopens them
        $this->act($u)->get(route($area, ['restore' => 1]))->assertRedirect(route($area, ['building' => $x['b']->id, 'f' => 'owing']));

        // save the current filters as a view
        $this->act($u)->post(route('admin.sheet.views.store'), ['name' => 'Owing now', 'query' => ['building' => $x['b']->id, 'f' => 'owing', 'junk' => 'x']])
            ->assertRedirect();
        $views = UserPreference::read($u, $area, 'views');
        $this->assertCount(1, $views);
        $this->assertSame('Owing now', $views[0]['name']);
        $this->assertSame(['building' => (string) $x['b']->id, 'f' => 'owing'], $views[0]['query']); // junk keys dropped

        // it is listed, highlighted when its filters are on, and clicking it applies them
        $vid = $views[0]['id'];
        $page = $this->act($u)->get(route($area, ['view' => $vid, 'sync' => 1] + $views[0]['query']))->assertOk();
        $page->assertSee('Owing now');
        $this->assertMatchesRegularExpression('/sx-view on">\s*<a href="[^"]*view=' . $vid . '[^"]*f=owing/', $page->getContent());
        // plain filters (no view) are "Everything", with the option to save them as a view
        $this->assertStringContainsString('sx-view add', $this->act($u)->get(route($area, ['building' => $x['b']->id, 'f' => 'action']))->getContent());

        // the same name replaces, other users never see it, delete removes it
        $this->act($u)->post(route('admin.sheet.views.store'), ['name' => 'owing NOW', 'query' => ['f' => 'credit']]);
        $views = UserPreference::read($u, $area, 'views');
        $this->assertCount(1, $views);
        $this->assertSame(['f' => 'credit'], $views[0]['query']);
        $other = $this->admin();
        $this->flushSession(); // the "View saved" toast of the last request is still flashed
        $this->act($other)->get(route($area, ['building' => $x['b']->id]))->assertDontSee('owing NOW');
        $this->act($u)->delete(route('admin.sheet.views.destroy', $views[0]['id']))->assertRedirect();
        $this->act($u)->get(route($area, ['view' => $views[0]['id'], 'sync' => 1]))->assertRedirect(route($area)); // a deleted view just opens the sheet
        $this->assertSame([], UserPreference::read($u, $area, 'views'));

        // a name is required, and 20 is the limit
        $this->act($u)->post(route('admin.sheet.views.store'), ['name' => '', 'query' => ['f' => 'owing']])->assertSessionHasErrors('name');
        foreach (range(1, 20) as $i) {
            $this->act($u)->post(route('admin.sheet.views.store'), ['name' => "V$i", 'query' => ['f' => 'owing']]);
        }
        $this->act($u)->post(route('admin.sheet.views.store'), ['name' => 'One too many', 'query' => ['f' => 'owing']])->assertSessionHas('error');
        $this->assertCount(20, UserPreference::read($u, $area, 'views'));
    }

    public function test_screen_preferences_are_saved_per_user_and_applied(): void
    {
        $x = $this->filterFixture();
        $u = $this->admin();
        $this->act($u)->postJson(route('admin.sheet.preferences.update'), ['density' => 'comfortable', 'map' => false, 'extras' => 'split'])->assertOk()->assertJson(['density' => 'comfortable', 'map' => false, 'extras' => 'split']);
        $this->act($u)->postJson(route('admin.sheet.preferences.update'), ['density' => 'huge'])->assertStatus(422);
        $html = $this->act($u)->get(route('admin.sheet.index', ['building' => $x['b']->id]))->getContent();
        $this->assertStringNotContainsString('class="cs sx sx-compact', $html);
        $this->assertStringContainsString('<th class="r">Laundry</th>', $html); // split extras columns
        $this->assertMatchesRegularExpression('/id="sxMapCard"\s+hidden/', $html);
        // somebody else keeps the defaults: compact rows on, empty rooms hidden
        $this->assertStringContainsString('class="cs sx sx-compact', $this->act($this->admin())->get(route('admin.sheet.index'))->getContent());
        $this->assertSame(['map' => true, 'density' => 'compact', 'extras' => 'sum', 'merge' => false, 'empty' => false], \App\Http\Controllers\Admin\Sheet\SheetController::UI_DEFAULTS);
    }

    public function test_staff_with_view_only_can_keep_their_own_views_and_one_click_check_out_works(): void
    {
        $x = $this->filterFixture();
        $staff = $this->admin('staff', ['sheet.view']);
        $this->act($staff)->post(route('admin.sheet.views.store'), ['name' => 'Mine', 'query' => ['f' => 'owing']])->assertRedirect();
        $this->act($staff)->postJson(route('admin.sheet.preferences.update'), ['map' => false])->assertOk();
        // ...but view-only staff get no room status menu (that is how guests are checked in and out)
        $html = $this->act($staff)->get(route('admin.sheet.index', ['building' => $x['b']->id]))->getContent();
        $this->assertStringNotContainsString('data-st-menu="{&quot;kind&quot;:&quot;room&quot;', $html);

        // the ledger has no separate Check in / Check out buttons any more: the Rooms status menu does it
        $u = $this->admin();
        $html = $this->act($u)->get(route('admin.sheet.index', ['building' => $x['b']->id]))->getContent();
        $this->assertStringContainsString('data-st-menu="{&quot;kind&quot;:&quot;room&quot;', $html);
        $this->assertStringNotContainsString('stays/' . $x['over']->id . '/check-out', $html);
        $this->assertStringNotContainsString('stays/' . $x['late']->id . '/check-in', $html);
        $this->assertDoesNotMatchRegularExpression('/class="rs rs-btn"[^>]*>[^<]*<i class="bi bi-chevron/', $html); // pills have no arrow
        $this->act($u)->postJson(route('admin.sheet.stays.status', $x['over']), ['status_id' => $this->sheetStatus('checkout')->id])->assertOk();
        $this->assertSame('checked_out', $x['over']->fresh()->status);
    }

    public function test_every_client_sheet_page_shows_the_sheet_links_in_the_top_bar(): void
    {
        $r = $this->room();
        $u = $this->admin();
        foreach ([route('admin.sheet.index'), route('admin.sheet.companies.index'), route('admin.sheet-setup.buildings.index'), route('admin.sheet-setup.buildings.show', $r->building)] as $url) {
            $this->act($u)->get($url)->assertOk()->assertSee('class="tn-nav"', false)->assertSee('Company statements')->assertSee('Buildings &amp; rooms', false);
        }
        // other sections don't get it, and staff only see the links they may open
        $this->act($u)->get(route('admin.companies.index'))->assertOk()->assertDontSee('Daily sheet');
        $links = \App\Support\SheetNav::linksFor($this->admin('staff', ['sheet.view', 'sheet_companies.view']));
        $this->assertSame(['admin.sheet.index', 'admin.sheet.companies.index'], array_column($links, 'route'));
        $this->assertSame(['admin.sheet.index'], array_column(\App\Support\SheetNav::linksFor($this->admin('staff', ['sheet.view'])), 'route'));
        // the Statuses screen lives in Settings now, so it is no longer a Client Sheet link
        $this->assertSame(['admin.sheet-setup.buildings.index', 'admin.sheet-setup.data.index'], array_column(\App\Support\SheetNav::linksFor($this->admin('staff', ['sheet_setup.view', 'sheet_statuses.view', 'sheet_data.view'])), 'route'));
    }

    public function test_every_sheet_route_maps_to_a_permission(): void
    {
        $names = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutesByName())->keys()->filter(fn ($n) => str_starts_with($n, 'admin.sheet'));
        $this->assertGreaterThan(25, $names->count());
        foreach ($names as $n) {
            $this->assertNotNull(Permissions::forRoute($n), "$n is not mapped to a permission");
        }
        $this->assertSame(['sheet', 'payments'], Permissions::forRoute('admin.sheet.payments.store'));
        $this->assertSame(['sheet_setup', 'create'], Permissions::forRoute('admin.sheet-setup.floors.generate'));
    }

    public function test_staff_need_the_module_permission(): void
    {
        $staff = $this->admin('staff', ['sheet.view']);
        $r = $this->room();
        $s = $this->stay($r);
        $this->act($staff)->get(route('admin.sheet.index'))->assertOk();
        $this->act($staff)->post(route('admin.sheet.charges.store', $s), ['kind' => 'resto', 'amount' => 5, 'charged_on' => '2026-12-14'])->assertForbidden();
        $this->act($staff)->get(route('admin.sheet-setup.buildings.index'))->assertForbidden();
        $this->act($staff)->post(route('admin.sheet.payments.store', $s), ['amount' => 5, 'paid_on' => '2026-12-14', 'method' => 'cash'])->assertForbidden();
    }
}
