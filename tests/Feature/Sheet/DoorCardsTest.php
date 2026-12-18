<?php

namespace Tests\Feature\Sheet;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Door;
use App\Models\Sheet\DoorCard;
use App\Models\Sheet\DoorDevice;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Models\Sheet\DoorCardEvent;
use App\Services\Sheet\DoorCardCheck;
use App\Services\Sheet\DoorCardHistory;
use App\Services\Sheet\DoorCards;
use App\Services\TwoFactor;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Door cards: the reader program on the front-desk PC sends what BTLock says about the key cards (read only), and the server compares it
 * with the Daily Sheet. The hotel clock is Africa/Kinshasa (UTC+1): the tests run at 11:00 hotel time on 17/12/2026, check-out time 11:00,
 * grace 90 minutes, so a guest due out on a day may have a card until 12:30 that day.
 */
class DoorCardsTest extends TestCase
{
    use DatabaseTransactions;

    private DoorDevice $device;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Setting::set('sheet_eod_timezone', 'Africa/Kinshasa');
        Setting::set('check_out_time', '11:00');
        foreach (['doorcards_grace_minutes', 'doorcards_silent_minutes', 'doorcards_shared_issuers', 'doorcards_card_types'] as $k) {
            Setting::where('key', $k)->delete();
            Cache::forget("setting.{$k}");
        }
        Carbon::setTestNow('2026-12-17 10:00:00');
        config(['doorcards.enabled' => true]);
        [$this->device, $this->token] = DoorDevice::issue('Front desk PC', null);
        // Most tests are about a hotel that has already checked everything and gone live; the gate itself is tested in its own tests below.
        $this->device->forceFill(['started_at' => now()])->save();
        foreach (['doorcards_live_at', 'doorcards_live_by'] as $k) {
            Setting::where('key', $k)->delete();
            Cache::forget("setting.{$k}");
        }
        DoorCards::setLive(true, null);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---------------------------------------------------------------- helpers

    private function user(array $perms = [], string $role = 'staff'): User
    {
        return User::create(['name' => 'Amina Okello', 'email' => uniqid('dc') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function room(string $number, ?Building $b = null): Room
    {
        $b ??= Building::create(['name' => 'Building ' . uniqid(), 'code' => 'BV' . random_int(10, 99)]);
        $floor = $b->floors()->firstOrCreate(['number' => 1]);

        return $floor->rooms()->create(['building_id' => $b->id, 'number' => $number]);
    }

    private function stay(Room $room, array $over = []): Stay
    {
        return Stay::create($over + ['room_id' => $room->id, 'guest_name' => 'Ada Guest', 'arrival_date' => '2026-12-10', 'planned_departure' => '2026-12-20', 'rate' => 100, 'pax' => 1, 'status' => 'in_house']);
    }

    private function door(Room $room, string $doorId = '004002', string $name = '4002'): Door
    {
        return Door::create(['door_id' => $doorId, 'door_name' => $name, 'room_id' => $room->id, 'mapped_by' => 'manual', 'confirmed_at' => now()]);
    }

    /** A card as the reader sends it (BTLock's own times, no zone). */
    private function sent(int $no, string $door, string $end, array $over = []): array
    {
        return $over + ['card_no' => $no, 'card_type' => 'G', 'door_id' => $door, 'begin_time' => '2026-12-16T10:03:00', 'end_time' => $end, 'card_status' => 0,
            'issuer_id' => 'rec', 'issued_time' => '2026-12-16T10:33:32', 'disabler_id' => null, 'disabled_time' => null, 'computer_name' => 'FRONTDESK'];
    }

    private function payload(array $cards = [], array $doors = [], array $over = []): array
    {
        return $over + ['state' => 'ok', 'heartbeat' => false, 'agent_version' => '1.0.0', 'computer' => 'FRONTDESK', 'engine' => 'access', 'window_days' => 60, 'doors' => $doors, 'cards' => $cards];
    }

    private function send(array $payload, ?string $token = null)
    {
        return $this->postJson('/api/door-cards/snapshot', $payload, ['Authorization' => 'Bearer ' . ($token ?? $this->token)]);
    }

    /** A card straight into the table (as if the reader had sent it). */
    private function card(int $no, string $door, string $end, array $over = []): DoorCard
    {
        return DoorCard::create($over + ['card_no' => $no, 'card_type' => 'G', 'door_id' => $door, 'begin_at' => '2026-12-16 10:03:00', 'end_at' => $end, 'issuer_id' => 'rec',
            'issued_at' => '2026-12-16 10:33:32', 'first_seen_at' => now(), 'last_seen_at' => now()]);
    }

    private function codes(): array
    {
        return app(DoorCardCheck::class)->run()['findings']->pluck('code')->all();
    }

    // ---------------------------------------------------------------- permissions

    public function test_the_two_permissions_are_opt_in_extras_that_nobody_has_by_default(): void
    {
        foreach (['door_cards', 'door_cards_settings'] as $extra) {
            $this->assertArrayHasKey($extra, Permissions::EXTRAS['sheet']);
            $this->assertContains('sheet.' . $extra, Permissions::all());
        }
        $this->assertSame(['sheet', 'door_cards'], Permissions::forRoute('admin.sheet.door-cards.index'));
        foreach (['settings', 'readers.store', 'readers.revoke', 'doors.update'] as $r) {
            $this->assertSame(['sheet', 'door_cards_settings'], Permissions::forRoute('admin.sheet.door-cards.' . $r), $r);
        }

        // a member of staff with the old sheet permissions only does not get them
        $old = $this->user(['sheet.view', 'sheet.create', 'sheet.edit', 'sheet.delete', 'sheet.history', 'sheet.handover']);
        $this->act($old)->get(route('admin.sheet.door-cards.index'))->assertForbidden();
        $this->assertFalse($old->canRoute('admin.sheet.door-cards.index'));
        $this->assertTrue($this->user([], 'super_admin')->canRoute('admin.sheet.door-cards.index'));
    }

    public function test_looking_and_setting_up_are_separate(): void
    {
        $look = $this->user(['sheet.door_cards']);
        $this->act($look)->get(route('admin.sheet.door-cards.index'))->assertOk()->assertSee('Door cards')->assertDontSee('Make reader and token')->assertDontSee('Save rules');
        $this->act($look)->post(route('admin.sheet.door-cards.readers.store'), ['name' => 'X'])->assertForbidden();
        $this->act($look)->post(route('admin.sheet.door-cards.settings'), ['grace' => 10, 'silent' => 10])->assertForbidden();

        $this->act($look)->get(route('admin.sheet.door-cards.index', ['tab' => 'setup']))->assertOk()->assertDontSee('Make reader and token')->assertDontSee('Save rules');   // no Set up tab for them

        $set = $this->user(['sheet.door_cards', 'sheet.door_cards_settings']);
        $this->act($set)->get(route('admin.sheet.door-cards.index', ['tab' => 'setup']))->assertOk()->assertSee('Make reader and token')->assertSee('Save rules');
        $this->act($set)->get(route('admin.sheet.door-cards.index'))->assertOk()->assertSee('Set up')->assertDontSee('Save rules');   // always opens on what needs attention, not on the last tab

        $onlySet = $this->user(['sheet.door_cards_settings']);
        $this->act($onlySet)->get(route('admin.sheet.door-cards.index'))->assertForbidden();
    }

    public function test_the_daily_sheet_shows_the_button_only_with_the_permission(): void
    {
        $this->room('4002');
        $with = $this->user(['sheet.view', 'sheet.door_cards']);
        $this->act($with)->get(route('admin.sheet.index'))->assertOk()->assertSee('The key cards BTLock says are live', false);
        $without = $this->user(['sheet.view', 'sheet.handover']);
        $this->act($without)->get(route('admin.sheet.index'))->assertOk()->assertDontSee('The key cards BTLock says are live', false);
    }

    // ---------------------------------------------------------------- the reader's calls

    public function test_ping_answers_a_good_token_and_refuses_the_rest(): void
    {
        $this->getJson('/api/door-cards/ping', ['Authorization' => 'Bearer ' . $this->token])
            ->assertOk()->assertJson(['ok' => true, 'name' => 'Front desk PC', 'hotel_timezone' => 'Africa/Kinshasa', 'interval_seconds' => 60])
            ->assertJsonStructure(['server_time_utc']);

        $this->getJson('/api/door-cards/ping')->assertStatus(401)->assertJson(['ok' => false, 'error' => 'bad_token']);
        $this->getJson('/api/door-cards/ping', ['Authorization' => 'Bearer dc_nothing'])->assertStatus(401);

        $this->device->update(['revoked_at' => now()]);
        $this->getJson('/api/door-cards/ping', ['Authorization' => 'Bearer ' . $this->token])->assertStatus(401)->assertJson(['error' => 'bad_token']);
        $this->send($this->payload(), $this->token)->assertStatus(401);
    }

    public function test_a_local_copy_is_switched_off(): void
    {
        config(['doorcards.enabled' => false]);
        $this->getJson('/api/door-cards/ping', ['Authorization' => 'Bearer ' . $this->token])->assertStatus(403)->assertJson(['ok' => false, 'error' => 'switched_off']);
        $this->send($this->payload([$this->sent(1, '004002', '2026-12-26T12:30:00')]))->assertStatus(403);
        $this->assertSame(0, DoorCard::count());

        $this->act($this->user([], 'super_admin'))->get(route('admin.sheet.door-cards.index'))->assertOk()->assertSee('switched off on this computer');
    }

    public function test_the_token_is_kept_only_as_a_hash(): void
    {
        $this->assertSame(hash('sha256', $this->token), $this->device->token_hash);
        $this->assertDatabaseMissing('cs_door_devices', ['token_hash' => $this->token]);
        $this->assertStringStartsWith('dc_', $this->token);
        $this->assertSame(substr($this->token, -4), $this->device->token_hint);
    }

    public function test_a_snapshot_keeps_the_doors_and_cards_and_matches_a_door_to_the_room_with_that_number(): void
    {
        $room = $this->room('4002');
        $this->room('105');
        $doors = [['door_id' => '004002', 'door_name' => '4002'], ['door_id' => '000999', 'door_name' => 'Gym']];
        $this->send($this->payload([$this->sent(850732408, '004002', '2026-12-26T12:30:00')], $doors))
            ->assertOk()->assertJson(['ok' => true, 'received' => 1, 'changed' => 1]);

        $card = DoorCard::where('card_no', 850732408)->firstOrFail();
        $this->assertSame('2026-12-26 12:30:00', $card->end_at);
        $this->assertSame('2026-12-16 10:03:00', $card->begin_at);
        $this->assertSame('rec', $card->issuer_id);
        $this->assertSame('G', $card->card_type);
        $this->assertSame($this->device->id, $card->device_id);
        $this->assertSame($room->id, Door::where('door_id', '004002')->value('room_id'));
        $this->assertSame('auto', Door::where('door_id', '004002')->value('mapped_by'));
        $this->assertNull(Door::where('door_id', '000999')->value('room_id'), 'a door with no room of that number stays unmatched');

        $fresh = $this->device->fresh();
        $this->assertSame('ok', $fresh->last_state);
        $this->assertSame('FRONTDESK', $fresh->computer);
        $this->assertSame(2, $fresh->door_count);
        $this->assertSame(1, $fresh->card_count);
    }

    /**
     * The contract test: tests/Fixtures/doorcards-snapshot.json is exactly what tools/doorcards-reader/bin/DoorCardsReader.exe --once --dump
     * wrote from a throwaway Access database (7 doors, 6 cards inside the 60-day window, one with every time empty, a staff card with no
     * door, a disabled one, a door with no name). If the reader's payload shape changes, regenerate it (see the reader's README).
     */
    public function test_the_readers_own_payload_is_accepted_as_it_is(): void
    {
        $room = $this->room('4002');
        $payload = json_decode(file_get_contents(base_path('tests/Fixtures/doorcards-snapshot.json')), true);
        $this->assertCount(7, $payload['doors']);
        $this->assertCount(6, $payload['cards']);

        $this->send($payload)->assertOk()->assertJson(['ok' => true, 'received' => 6, 'changed' => 6]);
        $this->assertSame(7, Door::count());
        $this->assertSame(6, DoorCard::count());
        $this->assertSame($room->id, Door::where('door_id', '004002')->value('room_id'));
        $this->assertNull(Door::where('door_id', '005002')->value('door_name'), 'a door BTLock gave no name');

        $card = DoorCard::where('card_no', 850732408)->firstOrFail();
        $this->assertSame('2026-12-26 12:30:00', $card->end_at);
        $this->assertSame('rec', $card->issuer_id);
        $this->assertNull(DoorCard::where('card_no', 850732412)->value('end_at'), 'a card with no end time is kept as it is');
        $this->assertSame('MIT', DoorCard::where('card_no', 850700002)->value('disabler_id'));
        $this->assertNull(DoorCard::where('card_no', 850732413)->value('door_id'), 'a staff card is not tied to a room door');
        $staff = DoorCard::where('card_no', 850732413)->firstOrFail();
        $this->assertSame(['004002,004003,004004', '005001', 4], [$staff->inner_doors, $staff->common_doors, (int) $staff->door_count], 'the doors it opens besides its own');
        $this->assertContains(850732413, $this->masterIds(), 'the staff card is a master card');
        $this->assertNotContains(850732408, $this->masterIds(), 'a guest card on the one door that belongs to a room is not (the sample\'s other doors have no room here)');
        $this->assertSame(1, (int) DoorCard::where('card_no', 850732408)->value('door_count'));
        $this->assertSame('FRONTDESK', $this->device->fresh()->computer);

        $this->send($payload)->assertOk()->assertJson(['received' => 6, 'changed' => 0]);
    }

    public function test_two_rooms_with_the_same_number_are_left_for_a_person_to_settle(): void
    {
        $this->room('216');
        $this->room('216');
        $this->send($this->payload([], [['door_id' => '000216', 'door_name' => '216']]))->assertOk();
        $this->assertNull(Door::where('door_id', '000216')->value('room_id'));
    }

    public function test_the_same_snapshot_again_changes_nothing_and_a_change_is_picked_up(): void
    {
        $cards = [$this->sent(1, '004002', '2026-12-26T12:30:00'), $this->sent(2, '004002', '2026-12-27T12:30:00', ['issuer_id' => 'MIT'])];
        $this->send($this->payload($cards))->assertOk()->assertJson(['received' => 2, 'changed' => 2]);
        $this->send($this->payload($cards))->assertOk()->assertJson(['received' => 2, 'changed' => 0]);

        $cards[0]['end_time'] = '2026-12-28T12:30:00';   // someone extended it
        $cards[1]['disabled_time'] = '2026-12-17T09:00:00'; $cards[1]['disabler_id'] = 'MIT';
        $this->send($this->payload($cards))->assertOk()->assertJson(['changed' => 2]);
        $this->assertSame('2026-12-28 12:30:00', DoorCard::where('card_no', 1)->value('end_at'));
        $this->assertSame('2026-12-17 09:00:00', DoorCard::where('card_no', 2)->value('disabled_at'));
        $this->assertSame(2, DoorCard::count());
    }

    public function test_a_card_sent_twice_in_one_request_counts_once_and_nothing_is_ever_deleted(): void
    {
        $a = $this->sent(1, '004002', '2026-12-26T12:30:00');
        $this->send($this->payload([$a, $a]))->assertOk()->assertJson(['received' => 1]);
        $this->send($this->payload([$this->sent(2, '004002', '2026-12-26T12:30:00')]))->assertOk();
        $this->assertSame(2, DoorCard::count(), 'a card missing from a later snapshot is kept');
    }

    public function test_a_bad_payload_is_refused_without_saving_anything(): void
    {
        $bad = $this->sent(1, '004002', '26/12/2026 12:30');
        $this->send($this->payload([$bad]))->assertStatus(422)->assertJson(['ok' => false, 'error' => 'bad_payload']);
        $this->send(['cards' => []])->assertStatus(422);
        $this->send($this->payload([$this->sent(1, '004002', '2026-12-26T12:30:00') + ['extra' => 'x'], ['door_id' => '1']]))->assertStatus(422);
        $this->assertSame(0, DoorCard::count());
    }

    public function test_a_heartbeat_and_an_error_update_the_reader_but_keep_the_cards(): void
    {
        $this->send($this->payload([$this->sent(1, '004002', '2026-12-26T12:30:00')]))->assertOk();
        Carbon::setTestNow('2026-12-17 10:05:00');
        $this->send(['state' => 'ok', 'heartbeat' => true, 'computer' => 'FRONTDESK'])->assertOk()->assertJson(['received' => 0, 'changed' => 0]);
        $this->assertSame('2026-12-17 10:05:00', $this->device->fresh()->last_seen_at->format('Y-m-d H:i:s'));

        $this->send(['state' => 'error', 'error' => 'Could not use the file; it is already in use.', 'computer' => 'FRONTDESK'])->assertOk();
        $fresh = $this->device->fresh();
        $this->assertSame('error', $fresh->last_state);
        $this->assertStringContainsString('already in use', $fresh->last_error);
        $this->assertSame(1, DoorCard::count());

        $this->send($this->payload([]))->assertOk();
        $this->assertSame('ok', $this->device->fresh()->last_state);
        $this->assertNull($this->device->fresh()->last_error);
    }

    // ---------------------------------------------------------------- the comparison

    public function test_a_card_that_runs_past_the_guests_departure_is_flagged_only_after_the_grace(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $stay = $this->stay($room);   // leaves 20/12, check-out 11:00 + 90 min = 12:30

        $this->card(1, '004002', '2026-12-20 12:30:00');
        $this->assertSame([], $this->codes(), '12:30 on the departure day is within the grace');

        DoorCard::where('card_no', 1)->update(['end_at' => '2026-12-20 12:31:00']);
        $this->assertSame(['past_departure'], $this->codes());

        DoorCard::where('card_no', 1)->update(['end_at' => '2026-12-26 12:30:00']);
        $f = app(DoorCardCheck::class)->run()['findings']->first();
        $this->assertSame('past_departure', $f['code']);
        $this->assertSame('warn', $f['level']);
        $this->assertSame($stay->id, $f['stay']->id);
        $this->assertStringContainsString('6 days', $f['detail'], 'how much longer than the stay');
        $this->assertStringContainsString('Ada Guest', $f['detail']);
        $this->assertSame(1, app(DoorCardCheck::class)->run()['counts']['warn']);
    }

    public function test_the_grace_is_a_setting(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $this->stay($room);
        $this->card(1, '004002', '2026-12-20 12:30:00');
        $this->assertSame([], $this->codes());

        Setting::set('doorcards_grace_minutes', '0', 'sheet');
        $this->assertSame(['past_departure'], $this->codes());

        Setting::set('doorcards_grace_minutes', '180', 'sheet');
        DoorCard::where('card_no', 1)->update(['end_at' => '2026-12-20 13:59:00']);
        $this->assertSame([], $this->codes());
    }

    public function test_a_guest_with_no_planned_departure_has_nothing_to_compare_with(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $this->stay($room, ['planned_departure' => null]);
        $this->card(1, '004002', '2027-01-30 12:30:00');
        $this->assertSame([], $this->codes());
    }

    public function test_a_card_for_a_room_whose_guest_left_is_flagged_while_it_still_works(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $this->stay($room, ['status' => 'checked_out', 'checked_out_on' => '2026-12-16', 'checked_out_at' => '2026-12-16 09:00:00']);   // left 16/12 at 10:00 hotel

        $this->card(1, '004002', '2026-12-18 12:30:00');
        $f = app(DoorCardCheck::class)->run()['findings']->first();
        $this->assertSame(['after_checkout'], $this->codes());
        $this->assertStringContainsString('checked out on Wed 16/12', $f['detail']);
    }

    public function test_a_guest_who_left_today_keeps_the_card_until_its_end_time(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $this->stay($room, ['status' => 'checked_out', 'checked_out_on' => '2026-12-17', 'checked_out_at' => '2026-12-17 08:30:00']);   // left 09:30 hotel
        $this->card(1, '004002', '2026-12-17 12:30:00');
        $this->assertSame([], $this->codes(), 'the card BTLock wrote for 12:30 runs out by itself');

        DoorCard::where('card_no', 1)->update(['end_at' => '2026-12-18 12:30:00']);
        $this->assertSame(['after_checkout'], $this->codes());
    }

    public function test_a_card_made_after_the_guest_left_is_a_card_with_no_guest(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $this->stay($room, ['status' => 'checked_out', 'checked_out_on' => '2026-12-16', 'checked_out_at' => '2026-12-16 09:00:00']);
        $this->card(1, '004002', '2026-12-19 12:30:00', ['issued_at' => '2026-12-16 15:00:00', 'issuer_id' => 'MIT']);

        $f = app(DoorCardCheck::class)->run()['findings']->first();
        $this->assertSame('no_guest', $f['code']);
        $this->assertStringContainsString('MIT', $f['detail']);
    }

    public function test_a_live_card_for_an_empty_room_is_flagged_but_one_made_ahead_for_an_arrival_is_not(): void
    {
        $empty = $this->room('4002');
        $this->door($empty);
        $this->card(1, '004002', '2026-12-19 12:30:00');
        $this->assertSame(['no_guest'], $this->codes());

        $coming = $this->room('4003');
        $this->door($coming, '004003', '4003');
        $this->stay($coming, ['status' => 'reserved', 'arrival_date' => '2026-12-18', 'planned_departure' => '2026-12-22']);
        $this->card(2, '004003', '2026-12-22 12:30:00');
        $this->assertSame(['no_guest'], $this->codes(), 'only the empty room; the one with an arrival tomorrow is fine');
    }

    public function test_a_guest_in_the_house_with_no_live_card_is_flagged(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $this->stay($room);
        $f = app(DoorCardCheck::class)->run()['findings']->first();
        $this->assertSame('guest_no_card', $f['code']);
        $this->assertSame('warn', $f['level']);
        $this->assertStringContainsString('no card for this room', $f['detail']);

        // the card ran out but the guest is still here
        $this->card(1, '004002', '2026-12-17 09:00:00');
        $f = app(DoorCardCheck::class)->run()['findings']->first();
        $this->assertSame('guest_no_card', $f['code']);
        $this->assertStringContainsString('ended', $f['detail']);

        // a card that works clears it
        $this->card(2, '004002', '2026-12-20 12:30:00');
        $this->assertSame([], $this->codes());
    }

    public function test_someone_who_arrived_today_without_a_card_is_only_a_note_and_a_room_without_a_door_is_not_judged(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $this->stay($room, ['arrival_date' => '2026-12-17']);
        $res = app(DoorCardCheck::class)->run();
        $this->assertSame('note', $res['findings']->first()['level']);
        $this->assertSame(0, $res['counts']['warn']);
        $this->assertSame(1, $res['counts']['note']);

        $noDoor = $this->room('999');
        $this->stay($noDoor);   // no BTLock door is matched to this room
        $this->assertSame(['guest_no_card'], $this->codes(), 'only the room that has a door');
    }

    public function test_disabled_and_ended_cards_are_not_live(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $this->card(1, '004002', '2026-12-26 12:30:00', ['disabled_at' => '2026-12-16 18:00:00', 'disabler_id' => 'MIT']);
        $this->card(2, '004002', '2026-12-17 10:30:00');   // 10:30 hotel time is before now (11:00)
        $res = app(DoorCardCheck::class)->run();
        $this->assertSame(0, $res['counts']['live']);
        $this->assertSame([], $res['findings']->all());
    }

    public function test_a_pre_issued_card_that_starts_later_does_not_count_as_a_card_for_the_guest_in_the_house(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $this->stay($room);
        $this->card(1, '004002', '2026-12-30 12:30:00', ['begin_at' => '2026-12-25 10:00:00']);
        $this->assertContains('guest_no_card', $this->codes(), 'it does not open the door yet');
    }

    public function test_cards_issued_under_a_shared_login_and_doors_without_a_room_are_notes(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $this->stay($room);
        $this->card(1, '004002', '2026-12-20 12:30:00', ['issuer_id' => 'Rec']);
        Door::create(['door_id' => '000777', 'door_name' => 'Spa']);
        // a card on a door with no room is a master card once Door cards is live (see the master card tests), which takes it out of this
        // comparison; the note below is for such a card when its type was set to "Room card"
        $this->card(2, '000777', '2026-12-20 12:30:00', ['card_type' => 'G']);
        DoorCards::setCardTypeModes(['G' => 'room']);

        $res = app(DoorCardCheck::class)->run();
        $this->assertSame(['unmapped_door'], $res['findings']->pluck('code')->all(), 'no shared logins are set yet');

        Setting::set('doorcards_shared_issuers', 'rec, frontdesk', 'sheet');
        $res = app(DoorCardCheck::class)->run();
        $this->assertEqualsCanonicalizing(['shared_issuer', 'unmapped_door'], $res['findings']->pluck('code')->all());
        $this->assertSame(0, $res['counts']['warn']);
        $this->assertSame(2, $res['counts']['note']);
        $this->assertSame(['shared_issuer'], $res['cards']->firstWhere(fn ($r) => $r['card']->card_no === 1)['flags']);
        $this->assertSame(1, $res['counts']['unmapped']);
    }

    public function test_the_reader_state_is_none_waiting_ok_error_or_silent(): void
    {
        $check = app(DoorCardCheck::class);
        $this->device->update(['revoked_at' => now()]);
        $this->assertSame('none', $check->run()['reader']['state']);

        [$d, $t] = DoorDevice::issue('PC', null);
        $d->forceFill(['started_at' => now()])->save();
        $this->assertSame('waiting', $check->run()['reader']['state']);

        $this->send($this->payload(), $t)->assertOk();
        $this->assertSame('ok', $check->run()['reader']['state']);

        Carbon::setTestNow('2026-12-17 10:11:00');
        $this->assertSame('silent', $check->run()['reader']['state'], 'ten minutes without a word');
        $this->assertStringContainsString('has not reported since', $check->run()['reader']['message']);

        $this->send(['state' => 'error', 'error' => 'Wrong password'], $t)->assertOk();
        $r = $check->run()['reader'];
        $this->assertSame('error', $r['state']);
        $this->assertStringContainsString('Wrong password', $r['message']);
    }

    // ---------------------------------------------------------------- the page

    public function test_the_page_lists_what_does_not_match_and_the_live_cards(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $this->stay($room, ['guest_name' => 'Zed Traveller']);
        $this->card(850732408, '004002', '2026-12-26 12:30:00');
        $this->send($this->payload())->assertOk();

        $boss = $this->user([], 'super_admin');
        $this->act($boss)->get(route('admin.sheet.door-cards.index'))
            ->assertOk()->assertSee('Card valid past departure')->assertSee('Zed Traveller')->assertSee('Reader is reporting')->assertSee('Needs attention');
        // the Live cards tab names the count and where to fetch its rows; the rows themselves come from the cards endpoint
        $this->act($boss)->get(route('admin.sheet.door-cards.index', ['tab' => 'cards']))
            ->assertOk()->assertSee('Live cards (1)', false)->assertSee('id="dcCardsBody"', false)->assertDontSee('850732408');
        $this->act($boss)->getJson(route('admin.sheet.door-cards.cards'))->assertOk()->assertJsonPath('total', 1)
            ->assertJson(fn ($j) => $j->where('html', fn ($h) => str_contains($h, '850732408') && str_contains($h, 'Zed Traveller'))->etc());
        $this->act($boss)->get(route('admin.sheet.door-cards.index', ['tab' => 'nonsense']))->assertOk()->assertSee('Needs attention');
    }

    public function test_the_mockup_button_and_page_are_for_the_super_admin_only(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $this->stay($room);
        $this->card(1, '004002', '2026-12-20 12:30:00');

        // everything on the Door cards page, even setting up, and still no Mockup
        $all = $this->user(['sheet.view', 'sheet.door_cards', 'sheet.door_cards_settings', 'sheet.edit', 'sheet.create', 'sheet.delete', 'sheet.history', 'sheet.handover']);
        $this->act($all)->get(route('admin.sheet.door-cards.index'))->assertOk()->assertDontSee('Mockup');
        $this->act($all)->get(route('admin.sheet.door-cards.mockup'))->assertForbidden();
        $this->assertFalse($all->canRoute('admin.sheet.door-cards.mockup'));

        $boss = $this->user([], 'super_admin');
        $this->act($boss)->get(route('admin.sheet.door-cards.index'))->assertOk()->assertSee('Mockup');
        $this->act($boss)->get(route('admin.sheet.door-cards.mockup'))->assertOk()->assertSee('Preview only')->assertSee('4002')->assertSee('Ada Guest');
    }

    public function test_the_mockup_lists_every_room_with_its_door_cards_and_result_and_changes_nothing(): void
    {
        $b = Building::create(['name' => 'Building One', 'code' => 'B1']);
        $ok = $this->room('101', $b);       // in house, card to the departure day
        $this->door($ok, 'd101', '101');
        $this->stay($ok, ['guest_name' => 'Okafor Guest', 'planned_departure' => '2026-12-18']);
        $this->card(11, 'd101', '2026-12-18 12:30:00');

        $soon = $this->room('102', $b);     // in house, card ends in a few hours but the guest stays on
        $this->door($soon, 'd102', '102');
        $this->stay($soon, ['guest_name' => 'Soon Guest', 'planned_departure' => '2026-12-17']);
        $this->card(12, 'd102', '2026-12-17 12:30:00');

        $short = $this->room('103', $b);    // card stops two days before the guest leaves
        $this->door($short, 'd103', '103');
        $this->stay($short, ['guest_name' => 'Short Guest', 'planned_departure' => '2026-12-20']);
        $this->card(13, 'd103', '2026-12-18 12:30:00');

        $ahead = $this->room('104', $b);    // arriving tomorrow, card already made
        $this->door($ahead, 'd104', '104');
        $this->stay($ahead, ['guest_name' => 'Ahead Guest', 'status' => 'reserved', 'arrival_date' => '2026-12-18', 'planned_departure' => '2026-12-21']);
        $this->card(14, 'd104', '2026-12-21 12:30:00', ['begin_at' => '2026-12-18 10:00:00']);

        $this->room('105', $b);             // no door matched
        Door::create(['door_id' => 'dx', 'door_name' => 'Gym', 'room_id' => null, 'mapped_by' => 'auto']);
        $this->card(15, 'dx', '2026-12-30 12:00:00');

        $m = app(DoorCardCheck::class)->mockup();
        $by = $m['rows']->keyBy(fn ($r) => $r['room']->number);
        $this->assertSame(['101', '102', '103', '104', '105'], $m['rows']->map(fn ($r) => $r['room']->number)->all());
        $this->assertSame('ok', $by['101']['verdict']);
        $this->assertFalse($by['101']['expiring']);
        $this->assertSame('ok', $by['102']['verdict']);
        $this->assertTrue($by['102']['expiring'], 'ends within 24 hours');
        $this->assertSame('check', $by['103']['verdict']);
        $this->assertSame(['ends_early'], $by['103']['findings']->pluck('code')->all());
        $this->assertSame('ready', $by['104']['verdict']);
        $this->assertSame('arriving', $by['104']['state']);
        $this->assertSame('no_door', $by['105']['verdict']);
        $this->assertSame(['Gym'], $m['unmatched']->map(fn ($u) => $u['door']->door_name)->all());
        $this->assertSame(['rooms' => 5, 'in_house' => 3, 'with_card' => 3, 'expiring' => 1, 'check' => 1, 'no_door' => 1, 'matched' => 4, 'suggested' => 0, 'confirmed' => 4], $m['counts']);

        // looking at it changes nothing
        $before = [DoorCard::count(), Door::count(), Stay::count(), ActivityLog::count(), json_encode(Door::orderBy('id')->get()->toArray()), json_encode(Stay::orderBy('id')->get()->toArray())];
        $boss = $this->user([], 'super_admin');
        $this->act($boss)->get(route('admin.sheet.door-cards.mockup'))
            ->assertOk()->assertSee('Okafor Guest')->assertSee('Soon Guest')->assertSee('Ahead Guest')->assertSee('Gym');
        // the List view and a room's detail are separate calls, and they change nothing either
        $this->act($boss)->get(route('admin.sheet.door-cards.mockup', ['part' => 'list']))
            ->assertOk()->assertSee('Card ends before the guest leaves')->assertSee('No BTLock door matched to this room')->assertSee('ends in 1 h 30 min');
        $this->act($boss)->get(route('admin.sheet.door-cards.mockup.room', $short))->assertOk()->assertSee('Card ends before the guest leaves');
        $after = [DoorCard::count(), Door::count(), Stay::count(), ActivityLog::count(), json_encode(Door::orderBy('id')->get()->toArray()), json_encode(Stay::orderBy('id')->get()->toArray())];
        $this->assertSame($before, $after);
    }

    public function test_a_card_that_stops_before_the_guest_leaves_is_flagged_by_the_day(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $this->stay($room);   // leaves 20/12

        $this->card(1, '004002', '2026-12-19 12:30:00');
        $f = app(DoorCardCheck::class)->run()['findings']->first();
        $this->assertSame('ends_early', $f['code']);
        $this->assertSame('warn', $f['level']);
        $this->assertStringContainsString('Ada Guest', $f['detail']);
        $this->assertStringContainsString('Sun 20/12', $f['detail']);
        $this->assertStringContainsString('22 h 30 min too early', $f['detail'], 'check-out 11:00 on the 20th against 12:30 on the 19th');

        // the longest card counts, and the same day as the departure is fine
        $this->card(2, '004002', '2026-12-20 12:30:00');
        $this->assertSame([], $this->codes());

        // no planned departure, nothing to compare with
        DoorCard::query()->delete();
        Stay::where('room_id', $room->id)->update(['planned_departure' => null]);
        $this->card(3, '004002', '2026-12-18 12:30:00');
        $this->assertSame([], $this->codes());
    }

    public function test_the_token_stays_for_whoever_made_it_until_they_have_copied_it_and_works_until_revoked(): void
    {
        $boss = $this->user([], 'super_admin');
        $res = $this->act($boss)->post(route('admin.sheet.door-cards.readers.store'), ['name' => 'Back office PC']);
        $res->assertRedirect(route('admin.sheet.door-cards.index', ['tab' => 'setup']));
        $token = session('door_token')['token'];
        $this->assertStringStartsWith('dc_', $token);
        $index = route('admin.sheet.door-cards.index');

        // A reload, or any other request in between (one page flash would be lost by it), does not lose the token: it stays on the page, with a Copy button
        $this->act($boss)->get($index)->assertSee($token)->assertSee('Copy token')->assertSee('I have copied it');
        $this->act($boss)->get($index, ['X-Requested-With' => 'XMLHttpRequest']);
        $this->act($boss)->get(route('admin.sheet.door-cards.index', ['tab' => 'setup']))->assertSee($token);
        $this->act($boss)->get($index)->assertSee($token);

        // ... only for the one who made it, and only for those who may set Door cards up
        $other = $this->user(['sheet.view', 'sheet.door_cards', 'sheet.door_cards_settings']);
        $this->act($other)->get($index)->assertDontSee($token);
        $look = $this->user(['sheet.view', 'sheet.door_cards']);
        $this->act($look)->post(route('admin.sheet.door-cards.readers.token-done'))->assertForbidden();

        // the database keeps only the fingerprint
        $made = DoorDevice::where('name', 'Back office PC')->firstOrFail();
        $this->assertSame(DoorDevice::hash($token), $made->token_hash);
        $this->assertSame(substr($token, -4), $made->token_hint);
        $this->assertStringNotContainsString($token, json_encode(\Illuminate\Support\Facades\DB::table('cs_door_devices')->get()));

        // "I have copied it" ends it, and so does time (30 minutes)
        $this->act($boss)->post(route('admin.sheet.door-cards.readers.token-done'))->assertRedirect(route('admin.sheet.door-cards.index', ['tab' => 'setup']));
        $this->act($boss)->get($index)->assertDontSee($token)->assertDontSee('I have copied it');
        $this->assertNull(DoorCards::heldToken($boss->id));
        DoorCards::holdToken($boss->id, 'Back office PC', $token);
        $this->assertSame($token, DoorCards::heldToken($boss->id)['token']);
        Carbon::setTestNow(now()->addMinutes(DoorCards::TOKEN_HOLD_MINUTES + 1));
        $this->assertNull(DoorCards::heldToken($boss->id));
        $this->act($boss)->get($index)->assertDontSee($token);
        Carbon::setTestNow('2026-12-17 10:00:00');

        $this->getJson('/api/door-cards/ping', ['Authorization' => 'Bearer ' . $token])->assertOk()->assertJson(['name' => 'Back office PC']);


        $this->act($boss)->post(route('admin.sheet.door-cards.readers.revoke', $made))->assertRedirect();
        $this->getJson('/api/door-cards/ping', ['Authorization' => 'Bearer ' . $token])->assertStatus(401);

        // History records who made and revoked it, and never the token
        $log = ActivityLog::where('route', 'admin.sheet.door-cards.readers.store')->latest('id')->firstOrFail();
        $this->assertSame($boss->id, $log->user_id);
        $this->assertStringNotContainsString($token, json_encode($log->toArray()));
        $this->assertSame('Revoked', explode(' ', ActivityLog::where('route', 'admin.sheet.door-cards.readers.revoke')->latest('id')->firstOrFail()->description)[0]);
    }

    public function test_a_door_matched_by_hand_stays_matched_and_the_rules_are_saved(): void
    {
        $boss = $this->user([], 'super_admin');
        $a = $this->room('216');
        $b = $this->room('222');
        $this->send($this->payload([], [['door_id' => '000216', 'door_name' => '216']]))->assertOk();
        $door = Door::where('door_id', '000216')->firstOrFail();
        $this->assertSame($a->id, $door->room_id);

        $this->act($boss)->put(route('admin.sheet.door-cards.doors.update', $door), ['room_id' => $b->id])->assertRedirect();
        $this->assertSame($b->id, $door->fresh()->room_id);
        $this->assertSame('manual', $door->fresh()->mapped_by);
        $this->send($this->payload([], [['door_id' => '000216', 'door_name' => '216']]))->assertOk();
        $this->assertSame($b->id, $door->fresh()->room_id, 'the automatic match does not undo what a person chose');

        $this->act($boss)->put(route('admin.sheet.door-cards.doors.update', $door), ['room_id' => null])->assertRedirect();
        $this->assertNull($door->fresh()->room_id);
        $this->send($this->payload([], [['door_id' => '000216', 'door_name' => '216']]))->assertOk();
        $this->assertNull($door->fresh()->room_id, 'cleared by hand stays cleared');

        $this->act($boss)->post(route('admin.sheet.door-cards.settings'), ['grace' => 45, 'silent' => 20, 'shared' => 'rec, desk'])->assertRedirect();
        $this->assertSame(45, \App\Services\Sheet\DoorCards::graceMinutes());
        $this->assertSame(20, \App\Services\Sheet\DoorCards::silentMinutes());
        $this->assertSame(['rec', 'desk'], \App\Services\Sheet\DoorCards::sharedIssuers());
        $this->act($boss)->post(route('admin.sheet.door-cards.settings'), ['grace' => 9999, 'silent' => 1])->assertSessionHasErrors(['grace', 'silent']);
    }

    // ---------------------------------------------------------------- the gate: Start integration, then Go live

    /** A hotel that has only made the reader: nothing started, nothing live. */
    private function freshHotel(): void
    {
        $this->device->forceFill(['started_at' => null, 'started_by' => null])->save();
        DoorCards::setLive(false, null);
    }

    public function test_nothing_is_accepted_from_a_reader_until_start_integration_is_pressed(): void
    {
        $this->freshHotel();
        $room = $this->room('4002');

        // ping still answers (so the setup screen can test the token) but says that nothing is started
        $this->getJson('/api/door-cards/ping', ['Authorization' => 'Bearer ' . $this->token])->assertOk()->assertJson(['ok' => true, 'started' => false]);

        $this->send($this->payload([$this->sent(1, '004002', '2026-12-26T12:30:00')], [['door_id' => '004002', 'door_name' => '4002']]))
            ->assertStatus(409)->assertJson(['ok' => false, 'error' => 'not_started']);
        $this->send(['state' => 'ok'])->assertStatus(409);   // even a bad payload gets the same answer, nothing is looked at
        $this->assertSame(0, DoorCard::count());
        $this->assertSame(0, Door::count());
        $this->assertSame(0, DoorCardEvent::count());
        $this->assertNull($this->device->fresh()->last_seen_at, 'a refused call does not count as the reader reporting');

        $boss = $this->user([], 'super_admin');
        $this->act($boss)->post(route('admin.sheet.door-cards.readers.start', $this->device))->assertRedirect();
        $this->assertTrue($this->device->fresh()->isStarted());
        $this->assertSame($boss->id, $this->device->fresh()->started_by);

        $this->getJson('/api/door-cards/ping', ['Authorization' => 'Bearer ' . $this->token])->assertJson(['started' => true]);
        $this->send($this->payload([$this->sent(1, '004002', '2026-12-26T12:30:00')], [['door_id' => '004002', 'door_name' => '4002']]))->assertOk()->assertJson(['received' => 1]);
        $this->assertSame(1, DoorCard::count());
        $this->assertSame($room->id, Door::where('door_id', '004002')->value('room_id'));
    }

    public function test_a_door_matched_by_its_name_is_only_a_suggestion_until_a_person_confirms_it(): void
    {
        $room = $this->room('4002');
        $this->send($this->payload([$this->sent(1, '004002', '2026-12-26T12:30:00')], [['door_id' => '004002', 'door_name' => '4002']]))->assertOk();
        $door = Door::where('door_id', '004002')->firstOrFail();
        $this->assertSame($room->id, $door->room_id);
        $this->assertNull($door->confirmed_at);
        $this->assertTrue($door->isSuggested());
        $this->assertFalse($door->isConfirmed());

        $this->stay($room, ['planned_departure' => '2026-12-20']);
        $this->assertNotContains('after_checkout', $this->codes());
        $this->assertContains('unmapped_door', $this->codes(), 'a suggested door is reported as not bound');
        $this->assertNotContains('past_departure', $this->codes(), 'a suggested door is not compared with the guest');

        $boss = $this->user([], 'super_admin');
        $this->act($boss)->post(route('admin.sheet.door-cards.doors.confirm', $door))->assertRedirect();
        $door->refresh();
        $this->assertTrue($door->isConfirmed());
        $this->assertSame($boss->id, $door->confirmed_by);
        $this->assertContains('past_departure', $this->codes(), 'once confirmed the card is compared with the guest');
        $this->assertNotContains('unmapped_door', $this->codes());

        // a sending again does not take the confirmation away
        $this->send($this->payload([], [['door_id' => '004002', 'door_name' => '4002']]))->assertOk();
        $this->assertTrue($door->fresh()->isConfirmed());
    }

    public function test_choosing_the_room_yourself_confirms_it_and_confirm_all_confirms_every_suggestion(): void
    {
        $a = $this->room('216');
        $b = $this->room('222');
        $this->room('300');
        $this->send($this->payload([], [['door_id' => 'd216', 'door_name' => '216'], ['door_id' => 'd222', 'door_name' => '222'], ['door_id' => 'd300', 'door_name' => '300'], ['door_id' => 'dgym', 'door_name' => 'Gym']]))->assertOk();
        $this->assertSame(3, Door::whereNotNull('room_id')->whereNull('confirmed_at')->count());

        $boss = $this->user([], 'super_admin');
        $this->act($boss)->put(route('admin.sheet.door-cards.doors.update', Door::where('door_id', 'd216')->first()), ['room_id' => $b->id])->assertRedirect();
        $this->assertTrue(Door::where('door_id', 'd216')->first()->isConfirmed());
        $this->assertSame($b->id, Door::where('door_id', 'd216')->value('room_id'));

        $this->assertSame(2, DoorCards::readiness()['suggested']);
        $this->act($boss)->post(route('admin.sheet.door-cards.doors.confirm-all'))->assertRedirect();
        $this->assertSame(0, DoorCards::readiness()['suggested']);
        $this->assertNull(Door::where('door_id', 'dgym')->value('confirmed_at'), 'a door with no room has nothing to confirm');
        $this->act($boss)->post(route('admin.sheet.door-cards.doors.confirm', Door::where('door_id', 'dgym')->first()))->assertRedirect();
        $this->assertNull(Door::where('door_id', 'dgym')->value('confirmed_at'));
    }

    public function test_go_live_is_refused_until_every_check_passes_and_staff_see_nothing_before_it(): void
    {
        $this->freshHotel();
        $boss = $this->user([], 'super_admin');
        $room = $this->room('4002');
        $this->stay($room, ['planned_departure' => '2026-12-26']);

        $ready = fn () => DoorCards::readiness();
        $this->assertFalse($ready()['ready']);
        $this->assertSame('made', DoorCards::stage());
        $this->act($boss)->post(route('admin.sheet.door-cards.live'), ['state' => 'on'])->assertRedirect();
        $this->assertFalse(DoorCards::isLive(), 'not started, nothing reported');

        $this->act($boss)->post(route('admin.sheet.door-cards.readers.start', $this->device))->assertRedirect();
        $this->assertSame('started', DoorCards::stage());
        $this->send($this->payload([$this->sent(1, '004002', '2026-12-26T12:30:00')], [['door_id' => '004002', 'door_name' => '4002']]))->assertOk();
        $this->assertSame('preview', DoorCards::stage());
        $this->assertSame(1, $ready()['suggested']);
        $this->act($boss)->post(route('admin.sheet.door-cards.live'), ['state' => 'on'])->assertRedirect();
        $this->assertFalse(DoorCards::isLive(), 'a suggested door is still to be checked');

        // the data is there but staff see nothing and the sheet counts nothing yet
        $this->card(2, '004002', '2026-12-29 12:30:00');
        $look = $this->user(['sheet.view', 'sheet.door_cards']);
        $this->assertSame(0, DoorCards::warningCount());
        $this->act($look)->get(route('admin.sheet.door-cards.index'))->assertOk()->assertSee('Before Door cards goes live')->assertDontSee('Card valid past departure')->assertDontSee('Live cards (');
        $this->act($look)->get(route('admin.sheet.stays.show', Stay::first()))->assertOk()->assertDontSee('Card issued');

        $this->act($boss)->post(route('admin.sheet.door-cards.doors.confirm-all'))->assertRedirect();
        $this->assertTrue($ready()['ready']);
        $this->act($boss)->post(route('admin.sheet.door-cards.live'), ['state' => 'on'])->assertRedirect();
        $this->assertTrue(DoorCards::isLive());
        $this->assertSame('live', DoorCards::stage());
        $this->assertGreaterThan(0, DoorCards::warningCount());
        $this->act($look)->get(route('admin.sheet.door-cards.index'))->assertOk()->assertSee('Card valid past departure')->assertDontSee('Before Door cards goes live');

        // and it can be taken offline again
        $this->act($boss)->post(route('admin.sheet.door-cards.live'), ['state' => 'off'])->assertRedirect();
        $this->assertFalse(DoorCards::isLive());
        $this->assertSame(0, DoorCards::warningCount());
        $this->act($boss)->post(route('admin.sheet.door-cards.live'), ['state' => 'maybe'])->assertSessionHasErrors('state');
    }

    public function test_a_revoked_reader_cannot_be_started_and_the_gate_routes_are_for_the_settings_permission(): void
    {
        $this->freshHotel();
        foreach (['readers.start', 'doors.confirm-all', 'doors.confirm', 'live'] as $r) {
            $this->assertSame(['sheet', 'door_cards_settings'], Permissions::forRoute('admin.sheet.door-cards.' . $r), $r);
        }
        $look = $this->user(['sheet.view', 'sheet.door_cards']);
        $this->act($look)->post(route('admin.sheet.door-cards.readers.start', $this->device))->assertForbidden();
        $this->act($look)->post(route('admin.sheet.door-cards.live'), ['state' => 'on'])->assertForbidden();
        $this->act($look)->post(route('admin.sheet.door-cards.doors.confirm-all'))->assertForbidden();
        $this->assertFalse($this->device->fresh()->isStarted());

        $set = $this->user(['sheet.door_cards', 'sheet.door_cards_settings']);
        $this->device->update(['revoked_at' => now()]);
        $this->act($set)->post(route('admin.sheet.door-cards.readers.start', $this->device))->assertRedirect();
        $this->assertFalse($this->device->fresh()->isStarted(), 'a revoked reader is not started');
    }

    public function test_the_setup_tab_offers_start_confirm_and_go_live_and_history_records_them(): void
    {
        $this->freshHotel();
        $this->room('4002');
        $boss = $this->user([], 'super_admin');
        $this->act($boss)->get(route('admin.sheet.door-cards.index', ['tab' => 'setup']))->assertOk()
            ->assertSee('Start integration')->assertSee('not started')->assertSee('Go live')->assertSee('id="golive"', false);

        $this->act($boss)->post(route('admin.sheet.door-cards.readers.start', $this->device))->assertRedirect();
        $this->send($this->payload([], [['door_id' => '004002', 'door_name' => '4002']]))->assertOk();
        $this->act($boss)->get(route('admin.sheet.door-cards.index', ['tab' => 'setup']))->assertOk()
            ->assertSee('Confirm this match')->assertSee('Confirm all 1 suggested')->assertSee('suggested by name, not checked');
        $this->act($boss)->post(route('admin.sheet.door-cards.doors.confirm-all'));
        $this->act($boss)->post(route('admin.sheet.door-cards.live'), ['state' => 'on']);

        $descriptions = ActivityLog::whereIn('route', ['admin.sheet.door-cards.readers.start', 'admin.sheet.door-cards.doors.confirm-all', 'admin.sheet.door-cards.live'])->orderBy('id')->pluck('description')->all();
        $this->assertCount(3, $descriptions);
        $this->assertStringStartsWith('Started the integration of', $descriptions[0]);
    }

    // ---------------------------------------------------------------- card history

    public function test_the_reader_records_what_happened_to_each_card_once(): void
    {
        $send = fn (array $card) => $this->send($this->payload([$card]))->assertOk();
        $card = $this->sent(7, '004002', '2026-12-18T12:30:00');
        $send($card);
        $this->assertSame(['issued'], DoorCardEvent::where('card_no', 7)->pluck('kind')->all());
        $e = DoorCardEvent::where('card_no', 7)->first();
        $this->assertSame('rec', $e->actor);
        $this->assertSame('2026-12-16 10:33:32', (string) $e->happened_at);
        $this->assertSame('004002', $e->door_id);

        $send($card);   // the same thing again says nothing new
        $this->assertSame(1, DoorCardEvent::where('card_no', 7)->count());

        $card['end_time'] = '2026-12-21T12:30:00';   // extended
        $send($card);
        $card['end_time'] = '2026-12-19T12:30:00';   // shortened
        $send($card);
        $card['door_id'] = '004003';   // moved to another door
        $send($card);
        $card['disabled_time'] = '2026-12-17T09:00:00'; $card['disabler_id'] = 'MIT';
        $send($card);
        $card['disabled_time'] = null; $card['disabler_id'] = null;
        $send($card);

        $this->assertSame(['issued', 'extended', 'shortened', 'moved', 'disabled', 'enabled'], DoorCardEvent::where('card_no', 7)->orderBy('id')->pluck('kind')->all());
        $ext = DoorCardEvent::where('kind', 'extended')->first();
        $this->assertSame('2026-12-18 12:30:00', $ext->from_value);
        $this->assertSame('2026-12-21 12:30:00', $ext->to_value);
        $this->assertNull($ext->actor, 'BTLock does not say who changed a card');
        $mv = DoorCardEvent::where('kind', 'moved')->first();
        $this->assertSame('004002', $mv->from_door_id);
        $this->assertSame('004003', $mv->door_id);
        $this->assertSame('MIT', DoorCardEvent::where('kind', 'disabled')->value('actor'));
        $this->assertNull(DoorCardEvent::where('kind', 'extended')->value('happened_at'), 'a change has no exact time, only when it was noticed');
    }

    public function test_a_card_written_again_is_one_event_and_a_card_seen_already_disabled_gets_both(): void
    {
        $this->send($this->payload([$this->sent(8, '004002', '2026-12-18T12:30:00')]))->assertOk();
        $again = $this->sent(8, '004003', '2026-12-30T12:30:00', ['issued_time' => '2026-12-17T08:00:00', 'issuer_id' => 'MIT']);
        $this->send($this->payload([$again]))->assertOk();
        $this->assertSame(['issued', 'reissued'], DoorCardEvent::where('card_no', 8)->orderBy('id')->pluck('kind')->all(), 'a new issue time covers its new door and end');
        $r = DoorCardEvent::where('kind', 'reissued')->first();
        $this->assertSame('MIT', $r->actor);
        $this->assertSame('004002', $r->from_door_id);

        $this->send($this->payload([$this->sent(9, '004002', '2026-12-18T12:30:00', ['disabled_time' => '2026-12-16T11:00:00', 'disabler_id' => 'MIT'])]))->assertOk();
        $this->assertSame(['issued', 'disabled'], DoorCardEvent::where('card_no', 9)->orderBy('id')->pluck('kind')->all());
    }

    public function test_the_history_says_who_made_a_card_for_which_guest_and_whether_it_was_added_later_or_ahead(): void
    {
        $room = $this->room('4002');
        $door = $this->door($room);
        $early = $this->stay($room, ['guest_name' => 'Early Guest', 'arrival_date' => '2026-12-10', 'planned_departure' => '2026-12-15', 'status' => 'checked_out', 'checked_out_on' => '2026-12-15']);
        $ahead = $this->stay($room, ['guest_name' => 'Ahead Guest', 'status' => 'reserved', 'arrival_date' => '2026-12-18', 'planned_departure' => '2026-12-22']);

        $this->card(1, '004002', '2026-12-12 12:30:00', ['issued_at' => '2026-12-10 14:00:00', 'begin_at' => '2026-12-10 14:00:00', 'issuer_id' => 'rec']);   // made on arrival day
        $this->card(2, '004002', '2026-12-20 12:30:00', ['issued_at' => '2026-12-13 09:30:00', 'begin_at' => '2026-12-13 09:30:00', 'issuer_id' => 'MIT']);   // a later day: added later
        $this->card(3, '004002', '2026-12-22 12:30:00', ['issued_at' => '2026-12-16 16:00:00', 'begin_at' => '2026-12-18 10:00:00', 'issuer_id' => 'rec']);   // two days before the next guest
        DoorCardEvent::create(['card_no' => 2, 'kind' => 'extended', 'door_id' => '004002', 'from_value' => '2026-12-14 12:30:00', 'to_value' => '2026-12-20 12:30:00', 'seen_at' => '2026-12-14 10:00:00']);

        $this->assertTrue(app(DoorCardCheck::class)->mockup()['rows']->first()['timeline']->isEmpty(), 'the grid carries no history');
        $row = app(DoorCardCheck::class)->mockupRoom($room)['row'];
        $tl = $row['timeline'];
        $this->assertSame([3, 2, 2, 1], $tl->pluck('card_no')->all(), 'newest first');

        $one = $tl->firstWhere('card_no', 1);
        $this->assertSame('Card issued', $one['label']);
        $this->assertSame('rec', $one['who']);
        $this->assertSame('Early Guest', $one['guest']);
        $this->assertFalse($one['late']);
        $this->assertFalse($one['ahead']);
        $this->assertTrue($one['exact']);

        $two = $tl->first(fn ($x) => $x['card_no'] === 2 && $x['kind'] === 'issued');
        $this->assertSame('MIT', $two['who']);
        $this->assertSame('Early Guest', $two['guest']);
        $this->assertTrue($two['late'], 'made three days after the guest arrived');

        $three = $tl->firstWhere('card_no', 3);
        $this->assertSame('Ahead Guest', $three['guest']);
        $this->assertTrue($three['ahead'], 'made before the guest arrived');
        $this->assertFalse($three['late']);

        $ext = $tl->firstWhere('kind', 'extended');
        $this->assertNull($ext['who']);
        $this->assertFalse($ext['exact'], 'only the day it was noticed');
        $this->assertSame('Early Guest', $ext['guest']);
    }

    // ---------------------------------------------------------------- the Mockup before and after Start

    public function test_before_start_the_mockup_lists_the_rooms_and_guests_with_empty_card_columns_and_invents_nothing(): void
    {
        $this->freshHotel();
        $b = Building::create(['name' => 'Building One', 'code' => 'B1']);
        $room = $this->room('101', $b);
        $this->stay($room, ['guest_name' => 'Okafor Guest']);
        // data that is in the table (from an earlier life of this copy) is not shown as if it were accepted
        Door::create(['door_id' => 'd101', 'door_name' => '101', 'room_id' => $room->id, 'mapped_by' => 'auto']);
        $this->card(11, 'd101', '2026-12-18 12:30:00');

        $m = app(DoorCardCheck::class)->mockup();
        $this->assertFalse($m['started']);
        $this->assertSame('made', $m['stage']);
        $this->assertSame('pending', $m['rows']->first()['verdict']);
        $this->assertSame([], $m['rows']->first()['findings']->all());
        $this->assertSame([], $m['rows']->first()['all_cards']->all(), 'cards in the table are not shown before the integration is started');
        $this->assertSame([], $m['rows']->first()['doors']->all());
        $this->assertSame([], $m['unmatched']->all());

        $boss = $this->user([], 'super_admin');
        $this->act($boss)->get(route('admin.sheet.door-cards.mockup'))->assertOk()
            ->assertSee('Integration not started')->assertSee('Okafor Guest')->assertSee('Not started')->assertDontSee('No card yet');
    }

    public function test_the_mockup_is_a_room_grid_with_filters_search_and_a_detail_drawer_per_room(): void
    {
        $b = Building::create(['name' => 'Building One', 'code' => 'B1']);
        $room = $this->room('101', $b);
        $this->door($room, 'd101', '101');
        $this->stay($room, ['guest_name' => 'Okafor Guest', 'planned_departure' => '2026-12-18']);
        $this->card(424242, 'd101', '2026-12-18 12:30:00', ['issuer_id' => 'rec', 'issued_at' => '2026-12-16 10:33:32']);
        $sug = $this->room('102', $b);
        Door::create(['door_id' => 'd102', 'door_name' => '102', 'room_id' => $sug->id, 'mapped_by' => 'auto']);

        $boss = $this->user([], 'super_admin');
        $html = $this->act($boss)->get(route('admin.sheet.door-cards.mockup'))->assertOk()
            ->assertSee('data-f="house"', false)->assertSee('data-f="check"', false)->assertSee('data-f="sugg"', false)
            ->assertSee('Find a room, guest or card number')
            ->assertSee('data-url="' . route('admin.sheet.door-cards.mockup.room', $room) . '"', false)
            ->getContent();
        $this->assertStringContainsString('data-q="', $html);
        $this->assertStringContainsString('424242', mb_strtolower(substr($html, strpos($html, 'data-room="' . $room->id . '"'), 600)), 'a live card number can be searched for in the grid');
        $this->assertSame(1, preg_match('/mk-tile v-ok/', $html), 'in house with a matching card');

        // the page is the light grid: a room's cards, history and result are not in it, they are fetched when the room is clicked
        $this->assertStringNotContainsString('id="mkt-', $html);
        $this->assertStringNotContainsString('Card history', $html);
        $this->assertStringNotContainsString('Issued by', $html);
        $this->assertStringNotContainsString('<template', $html);
        $this->assertStringNotContainsString('class="mk-row"', $html, 'the List view is not in the page either');
        $this->assertStringContainsString('id="mkListBody" data-url="' . route('admin.sheet.door-cards.mockup', ['part' => 'list']) . '"', $html);

        // the List rows come in one call the first time List is pressed: the same rooms, with their cards and result, and for the super admin only
        $rows = $this->act($boss)->get(route('admin.sheet.door-cards.mockup', ['part' => 'list']))->assertOk()
            ->assertSee('data-room="' . $room->id . '"', false)->assertSee('Okafor Guest')->assertSee('424242')->assertSee('class="mk-row"', false)
            ->assertDontSee('<html', false);
        $this->assertSame(2, substr_count($rows->getContent(), 'class="mk-row"'), 'one row per room');
        $all = $this->user(['sheet.view', 'sheet.door_cards', 'sheet.door_cards_settings']);
        $this->act($all)->get(route('admin.sheet.door-cards.mockup', ['part' => 'list']))->assertForbidden();
    }

    public function test_a_rooms_detail_is_one_small_call_and_only_the_super_admin_may_make_it(): void
    {
        $b = Building::create(['name' => 'Building One', 'code' => 'B1']);
        $room = $this->room('101', $b);
        $this->door($room, 'd101', '101');
        $this->stay($room, ['guest_name' => 'Okafor Guest', 'planned_departure' => '2026-12-18']);
        $this->card(424242, 'd101', '2026-12-18 12:30:00', ['issuer_id' => 'rec', 'issued_at' => '2026-12-16 10:33:32']);
        $sug = $this->room('102', $b);
        Door::create(['door_id' => 'd102', 'door_name' => '102', 'room_id' => $sug->id, 'mapped_by' => 'auto']);

        $url = route('admin.sheet.door-cards.mockup.room', $room);
        $boss = $this->user([], 'super_admin');
        $this->act($boss)->get($url)->assertOk()->assertSee('Room 101')->assertSee('Okafor Guest')->assertSee('424242')->assertSee('Issued by')->assertSee('Card history')->assertSee('rec');
        $this->act($boss)->get(route('admin.sheet.door-cards.mockup.room', $sug))->assertOk()->assertSee('suggested by name, not confirmed');

        // not for anyone else, whatever they may do with Door cards
        $all = $this->user(['sheet.view', 'sheet.door_cards', 'sheet.door_cards_settings', 'sheet.edit', 'sheet.create', 'sheet.delete', 'sheet.history', 'sheet.handover']);
        $this->act($all)->get($url)->assertForbidden();
        $this->act($all)->get(route('admin.sheet.door-cards.mockup.search', ['q' => '101']))->assertForbidden();
        $this->act($boss)->get(route('admin.sheet.door-cards.mockup.room', 999999999))->assertNotFound();
    }

    public function test_a_rooms_cards_and_history_come_a_few_at_a_time(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $this->stay($room);
        $perPage = \App\Http\Controllers\Admin\Sheet\DoorCardController::ROOM_CARDS_PAGE;
        $hp = \App\Http\Controllers\Admin\Sheet\DoorCardController::ROOM_HISTORY_PAGE;
        $n = $hp + 3;   // more cards than one page of cards, and more history lines than one page of history (one line per card made)
        for ($i = 1; $i <= $n; $i++) {
            $this->card(1000 + $i, '004002', \Illuminate\Support\Carbon::parse('2026-12-20 12:30:00')->addDays($i)->format('Y-m-d H:i:s'), ['issued_at' => \Illuminate\Support\Carbon::parse('2026-12-01 09:00:00')->addHours($i)->format('Y-m-d H:i:s')]);
        }
        $boss = $this->user([], 'super_admin');
        $more = fn (string $part, int $offset) => str_replace('&amp;', '&', 'data-mk-more="' . route('admin.sheet.door-cards.mockup.room', ['room' => $room->id, 'part' => $part, 'offset' => $offset]) . '"');
        $url = fn (string $part, int $offset) => route('admin.sheet.door-cards.mockup.room', ['room' => $room->id, 'part' => $part, 'offset' => $offset]);

        $first = $this->act($boss)->get(route('admin.sheet.door-cards.mockup.room', $room))->assertOk()->assertSee('Room 4002')->assertSee('Cards (' . $n . ' live)', false);
        $html = str_replace('&amp;', '&', $first->getContent());
        $this->assertSame($perPage, substr_count($html, 'class="mk-d-no"'), 'the first call carries one page of cards');
        $this->assertStringContainsString($more('cards', $perPage), $html);
        $this->assertSame($hp, substr_count($html, 'class="mk-tl '), 'and one page of history');
        $this->assertStringContainsString($more('history', $hp), $html);

        $next = $this->act($boss)->get($url('cards', $perPage))->assertOk();
        $this->assertSame($perPage, substr_count($next->getContent(), 'class="mk-d-no"'), 'the next call is the next page of cards and nothing else');
        $next->assertDontSee('Room 4002')->assertDontSee('Card history');
        $this->assertStringContainsString($more('cards', 2 * $perPage), str_replace('&amp;', '&', $next->getContent()));

        $last = $this->act($boss)->get($url('cards', 2 * $perPage))->assertOk();
        $this->assertSame($n - 2 * $perPage, substr_count($last->getContent(), 'class="mk-d-no"'));
        $last->assertDontSee('data-mk-more', false);

        $page2 = $this->act($boss)->get($url('history', $hp))->assertOk();
        $this->assertSame($n - $hp, substr_count($page2->getContent(), 'class="mk-tl '));
        $page2->assertDontSee('data-mk-more', false)->assertDontSee('Room 4002');
    }

    public function test_the_mockup_search_finds_rooms_by_number_guest_door_and_any_card_number_even_an_ended_one(): void
    {
        $a = $this->room('101');
        $b = $this->room('202');
        $this->door($a, 'd101', '101');
        $this->door($b, 'd202', 'North 202');
        $this->stay($a, ['guest_name' => 'Okafor Guest']);
        $this->card(555111, 'd101', '2026-12-01 12:30:00');   // ended long ago: not in the grid, but findable
        $boss = $this->user([], 'super_admin');
        $find = fn (string $q) => $this->act($boss)->getJson(route('admin.sheet.door-cards.mockup.search', ['q' => $q]))->assertOk()->json('rooms');

        $this->assertSame([$a->id], $find('okafor'));
        $this->assertSame([$a->id], $find('555111'), 'an ended card number');
        $this->assertSame([$a->id], $find('5551'), 'the start of a card number');
        $this->assertSame([$b->id], $find('north'));
        $this->assertSame([$b->id], $find('202'));
        $this->assertSame([], $find('zzzz'));
        $this->assertSame([], $find('o'), 'one letter is not searched');
        $this->assertSame([], $find('%'), 'wildcards are taken as plain text');

        // before the integration is started nothing from BTLock is searched
        $this->freshHotel();
        $this->assertSame([], $find('555111'));
        $this->assertSame([$a->id], $find('okafor'));
    }

    public function test_the_mockup_grid_makes_the_same_number_of_queries_however_many_rooms_and_cards_there_are(): void
    {
        $boss = $this->user([], 'super_admin');
        $b = Building::create(['name' => 'Building One', 'code' => 'B1']);
        $count = function () use ($boss) {
            \Illuminate\Support\Facades\DB::flushQueryLog();
            \Illuminate\Support\Facades\DB::enableQueryLog();
            $this->act($boss)->get(route('admin.sheet.door-cards.mockup'))->assertOk();
            $n = count(\Illuminate\Support\Facades\DB::getQueryLog());
            \Illuminate\Support\Facades\DB::disableQueryLog();

            return $n;
        };
        $make = function (int $from, int $to) use ($b) {
            for ($i = $from; $i <= $to; $i++) {
                $room = $this->room((string) (100 + $i), $b);
                $this->door($room, 'd' . $i, (string) (100 + $i));
                $this->stay($room, ['guest_name' => 'Guest ' . $i]);
                $this->card(5000 + $i, 'd' . $i, '2026-12-20 12:30:00');
            }
            \App\Services\Sheet\ChangeFeed::flush();   // the live-updates log of these set-up writes is written now, not inside the page being counted
        };
        $make(1, 3);
        $count();           // the first page of a process reads its settings; only the warm page is compared
        $few = $count();
        $make(4, 30);
        $many = $count();
        $this->assertSame($few, $many, 'rooms, doors and cards are read in bulk, not one query each');
    }

    // ---------------------------------------------------------------- "Card issued" on the Daily Sheet

    public function test_the_stay_panel_shows_card_issued_only_when_live_and_for_people_who_may_see_door_cards(): void
    {
        $room = $this->room('4002');
        $stay = $this->stay($room, ['guest_name' => 'Zed Traveller']);
        $this->door($room);
        $this->card(850732408, '004002', '2026-12-26 12:30:00', ['issuer_id' => 'Maria', 'issued_at' => '2026-12-16 10:33:32']);

        $look = $this->user(['sheet.view', 'sheet.door_cards']);
        $plain = $this->user(['sheet.view']);
        $boss = $this->user([], 'super_admin');

        // the panel itself carries only the button; the details are fetched when it is pressed
        $this->act($look)->get(route('admin.sheet.stays.show', $stay))->assertOk()
            ->assertSee('Card issued')->assertSee(route('admin.sheet.stays.key-cards', $stay))->assertDontSee('850732408')->assertDontSee('Maria');
        $this->act($look)->get(route('admin.sheet.stays.key-cards', $stay))->assertOk()
            ->assertSee('850732408')->assertSee('Maria')->assertSee('Wed 16/12/2026 10:33')->assertSee('Live');
        $this->act($boss)->get(route('admin.sheet.stays.show', $stay))->assertOk()->assertSee('Card issued');
        $this->act($boss)->get(route('admin.sheet.stays.key-cards', $stay))->assertOk()->assertSee('850732408');
        $this->act($plain)->get(route('admin.sheet.stays.show', $stay))->assertOk()->assertDontSee('Card issued');
        $this->act($plain)->get(route('admin.sheet.stays.key-cards', $stay))->assertForbidden();

        DoorCards::setLive(false, null);
        $this->act($look)->get(route('admin.sheet.stays.show', $stay))->assertOk()->assertDontSee('Card issued');
        $this->act($look)->get(route('admin.sheet.stays.key-cards', $stay))->assertOk()->assertDontSee('850732408');
        DoorCards::setLive(true, null);

        // a door that is only a suggestion is not shown as the room's card
        Door::where('door_id', '004002')->update(['confirmed_at' => null]);
        $this->act($look)->get(route('admin.sheet.stays.key-cards', $stay))->assertOk()->assertDontSee('850732408');
    }

    public function test_card_issued_says_so_when_there_is_no_card_and_lists_disabled_and_ended_ones_with_their_state(): void
    {
        $room = $this->room('4002');
        $stay = $this->stay($room);
        $this->door($room);
        $this->card(1, '004002', '2026-12-14 12:30:00', ['issued_at' => '2026-12-09 09:00:00']);   // ended, issued before the guest came
        $this->card(2, '004002', '2026-12-26 12:30:00', ['disabled_at' => '2026-12-16 15:00:00', 'disabler_id' => 'MIT']);
        $look = $this->user(['sheet.view', 'sheet.door_cards']);

        $r = app(DoorCardHistory::class)->cardsForStay($stay);
        $this->assertSame(['Disabled', 'Ended'], $r['cards']->map(fn ($c) => $c['status'])->sort()->values()->all());
        $this->act($look)->get(route('admin.sheet.stays.key-cards', $stay))->assertOk()->assertSee('Disabled')->assertSee('MIT');

        DoorCard::query()->delete();
        $this->act($look)->get(route('admin.sheet.stays.key-cards', $stay))->assertOk()->assertSee('BTLock has no card for this room since the guest arrived');

        // a room with no confirmed door at all has nothing to show
        $none = $this->stay($this->room('500'));
        $this->assertNull(app(DoorCardHistory::class)->cardsForStay($none));
        $this->act($look)->get(route('admin.sheet.stays.key-cards', $none))->assertOk()->assertSee('No BTLock door of this room has been confirmed yet');
    }

    public function test_a_card_with_no_operator_name_says_the_issuer_is_unknown_and_why_instead_of_inventing_one(): void
    {
        $room = $this->room('4002');
        $stay = $this->stay($room);
        $this->door($room);
        $this->card(77, '004002', '2026-12-26 12:30:00', ['issuer_id' => null, 'issued_at' => null]);
        $look = $this->user(['sheet.view', 'sheet.door_cards']);
        $boss = $this->user([], 'super_admin');

        $this->act($look)->get(route('admin.sheet.stays.key-cards', $stay))->assertOk()
            ->assertSee('Card 77')->assertSee('time not recorded')->assertSee('unknown')->assertSee('BTLock stored no operator name with this card');
        $this->act($boss)->get(route('admin.sheet.door-cards.mockup.room', $room))->assertOk()
            ->assertSee('Issued by')->assertSee('unknown')->assertSee('BTLock stored no operator name with this card');
    }

    public function test_the_daily_sheet_chips_come_from_one_call_for_the_whole_page_and_only_when_live(): void
    {
        $a = $this->room('101');
        $b = $this->room('102');
        $c = $this->room('103');
        $d = $this->room('104');
        foreach ([$a, $b, $c] as $i => $room) {
            $this->door($room, 'd' . $room->number, $room->number);
        }
        $one = $this->stay($a, ['guest_name' => 'One']);
        $two = $this->stay($b, ['guest_name' => 'Two']);
        $three = $this->stay($c, ['guest_name' => 'Three']);    // door but no card
        $four = $this->stay($d, ['guest_name' => 'Four']);      // no door
        $this->card(1, 'd101', '2026-12-26 12:30:00', ['issuer_id' => 'Maria', 'issued_at' => '2026-12-16 10:33:32']);
        $this->card(2, 'd102', '2026-12-20 12:30:00', ['issuer_id' => 'MIT', 'issued_at' => '2026-12-12 15:00:00']);
        $this->card(3, 'd102', '2026-12-26 12:30:00', ['issuer_id' => 'rec', 'issued_at' => '2026-12-15 08:00:00']);   // two live cards for room 102

        $look = $this->user(['sheet.view', 'sheet.door_cards']);
        $ids = implode(',', [$one->id, $two->id, $three->id, $four->id]);
        $res = $this->act($look)->getJson(route('admin.sheet.door-cards.stay-cards', ['stays' => $ids]))->assertOk()->json();

        $this->assertSame([(string) $one->id, (string) $two->id, (string) $three->id], array_map('strval', array_keys($res)), 'a stay with no confirmed door is left out');
        $this->assertSame(1, $res[$one->id]['n']);
        $this->assertSame(1, $res[$one->id]['card']);
        $this->assertSame('Live', $res[$one->id]['status']);
        $this->assertSame('16/12 10:33', $res[$one->id]['short']);
        $this->assertSame('Maria', $res[$one->id]['by']);
        $this->assertStringContainsString('issued Wed 16/12 10:33 by Maria', $res[$one->id]['title']);
        $this->assertSame(2, $res[$two->id]['n']);
        $this->assertSame(3, $res[$two->id]['card'], 'the card made last is the one to look at when both are live');
        $this->assertSame(0, $res[$three->id]['n'], 'in the house, door confirmed, no card');

        // one call however many stays: the number of queries is the same for one stay as for all four
        $queries = function (array $ids) {
            $stays = Stay::whereIn('id', $ids)->get();
            \Illuminate\Support\Facades\DB::flushQueryLog();
            \Illuminate\Support\Facades\DB::enableQueryLog();
            app(DoorCardHistory::class)->summaryForStays($stays);
            $n = count(\Illuminate\Support\Facades\DB::getQueryLog());
            \Illuminate\Support\Facades\DB::disableQueryLog();

            return $n;
        };
        $this->assertSame($queries([$one->id]), $queries([$one->id, $two->id, $three->id, $four->id]));
        $this->assertLessThanOrEqual(3, $queries([$one->id, $two->id, $three->id, $four->id]));

        // not for people without Door cards, and nothing before it is live
        $this->act($this->user(['sheet.view']))->getJson(route('admin.sheet.door-cards.stay-cards', ['stays' => $ids]))->assertForbidden();
        DoorCards::setLive(false, null);
        $this->assertSame([], $this->act($look)->getJson(route('admin.sheet.door-cards.stay-cards', ['stays' => $ids]))->assertOk()->json());
        DoorCards::setLive(true, null);

        // the sheet puts a placeholder under the room number only when live and for the permission, then the page fetches them
        $this->act($look)->get(route('admin.sheet.index'))->assertOk()->assertSee('<div data-key-stay="' . $one->id . '"></div>', false)->assertSee(str_replace('/', '\/', route('admin.sheet.door-cards.stay-cards')), false);
        $this->act($this->user(['sheet.view']))->get(route('admin.sheet.index'))->assertOk()->assertDontSee('<div data-key-stay="', false);
        DoorCards::setLive(false, null);
        $this->act($look)->get(route('admin.sheet.index'))->assertOk()->assertDontSee('<div data-key-stay="', false);
    }

    // ---------------------------------------------------------------- the program people install, and the connection it makes

    public function test_the_reader_program_is_a_zip_download_for_whoever_sets_door_cards_up_only(): void
    {
        $setup = $this->user(['sheet.view', 'sheet.door_cards', 'sheet.door_cards_settings']);
        $look = $this->user(['sheet.view', 'sheet.door_cards']);
        $boss = $this->user([], 'super_admin');
        $url = route('admin.sheet.door-cards.download');

        $res = $this->act($setup)->get($url)->assertOk()->assertHeader('content-type', 'application/zip');
        $this->assertStringContainsString('DoorCardsReader.zip', (string) $res->headers->get('content-disposition'));
        $this->act($boss)->get($url)->assertOk();
        $this->act($look)->get($url)->assertForbidden();
        $this->act($this->user(['sheet.view']))->get($url)->assertForbidden();

        // what the zip holds: the program and the install steps, nothing from this system
        $path = DoorCards::readerPackage();
        $this->assertNotNull($path, 'the built zip is committed under resources/door-cards (tools/doorcards-reader/package.cmd makes it)');
        $this->assertSame('PK', substr((string) file_get_contents($path, false, null, 0, 2), 0, 2));
        if (class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($path) === true);
            $names = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $names[] = $zip->getNameIndex($i);
            }
            sort($names);
            $this->assertSame(['DoorCardsReader.exe', 'INSTALL.txt'], $names);
            $this->assertSame('MZ', substr($zip->getFromName('DoorCardsReader.exe'), 0, 2), 'a Windows program');
            $this->assertStringContainsString('Start integration', $zip->getFromName('INSTALL.txt'));
            $zip->close();
        }

        // the button is on the Daily Sheet for the person who sets up, and in step 1 of Set up; not for people who only look
        // (with a reader already connected, as here, the button shrinks to its icon: the label shows only while nothing is connected)
        $this->act($setup)->get(route('admin.sheet.index'))->assertOk()->assertSee($url)->assertSee('aria-label="Download the Door cards reader"', false)->assertDontSee('Download reader <', false);
        DoorDevice::whereKey($this->device->id)->update(['started_at' => null]);
        $this->act($setup)->get(route('admin.sheet.index'))->assertOk()->assertSee($url)->assertSee('Download reader');
        DoorDevice::whereKey($this->device->id)->update(['started_at' => now()]);
        $this->act($boss)->get(route('admin.sheet.index'))->assertOk()->assertSee($url);
        $this->act($look)->get(route('admin.sheet.index'))->assertOk()->assertDontSee($url);
        $this->act($setup)->get(route('admin.sheet.door-cards.index', ['tab' => 'setup']))->assertOk()->assertSee($url)->assertSee('INSTALL.txt');
    }

    public function test_the_connection_pill_says_live_or_offline_once_a_reader_is_connected_and_staff_see_none_of_it_before_go_live(): void
    {
        $setup = $this->user(['sheet.view', 'sheet.door_cards', 'sheet.door_cards_settings']);
        $look = $this->user(['sheet.view', 'sheet.door_cards']);
        $plain = $this->user(['sheet.view']);
        $set = fn (array $a) => DoorDevice::whereKey($this->device->id)->update($a);

        // nothing is connected until Start integration was pressed (and a revoked reader is no connection)
        $set(['started_at' => null]);
        $this->assertNull(DoorCards::connection());
        $set(['started_at' => now(), 'revoked_at' => now()]);
        $this->assertNull(DoorCards::connection());
        $set(['revoked_at' => null]);

        $this->assertSame(['waiting', 'Waiting', 'blue'], array_values(array_intersect_key(DoorCards::connection(), array_flip(['state', 'label', 'tone']))), 'started, no word yet');

        // reporting, but nobody has pressed Go live: only the person who sets it up sees "Connected"
        DoorCards::setLive(false, null);
        $set(['last_seen_at' => now()->subMinutes(2), 'last_state' => 'ok']);
        $c = DoorCards::connection();
        $this->assertSame(['connected', 'Connected', 'blue', false], [$c['state'], $c['label'], $c['tone'], $c['live']]);
        $this->assertNull(DoorCards::connectionFor($look));
        $this->assertSame('connected', DoorCards::connectionFor($setup)['state']);
        $this->assertNull($this->act($look)->getJson(route('admin.sheet.door-cards.status'))->assertOk()->json('connection'));
        $this->assertSame('Connected', $this->act($setup)->getJson(route('admin.sheet.door-cards.status'))->assertOk()->json('connection.label'));
        $this->act($setup)->get(route('admin.sheet.index'))->assertOk()->assertSee('<b>Connected</b>', false);
        $this->act($look)->get(route('admin.sheet.index'))->assertOk()->assertDontSee('<b>Connected</b>', false)->assertDontSee('<b>Live</b>', false);

        // live: everyone who sees Door cards sees Live
        DoorCards::setLive(true, null);
        $c = DoorCards::connectionFor($look);
        $this->assertSame(['live', 'Live', 'green'], [$c['state'], $c['label'], $c['tone']]);
        $this->assertStringContainsString('Door cards are live', $c['title']);
        $this->act($look)->get(route('admin.sheet.index'))->assertOk()->assertSee('<b>Live</b>', false);
        $this->assertSame('Live', $this->act($look)->getJson(route('admin.sheet.door-cards.status'))->json('connection.label'));
        $this->act($plain)->getJson(route('admin.sheet.door-cards.status'))->assertForbidden();
        $this->act($plain)->get(route('admin.sheet.index'))->assertOk()->assertDontSee('<b>Live</b>', false);

        // the reader reports but cannot read BTLock
        $set(['last_state' => 'error', 'last_error' => 'locked by another program']);
        $this->assertSame(['error', 'Error', 'amber'], array_values(array_intersect_key(DoorCards::connectionFor($look), array_flip(['state', 'label', 'tone']))));

        // the PC went quiet for longer than the silent time (10 minutes unless the settings say otherwise)
        $set(['last_state' => 'ok', 'last_seen_at' => now()->subMinutes(DoorCards::silentMinutes() + 5)]);
        $c = DoorCards::connectionFor($look);
        $this->assertSame(['offline', 'Offline', 'red'], [$c['state'], $c['label'], $c['tone']]);
        $this->assertStringContainsString('Is the front-desk PC on?', $c['title']);
        $this->act($look)->get(route('admin.sheet.index'))->assertOk()->assertSee('<b>Offline</b>', false);

        // just inside the silent time it is still live
        $set(['last_seen_at' => now()->subMinutes(DoorCards::silentMinutes() - 1)]);
        $this->assertSame('live', DoorCards::connectionFor($look)['state']);
    }

    // ---------------------------------------------------------------- master cards: the cards that are not tied to one room

    /** A card straight into the table, with no door unless one is given (a master, staff or floor card). */
    private function loose(int $no, ?string $door = null, array $over = []): DoorCard
    {
        return DoorCard::create($over + ['card_no' => $no, 'card_type' => 'S', 'door_id' => $door, 'begin_at' => '2026-12-01 08:00:00', 'end_at' => '2027-12-01 08:00:00', 'issuer_id' => 'MIT',
            'issued_at' => '2026-12-01 08:05:00', 'first_seen_at' => now(), 'last_seen_at' => now()]);
    }

    private function masterIds(): array
    {
        return DoorCard::master()->orderBy('card_no')->pluck('card_no')->map(fn ($n) => (int) $n)->all();
    }

    private function notMasterIds(): array
    {
        return DoorCard::notMaster()->orderBy('card_no')->pluck('card_no')->map(fn ($n) => (int) $n)->all();
    }

    public function test_the_door_lists_a_card_carries_are_kept_and_count_the_doors_it_opens(): void
    {
        $doors = [['door_id' => '004002', 'door_name' => '4002'], ['door_id' => '004003', 'door_name' => '4003'], ['door_id' => '005001', 'door_name' => 'Cafe']];
        $cards = [
            $this->sent(1, '004002', '2026-12-26T12:30:00'),                                                                         // an ordinary card, no lists (an older reader)
            $this->sent(2, '004002', '2026-12-26T12:30:00', ['inner_doors' => '004002', 'common_doors' => null]),                      // names its own door again: still one door
            $this->sent(3, '004002', '2026-12-26T12:30:00', ['inner_doors' => '004003', 'common_doors' => '005001']),                  // its own door and two more
            $this->sent(4, 'x', '2026-12-26T12:30:00', ['door_id' => null, 'inner_doors' => '004002,004003,004004']),                  // no door of its own, two known doors (004004 is not one)
            $this->sent(5, '004002', '2026-12-26T12:30:00', ['inner_doors' => 'Unable to open']),                                       // a list that names no door we know counts for nothing
            $this->sent(6, '004002', '2026-12-26T12:30:00', ['inner_doors' => '004003004003005001']),                                   // ids run together with no separator are found too
        ];
        $this->send($this->payload($cards, $doors))->assertOk()->assertJson(['received' => 6, 'changed' => 6]);

        $this->assertSame([1 => 1, 2 => 1, 3 => 3, 4 => 2, 5 => 1, 6 => 3], DoorCard::orderBy('card_no')->pluck('door_count', 'card_no')->map(fn ($n) => (int) $n)->all());
        $this->assertSame(['004003', '005001'], [DoorCard::where('card_no', 3)->value('inner_doors'), DoorCard::where('card_no', 3)->value('common_doors')]);
        $this->assertNull(DoorCard::where('card_no', 4)->value('door_id'));
        $this->assertNull(DoorCard::where('card_no', 1)->value('inner_doors'));

        $this->send($this->payload($cards, $doors))->assertOk()->assertJson(['received' => 6, 'changed' => 0]);

        // a list is BTLock's own 60 characters at most; the reader never sends more than the column, a longer one is refused outright
        $this->send($this->payload([$this->sent(7, '004002', '2026-12-26T12:30:00', ['inner_doors' => str_repeat('1', 201)])], $doors))->assertStatus(422);
        $this->send($this->payload([$this->sent(7, '004002', '2026-12-26T12:30:00', ['inner_doors' => str_repeat('1', 100)])], $doors))->assertOk();
        $this->assertSame(60, strlen((string) DoorCard::where('card_no', 7)->value('inner_doors')));
    }

    public function test_which_cards_are_master_cards_follows_the_door_the_lists_and_the_card_type_settings(): void
    {
        $room = $this->room('4002');
        $this->door($room);                                              // 004002: a room door
        Door::create(['door_id' => 'dgym', 'door_name' => 'Gym']);       // a door that belongs to no room
        $this->card(1, '004002', '2026-12-20 12:30:00');                 // an ordinary guest card
        $this->loose(2);                                                 // type S, no door of its own
        $this->card(3, '004002', '2026-12-20 12:30:00', ['door_count' => 2]);   // opens two doors
        $this->card(4, 'dgym', '2026-12-20 12:30:00');                   // its door belongs to no room
        $this->card(5, '004002', '2026-12-20 12:30:00', ['card_type' => 'M']);  // type M on a room door
        $this->loose(6, null, ['card_type' => null]);                    // no door, no type
        $this->card(7, '004002', '2026-12-20 12:30:00', ['card_type' => null]); // no type, but an ordinary room door

        // automatic, live: no door of its own, several doors, or a door with no room
        $this->assertSame([2, 3, 4, 6], $this->masterIds());
        $this->assertSame([1, 5, 7], $this->notMasterIds());

        // G = room card, M = master card
        DoorCards::setCardTypeModes(['M' => 'master', 'G' => 'room']);
        $this->assertSame([2, 5, 6], $this->masterIds(), 'type M is master whatever it opens; type G is never master, whatever it opens');
        $this->assertSame([1, 3, 4, 7], $this->notMasterIds());

        // a card with no type can be set too (stored as an empty type), and null-type cards must not drop out of either list
        DoorCards::setCardTypeModes(['' => 'master']);
        $this->assertSame([2, 3, 4, 6, 7], $this->masterIds());
        $this->assertSame([1, 5], $this->notMasterIds());
        $all = DoorCard::orderBy('card_no')->pluck('card_no')->map(fn ($n) => (int) $n)->all();
        $this->assertSame($all, collect($this->masterIds())->merge($this->notMasterIds())->sort()->values()->all(), 'every card is exactly one of the two');

        // before Go live every door still waits for its room, so "its door belongs to no room" does not apply yet
        DoorCards::setCardTypeModes([]);
        DoorCards::setLive(false, null);
        $this->assertSame([2, 3, 6], $this->masterIds());
        $this->assertSame([1, 4, 5, 7], $this->notMasterIds());
        DoorCards::setLive(true, null);

        // the reasons, in words
        $roomDoorIds = Door::whereNotNull('room_id')->pluck('door_id')->all();
        $why = fn (int $no) => DoorCard::where('card_no', $no)->first()->masterReasons($roomDoorIds);
        $this->assertSame([], $why(1));
        $this->assertSame(['No door of its own'], $why(2));
        $this->assertSame(['Opens 2 doors'], $why(3));
        $this->assertSame(['Its door belongs to no room'], $why(4));
        DoorCards::setCardTypeModes(['M' => 'master', '' => 'master']);
        $this->assertSame(['Card type M is set as a master card'], $why(5));
        $this->assertSame(['Card type (none) is set as a master card'], $why(6));

        // the settings round-trip: automatic is not stored, unknown values are dropped, numbers-only types keep their text
        DoorCards::setCardTypeModes(['0' => 'master', '12' => 'room', 'A' => 'auto', 'B' => 'bogus']);
        $this->assertSame(['0' => 'master', '12' => 'room'], DoorCards::cardTypeModes());
        DoorCards::setCardTypeModes([]);
        $this->assertSame([], DoorCards::cardTypeModes());
    }

    public function test_master_cards_take_no_part_in_the_room_comparison(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $this->stay($room);
        $this->card(1, '004002', '2026-12-20 12:30:00');
        $this->loose(2, null, ['issuer_id' => 'rec']);                 // a staff card with no door, made under the shared login
        $this->card(3, '004002', '2026-12-20 12:30:00', ['card_type' => 'M']);   // not a guest card: a master card made for this door
        Setting::set('doorcards_shared_issuers', 'rec', 'sheet');
        DoorCards::setCardTypeModes(['M' => 'master']);

        $res = app(DoorCardCheck::class)->run();
        $this->assertSame([1], $res['cards']->map(fn ($r) => $r['card']->card_no)->map(fn ($n) => (int) $n)->all(), 'the Live cards tab lists guest cards only');
        $this->assertSame(1, $res['counts']['live']);
        $this->assertSame([], $res['findings']->where('code', '!=', 'shared_issuer')->pluck('code')->all());
        $note = $res['findings']->firstWhere('code', 'shared_issuer');
        $this->assertStringContainsString('1 live card issued', $note['title'], 'only the guest card counts under the shared login');

        // the Mockup's room shows the room's own card, not the master card made for its door
        $m = app(DoorCardCheck::class)->mockup();
        $row = $m['rows']->first(fn ($r) => $r['room']->id === $room->id);
        $this->assertSame([1], $row['cards']->pluck('card_no')->map(fn ($n) => (int) $n)->all());
        $d = app(DoorCardCheck::class)->mockupRoom($room);
        $this->assertSame([1], $d['row']['all_cards']->pluck('card_no')->map(fn ($n) => (int) $n)->all());
    }

    public function test_the_master_cards_tab_has_its_own_opt_in_permission(): void
    {
        $this->loose(2);
        $look = $this->user(['sheet.view', 'sheet.door_cards']);
        $master = $this->user(['sheet.view', 'sheet.door_cards', 'sheet.door_cards_master']);
        $setup = $this->user(['sheet.view', 'sheet.door_cards', 'sheet.door_cards_settings']);
        $boss = $this->user([], 'super_admin');
        $url = route('admin.sheet.door-cards.master');

        $this->act($look)->getJson($url)->assertForbidden();
        $this->act($setup)->getJson($url)->assertForbidden();            // setting Door cards up does not include looking at the master cards
        $this->assertSame(1, $this->act($master)->getJson($url)->assertOk()->json('total'));
        $this->assertSame(1, $this->act($boss)->getJson($url)->assertOk()->json('total'));

        $this->act($look)->get(route('admin.sheet.door-cards.index'))->assertOk()->assertDontSee('tab=master', false);
        $this->act($look)->get(route('admin.sheet.door-cards.index', ['tab' => 'master']))->assertOk()->assertDontSee('Master cards (')->assertDontSee('id="dcMasterBody"', false);   // asked for by hand: it falls back to the first tab
        $this->act($master)->get(route('admin.sheet.door-cards.index'))->assertOk()->assertSee('tab=master', false);
        $this->act($master)->get(route('admin.sheet.door-cards.index', ['tab' => 'master']))->assertOk()->assertSee('Master cards (1)');
        $this->act($boss)->get(route('admin.sheet.door-cards.index', ['tab' => 'master']))->assertOk()->assertSee('Master cards (1)');

        // before Go live only the people who set Door cards up may look (to choose the card types)
        DoorCards::setLive(false, null);
        $this->assertSame(0, $this->act($master)->getJson($url)->assertOk()->json('total'));
        $this->act($master)->get(route('admin.sheet.door-cards.index'))->assertOk()->assertDontSee('tab=master', false);
        $this->act($master)->get(route('admin.sheet.door-cards.index', ['tab' => 'master']))->assertOk()->assertDontSee('Master cards (');
        $both = $this->user(['sheet.view', 'sheet.door_cards', 'sheet.door_cards_master', 'sheet.door_cards_settings']);
        $this->assertSame(1, $this->act($both)->getJson($url)->assertOk()->json('total'));
        $this->act($both)->get(route('admin.sheet.door-cards.index', ['tab' => 'master']))->assertOk()->assertSee('Master cards (1)');

        // an opt-in extra: nobody has it until it is ticked
        $this->assertArrayHasKey('door_cards_master', Permissions::EXTRAS['sheet']);
        $this->assertFalse($this->user(['sheet.view', 'sheet.door_cards', 'sheet.door_cards_settings'])->hasPermission('sheet', 'door_cards_master'), 'not granted by any other permission');
    }

    public function test_the_master_cards_tab_loads_a_page_at_a_time_with_states_and_search(): void
    {
        $boss = $this->user([], 'super_admin');
        Door::create(['door_id' => 'dgym', 'door_name' => 'Gym']);
        for ($i = 1; $i <= 43; $i++) {
            $this->loose(1000 + $i, null, ['issued_at' => sprintf('2026-12-10 08:%02d:00', $i)]);          // 43 live ones, newest last made first in the list
        }
        $this->loose(2001, null, ['end_at' => '2026-12-15 12:00:00']);                                      // ended
        $this->loose(2002, null, ['disabled_at' => '2026-12-16 09:00:00', 'disabler_id' => 'zed']);         // switched off
        $this->loose(2003, null, ['end_at' => null, 'card_type' => 'FLOOR']);                               // no end time
        $this->loose(2004, 'dgym', ['issuer_id' => 'frontdesk']);                                           // on a door with no room
        $url = route('admin.sheet.door-cards.master');
        $get = fn (array $q) => $this->act($boss)->getJson($url . '?' . http_build_query($q))->assertOk()->json();

        $live = $get([]);
        $this->assertSame(45, $live['total'], '43 + the one with no end time + the one on the Gym door');
        $this->assertSame(40, substr_count($live['html'], 'data-card='));
        $this->assertSame(5, $live['left']);
        $more = $get(['offset' => 40]);
        $this->assertSame(5, substr_count($more['html'], 'data-card='));
        $this->assertSame(0, $more['left']);

        $this->assertSame(1, $get(['state' => 'ended'])['total']);
        $this->assertSame(1, $get(['state' => 'disabled'])['total']);
        $this->assertSame(47, $get(['state' => 'all'])['total']);
        $this->assertSame(45, $get(['state' => 'nonsense'])['total'], 'an unknown state means live');

        $this->assertSame(1, $get(['state' => 'all', 'q' => '2001'])['total']);
        $this->assertSame(1, $get(['state' => 'all', 'q' => 'zed'])['total'], 'by the login that switched it off');
        $this->assertSame(1, $get(['state' => 'all', 'q' => 'Gym'])['total'], 'by door name');
        $this->assertSame(1, $get(['state' => 'all', 'q' => 'frontdesk'])['total'], 'by the login that made it');
        $this->assertSame(1, $get(['state' => 'all', 'q' => 'FLOOR'])['total'], 'by type');

        $one = $get(['state' => 'all', 'q' => '2003'])['html'];
        $this->assertStringContainsString('Live · no end time', $one);
        $this->assertStringContainsString('No door of its own', $one);
        $this->assertStringContainsString('type FLOOR', $one);
        $this->assertStringContainsString('Its door belongs to no room', $get(['q' => '2004'])['html']);
        $this->assertStringContainsString('Disabled', $get(['state' => 'disabled'])['html']);
        $this->assertStringContainsString('zed', $get(['state' => 'disabled'])['html']);
        $this->assertStringContainsString('Ended', $get(['state' => 'ended'])['html']);

        // the tab's chips carry the counts
        $this->act($boss)->get(route('admin.sheet.door-cards.index', ['tab' => 'master']))->assertOk()->assertSee('data-state="ended"', false)->assertSee('Master cards (45)');
    }

    public function test_the_card_types_are_set_up_on_the_set_up_tab(): void
    {
        $setup = $this->user(['sheet.view', 'sheet.door_cards', 'sheet.door_cards_settings']);
        $only = $this->user(['sheet.view', 'sheet.door_cards', 'sheet.door_cards_master']);
        $this->card(1, '004002', '2026-12-20 12:30:00');
        $this->card(2, '004002', '2026-12-20 12:30:00');
        $this->loose(3);
        $this->loose(4, null, ['card_type' => null]);
        $this->card(5, '004002', '2026-12-20 12:30:00', ['door_count' => 3, 'card_type' => 'S']);

        $res = $this->act($setup)->get(route('admin.sheet.door-cards.index', ['tab' => 'setup']))->assertOk()->assertSee('Card types')->assertSee('(no type)');
        $types = DoorCards::cardTypesSeen()->keyBy('type');
        $this->assertSame(['', 'G', 'S'], $types->keys()->all());
        $this->assertSame(['cards' => 2, 'live' => 2, 'no_door' => 0, 'several' => 0, 'mode' => 'auto'], collect($types['G'])->only(['cards', 'live', 'no_door', 'several', 'mode'])->all());
        $this->assertSame(['cards' => 2, 'live' => 2, 'no_door' => 1, 'several' => 1, 'mode' => 'auto'], collect($types['S'])->only(['cards', 'live', 'no_door', 'several', 'mode'])->all());
        $this->assertSame(1, $types['']['cards']);

        $form = fn (array $types, array $modes) => ['types' => $types, 'modes' => $modes];
        $url = route('admin.sheet.door-cards.card-types');
        $this->act($only)->post($url, $form(['G'], ['room']))->assertForbidden();
        $this->act($setup)->post($url, $form(['G', 'S', ''], ['room', 'master', 'auto']))->assertRedirect();
        $this->assertSame(['G' => 'room', 'S' => 'master'], DoorCards::cardTypesSeen()->mapWithKeys(fn ($t) => [$t['type'] => $t['mode']])->reject(fn ($m) => $m === 'auto')->all());
        $this->assertSame([3, 4, 5], $this->masterIds(), 'S is master now (and 4, with no type and no door, still is by the automatic rule)');

        // the page shows what is chosen, and a type that is set but no longer seen is still listed so it can be changed back
        $this->act($setup)->get(route('admin.sheet.door-cards.index', ['tab' => 'setup']))->assertOk()->assertSee('value="master" selected', false);
        DoorCard::where('card_type', 'S')->delete();
        $this->assertContains('S', DoorCards::cardTypesSeen()->pluck('type')->all());

        $this->act($setup)->post($url, $form(['G'], ['bogus']))->assertSessionHasErrors('modes.0');
        $this->act($setup)->post($url, $form(['G', 'S'], ['auto', 'auto']))->assertRedirect();
        $this->assertSame([], DoorCards::cardTypeModes(), 'automatic is the default and is not stored');
    }

    public function test_the_master_cards_tab_ends_with_the_recent_changes_to_master_cards_only(): void
    {
        $boss = $this->user([], 'super_admin');
        $room = $this->room('4002');
        $this->door($room);
        $this->loose(2);
        $this->card(1, '004002', '2026-12-20 12:30:00');
        $now = now();
        DoorCardEvent::create(['card_no' => 2, 'kind' => 'issued', 'actor' => 'MIT', 'happened_at' => '2026-12-01 08:05:00', 'to_value' => '2027-12-01 08:00:00', 'seen_at' => $now]);
        DoorCardEvent::create(['card_no' => 2, 'kind' => 'extended', 'from_value' => '2027-12-01 08:00:00', 'to_value' => '2028-12-01 08:00:00', 'seen_at' => $now]);
        DoorCardEvent::create(['card_no' => 1, 'kind' => 'issued', 'actor' => 'GUESTDESK', 'happened_at' => '2026-12-16 10:33:00', 'to_value' => '2026-12-20 12:30:00', 'seen_at' => $now]);

        $page = $this->act($boss)->get(route('admin.sheet.door-cards.index', ['tab' => 'master']))->assertOk();
        $page->assertSee('Recent changes to master cards')->assertSee('Card issued')->assertSee('Card extended')->assertSee('MIT');
        $page->assertDontSee('GUESTDESK');
    }

    // ---------------------------------------------------------------- the Door cards page loads its lists a page at a time

    public function test_the_live_cards_tab_loads_its_rows_forty_at_a_time_and_searches_on_the_server(): void
    {
        $per = \App\Http\Controllers\Admin\Sheet\DoorCardController::CARDS_PAGE;
        $room = $this->room('4002');
        $this->door($room);
        $this->stay($room, ['guest_name' => 'Zed Traveller']);
        for ($i = 1; $i <= $per + 5; $i++) {
            $this->card(2000 + $i, '004002', '2026-12-20 12:30:00');
        }
        $look = $this->user(['sheet.view', 'sheet.door_cards']);

        // the tab itself carries no rows, only where to fetch them
        $page = $this->act($look)->get(route('admin.sheet.door-cards.index', ['tab' => 'cards']))->assertOk()
            ->assertSee('Live cards (' . ($per + 5) . ')', false)->assertSee('id="dcCardsBody"', false)->assertSee(route('admin.sheet.door-cards.cards'));
        $this->assertStringNotContainsString('<tr data-card=', $page->getContent());

        $one = $this->act($look)->getJson(route('admin.sheet.door-cards.cards'))->assertOk()->json();
        $this->assertSame($per, substr_count($one['html'], '<tr data-card='));
        $this->assertSame($per, $one['shown']);
        $this->assertSame($per + 5, $one['total']);
        $this->assertSame(5, $one['left']);
        $this->assertStringContainsString('Zed Traveller', $one['html']);

        $two = $this->act($look)->getJson(route('admin.sheet.door-cards.cards', ['offset' => $per]))->assertOk()->json();
        $this->assertSame(5, substr_count($two['html'], '<tr data-card='));
        $this->assertSame(0, $two['left']);

        $hit = $this->act($look)->getJson(route('admin.sheet.door-cards.cards', ['q' => '2003']))->assertOk()->json();
        $this->assertSame(1, $hit['total']);
        $this->assertStringContainsString('2003', $hit['html']);
        $this->assertSame(0, $this->act($look)->getJson(route('admin.sheet.door-cards.cards', ['q' => 'nobody']))->json('total'));
        $this->assertSame($per + 5, $this->act($look)->getJson(route('admin.sheet.door-cards.cards', ['q' => 'zed']))->json('total'), 'by guest');

        // for the Door cards permission only, and nothing before it is live
        $this->act($this->user(['sheet.view']))->getJson(route('admin.sheet.door-cards.cards'))->assertForbidden();
        DoorCards::setLive(false, null);
        $this->assertSame(0, $this->act($look)->getJson(route('admin.sheet.door-cards.cards'))->assertOk()->json('total'));
    }

    // ---------------------------------------------------------------- the Live cards tab: room grid by default, the table one press away

    public function test_the_live_cards_tab_opens_on_the_room_grid_and_the_table_is_one_press_away(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $this->stay($room, ['guest_name' => 'Zed Traveller']);
        $this->card(850732408, '004002', '2026-12-26 12:30:00');
        $look = $this->user(['sheet.view', 'sheet.door_cards']);
        $gridUrl = route('admin.sheet.door-cards.grid');

        // no ?view: the grid, and the browser's remembered choice may still change it (the script reads localStorage)
        $html = $this->act($look)->get(route('admin.sheet.door-cards.index', ['tab' => 'cards']))->assertOk()
            ->assertSee('Live cards (1)', false)->assertSee('Room, guest or card number')
            ->assertSee('Card made ahead / no card yet')->assertSee('door match not confirmed')->assertSee('a card ends within 24 h')
            ->getContent();
        $this->assertStringContainsString('id="dcLive" data-view="grid" data-explicit="0" data-grid-url="' . $gridUrl . '"', $html);
        $this->assertStringContainsString('data-v="grid" class="on"', $html);
        $this->assertStringContainsString('id="dcTableView" class="mk-hide"', $html, 'the table is there but hidden, and fetches nothing until it is shown');
        $this->assertStringContainsString('id="dcCardsBody" data-url="' . route('admin.sheet.door-cards.cards') . '"', $html);
        $this->assertStringContainsString("bellevie.doorcards.view", $html, 'the choice is kept in this browser');
        // nothing about a room or a card is in the page: both views are fetched
        foreach (['Zed Traveller', '850732408', 'class="mk-tile', '<tr data-card='] as $leak) {
            $this->assertStringNotContainsString($leak, $html);
        }

        // ?view=table opens the table; anything else is the grid
        $table = $this->act($look)->get(route('admin.sheet.door-cards.index', ['tab' => 'cards', 'view' => 'table']))->assertOk()->getContent();
        $this->assertStringContainsString('data-view="table" data-explicit="1"', $table);
        $this->assertStringContainsString('id="dcGridView" class="mk-hide"', $table);
        $this->assertStringContainsString('data-v="table" class="on"', $table);
        $this->assertStringContainsString('data-view="grid" data-explicit="1"', $this->act($look)->get(route('admin.sheet.door-cards.index', ['tab' => 'cards', 'view' => 'grid']))->getContent());
        $this->assertStringContainsString('data-view="grid" data-explicit="0"', $this->act($look)->get(route('admin.sheet.door-cards.index', ['tab' => 'cards', 'view' => 'nonsense']))->getContent());

        // the other tabs do not carry the grid at all
        $this->act($look)->get(route('admin.sheet.door-cards.index'))->assertOk()->assertDontSee('id="dcLive"', false)->assertDontSee('dcGridView', false);

        // before Go live there is no Live cards tab content, only the "not live yet" card
        DoorCards::setLive(false, null);
        $this->act($look)->get(route('admin.sheet.door-cards.index', ['tab' => 'cards']))->assertOk()->assertDontSee('id="dcLive"', false);
    }

    public function test_the_room_grid_comes_a_slice_of_rooms_at_a_time_grouped_by_building_with_the_mockups_tiles(): void
    {
        $per = \App\Http\Controllers\Admin\Sheet\DoorCardController::GRID_PAGE;
        $a = Building::create(['name' => 'Building A', 'code' => 'BA']);
        $b = Building::create(['name' => 'Building B', 'code' => 'BB']);

        $ok = $this->room('101', $a);       // in house, card to the departure day, issued by MIT
        $this->door($ok, 'd101', '101');
        $this->stay($ok, ['guest_name' => 'Okafor Guest', 'planned_departure' => '2026-12-18']);
        $this->card(424242, 'd101', '2026-12-18 12:30:00', ['issuer_id' => 'MIT']);
        $soon = $this->room('102', $a);     // card ends in a few hours: the hourglass
        $this->door($soon, 'd102', '102');
        $this->stay($soon, ['guest_name' => 'Soon Guest', 'planned_departure' => '2026-12-17']);
        $this->card(12, 'd102', '2026-12-17 12:30:00');
        $short = $this->room('103', $a);    // card stops two days before the guest leaves: check
        $this->door($short, 'd103', '103');
        $this->stay($short, ['guest_name' => 'Short Guest', 'planned_departure' => '2026-12-20']);
        $this->card(13, 'd103', '2026-12-18 12:30:00');
        $gone = $this->room('104', $a);     // the guest has left
        $this->door($gone, 'd104', '104');
        $this->stay($gone, ['guest_name' => 'Gone Guest', 'status' => 'checked_out', 'checked_out_on' => '2026-12-16', 'checked_out_at' => '2026-12-16 09:00:00']);
        $sug = $this->room('105', $a);      // door matched by name only
        Door::create(['door_id' => 'd105', 'door_name' => '105', 'room_id' => $sug->id, 'mapped_by' => 'auto']);
        $this->room('106', $a);             // no door
        Door::create(['door_id' => 'dgym', 'door_name' => 'Gym', 'room_id' => null, 'mapped_by' => 'auto']);
        $this->card(15, 'dgym', '2026-12-30 12:00:00');
        for ($i = 1; $i <= $per; $i++) {    // building B fills the rest of the first slice and spills over into the second
            $this->room('B' . $i, $b);
        }
        $look = $this->user(['sheet.view', 'sheet.door_cards']);

        $one = $this->act($look)->getJson(route('admin.sheet.door-cards.grid'))->assertOk()->json();
        $this->assertSame($per + 6, $one['total']);
        $this->assertSame($per, $one['shown']);
        $this->assertSame(6, $one['left']);
        $this->assertSame(['Building A', 'Building B'], array_column($one['sections'], 'name'), 'by building, in the Mockup order');
        [$secA, $secB] = $one['sections'];
        $this->assertSame([6, 3], [$secA['rooms'], $secA['in_house']], 'the heading counts the whole building, not the slice');
        $this->assertSame([$per, 0], [$secB['rooms'], $secB['in_house']]);
        $this->assertSame(6, substr_count($secA['html'], '<button type="button" class="mk-tile'));
        $this->assertSame($per - 6, substr_count($secB['html'], '<button type="button" class="mk-tile'));
        $this->assertStringContainsString('Gym', $one['unmatched']);

        // the Mockup's tiles: colour = verdict, the card count, the warning, the hourglass, the purple question mark, "left: name", "Empty"
        $html = $secA['html'];
        $this->assertStringContainsString('class="mk-tile v-ok" data-room="' . $ok->id . '" data-url="' . route('admin.sheet.door-cards.room', $ok) . '"', $html);
        $this->assertStringContainsString('class="mk-tile v-check" data-room="' . $short->id . '"', $html);
        $this->assertSame(1, substr_count($html, 'class="badge-t"'), 'only the card that ends within 24 hours');
        $this->assertSame(1, substr_count($html, 'class="badge-q"'), 'only the door nobody confirmed');
        $this->assertStringContainsString('bi-exclamation-triangle-fill', $html);
        $this->assertStringContainsString('left: Gone Guest', $html);
        $this->assertStringContainsString('v-no_door', $html);
        $this->assertStringContainsString('>Empty<', $html);
        // what the table's search covers is in each tile's search text: room, guest, door, card number, the BTLock login that made it
        $this->assertSame(1, preg_match('/data-room="' . $ok->id . '"[^>]*data-q="([^"]*)"/s', $html, $q));
        foreach (['ba · 101', 'okafor guest', '424242', 'mit'] as $needle) {
            $this->assertStringContainsString($needle, $q[1]);
        }
        // and a room's cards, history and result are not in the grid
        foreach (['Issued by', 'Card history', 'mk-d-card'] as $leak) {
            $this->assertStringNotContainsString($leak, $html);
        }

        $two = $this->act($look)->getJson(route('admin.sheet.door-cards.grid', ['offset' => $per]))->assertOk()->json();
        $this->assertSame($per + 6, $two['shown']);
        $this->assertSame(0, $two['left']);
        $this->assertSame(['Building B'], array_column($two['sections'], 'name'));
        $this->assertSame($per, $two['sections'][0]['rooms'], 'still the whole building');
        $this->assertSame(6, substr_count($two['sections'][0]['html'], '<button type="button" class="mk-tile'));
        $this->assertSame('', $two['unmatched'], 'the doors without a room come with the first slice only');

        // for the Door cards permission only, and nothing before it is live
        $this->act($this->user(['sheet.view']))->getJson(route('admin.sheet.door-cards.grid'))->assertForbidden();
        DoorCards::setLive(false, null);
        $this->assertSame(0, $this->act($look)->getJson(route('admin.sheet.door-cards.grid'))->assertOk()->json('total'));
    }

    public function test_the_room_grid_makes_the_same_number_of_queries_however_many_rooms_and_cards_there_are(): void
    {
        $look = $this->user(['sheet.view', 'sheet.door_cards']);
        $b = Building::create(['name' => 'Building One', 'code' => 'B1']);
        $count = function () use ($look) {
            \Illuminate\Support\Facades\DB::flushQueryLog();
            \Illuminate\Support\Facades\DB::enableQueryLog();
            $this->act($look)->getJson(route('admin.sheet.door-cards.grid'))->assertOk();
            $n = count(\Illuminate\Support\Facades\DB::getQueryLog());
            \Illuminate\Support\Facades\DB::disableQueryLog();

            return $n;
        };
        $make = function (int $from, int $to) use ($b) {
            for ($i = $from; $i <= $to; $i++) {
                $room = $this->room((string) (100 + $i), $b);
                $this->door($room, 'd' . $i, (string) (100 + $i));
                $this->stay($room, ['guest_name' => 'Guest ' . $i]);
                $this->card(5000 + $i, 'd' . $i, '2026-12-20 12:30:00');
            }
            \App\Services\Sheet\ChangeFeed::flush();   // the live-updates log of these set-up writes is written now, not inside the page being counted
        };
        $make(1, 3);
        $count();           // the first call of a process reads its settings; only the warm call is compared
        $few = $count();
        $make(4, 30);
        $many = $count();
        $this->assertSame($few, $many, 'rooms, doors, cards and guests are read in bulk, not one query each');
    }

    public function test_a_room_in_the_grid_opens_the_mockups_drawer_for_anyone_who_may_see_door_cards(): void
    {
        Setting::set('doorcards_shared_issuers', 'rec', 'sheet');
        $room = $this->room('4002');
        $this->door($room);
        $this->stay($room, ['guest_name' => 'Okafor Guest']);
        $perPage = \App\Http\Controllers\Admin\Sheet\DoorCardController::ROOM_CARDS_PAGE;
        for ($i = 1; $i <= $perPage + 2; $i++) {
            $this->card(3000 + $i, '004002', \Illuminate\Support\Carbon::parse('2026-12-20 12:30:00')->addDays($i)->format('Y-m-d H:i:s'));
        }
        $look = $this->user(['sheet.view', 'sheet.door_cards']);
        $url = route('admin.sheet.door-cards.room', $room);

        $html = $this->act($look)->get($url)->assertOk()
            ->assertSee('Room 4002')->assertSee('Okafor Guest')->assertSee('door 4002')->assertSee('Cards (' . ($perPage + 2) . ' live)', false)
            ->assertSee('Issued by')->assertSee('Valid')->assertSee('Shared login')->assertSee('Result')->assertSee('Card history')->getContent();
        $this->assertSame($perPage, substr_count($html, 'class="mk-d-no"'));
        // "Show more" in this drawer asks this route again, not the super admin's Mockup route
        $html = str_replace('&amp;', '&', $html);
        $this->assertStringContainsString('data-mk-more="' . route('admin.sheet.door-cards.room', ['room' => $room->id, 'part' => 'cards', 'offset' => $perPage]) . '"', $html);
        $this->assertStringNotContainsString('mockup', $html);
        $next = $this->act($look)->get(route('admin.sheet.door-cards.room', ['room' => $room->id, 'part' => 'cards', 'offset' => $perPage]))->assertOk();
        $this->assertSame(2, substr_count($next->getContent(), 'class="mk-d-no"'));
        $next->assertDontSee('Room 4002')->assertDontSee('data-mk-more', false);

        // it looks only: no Mockup for this person, nothing without the permission, nothing before it is live, no such room
        $this->act($look)->get(route('admin.sheet.door-cards.mockup.room', $room))->assertForbidden();
        $this->act($this->user(['sheet.view']))->get($url)->assertForbidden();
        $this->act($look)->get(route('admin.sheet.door-cards.room', 999999999))->assertNotFound();
        DoorCards::setLive(false, null);
        $this->act($look)->get($url)->assertNotFound();
    }

    // ---------------------------------------------------------------- one finding per reason, and several cards for one stay

    public function test_cards_that_break_the_same_rule_for_the_same_person_are_one_finding(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $stay = $this->stay($room);   // leaves 20/12, so no card may work after 12:30 that day

        $this->card(1, '004002', '2026-12-26 12:30:00');
        $this->card(2, '004002', '2026-12-27 12:30:00');
        $this->card(3, '004002', '2026-12-28 12:30:00');

        $res = app(DoorCardCheck::class)->run();
        $this->assertSame(['past_departure'], $res['findings']->pluck('code')->all(), 'three cards, one reason, one guest: one flag');
        $this->assertSame(1, $res['counts']['warn']);
        $f = $res['findings']->first();
        $this->assertSame($stay->id, $f['stay']->id);
        $this->assertSame('3 cards end after the guest leaves', $f['title']);
        $this->assertCount(3, $f['cards']);
        foreach ([1, 2, 3] as $no) {
            $this->assertStringContainsStringIgnoringCase("card {$no} ", $f['detail'], 'every card is named');
        }
        $this->assertStringContainsString('Ada Guest is due to leave Sun 20/12', $f['detail']);
        $this->assertStringContainsString('made Wed 16/12', $f['detail'], 'when each card was made, to tell a guest\'s own card from a leftover');
        foreach ($res['cards'] as $row) {
            $this->assertSame(['past_departure'], $row['flags'], 'the cards table still marks each card');
        }

        // a second room is its own finding; a single card keeps its short wording
        $other = $this->room('4003');
        $this->door($other, '004003', '4003');
        $this->stay($other, ['guest_name' => 'Bea Guest']);
        $this->card(4, '004003', '2026-12-26 12:30:00');
        $res = app(DoorCardCheck::class)->run();
        $this->assertSame(2, $res['counts']['warn']);
        $this->assertStringContainsString('Card 4 ends', $res['findings']->firstWhere('guest', 'Bea Guest')['detail']);
    }

    public function test_cards_still_open_after_check_out_or_in_an_empty_room_are_one_finding_each(): void
    {
        $gone = $this->room('4002');
        $this->door($gone);
        $this->stay($gone, ['status' => 'checked_out', 'checked_out_on' => '2026-12-15', 'planned_departure' => '2026-12-15']);
        $this->card(1, '004002', '2026-12-19 12:30:00', ['issued_at' => '2026-12-12 09:00:00']);
        $this->card(2, '004002', '2026-12-20 12:30:00', ['issued_at' => '2026-12-12 09:00:00']);

        $empty = $this->room('4003');
        $this->door($empty, '004003', '4003');
        $this->card(3, '004003', '2026-12-20 12:30:00');
        $this->card(4, '004003', '2026-12-21 12:30:00');

        $res = app(DoorCardCheck::class)->run();
        $this->assertEqualsCanonicalizing(['after_checkout', 'no_guest'], $res['findings']->pluck('code')->all());
        $this->assertSame(2, $res['counts']['warn']);
        $this->assertSame('2 cards still open the room after check-out', $res['findings']->firstWhere('code', 'after_checkout')['title']);
        $this->assertSame('2 live cards, nobody in the room', $res['findings']->firstWhere('code', 'no_guest')['title']);
        $this->assertCount(2, $res['findings']->firstWhere('code', 'no_guest')['cards']);
    }

    public function test_a_second_card_made_on_another_day_while_the_first_still_runs_is_a_note_not_a_warning(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $stay = $this->stay($room);   // arrived 10/12, leaves 20/12

        // two keys made together (a couple) are one occasion
        $this->card(1, '004002', '2026-12-20 12:30:00', ['issued_at' => '2026-12-16 10:33:32']);
        $this->card(2, '004002', '2026-12-20 12:30:00', ['issued_at' => '2026-12-16 15:00:00']);
        // made for the next guest, not working yet: not this guest's
        $this->card(5, '004002', '2026-12-20 12:30:00', ['issued_at' => '2026-12-17 08:00:00', 'begin_at' => '2026-12-18 14:00:00']);
        $this->assertNotContains('extra_cards', $this->codes());

        // a new card on another day, the old one left running
        $this->card(3, '004002', '2026-12-20 12:30:00', ['issued_at' => '2026-12-17 08:00:00']);
        // and one that was made long before this guest came
        $this->card(4, '004002', '2026-12-20 12:30:00', ['issued_at' => '2026-12-01 09:00:00']);

        $res = app(DoorCardCheck::class)->run();
        $f = $res['findings']->firstWhere('code', 'extra_cards');
        $this->assertNotNull($f);
        $this->assertSame('note', $f['level']);
        $this->assertSame(0, $res['counts']['warn'], 'only a note: a lost key is a good reason for a new card');
        $this->assertSame('3 cards made on 2 different days', $f['title']);
        $this->assertSame($stay->id, $f['stay']->id);
        $this->assertEqualsCanonicalizing([1, 2, 3], $f['cards']->pluck('card_no')->all());
        $this->assertStringContainsString('extend a card', $f['detail']);
        foreach ($res['cards'] as $row) {
            $this->assertSame(in_array($row['card']->card_no, [1, 2, 3], true), in_array('extra_cards', $row['flags'], true), 'card ' . $row['card']->card_no);
        }
        $this->assertSame(['Several cards'], [\App\Http\Controllers\Admin\Sheet\DoorCardController::FLAG_LABELS['extra_cards']]);
    }

    public function test_cards_made_for_a_guest_before_a_room_move_count_as_the_same_guests_cards(): void
    {
        $old = $this->room('4002');
        $this->door($old);
        $new = $this->room('4003');
        $this->door($new, '004003', '4003');
        $stay = $this->stay($new);   // now in 4003, was in 4002 before
        \App\Models\Sheet\StayMove::create(['stay_id' => $stay->id, 'from_room_id' => $old->id, 'to_room_id' => $new->id, 'from_label' => 'Room 4002', 'to_label' => 'Room 4003', 'moved_on' => '2026-12-17', 'reason' => 'Aircon', 'user_id' => null]);

        $this->card(1, '004002', '2026-12-20 12:30:00', ['issued_at' => '2026-12-14 10:00:00']);   // the first room's card, still live
        $this->card(2, '004003', '2026-12-20 12:30:00', ['issued_at' => '2026-12-17 09:00:00']);   // a new card for the new room

        $f = app(DoorCardCheck::class)->run()['findings']->firstWhere('code', 'extra_cards');
        $this->assertNotNull($f, 'BTLock can give a card to another room, so a second card for the move was not needed');
        $this->assertSame('4003', $f['room']->number);
        $this->assertEqualsCanonicalizing([1, 2], $f['cards']->pluck('card_no')->all());
    }

    public function test_the_room_and_the_guest_on_needs_attention_open_the_daily_sheet_for_whoever_may_see_it(): void
    {
        $room = $this->room('4002');
        $this->door($room);
        $stay = $this->stay($room);
        $this->card(1, '004002', '2026-12-26 12:30:00');
        $empty = $this->room('4003');
        $this->door($empty, '004003', '4003');
        $this->card(2, '004003', '2026-12-20 12:30:00');

        $sheet = $this->user(['sheet.view', 'sheet.door_cards']);
        $page = $this->act($sheet)->get(route('admin.sheet.door-cards.index'))->assertOk();
        $page->assertSee('href="' . route('admin.sheet.index', ['open' => $stay->id]) . '"', false);
        $page->assertSee('href="' . route('admin.sheet.index') . '#room-' . $empty->id . '"', false);   // no guest: the room's row
        $page->assertSee('Checked in Thu 10/12', false);
        $page->assertSee('due out Sun 20/12', false);

        // Door cards without the Daily Sheet: the same words, no links to a page they cannot open
        $only = $this->user(['sheet.door_cards']);
        $page = $this->act($only)->get(route('admin.sheet.door-cards.index'))->assertOk();
        $page->assertSee('Ada Guest');
        $page->assertSee('due out Sun 20/12', false);
        $page->assertDontSee('?open=' . $stay->id, false);
        $page->assertDontSee('#room-' . $empty->id, false);
    }

    public function test_the_set_up_doors_table_does_not_repeat_the_room_list_in_every_row(): void
    {
        $rooms = [];
        foreach (['201', '202', '203', '204', '205', '206'] as $n) {
            $rooms[$n] = $this->room($n);
            Door::create(['door_id' => 'd' . $n, 'door_name' => $n, 'room_id' => $rooms[$n]->id, 'mapped_by' => 'auto']);
        }
        $boss = $this->user([], 'super_admin');
        $html = $this->act($boss)->get(route('admin.sheet.door-cards.index', ['tab' => 'setup']))->assertOk()->getContent();

        $this->assertSame(6, substr_count($html, 'data-lazy-rooms>'), 'one box per door');
        $this->assertSame(1, substr_count($html, '<template id="dcRoomOptions">'), 'one shared room list');
        // each row carries its chosen room (6) and the shared list carries every room once (6), not 6 x 6
        $this->assertSame(12, preg_match_all('/<option value="(' . implode('|', array_map(fn ($r) => $r->id, $rooms)) . ')"/', $html));
        foreach ($rooms as $room) {
            $this->assertSame(2, preg_match_all('/<option value="' . $room->id . '"/', $html), 'the chosen room, and once in the shared list');
        }
        // saving still works with the chosen room alone
        $door = Door::where('door_id', 'd201')->first();
        $this->act($boss)->put(route('admin.sheet.door-cards.doors.update', $door), ['room_id' => $rooms['201']->id])->assertRedirect();
        $this->assertTrue($door->fresh()->isConfirmed());
    }

    // ---------------------------------------------------------------- readable section titles

    public function test_the_section_titles_are_dark_bold_with_lining_numbers_everywhere_not_gold_small_caps(): void
    {
        $css = file_get_contents(resource_path('views/admin/sheet/_ui.blade.php'));
        $this->assertSame(1, preg_match('/\.cs-h h2\s*\{[^}]*\}/', $css, $m));
        $this->assertStringContainsString('lining-nums', $m[0]);
        $this->assertStringContainsString('font-weight:700', $m[0]);
        $this->assertStringNotContainsString('uppercase', $m[0]);
        $this->assertStringNotContainsString('var(--gold)', explode('border-left', $m[0])[0], 'the title text is not gold');
        foreach (['admin/bookings/show/_styles', 'admin/invoices/_ui', 'admin/leads/show/_styles', 'admin/settings/index'] as $v) {
            $this->assertStringContainsString('lining-nums', file_get_contents(resource_path("views/{$v}.blade.php")), $v);
        }
    }
}
