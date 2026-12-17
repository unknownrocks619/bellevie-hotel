<?php

namespace Tests\Feature\Sheet;

use App\Models\Company;
use App\Models\Setting;
use App\Models\User;
use App\Services\StayBilling;
use App\Models\Sheet\Building;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\Sheet\SyncChange;
use App\Models\Sheet\SyncRun;
use App\Models\Sheet\SyncWarning;
use App\Services\Sheet\GoogleSheetFetcher;
use App\Services\Sheet\SheetSeeder;
use App\Services\Sheet\SheetSync;
use App\Services\Sheet\SyncException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;
use ZipArchive;

/** Google Sheet → Client Sheet sync (a fake fetcher serves workbooks built in the client's layout). */
class SheetSyncTest extends TestCase
{
    use DatabaseTransactions;

    private array $files = [];
    private ?string $serve = null;
    private ?string $fail = null;
    private ?string $signInFails = null;
    private ?array $editor = ['name' => 'Rita Sharma', 'at' => '2026-12-14T09:58:00Z'];
    private int $fetched = 0;
    private bool $failTransient = false;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow('2026-12-14 10:00:00');
        Setting::set('sheet_google_id', '1SDcIDwJEv7uPmlWHKh5j4SAmYfA-F7oer6vyWLovNzg', 'sheet');
        Setting::set('sheet_sync_hash', '', 'sheet');
        Setting::set('sheet_sync_error', '', 'sheet');
        $test = $this;
        $this->app->instance(GoogleSheetFetcher::class, new class($test) extends GoogleSheetFetcher {
            public function __construct(private $t) {}
            public function configured(): bool { return true; }
            public function keyProblem(): ?string { return null; }
            public function checkSignIn(): void { if ($this->t->signInFailure()) { throw new SyncException($this->t->signInFailure()); } }
            public function serviceEmail(): ?string { return 'sync@example.iam.gserviceaccount.com'; }
            public function lastEditor(string $sheetId): ?array { return $this->t->editorNow(); }
            public function fetch(string $sheetId, ?int $limit = null): string
            {
                $this->t->downloaded($limit);
                if ($this->t->failWith()) {
                    throw $this->t->failIsTransient() ? SyncException::transient($this->t->failWith()) : new SyncException($this->t->failWith());
                }
                $copy = tempnam(sys_get_temp_dir(), 'sy') . '.xlsx';
                copy($this->t->served(), $copy);

                return $copy;
            }
        });
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $f) {
            @unlink($f);
        }
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function served(): string { return $this->serve; }
    public function failWith(): ?string { return $this->fail; }
    public function failIsTransient(): bool { return $this->failTransient; }
    public function signInFailure(): ?string { return $this->signInFails; }
    public function editorNow(): ?array { return $this->editor; }
    public function downloaded(?int $limit = null): void { $this->fetched++; $this->limits[] = $limit; }
    private array $limits = [];
    public function limits(): array { return $this->limits; }

    private function serial(string $date): int
    {
        return (int) Carbon::create(1899, 12, 30)->diffInDays(Carbon::parse($date)->startOfDay());
    }

    /**
     * Serve a workbook with one tab: each room is [number, extra cells by column]. Columns: B guest, D pax, E company, F from, G to,
     * H rate, K resto, L laundry, M other, N paid, P status, Q rooms status, R factures. Dates are given as 'Y-m-d'.
     */
    private function sheet(array $rooms, string $tab = 'TB9'): void
    {
        $cell = fn (string $ref, $v) => is_numeric($v) ? "<c r=\"{$ref}\"><v>{$v}</v></c>" : "<c r=\"{$ref}\" t=\"inlineStr\"><is><t>" . htmlspecialchars((string) $v) . '</t></is></c>';
        $row = function (int $n, array $cells) use ($cell) {
            $x = '';
            foreach ($cells as $col => $v) {
                $x .= $cell($col . $n, $v);
            }

            return "<row r=\"{$n}\">{$x}</row>";
        };
        $head = ['A' => 'R.NO.', 'B' => 'CLIENT NAME', 'D' => 'PAX', 'E' => 'COMPANY', 'F' => 'DATE FROM', 'G' => 'DATE TO', 'H' => 'RENT', 'Q' => 'ROOMS STATUS', 'R' => 'FACTURE'];
        $rows = [$row(1, ['B' => $this->serial('2026-12-14')]), $row(2, $head)];
        $n = 3;
        foreach ($rooms as $number => $c) {
            foreach (['F', 'G'] as $d) {
                isset($c[$d]) && $c[$d] = $this->serial($c[$d]);
            }
            $rows[] = $row($n++, ['A' => $number] + $c);
        }
        $rows[] = $row($n, ['B' => 'ROOMS OCCUPIED']);
        $xml = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . implode('', $rows) . '</sheetData></worksheet>';
        $wb = '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $tab . '" sheetId="1" r:id="rId1"/></sheets></workbook>';
        $path = tempnam(sys_get_temp_dir(), 'wb') . '.xlsx';
        $z = new ZipArchive();
        $z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $z->addFromString('xl/workbook.xml', $wb);
        $z->addFromString('xl/worksheets/sheet1.xml', $xml);
        $z->close();
        $this->files[] = $this->serve = $path;
    }

    private function guest(string $name, string $from = '2026-12-10', array $more = []): array
    {
        return $more + ['B' => $name, 'D' => 2, 'E' => 'ACME LTD', 'F' => $from, 'H' => 80, 'Q' => 'CONTINUE'];
    }

    private function sync(bool $force = false): ?SyncRun
    {
        return app(SheetSync::class)->run('manual', null, $force);
    }

    private function stay(string $room, string $guest = null): ?Stay
    {
        return Stay::whereHas('room', fn ($q) => $q->where('number', $room))->when($guest, fn ($q) => $q->where('guest_name', \App\Support\PersonName::titleCase($guest)))->first();
    }

    public function test_the_first_sync_creates_rooms_guests_and_their_money_and_writes_the_history(): void
    {
        $this->sheet([
            101 => $this->guest('ALPHA GUEST', '2026-12-10', ['K' => 50, 'L' => 20, 'N' => 100, 'R' => '8458..8017']),
            102 => ['Q' => 'EMPTY'],
        ]);
        $run = $this->sync();

        $this->assertSame('ok', $run->status);
        $a = $this->stay('101');
        $this->assertSame('ACME LTD', $a->company->name);
        $this->assertSame(2, $a->pax);
        $this->assertEquals(370, $a->figures(today())['due']);   // 5 days × 80 + 50 + 20 − 100
        $this->assertSame(['8017', '8458'], $a->factures()->pluck('number')->sort()->values()->all());
        $this->assertTrue(Charge::where('stay_id', $a->id)->where('from_sheet', true)->count() === 2);
        $this->assertNotNull(Room::where('number', '102')->first());

        $kinds = SyncChange::where('run_id', $run->id)->pluck('kind')->all();
        $this->assertContains('created', $kinds);
        $this->assertContains('room_added', $kinds);
        $this->assertSame(1, $run->counts['created']);
    }

    public function test_a_second_sync_of_an_unchanged_sheet_does_nothing_and_adds_no_history(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->sync();
        $runs = SyncRun::count();
        $changes = SyncChange::count();

        $this->assertNull($this->sync());
        $this->assertSame($runs + 1, SyncRun::count(), 'the check is listed once as unchanged');
        $this->assertSame('unchanged', SyncRun::orderByDesc('id')->first()->status);
        $this->assertNull($this->sync());
        $this->assertNull($this->sync());
        $this->assertSame($runs + 1, SyncRun::count(), 'a streak of unchanged checks stays one row');
        $this->assertSame(2, SyncRun::orderByDesc('id')->first()->counts['repeats']);
        $this->assertSame($changes, SyncChange::count());

        // the same content typed again (different file) changes nothing either
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->sync(true);
        $this->assertSame(1, Stay::count());
        $this->assertSame(0, SyncChange::where('kind', 'updated')->count());
    }

    public function test_edits_in_the_sheet_update_the_same_stay_with_old_and_new_values_and_never_duplicate(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST', '2026-12-10', ['K' => 50, 'N' => 100])]);
        $this->sync();
        $stay = $this->stay('101');
        $staffCharge = Charge::create(['stay_id' => $stay->id, 'kind' => 'other', 'amount' => 15, 'charged_on' => '2026-12-12', 'description' => 'Added by staff']);

        $this->sheet([101 => $this->guest('ALPHA GUEST SR', '2026-12-10', ['K' => 80, 'N' => 150, 'H' => 90, 'D' => 3, 'E' => 'BETA SA'])]);
        $run = $this->sync();

        $this->assertSame(1, Stay::count());
        $stay->refresh();
        $this->assertSame('Alpha Guest Sr', $stay->guest_name);
        $this->assertSame(3, $stay->pax);
        $this->assertEquals(90, $stay->rate);
        $this->assertSame('BETA SA', $stay->company->name);
        $this->assertEquals(80, $stay->chargeTotals(today())['resto']);
        $this->assertEquals(150, $stay->paidTotal(today()));
        $this->assertEquals(15, $stay->chargeTotals(today())['other'], 'staff-added charges are never touched');
        $this->assertNotNull($staffCharge->fresh());

        $c = SyncChange::where('run_id', $run->id)->where('field', 'resto')->first();
        $this->assertSame(['50.00', '80.00'], [$c->old_value, $c->new_value]);
        $g = SyncChange::where('run_id', $run->id)->where('field', 'guest')->first();
        $this->assertSame(['Alpha Guest', 'Alpha Guest Sr'], [$g->old_value, $g->new_value]);
        $this->assertSame($stay->id, $g->stay_id);
        $this->assertSame(1, Charge::where('stay_id', $stay->id)->where('kind', 'resto')->count());
    }

    public function test_a_correction_staff_made_in_the_system_stays_until_the_sheet_changes_that_field(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST', '2026-12-10', ['K' => 50])]);
        $this->sync();
        $this->stay('101')->update(['guest_name' => 'Alpha Guest (corrected)']);

        $this->sheet([101 => $this->guest('ALPHA GUEST', '2026-12-10', ['K' => 60])]); // only resto changed
        $this->sync();
        $this->assertSame('Alpha Guest (corrected)', $this->stay('101')->guest_name);
        $this->assertEquals(60, $this->stay('101')->chargeTotals(today())['resto']);

        $this->sheet([101 => $this->guest('ALPHA GUEST JR', '2026-12-10', ['K' => 60])]); // now the sheet changes the name
        $this->sync();
        $this->assertSame('Alpha Guest Jr', $this->stay('101')->guest_name);
    }

    public function test_checking_out_in_the_sheet_checks_out_in_the_system_and_a_later_removed_row_just_empties_the_room(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->sync();
        $this->sheet([101 => $this->guest('ALPHA GUEST', '2026-12-10', ['G' => '2026-12-14', 'Q' => 'CHECKOUT'])]);
        $this->sync();
        $stay = $this->stay('101');
        $this->assertSame('checked_out', $stay->status);
        $this->assertSame('2026-12-14', $stay->checked_out_on->toDateString());
        $this->assertSame(1, SyncChange::where('kind', 'checked_out')->count());

        $this->sheet([101 => ['Q' => 'EMPTY']]); // the row is cleared the next day
        $run = $this->sync();
        $this->assertSame(1, $run->counts['removed_ok']);
        $this->assertSame(0, SyncWarning::count());
        $this->assertSame('checked_out', $stay->fresh()->status);
        $this->assertSame(1, SyncChange::where('run_id', $run->id)->where('kind', 'removed_ok')->count());
    }

    public function test_a_row_removed_without_check_out_is_kept_and_flagged_and_clears_when_it_comes_back(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->sync();

        $this->sheet([101 => ['Q' => 'EMPTY']]);
        $run = $this->sync();
        $stay = $this->stay('101');
        $this->assertSame('in_house', $stay->status, 'nothing is deleted or checked out');
        $this->assertSame(1, $run->counts['removed_flagged']);
        $w = SyncWarning::open()->where('stay_id', $stay->id)->first();
        $this->assertNotNull($w);
        $this->assertStringContainsString('without check-out information', $w->message);

        // syncing again does not raise it twice
        $this->sheet([101 => ['Q' => 'EMPTY'], 102 => ['Q' => 'EMPTY']]);
        $this->sync();
        $this->assertSame(1, SyncWarning::count());

        $this->sheet([101 => $this->guest('ALPHA GUEST')]); // the row is typed back
        $run = $this->sync();
        $this->assertSame(1, $run->counts['restored']);
        $this->assertNotNull($w->fresh()->resolved_at);
        $this->assertSame('restored', $w->fresh()->resolution);
    }

    public function test_a_corrected_arrival_date_is_the_same_stay_not_a_removal_and_a_new_guest(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST', '2026-12-10', ['K' => 50])]);
        $this->sync();
        $id = $this->stay('101')->id;

        $this->sheet([101 => $this->guest('ALPHA GUEST', '2026-12-09', ['K' => 50])]);
        $run = $this->sync();
        $this->assertSame(1, Stay::count());
        $this->assertSame('2026-12-09', Stay::find($id)->arrival_date->toDateString());
        $this->assertSame(0, SyncWarning::count());
        $this->assertSame(1, SyncChange::where('run_id', $run->id)->where('field', 'arrival')->count());
    }

    public function test_a_guest_moved_here_and_then_in_the_sheet_stays_one_stay(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST', '2026-12-10', ['K' => 50]), 102 => ['Q' => 'EMPTY']]);
        $this->sync();
        $stay = $this->stay('101');
        $to = Room::whereHas('building', fn ($q) => $q->where('code', 'TB9'))->where('number', '102')->firstOrFail();
        app(\App\Services\Sheet\StayService::class)->move($stay, $to, \Illuminate\Support\Carbon::parse('2026-12-14'), 'Noise', null);

        // staff then move the row in the sheet too: still the same stay, nothing removed or flagged, no duplicate
        $this->sheet([101 => ['Q' => 'EMPTY'], 102 => $this->guest('ALPHA GUEST', '2026-12-10', ['K' => 50])]);
        $this->sync();
        $this->assertSame(1, Stay::count());
        $this->assertSame($to->id, Stay::first()->room_id);
        $this->assertSame($stay->id, Stay::first()->id);
        $this->assertSame(0, SyncWarning::count());
        $this->assertSame('in_house', Stay::first()->status);
    }

    public function test_the_safety_guard_stops_a_run_that_would_remove_most_guests(): void
    {
        $rooms = [];
        foreach (range(101, 112) as $n) {
            $rooms[$n] = $this->guest("GUEST {$n}");
        }
        $this->sheet($rooms);
        $this->sync();
        $this->assertSame(12, Stay::count());

        $this->sheet([101 => $this->guest('GUEST 101'), 102 => $this->guest('GUEST 102')]); // sheet cleared by mistake
        $run = $this->sync();
        $this->assertSame('stopped', $run->status);
        $this->assertStringContainsString('nothing was changed', $run->message);
        $this->assertSame(0, SyncWarning::count());
        $this->assertSame(12, Stay::where('status', 'in_house')->count());

        $run = $this->sync(true); // confirmed
        $this->assertSame('ok', $run->status);
        $this->assertSame(10, SyncWarning::count());
    }

    public function test_guests_loaded_earlier_from_excel_are_adopted_and_not_duplicated(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST', '2026-12-10', ['K' => 50, 'N' => 100, 'R' => '8458'])]);
        app(SheetSeeder::class)->seed($this->served());
        $this->assertSame(1, Stay::count());

        $run = $this->sync();
        $this->assertSame(1, Stay::count());
        $this->assertSame(1, Charge::count());
        $this->assertSame(1, \App\Models\Sheet\Payment::count());
        $this->assertSame(1, \App\Models\Sheet\Facture::count());
        $this->assertSame(1, SyncChange::where('run_id', $run->id)->where('kind', 'adopted')->count());
        $this->assertSame(0, $run->counts['updated']);
        $this->assertSame(1, Company::where('name', 'ACME LTD')->count());
    }

    public function test_a_room_taken_by_an_unfinished_guest_is_not_double_booked_and_is_reported_once(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->sync();
        // the client overwrote the row with the next guest without checking the first one out
        $this->sheet([101 => $this->guest('NEW GUEST', '2026-12-14')]);
        $run = $this->sync();
        $this->assertSame(1, $run->counts['removed_flagged']);
        $this->assertSame(1, $run->counts['skipped']);
        $this->assertNull($this->stay('101', 'NEW GUEST'));

        // staff check the first guest out; the next sync adds the new one
        app(\App\Services\Sheet\StayService::class)->checkOut($this->stay('101', 'ALPHA GUEST'), today());
        $this->sheet([101 => $this->guest('NEW GUEST', '2026-12-14', ['K' => 10])]);
        $this->sync();
        $this->assertNotNull($this->stay('101', 'NEW GUEST'));
    }

    public function test_the_sheet_blocking_a_room_blocks_it_unless_a_guest_is_in_it(): void
    {
        $this->sheet([101 => ['Q' => 'EMPTY'], 102 => $this->guest('ALPHA GUEST')]);
        $this->sync();
        $this->sheet([101 => ['Q' => 'BLOCK', 'R' => 'UNDER REPAIR'], 102 => $this->guest('ALPHA GUEST', '2026-12-10', ['Q' => 'BLOCK', 'R' => 'x'])]);
        $this->sync();
        $this->assertSame('blocked', Room::where('number', '101')->first()->status);
        $this->assertSame('Under repair', Room::where('number', '101')->first()->block_reason);

        $this->sheet([101 => ['Q' => 'EMPTY'], 102 => $this->guest('ALPHA GUEST')]);
        $this->sync();
        $this->assertSame('active', Room::where('number', '101')->first()->status);
    }

    public function test_a_failed_download_is_recorded_once_even_when_it_keeps_failing(): void
    {
        $this->sheet([101 => ['Q' => 'EMPTY']]);
        $this->fail = 'Google refused access.';
        $a = $this->sync();
        $this->assertSame('failed', $a->status);
        $this->assertSame('Google refused access.', Setting::get('sheet_sync_error'));
        $this->sync();
        $this->sync();
        $this->assertSame(1, SyncRun::count());
        $this->assertSame(2, SyncRun::first()->counts['repeats']);

        $this->fail = null;
        $this->assertSame('ok', $this->sync()->status);
        $this->assertSame('', Setting::get('sheet_sync_error'));
    }

    public function test_a_sync_never_writes_to_the_admin_history(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $recorder = app(\App\Services\HistoryRecorder::class);
        $recorder->start();
        $this->sync();
        $this->assertFalse(\App\Services\HistoryRecorder::$paused, 'the recorder is switched on again afterwards');
        $prop = new \ReflectionProperty($recorder, 'changes');
        $this->assertSame([], $prop->getValue($recorder), 'none of the sync\'s writes were collected for the admin history');
        Stay::first()->update(['pax' => 9]); // normal edits are collected again
        $this->assertNotSame([], $prop->getValue($recorder));
        $this->assertTrue(Building::where('code', 'TB9')->exists());
    }

    public function test_the_sheet_address_or_id_is_understood(): void
    {
        $id = '1SDcIDwJEv7uPmlWHKh5j4SAmYfA-F7oer6vyWLovNzg';
        $this->assertSame($id, GoogleSheetFetcher::sheetId("https://docs.google.com/spreadsheets/d/{$id}/edit?gid=825619725#gid=825619725"));
        $this->assertSame($id, GoogleSheetFetcher::sheetId($id));
        $this->assertNull(GoogleSheetFetcher::sheetId('not a sheet'));
        $this->assertNull(GoogleSheetFetcher::sheetId(''));
    }

    // ---- screens, permissions, command

    private function admin(string $role = 'super_admin', array $perms = []): \App\Models\User
    {
        return \App\Models\User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('sy') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(\App\Models\User $u)
    {
        return $this->actingAs($u)->withSession([\App\Services\TwoFactor::SESSION => $u->id]);
    }

    public function test_sync_now_and_connecting_the_sheet_have_their_own_permissions(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $viewer = $this->admin('staff', ['sheet_data.view']);
        $this->act($viewer)->get(route('admin.sheet-setup.data.index'))->assertOk()->assertSee('Google Sheet (live)')->assertSee('sync@example.iam.gserviceaccount.com')->assertDontSee(route('admin.sheet-setup.data.sync.run'), false);
        $this->act($viewer)->post(route('admin.sheet-setup.data.sync.run'))->assertForbidden();
        $this->act($viewer)->post(route('admin.sheet-setup.data.sync.settings'), ['sheet' => 'x'])->assertForbidden();

        $syncer = $this->admin('staff', ['sheet_data.view', 'sheet_data.sync']);
        $this->act($syncer)->get(route('admin.sheet-setup.data.index'))->assertSee(route('admin.sheet-setup.data.sync.run'), false);
        $this->act($syncer)->post(route('admin.sheet-setup.data.sync.run'))->assertRedirect()->assertSessionHas('success');
        $this->assertSame(1, Stay::count());
        $this->act($syncer)->post(route('admin.sheet-setup.data.sync.settings'), ['sheet' => 'x'])->assertForbidden();

        $admin = $this->admin();
        $this->act($admin)->post(route('admin.sheet-setup.data.sync.settings'), ['sheet' => 'not a link'])->assertSessionHasErrors('sheet');
        $id = 'AbCdEfGhIjKlMnOpQrStUvWxYz0123456789';
        $this->act($admin)->post(route('admin.sheet-setup.data.sync.settings'), ['sheet' => "https://docs.google.com/spreadsheets/d/{$id}/edit?gid=1"])->assertSessionHas('success');
        $this->assertSame($id, Setting::get('sheet_google_id'));
        $this->assertSame('0', Setting::get('sheet_sync_enabled'), 'unticked = automatic sync off');
        $this->assertSame('', Setting::get('sheet_sync_hash'), 'a different sheet is read in full');
    }

    public function test_the_daily_sheet_warns_about_a_row_removed_without_check_out_and_staff_can_deal_with_it(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->sync();
        $this->sheet([101 => ['Q' => 'EMPTY']]);
        $this->sync();
        $w = SyncWarning::first();
        $viewer = $this->admin('staff', ['sheet.view', 'sheet.sync_warnings']);

        $this->act($viewer)->get(route('admin.sheet.index', ['building' => 'all']))->assertSee('removed from the Google Sheet without check-out information')->assertSee('Alpha Guest')->assertDontSee('Dealt with');
        $this->act($viewer)->post(route('admin.sheet.sync-warnings.resolve', $w))->assertForbidden();

        $staff = $this->admin('staff', ['sheet.view', 'sheet.sync_warnings', 'sheet.status']);
        $this->act($staff)->get(route('admin.sheet.index', ['building' => 'all']))->assertSee('Dealt with');
        $this->act($staff)->post(route('admin.sheet.sync-warnings.resolve', $w))->assertRedirect();
        $this->assertNotNull($w->fresh()->resolved_at);
        $this->act($staff)->get(route('admin.sheet.index', ['building' => 'all']))->assertDontSee('without check-out information');
    }

    public function test_the_removed_row_warning_has_its_own_permission_and_super_admin_always_sees_it(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->sync();
        $this->sheet([101 => ['Q' => 'EMPTY']]);
        $this->sync();
        $url = route('admin.sheet.index', ['building' => 'all']);

        // Opening the sheet, and even acting on warnings, is not enough: the warning itself needs sheet.sync_warnings.
        $without = $this->admin('staff', ['sheet.view', 'sheet.status', 'sheet.move']);
        $this->act($without)->get($url)->assertOk()->assertDontSee('without check-out information')->assertDontSee('Dealt with')->assertDontSee('data-moved=', false); // the guest is still a row on the sheet; only the warning is hidden

        $with = $this->admin('staff', ['sheet.view', 'sheet.sync_warnings']);
        $this->act($with)->get($url)->assertOk()->assertSee('without check-out information')->assertSee('Alpha Guest');

        $this->act($this->admin())->get($url)->assertOk()->assertSee('without check-out information');
        $this->assertTrue(isset(\App\Support\Permissions::EXTRAS['sheet']['sync_warnings']), 'listed in the staff permission matrix');
    }

    public function test_a_checked_out_guest_no_longer_shows_the_warning(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->sync();
        $this->sheet([101 => ['Q' => 'EMPTY']]);
        $this->sync();
        app(\App\Services\Sheet\StayService::class)->checkOut($this->stay('101'), today());
        $this->act($this->admin())->get(route('admin.sheet.index', ['building' => 'all']))->assertDontSee('without check-out information');
    }

    public function test_the_history_is_on_the_guest_panel_the_room_page_and_its_own_page_with_filters_and_csv(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST', '2026-12-10', ['K' => 50])]);
        $this->sync();
        $this->sheet([101 => $this->guest('ALPHA GUEST', '2026-12-10', ['K' => 70])]);
        $run = $this->sync();
        $stay = $this->stay('101');
        $u = $this->admin();

        $this->act($u)->get(route('admin.sheet.stays.show', $stay))->assertSee('id="cpHistory"', false)->assertSee('from the Google Sheet')->assertSee('50.00')->assertSee('70.00');
        $this->act($u)->get(route('admin.sheet.rooms.history', $stay->room))->assertSee('Google Sheet changes in this room');

        $page = $this->act($u)->get(route('admin.sheet-setup.data.sync.index', ['kind' => 'updated']))->assertOk();
        $this->assertSame(1, $page->viewData('changes')->total());
        $this->assertSame(1, $this->act($u)->get(route('admin.sheet-setup.data.sync.index', ['run' => $run->id]))->viewData('changes')->total());
        $this->assertSame(0, $this->act($u)->get(route('admin.sheet-setup.data.sync.index', ['q' => 'nobody-here']))->viewData('changes')->total());
        $this->assertGreaterThan(1, $this->act($u)->get(route('admin.sheet-setup.data.sync.index', ['q' => 'ALPHA']))->viewData('changes')->total());

        $csv = $this->act($u)->get(route('admin.sheet-setup.data.sync.csv', ['kind' => 'updated']))->assertOk()->streamedContent();
        $this->assertStringContainsString('resto', $csv);
        $this->assertStringContainsString('70.00', $csv);
        $this->assertStringNotContainsString('Guest added', $csv);
    }

    public function test_the_sync_command_runs_scheduled_only_when_set_up_and_reports_a_stopped_run(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        Setting::set('sheet_sync_enabled', '0', 'sheet');
        $this->artisan('sheet:sync --scheduled')->assertSuccessful();
        $this->assertSame(0, Stay::count(), 'automatic sync is off');

        $this->artisan('sheet:sync')->assertSuccessful();
        $this->assertSame(1, Stay::count());
        $this->artisan('sheet:sync')->expectsOutputToContain('has not changed')->assertSuccessful();

        Setting::set('sheet_sync_enabled', '1', 'sheet');
        $this->sheet([101 => $this->guest('ALPHA GUEST', '2026-12-10', ['K' => 5])]);
        $this->editor = ['name' => 'Rita Sharma', 'at' => '2026-12-14T10:01:00Z'];   // Google moves the modified time when the sheet is edited
        $this->artisan('sheet:sync --scheduled')->assertSuccessful();
        $this->assertEquals(5, $this->stay('101')->chargeTotals(today())['resto']);
    }

    public function test_the_permission_matrix_offers_both_sync_extras_on_excel_data(): void
    {
        $extras = \App\Support\Permissions::EXTRAS['sheet_data'];
        $this->assertArrayHasKey('sync', $extras);
        $this->assertArrayHasKey('connect', $extras);
        $this->assertSame(['sheet_data', 'history'], \App\Support\Permissions::forRoute('admin.sheet-setup.data.sync.index'));
        $this->assertSame(['sheet', 'sync'], \App\Support\Permissions::forRoute('admin.sheet.sync'));
        $this->assertSame(['sheet_data', 'sync'], \App\Support\Permissions::forRoute('admin.sheet-setup.data.sync.run'));
        $this->assertSame(['sheet_data', 'connect'], \App\Support\Permissions::forRoute('admin.sheet-setup.data.sync.settings'));
        $this->assertSame(['sheet', 'status'], \App\Support\Permissions::forRoute('admin.sheet.sync-warnings.resolve'));
    }

    // ---- test connection

    public function test_test_connection_walks_every_step_reads_the_sheet_and_writes_nothing(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST'), 102 => ['Q' => 'EMPTY']]);
        $res = app(\App\Services\Sheet\SyncConnectionTest::class)->run();
        $this->assertTrue($res['ok']);
        $labels = collect($res['steps'])->pluck('label')->implode(' | ');
        $this->assertStringContainsString('Service account key found', $labels);
        $this->assertStringContainsString('Signed in to Google', $labels);
        $this->assertStringContainsString('1 tab, 2 rooms, 1 guests understood', $labels);
        $this->assertStringContainsString('TB9: 2 rooms, 1 guests', collect($res['steps'])->pluck('detail')->implode(' '));
        $this->assertSame(0, Stay::count());
        $this->assertSame(0, SyncRun::count());
        $this->assertSame(0, Room::count());
    }

    public function test_test_connection_stops_at_the_first_step_that_fails_and_says_why(): void
    {
        $this->sheet([101 => ['Q' => 'EMPTY']]);
        $t = app(\App\Services\Sheet\SyncConnectionTest::class);

        $bad = $t->run('not a sheet');
        $this->assertFalse($bad['ok']);
        $this->assertStringContainsString('not a Google Sheets address', collect($bad['steps'])->last()['detail']);

        $this->signInFails = 'Google did not accept the service account sign-in.';
        $r = $t->run();
        $this->assertFalse($r['ok']);
        $this->assertSame('Sign in to Google', collect($r['steps'])->last()['label']);

        $this->signInFails = null;
        $this->fail = 'Google cannot find this sheet for the service account. Share the sheet with sync@example.iam.gserviceaccount.com as Viewer.';
        $r = $t->run();
        $this->assertFalse($r['ok']);
        $this->assertSame('Download the sheet', collect($r['steps'])->last()['label']);
        $this->assertStringContainsString('Share the sheet with', collect($r['steps'])->last()['detail']);
    }

    public function test_the_button_needs_the_connect_permission_and_shows_the_result_on_the_card(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->act($this->admin('staff', ['sheet_data.view', 'sheet_data.sync']))->post(route('admin.sheet-setup.data.sync.test'))->assertForbidden();

        $u = $this->admin();
        $res = $this->act($u)->post(route('admin.sheet-setup.data.sync.test'))->assertRedirect(route('admin.sheet-setup.data.index') . '#googleSheet');
        $res->assertSessionHas('sheet_sync_test');
        $this->act($u)->get(route('admin.sheet-setup.data.index'))->assertSee('Test connection')->assertSee(route('admin.sheet-setup.data.sync.test'), false)->assertSee('Sync now');
        $page = $this->act($u)->withSession(['sheet_sync_test' => app(\App\Services\Sheet\SyncConnectionTest::class)->run()])->get(route('admin.sheet-setup.data.index'));
        $page->assertSee('The connection works. Nothing was changed.');
        $this->assertSame(0, Stay::count());

        // the address typed in the box is tested without being saved
        Setting::set('sheet_google_id', '', 'sheet');
        $this->act($u)->post(route('admin.sheet-setup.data.sync.test'), ['sheet' => 'https://docs.google.com/spreadsheets/d/1SDcIDwJEv7uPmlWHKh5j4SAmYfA-F7oer6vyWLovNzg/edit'])
            ->assertSessionHas('sheet_sync_test', fn ($r) => $r['ok'] === true);
        $this->assertSame('', Setting::get('sheet_google_id'));
    }

    public function test_sync_now_is_on_the_card_even_before_the_key_is_set_up_and_explains_what_is_missing(): void
    {
        Setting::set('sheet_google_id', '', 'sheet');
        $u = $this->admin();
        $this->act($u)->get(route('admin.sheet-setup.data.index'))->assertSee(route('admin.sheet-setup.data.sync.run'), false);
        $this->act($u)->post(route('admin.sheet-setup.data.sync.run'))->assertRedirect(route('admin.sheet-setup.data.index') . '#googleSheet')->assertSessionHas('error', 'No Google Sheet has been chosen yet.');
        $this->assertSame('failed', SyncRun::first()->status);
        $this->assertSame('No Google Sheet has been chosen yet.', SyncRun::first()->message);
    }

    // ---- the small icon on the Daily Sheet

    private function room101(): void
    {
        $this->sheet([101 => ['Q' => 'EMPTY']]);
        $b = Building::create(['name' => 'BV' . uniqid()]);
        $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => '9001']);
    }

    public function test_the_daily_sheet_has_a_small_sync_icon_only_when_a_sheet_is_connected(): void
    {
        $this->room101();
        $u = $this->admin();
        Setting::set('sheet_google_id', '', 'sheet');
        $this->act($u)->get(route('admin.sheet.index'))->assertDontSee('class="sx-sync-form', false)->assertDontSee('Sync with the Google Sheet now');

        Setting::set('sheet_google_id', '1SDcIDwJEv7uPmlWHKh5j4SAmYfA-F7oer6vyWLovNzg', 'sheet');
        Setting::set('sheet_sync_checked_at', now()->subMinutes(3)->toDateTimeString(), 'sheet');
        $this->act($u)->get(route('admin.sheet.index'))->assertSee('class="sx-sync-form', false)->assertSee('Sync with the Google Sheet now')->assertSee('Google Sheet synced 3 minutes ago. Click to sync now.');
    }

    public function test_the_sync_icon_is_only_shown_to_staff_with_the_sync_permission(): void
    {
        $this->room101();
        Setting::set('sheet_sync_checked_at', now()->subMinutes(10)->toDateTimeString(), 'sheet');
        $viewer = $this->admin('staff', ['sheet.view']);
        $this->act($viewer)->get(route('admin.sheet.index'))->assertDontSee('class="sx-sync', false)->assertDontSee('Sync with the Google Sheet now')->assertDontSee('Google Sheet synced 10 minutes ago.');
        $this->act($viewer)->post(route('admin.sheet.sync'))->assertForbidden();

        $syncer = $this->admin('staff', ['sheet.view', 'sheet.sync']);
        $this->act($syncer)->get(route('admin.sheet.index'))->assertSee('class="sx-sync-form', false)->assertSee(route('admin.sheet.sync'), false);
    }

    public function test_pressing_sync_takes_over_a_stuck_run_and_forgets_waiting_periods(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        // a stuck run still holding the lock, a run left "running", and the "wait a minute" / "stopped" markers
        $stuck = Cache::lock('sheet-sync', 900);
        $this->assertTrue($stuck->get());
        $old = SyncRun::create(['trigger' => 'schedule', 'direction' => 'pull', 'status' => 'running', 'started_at' => now()->subMinutes(2)]);
        Setting::set('sheet_sync_retry_after', now()->addMinutes(5)->toDateTimeString(), 'sheet');
        Setting::set('sheet_sync_stopped_modified', 'x', 'sheet');
        try {
            $this->sync();
            $this->fail('a plain run must refuse while another holds the lock');
        } catch (\App\Services\Sheet\SyncException $e) {
            $this->assertStringContainsString('Another sync is running', $e->getMessage());
        }

        $u = $this->admin('staff', ['sheet.view', 'sheet.sync']);
        $this->act($u)->from(route('admin.sheet.index'))->post(route('admin.sheet.sync'), ['back' => 1])->assertSessionHas('success');
        $this->assertSame('failed', $old->fresh()->status);
        $this->assertStringContainsString('pressed Sync now', $old->fresh()->message);
        $this->assertSame('', (string) Setting::get('sheet_sync_retry_after'));
        $this->assertSame('', (string) Setting::get('sheet_sync_stopped_modified'));
        $this->assertSame(1, Stay::count());
        $stuck->release();
    }

    public function test_pressing_sync_reads_the_sheet_again_even_when_it_looks_unchanged(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->assertNotNull($this->sync());
        $this->assertNull($this->sync(), 'an unchanged sheet is skipped by a plain run');
        $run = app(SheetSync::class)->run('manual', null, false, takeOver: true);
        $this->assertNotNull($run, 'Sync now reads it again');
        $this->assertSame('ok', $run->status);
    }

    public function test_a_failed_sync_turns_the_icon_amber_and_the_tip_says_why(): void
    {
        $this->room101();
        Setting::set('sheet_sync_error', 'Google refused access.', 'sheet');
        $this->act($this->admin())->get(route('admin.sheet.index'))->assertSee('sx-sync bad', false)->assertSee('Last Google Sheet sync failed: Google refused access. Click to try again.');
    }

    public function test_pressing_the_icon_syncs_and_returns_to_the_daily_sheet(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $u = $this->admin();
        $from = route('admin.sheet.index', ['building' => 'all']);
        $this->act($u)->from($from)->post(route('admin.sheet-setup.data.sync.run'), ['back' => 1])->assertRedirect($from)->assertSessionHas('success');
        $this->assertSame(1, Stay::count());
    }

    // ---- the ROOMS STATUS word is mirrored

    private function shownStatus(string $room): string
    {
        $stay = $this->stay($room)->fresh()->load('room', 'company', 'charges', 'allocations.payment');
        $row = ['stay' => $stay, 'state' => $stay->state(today()), 'fig' => $stay->figures(today())];

        return app(\App\Services\Sheet\SheetService::class)->roomStatus($row)->name;
    }

    public function test_the_rooms_status_word_in_the_sheet_is_what_the_system_shows(): void
    {
        $this->sheet([102 => $this->guest('DIASIVI', '2026-12-07', ['Q' => 'CONTINUE'])]);
        $this->sync();
        $this->assertSame('CONTINUE', $this->shownStatus('102'));

        $this->sheet([102 => $this->guest('DIASIVI', '2026-12-07', ['Q' => 'CHECKIN'])]); // changed to CHECKIN in the sheet, arrived 8 days ago
        $run = $this->sync();
        $this->assertSame('CHECKIN', $this->shownStatus('102'));
        $c = SyncChange::where('run_id', $run->id)->where('field', 'room status')->first();
        $this->assertSame(['CONTINUE', 'CHECKIN'], [$c->old_value, $c->new_value]);

        $this->sheet([102 => $this->guest('DIASIVI', '2026-12-07', ['Q' => 'CONTINUE'])]);
        $this->sync();
        $this->assertSame('CONTINUE', $this->shownStatus('102'));
        $this->assertSame(1, Stay::count());
    }

    public function test_a_status_word_the_system_does_not_know_becomes_a_status_once(): void
    {
        $this->sheet([101 => $this->guest('A', '2026-12-10', ['Q' => 'LATE ARRIVAL']), 102 => $this->guest('B', '2026-12-10', ['Q' => 'late arrival'])]);
        $this->sync();
        $this->assertSame(1, \App\Models\Sheet\Status::where('kind', 'room')->whereRaw('lower(name) = ?', ['late arrival'])->count());
        $this->assertSame('LATE ARRIVAL', $this->shownStatus('101'));
        $this->assertSame('LATE ARRIVAL', $this->shownStatus('102'));
    }

    public function test_a_room_blocked_here_is_unblocked_when_the_sheet_has_a_guest_in_it(): void
    {
        $b = Building::create(['name' => 'Main', 'code' => 'TB9']);
        $room = $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => '106', 'status' => 'blocked', 'block_reason' => 'House used']);
        $this->sheet([106 => $this->guest('KPANDIA SAMA', '2026-11-27')]);
        $run = $this->sync();
        $this->assertSame('active', $room->fresh()->status);
        $this->assertNotNull($this->stay('106', 'KPANDIA SAMA'), 'the guest is no longer refused');
        $this->assertSame(1, SyncChange::where('run_id', $run->id)->where('kind', 'room_unblocked')->count());
    }

    public function test_a_run_left_running_by_a_killed_process_is_closed_at_the_next_sync(): void
    {
        $old = SyncRun::create(['trigger' => 'command', 'status' => 'running', 'started_at' => now()->subHour()]);
        $recent = SyncRun::create(['trigger' => 'command', 'status' => 'running', 'started_at' => now()->subMinutes(2)]);
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->sync();
        $this->assertSame('failed', $old->fresh()->status);
        $this->assertSame('The sync was interrupted before it finished.', $old->fresh()->message);
        $this->assertSame('running', $recent->fresh()->status, 'a run that may still be going is left alone');
    }

    public function test_the_history_lists_the_last_twenty_runs_and_groups_unchanged_checks(): void
    {
        foreach (range(1, 25) as $i) {
            SyncRun::create(['trigger' => 'schedule', 'status' => 'ok', 'started_at' => now()->subMinutes(100 - $i), 'finished_at' => now(), 'message' => "run {$i}"]);
        }
        SyncRun::create(['trigger' => 'schedule', 'status' => 'unchanged', 'started_at' => now(), 'finished_at' => now(), 'message' => 'The Google Sheet had not changed.', 'counts' => ['repeats' => 11]]);
        $res = $this->act($this->admin())->get(route('admin.sheet-setup.data.sync.index'))->assertOk();
        $this->assertCount(20, $res->viewData('runs'));
        $res->assertSee('The Google Sheet had not changed.')->assertSee('×12')->assertSee('run 25')->assertDontSee('run 5<', false);
    }

    // ---- who edited the sheet

    public function test_a_run_remembers_who_last_edited_the_sheet_and_every_change_carries_the_name(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $run = $this->sync();
        $this->assertSame('Rita Sharma', $run->editor_name);
        $this->assertSame('2026-12-14 09:58:00', $run->edited_at->format('Y-m-d H:i:s'));
        $this->assertGreaterThan(0, SyncChange::where('run_id', $run->id)->count());
        $this->assertSame(0, SyncChange::where('run_id', $run->id)->where(fn ($q) => $q->whereNull('editor_name')->orWhere('editor_name', '!=', 'Rita Sharma'))->count());
    }

    public function test_a_removed_row_warning_names_who_last_edited_the_sheet(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST'), 102 => $this->guest('BETA GUEST')]);
        $this->sync();
        $this->editor = ['name' => 'Mohan Thapa', 'at' => '2026-12-14T09:59:30Z'];
        $this->sheet([101 => $this->guest('ALPHA GUEST')]); // BETA's row disappears, nothing says they left
        $this->sync();

        $w = SyncWarning::open()->first();
        $this->assertSame('Mohan Thapa', $w->editor_name);
        $this->assertSame('09:59', $w->edited_at->format('H:i'));
        $u = $this->admin();
        $this->act($u)->get(route('admin.sheet.index'))->assertSee('sheet last edited by')->assertSee('Mohan Thapa');
        $this->act($u)->get(route('admin.sheet.stays.show', $w->stay_id))->assertSee('the sheet was last edited by Mohan Thapa');
        $this->act($u)->get(route('admin.sheet-setup.data.sync.index'))->assertSee('Sheet last edited by')->assertSee('Mohan Thapa');
        $csv = $this->act($u)->get(route('admin.sheet-setup.data.sync.csv'))->streamedContent();
        $this->assertStringContainsString('Sheet last edited by', $csv);
        $this->assertStringContainsString('Mohan Thapa', $csv);
    }

    public function test_the_sync_works_when_google_does_not_say_who_edited(): void
    {
        $this->editor = null;
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $run = $this->sync();
        $this->assertSame('ok', $run->status);
        $this->assertNull($run->editor_name);
        $this->assertSame(1, Stay::count());
    }

    public function test_the_daily_sheet_header_names_who_last_edited_the_google_sheet(): void
    {
        $b = Building::create(['name' => 'BV' . uniqid()]);
        $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => '9101']);
        $u = $this->admin();
        $this->act($u)->get(route('admin.sheet.index'))->assertDontSee('Google Sheet last edited by');

        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->sync();
        $this->act($u)->get(route('admin.sheet.index'))->assertSee('Google Sheet last edited by')->assertSee('Rita Sharma')->assertSee('09:58');

        // the same file again: the name stays, even if Google would now answer with someone else
        $this->editor = ['name' => 'Someone Else', 'at' => '2026-12-14T09:59:00Z'];
        $this->sync();
        $this->act($u)->get(route('admin.sheet.index'))->assertSee('Rita Sharma')->assertDontSee('Someone Else');

        // a changed file updates it
        $this->sheet([101 => $this->guest('ALPHA GUEST'), 102 => $this->guest('BETA GUEST')]);
        $this->sync();
        $this->act($u)->get(route('admin.sheet.index'))->assertSee('Someone Else')->assertSee('09:59');
    }

    public function test_a_sheet_whose_editor_was_never_learned_asks_once_even_when_unchanged(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->sync();
        Setting::set('sheet_last_editor', '', 'sheet');
        Setting::set('sheet_last_edited_at', '', 'sheet'); // e.g. synced before this feature existed
        $this->assertNull($this->sync());
        $this->assertSame('Rita Sharma', Setting::get('sheet_last_editor'));
    }

    // ---- quiet refresh of the open Daily Sheet

    public function test_the_pulse_token_moves_only_when_a_sync_changed_something(): void
    {
        $u = $this->admin();
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $first = $this->act($u)->getJson(route('admin.sheet.pulse'))->assertOk()->json();
        $this->assertTrue($first['on']);

        $this->sync();
        $after = $this->act($u)->getJson(route('admin.sheet.pulse'))->json('token');
        $this->assertNotSame($first['token'], $after, 'a sync that changed rows moves the token');

        $this->assertNull($this->sync()); // the same file: nothing to apply
        $this->assertSame($after, $this->act($u)->getJson(route('admin.sheet.pulse'))->json('token'));

        $this->sheet([101 => $this->guest('ALPHA GUEST'), 102 => $this->guest('BETA GUEST')]);
        $this->sync();
        $this->assertNotSame($after, $this->act($u)->getJson(route('admin.sheet.pulse'))->json('token'));
    }

    public function test_the_pulse_carries_the_icon_text_and_needs_only_the_view_permission(): void
    {
        Setting::set('sheet_sync_checked_at', now()->subMinutes(3)->toDateTimeString(), 'sheet');
        $viewer = $this->admin('staff', ['sheet.view']);
        $j = $this->act($viewer)->getJson(route('admin.sheet.pulse'))->assertOk()->json();
        $this->assertSame('Google Sheet synced 3 minutes ago.', $j['tip']);
        $this->assertFalse($j['bad']);
        $this->act($this->admin('staff', ['rooms.view']))->getJson(route('admin.sheet.pulse'))->assertForbidden();

        Setting::set('sheet_sync_error', 'Google refused access.', 'sheet');
        $bad = $this->act($this->admin())->getJson(route('admin.sheet.pulse'))->json();
        $this->assertTrue($bad['bad']);
        $this->assertStringContainsString('Google refused access.', $bad['tip']);
    }

    public function test_the_page_carries_the_token_and_the_polling_hook(): void
    {
        $b = Building::create(['name' => 'BV' . uniqid()]);
        $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => '9201']);
        $u = $this->admin();
        $html = $this->act($u)->get(route('admin.sheet.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-sync-token="' . \App\Http\Controllers\Admin\Sheet\SheetController::pulseToken() . '"', $html);
        $this->assertStringContainsString('id="sxWarnings"', $html);
        $this->assertStringContainsString(json_encode(route('admin.sheet.pulse')), $html);
        $this->assertStringContainsString('window.sxQuietRefresh', $html);
    }

    // ---- the scheduled check every few seconds

    private function scheduled(): ?SyncRun
    {
        return app(SheetSync::class)->run('schedule');
    }

    public function test_a_scheduled_check_of_an_unchanged_sheet_is_one_small_call_and_no_download(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->scheduled();
        $this->assertSame(1, $this->fetched);
        $runs = SyncRun::count();

        foreach (range(1, 5) as $i) {
            $this->assertNull($this->scheduled());
        }
        $this->assertSame(1, $this->fetched, 'the file is not downloaded again while Google says it is unchanged');
        $this->assertSame($runs, SyncRun::count(), 'no run rows for quiet checks');
    }

    public function test_a_scheduled_check_downloads_when_the_modified_time_moves_or_after_five_minutes(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->scheduled();
        $this->assertSame(1, $this->fetched);

        $this->editor = ['name' => 'Mohan Thapa', 'at' => '2026-12-14T10:00:30Z'];   // someone edited
        $this->scheduled();
        $this->assertSame(2, $this->fetched);

        Carbon::setTestNow(now()->addMinutes(6));                                      // nothing edited, but the safety net
        $this->scheduled();
        $this->assertSame(3, $this->fetched);
        $this->scheduled();
        $this->assertSame(3, $this->fetched);
    }

    public function test_synced_guests_are_added_to_the_guest_list_once_with_the_google_sheet_source(): void
    {
        $this->sheet([101 => $this->guest('MR JEAN KASONGO'), 102 => $this->guest('Mrs. Ana  Lopez'), 103 => $this->guest('jean   kasongo', '2026-12-11')]);
        $run = $this->sync();

        $guests = \App\Models\Guest::where('source', 'google_sheet')->orderBy('id')->get();
        $this->assertSame(['Jean Kasongo', 'Ana Lopez'], $guests->map(fn ($g) => trim($g->first_name . ' ' . $g->last_name))->all(), 'titles dropped, the same name on two rows is one guest');
        $this->assertSame(['Mr', 'Mrs'], $guests->pluck('initials')->all(), 'the title is kept in its own column');
        $this->assertSame(['Mr', 'Mrs', 'Mr'], Stay::orderBy('id')->pluck('guest_initials')->all());
        $this->assertSame([$guests[0]->id, $guests[1]->id, $guests[0]->id], Stay::orderBy('id')->pluck('guest_id')->all(), 'each stay carries the id of its guest');
        $this->assertSame(['Jean Kasongo', 'Ana Lopez', 'Jean Kasongo'], Stay::orderBy('id')->pluck('guest_name')->all());
        $this->assertNull($guests[0]->email);
        $this->assertSame('Google Sheet', $guests[0]->sourceLabel());
        $this->assertStringContainsString('2 added to the guest list', $run->message);

        // a new sync with a changed sheet adds only the new name; nothing is duplicated
        $this->sheet([101 => $this->guest('MR JEAN KASONGO'), 102 => $this->guest('Mrs. Ana  Lopez'), 103 => $this->guest('jean   kasongo', '2026-12-11'), 104 => $this->guest('NEW PERSON')]);
        $this->sync(true);
        $this->assertSame(3, \App\Models\Guest::where('source', 'google_sheet')->count());
    }

    public function test_a_website_guest_with_the_same_name_is_not_merged_with_a_sheet_guest(): void
    {
        \App\Models\Guest::create(['first_name' => 'Jean', 'last_name' => 'Kasongo', 'email' => 'jean@example.test', 'source' => 'frontend']);
        $this->sheet([101 => $this->guest('MR JEAN KASONGO')]);
        $this->sync();
        $this->assertSame(1, \App\Models\Guest::where('source', 'google_sheet')->count());
        $this->assertSame(1, \App\Models\Guest::where('source', 'frontend')->count());
    }

    public function test_the_guest_list_shows_and_filters_by_source(): void
    {
        $this->sheet([101 => $this->guest('MR JEAN KASONGO')]);
        $this->sync();
        \App\Models\Guest::create(['first_name' => 'Web', 'last_name' => 'Visitor', 'email' => 'web@example.test', 'source' => 'frontend']);
        \App\Models\Guest::create(['first_name' => 'Desk', 'last_name' => 'Person', 'email' => 'desk@example.test', 'source' => 'staff']);
        $u = $this->admin();

        $page = $this->act($u)->get(route('admin.guests.index'))->assertOk();
        $page->assertSee('Google Sheet')->assertSee('Frontend')->assertSee('Staff entry')->assertSee('Jean Kasongo');
        $only = $this->act($u)->get(route('admin.guests.index', ['source' => 'google_sheet']))->assertOk();
        $only->assertSee('Jean Kasongo')->assertDontSee('web@example', false)->assertDontSee('Desk Person')->assertDontSee('Web Visitor');
        $this->act($u)->get(route('admin.guests.show', \App\Models\Guest::where('source', 'google_sheet')->first()))->assertOk()->assertSee('Google Sheet');
        // two guests with no email are fine (the unique index allows several NULLs)
        $this->assertSame(0, \App\Models\Guest::whereNotNull('email')->where('source', 'google_sheet')->count());
    }

    public function test_a_manual_sync_always_downloads(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->scheduled();
        $this->sync();
        $this->assertSame(2, $this->fetched);
    }

    public function test_after_a_failure_scheduled_checks_wait_a_minute_but_a_manual_sync_does_not(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->fail = 'Google did not answer in time.';
        $this->assertSame('failed', $this->scheduled()->status);
        $this->assertSame(1, $this->fetched);

        $this->assertNull($this->scheduled());
        Carbon::setTestNow(now()->addSeconds(30));
        $this->assertNull($this->scheduled());
        $this->assertSame(1, $this->fetched, 'no new attempt within the minute');

        Carbon::setTestNow(now()->addSeconds(40));
        $this->scheduled();
        $this->assertSame(2, $this->fetched, 'tries again after a minute');

        $this->fail = null;
        $this->assertSame('ok', $this->sync()->status);   // Sync now is never held back
        $this->assertSame('', (string) Setting::get('sheet_sync_retry_after'));
    }

    public function test_a_stopped_run_is_not_asked_again_until_the_sheet_changes(): void
    {
        foreach (range(101, 112) as $n) {
            $rooms[$n] = $this->guest("GUEST {$n}", '2026-12-10');
        }
        $this->sheet($rooms);
        $this->scheduled();
        $this->sheet([101 => $this->guest('GUEST 101', '2026-12-10')]);   // 11 of 12 rows vanish at once
        $this->editor = ['name' => 'Mohan Thapa', 'at' => '2026-12-14T10:05:00Z'];
        $this->assertSame('stopped', $this->scheduled()->status);
        $fetched = $this->fetched;

        $this->assertNull($this->scheduled());
        $this->assertNull($this->scheduled());
        $this->assertSame($fetched, $this->fetched, 'waits for a person instead of asking Google every few seconds');

        $this->editor = ['name' => 'Mohan Thapa', 'at' => '2026-12-14T10:06:00Z'];   // the sheet is edited again
        $this->scheduled();
        $this->assertSame($fetched + 1, $this->fetched);
    }

    public function test_changing_the_sheet_address_forgets_the_markers(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->scheduled();
        $this->assertNotSame('', Setting::get('sheet_sync_modified_at'));
        $this->act($this->admin())->post(route('admin.sheet-setup.data.sync.settings'), ['sheet' => 'https://docs.google.com/spreadsheets/d/AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA/edit', 'automatic' => 1])->assertSessionHasNoErrors();
        $this->assertSame('', (string) Setting::get('sheet_sync_modified_at'));
        $this->assertSame('', (string) Setting::get('sheet_sync_hash'));
    }

    public function test_a_scheduled_download_gets_thirty_seconds_and_a_manual_one_is_patient(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->scheduled();
        $this->sync(true);
        $this->assertSame([30, null], $this->limits());
    }

    public function test_a_slow_google_is_tried_again_at_the_next_scheduled_check_not_after_a_minute(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST')]);
        $this->failTransient = true;
        $this->fail = 'Google did not answer in time (the download took longer than 30 seconds).';
        $this->assertSame('failed', $this->scheduled()->status);
        $this->assertSame('', (string) Setting::get('sheet_sync_retry_after'), 'no waiting period for a timeout');

        Carbon::setTestNow(now()->addSeconds(5));
        $this->fail = null;
        $this->failTransient = false;
        $this->assertSame('ok', $this->scheduled()->status, 'the very next check runs');
    }

    public function test_an_invoiced_charge_emptied_and_refilled_in_the_sheet_is_not_billed_twice(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST', '2026-12-10', ['K' => 46])]);
        $this->sync();
        $stay = $this->stay('101');
        $charge = Charge::where('stay_id', $stay->id)->where('kind', 'resto')->firstOrFail();
        $admin = User::create(['name' => 'Super', 'email' => uniqid('sy') . '@example.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'is_active' => true]);
        app(StayBilling::class)->issue($stay, ['issue_date' => '2026-12-14', 'charge_ids' => [$charge->id]], $admin);

        $this->sheet([101 => $this->guest('ALPHA GUEST', '2026-12-10')]);          // the cell is emptied
        $this->sync();
        $this->assertEquals(0, (float) $charge->fresh()->amount);
        $this->sheet([101 => $this->guest('ALPHA GUEST', '2026-12-10', ['K' => 46])]);   // and typed again
        $this->sync();

        $this->assertSame([], app(StayBilling::class)->unbilled($stay->fresh())['charges']);
        $this->assertSame(1, Charge::where('stay_id', $stay->id)->where('kind', 'resto')->count());
    }

    // ------------------------------------------------------------ "Moved": a removed row that was really a room move

    private function roomNo(string $number): Room
    {
        return Room::whereHas('building', fn ($q) => $q->where('code', 'TB9'))->where('number', $number)->firstOrFail();
    }

    /** Guest synced in 101, then the sheet empties 101 and (optionally) types them into 102. */
    private function movedInTheSheet(array $before, ?array $after, ?string $from = null): Stay
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST', '2026-12-10', $before), 102 => ['Q' => 'EMPTY']]);
        $this->sync();
        $stay = $this->stay('101');
        $this->sheet([101 => ['Q' => 'EMPTY'], 102 => $after === null ? ['Q' => 'EMPTY'] : $this->guest('ALPHA GUEST', $from ?? '2026-12-10', $after)]);
        $this->sync();

        return $stay;
    }

    private function moved(Stay $stay, string $to, array $more = [], ?\App\Models\User $u = null)
    {
        $w = SyncWarning::where('stay_id', $stay->id)->firstOrFail();

        return $this->act($u ?? $this->admin())->from(route('admin.sheet.index'))->post(route('admin.sheet.sync-warnings.moved', $w), $more + ['to_room_id' => $this->roomNo($to)->id, 'moved_on' => '2026-12-14']);
    }

    private function sums(Stay $stay): array
    {
        $stay = $stay->fresh();

        return ['resto' => (float) Charge::where('stay_id', $stay->id)->where('kind', 'resto')->sum('amount'), 'paid' => (float) \App\Models\Sheet\PaymentAllocation::where('stay_id', $stay->id)->sum('amount')];
    }

    public function test_the_options_point_at_the_room_the_sheet_now_shows_the_guest_in(): void
    {
        $stay = $this->movedInTheSheet(['K' => 50, 'N' => 100], ['K' => 50, 'N' => 100]);
        $this->assertSame(2, Stay::count(), 'the sync cannot know it was a move');

        $w = SyncWarning::where('stay_id', $stay->id)->firstOrFail();
        $json = $this->act($this->admin())->getJson(route('admin.sheet.sync-warnings.rooms', $w))->assertOk()->json();
        $this->assertSame($this->roomNo('102')->id, $json['suggested']);
        $this->assertFalse($json['same'][$this->roomNo('102')->id]['choose'], 'the same amounts were simply carried over');
        $states = collect($json['buildings'])->flatMap(fn ($b) => collect($b['floors'])->flatMap(fn ($f) => $f['rooms']))->pluck('state', 'number');
        $this->assertSame('same', $states['102']);
        $this->assertArrayNotHasKey('101', $states->all(), 'not the room they are already in');
    }

    public function test_moved_joins_the_new_row_to_the_stay_without_counting_money_twice(): void
    {
        $stay = $this->movedInTheSheet(['K' => 50, 'N' => 100, 'R' => '8017'], ['K' => 50, 'N' => 100, 'R' => '8017']);
        Setting::set('sheet_push_mode', 'on', 'sheet');

        $this->moved($stay, '102')->assertRedirect()->assertSessionHas('success');

        $this->assertSame(1, Stay::count());
        $kept = Stay::first();
        $this->assertSame($stay->id, $kept->id);
        $this->assertSame($this->roomNo('102')->id, $kept->room_id);
        $this->assertSame(['resto' => 50.0, 'paid' => 100.0], $this->sums($kept));
        $this->assertSame(['8017'], $kept->factures()->pluck('number')->all());
        $this->assertSame('moved', SyncWarning::where('stay_id', $kept->id)->first()->resolution);
        $move = $kept->moves()->first();
        $this->assertSame('2026-12-14', $move->moved_on->toDateString());
        $this->assertStringContainsString('Google Sheet', $move->reason);
        $this->assertSame(0, \App\Models\Sheet\PushItem::count(), 'nothing is written back to (or cleared from) the sheet');

        // the row in the new room keeps feeding the same stay
        $this->sheet([101 => ['Q' => 'EMPTY'], 102 => $this->guest('ALPHA GUEST', '2026-12-10', ['K' => 80, 'N' => 100, 'R' => '8017'])]);
        $this->sync();
        $this->assertSame(1, Stay::count());
        $this->assertSame(['resto' => 80.0, 'paid' => 100.0], $this->sums($kept));
    }

    public function test_different_amounts_on_the_new_row_have_to_be_said_to_be_the_same_money_or_extra(): void
    {
        $stay = $this->movedInTheSheet(['K' => 50, 'N' => 100], ['K' => 20], '2026-12-14');

        $this->moved($stay, '102')->assertSessionHas('error');
        $this->assertSame(2, Stay::count(), 'nothing happens until it is said');

        $this->moved($stay, '102', ['amounts' => 'added'])->assertSessionHas('success');
        $kept = Stay::first();
        $this->assertSame(1, Stay::count());
        $this->assertSame('2026-12-10', $kept->arrival_date->toDateString(), 'one continuous stay from the first arrival');
        $this->assertSame(['resto' => 70.0, 'paid' => 100.0], $this->sums($kept), 'the payment the new row does not show is kept');

        $this->sheet([101 => ['Q' => 'EMPTY'], 102 => $this->guest('ALPHA GUEST', '2026-12-14', ['K' => 35])]);
        $this->sync();
        $this->assertSame(['resto' => 85.0, 'paid' => 100.0], $this->sums($kept));

        // a corrected date on the new row does not shorten the stay
        $this->sheet([101 => ['Q' => 'EMPTY'], 102 => $this->guest('ALPHA GUEST', '2026-12-13', ['K' => 35])]);
        $this->sync();
        $this->assertSame(1, Stay::count());
        $this->assertSame('2026-12-10', Stay::first()->arrival_date->toDateString());
    }

    public function test_amounts_that_were_carried_over_replace_the_old_ones_on_the_same_line(): void
    {
        $stay = $this->movedInTheSheet(['K' => 50, 'N' => 100], ['K' => 65, 'N' => 150], '2026-12-14');
        $line = Charge::where('stay_id', $stay->id)->first();

        $this->moved($stay, '102', ['amounts' => 'carried'])->assertSessionHas('success');

        $this->assertSame(['resto' => 65.0, 'paid' => 150.0], $this->sums($stay));
        $this->assertSame([$line->id], Charge::where('stay_id', $stay->id)->pluck('id')->all(), 'the same charge line, so an invoice that billed it still knows it');
    }

    public function test_a_move_the_sheet_does_not_show_yet_is_picked_up_when_the_row_is_typed_in(): void
    {
        $stay = $this->movedInTheSheet(['K' => 50, 'N' => 100], null);

        $this->moved($stay, '102')->assertSessionHas('success');
        $this->assertSame($this->roomNo('102')->id, $stay->fresh()->room_id);

        $this->sheet([101 => ['Q' => 'EMPTY'], 102 => $this->guest('ALPHA GUEST', '2026-12-14')]);
        $run = $this->sync();
        $this->assertSame(1, Stay::count(), 'no second guest and no "room taken"');
        $this->assertSame(0, $run->counts['skipped']);
        $this->assertSame(['resto' => 50.0, 'paid' => 100.0], $this->sums($stay), 'an empty new row does not wipe what was there');
        $this->assertSame('2026-12-10', $stay->fresh()->arrival_date->toDateString());
    }

    public function test_the_old_room_can_take_a_new_guest_without_renaming_the_one_who_moved(): void
    {
        $stay = $this->movedInTheSheet(['K' => 50], ['K' => 50]);
        $this->moved($stay, '102')->assertSessionHas('success');

        $this->sheet([101 => $this->guest('BETA PERSON', '2026-12-10'), 102 => $this->guest('ALPHA GUEST', '2026-12-10', ['K' => 50])]);
        $this->sync();

        $this->assertSame(2, Stay::count());
        $this->assertSame('Alpha Guest', $stay->fresh()->guest_name);
        $this->assertSame('Beta Person', $this->stay('101')->guest_name);
    }

    public function test_moved_needs_the_move_permission_and_a_room_that_is_not_somebody_elses(): void
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST'), 103 => $this->guest('GAMMA OTHER')]);
        $this->sync();
        $stay = $this->stay('101');
        $this->sheet([101 => ['Q' => 'EMPTY'], 103 => $this->guest('GAMMA OTHER')]);
        $this->sync();
        $w = SyncWarning::where('stay_id', $stay->id)->firstOrFail();

        $status = $this->admin('staff', ['sheet.view', 'sheet.sync_warnings', 'sheet.status']);
        $this->act($status)->get(route('admin.sheet.index', ['building' => 'all']))->assertSee('Dealt with')->assertDontSee('data-moved=', false);
        $this->moved($stay, '103', [], $status)->assertForbidden();
        $this->act($status)->getJson(route('admin.sheet.sync-warnings.rooms', $w))->assertForbidden();

        $mover = $this->admin('staff', ['sheet.view', 'sheet.sync_warnings', 'sheet.move']);
        $this->act($mover)->get(route('admin.sheet.index', ['building' => 'all']))->assertSee('data-moved=', false)->assertSee('id="sxMoved"', false);
        $this->moved($stay, '103', [], $mover)->assertSessionHas('error');
        $this->assertNull($w->fresh()->resolved_at);
        $this->assertSame('101', $stay->fresh()->room->number);
    }

    public function test_moved_keeps_the_names_of_everyone_on_both_records(): void
    {
        $stay = $this->movedInTheSheet([], []);
        $second = Stay::where('room_id', $this->roomNo('102')->id)->firstOrFail();
        $stay->people()->create(['name' => 'Jean Kabila']);
        $second->people()->create(['name' => 'jean kabila']);   // typed on both: once is enough
        $second->people()->create(['name' => 'Ana Paul']);

        $this->moved($stay, '102')->assertSessionHas('success');

        $this->assertSame(['Jean Kabila', 'Ana Paul'], $stay->people()->pluck('name')->all());
        $this->assertSame(3, $stay->refresh()->pax);
    }

    // ------------------------------------------------------------ two people in the name column ("A & B", "A and B")

    private function people(Stay $stay): array
    {
        return $stay->fresh()->people()->pluck('name')->all();
    }

    public function test_a_name_with_two_people_is_the_main_guest_and_a_person_in_the_room(): void
    {
        $this->sheet([
            101 => $this->guest('Mr Mayala BANDA & Mrs Simakala Mutombo', '2026-12-10', ['D' => 1]),
            102 => $this->guest('Jean Paul and Ana Maria', '2026-12-10', ['D' => 4]),
        ]);
        $run = $this->sync();

        $a = $this->stay('101');
        $this->assertSame('Mayala Banda', $a->guest_name);
        $this->assertSame('Mr', $a->guest_initials);
        $this->assertSame(['Simakala Mutombo'], $this->people($a));
        $this->assertSame('Mrs', $a->people()->first()->initials);
        $this->assertSame(2, $a->fresh()->pax, 'the sheet says 1 but two people are named');
        $this->assertSame(0, $a->fresh()->unnamed(), 'nobody is left unnamed');

        $b = $this->stay('102');
        $this->assertSame('Jean Paul', $b->guest_name);
        $this->assertSame(['Ana Maria'], $this->people($b));
        $this->assertSame(4, $b->fresh()->pax, 'a bigger number in the sheet is kept');
        $this->assertSame(2, $run->counts['created']);
        $this->assertNull(Stay::where('guest_name', 'like', '%&%')->first(), 'the combined text is never stored as a guest');
    }

    public function test_the_same_row_read_again_adds_nobody_twice_and_logs_nothing(): void
    {
        $this->sheet([101 => $this->guest('Mayala Banda & Simakala Mutombo', '2026-12-10', ['D' => 2])]);
        $this->sync();
        $stay = $this->stay('101');

        $this->sync(true);   // forced: the whole sheet is read again
        $this->sheet([101 => $this->guest('Mayala Banda & Simakala Mutombo', '2026-12-10', ['D' => 2, 'K' => 30])]);   // another cell changes
        $run = $this->sync();

        $this->assertSame(['Simakala Mutombo'], $this->people($stay));
        $this->assertSame(1, $stay->people()->count());
        $this->assertSame(1, \App\Models\Guest::where('first_name', 'Simakala')->count(), 'one guest-list entry for the second person');
        $this->assertSame([], SyncChange::where('run_id', $run->id)->whereIn('field', ['guest', 'people'])->pluck('id')->all());
    }

    public function test_a_person_staff_deleted_or_renamed_is_not_brought_back_or_overwritten_while_the_cell_is_unchanged(): void
    {
        $this->sheet([101 => $this->guest('Mayala Banda & Simakala Mutombo', '2026-12-10', ['D' => 2])]);
        $this->sync();
        $stay = $this->stay('101');

        // staff correct the spelling of the second person, and later remove the main guest's name change too
        $stay->people()->first()->update(['name' => 'Simakala M. Mutombo']);
        $stay->update(['guest_name' => 'Mayala B. Banda']);
        $this->sheet([101 => $this->guest('Mayala Banda & Simakala Mutombo', '2026-12-10', ['D' => 2, 'K' => 10])]);
        $this->sync();
        $this->assertSame(['Simakala M. Mutombo'], $this->people($stay));
        $this->assertSame('Mayala B. Banda', $stay->fresh()->guest_name);

        // staff take the second person out: another cell changing in the sheet does not put them back
        $stay->people()->delete();
        $stay->update(['pax' => 1]);
        $this->sheet([101 => $this->guest('Mayala Banda & Simakala Mutombo', '2026-12-10', ['D' => 2, 'K' => 20])]);
        $this->sync();
        $this->assertSame([], $this->people($stay));
        $this->assertSame('Mayala B. Banda', $stay->fresh()->guest_name);
    }

    public function test_the_sheet_changing_the_names_changes_them_here(): void
    {
        $this->sheet([101 => $this->guest('Mayala Banda & Simakala Mutombo', '2026-12-10', ['D' => 2])]);
        $this->sync();
        $stay = $this->stay('101');

        $this->sheet([101 => $this->guest('Mayala Banda & Ana Maria', '2026-12-10', ['D' => 2])]);
        $run = $this->sync();
        $this->assertSame('Mayala Banda', $stay->fresh()->guest_name);
        $this->assertSame(['Simakala Mutombo', 'Ana Maria'], $this->people($stay), 'a name is never lost: the new one is added next to the old');
        $this->assertSame(['Ana Maria'], SyncChange::where('run_id', $run->id)->where('field', 'people')->pluck('new_value')->all());

        // a different first person is a different main guest, the names still in the cell stay
        $this->sheet([101 => $this->guest('Peter Kasa & Ana Maria', '2026-12-10', ['D' => 2])]);
        $this->sync();
        $this->assertSame('Peter Kasa', $stay->fresh()->guest_name);
        $this->assertSame(1, Stay::count(), 'still one stay');
        $this->assertContains('Ana Maria', $this->people($stay));
    }

    public function test_a_second_person_staff_already_typed_is_not_added_again(): void
    {
        $this->sheet([101 => $this->guest('Mayala Banda', '2026-12-10', ['D' => 2])]);
        $this->sync();
        $stay = $this->stay('101');
        $stay->people()->create(['name' => 'Simakala Mutombo']);

        $this->sheet([101 => $this->guest('Mayala Banda & MR SIMAKALA MUTOMBO', '2026-12-10', ['D' => 2])]);
        $this->sync();

        $this->assertSame(['Simakala Mutombo'], $this->people($stay));
        $this->assertSame('Mayala Banda', $stay->fresh()->guest_name);
    }

    public function test_the_people_swapped_in_the_cell_do_not_rename_anybody(): void
    {
        $this->sheet([101 => $this->guest('Mayala Banda & Simakala Mutombo', '2026-12-10', ['D' => 2])]);
        $this->sync();
        $stay = $this->stay('101');

        $this->sheet([101 => $this->guest('Simakala Mutombo & Mayala Banda', '2026-12-10', ['D' => 2])]);
        $this->sync();

        $this->assertSame('Mayala Banda', $stay->fresh()->guest_name);
        $this->assertSame(['Simakala Mutombo'], $this->people($stay));
        $this->assertSame(1, Stay::count());
    }

    public function test_more_than_two_names_all_become_people_and_pax_follows(): void
    {
        $this->sheet([101 => $this->guest('Ana Paul, Ben Ray & Cleo Sun', '2026-12-10', ['D' => 1])]);
        $this->sync();
        $stay = $this->stay('101');

        $this->assertSame('Ana Paul', $stay->guest_name);
        $this->assertSame(['Ben Ray', 'Cleo Sun'], $this->people($stay));
        $this->assertSame(3, $stay->fresh()->pax);
    }

    public function test_names_that_are_not_two_guests_stay_one_name(): void
    {
        $this->sheet([
            101 => $this->guest('Smith and Sons', '2026-12-10'),
            102 => $this->guest('Mr & Mrs John Smith', '2026-12-10'),
            103 => $this->guest('Bell & Co', '2026-12-10'),
            104 => $this->guest('Smith, John', '2026-12-10'),
        ]);
        $this->sync();

        $this->assertSame('Smith And Sons', $this->stay('101')->guest_name);
        $this->assertSame('John Smith', $this->stay('102')->guest_name);
        $this->assertSame('Mr Mrs', $this->stay('102')->guest_initials);
        $this->assertSame('Bell & Co', $this->stay('103')->guest_name);
        $this->assertSame('Smith, John', $this->stay('104')->guest_name);
        $this->assertSame(0, \App\Models\Sheet\StayPerson::count());
    }

    public function test_a_stay_that_was_stored_with_the_combined_name_is_split_once_and_never_again(): void
    {
        $this->sheet([101 => $this->guest('Mayala Banda & Simakala Mutombo', '2026-12-10', ['D' => 2])]);
        $this->sync();
        $stay = $this->stay('101');

        // what an earlier version of the sync left: the whole cell as the guest, no people, no marker on the row
        $stay->people()->delete();
        $stay->update(['guest_name' => 'Mayala Banda & Simakala Mutombo', 'guest_initials' => null]);
        $link = \App\Models\Sheet\SyncLink::where('stay_id', $stay->id)->firstOrFail();
        $state = $link->last_state;
        unset($state['split']);
        $link->update(['last_state' => $state, 'row_hash' => sha1('before the split existed')]);
        Setting::set('sheet_sync_hash', '', 'sheet');

        $run = $this->sync();
        $this->assertSame('Mayala Banda', $stay->fresh()->guest_name);
        $this->assertSame(['Simakala Mutombo'], $this->people($stay));
        $change = SyncChange::where('run_id', $run->id)->where('field', 'guest')->first();
        $this->assertSame('Mayala Banda & Simakala Mutombo', $change->old_value, 'the sync history keeps the old name, so it can be put back by hand');

        // staff put the combined name back on purpose: the sheet does not undo that
        $stay->refresh()->update(['guest_name' => 'Mayala Banda & Simakala Mutombo']);
        $stay->people()->delete();
        $this->sheet([101 => $this->guest('Mayala Banda & Simakala Mutombo', '2026-12-10', ['D' => 2, 'K' => 5])]);
        $this->sync();
        $this->assertSame('Mayala Banda & Simakala Mutombo', $stay->fresh()->guest_name);
        $this->assertSame([], $this->people($stay));
    }

    public function test_the_second_person_does_not_make_the_row_look_like_another_guest(): void
    {
        $this->sheet([101 => $this->guest('Mayala Banda & Simakala Mutombo', '2026-12-10', ['D' => 2])]);
        $this->sync();
        $stay = $this->stay('101');

        // the arrival date is corrected: still one stay, not a removal plus a new guest
        $this->sheet([101 => $this->guest('Mayala Banda & Simakala Mutombo', '2026-12-11', ['D' => 2])]);
        $this->sync();
        $this->assertSame(1, Stay::count());
        $this->assertSame('2026-12-11', $stay->fresh()->arrival_date->toDateString());
        $this->assertSame(0, SyncWarning::count());

        // the row goes away after check-out: nothing odd either
        $this->sheet([101 => ['Q' => 'EMPTY']]);
        $this->sync();
        $this->assertSame(1, SyncWarning::count(), 'removed without check-out: the usual warning, for the main guest');
        $this->assertSame('Mayala Banda', SyncWarning::first()->stay->guest_name);
    }

    // ------------------------------------------------------------ the removed-row banner offers the merge

    private function mergeForm(Stay $stay, string $to, array $more = [], ?\App\Models\User $u = null)
    {
        return $this->act($u ?? $this->admin())->from(route('admin.sheet.index'))->post(route('admin.sheet.stays.move', $stay), $more + ['to_room_id' => $this->roomNo($to)->id, 'moved_on' => '2026-12-14', 'reason' => 'Moved in the Google Sheet']);
    }

    public function test_the_banner_says_where_the_guest_looks_to_have_moved_and_offers_the_merge(): void
    {
        $this->movedInTheSheet(['K' => 50, 'N' => 100], ['K' => 50, 'N' => 100]);
        $this->assertSame(2, Stay::count(), 'the sync cannot know it was a move: it changes nothing by itself');
        $url = route('admin.sheet.index', ['building' => 'all']);

        $this->act($this->admin('staff', ['sheet.view', 'sheet.sync_warnings', 'sheet.move']))->get($url)->assertOk()
            ->assertSee('Looks like they moved to')->assertSee('Merge into 102')->assertSee('removed from the Google Sheet without check-out information');
        $this->act($this->admin('staff', ['sheet.view', 'sheet.sync_warnings']))->get($url)->assertOk()
            ->assertSee('removed from the Google Sheet without check-out information')->assertDontSee('Looks like they moved to')->assertDontSee('Merge into 102');
        $this->assertSame(2, Stay::count());
    }

    public function test_the_banner_does_not_offer_a_one_click_merge_when_the_amounts_differ_or_it_is_another_guest(): void
    {
        $this->movedInTheSheet(['K' => 50], ['K' => 70]);
        $url = route('admin.sheet.index', ['building' => 'all']);
        $this->act($this->admin())->get($url)->assertSee('Looks like they moved to')->assertDontSee('Merge into 102')->assertSee('use Move');
    }

    public function test_a_different_arrival_date_in_the_new_room_is_not_offered_as_a_move(): void
    {
        $this->movedInTheSheet(['K' => 50], ['K' => 50], '2026-12-11');
        $this->act($this->admin())->get(route('admin.sheet.index', ['building' => 'all']))->assertSee('removed from the Google Sheet without check-out information')->assertDontSee('Looks like they moved to');
    }

    public function test_one_click_merge_from_the_banner_leaves_one_stay_and_the_next_sync_neither_duplicates_nor_warns(): void
    {
        $old = $this->movedInTheSheet(['K' => 50, 'N' => 100], ['K' => 50, 'N' => 100]);
        $new = $this->stay('102');

        $this->mergeForm($old, '102')->assertSessionHas('success');

        $this->assertNull(Stay::find($old->id));
        $this->assertSame(1, Stay::count());
        $this->assertSame(0, SyncWarning::count(), 'the warning went with the record');
        $this->assertSame(['resto' => 50.0, 'paid' => 100.0], $this->sums($new), 'the sheet showed the same money in both rows: counted once');
        $this->assertSame(0, \App\Models\Sheet\SyncLink::where('stay_id', $old->id)->count());

        $this->sync();   // the sheet is unchanged: 101 empty, the guest in 102
        $this->assertSame(1, Stay::count(), 'no second record');
        $this->assertSame(0, SyncWarning::count(), 'no stray warning');
        $this->assertSame(['resto' => 50.0, 'paid' => 100.0], $this->sums($new));
        $this->assertSame($new->id, $this->stay('102')->id);
        $this->assertNull($this->stay('101'));

        $this->sync(true);   // and a forced re-read of every row changes nothing either
        $this->assertSame(1, Stay::count());
        $this->assertSame(0, SyncWarning::count());
        $this->assertSame(['resto' => 50.0, 'paid' => 100.0], $this->sums($new));
    }

    public function test_merging_by_hand_when_the_sheet_amounts_differ_needs_the_choice_and_keeps_the_new_rows_amounts_when_carried(): void
    {
        $old = $this->movedInTheSheet(['K' => 50], ['K' => 70]);
        $new = $this->stay('102');

        $this->mergeForm($old, '102')->assertSessionHas('error');
        $this->assertSame(2, Stay::count());

        $this->mergeForm($old, '102', ['amounts' => 'carried'])->assertSessionHas('success');
        $this->assertSame(['resto' => 70.0, 'paid' => 0.0], $this->sums($new));
        $this->sync();
        $this->assertSame(1, Stay::count());
        $this->assertSame(['resto' => 70.0, 'paid' => 0.0], $this->sums($new), 'the row still says 70: nothing to apply');
    }

    // ------------------------------------------------------------ a super admin's Force: keep the moving record, in the target room

    private function forceMerge(Stay $mover, string $to, array $more = [])
    {
        return $this->act($this->admin())->from(route('admin.sheet.index'))->post(route('admin.sheet.stays.move', $mover), $more + ['to_room_id' => $this->roomNo($to)->id, 'moved_on' => '2026-12-14', 'reason' => 'Moved in the Google Sheet', 'force' => '1']);
    }

    /** A guest synced in 101 (arrived 10/12, rent 80), then the sheet empties 101 and types the same name into 102 with another arrival date and rent. */
    private function movedWithAnotherDate(): array
    {
        $this->sheet([101 => $this->guest('ALPHA GUEST', '2026-12-10', ['K' => 50, 'N' => 100]), 102 => ['Q' => 'EMPTY']]);
        $this->sync();
        $mover = $this->stay('101');
        $this->sheet([101 => ['Q' => 'EMPTY'], 102 => $this->guest('ALPHA GUEST', '2026-12-11', ['K' => 50, 'N' => 100, 'H' => 60])]);
        $this->sync();

        return [$mover, $this->stay('102')];
    }

    private function changesOf(?SyncRun $run): int
    {
        return $run ? SyncChange::where('run_id', $run->id)->count() : 0;
    }

    public function test_keeping_the_moving_record_the_next_sync_is_a_no_op_and_the_survivor_keeps_its_own_dates_and_rent(): void
    {
        [$mover, $target] = $this->movedWithAnotherDate();
        $this->assertSame(2, Stay::count());
        $this->assertSame(1, SyncWarning::count(), 'the guest\'s own row (101) is gone: the usual warning');
        $this->assertNotSame($mover->arrival_date->toDateString(), $target->arrival_date->toDateString(), 'not "the same guest": the arrival dates differ');
        $this->act($this->admin())->from(route('admin.sheet.index'))->post(route('admin.sheet.stays.move', $mover), ['to_room_id' => $this->roomNo('102')->id, 'moved_on' => '2026-12-14', 'reason' => 'Moved in the sheet'])->assertSessionHas('error');

        $this->forceMerge($mover, '102', ['keep' => 'mover'])->assertSessionHas('success');

        $kept = $mover->fresh();
        $this->assertSame(1, Stay::count());
        $this->assertNull(Stay::find($target->id));
        $this->assertSame($this->roomNo('102')->id, $kept->room_id);
        $this->assertSame('2026-12-10', $kept->arrival_date->toDateString());
        $this->assertSame(80.0, (float) $kept->rate);
        $this->assertSame(['resto' => 50.0, 'paid' => 100.0], $this->sums($kept), 'the sheet showed the same money on both rows: once');
        $this->assertSame(0, SyncWarning::count());
        $link = \App\Models\Sheet\SyncLink::where('kind', 'stay')->get();
        $this->assertCount(1, $link);
        $this->assertSame($kept->id, $link[0]->stay_id);
        $this->assertSame('s|tb9|102|2026-12-11', $link[0]->key, 'the row of room 102 as the sheet has it');
        $this->assertNull(\App\Models\Sheet\SyncLink::where('stay_id', $kept->id)->whereNotNull('gone_at')->first());

        foreach ([false, true] as $force) {   // a normal pull, then a forced re-read of every row
            $run = $this->sync($force);
            $this->assertSame(1, Stay::count(), 'no third stay');
            $this->assertSame(0, SyncWarning::count(), 'no removed-row warning');
            $this->assertSame(0, $this->changesOf($run), 'nothing is reported: the sheet did not change');
            $fresh = $kept->fresh();
            $this->assertSame($this->roomNo('102')->id, $fresh->room_id);
            $this->assertSame('2026-12-10', $fresh->arrival_date->toDateString(), 'the sheet row says 11/12: the survivor\'s own date is not overwritten');
            $this->assertSame(80.0, (float) $fresh->rate, 'nor its rent (the row says 60)');
            $this->assertSame(['resto' => 50.0, 'paid' => 100.0], $this->sums($fresh));
            $this->assertSame(1, \App\Models\Sheet\SyncLink::where('kind', 'stay')->count());
        }

        // the row is the survivor's from now on: a change in the sheet is applied to it, and only that change
        $this->sheet([101 => ['Q' => 'EMPTY'], 102 => $this->guest('ALPHA GUEST', '2026-12-11', ['K' => 70, 'N' => 100, 'H' => 60])]);
        $this->sync();
        $this->assertSame(['resto' => 70.0, 'paid' => 100.0], $this->sums($kept));
        $this->assertSame(80.0, (float) $kept->fresh()->rate);
        $this->assertSame('2026-12-10', $kept->fresh()->arrival_date->toDateString());
        $this->assertSame(1, Stay::count());

        $this->sheet([101 => ['Q' => 'EMPTY'], 102 => $this->guest('ALPHA GUEST', '2026-12-11', ['K' => 70, 'N' => 100, 'H' => 90])]);
        $this->sync();
        $this->assertSame(90.0, (float) $kept->fresh()->rate, 'a rent that changes in the sheet still wins for that field');
        $this->assertSame(1, Stay::count());
    }

    public function test_keeping_the_rooms_record_the_next_sync_is_a_no_op_too(): void
    {
        [$mover, $target] = $this->movedWithAnotherDate();

        $this->forceMerge($mover, '102', ['keep' => 'target'])->assertSessionHas('success');

        $this->assertNull(Stay::find($mover->id));
        $this->assertSame(1, Stay::count());
        $kept = $target->fresh();
        $this->assertSame('2026-12-11', $kept->arrival_date->toDateString());
        $this->assertSame(60.0, (float) $kept->rate);
        $this->assertSame(0, SyncWarning::count());
        foreach ([false, true] as $force) {
            $run = $this->sync($force);
            $this->assertSame(1, Stay::count());
            $this->assertSame(0, SyncWarning::count());
            $this->assertSame(0, $this->changesOf($run));
            $this->assertSame('2026-12-11', $kept->fresh()->arrival_date->toDateString());
            $this->assertSame(['resto' => 50.0, 'paid' => 100.0], $this->sums($kept));
        }
    }
}
