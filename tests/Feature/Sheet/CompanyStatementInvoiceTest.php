<?php

namespace Tests\Feature\Sheet;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceEmail;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\InvoicePdf;
use App\Services\PaymentProofs;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Company statement → one collated invoice for daily-sheet stays (the same invoice the Invoices menu collates for
 * bookings): period and invoice filters, the Generate invoice list, payments against an invoice, print / PDF / email /
 * Normalisée on it.
 */
class CompanyStatementInvoiceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::fake();
        Setting::set('sheet_inclusive_days', '1');
        Setting::set('tax_rate', '0');
        Carbon::setTestNow('2026-12-14 10:00:00');
        $this->app->instance(PaymentProofs::class, new class extends PaymentProofs {
            public function __construct() {}
            protected function push(UploadedFile $file, string $folder): array { return ['public_id' => 'test/proofs/' . uniqid(), 'resource_type' => 'image', 'format' => 'jpg', 'bytes' => 10]; }
            public function signedLink(string $publicId, string $format, string $resourceType = 'image'): string { return 'https://api.cloudinary.test/proof/' . $publicId; }
            protected function remove(string $publicId, string $resourceType): void {}
        });
        $this->app->instance(InvoicePdf::class, new class extends InvoicePdf {
            public function __construct() {}
            public function render(Invoice $invoice): string { return '%PDF-1.4 fake sheet invoice'; }
            protected function push(string $bytes, Invoice $invoice): array { return ['public_id' => 'test/invoices/' . $invoice->number, 'bytes' => 10]; }
            public function fetchStored(Invoice $invoice): ?string { return null; }
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function admin(): User
    {
        return User::create(['name' => 'Super ' . uniqid(), 'email' => uniqid('si') . '@example.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'is_active' => true]);
    }

    protected function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    protected function company(string $type = 'collate'): Company
    {
        return Company::create(['name' => 'TMB ' . uniqid(), 'invoice_type' => $type, 'is_active' => true, 'email' => 'accounts@tmb.test', 'contact_name' => 'Joel Kabeya']);
    }

    protected function stay(Company $c, string $guest, string $from, ?string $out, array $more = []): Stay
    {
        $b = Building::create(['name' => 'BV' . uniqid()]);
        $room = $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => (string) random_int(100, 999)]);

        return Stay::create($more + ['room_id' => $room->id, 'guest_name' => $guest, 'company_id' => $c->id, 'arrival_date' => $from, 'checked_out_on' => $out ? \Illuminate\Support\Carbon::parse($out)->addDay()->toDateString() : null, 'planned_departure' => $out, 'rate' => 100, 'status' => $out ? 'checked_out' : 'in_house']);
    }

    protected function pay(float $amount, array $more = []): array
    {
        return $more + ['method' => 'other', 'amount' => $amount, 'paid_at' => '2026-12-14', 'details' => ['reference' => 'R-' . uniqid(), 'note' => 'Settlement'], 'proof' => UploadedFile::fake()->image('slip.jpg')];
    }

    /** Issues a collated invoice for the stays from the statement and returns it. */
    protected function issue(User $admin, Company $c, array $stays, array $more = []): Invoice
    {
        $this->act($admin)->post(route('admin.invoices.collate'), $more + [
            'company_id' => $c->id, 'stay_ids' => array_map(fn ($s) => $s->id, $stays), 'issue_date' => '2026-12-14', 'from_statement' => 1,
        ])->assertSessionHasNoErrors();

        return Invoice::where('company_id', $c->id)->where('type', 'collated')->latest('id')->firstOrFail();
    }

    public function test_statement_filters_by_period_and_by_invoiced(): void
    {
        $admin = $this->admin();
        $c = $this->company();
        $old = $this->stay($c, 'Old Guest', '2026-09-01', '2026-09-10');
        $recent = $this->stay($c, 'Recent Guest', '2026-12-01', '2026-12-05');
        $house = $this->stay($c, 'House Guest', '2026-10-20', null);
        $inv = $this->issue($admin, $c, [$recent]);

        $get = fn (array $q) => $this->act($admin)->get(route('admin.sheet.companies.show', [$c] + $q));
        $get(['status' => 'all', 'period' => 'at_least', 'days' => '30'])->assertOk()->assertSee('House Guest')->assertDontSee('Recent Guest')->assertDontSee('Old Guest');   // only House Guest has stayed 30 days
        $get(['status' => 'all'])->assertSee('Old Guest');
        $names = fn (array $q) => collect($get($q)->assertOk()->viewData('rows')->items())->map(fn ($r) => $r['stay']->guest_name)->sort()->values()->all();
        $this->assertSame(['Recent Guest'], $names(['status' => 'invoiced']));
        $this->assertSame(['House Guest', 'Old Guest'], $names(['status' => 'uninvoiced']));
        $this->assertSame(['House Guest'], $names(['status' => 'inhouse', 'period' => 'at_least', 'days' => '30']));
        $get(['status' => 'all'])->assertSee('Invoiced · ' . $inv->number)->assertSee('data-collate', false);
        $get(['status' => 'all'])->assertSee('At least')->assertSee('Unpaid')->assertSee('Not invoiced');
    }

    public function test_invoices_menu_collate_lists_sheet_stays_too(): void
    {
        $admin = $this->admin();
        $c = $this->company('collate');
        $out = $this->stay($c, 'Left Guest', '2026-11-10', '2026-11-12');
        $house = $this->stay($c, 'House Guest', '2026-11-20', null);
        $params = ['company_id' => $c->id, 'from' => '2026-11', 'to' => '2026-12', 'mode' => 'B'];

        $json = $this->act($admin)->getJson(route('admin.invoices.collate-preview', $params))->assertOk()->json();
        $this->assertSame(['s' . $out->id], array_column($json['lines'], 'key'));   // collated-only company, queue empty: the sheet stay still shows
        $this->assertEquals(300, $json['totals']['total']);
        $this->assertSame('stay', $json['lines'][0]['kind']);

        $with = $this->act($admin)->getJson(route('admin.invoices.collate-preview', $params + ['inhouse' => 1]))->json();
        $this->assertEqualsCanonicalizing(['s' . $out->id, 's' . $house->id], array_column($with['lines'], 'key'));
        $this->assertTrue(collect($with['lines'])->firstWhere('key', 's' . $house->id)['in_house']);
    }

    public function test_list_preview_labels_invoiced_stays_and_issuing_locks_them_to_one_invoice(): void
    {
        $admin = $this->admin();
        $c = $this->company();
        $a = $this->stay($c, 'Ann', '2026-12-01', '2026-12-03');      // 3 days = 300
        $b = $this->stay($c, 'Ben', '2026-12-02', '2026-12-03');      // 2 days = 200
        Charge::create(['stay_id' => $b->id, 'kind' => 'resto', 'amount' => 30, 'charged_on' => '2026-12-02']);

        $json = $this->act($admin)->getJson(route('admin.invoices.collate-preview', ['company_id' => $c->id, 'stay_ids' => "{$a->id},{$b->id}"]))->assertOk()->json();
        $this->assertCount(2, $json['lines']);
        $this->assertEquals(530, $json['totals']['total']);

        $invoice = $this->issue($admin, $c, [$a, $b]);
        $this->assertEquals(530, $invoice->total);
        $this->assertSame(2, $invoice->stays()->count());
        $this->assertEqualsCanonicalizing([$a->id, $b->id], array_column($invoice->items, 'stay_id'));
        $this->assertSame('2026-12-01', $invoice->period_from->toDateString());

        // listed again: both are labelled and cannot be ticked, a second invoice for them is refused
        $again = $this->act($admin)->getJson(route('admin.invoices.collate-preview', ['company_id' => $c->id, 'stay_ids' => "{$a->id},{$b->id}"]))->json();
        $this->assertSame([$invoice->displayNumber(), $invoice->displayNumber()], array_column($again['lines'], 'invoiced'));
        $this->act($admin)->post(route('admin.invoices.collate'), ['company_id' => $c->id, 'stay_ids' => [$a->id], 'issue_date' => '2026-12-14', 'from_statement' => 1])->assertSessionHasErrors('booking_ids');
        $this->assertSame(1, Invoice::where('company_id', $c->id)->count());

        // deleting the invoice frees the stays
        $this->act($admin)->delete(route('admin.invoices.destroy', $invoice))->assertSessionHas('success');
        $this->assertSame(0, $a->fresh()->invoices()->count());
        $this->act($admin)->post(route('admin.invoices.collate'), ['company_id' => $c->id, 'stay_ids' => [$a->id], 'issue_date' => '2026-12-14', 'from_statement' => 1])->assertSessionHasNoErrors();
    }

    public function test_issuing_from_the_statement_returns_to_it_and_nothing_is_added_for_a_stay_of_another_company(): void
    {
        $admin = $this->admin();
        $c = $this->company();
        $other = $this->company();
        $mine = $this->stay($c, 'Mine', '2026-12-01', '2026-12-02');
        $theirs = $this->stay($other, 'Theirs', '2026-12-01', '2026-12-02');

        $this->act($admin)->post(route('admin.invoices.collate'), ['company_id' => $c->id, 'stay_ids' => [$mine->id], 'issue_date' => '2026-12-14', 'from_statement' => 1])
            ->assertRedirect(route('admin.sheet.companies.show', $c));
        $this->act($admin)->post(route('admin.invoices.collate'), ['company_id' => $c->id, 'stay_ids' => [$theirs->id], 'issue_date' => '2026-12-14', 'from_statement' => 1])->assertSessionHasErrors('booking_ids');
        $this->assertSame(0, $theirs->invoices()->count());
    }

    public function test_payment_against_an_invoice_settles_its_stays_and_marks_it_paid(): void
    {
        $admin = $this->admin();
        $c = $this->company();
        $a = $this->stay($c, 'Ann', '2026-12-01', '2026-12-03');   // 300
        $b = $this->stay($c, 'Ben', '2026-12-02', '2026-12-03');   // 200
        $later = $this->stay($c, 'Later', '2026-12-05', '2026-12-06');  // 200, not on the invoice
        $invoice = $this->issue($admin, $c, [$a, $b]);
        $this->assertSame('unpaid', $invoice->paidSummary()['status']);

        // the dialog offers the invoice and fills its balance
        $page = $this->act($admin)->get(route('admin.sheet.companies.show', $c) . '?status=all')->assertOk();
        $page->assertSee('Against invoice')->assertSee($invoice->number . ' ·');

        // a stay that is not on the invoice, or more than it asks, is refused
        $store = route('admin.sheet.companies.payments.store', $c);
        $this->act($admin)->post($store, $this->pay(100, ['invoice_id' => $invoice->id, 'apply' => [$later->id => 100]]))->assertSessionHasErrors('apply', null, 'payment');
        $this->act($admin)->post($store, $this->pay(400, ['invoice_id' => $invoice->id, 'apply' => [$a->id => 400]]))->assertSessionHasErrors('apply', null, 'payment');

        // half of it first
        $this->act($admin)->post($store, $this->pay(300, ['invoice_id' => $invoice->id, 'apply' => [$a->id => 300]]))->assertSessionHasNoErrors();
        $p = Payment::where('company_id', $c->id)->firstOrFail();
        $this->assertSame($invoice->id, $p->invoice_id);
        $this->assertSame('part', $invoice->fresh()->paidSummary()['status']);
        $this->assertEquals(200, $invoice->fresh()->paidSummary()['balance']);
        $this->assertEquals(0, $a->fresh()->figures(today())['due']);

        // the rest settles it
        $this->act($admin)->post($store, $this->pay(200, ['invoice_id' => $invoice->id, 'apply' => [$b->id => 200]]))->assertSessionHasNoErrors();
        $this->assertSame('paid', $invoice->fresh()->paidSummary()['status']);
        $this->assertEquals(200, $later->fresh()->figures(today())['due']);   // untouched

        $this->act($admin)->get(route('admin.sheet.companies.show', $c) . '?status=all')->assertSee('Paid')->assertSee($invoice->number);
    }

    public function test_a_general_payment_still_works_and_counts_towards_the_stays_on_an_invoice(): void
    {
        $admin = $this->admin();
        $c = $this->company();
        $a = $this->stay($c, 'Ann', '2026-12-01', '2026-12-03');   // 300
        $invoice = $this->issue($admin, $c, [$a]);

        $this->act($admin)->post(route('admin.sheet.companies.payments.store', $c), $this->pay(300, ['apply' => [$a->id => 300]]))->assertSessionHasNoErrors();
        $this->assertNull(Payment::where('company_id', $c->id)->first()->invoice_id);
        $this->assertSame('paid', $invoice->fresh()->paidSummary()['status']);   // the stay is paid either way
    }

    public function test_normalisee_needs_a_payment_on_one_of_its_sheet_stays(): void
    {
        $admin = $this->admin();
        $c = $this->company();
        $a = $this->stay($c, 'Ann', '2026-12-01', '2026-12-03');
        $invoice = $this->issue($admin, $c, [$a]);

        $this->assertNotNull($invoice->normaliseeBlocker());
        $this->act($admin)->get(route('admin.sheet.companies.show', $c) . '?status=all')->assertSee('Needs a payment first');
        $this->act($admin)->patch(route('admin.invoices.normalisee', $invoice), ['normalisee_number' => 'N-1', 'normalisee_date' => '2026-12-14'])->assertSessionHas('error');

        $this->act($admin)->post(route('admin.sheet.companies.payments.store', $c), $this->pay(100, ['invoice_id' => $invoice->id, 'apply' => [$a->id => 100]]))->assertSessionHasNoErrors();
        $this->assertNull($invoice->fresh()->normaliseeBlocker());
        $this->act($admin)->get(route('admin.sheet.companies.show', $c) . '?status=all')->assertSee('Send to Normalisée');
        $this->act($admin)->patch(route('admin.invoices.normalisee', $invoice), ['normalisee_number' => 'N-1', 'normalisee_date' => '2026-12-14'])->assertSessionHas('success');
        $this->assertSame('N-1', $invoice->fresh()->normalisee_number);
    }

    public function test_the_invoice_says_who_prepared_it_with_their_job_title_when_they_have_one(): void
    {
        $admin = $this->admin();
        $c = $this->company();
        $a = $this->stay($c, 'Ann Guest', '2026-12-01', '2026-12-03');
        $invoice = $this->issue($admin, $c, [$a]);

        // no job title: just the name (and the contact line the person has)
        $page = $this->act($admin)->get(route('admin.invoices.show', $invoice))->assertOk()->assertSee('Prepared by:', false)->assertSee($admin->name)->getContent();
        $this->assertDoesNotMatchRegularExpression('/<\/strong>\s*,/', $page);

        // with a job title and a phone: both are on the printed page, the page loads them (it used to fetch only id and name)
        $admin->update(['job_title' => 'General Manager', 'phone' => '+243 810 000 111']);
        $this->act($admin)->get(route('admin.invoices.show', $invoice))->assertOk()
            ->assertSee($admin->name . '</strong>, General Manager', false)->assertSee('+243 810 000 111')->assertSee($admin->email);
    }

    public function test_the_invoice_prints_downloads_emails_and_keeps_what_was_sent(): void
    {
        $admin = $this->admin();
        $c = $this->company();
        $a = $this->stay($c, 'Ann Guest', '2026-12-01', '2026-12-03');
        Charge::create(['stay_id' => $a->id, 'kind' => 'laundry', 'amount' => 25, 'charged_on' => '2026-12-02']);
        $invoice = $this->issue($admin, $c, [$a], ['email_after' => 1]);

        // print page: the sheet stay is a line, with its extras and the paid / balance block
        $this->act($admin)->get(route('admin.invoices.show', $invoice))->assertOk()->assertSee('Ann Guest')->assertSee('extras 25.00')->assertSee('325.00');
        $this->act($admin)->get(route('admin.invoices.pdf', $invoice))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // email: composer to the company's billing contact, send, then it is listed on the statement
        $this->act($admin)->get(route('admin.invoices.email-composer', $invoice))->assertOk()->assertSee('accounts@tmb.test')->assertSee('Dear Joel Kabeya');
        $before = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->count();
        $this->act($admin)->post(route('admin.invoices.email-send', $invoice), ['to' => 'accounts@tmb.test', 'subject' => 'Invoice', 'body' => 'Attached.'])->assertSessionHas('success');
        $this->assertSame($before + 1, app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->count());
        $this->assertSame(1, InvoiceEmail::where('invoice_id', $invoice->id)->count());

        $this->act($admin)->get(route('admin.sheet.companies.show', $c) . '?status=all')->assertSee('1 sent')->assertSee('What was sent for ' . $invoice->number)->assertSee('View email');
    }

    public function test_generate_invoice_needs_the_collate_permission_and_a_collating_company(): void
    {
        $c = $this->company('collate');
        $this->stay($c, 'Ann', '2026-12-01', '2026-12-03');
        $viewer = User::create(['name' => 'Staff', 'email' => uniqid('v') . '@example.test', 'password' => bcrypt('x'), 'role' => 'staff', 'permissions' => ['sheet_companies.view'], 'is_active' => true]);
        $this->act($viewer)->get(route('admin.sheet.companies.show', $c))->assertOk()->assertDontSee('data-collate', false);
        $this->act($viewer)->post(route('admin.invoices.collate'), ['company_id' => $c->id, 'stay_ids' => [1], 'issue_date' => '2026-12-14'])->assertForbidden();

        $individual = $this->company('individual');
        $this->stay($individual, 'Bob', '2026-12-01', '2026-12-03');
        $this->act($this->admin())->get(route('admin.sheet.companies.show', $individual))->assertOk()->assertDontSee('data-collate', false);
    }

    public function test_tva_is_added_on_top_by_default_and_taken_out_when_prices_include_it(): void
    {
        Setting::set('tax_rate', '16');
        $admin = $this->admin();
        $c = $this->company();
        $a = $this->stay($c, 'Ann', '2026-12-01', '2026-12-03');   // sheet price 300
        $q = ['company_id' => $c->id, 'stay_ids' => (string) $a->id];

        $net = $this->act($admin)->getJson(route('admin.invoices.collate-preview', $q))->assertOk()->json();
        $this->assertEquals(300, $net['totals']['subtotal']);
        $this->assertEquals(48, $net['totals']['tax']);
        $this->assertEquals(348, $net['totals']['total']);
        $this->assertEquals(16, $net['tax_rate']);

        $gross = $this->act($admin)->getJson(route('admin.invoices.collate-preview', $q + ['prices_include_tax' => 1]))->json();
        $this->assertEquals(258.62, $gross['totals']['subtotal']);
        $this->assertEquals(41.38, $gross['totals']['tax']);
        $this->assertEquals(300, $gross['totals']['total']);            // net + TVA = the sheet price again
        $this->assertEquals(258.62, $gross['lines'][0]['money']['subtotal']);

        $invoice = $this->issue($admin, $c, [$a], ['prices_include_tax' => 1]);
        $this->assertEquals(300, $invoice->total);
        $this->assertEquals(41.38, $invoice->tax);
        $this->assertEquals(300, $invoice->stays()->first()->pivot->amount);   // what a payment settles
    }

    public function test_tva_is_not_added_for_a_company_whose_exemption_is_in_order(): void
    {
        Setting::set('tax_rate', '16');
        $admin = $this->admin();
        $c = $this->company();
        $a = $this->stay($c, 'Ann', '2026-12-01', '2026-12-03');
        $q = ['company_id' => $c->id, 'stay_ids' => (string) $a->id];

        // marked exempt but no certificate yet: TVA still applies
        $c->forceFill(['tax_exempt' => true])->save();
        $this->assertEquals(48, $this->act($admin)->getJson(route('admin.invoices.collate-preview', $q))->json('totals.tax'));

        $d = \App\Models\Document::create(['title' => 'Certificate', 'category' => \App\Models\Document::TAX_CATEGORY, 'company_id' => $c->id, 'status' => 'draft']);
        $v = $d->versions()->create(['version' => 1, 'original_filename' => 'c.pdf', 'public_id' => 'test/c' . uniqid(), 'bytes' => 10, 'sha256' => str_repeat('c', 64), 'page_sizes' => [[595, 842]], 'fields' => []]);
        $d->update(['current_version_id' => $v->id]);

        $json = $this->act($admin)->getJson(route('admin.invoices.collate-preview', $q))->json();
        $this->assertEquals(0, $json['totals']['tax']);
        $this->assertEquals(300, $json['totals']['total']);
    }

    public function test_an_invoice_with_tva_on_top_can_be_paid_in_full_against_it(): void
    {
        Setting::set('tax_rate', '16');
        $admin = $this->admin();
        $c = $this->company();
        $a = $this->stay($c, 'Ann', '2026-12-01', '2026-12-03');   // sheet 300 -> invoice 348
        $invoice = $this->issue($admin, $c, [$a]);
        $this->assertEquals(348, $invoice->total);

        $store = route('admin.sheet.companies.payments.store', $c);
        $this->act($admin)->post($store, $this->pay(349, ['invoice_id' => $invoice->id, 'apply' => [$a->id => 349]]))->assertSessionHasErrors(null, 'payment');
        $this->act($admin)->post($store, $this->pay(348, ['invoice_id' => $invoice->id, 'apply' => [$a->id => 348]]))->assertSessionHasNoErrors();
        $this->assertSame('paid', $invoice->fresh()->paidSummary()['status']);
        $this->assertEquals(0, $invoice->fresh()->paidSummary()['balance']);
    }

    public function test_the_payment_dialog_lists_a_stay_on_an_invoice_only_while_the_invoice_still_asks_for_it(): void
    {
        $admin = $this->admin();
        $c = $this->company();
        $a = $this->stay($c, 'Ann Invoiced', '2026-12-01', '2026-12-03');
        $b = $this->stay($c, 'Ben Free', '2026-12-02', '2026-12-04');
        $invoice = $this->issue($admin, $c, [$a]);
        $dialog = fn () => $this->act($admin)->get(route('admin.sheet.companies.show', $c) . '?status=all')->assertOk()->getContent();
        $rows = fn (string $html) => (int) preg_match_all('/name="apply\[(\d+)\]"/', $html, $m) ? $m[1] : [];

        $this->assertEqualsCanonicalizing([(string) $a->id, (string) $b->id], $rows($dialog()));

        // paid in full against the invoice: Ann leaves the list, Ben (no invoice, still owes) stays, the invoice is no longer offered
        $this->act($admin)->post(route('admin.sheet.companies.payments.store', $c), $this->pay(300, ['invoice_id' => $invoice->id, 'apply' => [$a->id => 300]]))->assertSessionHasNoErrors();
        $html = $dialog();
        $this->assertSame([(string) $b->id], $rows($html));
        $this->assertStringNotContainsString('id="spInvoice"', $html);
    }

    public function test_the_printed_statement_says_who_printed_it(): void
    {
        $admin = $this->admin();
        $admin->forceFill(['job_title' => 'Accountant'])->save();
        $c = $this->company();
        $this->stay($c, 'Ann', '2026-12-01', '2026-12-03');

        $saved = $this->act($admin)->post(route('admin.sheet.companies.print', $c))->assertRedirect()->headers->get('Location');   // Print records it, then opens the saved page
        $this->act($admin)->get($saved)->assertOk()
            ->assertSee('Printed by')->assertSee($admin->name)->assertSee('Accountant')->assertSee('Super Admin')->assertSee('14/12/2026 at 11:00', false);   // the hotel's clock: 10:00 UTC is 11:00 in Kinshasa
    }

    public function test_email_after_generating_opens_the_composer_even_when_the_company_has_no_email(): void
    {
        $admin = $this->admin();
        $c = $this->company();
        $c->forceFill(['email' => null])->save();
        $a = $this->stay($c, 'Ann', '2026-12-01', '2026-12-03');

        $this->act($admin)->post(route('admin.invoices.collate'), ['company_id' => $c->id, 'stay_ids' => [$a->id], 'issue_date' => '2026-12-14', 'from_statement' => 1, 'email_after' => 1])
            ->assertRedirect(route('admin.sheet.companies.show', $c))->assertSessionHas('open_invoice_email');

        $invoice = Invoice::where('company_id', $c->id)->firstOrFail();
        $this->act($admin)->get(route('admin.invoices.email-composer', $invoice))->assertOk()->assertSee('Type the address to send to');
        // the statement's own email button is not greyed out either
        $this->act($admin)->get(route('admin.sheet.companies.show', $c) . '?status=all')->assertOk()->assertSee('data-invoice-email', false);
    }

    public function test_an_invoice_with_payments_cannot_be_deleted_until_the_payments_are_removed(): void
    {
        $admin = $this->admin();
        $c = $this->company();
        $a = $this->stay($c, 'Ann', '2026-12-01', '2026-12-03');
        $b = $this->stay($c, 'Ben', '2026-12-02', '2026-12-04');
        $plain = $this->issue($admin, $c, [$a]);
        $paid = $this->issue($admin, $c, [$b]);
        $this->act($admin)->post(route('admin.sheet.companies.payments.store', $c), $this->pay(100, ['invoice_id' => $paid->id, 'apply' => [$b->id => 100]]))->assertSessionHasNoErrors();

        $page = $this->act($admin)->get(route('admin.sheet.companies.show', $c) . '?status=all')->assertOk();
        $page->assertSee('Delete ' . $plain->number . '?', false)->assertSee('data-inv-del-blocked="' . $paid->displayNumber() . '"', false);

        // no payments: deleted. With payments: refused for everyone, super admin included, until the payment is removed
        $this->act($admin)->delete(route('admin.invoices.destroy', $plain))->assertSessionHas('success');
        $this->assertSame(0, $a->fresh()->invoices()->count());
        $this->act($admin)->delete(route('admin.invoices.destroy', $paid))->assertSessionHas('error', fn ($m) => str_contains($m, 'Delete those payments first'));
        $this->assertNull(Invoice::find($paid->id)->deleted_at);

        $payment = Payment::where('company_id', $c->id)->firstOrFail();
        $this->act($admin)->delete(route('admin.sheet.companies.payments.destroy', [$c, $payment]))->assertSessionHas('success');
        $this->act($admin)->delete(route('admin.invoices.destroy', $paid))->assertSessionHas('success');
        $this->assertSoftDeleted('invoices', ['id' => $paid->id]);
    }
}
