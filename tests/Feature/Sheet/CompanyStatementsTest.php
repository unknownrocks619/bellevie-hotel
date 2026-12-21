<?php

namespace Tests\Feature\Sheet;

use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\PaymentProofs;
use App\Services\Sheet\CompanyStatements;
use App\Services\TwoFactor;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Client Sheet → Company Statements (list and one company) and the per-screen / per-action permissions. */
class CompanyStatementsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('sheet_inclusive_days', '1');
        Carbon::setTestNow('2026-12-14 10:00:00');
        $this->app->instance(PaymentProofs::class, new class extends PaymentProofs {
            public function __construct() {}
            protected function push(UploadedFile $file, string $folder): array { return ['public_id' => 'test/proofs/' . uniqid(), 'resource_type' => 'image', 'format' => 'jpg', 'bytes' => 10]; }
            public function signedLink(string $publicId, string $format, string $resourceType = 'image'): string { return 'https://api.cloudinary.test/proof/' . $publicId; }
            protected function remove(string $publicId, string $resourceType): void {}
        });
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

    private function company(string $name, string $type = 'individual'): Company
    {
        return Company::create(['name' => $name . ' ' . uniqid(), 'invoice_type' => $type, 'is_active' => true]);
    }

    private function room(string $number): Room
    {
        $b = Building::create(['name' => 'BV' . uniqid()]);

        return $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => $number]);
    }

    /** A guest who left on $out (rate 100, so $from..$out inclusive × 100). */
    private function left(Company $c, string $guest, string $from, string $out): Stay
    {
        return Stay::create(['room_id' => $this->room((string) random_int(100, 999))->id, 'guest_name' => $guest, 'company_id' => $c->id, 'arrival_date' => $from, 'checked_out_on' => $out ? \Illuminate\Support\Carbon::parse($out)->addDay()->toDateString() : null, 'planned_departure' => $out, 'rate' => 100, 'status' => 'checked_out']);
    }

    private function pay(float $amount, array $more = []): array
    {
        return $more + ['method' => 'other', 'amount' => $amount, 'paid_at' => '2026-12-13', 'details' => ['reference' => 'R-' . uniqid(), 'note' => 'Settlement'], 'proof' => UploadedFile::fake()->image('slip.jpg')];
    }

    /** One company with an old debt, a recent debt, a part-paid and a settled stay, plus an in-house guest. */
    private function fixture(): array
    {
        $acme = $this->company('ACME');
        $old = $this->left($acme, 'Old Debt', '2026-08-01', '2026-08-03');      // 300 owed, 133 days ago
        $recent = $this->left($acme, 'Recent Guest', '2026-12-05', '2026-12-07'); // 300 owed, 7 days ago
        $part = $this->left($acme, 'Part Paid', '2026-11-01', '2026-11-02');      // 200, 100 paid, 42 days ago
        $done = $this->left($acme, 'All Settled', '2026-10-01', '2026-10-01');    // 100, paid
        $here = Stay::create(['room_id' => $this->room('900')->id, 'guest_name' => 'Still Here', 'company_id' => $acme->id, 'arrival_date' => '2026-12-12', 'rate' => 100, 'status' => 'in_house']); // 3 days = 300
        $beta = $this->company('BETA');
        $b1 = $this->left($beta, 'Beta Guest', '2026-12-10', '2026-12-10');      // 100 owed
        foreach ([[$part, 100], [$done, 100]] as [$s, $amt]) {
            $p = Payment::create(['company_id' => $acme->id, 'method' => 'other', 'amount' => $amt, 'paid_on' => '2026-12-01']);
            $p->allocations()->create(['stay_id' => $s->id, 'amount' => $amt]);
        }

        return compact('acme', 'beta', 'old', 'recent', 'part', 'done', 'here', 'b1');
    }

    // ---- permissions

    public function test_every_client_sheet_screen_is_its_own_permission_module_with_the_right_actions(): void
    {
        $mods = Permissions::modules();
        foreach (['sheet', 'sheet_companies', 'sheet_setup', 'sheet_statuses', 'sheet_data'] as $m) {
            $this->assertArrayHasKey($m, $mods);
        }
        $extras = fn ($m) => array_keys(Permissions::EXTRAS[$m] ?? []);
        foreach (['status', 'charges', 'factures', 'payments', 'payment_delete'] as $e) {
            $this->assertContains($e, $extras('sheet'));
        }
        foreach (['payments', 'payment_delete', 'export', 'print'] as $e) {
            $this->assertContains($e, $extras('sheet_companies'));
        }
        $this->assertSame(['sheet_companies', 'view'], Permissions::forRoute('admin.sheet.companies.index'));
        $this->assertSame(['sheet_companies', 'view'], Permissions::forRoute('admin.sheet.companies.show'));
        $this->assertSame(['sheet_companies', 'export'], Permissions::forRoute('admin.sheet.companies.export'));
        $this->assertSame(['sheet_companies', 'export'], Permissions::forRoute('admin.sheet.companies.csv'));
        $this->assertSame(['sheet_companies', 'print'], Permissions::forRoute('admin.sheet.companies.print'));
        $this->assertSame(['sheet_companies', 'payments'], Permissions::forRoute('admin.sheet.companies.payments.store'));
        $this->assertSame(['sheet_companies', 'payment_delete'], Permissions::forRoute('admin.sheet.companies.payments.destroy'));
        $this->assertSame(['sheet', 'status'], Permissions::forRoute('admin.sheet.stays.status'));
        $this->assertSame(['sheet', 'status'], Permissions::forRoute('admin.sheet.stays.check-out'));
        $this->assertSame(['sheet', 'charges'], Permissions::forRoute('admin.sheet.charges.store'));
        $this->assertSame(['sheet', 'factures'], Permissions::forRoute('admin.sheet.factures.destroy'));
        $this->assertSame(['sheet', 'payment_delete'], Permissions::forRoute('admin.sheet.payments.destroy'));
        $this->assertSame(['settings_statuses', 'edit'], Permissions::forRoute('admin.sheet-setup.statuses.update'));   // the statuses moved to Settings → Statuses
    }

    public function test_changing_a_room_status_charges_and_factures_each_need_their_own_permission(): void
    {
        $room = $this->room('101');
        $stay = Stay::create(['room_id' => $room->id, 'guest_name' => 'G', 'arrival_date' => '2026-12-14', 'rate' => 100, 'status' => 'reserved']);

        // can edit the guest but not move them or touch money
        $edit = $this->admin('staff', ['sheet.view', 'sheet.edit']);
        $this->act($edit)->post(route('admin.sheet.stays.check-in', $stay))->assertForbidden();
        $this->act($edit)->post(route('admin.sheet.charges.store', $stay), ['kind' => 'resto', 'amount' => 5, 'charged_on' => '2026-12-14'])->assertForbidden();
        $this->act($edit)->post(route('admin.sheet.factures.store', $stay), ['number' => 'F1'])->assertForbidden();
        $this->act($edit)->put(route('admin.sheet.stays.update', $stay), ['guest_name' => 'Renamed', 'rate' => 100, 'arrival_date' => '2026-12-14'])->assertRedirect();

        $mover = $this->admin('staff', ['sheet.view', 'sheet.status']);
        $this->act($mover)->post(route('admin.sheet.stays.check-in', $stay))->assertRedirect();
        $this->assertSame('in_house', $stay->fresh()->status);
        $this->act($mover)->post(route('admin.sheet.charges.store', $stay), ['kind' => 'resto', 'amount' => 5, 'charged_on' => '2026-12-14'])->assertForbidden();

        $money = $this->admin('staff', ['sheet.view', 'sheet.charges', 'sheet.factures']);
        $this->act($money)->post(route('admin.sheet.charges.store', $stay), ['kind' => 'resto', 'amount' => 5, 'charged_on' => '2026-12-14'])->assertRedirect();
        $this->act($money)->post(route('admin.sheet.factures.store', $stay), ['number' => 'F1'])->assertRedirect();
        $this->act($money)->post(route('admin.sheet.stays.check-out', $stay))->assertForbidden();
    }

    public function test_the_status_menu_and_panel_buttons_follow_the_status_permission(): void
    {
        $room = $this->room('101');
        Stay::create(['room_id' => $room->id, 'guest_name' => 'Menu Guest', 'arrival_date' => '2026-12-14', 'rate' => 100, 'status' => 'in_house']);
        $no = $this->admin('staff', ['sheet.view', 'sheet.edit']);
        $yes = $this->admin('staff', ['sheet.view', 'sheet.status']);
        $this->act($no)->get(route('admin.sheet.index', ['building' => $room->building_id]))->assertOk()->assertDontSee('data-rooms-status', false);
        $this->act($yes)->get(route('admin.sheet.index', ['building' => $room->building_id]))->assertOk()->assertSee('data-rooms-status', false);
    }

    public function test_company_statements_have_their_own_view_permission_and_extras(): void
    {
        $f = $this->fixture();
        $sheetOnly = $this->admin('staff', ['sheet.view']);
        $this->act($sheetOnly)->get(route('admin.sheet.companies.index'))->assertForbidden();

        $viewer = $this->admin('staff', ['sheet_companies.view']);
        $this->act($viewer)->get(route('admin.sheet.companies.index'))->assertOk()->assertDontSee('Export CSV');
        $this->act($viewer)->get(route('admin.sheet.companies.show', $f['acme']))->assertOk()->assertDontSee('id="cpPrintForm"', false)->assertDontSee('id="cpPrintsBtn"', false)->assertDontSee('Record payment');
        $this->act($viewer)->get(route('admin.sheet.companies.export'))->assertForbidden();
        $this->act($viewer)->get(route('admin.sheet.companies.csv', $f['acme']))->assertForbidden();
        $this->act($viewer)->post(route('admin.sheet.companies.print', $f['acme']))->assertForbidden();
        $this->act($viewer)->post(route('admin.sheet.companies.payments.store', $f['acme']), $this->pay(10))->assertForbidden();

        $full = $this->admin('staff', ['sheet_companies.view', 'sheet_companies.export', 'sheet_companies.print', 'sheet_companies.payments']);
        $this->act($full)->get(route('admin.sheet.companies.index'))->assertSee('Export CSV');
        $this->act($full)->get(route('admin.sheet.companies.show', $f['acme']))->assertSee('id="cpPrintForm"', false)->assertSee('Record payment');
        $this->act($full)->get(route('admin.sheet.companies.export'))->assertOk();
    }

    public function test_the_permission_migration_gives_existing_staff_what_they_could_already_do(): void
    {
        $u = $this->admin('staff', ['sheet.view', 'sheet.edit', 'sheet.payments', 'sheet_setup.view', 'sheet_setup.edit', 'sheet_setup.import']);
        (require base_path('database/migrations/2026_12_14_000005_split_client_sheet_permissions.php'))->up();
        $p = $u->fresh()->permissions;
        foreach (['sheet_companies.view', 'sheet.status', 'sheet.charges', 'sheet.factures', 'sheet.payment_delete', 'sheet_companies.payments', 'sheet_statuses.view', 'sheet_statuses.edit', 'sheet_data.view', 'sheet_data.import'] as $x) {
            $this->assertContains($x, $p);
        }
        $this->assertNotContains('sheet_setup.import', $p);
    }

    // ---- the list

    public function test_the_company_list_summarises_filters_and_sorts(): void
    {
        $f = $this->fixture();
        $u = $this->admin();
        $page = $this->act($u)->get(route('admin.sheet.companies.index'))->assertOk();
        // ACME: 300 + 300 + 100(part, 200−100) + 300 in house = 1000 owed; BETA 100
        $page->assertSee('1,100')->assertSee('How old is what is owed')->assertSee('Who owes the most');
        $rows = $this->act($u)->get(route('admin.sheet.companies.index'))->viewData('rows');
        $this->assertSame([$f['acme']->id, $f['beta']->id], collect($rows->items())->pluck('company.id')->all(), 'largest balance first');

        $sum = $rows->items()[0]['sum'];
        $this->assertEquals(1000, $sum['outstanding']);
        $this->assertEquals(400, $sum['overdue'], 'Old Debt and Part Paid left more than 30 days ago');
    }

    public function test_the_company_list_overdue_amount_counts_balances_older_than_thirty_days(): void
    {
        $f = $this->fixture();
        $rows = $this->act($this->admin())->get(route('admin.sheet.companies.index'))->viewData('rows');
        $acme = collect($rows->items())->firstWhere('company.id', $f['acme']->id)['sum'];
        // Old Debt (300, 133 days) + Part Paid (100, 42 days)
        $this->assertEquals(400, $acme['overdue']);
        $this->assertEquals(300, $acme['buckets']['current'], 'the guest still in house is not late');
        $this->assertEquals(300, $acme['buckets']['d30']);
        $this->assertEquals(100, $acme['buckets']['d60']);
        $this->assertEquals(300, $acme['buckets']['d90p']);
    }

    public function test_the_company_list_filters_by_status_search_and_type_and_sorts_by_columns(): void
    {
        $f = $this->fixture();
        $f['beta']->update(['invoice_type' => 'collate']);
        $settled = $this->company('GAMMA');
        $s = $this->left($settled, 'Paid Up', '2026-12-01', '2026-12-01');
        $p = Payment::create(['company_id' => $settled->id, 'method' => 'other', 'amount' => 100, 'paid_on' => '2026-12-02']);
        $p->allocations()->create(['stay_id' => $s->id, 'amount' => 100]);
        $u = $this->admin();
        $names = fn ($q) => collect($this->act($u)->get(route('admin.sheet.companies.index', $q))->assertOk()->viewData('rows')->items())->pluck('company.id')->all();

        $this->assertSame([$f['acme']->id, $f['beta']->id, $settled->id], $names([]), 'default: biggest balance first');
        $this->assertSame([$settled->id], $names(['status' => 'settled']));
        $this->assertSame([$f['acme']->id], $names(['status' => 'overdue']));
        $this->assertSame([$f['acme']->id], $names(['status' => 'inhouse']));
        $this->assertEqualsCanonicalizing([$f['acme']->id, $f['beta']->id], $names(['status' => 'owing']));
        $this->assertSame([$f['beta']->id], $names(['type' => 'collate']));
        $this->assertSame([$f['beta']->id], $names(['q' => 'beta']));
        $this->assertSame([$f['acme']->id, $f['beta']->id, $settled->id], $names(['sort' => 'company', 'dir' => 'asc']));
        $this->assertSame($f['acme']->id, $names(['sort' => 'billed', 'dir' => 'desc'])[0]);
        $this->assertSame($f['acme']->id, last($names(['sort' => 'billed', 'dir' => 'asc'])));
        $this->assertSame([$f['acme']->id, $f['beta']->id, $settled->id], $names(['sort' => 'stays']));
        // an unknown sort or status falls back instead of failing
        $this->act($u)->get(route('admin.sheet.companies.index', ['sort' => 'nope', 'status' => 'bad', 'building' => 'x']))->assertOk();
    }

    public function test_the_company_list_can_be_looked_at_as_of_an_earlier_day_and_for_one_building(): void
    {
        $f = $this->fixture();
        $u = $this->admin();
        // 1 Dec: Old Debt's debt was already there, the December guests had not arrived
        $rows = $this->act($u)->get(route('admin.sheet.companies.index', ['date' => '2026-12-01']))->viewData('rows');
        $acme = collect($rows->items())->firstWhere('company.id', $f['acme']->id)['sum'];
        $this->assertSame(3, $acme['stays']);
        $this->assertSame([], collect($this->act($u)->get(route('admin.sheet.companies.index', ['building' => $f['old']->room->building_id, 'type' => 'collate']))->viewData('rows')->items())->all());
        $one = $this->act($u)->get(route('admin.sheet.companies.index', ['building' => $f['old']->room->building_id]))->viewData('rows');
        $this->assertSame(1, $one->items()[0]['sum']['stays']);
    }

    public function test_the_company_list_exports_the_filtered_list_as_csv(): void
    {
        $f = $this->fixture();
        $res = $this->act($this->admin())->get(route('admin.sheet.companies.export', ['q' => 'beta']))->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringContainsString('Outstanding', $csv);
        $this->assertStringContainsString($f['beta']->name, $csv);
        $this->assertStringNotContainsString($f['acme']->name, $csv);
    }

    // ---- one company

    public function test_one_company_statement_shows_insights_and_filters_stays(): void
    {
        $f = $this->fixture();
        $u = $this->admin();
        $page = $this->act($u)->get(route('admin.sheet.companies.show', $f['acme']))->assertOk();
        $page->assertSee('How old is what is owed')->assertSee('Payments received, last 12 months')->assertSee('Old Debt')->assertSee('Still Here');

        $guests = fn ($q) => collect($this->act($u)->get(route('admin.sheet.companies.show', [$f['acme']] + $q))->assertOk()->viewData('rows')->items())->map(fn ($r) => $r['stay']->guest_name)->all();
        $this->assertEqualsCanonicalizing(['Old Debt', 'Recent Guest', 'Part Paid', 'Still Here'], $guests([]));
        $this->assertSame(['All Settled'], $guests(['status' => 'settled']));
        $this->assertSame(['Old Debt', 'Part Paid'], $guests(['status' => 'overdue', 'sort' => 'age', 'dir' => 'desc']));
        $this->assertSame(['Still Here'], $guests(['status' => 'inhouse']));
        $this->assertCount(5, $guests(['status' => 'all']));
        $this->assertSame(['Old Debt'], $guests(['status' => 'all', 'q' => 'old']));
        $this->assertSame(['Old Debt'], $guests(['status' => 'all', 'to' => '2026-08-31']));
        $this->assertSame(['Still Here', 'Recent Guest', 'Part Paid', 'Old Debt'], $guests(['sort' => 'from', 'dir' => 'desc']));
        $this->assertSame('Part Paid', last($guests(['sort' => 'due', 'dir' => 'desc'])));
    }

    public function test_a_company_statement_downloads_as_csv_with_the_same_filters(): void
    {
        $f = $this->fixture();
        $csv = $this->act($this->admin())->get(route('admin.sheet.companies.csv', [$f['acme'], 'status' => 'overdue']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Old Debt', $csv);
        $this->assertStringContainsString('Part Paid', $csv);
        $this->assertStringNotContainsString('Recent Guest', $csv);
        $this->assertStringContainsString('overdue', $csv);
    }

    public function test_a_company_statement_can_be_printed(): void
    {
        $f = $this->fixture();
        $u = $this->admin();
        $saved = $this->act($u)->post(route('admin.sheet.companies.print', $f['acme']))->assertRedirect()->headers->get('Location');
        $this->act($u)->get($saved)->assertOk()
            ->assertSee('Statement')->assertSee('Balance due')->assertSee('Old Debt')->assertSee('Printed by');
    }

    public function test_a_company_payment_can_be_opened_and_removed_from_the_company_page_only_for_that_company(): void
    {
        $f = $this->fixture();
        $u = $this->admin('staff', ['sheet_companies.view', 'sheet_companies.payments', 'sheet_companies.payment_delete']);
        $this->act($u)->post(route('admin.sheet.companies.payments.store', $f['acme']), $this->pay(300, ['apply' => [$f['old']->id => 300]]))->assertRedirect(route('admin.sheet.companies.show', $f['acme']));
        $pay = Payment::where('amount', 300)->latest('id')->first();
        $this->assertTrue($pay->hasProof());
        $this->act($u)->get(route('admin.sheet.companies.payments.proof', [$f['acme'], $pay]))->assertRedirect();
        $this->act($u)->get(route('admin.sheet.companies.payments.proof', [$f['beta'], $pay]))->assertNotFound();
        $this->act($u)->delete(route('admin.sheet.companies.payments.destroy', [$f['beta'], $pay]))->assertNotFound();
        $this->act($u)->delete(route('admin.sheet.companies.payments.destroy', [$f['acme'], $pay]))->assertRedirect();
        $this->assertNull(Payment::find($pay->id));
        $this->assertEquals(300, $f['old']->fresh(['charges', 'allocations.payment'])->figures(today())['due']);
    }

    public function test_selected_stays_prefill_the_payment_dialog_and_the_page_lists_what_each_payment_settled(): void
    {
        $f = $this->fixture();
        $u = $this->admin();
        $this->act($u)->get(route('admin.sheet.companies.show', $f['acme']))->assertOk()->assertSee('cp-pick', false)->assertSee('Record payment for selected')->assertSee('Payments');
        // what each payment settled is on the Payments tab
        $this->act($u)->get(route('admin.sheet.companies.show', [$f['acme'], 'view' => 'payments']))->assertOk()->assertSee('Received')->assertSee('Recorded on');
        // asking for a past day hides the payment tools (they only work for today)
        $this->act($u)->get(route('admin.sheet.companies.show', [$f['acme'], 'date' => '2026-12-01']))->assertOk()->assertDontSee('Record payment for selected', false);
    }

    public function test_the_statement_service_ages_balances_from_the_check_out_day(): void
    {
        $c = $this->company('AGE');
        $s = $this->left($c, 'Aged', '2026-08-31', '2026-08-31');       // left on 1 Sep (the helper's last day + 1)
        $this->assertSame(['d90p', 104], CompanyStatements::age($s, today()));
        $s2 = $this->left($c, 'Fresh', '2026-12-12', '2026-12-12');     // left on 13 Dec
        $this->assertSame(['d30', 1], CompanyStatements::age($s2, today()));
    }
}
