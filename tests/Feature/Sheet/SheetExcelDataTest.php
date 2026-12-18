<?php

namespace Tests\Feature\Sheet;

use App\Models\Company;
use App\Models\Sheet\Building;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Facture;
use App\Models\Sheet\Floor;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Room;
use App\Models\Sheet\SeedLog;
use App\Models\Sheet\Stay;
use App\Models\Sheet\Status;
use App\Models\User;
use App\Services\Sheet\SheetSeeder;
use App\Services\TwoFactor;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/** Loading the client's Excel workbook into the Client Sheet, and removing only what it loaded. */
class SheetExcelDataTest extends TestCase
{
    use DatabaseTransactions;

    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow('2026-12-14 10:00:00');
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $f) {
            @unlink($f);
        }
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function serial(string $date): int
    {
        return (int) Carbon::create(1899, 12, 30)->diffInDays(Carbon::parse($date)->startOfDay());
    }

    /** A small workbook in the client's layout: tab "TB9" with a header, rooms 101–103 and 201, one blocked, one empty. */
    private function workbook(string $tab = 'TB9', string $word = 'CONTINUE'): string
    {
        $cell = fn (string $ref, $v) => is_numeric($v) ? "<c r=\"{$ref}\"><v>{$v}</v></c>" : "<c r=\"{$ref}\" t=\"inlineStr\"><is><t>" . htmlspecialchars((string) $v) . '</t></is></c>';
        $row = function (int $n, array $cells) use ($cell) {
            $x = '';
            foreach ($cells as $col => $v) {
                $x .= $cell($col . $n, $v);
            }

            return "<row r=\"{$n}\">{$x}</row>";
        };
        $head = ['A' => 'R.NO.', 'B' => 'CLIENT NAME', 'C' => 'OCC', 'D' => 'PAX', 'E' => 'COMPANY', 'F' => 'DATE FROM', 'G' => 'DATE TO', 'H' => 'RENT', 'I' => 'NO.OF DAYS', 'J' => 'TOTAL', 'K' => 'RESTO', 'L' => 'LAUNDRY', 'M' => 'OTHER', 'N' => 'PAYMENT', 'O' => 'AMT DUE', 'P' => 'STATUS', 'Q' => 'ROOMS STATUS', 'R' => 'FACTURE'];
        $rows = [
            $row(1, ['B' => $this->serial('2026-12-14')]),
            $row(2, $head),
            // 5 days (10–14 Dec) × 80 = 400, + resto 50 + laundry 20 − paid 100 = 370
            $row(3, ['A' => 101, 'B' => 'Alpha Guest', 'C' => 1, 'D' => 2, 'E' => 'ACME LTD', 'F' => $this->serial('2026-12-10'), 'G' => $this->serial('2026-12-14'), 'H' => 80, 'K' => 50, 'L' => 20, 'N' => 100, 'O' => 370, 'P' => 'DUE', 'Q' => 'CONTINUE', 'R' => '8458..8017']),
            $row(4, ['A' => 102, 'Q' => 'EMPTY']),
            $row(5, ['A' => 103, 'Q' => 'BLOCK', 'R' => 'HOUSE USED']),
            $row(6, ['A' => 104, 'B' => 'Beta', 'E' => 'INDIVIDUAL', 'F' => $this->serial('2026-12-12'), 'G' => $this->serial('2026-12-14'), 'H' => 100, 'Q' => 'CHECKOUT']),
            $row(7, ['B' => 'ROOMS OCCUPIED', 'C' => 2]),
            $row(9, ['A' => 'R.NO.', 'B' => 'CLIENT NAME']),
            $row(10, ['A' => 201, 'B' => 'Gamma', 'D' => 1, 'E' => 'ACME LTD', 'F' => $this->serial('2026-12-14'), 'G' => $this->serial('2026-12-14'), 'H' => 90, 'Q' => 'CHECKIN']),
            // marked PAID, but nothing typed in PAYMENT: 2 days × 90 = 180 is imported as paid
            $row(12, ['A' => 202, 'B' => 'Delta Paid', 'D' => 1, 'F' => $this->serial('2026-12-13'), 'G' => $this->serial('2026-12-14'), 'H' => 90, 'P' => 'PAID', 'Q' => $word]),
            $row(13, ['B' => 'ROOMS OCCUPIED']),
            // loose notes typed far from the table must never be read
            $row(40, ['A' => 777, 'B' => 'NOT A ROOM', 'T' => 'secret-note']),
        ];
        $xml = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . implode('', $rows) . '</sheetData></worksheet>';
        $wb = '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $tab . '" sheetId="1" r:id="rId1"/></sheets></workbook>';
        $path = tempnam(sys_get_temp_dir(), 'wb') . '.xlsx';
        $z = new ZipArchive();
        $z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $z->addFromString('xl/workbook.xml', $wb);
        $z->addFromString('xl/worksheets/sheet1.xml', $xml);
        $z->close();

        return $this->files[] = $path;
    }

    private function admin(string $role = 'super_admin', array $perms = []): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('cs') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    public function test_it_loads_buildings_floors_rooms_guests_and_their_money_and_skips_loose_notes(): void
    {
        $r = app(SheetSeeder::class)->seed($this->workbook());

        $b = Building::where('code', 'TB9')->firstOrFail();
        $this->assertEqualsCanonicalizing([1, 2], $b->floors()->pluck('number')->all());
        $this->assertEqualsCanonicalizing(['101', '102', '103', '104', '201', '202'], $b->rooms()->pluck('number')->all());
        $this->assertNull(Room::where('number', '777')->first(), 'a note far from the table is not a room');

        $this->assertSame('blocked', Room::where('number', '103')->first()->status);
        $this->assertSame('House used', Room::where('number', '103')->first()->block_reason);

        $alpha = Stay::where('guest_name', 'Alpha Guest')->firstOrFail();
        $this->assertSame('ACME LTD', $alpha->company->name);
        $this->assertSame(2, $alpha->pax);
        $this->assertSame('in_house', $alpha->status);
        $this->assertSame(2, $alpha->factures()->count());
        $this->assertSame(['8458', '8017'], $alpha->factures()->orderBy('id')->pluck('number')->all());
        // the sheet's own figures: 5 days × 80 + 50 + 20 − 100 = 370
        $f = $alpha->figures(Carbon::parse('2026-12-14'));
        $this->assertEquals(370, $f['due']);

        $beta = Stay::where('guest_name', 'Beta')->firstOrFail();
        $this->assertNull($beta->company_id, 'INDIVIDUAL is no company');
        $this->assertSame('checked_out', $beta->status);
        $this->assertSame('2026-12-14', $beta->checked_out_on->toDateString());
        $this->assertSame(1, Company::where('name', 'ACME LTD')->count(), 'one company for two guests');

        $this->assertSame(4, $r['created']['stay']);
        $this->assertSame(6, $r['created']['room']);
        $this->assertSame($r['created']['room'] + $r['created']['stay'] + $r['created']['floor'] + $r['created']['building'] + $r['created']['company'] + $r['created']['charge'] + $r['created']['payment'] + $r['created']['allocation'] + $r['created']['facture'], array_sum(SeedLog::counts()));
    }

    public function test_a_stay_marked_paid_without_a_payment_amount_is_imported_as_paid_in_full(): void
    {
        app(SheetSeeder::class)->seed($this->workbook());
        $delta = Stay::where('guest_name', 'Delta Paid')->firstOrFail();
        $f = $delta->figures(Carbon::parse('2026-12-14'));
        $this->assertEquals(180, $f['paid']);
        $this->assertEquals(0, $f['due']);
        $this->assertSame('Excel sheet', Payment::whereHas('allocations', fn ($q) => $q->where('stay_id', $delta->id))->first()->reference);
        // a row with a real payment keeps exactly that amount
        $this->assertEquals(100, Stay::where('guest_name', 'Alpha Guest')->first()->figures(Carbon::parse('2026-12-14'))['paid']);
    }

    public function test_the_preview_reports_counts_and_writes_nothing(): void
    {
        $p = app(SheetSeeder::class)->preview($this->workbook());
        $this->assertSame(1, $p['buildings']);
        $this->assertSame(6, $p['rooms']);
        $this->assertSame(4, $p['stays']);
        $this->assertSame(1, $p['blocked']);
        $this->assertSame([], $p['due_mismatch'], 'the sheet\'s AMT DUE agrees with the computed figure');
        $this->assertSame(0, Building::where('code', 'TB9')->count());
    }

    public function test_loading_twice_does_not_duplicate_anything(): void
    {
        $file = $this->workbook();
        app(SheetSeeder::class)->seed($file);
        $second = app(SheetSeeder::class)->seed($file);

        $this->assertSame(1, Building::where('code', 'TB9')->count());
        $this->assertSame(6, Room::whereHas('building', fn ($q) => $q->where('code', 'TB9'))->count());
        $this->assertSame(4, Stay::count() - Stay::whereNotIn('guest_name', ['Alpha Guest', 'Beta', 'Gamma', 'Delta Paid'])->count());
        $this->assertSame(0, $second['created']['stay']);
        $this->assertNotEmpty($second['skipped'], 'the guests already in their rooms are reported as skipped');
    }

    public function test_remove_deletes_only_what_the_loader_created_and_keeps_staff_data(): void
    {
        // something staff made earlier, in the same building name space
        $mine = Building::create(['name' => 'Staff Building', 'code' => 'SB', 'is_active' => true, 'sort_order' => 1]);
        $mf = Floor::create(['building_id' => $mine->id, 'number' => 1]);
        $mr = Room::create(['building_id' => $mine->id, 'floor_id' => $mf->id, 'number' => '901', 'status' => 'active']);
        $mc = Company::create(['name' => 'Mine Co', 'invoice_type' => 'individual', 'is_active' => true]);
        $ms = Stay::create(['room_id' => $mr->id, 'company_id' => $mc->id, 'guest_name' => 'Staff Guest', 'pax' => 1, 'arrival_date' => '2026-12-01', 'status' => 'in_house', 'rate' => 10]);

        app(SheetSeeder::class)->seed($this->workbook());
        // staff add a charge to a loaded guest afterwards, and a guest into a loaded empty room
        $alpha = Stay::where('guest_name', 'Alpha Guest')->first();
        $extra = Charge::create(['stay_id' => $alpha->id, 'kind' => 'other', 'amount' => 5, 'charged_on' => '2026-12-14']);
        $room102 = Room::where('number', '102')->first();
        $newGuest = Stay::create(['room_id' => $room102->id, 'guest_name' => 'Walk In', 'pax' => 1, 'arrival_date' => '2026-12-14', 'status' => 'in_house', 'rate' => 50]);

        $out = app(SheetSeeder::class)->remove();

        // staff's own data is untouched
        $this->assertNotNull(Building::find($mine->id));
        $this->assertNotNull(Stay::find($ms->id));
        $this->assertNotNull(Company::find($mc->id));
        // the loaded guest with a staff-entered charge stays (with the room, floor, building and company it needs); the others go
        $this->assertNotNull(Stay::find($alpha->id));
        $this->assertNotNull(Charge::find($extra->id));
        $this->assertNull(Stay::where('guest_name', 'Beta')->first());
        $this->assertNull(Stay::where('guest_name', 'Gamma')->first());
        $this->assertSame(0, Facture::whereHas('stay', fn ($q) => $q->where('id', $alpha->id))->count(), 'loaded factures go');
        // the walk-in is staff data; their room is kept
        $this->assertNotNull(Stay::find($newGuest->id));
        $this->assertNotNull(Room::find($room102->id));
        $this->assertNull(Room::where('number', '103')->first(), 'a loaded room nobody uses is removed');
        $this->assertNotEmpty($out['kept']);
        $this->assertArrayHasKey('stay', $out['removed']);
    }

    public function test_remove_keeps_a_loaded_guest_who_has_other_people_named(): void
    {
        app(SheetSeeder::class)->seed($this->workbook());
        $alpha = Stay::where('guest_name', 'Alpha Guest')->firstOrFail();
        $alpha->people()->create(['name' => 'Jean Kabila']);

        app(SheetSeeder::class)->remove();

        $this->assertSame(1, $alpha->people()->count());
        $this->assertNotNull(Stay::find($alpha->id));
    }

    public function test_remove_with_nothing_kept_leaves_no_trace(): void
    {
        $before = ['b' => Building::count(), 'r' => Room::count(), 's' => Stay::count(), 'c' => Company::count(), 'p' => Payment::count(), 'f' => Floor::count()];
        app(SheetSeeder::class)->seed($this->workbook());
        $out = app(SheetSeeder::class)->remove();

        $this->assertSame($before, ['b' => Building::count(), 'r' => Room::count(), 's' => Stay::count(), 'c' => Company::count(), 'p' => Payment::count(), 'f' => Floor::count()]);
        $this->assertSame([], SeedLog::counts());
        $this->assertSame([], $out['kept']);
    }

    public function test_an_existing_company_is_reused_and_survives_removal(): void
    {
        $acme = Company::create(['name' => 'acme ltd', 'invoice_type' => 'individual', 'is_active' => true]);
        app(SheetSeeder::class)->seed($this->workbook());
        $this->assertSame($acme->id, Stay::where('guest_name', 'Alpha Guest')->first()->company_id);
        app(SheetSeeder::class)->remove();
        $this->assertNotNull(Company::find($acme->id));
    }

    public function test_company_names_that_differ_only_in_spelling_are_one_company_and_never_duplicated(): void
    {
        $this->assertSame(SheetSeeder::companyKey('MSF (FRANCE)'), SheetSeeder::companyKey('msf(france)'));
        $this->assertSame(SheetSeeder::companyKey('Société  Générale'), SheetSeeder::companyKey('SOCIETE GENERALE'));
        $this->assertNotSame(SheetSeeder::companyKey('MSF/ESPANGE'), SheetSeeder::companyKey('MSF'));

        // already in the system under another spelling (and under its legal name)
        $before = Company::count();
        $acme = Company::create(['name' => 'Acme  Ltd.', 'invoice_type' => 'individual', 'is_active' => true]);
        $r1 = app(SheetSeeder::class)->seed($this->workbook());
        $this->assertSame($acme->id, Stay::where('guest_name', 'Alpha Guest')->first()->company_id);
        $this->assertSame($acme->id, Stay::where('guest_name', 'Gamma')->first()->company_id, 'both guests share it');
        $this->assertSame($before + 1, Company::count(), 'no second Acme');
        $this->assertSame(0, $r1['created']['company']);

        // loading again never creates one either
        app(SheetSeeder::class)->seed($this->workbook());
        $this->assertSame($before + 1, Company::count());
        $p = app(SheetSeeder::class)->preview($this->workbook());
        $this->assertSame(['ACME LTD'], $p['companies_existing']);
    }

    public function test_a_custom_rooms_status_word_never_duplicates_a_status(): void
    {
        $roomStatuses = fn () => Status::where('kind', 'room')->count();
        $start = $roomStatuses();

        // the sheet's own words (CHECKIN, CONTINUE…) are the existing statuses: nothing is created
        app(SheetSeeder::class)->seed($this->workbook('TB9'));
        $this->assertSame($start, $roomStatuses());
        app(SheetSeeder::class)->remove();

        // a status that already exists under another spelling is reused, whatever its case and spacing
        $existing = Status::create(['kind' => 'room', 'key' => null, 'name' => 'Vip  arrival', 'color' => '#7C3AED', 'is_active' => true, 'sort_order' => 99]);
        app(SheetSeeder::class)->seed($this->workbook('TB9', 'VIP ARRIVAL'));
        $this->assertSame($start + 1, $roomStatuses());
        $this->assertSame($existing->id, Stay::where('guest_name', 'Delta Paid')->first()->status_id);
        app(SheetSeeder::class)->remove();
        $this->assertNotNull(Status::find($existing->id), 'a status that was already there is never removed');
        $existing->delete();

        // a new word creates one status, loading again reuses it, and removing the loaded data removes it again
        $r = app(SheetSeeder::class)->seed($this->workbook('TB9', 'VIP ARRIVAL'));
        $this->assertSame($start + 1, $roomStatuses());
        $this->assertSame(1, $r['created']['status']);
        $this->assertSame('VIP ARRIVAL', Status::find(Stay::where('guest_name', 'Delta Paid')->first()->status_id)->name);
        app(SheetSeeder::class)->remove();
        $this->assertSame($start, $roomStatuses());
    }

    public function test_the_page_flow_upload_preview_import_and_remove(): void
    {
        $u = $this->admin();
        $file = new UploadedFile($this->workbook(), 'client sheet.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->act($u)->get(route('admin.sheet-setup.data.index'))->assertOk()->assertSee('Load the Excel workbook');
        $this->act($u)->post(route('admin.sheet-setup.data.preview'), ['file' => $file])->assertRedirect(route('admin.sheet-setup.data.index'));
        $this->act($u)->get(route('admin.sheet-setup.data.index'))->assertOk()->assertSee('Load into the sheet')->assertSee('Nothing has been loaded yet');
        $this->assertSame(0, Building::where('code', 'TB9')->count());

        $this->act($u)->post(route('admin.sheet-setup.data.import'))->assertRedirect(route('admin.sheet-setup.data.index'));
        $this->assertSame(1, Building::where('code', 'TB9')->count());
        $this->act($u)->get(route('admin.sheet-setup.data.index'))->assertOk()->assertSee('Remove loaded Excel data');

        $this->act($u)->delete(route('admin.sheet-setup.data.remove'))->assertRedirect(route('admin.sheet-setup.data.index'));
        $this->assertSame(0, Building::where('code', 'TB9')->count());
        $this->assertSame(0, Stay::where('guest_name', 'Alpha Guest')->count());
    }

    public function test_a_file_that_is_not_an_excel_workbook_is_refused(): void
    {
        $u = $this->admin();
        $bad = UploadedFile::fake()->createWithContent('x.xlsx', 'not a zip');
        $this->act($u)->post(route('admin.sheet-setup.data.preview'), ['file' => $bad])->assertSessionHasErrors('file');
    }

    public function test_loading_and_removing_have_their_own_permissions_in_the_staff_matrix(): void
    {
        $extras = Permissions::EXTRAS['sheet_data'] ?? [];
        $this->assertArrayHasKey('import', $extras);
        $this->assertArrayHasKey('remove_seeded', $extras);
        $this->assertSame(['sheet_data', 'import'], Permissions::forRoute('admin.sheet-setup.data.import'));
        $this->assertSame(['sheet_data', 'remove_seeded'], Permissions::forRoute('admin.sheet-setup.data.remove'));
        $this->assertSame(['sheet_data', 'view'], Permissions::forRoute('admin.sheet-setup.data.index'));

        $viewer = $this->admin('staff', ['sheet_data.view']);
        $this->act($viewer)->get(route('admin.sheet-setup.data.index'))->assertOk()->assertDontSee('Load the Excel workbook')->assertDontSee('Remove loaded Excel data');
        $this->act($viewer)->delete(route('admin.sheet-setup.data.remove'))->assertForbidden();
        $this->act($viewer)->post(route('admin.sheet-setup.data.import'))->assertForbidden();

        $loader = $this->admin('staff', ['sheet_data.view', 'sheet_data.import']);
        $this->act($loader)->post(route('admin.sheet-setup.data.cancel'))->assertRedirect();
        $this->act($loader)->delete(route('admin.sheet-setup.data.remove'))->assertForbidden();

        $remover = $this->admin('staff', ['sheet_data.view', 'sheet_data.remove_seeded']);
        $this->act($remover)->delete(route('admin.sheet-setup.data.remove'))->assertRedirect();

        // Buildings & Rooms access alone does not open the Excel page or the statuses
        $setup = $this->admin('staff', ['sheet_setup.view', 'sheet_setup.edit']);
        $this->act($setup)->get(route('admin.sheet-setup.data.index'))->assertForbidden();
        $this->act($setup)->get(route('admin.sheet-setup.statuses.index'))->assertForbidden();
    }

    public function test_every_sheet_screen_has_view_create_edit_delete_in_the_permission_matrix(): void
    {
        foreach (['sheet', 'sheet_setup'] as $module) {   // (the statuses moved to Settings → Statuses: View / Edit there, then a card per kind)
            $this->assertSame(['view', 'create', 'edit', 'delete'], array_slice(Permissions::modules()[$module]['actions'], 0, 4));
        }
        $this->assertSame(['view'], array_slice(Permissions::modules()['sheet_companies']['actions'], 0, 1));
        foreach ([
            'admin.sheet-setup.buildings.store' => ['sheet_setup', 'create'], 'admin.sheet-setup.buildings.update' => ['sheet_setup', 'edit'], 'admin.sheet-setup.buildings.destroy' => ['sheet_setup', 'delete'],
            'admin.sheet-setup.floors.generate' => ['sheet_setup', 'create'], 'admin.sheet-setup.rooms.update' => ['sheet_setup', 'edit'], 'admin.sheet-setup.rooms.destroy' => ['sheet_setup', 'delete'],
            'admin.sheet-setup.statuses.store' => ['settings_statuses', 'edit'], 'admin.sheet-setup.statuses.update' => ['settings_statuses', 'edit'], 'admin.sheet-setup.statuses.destroy' => ['settings_statuses', 'edit'],
            'admin.sheet.stays.store' => ['sheet', 'create'], 'admin.sheet.stays.update' => ['sheet', 'edit'], 'admin.sheet.stays.destroy' => ['sheet', 'delete'],
        ] as $route => $expected) {
            $this->assertSame($expected, Permissions::forRoute($route), $route);
        }
    }
}
