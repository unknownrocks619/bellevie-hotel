<?php

namespace Tests\Feature\Sheet;

use App\Http\Controllers\Admin\Sheet\SheetController;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\Sheet\Status;
use App\Models\User;
use App\Models\UserPreference;
use App\Services\Sheet\HousekeepingList;
use App\Services\Sheet\SheetService;
use App\Services\Sheet\StayService;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * A guest who was due out today and is still in the house. Until the hotel's check-out time plus the grace (the Door cards grace) the row
 * says CHECKOUT ("leaves today"); after it, the sheet shows CONTINUE by itself (nothing about the stay is changed) and the guest is listed
 * under the Auto continued chip. CONTINUE picked by hand is only a label: it never moves the planned departure, so the guest is OVERDUE
 * again the next day.
 *
 * Clock used here: Africa/Kinshasa (UTC+1), check-out time 12:00, grace 30 minutes, so the cut-off is 12:30 at the hotel = 11:30 UTC.
 */
class DueTodayStillInHouseTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Setting::set('check_out_time', '12:00');
        Setting::set('sheet_eod_timezone', 'Africa/Kinshasa');
        Setting::set('doorcards_grace_minutes', '30');
        Setting::set('sheet_auto_continue', '1');   // Settings → Pricing → Stay times: off until the hotel switches it on (see the last tests)
        $this->at('09:00');   // 10:00 at the hotel
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Set the clock to a UTC time on 18 December 2026 (a Friday) unless another date is given. */
    private function at(string $utc, string $date = '2026-12-18'): void
    {
        Carbon::setTestNow("$date $utc:00");
        Status::flush();
    }

    private function admin(string $role = 'super_admin', array $perms = []): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('dt') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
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

    /** In the house, planned to leave on $out (today by default). */
    private function due(?string $out = '2026-12-18', ?Room $room = null, array $more = []): Stay
    {
        return Stay::create(array_merge(['room_id' => ($room ?? $this->room())->id, 'guest_name' => 'Due Guest', 'arrival_date' => '2026-12-16', 'planned_departure' => $out, 'rate' => 100, 'pax' => 1, 'status' => 'in_house'], $more));
    }

    private function row(Stay $s, ?Carbon $day = null): array
    {
        $s = $s->fresh();
        $day ??= today();

        return ['stay' => $s, 'fig' => $s->figures($day), 'state' => $s->state($day), 'auto' => $s->autoContinued($day)];
    }

    private function pill(Stay $s): string
    {
        return app(SheetService::class)->roomStatus($this->row($s))->name;
    }

    private function pick(User $u, Stay $s, string $key)
    {
        return $this->act($u)->postJson(route('admin.sheet.stays.status', $s), ['status_id' => Status::key('room', $key)->id]);
    }

    /** The guest's row on the Daily Sheet page. */
    private function rowHtml(User $u, Stay $s, array $q = []): string
    {
        $html = $this->act($u)->get(route('admin.sheet.index', ['building' => $s->room->building_id] + $q))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<tr class="stay[^"]*" data-stay="' . $s->id . '".*?<\/tr>/s', $html, $m), 'the guest has a row on the sheet');

        return $m[0];
    }

    private function rowPill(string $rowHtml): string
    {
        $this->assertSame(1, preg_match('/data-rooms-status[^>]*>([^<]*)</', $rowHtml, $m), 'the row has a Rooms status button');

        return trim($m[1]);
    }

    // ---------------------------------------------------------------- the clock

    public function test_before_the_check_out_time_plus_grace_the_guest_is_still_leaving_today(): void
    {
        $s = $this->due();
        $this->assertSame('departing', $s->state(today()));
        $this->assertSame('CHECKOUT', $this->pill($s));

        $this->at('11:15');   // 12:15 at the hotel: past the 12:00 check-out time, inside the 30 minutes' grace
        $this->assertSame('departing', $s->fresh()->state(today()));
        $this->assertSame('CHECKOUT', $this->pill($s));

        $this->at('11:30');   // 12:30: exactly the cut-off minute is still on time (like the late check-out rule)
        $this->assertSame('departing', $s->fresh()->state(today()));
    }

    public function test_after_the_check_out_time_plus_grace_the_row_continues_by_itself(): void
    {
        $s = $this->due();
        $this->at('11:31');   // 12:31 at the hotel

        $this->assertSame('continue', $s->fresh()->state(today()));
        $this->assertSame('CONTINUE', $this->pill($s));
        $fresh = $s->fresh();
        $this->assertSame('in_house', $fresh->status, 'nothing is checked out');
        $this->assertSame('2026-12-18', $fresh->planned_departure->toDateString(), 'the planned departure is untouched');
        $this->assertNull($fresh->status_id, 'and no label is saved: the row is worked out from the clock');
    }

    public function test_the_grace_is_the_door_cards_grace(): void
    {
        $s = $this->due();
        Setting::set('doorcards_grace_minutes', '90');   // the Door cards default: 13:30 at the hotel
        $this->at('11:31');
        $this->assertSame('departing', $s->fresh()->state(today()), '12:31 is inside 90 minutes');
        $this->at('12:31');
        $this->assertSame('continue', $s->fresh()->state(today()), '13:31 is past it');

        Setting::set('doorcards_grace_minutes', '0');
        $this->at('11:01');   // 12:01
        $this->assertSame('continue', $s->fresh()->state(today()), 'no grace: right after the check-out time');
        $this->assertSame(0, StayService::graceMinutes());

        Setting::where('key', 'doorcards_grace_minutes')->delete();
        Cache::flush();
        $this->assertSame(90, StayService::graceMinutes(), 'nothing saved: the Door cards default');
    }

    public function test_the_check_out_time_setting_moves_the_cut_off(): void
    {
        $s = $this->due();
        Setting::set('check_out_time', '14:00');   // cut-off 14:30 at the hotel = 13:30 UTC
        $this->at('12:31');
        $this->assertSame('departing', $s->fresh()->state(today()));
        $this->at('13:31');
        $this->assertSame('continue', $s->fresh()->state(today()));
    }

    public function test_it_is_the_hotels_clock_not_the_servers(): void
    {
        $s = $this->due();
        $this->at('11:31');
        $this->assertSame('continue', $s->fresh()->state(today()), '12:31 in Kinshasa');

        Setting::set('sheet_eod_timezone', 'UTC');   // the same instant is 11:31 at a hotel on UTC: not yet
        $this->assertSame('departing', $s->fresh()->state(today()));
    }

    public function test_only_a_guest_due_today_is_converted(): void
    {
        $this->at('15:00');   // well past the cut-off
        $this->assertSame('continue', $this->due()->state(today()));
        $this->assertSame('continue', $this->due('2026-12-19')->state(today()), 'due tomorrow: nothing to convert');
        $this->assertSame('continue', $this->due(null)->state(today()), 'no planned date');
        $this->assertSame('overdue', $this->due('2026-12-15')->state(today()), 'past their date: still OVERDUE, whatever the time');
        $left = $this->due('2026-12-18', null, ['status' => 'checked_out', 'checked_out_on' => '2026-12-18']);
        $this->assertSame('checkout', $left->state(today()));
        $reserved = $this->due('2026-12-18', null, ['status' => 'reserved', 'arrival_date' => '2026-12-18']);
        $this->assertSame('expected', $reserved->state(today()));
        $sameDay = $this->due('2026-12-18', null, ['arrival_date' => '2026-12-18']);
        $this->assertSame('checkin', $sameDay->state(today()), 'a guest who arrived today is a check-in');
        // a day that is not today keeps the date-only reading
        $this->assertSame('departing', $this->due('2026-12-17')->state(Carbon::parse('2026-12-17')), 'looking back at 17/12 they were due out that day');
    }

    // ---------------------------------------------------------------- what the sheet shows

    public function test_the_sheet_row_converts_and_says_why(): void
    {
        $u = $this->admin();
        $s = $this->due();

        $this->at('09:00');
        $before = $this->rowHtml($u, $s);
        $this->assertSame('CHECKOUT', $this->rowPill($before));
        $this->assertStringNotContainsString('Was due out', $before);

        $this->at('11:31');
        $after = $this->rowHtml($u, $s);
        $this->assertSame('CONTINUE', $this->rowPill($after));
        $this->assertStringContainsString('Was due out 12:00', $after);
        $this->assertStringContainsString('still in house', $after);
    }

    public function test_the_filters_counts_and_attention_follow_the_converted_row(): void
    {
        $s = $this->due();
        $room = $s->room->load('floor', 'building');
        $sheet = app(SheetService::class);
        $counts = function () use ($sheet, $room) {
            $blocks = $sheet->board($room->building->load('floors.rooms'), today(), $sheet->stays(today()));

            return [$sheet->counts($blocks), $sheet->attention(today())];
        };

        [$c, $att] = $counts();
        $this->assertSame(1, $c['leaving']);
        $this->assertSame(0, $c['inhouse']);
        $this->assertCount(1, collect($att['leaving'])->filter(fn ($r) => $r['stay']->id === $s->id));
        $this->assertSame(1, $sheet->summary($sheet->stays(today()), today(), 1)['departures']);

        $this->at('11:31');
        [$c, $att] = $counts();
        $this->assertSame(0, $c['leaving'], 'no longer a check-out');
        $this->assertSame(1, $c['inhouse'], 'a Continue guest');
        $this->assertSame(0, $c['action']);
        $this->assertCount(0, collect($att['leaving'])->filter(fn ($r) => $r['stay']->id === $s->id));
        $this->assertSame(0, $sheet->summary($sheet->stays(today()), today(), 1)['departures']);
        $this->assertSame('client', HousekeepingList::status($room, collect([$s->fresh()]), today()), 'the room is not turned round: they are staying');
    }

    public function test_a_converted_guest_can_still_be_checked_out_and_it_is_a_late_check_out(): void
    {
        $u = $this->admin();
        $s = $this->due();
        $this->at('11:31');
        $this->act($u)->post(route('admin.sheet.stays.check-out', $s))->assertSessionHasNoErrors();
        $fresh = $s->fresh();
        $this->assertSame('checked_out', $fresh->status);
        $this->assertTrue($fresh->late_checkout);
        $this->assertSame('checkout', $fresh->state(today()));
    }

    // ---------------------------------------------------------------- Continue, picked by hand

    public function test_continue_by_hand_is_a_label_that_shows_on_the_row_the_menu_and_the_drawer(): void
    {
        $u = $this->admin();
        $s = $this->due();
        $this->at('09:00');   // before the cut-off: the guest says they are staying on

        $res = $this->pick($u, $s, 'continue')->assertOk();
        $this->assertStringContainsString('18/12', $res->json('message'), 'the toast says the planned departure is still today');
        $this->assertStringContainsString('OVERDUE', $res->json('message'));
        $fresh = $s->fresh();
        $this->assertSame(Status::key('room', 'continue')->id, $fresh->status_id, 'the label is saved');
        $this->assertSame('2026-12-18', $fresh->planned_departure->toDateString(), 'the planned departure is never moved');
        $this->assertSame('in_house', $fresh->status);

        // the pill, the row's note and the state
        $this->assertSame('continue', $fresh->state(today()));
        $this->assertSame('CONTINUE', $this->pill($s));
        $html = $this->rowHtml($u, $s);
        $this->assertSame('CONTINUE', $this->rowPill($html));
        $this->assertStringContainsString('marked CONTINUE', $html);
        // the menu ticks it as the current one
        $items = collect(app(SheetService::class)->roomMenu($this->row($s)))->keyBy('name');
        $this->assertSame('current', $items['CONTINUE']['state']);
        $this->assertSame('ok', $items['CHECKOUT']['state'], 'and they can still be checked out');
        // the drawer
        $drawer = $this->act($u)->get(route('admin.sheet.stays.show', $s))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/class="rs"[^>]*title="Rooms status[^>]*>\s*CONTINUE\s*</', $drawer);
        $this->assertStringContainsString('marked CONTINUE', $drawer);
        $this->assertStringNotContainsString('Check-out today', $drawer);
        // a label put by hand is not "the sheet did it on its own": it stays out of the Auto continued chip
        $this->at('11:31');
        $this->assertFalse($s->fresh()->autoContinued(today()));
    }

    public function test_the_manual_continue_label_does_not_survive_into_the_next_day(): void
    {
        $u = $this->admin();
        $s = $this->due();
        $this->pick($u, $s, 'continue')->assertOk();

        $this->at('06:00', '2026-12-19');   // the next morning: the planned date has passed and nobody changed it
        $this->assertSame('overdue', $s->fresh()->state(today()));
        $this->assertSame('OVERDUE', $this->pill($s), 'CONTINUE by hand only covers the day it was due');
        $html = $this->rowHtml($u, $s);
        $this->assertSame('OVERDUE', $this->rowPill($html));
        $this->assertStringContainsString('Should have left', $html);
    }

    public function test_continue_by_hand_on_a_guest_already_overdue_is_refused_with_the_reason(): void
    {
        $u = $this->admin();
        $s = $this->due('2026-12-15');
        $items = collect(app(SheetService::class)->roomMenu($this->row($s)))->keyBy('name');
        $this->assertSame('off', $items['CONTINUE']['state']);
        $this->assertStringContainsString('15/12', $items['CONTINUE']['why']);

        $res = $this->pick($u, $s, 'continue')->assertStatus(422);
        $this->assertStringContainsString('15/12', $res->json('errors.status_id.0'));
        $this->assertNull($s->fresh()->status_id, 'nothing silently saved');
        $this->assertSame('2026-12-15', $s->fresh()->planned_departure->toDateString());
    }

    public function test_continue_on_other_in_house_guests_still_clears_their_label(): void
    {
        $u = $this->admin();
        $custom = Status::create(['kind' => 'room', 'name' => 'VIP', 'color' => '#7C3AED', 'sort_order' => 20]);
        foreach (['2026-12-20' => 'due later', '' => 'no date'] as $out => $why) {
            $s = $this->due($out ?: null, null, ['status_id' => $custom->id]);
            $this->pick($u, $s, 'continue')->assertOk();
            $this->assertNull($s->fresh()->status_id, "$why: the label goes, as before");
        }
    }

    public function test_continue_on_a_guest_past_the_cut_off_is_already_current_in_the_menu(): void
    {
        $s = $this->due();
        $this->at('11:31');
        $items = collect(app(SheetService::class)->roomMenu($this->row($s)))->keyBy('name');
        $this->assertSame('current', $items['CONTINUE']['state'], 'the row already says CONTINUE, so the menu ticks it');
        $this->assertSame('ok', $items['CHECKOUT']['state']);
        $this->assertSame('ok', $items['LATE CHECKOUT']['state']);
    }

    public function test_a_check_out_clears_the_continue_label(): void
    {
        $u = $this->admin();
        $s = $this->due();
        $this->pick($u, $s, 'continue')->assertOk();
        $this->act($u)->post(route('admin.sheet.stays.check-out', $s))->assertSessionHasNoErrors();
        $this->assertNull($s->fresh()->status_id);
        $this->assertSame('checked_out', $s->fresh()->status);
    }

    // ---------------------------------------------------------------- the drawer

    public function test_the_drawer_chip_follows_the_row(): void
    {
        $u = $this->admin();
        $s = $this->due();
        $drawer = fn () => $this->act($u)->get(route('admin.sheet.stays.show', $s))->assertOk()->getContent();

        $this->at('09:00');
        $html = $drawer();
        $this->assertStringContainsString('Check-out today', $html);
        $this->assertStringNotContainsString('still in house', $html);

        $this->at('11:31');
        $html = $drawer();
        $this->assertStringNotContainsString('Check-out today', $html);
        $this->assertStringContainsString('Was due out 12:00', $html);
        $this->assertMatchesRegularExpression('/class="rs"[^>]*title="Rooms status[^>]*>\s*CONTINUE\s*</', $html);
        $this->assertStringContainsString('after the 12:00 check-out time', $html, 'the late check-out strip is still there for the front desk');
    }

    // ---------------------------------------------------------------- an open sheet converts without a reload

    public function test_the_pulse_carries_a_clock_token_that_moves_at_the_cut_off(): void
    {
        $u = $this->admin();
        $this->due();
        $this->at('09:00');
        $early = $this->act($u)->getJson(route('admin.sheet.pulse'))->assertOk()->json('clock');
        $this->assertNotEmpty($early);
        $this->assertSame($early, SheetController::clockToken());
        $page = $this->act($u)->get(route('admin.sheet.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-clock-token="' . $early . '"', $page, 'the page remembers the token it was drawn with');

        $this->at('11:15');
        $this->assertSame($early, $this->act($u)->getJson(route('admin.sheet.pulse'))->json('clock'), 'inside the grace: nothing moves');

        $this->at('11:31');
        $late = $this->act($u)->getJson(route('admin.sheet.pulse'))->json('clock');
        $this->assertNotSame($early, $late, 'past the cut-off the open page is told to refresh itself');
        $this->assertSame($late, $this->act($u)->getJson(route('admin.sheet.pulse'))->json('clock'), 'and it stays put afterwards');
    }

    // ---------------------------------------------------------------- the Auto continued chip (today only)

    /** A building with the stays that tell the chip apart. Used with the clock at 12:45 at the hotel, past the 12:30 cut-off. */
    private function chipFixture(): array
    {
        $b = Building::create(['name' => 'BV' . uniqid()]);
        $f = $b->floors()->create(['number' => 1]);
        $r = fn (string $n) => $f->rooms()->create(['building_id' => $b->id, 'number' => $n]);
        $x = [
            'b'      => $b,
            'auto'   => $this->due('2026-12-18', $r('201'), ['guest_name' => 'Auto Still In']),            // due today, still in: moved on its own
            'gone'   => $this->due('2026-12-18', $r('202'), ['guest_name' => 'Auto Then Left', 'status' => 'checked_out', 'checked_out_on' => '2026-12-18', 'checked_out_at' => '2026-12-18 11:40:00', 'late_checkout' => true]),   // left at 12:40, after the cut-off
            'early'  => $this->due('2026-12-18', $r('203'), ['guest_name' => 'Left In Time', 'status' => 'checked_out', 'checked_out_on' => '2026-12-18', 'checked_out_at' => '2026-12-18 09:30:00']),                          // left at 10:30: never moved
            'byhand' => $this->due('2026-12-18', $r('204'), ['guest_name' => 'Marked By Hand']),
            'later'  => $this->due('2026-12-19', $r('205'), ['guest_name' => 'Due Tomorrow']),
            'over'   => $this->due('2026-12-15', $r('206'), ['guest_name' => 'Long Overdue']),
            'was'    => $this->due('2026-12-17', $r('207'), ['guest_name' => 'Left Not Due Today', 'status' => 'checked_out', 'checked_out_on' => '2026-12-18', 'checked_out_at' => '2026-12-18 11:40:00']),   // not due today
        ];
        $x['byhand']->update(['status_id' => Status::key('room', 'continue')->id]);

        return $x;
    }

    public function test_the_auto_continued_chip_counts_and_lists_todays_guests_moved_on_their_own(): void
    {
        $x = $this->chipFixture();
        $u = $this->admin();
        $this->at('11:45');   // 12:45 at the hotel
        $sheet = app(SheetService::class);
        $blocks = $sheet->board($x['b']->load('floors.rooms'), today(), $sheet->stays(today()));

        $counts = $sheet->counts($blocks);
        $this->assertSame(2, $counts['auto'], 'the guest still in and the one who left after the cut-off');
        $names = collect($sheet->filter($blocks, ['f' => 'auto']))->flatMap(fn ($blk) => collect($blk['rooms'])->flatMap(fn ($r) => collect($r['rows'])->map(fn ($row) => $row['stay']->guest_name)))->sort()->values()->all();
        $this->assertSame(['Auto Still In', 'Auto Then Left'], $names);

        // on the page: the chip sits after Empty with its count, and the list shows those two (the one who left too, under their late check-out)
        $html = $this->act($u)->get(route('admin.sheet.index', ['building' => $x['b']->id]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/sx-chip empty.*?>Empty<span class="n">\d+<\/span><\/a>\s*<a [^>]*class="sx-chip auto[^"]*"[^>]*>.*?Auto continued<span class="n">2<\/span>/s', $html, 'a chip after Empty');
        $page = $this->act($u)->get(route('admin.sheet.index', ['building' => $x['b']->id, 'f' => 'auto']))->assertOk()->getContent();
        $page = substr($page, strpos($page, 'id="sxTable"'));   // the floor map above lists every room whatever the filter: look at the ledger only
        $this->assertStringContainsString('Auto Still In', $page);
        $this->assertStringContainsString('Auto Then Left', $page);
        foreach (['Left In Time', 'Marked By Hand', 'Due Tomorrow', 'Long Overdue', 'Left Not Due Today'] as $other) {
            $this->assertStringNotContainsString($other, $page);
        }
        $this->assertStringContainsString('Auto continued 12:30, left 12:40', $page, 'the guest who left says when they were moved and when they left');
    }

    public function test_the_chip_is_empty_before_the_cut_off_and_shown_for_today_only(): void
    {
        $x = $this->chipFixture();
        $u = $this->admin();
        $sheet = app(SheetService::class);

        // 11:00 at the hotel: nobody has been moved yet (a guest due today is still "leaving")
        $early = $this->due('2026-12-18', $this->room('901'), ['guest_name' => 'Still Leaving']);
        $this->at('10:00');
        $blocks = $sheet->board($early->room->building->load('floors.rooms'), today(), $sheet->stays(today()));
        $this->assertSame(0, $sheet->counts($blocks)['auto']);
        $this->assertMatchesRegularExpression('/sx-chip auto[^"]* zero/', $this->act($u)->get(route('admin.sheet.index', ['building' => $early->room->building_id]))->getContent());

        $this->at('11:45');
        $yesterday = $this->act($u)->get(route('admin.sheet.index', ['building' => $x['b']->id, 'date' => '2026-12-17']))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/sx-chip auto/', $yesterday, 'looking at another day there is no Auto continued chip');
        $blocks = $sheet->board($x['b']->load('floors.rooms'), Carbon::parse('2026-12-17'), $sheet->stays(Carbon::parse('2026-12-17')));
        $this->assertSame(0, $sheet->counts($blocks)['auto'], 'and nothing is counted for it');

        $this->at('06:00', '2026-12-19');   // tomorrow the same guests are no longer "today's"
        $blocks = $sheet->board($x['b']->load('floors.rooms'), today(), $sheet->stays(today()));
        $this->assertSame(0, $sheet->counts($blocks)['auto']);
    }

    public function test_a_saved_view_can_keep_the_chip_filter(): void
    {
        $u = $this->admin();
        $this->act($u)->post(route('admin.sheet.views.store'), ['name' => 'Moved on', 'query' => ['f' => 'auto']]);
        $this->assertSame(['f' => 'auto'], UserPreference::read($u, 'admin.sheet.index', 'views')[0]['query']);
    }

    // ---------------------------------------------------------------- the switch (Settings → Pricing → Stay times), off until switched on

    private function switchOff(): void
    {
        Setting::where('key', 'sheet_auto_continue')->delete();   // nothing saved = off, as on a hotel that never touched it
        Cache::flush();
        Status::flush();
    }

    public function test_it_is_off_until_it_is_switched_on_and_nothing_is_converted(): void
    {
        $this->switchOff();
        $this->assertFalse(StayService::autoContinueOn());
        $u = $this->admin();
        $s = $this->due();
        $this->at('11:31');   // well past the 12:30 cut-off

        $fresh = $s->fresh();
        $this->assertSame('departing', $fresh->state(today()), 'still "leaves today" until they are checked out, as before');
        $this->assertNull($fresh->stayingOn(today()));
        $this->assertFalse($fresh->autoContinued(today()));
        $this->assertSame('CHECKOUT', $this->pill($s));
        $html = $this->rowHtml($u, $s);
        $this->assertSame('CHECKOUT', $this->rowPill($html));
        $this->assertStringNotContainsString('Was due out', $html);
        $this->assertDoesNotMatchRegularExpression('/sx-chip auto/', $this->act($u)->get(route('admin.sheet.index', ['building' => $s->room->building_id]))->getContent(), 'no Auto continued chip while it is off');
        $this->assertSame(today()->toDateString() . '|off', SheetController::clockToken(), 'an open sheet has nothing to refresh for');
        // the guest can still be checked out late, as before
        $this->act($u)->post(route('admin.sheet.stays.check-out', $s))->assertSessionHasNoErrors();
        $this->assertTrue($s->fresh()->late_checkout);
    }

    public function test_a_guest_who_left_after_the_cut_off_is_not_auto_continued_while_it_is_off(): void
    {
        $this->switchOff();
        $left = $this->due('2026-12-18', null, ['status' => 'checked_out', 'checked_out_on' => '2026-12-18', 'checked_out_at' => '2026-12-18 11:40:00', 'late_checkout' => true]);
        $this->at('11:45');
        $this->assertFalse($left->fresh()->autoContinued(today()));
    }

    public function test_continue_by_hand_works_with_the_switch_off(): void
    {
        $this->switchOff();
        $u = $this->admin();
        $s = $this->due();
        $this->pick($u, $s, 'continue')->assertOk();
        $this->assertSame(Status::key('room', 'continue')->id, $s->fresh()->status_id);
        $this->assertSame('continue', $s->fresh()->state(today()));
        $html = $this->rowHtml($u, $s);
        $this->assertSame('CONTINUE', $this->rowPill($html));
        $this->assertStringContainsString('marked CONTINUE', $html);
        $this->assertFalse($s->fresh()->autoContinued(today()), 'a hand label is never "auto"');
    }

    public function test_switching_it_on_or_off_tells_open_sheets_to_refresh(): void
    {
        $this->switchOff();
        $this->at('09:00');
        $off = SheetController::clockToken();
        Setting::set('sheet_auto_continue', '1');
        $on = SheetController::clockToken();
        $this->assertNotSame($off, $on, 'the open page re-fetches when the switch is turned on');
        $this->assertSame(today()->toDateString() . '|early', $on);
        $this->at('11:31');
        $this->assertSame(today()->toDateString() . '|late', SheetController::clockToken());
        Setting::set('sheet_auto_continue', '0');
        $this->assertSame(today()->toDateString() . '|off', SheetController::clockToken());
    }

    public function test_the_switch_is_in_settings_next_to_the_check_out_time_and_saves(): void
    {
        $this->switchOff();
        $u = $this->admin();
        $tag = function () use ($u) {
            $page = $this->act($u)->get(route('admin.settings.index'))->assertOk()->getContent();
            $this->assertSame(1, preg_match('/<input[^>]*name="sheet_auto_continue"[^>]*>/', $page, $m), 'the switch is on the page');
            $this->assertLessThan(strpos($page, 'name="sheet_auto_continue"'), strpos($page, 'name="check_out_time"'), 'after the check-out time');

            return $m[0];
        };
        $this->assertStringNotContainsString('checked', $tag(), 'off by default');

        $this->act($u)->post(route('admin.settings.update'), ['hotel_name' => 'Bellevie', 'sheet_stay_times_present' => 1, 'sheet_auto_continue' => 1])->assertRedirect();
        $this->assertTrue(StayService::autoContinueOn());
        $this->assertStringContainsString('checked', $tag());

        // another form saved without this block leaves it alone
        $this->act($u)->post(route('admin.settings.update'), ['hotel_name' => 'Bellevie Two'])->assertRedirect();
        $this->assertTrue(StayService::autoContinueOn());

        // an unticked switch (the block is posted, the box is not) is off
        $this->act($u)->post(route('admin.settings.update'), ['hotel_name' => 'Bellevie', 'sheet_stay_times_present' => 1])->assertRedirect();
        $this->assertFalse(StayService::autoContinueOn());
    }

    public function test_someone_without_the_pricing_section_cannot_flip_the_switch(): void
    {
        Setting::set('sheet_auto_continue', '1');
        $general = $this->admin('staff', ['settings.view', 'settings.edit', 'settings_sections.general']);
        $this->act($general)->post(route('admin.settings.update'), ['hotel_name' => 'Still General', 'sheet_stay_times_present' => 1])->assertRedirect();
        $this->assertTrue(StayService::autoContinueOn(), 'posting the block by hand does nothing without Pricing');

        $pricing = $this->admin('staff', ['settings.view', 'settings.edit', 'settings_sections.pricing']);
        $this->act($pricing)->post(route('admin.settings.update'), ['sheet_stay_times_present' => 1])->assertRedirect();
        $this->assertFalse(StayService::autoContinueOn(), 'with Pricing they can');
    }
}
