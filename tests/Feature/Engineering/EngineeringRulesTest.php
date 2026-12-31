<?php

namespace Tests\Feature\Engineering;

use App\Models\Eng\Asset;
use App\Models\Eng\Job;
use App\Models\InvLocation;
use App\Models\InvSupplier;
use App\Models\Sheet\Building;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\Engineering\EngineeringSettings;
use App\Services\Engineering\Jobs;
use App\Services\Engineering\Warnings;
use App\Services\TwoFactor;
use App\Support\Permissions;
use Illuminate\Support\Carbon;
use RuntimeException;
use Tests\Feature\Inventory\InventoryTestCase;

/** Engineering records and rules: warranties, jobs, room blocking, regular checks, warnings and permissions. */
class EngineeringRulesTest extends InventoryTestCase
{
    private User $tech;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-30 09:00:00');
        $this->tech = $this->superAdmin();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function room(string $number = '204'): Room
    {
        $b = Building::create(['name' => 'EN' . uniqid()]);
        $f = $b->floors()->create(['number' => 2]);

        return $f->rooms()->create(['building_id' => $b->id, 'number' => $number]);
    }

    private function machine(array $attrs = []): Asset
    {
        return Asset::create($attrs + ['type' => 'Air conditioner']);
    }

    /** A report on a machine in a room, by default asking for the room to be blocked. */
    private function report(Room $room, array $data = []): array
    {
        return Jobs::report($data + ['room_id' => $room->id, 'fault' => 'Not cooling', 'details' => 'Blows warm air', 'noticed_by' => 'guest', 'block_room' => true], $this->tech);
    }

    private function finish(Job $job, array $data = []): Job
    {
        return Jobs::finish($job, $data + ['done_note' => 'Cleaned the filter'], $this->tech);
    }

    private function assertRefused(\Closure $do): void
    {
        try {
            $do();
        } catch (RuntimeException $e) {
            $this->assertNotInstanceOf(\PDOException::class, $e, $e->getMessage());

            return;
        }
        $this->fail('It should have been refused.');
    }

    // ── warranty ────────────────────────────────────────────────

    public function test_warranty_ends_without_month_overflow(): void
    {
        $asset = $this->machine();

        $asset->setWarranty(1, Carbon::parse('2026-01-31'));
        $this->assertSame('2026-02-28', $asset->warranty_ends_on->toDateString());
        $asset->setWarranty(12, Carbon::parse('2028-02-29'));
        $this->assertSame('2029-02-28', $asset->warranty_ends_on->toDateString());

        foreach ([0, null] as $months) { // no warranty, or not known
            $asset->setWarranty($months, Carbon::parse('2026-01-31'));
            $this->assertSame($months, $asset->warranty_months);
            $this->assertNull($asset->warranty_ends_on);
            $this->assertFalse($asset->inWarranty());
        }

        // in warranty up to the last day, on the hotel's clock (Kinshasa, one hour ahead of the server)
        $asset->setWarranty(1, Carbon::parse('2026-01-31'));
        Carbon::setTestNow('2026-02-28 22:30:00');
        $this->assertTrue($asset->inWarranty());
        Carbon::setTestNow('2026-02-28 23:30:00');
        $this->assertFalse($asset->inWarranty());
    }

    // ── blocking the room ───────────────────────────────────────

    public function test_reporting_blocks_a_free_room_and_finishing_frees_it(): void
    {
        $room = $this->room();
        $asset = $this->machine(['room_id' => $room->id]);

        $result = $this->report($room, ['asset_id' => $asset->id]);
        $job = $result['job'];

        $this->assertFalse($result['roomNotBlocked']);
        $this->assertSame(['problem', 'open', 'Not cooling', 'guest'], [$job->kind, $job->status, $job->fault, $job->noticed_by]);
        $this->assertSame([$asset->id, $room->id, $this->tech->id], [$job->asset_id, $job->room_id, $job->reported_by]);
        $this->assertTrue($job->blocked_room);
        $this->assertSame(['blocked', 'Engineering: Not cooling'], [$room->fresh()->status, $room->fresh()->block_reason]);

        $done = $this->finish($job, ['cost' => '85', 'done_by_name' => 'A technician']);

        $this->assertSame(['done', 'Cleaned the filter', 'A technician', 'hotel'], [$done->status, $done->done_note, $done->done_by_name, $done->paid_by]);
        $this->assertSame(85.0, $done->cost);
        $this->assertNotNull($done->done_at);
        $this->assertSame(['active', null], [$room->fresh()->status, $room->fresh()->block_reason]);
    }

    public function test_a_room_stays_blocked_while_another_job_needs_it(): void
    {
        $room = $this->room();
        $first = $this->report($room)['job'];
        $second = $this->report($room, ['fault' => 'Leaking']);

        $this->assertFalse($second['roomNotBlocked'], 'the room is blocked for Engineering already');
        $this->assertTrue($second['job']->blocked_room);

        $this->finish($first);
        $this->assertSame('blocked', $room->fresh()->status);

        Jobs::cancel($second['job'], 'Reported twice', $this->tech); // cancelling frees it the same way
        $this->assertSame(['cancelled', 'Reported twice'], [$second['job']->fresh()->status, $second['job']->fresh()->cancel_reason]);
        $this->assertSame('active', $room->fresh()->status);
    }

    public function test_a_room_with_a_guest_is_not_blocked(): void
    {
        $room = $this->room();
        Stay::create(['room_id' => $room->id, 'guest_name' => 'Guest', 'arrival_date' => '2026-12-28', 'rate' => 95, 'status' => 'in_house']);

        $result = $this->report($room);

        $this->assertTrue($result['roomNotBlocked']);
        $this->assertFalse($result['job']->blocked_room);
        $this->assertSame('open', $result['job']->fresh()->status, 'the report is saved all the same');
        $this->assertSame('active', $room->fresh()->status);

        $this->assertFalse($this->report($this->room('205'), ['block_room' => false])['roomNotBlocked'], 'nobody asked to block this one');
        $this->assertSame('active', Room::latest('id')->first()->status);
    }

    public function test_finishing_does_not_free_a_room_blocked_for_another_reason(): void
    {
        $room = $this->room();
        $room->update(['status' => 'blocked', 'block_reason' => 'House used']);
        $result = $this->report($room);

        $this->assertTrue($result['roomNotBlocked']);
        $this->finish($result['job']);
        $this->assertSame(['blocked', 'House used'], [$room->fresh()->status, $room->fresh()->block_reason]);

        // blocked by the job, then given another reason by hand
        $other = $this->room('205');
        $job = $this->report($other)['job'];
        $other->fresh()->update(['block_reason' => 'Painting']);
        $this->finish($job);
        $this->assertSame(['blocked', 'Painting'], [$other->fresh()->status, $other->fresh()->block_reason]);
    }

    // ── finishing ───────────────────────────────────────────────

    public function test_second_finish_is_refused(): void
    {
        $room = $this->room();
        $asset = $this->machine(['room_id' => $room->id]);
        $job = $this->report($room, ['asset_id' => $asset->id])['job'];
        $stale = Job::findOrFail($job->id); // the second person's page, opened before the first saved

        $this->finish($job, ['part_name' => 'Fan motor', 'cost' => 85]);

        $this->assertRefused(fn () => $this->finish($stale, ['done_note' => 'Again', 'part_name' => 'Fan motor', 'cost' => 5]));
        $this->assertRefused(fn () => Jobs::cancel($stale, 'No longer needed', $this->tech));
        $this->assertSame(['done', 'Cleaned the filter'], [$job->fresh()->status, $job->fresh()->done_note]);
        $this->assertSame(85.0, $job->fresh()->cost);
        $this->assertSame(1, $asset->parts()->count(), 'the part is recorded once');
    }

    public function test_a_typed_part_is_recorded_on_the_machine_with_its_warranty(): void
    {
        $room = $this->room();
        $asset = $this->machine(['room_id' => $room->id]);
        $job = $this->report($room, ['asset_id' => $asset->id])['job'];

        $done = $this->finish($job, ['part_name' => 'Fan motor', 'part_serial' => 'FM-1', 'part_warranty_months' => '24', 'paid_by' => 'supplier']);

        $part = $done->part;
        $this->assertSame(['Fan motor', 'FM-1', 24, 'fitted', $asset->id], [$part->type, $part->serial, $part->warranty_months, $part->state(), $part->parent_id]);
        $this->assertSame('2028-12-30', $part->warranty_ends_on->toDateString());
        $this->assertSame('supplier', $done->paid_by);
        $this->assertSame('Room 204', $part->whereLabel());

        // no machine picked ("Something not listed"): the part is kept in the room
        $loose = $this->finish($this->report($room, ['fault' => 'Broken'])['job'], ['part_name' => 'Door handle'])->part;
        $this->assertSame(['installed', $room->id, true, null], [$loose->state(), $loose->room_id, $loose->no_serial, $loose->warranty_months]);
    }

    // ── regular checks and moves ────────────────────────────────

    public function test_done_check_sets_next_date_from_the_day_done(): void
    {
        $asset = $this->machine(['type' => 'Water filter', 'place' => 'Kitchen', 'check_every_months' => 3, 'next_check_on' => '2026-12-01']);

        $job = Jobs::checkDone($asset, ['done_note' => 'Cartridge washed'], $this->tech);

        $this->assertSame(['check', 'done', 'Kitchen', 'Cartridge washed', $asset->id], [$job->kind, $job->status, $job->place, $job->done_note, $job->asset_id]);
        $this->assertSame('2027-03-30', $asset->fresh()->next_check_on->toDateString());

        Carbon::setTestNow('2026-11-30 09:00:00');
        Jobs::checkDone($asset->fresh(), [], $this->tech);
        $this->assertSame('2027-02-28', $asset->fresh()->next_check_on->toDateString());

        $this->assertRefused(fn () => Jobs::checkDone($this->machine(['place' => 'Roof']), [], $this->tech));
    }

    public function test_moving_a_machine_keeps_its_history(): void
    {
        $room = $this->room();
        $asset = $this->machine(['room_id' => $room->id]);
        $this->finish($this->report($room, ['asset_id' => $asset->id])['job']);

        $move = Jobs::move($asset, null, 'Reception', $this->tech);

        $this->assertSame([null, 'Reception'], [$asset->fresh()->room_id, $asset->fresh()->place]);
        $this->assertSame(['move', 'done', 'Reception', 'Moved from Room 204 to Reception'], [$move->kind, $move->status, $move->place, $move->done_note]);
        $this->assertSame(2, $asset->jobs()->count());

        $this->assertRefused(fn () => Jobs::move($asset->fresh(), null, '', $this->tech));
        $this->assertRefused(fn () => Jobs::move($asset->fresh(), null, 'Reception', $this->tech));
        $piece = $this->machine(['item_id' => $this->food(['base_unit' => 'pcs'])->id]); // in stock: it has to be put into use first
        $this->assertRefused(fn () => Jobs::move($piece, $room->id, null, $this->tech));
    }

    // ── warnings ────────────────────────────────────────────────

    public function test_same_fault_warns_and_names_the_part_in_warranty(): void
    {
        $supplier = InvSupplier::create(['name' => 'Sample Cooling Co']);
        $room = $this->room();
        $asset = $this->machine(['room_id' => $room->id, 'supplier_id' => $supplier->id]);
        $asset->setWarranty(36, Carbon::parse('2025-01-27'));
        $asset->save();

        Carbon::setTestNow('2026-04-12 09:00:00');
        $done = $this->finish($this->report($room, ['asset_id' => $asset->id])['job'], ['part_name' => 'Fan motor', 'part_warranty_months' => 24]);
        $done->part->update(['supplier_id' => $supplier->id]); // as for a piece that came from stock

        Carbon::setTestNow('2026-12-30 09:00:00');
        $this->assertSame([], Warnings::for($asset->fresh(), 'Leaking'));
        $this->assertSame([], Warnings::for($asset->fresh()), 'nothing is open');

        $warnings = Warnings::for($asset->fresh(), 'Not cooling');
        $this->assertSame(['repeat'], array_column($warnings, 'type'));
        foreach (['Same problem as 12 Apr 2026.', 'Fan motor', 'warranty until 12 Apr 2028', 'Sample Cooling Co', 'machine itself is under warranty until 27 Jan 2028'] as $words) {
            $this->assertStringContainsString($words, $warnings[0]['text']);
        }

        // with no fault given, the open problem counts
        $this->report($room, ['asset_id' => $asset->id]);
        $this->assertSame($warnings, Warnings::for($asset->fresh()));

        // "Other" never counts as the same fault
        $this->finish($this->report($room, ['asset_id' => $asset->id, 'fault' => 'Other'])['job']);
        $this->assertSame([], Warnings::for($asset->fresh(), 'Other'));
    }

    public function test_a_warranty_about_to_end_warns(): void
    {
        $asset = $this->machine(['place' => 'Reception']);
        $asset->setWarranty(12, Carbon::parse('2026-01-27')); // 28 days to go
        $asset->save();

        $warnings = Warnings::for($asset);
        $this->assertSame(['warranty'], array_column($warnings, 'type'));
        $this->assertStringContainsString('28 days', $warnings[0]['text']);
        $this->assertStringContainsString('27 Jan 2027', $warnings[0]['text']);

        $this->setting('engineering_warranty_notice_days', '14');
        $this->assertSame([], Warnings::for($asset));
    }

    // ── records and lists ───────────────────────────────────────

    public function test_state_details_and_lists(): void
    {
        $room = $this->room();
        $item = $this->food(['name' => 'Wi-Fi access point', 'base_unit' => 'pcs']);
        $store = InvLocation::where('type', 'engineering')->firstOrFail();
        $ids = fn ($query) => $query->orderBy('id')->pluck('id')->all();

        $piece = $this->machine(['item_id' => $item->id, 'location_id' => $store->id]);
        $installed = $this->machine(['room_id' => $room->id, 'check_every_months' => 1, 'next_check_on' => '2027-01-06', 'warranty_ends_on' => '2027-01-29']);
        $part = $this->machine(['parent_id' => $installed->id, 'warranty_ends_on' => '2026-12-30']);
        $later = $this->machine(['place' => 'Roof', 'check_every_months' => 1, 'next_check_on' => '2027-01-07', 'warranty_ends_on' => '2027-01-30']);
        $gone = $this->machine(['place' => 'Roof', 'retired_at' => now(), 'check_every_months' => 1, 'next_check_on' => '2026-12-01', 'warranty_ends_on' => '2027-01-02']);
        $this->machine(['parent_id' => $gone->id, 'warranty_ends_on' => '2027-01-02']);

        $this->assertSame(['stock', 'installed', 'fitted', 'retired'], [$piece->state(), $installed->state(), $part->state(), $gone->state()]);
        $this->assertSame(['Engineering', 'Room 204', 'Room 204', 'Roof'], [$piece->whereLabel(), $installed->whereLabel(), $part->whereLabel(), $later->whereLabel()]);
        $this->assertSame([$installed->id, $later->id], $ids(Asset::installed()->whereIn('id', [$piece->id, $installed->id, $part->id, $later->id, $gone->id])));
        $this->assertSame([$piece->id], $ids(Asset::inStock()));
        $this->assertSame([$installed->id], $ids(Asset::checkDue(EngineeringSettings::checkNoticeDays())));
        $this->assertSame([$installed->id, $part->id], $ids(Asset::warrantyEndingWithin(EngineeringSettings::warrantyNoticeDays())));

        $this->assertSame([$piece->id], $ids(Asset::needsDetails()));
        $piece->update(['make' => 'NetBox', 'warranty_months' => 0]);
        $this->assertFalse($piece->detailsDone(), 'neither a serial number nor "no serial number"');
        $piece->update(['serial' => 'NB-1']);
        $this->assertTrue($piece->detailsDone());
        $this->assertNotNull($piece->fresh()->details_done_at);
        $this->assertSame([], $ids(Asset::needsDetails()));
        $piece->update(['serial' => null]);
        $this->assertNull($piece->fresh()->details_done_at);
        $piece->update(['no_serial' => true]);
        $this->assertNotNull($piece->fresh()->details_done_at);
    }

    public function test_setup_values_have_defaults(): void
    {
        $this->assertSame(['Not cooling', 'Leaking', 'No power', 'Noise', 'No picture', 'No internet', 'Broken', 'Other'], EngineeringSettings::faults());
        $this->assertSame([30, 7], [EngineeringSettings::warrantyNoticeDays(), EngineeringSettings::checkNoticeDays()]);

        \App\Models\Setting::set('engineering_faults', json_encode(['Smoke', 'Other']), 'engineering');
        \App\Models\Setting::set('engineering_check_notice_days', '3', 'engineering');
        $this->assertSame(['Smoke', 'Other'], EngineeringSettings::faults());
        $this->assertSame(3, EngineeringSettings::checkNoticeDays());
    }

    public function test_the_inventory_side_knows_engineering(): void
    {
        $this->assertSame('Engineering', InvLocation::TYPES['engineering']);
        $this->assertSame(1, InvLocation::where('type', 'engineering')->count());
        $this->assertSame(['FIT', 'Fitted in a room', null], \App\Models\InvDocument::TYPES['fitted']);
        $this->assertStringStartsWith('FIT-2026-', \App\Models\InvDocument::nextNumber('fitted'));
        $this->assertFalse($this->food()->fresh()->keeps_record);
        $this->assertTrue($this->food(['name' => 'Fan motor', 'base_unit' => 'pcs', 'keeps_record' => true])->fresh()->keeps_record);
    }

    // ── permissions ─────────────────────────────────────────────

    /** route name => the tick it needs */
    private const ROUTES = [
        'work.index' => 'view', 'machines.index' => 'view', 'machines.show' => 'view', 'jobs.photos.show' => 'view',
        'machines.create' => 'create', 'machines.store' => 'create',
        'machines.update' => 'edit', 'machines.move' => 'edit', 'machines.check' => 'edit', 'machines.install' => 'edit',
        'jobs.finish' => 'edit', 'details.index' => 'edit', 'details.edit' => 'edit', 'details.update' => 'edit',
        'machines.retire' => 'delete', 'jobs.cancel' => 'delete',
        'report.create' => 'report', 'report.store' => 'report', 'report.machines' => 'report',
        'setup.index' => 'setup', 'setup.update' => 'setup',
    ];

    public function test_engineering_routes_need_their_own_tick(): void
    {
        foreach (self::ROUTES as $route => $action) {
            $this->assertSame(['engineering', $action], Permissions::forRoute("admin.engineering.$route"), $route);
        }
        foreach (['view', 'create', 'edit', 'delete', 'history', 'report', 'see_costs', 'setup'] as $action) {
            $this->assertContains("engineering.$action", Permissions::all());
        }

        $desk = $this->staff(['engineering.report']);
        foreach (self::ROUTES as $route => $action) {
            $this->assertSame($action === 'report', $desk->canRoute("admin.engineering.$route"), $route);
        }
        $this->assertFalse($desk->hasPermission('engineering', 'see_costs'));
    }

    public function test_no_existing_staff_has_engineering_permissions(): void
    {
        // no migration hands any of the new ticks to anybody
        foreach (glob(database_path('migrations/*.php')) as $file) {
            $this->assertDoesNotMatchRegularExpression('/[\'"]engineering\.(view|create|edit|delete|history|report|see_costs|setup)\b/', file_get_contents($file), basename($file));
        }
        // and nothing somebody already holds opens Engineering
        $everythingElse = array_values(array_filter(Permissions::all(), fn ($p) => !str_starts_with($p, 'engineering.')));
        $staff = $this->staff($everythingElse);
        foreach (self::ROUTES as $route => $action) {
            $this->assertFalse($staff->canRoute("admin.engineering.$route"), $route);
            $this->assertTrue($this->tech->canRoute("admin.engineering.$route"), $route);
        }
    }

    public function test_the_report_tick_does_not_bring_view_with_it(): void
    {
        $save = function (array $ticks): array {
            $email = uniqid('eng') . '@example.test';
            $this->actingAs($this->tech)->withSession([TwoFactor::SESSION => $this->tech->id])->post(route('admin.staff.store'), [
                'name' => 'Front desk', 'email' => $email, 'login_type' => 'email', 'role' => 'staff', 'is_active' => 1,
                'password' => 'secret-pass1', 'password_confirmation' => 'secret-pass1', 'permissions' => $ticks,
            ])->assertSessionHasNoErrors();

            return User::where('email', $email)->firstOrFail()->permissions;
        };

        $this->assertSame(['engineering.report'], $save(['engineering.report']));
        $this->assertEqualsCanonicalizing(['engineering.see_costs', 'engineering.view'], $save(['engineering.see_costs']));
    }
}
