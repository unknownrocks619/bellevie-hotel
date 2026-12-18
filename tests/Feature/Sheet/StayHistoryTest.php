<?php

namespace Tests\Feature\Sheet;

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\Sheet\SyncChange;
use App\Models\Sheet\SyncRun;
use App\Models\User;
use App\Services\PaymentProofs;
use App\Services\Sheet\StayHistory;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The History block of the guest panel: shown for every record (to people with Daily Sheet → History), with what people did in the app
 * (App\Services\HistoryRecorder entries about the stay) and what the Google Sheet changed, newest first. See App\Services\Sheet\StayHistory.
 */
class StayHistoryTest extends TestCase
{
    use DatabaseTransactions;

    private Room $r101;
    private Room $r102;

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
        $b = Building::create(['name' => 'BV' . uniqid()]);
        $floor = $b->floors()->create(['number' => 1]);
        $this->r101 = $floor->rooms()->create(['building_id' => $b->id, 'number' => '101']);
        $this->r102 = $floor->rooms()->create(['building_id' => $b->id, 'number' => '102']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $name = 'Rita Admin', string $role = 'super_admin', array $perms = []): User
    {
        return User::create(['name' => $name, 'email' => uniqid('sh') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function stay(Room $room, array $more = []): Stay
    {
        return Stay::create($more + ['room_id' => $room->id, 'guest_name' => 'Armand Adon', 'arrival_date' => '2026-12-12', 'planned_departure' => '2026-12-18', 'rate' => 80, 'pax' => 1, 'status' => 'in_house']);
    }

    private function panel(Stay $stay, User $by)
    {
        return $this->act($by)->get(route('admin.sheet.stays.show', $stay))->assertOk();
    }

    public function test_a_record_nobody_has_touched_still_shows_a_history_block_that_says_so(): void
    {
        $stay = $this->stay($this->r101);
        $who = $this->user('Amina Staff', 'staff', ['sheet.view', 'sheet.history']);

        $this->panel($stay, $who)->assertSee('id="cpHistory"', false)->assertSee('Nothing has been recorded for this guest yet')->assertSee('data-history-count>0</span>', false);
        $this->assertCount(0, app(StayHistory::class)->for($stay));
    }

    public function test_the_block_needs_the_daily_sheet_history_permission(): void
    {
        $stay = $this->stay($this->r101);
        $this->panel($stay, $this->user('No History', 'staff', ['sheet.view']))->assertDontSee('id="cpHistory"', false)->assertDontSee('Nothing has been recorded');
    }

    public function test_what_people_do_on_the_record_is_listed_with_who_did_it_and_a_removed_line_still_belongs_to_the_stay(): void
    {
        $stay = $this->stay($this->r101);
        $rita = $this->user('Rita Admin');

        $this->act($rita)->post(route('admin.sheet.charges.store', $stay), ['kind' => 'laundry', 'amount' => 20, 'charged_on' => '2026-12-13', 'description' => 'shirts'])->assertRedirect();
        $this->act($rita)->post(route('admin.sheet.payments.store', $stay), ['method' => 'other', 'amount' => 100, 'paid_at' => '2026-12-13', 'details' => ['reference' => 'R-1', 'note' => 'Settlement'], 'proof' => UploadedFile::fake()->image('slip.jpg')])->assertRedirect();
        $this->act($rita)->post(route('admin.sheet.factures.store', $stay), ['number' => '8458'])->assertRedirect();
        $this->act($rita)->put(route('admin.sheet.stays.update', $stay), ['guest_name' => 'Armand Adon', 'pax' => 1, 'arrival_date' => '2026-12-12', 'planned_departure' => '2026-12-18', 'rate' => 95])->assertRedirect();
        $this->act($rita)->delete(route('admin.sheet.charges.destroy', Charge::where('stay_id', $stay->id)->firstOrFail()))->assertRedirect();
        $this->act($rita)->delete(route('admin.sheet.payments.destroy', Payment::firstOrFail()))->assertRedirect();

        $this->assertSame(6, ActivityLog::where('subject_type', Stay::class)->where('subject_id', $stay->id)->count(), 'every action, the removals too, is about the stay');

        $html = $this->panel($stay, $rita)->assertSee('data-history-count>6</span>', false)->getContent();
        foreach (['Added a laundry charge of 20.00 dated 13/12: shirts', 'Recorded a payment of 100.00 (other)', 'Added facture 8458', 'rate: 80.00 → 95', 'Removed the laundry charge of 20.00 dated 13/12', 'Removed a payment of 100.00 (other) paid on 13/12', 'by Rita Admin'] as $needle) {
            $this->assertStringContainsString(e($needle), $html, $needle);
        }
        $this->assertStringContainsString('Armand Adon, room 101', html_entity_decode($html));
        $this->assertLessThan(strpos($html, 'Added facture 8458'), strpos($html, 'Removed a payment of 100.00'), 'newest first');
    }

    public function test_what_the_google_sheet_changed_is_in_the_same_list_newest_first(): void
    {
        $stay = $this->stay($this->r101);
        $rita = $this->user('Rita Admin');
        $run = SyncRun::create(['status' => 'ok', 'trigger' => 'manual', 'started_at' => now()->subHours(3)]);
        SyncChange::create(['run_id' => $run->id, 'occurred_at' => now()->subHours(2), 'kind' => 'updated', 'room_id' => $this->r101->id, 'stay_id' => $stay->id, 'guest' => 'Armand Adon', 'field' => 'resto', 'old_value' => '50.00', 'new_value' => '70.00', 'editor_name' => 'Front desk']);
        Carbon::setTestNow('2026-12-14 10:30:00');
        $this->act($rita)->post(route('admin.sheet.charges.store', $stay), ['kind' => 'other', 'amount' => 5, 'charged_on' => '2026-12-14'])->assertRedirect();

        $items = app(StayHistory::class)->for($stay);
        $this->assertSame(['app', 'sheet'], $items->pluck('source')->all(), 'the app entry (10:30) is newer than the sheet change (08:00)');
        $this->assertSame('Resto: 50.00 → 70.00', $items[1]['text']);
        $this->assertStringContainsString('from the Google Sheet, edited by Front desk', $items[1]['by']);
        $this->panel($stay, $rita)->assertSee('data-history-count>2</span>', false)->assertSee('Resto: 50.00 → 70.00')->assertSee('from the Google Sheet, edited by Front desk')->assertSee('Added a other charge');
    }

    public function test_a_merge_is_in_the_history_of_the_record_that_remains(): void
    {
        $unfpa = Company::create(['name' => 'UNFPA', 'invoice_type' => 'individual', 'is_active' => true]);
        $mine = $this->stay($this->r101, ['company_id' => $unfpa->id]);
        $theirs = $this->stay($this->r102, ['company_id' => $unfpa->id]);
        $rita = $this->user('Rita Admin');

        $this->act($rita)->from(route('admin.sheet.index'))->post(route('admin.sheet.stays.move', $mine), ['to_room_id' => $this->r102->id, 'moved_on' => '2026-12-14', 'reason' => 'Moved in the Google Sheet'])->assertSessionHas('success');

        $this->assertNull(Stay::find($mine->id));
        $log = ActivityLog::where('route', 'admin.sheet.stays.move')->latest('id')->firstOrFail();
        $this->assertSame(Stay::class, $log->subject_type);
        $this->assertSame($theirs->id, (int) $log->subject_id, 'about the record that is left, not the one that is gone');
        $this->panel($theirs, $rita)->assertSee('Merged the record of Armand Adon in room 101 into the one in room 102')->assertSee('room: ')->assertSee('by Rita Admin');
    }
}
