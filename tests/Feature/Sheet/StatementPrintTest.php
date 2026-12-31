<?php

namespace Tests\Feature\Sheet;

use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Room;
use App\Models\Sheet\StatementPrint;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\InvoicePdf;
use App\Services\PaymentProofs;
use App\Services\TwoFactor;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Company statement → Print: the stays the page lists for the current filters, in the invoice's look, recorded with who printed them.
 * The print has to follow every filter, list every row (not only the page on screen) and show the page's own figures.
 */
class StatementPrintTest extends TestCase
{
    use DatabaseTransactions;

    private Building $a;
    private Building $b;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::fake();
        Setting::set('sheet_inclusive_days', '1');
        Setting::set('check_out_time', '12:00');
        Setting::set('sheet_eod_timezone', 'Africa/Kinshasa');
        Setting::set('doorcards_grace_minutes', '30');
        Setting::set('sheet_auto_continue', '1');
        Setting::set('tax_rate', '0');
        Setting::set('hotel_name', 'Hotel Printtest');
        Carbon::setTestNow('2026-12-19 09:00:00');   // 10:00 at the hotel: before the check-out time
        $this->a = Building::create(['name' => 'Alpha ' . uniqid(), 'code' => 'BA']);
        $this->b = Building::create(['name' => 'Bravo ' . uniqid(), 'code' => 'BB']);
        $this->app->instance(PaymentProofs::class, new class extends PaymentProofs {
            public function __construct() {}
            protected function push(UploadedFile $file, string $folder): array { return ['public_id' => 'test/proofs/' . uniqid(), 'resource_type' => 'image', 'format' => 'jpg', 'bytes' => 10]; }
            public function signedLink(string $publicId, string $format, string $resourceType = 'image'): string { return 'https://api.cloudinary.test/proof/' . $publicId; }
            protected function remove(string $publicId, string $resourceType): void {}
        });
        $this->app->instance(InvoicePdf::class, new class extends InvoicePdf {
            public function __construct() {}
            public function render(Invoice $invoice): string { return '%PDF-1.4 fake'; }
            protected function push(string $bytes, Invoice $invoice): array { return ['public_id' => 'test/invoices/' . $invoice->number, 'bytes' => 10]; }
            public function fetchStored(Invoice $invoice): ?string { return null; }
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ---- helpers

    private function user(string $role = 'super_admin', array $perms = [], string $name = 'Amina Okello'): User
    {
        return User::create(['name' => $name, 'email' => uniqid('sp') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function company(string $name = 'ACME'): Company
    {
        return Company::create(['name' => $name . ' ' . uniqid(), 'legal_name' => $name . ' Holdings SARL', 'tax_number' => 'NIF-123', 'address' => '12 Rue Test', 'city' => 'Kinshasa', 'contact_name' => 'Joel Kabeya', 'invoice_type' => 'collate', 'is_active' => true]);
    }

    private function room(?Building $b = null, ?string $number = null): Room
    {
        $b ??= $this->a;

        return $b->floors()->firstOrCreate(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => $number ?? (string) random_int(100, 999) . uniqid()]);
    }

    private function stay(Company $c, string $guest, string $arrival, ?string $planned, ?string $out = null, ?Building $b = null, array $more = []): Stay
    {
        return Stay::create($more + ['room_id' => $this->room($b)->id, 'guest_name' => $guest, 'company_id' => $c->id, 'arrival_date' => $arrival, 'planned_departure' => $planned,
            'checked_out_on' => $out, 'rate' => 90, 'status' => $out ? 'checked_out' : 'in_house']);
    }

    private function payOff(Company $c, Stay $s, float $extra = 0): void
    {
        $due = max(0, $s->fresh()->figures(today())['due']) + $extra;
        $p = Payment::create(['company_id' => $c->id, 'method' => 'other', 'amount' => $due, 'paid_on' => '2026-12-18']);
        $p->allocations()->create(['stay_id' => $s->id, 'amount' => $due]);
    }

    /**
     * ACME with one stay for every status tab: in the house until the 21st (+ extras), left and owing, left and settled, left with a credit,
     * left long ago and still owing (overdue), left and on an invoice. Two buildings.
     *
     * @return array{c: Company, in: Stay, owing: Stay, settled: Stay, credit: Stay, overdue: Stay, invoiced: Stay}
     */
    private function fixture(): array
    {
        $c = $this->company();
        $in = $this->stay($c, 'Ann House', '2026-12-14', '2026-12-21', null, $this->a);
        $in->charges()->create(['kind' => 'other', 'amount' => 40, 'charged_on' => '2026-12-15', 'description' => 'extra']);
        $owing = $this->stay($c, 'Ben Owing <b>Bold</b>', '2026-12-10', '2026-12-13', '2026-12-13', $this->a);
        $settled = $this->stay($c, 'Cara Settled', '2026-12-05', '2026-12-07', '2026-12-07', $this->b);
        $this->payOff($c, $settled);
        $credit = $this->stay($c, 'Dan Credit', '2026-12-06', '2026-12-07', '2026-12-07', $this->b);
        $this->payOff($c, $credit, 50);
        $overdue = $this->stay($c, 'Eve Overdue', '2026-10-01', '2026-10-03', '2026-10-03', $this->a);
        $invoiced = $this->stay($c, 'Finn Invoiced', '2026-12-08', '2026-12-10', '2026-12-10', $this->b);
        $this->act($this->user())->post(route('admin.invoices.collate'), ['company_id' => $c->id, 'stay_ids' => [$invoiced->id], 'issue_date' => '2026-12-19', 'from_statement' => 1])->assertSessionHasNoErrors();

        return compact('c', 'in', 'owing', 'settled', 'credit', 'overdue', 'invoiced');
    }

    private static function num(string $s): float
    {
        return (float) str_replace(',', '', $s);
    }

    /** What the statement page lists for a query: the stay ids in order and its footer (stays shown, billed, paid, due). */
    private function page(User $u, Company $c, array $q): array
    {
        $html = $this->act($u)->get(route('admin.sheet.companies.show', [$c] + $q))->assertOk()->getContent();
        preg_match_all('/<tr data-stay="(\d+)"/', $html, $ids);
        $this->assertSame(1, preg_match('#(\d+) stays? shown</td><td class="r fw-semibold">([\d,.\-]+)</td><td class="r fw-semibold">([\d,.\-]+)</td><td class="r fw-bold">([\d,.\-]+)</td>#', $html, $f) ?: 0, 'the page footer');

        return ['ids' => array_map('intval', $ids[1]), 'stays' => (int) $f[1], 'billed' => self::num($f[2]), 'paid' => self::num($f[3]), 'due' => self::num($f[4]), 'html' => $html];
    }

    /** Press Print with a query: the saved record and the saved page. */
    private function print(User $u, Company $c, array $q): array
    {
        $loc = $this->act($u)->post(route('admin.sheet.companies.print', [$c] + $q))->assertStatus(303)->headers->get('Location');
        $row = StatementPrint::latest('id')->firstOrFail();
        $this->assertSame(route('admin.sheet.companies.prints.show', $row) . '?print=1', $loc);

        return [$row, $this->act($u)->get($loc)->assertOk()->getContent()];
    }

    /** The print lists the stays the page lists, in the page's order, with the page's footer figures. */
    private function assertPrintEqualsPage(User $u, Company $c, array $q, ?int $expectStays = null): StatementPrint
    {
        $page = $this->page($u, $c, $q);
        [$row, $html] = $this->print($u, $c, $q);

        $this->assertSame($page['ids'], array_column($row->snapshot['lines'], 'stay_id'), 'same stays in the same order: ' . json_encode($q));
        $this->assertSame($page['stays'], $row->stays);
        $this->assertEqualsWithDelta($page['billed'], $row->billed, 0.005, 'billed ' . json_encode($q));
        $this->assertEqualsWithDelta($page['paid'], $row->paid, 0.005, 'paid ' . json_encode($q));
        $this->assertEqualsWithDelta($page['due'], $row->due, 0.005, 'due ' . json_encode($q));
        $this->assertEqualsWithDelta($page['billed'], $row->snapshot['totals']['billed'], 0.005);
        $this->assertEqualsWithDelta($page['due'], $row->snapshot['totals']['due'], 0.005);
        // and the printed page shows the same numbers
        foreach (['billed', 'paid', 'due'] as $k) {
            $this->assertStringContainsString(number_format($page[$k], 2), $html, "the printed page shows the page's $k");
        }
        if ($expectStays !== null) {
            $this->assertSame($expectStays, $row->stays);
        }

        return $row;
    }

    // ---- the button

    public function test_the_print_button_sits_at_the_top_right_of_the_filter_card_and_the_old_header_link_is_gone(): void
    {
        $f = $this->fixture();
        $html = $this->page($this->user(), $f['c'], ['status' => 'all', 'building' => (string) $this->a->id])['html'];

        $this->assertStringContainsString('<button type="submit" class="cs-btn" id="cpPrint"', $html, 'a button like the others on that card');
        $this->assertStringContainsString('target="_blank"', substr($html, strpos($html, 'id="cpPrintForm"') - 120, 400), 'the saved page opens in a new tab');
        $this->assertStringContainsString('name="_token"', substr($html, strpos($html, 'id="cpPrintForm"'), 300), 'the form posts with a token');
        // order on the page: the status tabs, the Print button on their row, then the filter boxes
        $this->assertMatchesRegularExpression('/class="cp-top".*id="cpTabsBox".*id="cpPrintForm".*id="cpPrintsBtn".*class="cp-fil"/s', $html);
        $this->assertStringNotContainsString('Print statement', $html);
        // it carries the filters: the address of the form is the page's own query
        $this->assertMatchesRegularExpression('#<form method="POST" action="[^"]*/print\?[^"]*status=all[^"]*building=' . $this->a->id . '#', $html);
    }

    public function test_the_button_is_off_when_no_stay_matches_and_the_in_place_script_keeps_it_in_step(): void
    {
        $f = $this->fixture();
        $html = $this->act($this->user())->get(route('admin.sheet.companies.show', [$f['c'], 'q' => 'nobody-called-this']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="cpPrint"\s+disabled/', $html);
        // last month has no stay of this company either: nothing to print
        $this->act($this->user())->post(route('admin.sheet.companies.print', [$f['c'], 'status' => 'all', 'period' => 'last_month']))->assertRedirect()->assertSessionHas('error');
        $this->assertSame(0, StatementPrint::count());

        $js = view('admin.sheet._company-ajax-js')->render();
        $this->assertStringContainsString("getElementById('cpPrintForm')", $js);
        $this->assertStringContainsString('opf.action = npf.action', $js, 'the Print form follows the filters when the list is swapped in place');
        $this->assertStringContainsString('opb.disabled = npb.disabled', $js);
    }

    public function test_nothing_is_recorded_or_printed_when_no_stay_matches(): void
    {
        $f = $this->fixture();
        $u = $this->user();
        $this->act($u)->post(route('admin.sheet.companies.print', [$f['c'], 'q' => 'nobody-called-this']))
            ->assertRedirect(route('admin.sheet.companies.show', [$f['c'], 'q' => 'nobody-called-this']))->assertSessionHas('error');
        $this->assertSame(0, StatementPrint::where('company_id', $f['c']->id)->count());
    }

    public function test_the_old_get_print_address_is_gone_so_no_print_can_skip_the_record(): void
    {
        $f = $this->fixture();
        $this->act($this->user())->get('/admin/sheet/companies/' . $f['c']->id . '/print')->assertStatus(405);
    }

    // ---- permission

    public function test_print_reuses_the_statement_print_extra_which_is_opt_in_and_the_super_admin_always_has_it(): void
    {
        $this->assertArrayHasKey('print', Permissions::EXTRAS['sheet_companies']);
        foreach (['print', 'prints.index', 'prints.show', 'prints.reprint'] as $r) {
            $this->assertSame(['sheet_companies', 'print'], Permissions::forRoute('admin.sheet.companies.' . $r));
        }

        $f = $this->fixture();
        $viewer = $this->user('staff', ['sheet_companies.view']);
        $page = $this->act($viewer)->get(route('admin.sheet.companies.show', [$f['c'], 'status' => 'all']))->assertOk()->getContent();
        $this->assertStringNotContainsString('id="cpPrintForm"', $page, 'no permission: no button');
        $this->assertStringNotContainsString('id="cpPrintsBtn"', $page, 'and no list');
        $this->assertStringNotContainsString('cpPrintsModal', $page);

        $this->act($viewer)->post(route('admin.sheet.companies.print', [$f['c'], 'status' => 'all']))->assertForbidden();
        $this->assertSame(0, StatementPrint::count());

        $boss = $this->user();
        [$row] = $this->print($boss, $f['c'], ['status' => 'all']);   // the super admin always can
        $this->act($viewer)->get(route('admin.sheet.companies.prints.index', $f['c']))->assertForbidden();
        $this->act($viewer)->get(route('admin.sheet.companies.prints.show', $row))->assertForbidden();
        $this->act($viewer)->post(route('admin.sheet.companies.prints.reprint', $row))->assertForbidden();
        $this->assertSame(1, StatementPrint::count(), 'a refused reprint saves nothing');

        $printer = $this->user('staff', ['sheet_companies.view', 'sheet_companies.print']);
        $page = $this->act($printer)->get(route('admin.sheet.companies.show', [$f['c'], 'status' => 'all']))->assertOk()->getContent();
        $this->assertStringContainsString('id="cpPrintForm"', $page);
        $this->assertStringContainsString('id="cpPrintsBtn"', $page);
        $this->act($printer)->get(route('admin.sheet.companies.prints.index', $f['c']))->assertOk();
        $this->act($printer)->get(route('admin.sheet.companies.prints.show', $row))->assertOk();
    }

    public function test_the_export_permission_alone_does_not_print(): void
    {
        $f = $this->fixture();
        $exporter = $this->user('staff', ['sheet_companies.view', 'sheet_companies.export']);
        $this->act($exporter)->post(route('admin.sheet.companies.print', [$f['c'], 'status' => 'all']))->assertForbidden();
    }

    // ---- the print follows every filter

    public function test_every_status_tab_prints_what_the_page_lists_with_the_pages_totals(): void
    {
        $f = $this->fixture();
        $u = $this->user();
        $expect = ['unsettled' => 5, 'owing' => 4, 'settled' => 1, 'invoiced' => 1, 'uninvoiced' => 5, 'overdue' => 1, 'inhouse' => 1, 'credit' => 1, 'all' => 6];
        foreach ($expect as $status => $n) {
            $this->assertPrintEqualsPage($u, $f['c'], ['status' => $status], $n);
        }
        $this->assertSame('Status Unsettled · Building All', $this->print($u, $f['c'], [])[0]->filters_label, 'no query = the page default, Unsettled');
    }

    public function test_search_building_period_and_arrival_dates_each_cut_the_print_like_the_page(): void
    {
        $f = $this->fixture();
        $u = $this->user();

        $s = $this->assertPrintEqualsPage($u, $f['c'], ['status' => 'all', 'q' => 'cara'], 1);
        $this->assertSame('Cara Settled', $s->snapshot['lines'][0]['guest']);
        $this->assertSame(1, $this->assertPrintEqualsPage($u, $f['c'], ['status' => 'all', 'q' => $f['owing']->room->number])->stays, 'a room number finds the guest');

        $a = $this->assertPrintEqualsPage($u, $f['c'], ['status' => 'all', 'building' => (string) $this->a->id], 3);
        $this->assertSame(['BA'], array_values(array_unique(array_column($a->snapshot['lines'], 'building'))));
        $this->assertPrintEqualsPage($u, $f['c'], ['status' => 'all', 'building' => (string) $this->b->id], 3);

        foreach ([['period' => 'at_least', 'days' => '4'], ['period' => 'at_most', 'days' => '3'], ['period' => 'this_month']] as $stays) {   // lengths, then a month
            $this->assertPrintEqualsPage($u, $f['c'], ['status' => 'all'] + $stays);
        }
        $this->assertPrintEqualsPage($u, $f['c'], ['status' => 'all', 'from' => '2026-12-06']);
        $this->assertPrintEqualsPage($u, $f['c'], ['status' => 'all', 'to' => '2026-12-09']);
        $this->assertPrintEqualsPage($u, $f['c'], ['status' => 'all', 'from' => '2026-12-06', 'to' => '2026-12-10'], 3);
        // everything together, and the page's own sort order
        $this->assertPrintEqualsPage($u, $f['c'], ['status' => 'owing', 'building' => (string) $this->a->id, 'period' => 'this_month', 'date' => '2026-12-19', 'sort' => 'billed', 'dir' => 'desc']);
        $this->assertPrintEqualsPage($u, $f['c'], ['status' => 'all', 'sort' => 'guest', 'dir' => 'desc']);
    }

    public function test_a_period_cuts_the_printed_rows_like_the_page_and_says_so(): void
    {
        $f = $this->fixture();
        $row = $this->assertPrintEqualsPage($this->user(), $f['c'], ['status' => 'all', 'period' => 'this_month']);
        $this->assertNotNull($row->snapshot['window']);
        $html = $this->act($this->user())->get(route('admin.sheet.companies.prints.show', $row))->getContent();
        $this->assertStringContainsString('count only this period', $html);
        $this->assertStringContainsString('Stays in This month', $html);
    }

    public function test_as_of_empty_counts_each_guest_to_their_own_end_and_a_picked_day_cuts_it_there(): void
    {
        $f = $this->fixture();
        $u = $this->user();
        $q = ['status' => 'inhouse'];

        // empty: the guest in the house is counted to the planned departure (21/12): 7 nights x 90 + 40 extras
        $row = $this->assertPrintEqualsPage($u, $f['c'], $q, 1);
        $this->assertFalse($row->as_of_picked);
        $line = $row->snapshot['lines'][0];
        $this->assertSame(['2026-12-14', '2026-12-21', 7, true], [$line['from'], $line['to'], $line['days'], $line['planned']]);
        $this->assertEquals(670.0, $row->billed);
        $this->assertEquals(670.0, $line['billed']);
        $this->assertEquals(40.0, $line['extras']);
        $this->assertSame('Status In house · Building All', $row->filters_label);
        $html = $this->act($u)->get(route('admin.sheet.companies.prints.show', $row))->getContent();
        $this->assertStringContainsString('670.00', $html);
        $this->assertStringContainsString('counted to their planned departure', $html, 'the page says which guests are counted to a planned day');
        $this->assertStringContainsString('>planned<', $html);
        $this->assertStringContainsString('each guest&#039;s own end', $html);

        // picked today: the nights so far (14th to 19th = 6) + extras
        $row = $this->assertPrintEqualsPage($u, $f['c'], $q + ['date' => '2026-12-19'], 1);
        $this->assertTrue($row->as_of_picked);
        $this->assertSame(6, $row->snapshot['lines'][0]['days']);
        $this->assertFalse($row->snapshot['lines'][0]['planned']);
        $this->assertEquals(580.0, $row->billed);
        $this->assertStringContainsString('As of 19/12/2026', $row->filters_label);
        $html = $this->act($u)->get(route('admin.sheet.companies.prints.show', $row))->getContent();
        $this->assertStringContainsString('As of', $html);
        $this->assertStringContainsString('19 December 2026', $html);
        $this->assertStringNotContainsString('counted to their planned departure', $html);

        // picked after the departure: the whole planned stay again; picked in between: up to that day
        $this->assertEquals(670.0, $this->assertPrintEqualsPage($u, $f['c'], $q + ['date' => '2026-12-24'], 1)->billed);
        $this->assertEquals(7 * 90 + 40, $this->assertPrintEqualsPage($u, $f['c'], $q + ['date' => '2026-12-20'], 1)->billed);
        $this->assertEquals(4 * 90 + 40, $this->assertPrintEqualsPage($u, $f['c'], $q + ['date' => '2026-12-17'], 1)->billed);
    }

    public function test_every_row_is_printed_not_only_the_page_on_screen(): void
    {
        $c = $this->company('BIG');
        $b = $this->a;
        $floor = $b->floors()->firstOrCreate(['number' => 1]);
        foreach (range(1, 45) as $i) {
            Stay::create(['room_id' => $floor->rooms()->create(['building_id' => $b->id, 'number' => 'R' . $i . uniqid()])->id, 'guest_name' => sprintf('Guest %02d', $i), 'company_id' => $c->id,
                'arrival_date' => '2026-12-10', 'planned_departure' => '2026-12-12', 'checked_out_on' => '2026-12-12', 'rate' => 10, 'status' => 'checked_out']);
        }
        $u = $this->user();
        $page = $this->page($u, $c, ['status' => 'all', 'sort' => 'guest']);
        $this->assertCount(40, $page['ids'], 'the page shows 40 at a time');
        $this->assertSame(45, $page['stays']);   // the footer counts every row of the filter

        [$row, $html] = $this->print($u, $c, ['status' => 'all', 'sort' => 'guest']);
        $this->assertSame(45, $row->stays);
        $this->assertCount(45, $row->snapshot['lines']);
        $this->assertSame($page['ids'], array_slice(array_column($row->snapshot['lines'], 'stay_id'), 0, 40));
        $this->assertStringContainsString('Guest 45', $html);
        $this->assertEqualsWithDelta($page['billed'], $row->billed, 0.005, 'the footer figures cover all 45 as well');
    }

    // ---- the record

    public function test_the_print_is_recorded_with_who_when_the_company_the_filters_the_stays_and_the_totals(): void
    {
        $f = $this->fixture();
        $u = $this->user('super_admin', [], 'Amina Okello');
        $q = ['status' => 'owing', 'building' => (string) $this->a->id, 'period' => 'this_month', 'from' => '2026-12-01', 'q' => 'o', 'date' => '2026-12-19'];
        $row = $this->assertPrintEqualsPage($u, $f['c'], $q);

        $this->assertSame($u->id, $row->user_id);
        $this->assertSame('Amina Okello', $row->user_name, 'the full name of whoever pressed Print');
        $this->assertSame($f['c']->id, $row->company_id);
        $this->assertSame($f['c']->name, $row->company_name);
        $this->assertSame('2026-12-19 09:00:00', $row->created_at->toDateTimeString());
        $this->assertSame('2026-12-19', $row->as_of->toDateString());
        $this->assertTrue($row->as_of_picked);
        $this->assertSame('owing', $row->filters['status']);
        $this->assertSame((string) $this->a->id, $row->filters['building']);
        $this->assertSame($this->a->name, $row->filters['building_name']);
        $this->assertSame('this_month', $row->filters['period']);
        $this->assertSame('2026-12-01', $row->filters['from']);
        $this->assertSame('o', $row->filters['q']);
        $this->assertSame('Status Unpaid · Building ' . $this->a->name . ' · Stays in This month · Arrived from 01/12/2026 · Search “o” · As of 19/12/2026', $row->filters_label);
        $this->assertNull($row->reprint_of);
        $this->assertGreaterThan(0, $row->stays);
    }

    public function test_the_printed_page_follows_the_invoice_header_columns_totals_filters_and_who_printed_it(): void
    {
        $f = $this->fixture();
        $u = $this->user('super_admin', [], 'Amina Okello');
        $u->forceFill(['job_title' => 'Accountant'])->save();
        $row = $this->assertPrintEqualsPage($u, $f['c'], ['status' => 'all', 'date' => '2026-12-19']);
        $html = $this->act($u)->get(route('admin.sheet.companies.prints.show', $row))->getContent();

        $this->assertStringContainsString('Hotel Printtest', $html, 'the hotel header');
        $this->assertStringContainsString('ACME Holdings SARL', $html, 'the company, as the invoice names it (legal name)');
        $this->assertStringContainsString('NIF-123', $html);
        $this->assertStringContainsString('Attn: Joel Kabeya', $html);
        $this->assertStringContainsString($row->filters_label, $html, 'the filters used, under the title');
        $this->assertMatchesRegularExpression('#<th[^>]*>Guest</th><th>Room</th><th>From</th><th>To</th><th class="num">Days</th><th class="num">Rate</th><th class="num">Billed[^<]*</th><th class="num">Paid[^<]*</th><th class="num">Due[^<]*</th><th>Factures</th>#', $html, 'the statement table columns');
        $this->assertStringContainsString('Balance due', $html);
        $this->assertStringContainsString('6 stays', $html);
        $this->assertStringContainsString('Printed by <strong>Amina Okello</strong>, Accountant (Super Admin) on 19/12/2026 at 10:00', $html);
        // a guest name is text, not markup
        $this->assertStringContainsString('Ben Owing &lt;b&gt;Bold&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>Bold</b>', $html);
        // credit and overdue are called out in the totals
        $this->assertStringContainsString('of which in credit', $html);
        $this->assertStringContainsString('Overdue', $html);
        // it is the standalone printable page: no admin chrome, and a print button for the screen only
        $this->assertStringContainsString('class="toolbar"', $html);
        $this->assertStringContainsString('@media print', $html);
    }

    public function test_the_saved_page_is_a_snapshot_not_todays_figures(): void
    {
        $f = $this->fixture();
        $u = $this->user();
        $row = $this->assertPrintEqualsPage($u, $f['c'], ['status' => 'owing']);
        $before = $this->act($u)->get(route('admin.sheet.companies.prints.show', $row))->getContent();

        $f['owing']->update(['rate' => 1000, 'guest_name' => 'Renamed Person']);
        $after = $this->act($u)->get(route('admin.sheet.companies.prints.show', $row))->getContent();
        $this->assertSame($before, $after);
        $this->assertStringContainsString('Ben Owing', $after);
        $this->assertStringNotContainsString('Renamed Person', $after);
    }

    public function test_print_opens_the_print_dialog_by_itself_and_a_later_print_of_the_page_is_recorded(): void
    {
        $f = $this->fixture();
        $u = $this->user();
        [$row] = $this->print($u, $f['c'], ['status' => 'all']);

        $opened = $this->act($u)->get(route('admin.sheet.companies.prints.show', [$row, 'print' => 1]))->getContent();
        $this->assertStringContainsString('window.print()', $opened);
        $this->assertStringContainsString('__autoPrinting = true', $opened, 'the print the page opens itself is not counted twice');
        $plain = $this->act($u)->get(route('admin.sheet.companies.prints.show', $row))->getContent();
        $this->assertStringNotContainsString('__autoPrinting = true', $plain);
        foreach ([$opened, $plain] as $page) {
            $this->assertStringContainsString("addEventListener('beforeprint'", $page);
            $this->assertStringContainsString(route('admin.sheet.companies.prints.reprint', $row), str_replace('\\/', '/', $page), 'a print of the saved page posts to the reprint address');
        }
    }

    public function test_printing_the_saved_page_again_adds_a_row_for_whoever_did_it(): void
    {
        $f = $this->fixture();
        $first = $this->user('super_admin', [], 'Amina Okello');
        $second = $this->user('staff', ['sheet_companies.view', 'sheet_companies.print'], 'Bruno Mbala');
        [$row] = $this->print($first, $f['c'], ['status' => 'owing']);
        Carbon::setTestNow('2026-12-19 11:30:00');

        $this->act($second)->postJson(route('admin.sheet.companies.prints.reprint', $row))->assertOk()->assertJson(['ok' => true]);
        $again = StatementPrint::latest('id')->first();
        $this->assertNotSame($row->id, $again->id);
        $this->assertSame($row->id, $again->reprint_of);
        $this->assertSame('Bruno Mbala', $again->user_name);
        $this->assertSame($second->id, $again->user_id);
        $this->assertSame($row->company_id, $again->company_id);
        $this->assertSame($row->filters_label, $again->filters_label);
        $this->assertEqualsWithDelta($row->billed, $again->billed, 0.001);
        $this->assertSame($row->stays, $again->stays);
        $this->assertNull($again->snapshot, 'the first print keeps the page');

        // printing a reprint again points at the first print, not at the reprint
        $this->act($first)->postJson(route('admin.sheet.companies.prints.reprint', $again))->assertOk();
        $this->assertSame($row->id, StatementPrint::latest('id')->first()->reprint_of);

        // the reprint opens the page as it was first printed (by the first person)
        $html = $this->act($second)->get(route('admin.sheet.companies.prints.show', $again))->assertOk()->getContent();
        $this->assertStringContainsString('Printed by <strong>Amina Okello</strong>', $html);
        $this->assertStringContainsString('Printing it again is added to the list', $html);
    }

    // ---- History

    public function test_the_print_and_a_reprint_go_to_history_under_the_name_of_whoever_did_it(): void
    {
        $f = $this->fixture();
        $first = $this->user('super_admin', [], 'Amina Okello');
        $second = $this->user('staff', ['sheet_companies.view', 'sheet_companies.print'], 'Bruno Mbala');
        [$row] = $this->print($first, $f['c'], ['status' => 'owing']);

        $log = ActivityLog::where('route', 'admin.sheet.companies.print')->latest('id')->firstOrFail();
        $this->assertSame('Amina Okello', $log->user_name);
        $this->assertStringStartsWith('Printed the statement of ' . $f['c']->name . ', ' . $row->stays, $log->description);
        $this->assertStringContainsString('Status Unpaid', $log->description);
        $this->assertSame('sheet_companies', $log->module);
        $this->assertStringNotContainsString('"lines"', json_encode($log->changes), 'the printed lines are not copied into History');

        $this->act($second)->postJson(route('admin.sheet.companies.prints.reprint', $row))->assertOk();
        $log = ActivityLog::where('route', 'admin.sheet.companies.prints.reprint')->latest('id')->firstOrFail();
        $this->assertSame('Bruno Mbala', $log->user_name);
        $this->assertStringStartsWith('Printed again the statement of ' . $f['c']->name, $log->description);

        $before = ActivityLog::count();
        $this->act($first)->get(route('admin.sheet.companies.show', [$f['c'], 'status' => 'owing']))->assertOk();
        $this->act($first)->get(route('admin.sheet.companies.prints.show', $row))->assertOk();
        $this->act($first)->get(route('admin.sheet.companies.prints.index', $f['c']))->assertOk();
        $this->assertSame($before, ActivityLog::count(), 'looking at the page, the list or a saved print records nothing and prints nothing');
        $this->assertSame(2, StatementPrint::count());
    }

    // ---- the list on the page

    public function test_the_printed_statements_list_shows_who_printed_what_and_when_newest_first_for_that_company_only(): void
    {
        $f = $this->fixture();
        $other = $this->company('OTHER');
        $this->stay($other, 'Zed Other', '2026-12-10', '2026-12-12', '2026-12-12');
        $first = $this->user('super_admin', [], 'Amina Okello');
        $second = $this->user('staff', ['sheet_companies.view', 'sheet_companies.print'], 'Bruno Mbala');

        $this->act($first)->get(route('admin.sheet.companies.prints.index', $f['c']))->assertOk()->assertSee('Nothing printed yet');
        $this->assertStringContainsString('Printed <b id="cpPrintsN">0</b>', $this->page($first, $f['c'], [])['html']);

        $this->print($first, $f['c'], ['status' => 'owing']);
        Carbon::setTestNow('2026-12-19 11:45:00');
        [$mine] = $this->print($second, $f['c'], ['status' => 'all', 'building' => (string) $this->b->id]);
        $this->print($first, $other, ['status' => 'all']);
        Carbon::setTestNow('2026-12-19 12:15:00');
        $this->act($first)->postJson(route('admin.sheet.companies.prints.reprint', $mine))->assertOk();

        $list = $this->act($second)->get(route('admin.sheet.companies.prints.index', $f['c']))->assertOk()->getContent();
        $this->assertStringContainsString('data-total="3"', $list, 'two prints and a reprint of this company; the other company is not here');
        $this->assertStringNotContainsString('Zed Other', $list);
        preg_match_all('/<tr data-print="(\d+)"/', $list, $ids);
        $this->assertCount(3, $ids[1]);
        $got = array_map('intval', $ids[1]);
        $newestFirst = $got;
        rsort($newestFirst);
        $this->assertSame($newestFirst, $got, 'newest first');
        $this->assertStringContainsString('Amina Okello', $list);
        $this->assertStringContainsString('Bruno Mbala', $list);
        $this->assertStringContainsString('19/12/2026 13:15', $list, 'the reprint, on the hotel clock (UTC+1)');
        $this->assertStringContainsString('19/12/2026 10:00', $list);
        $this->assertStringContainsString('printed again', $list);
        $this->assertStringContainsString('Status Unpaid', $list, 'the filters in words');
        $this->assertStringContainsString('Building ' . $this->b->name, $list);
        $this->assertStringContainsString(route('admin.sheet.companies.prints.show', $mine), $list, 'each line opens the saved page');

        $this->assertStringContainsString('Printed <b id="cpPrintsN">3</b>', $this->page($first, $f['c'], [])['html'], 'the button says how many');
        $this->assertStringContainsString('cpPrintsModal', $this->page($first, $f['c'], [])['html']);
    }

    public function test_the_list_shows_the_totals_of_each_print(): void
    {
        $f = $this->fixture();
        $u = $this->user();
        $row = $this->assertPrintEqualsPage($u, $f['c'], ['status' => 'all']);
        $list = $this->act($u)->get(route('admin.sheet.companies.prints.index', $f['c']))->getContent();
        foreach ([$row->billed, $row->paid, $row->due] as $v) {
            $this->assertStringContainsString(number_format($v, 2), $list);
        }
        $this->assertStringContainsString('<td class="c">6</td>', $list, 'how many stays');
    }
}
