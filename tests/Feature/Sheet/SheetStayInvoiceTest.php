<?php

namespace Tests\Feature\Sheet;

use App\Models\Document;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Sheet\SeedLog;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\Sheet\SheetSeeder;
use App\Services\StayBilling;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\Support\SheetInvoiceFixtures;
use Tests\TestCase;

/** Invoices for one daily-sheet guest, issued from the guest panel: who they are billed to, what they take, paying them. */
class SheetStayInvoiceTest extends TestCase
{
    use DatabaseTransactions, SheetInvoiceFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSheetInvoices();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** The "New invoice" form, everything ticked unless said otherwise. */
    private function post_(User $u, Stay $s, array $more = [])
    {
        return $this->act($u)->post(route('admin.invoices.stay-store', $s), $more + [
            'issue_date' => '2026-12-14', 'room' => 1, 'upto' => '2026-12-14', 'charge_ids' => $s->charges()->pluck('id')->all(),
        ]);
    }

    private function issue(User $u, Stay $s, array $more = []): Invoice
    {
        $this->post_($u, $s, $more)->assertSessionHasNoErrors()->assertSessionMissing('error');

        return Invoice::where('type', 'stay')->latest('id')->firstOrFail();
    }

    private function unbilled(Stay $s): float
    {
        return app(StayBilling::class)->unbilled($s->fresh())['total'];
    }

    public function test_a_guest_without_a_company_is_billed_with_tva_on_top(): void
    {
        Setting::set('tax_rate', '16');
        $s = $this->stay(null, 'Amani Bora', '2026-12-10', null, ['guest_initials' => 'Mr', 'guest_email' => 'amani@example.test']);
        $resto = $this->charge($s, 46);

        $inv = $this->issue($this->admin(), $s, ['notes' => 'Room and dinner']);

        $this->assertMatchesRegularExpression('/^INV-2026-\d{4}$/', $inv->number);
        $this->assertNull($inv->company_id);
        $this->assertNull($inv->booking_id);
        $this->assertEquals(546, $inv->subtotal);
        $this->assertEquals(87.36, $inv->tax);
        $this->assertEquals(633.36, $inv->total);
        $this->assertSame('Mr Amani Bora', $inv->booking_snapshot['name']);
        $this->assertSame('amani@example.test', $inv->booking_snapshot['email']);
        $this->assertSame('Room and dinner', $inv->notes);
        $link = $inv->stays()->firstOrFail()->pivot;
        $this->assertEquals(633.36, $link->amount);
        $this->assertSame([5, 500.0], [(int) $s->fresh()->invoices->first()->pivot->days, (float) $s->fresh()->invoices->first()->pivot->room_amount]);
        $this->assertEquals([$resto->id => 46], app(StayBilling::class)->billed($s->fresh())['charges']);
        $this->assertCount(2, $inv->items);
        $this->assertEquals(0, $this->unbilled($s));
    }

    public function test_sheet_prices_can_be_taken_as_including_tva(): void
    {
        Setting::set('tax_rate', '16');
        $s = $this->stay();

        $inv = $this->issue($this->admin(), $s, ['prices_include_tax' => 1]);

        $this->assertEquals(500, $inv->total);
        $this->assertEquals(431.03, $inv->subtotal);
        $this->assertEquals(68.97, $inv->tax);
        $this->assertEquals(0, $this->unbilled($s)); // what is billed is remembered in sheet prices
    }

    public function test_an_individual_company_is_billed_and_a_collate_only_one_is_refused(): void
    {
        $admin = $this->admin();
        $c = $this->company('individual');
        $inv = $this->issue($admin, $this->stay($c));
        $this->assertSame($c->id, $inv->company_id);
        $this->assertSame($c->name, $inv->company_snapshot['name']);

        $both = $this->company('collate_individual');
        $this->assertSame($both->id, $this->issue($admin, $this->stay($both))->company_id);

        $only = $this->stay($this->company('collate'));
        $this->post_($admin, $only)->assertSessionHas('error');
        $this->assertSame(0, $only->invoices()->count());
    }

    public function test_an_exempt_company_is_billed_without_tva_after_the_consent(): void
    {
        Setting::set('tax_rate', '16');
        $admin = $this->admin();
        $c = $this->company('individual', ['tax_exempt' => true]);
        $d = Document::create(['title' => 'Certificate', 'category' => Document::TAX_CATEGORY, 'company_id' => $c->id, 'status' => 'draft']);
        $v = $d->versions()->create(['version' => 1, 'original_filename' => 'c.pdf', 'public_id' => 'test/c' . uniqid(), 'bytes' => 10, 'sha256' => str_repeat('c', 64), 'page_sizes' => [[595, 842]], 'fields' => []]);
        $d->update(['current_version_id' => $v->id]);
        $s = $this->stay($c);

        $this->post_($admin, $s)->assertSessionHasErrors('exempt_consent', null, 'stayInvoice');
        $this->assertSame(0, $s->invoices()->count());

        $inv = $this->issue($admin, $s, ['exempt_consent' => 1]);
        $this->assertTrue($inv->tax_exempt);
        $this->assertEquals(0, $inv->tax);
        $this->assertEquals(500, $inv->total);
        $this->assertSame($admin->id, $inv->exempt_consent_by);
    }

    public function test_a_stay_can_have_several_invoices_and_nothing_is_billed_twice(): void
    {
        $admin = $this->admin();
        $s = $this->stay();
        $resto = $this->charge($s, 46);

        $first = $this->issue($admin, $s, ['upto' => '2026-12-11', 'charge_ids' => []]);
        $this->assertEquals(200, $first->total);
        $this->assertSame('10 Dec – 11 Dec 2026', $first->items[0]['dates']);

        $second = $this->issue($admin, $s, ['room' => 0, 'charge_ids' => [$resto->id]]);
        $this->assertEquals(46, $second->total);

        $third = $this->issue($admin, $s, ['charge_ids' => [$resto->id]]); // the charge is already billed: only the days
        $this->assertEquals(300, $third->total);
        $this->assertSame('12 Dec – 14 Dec 2026', $third->items[0]['dates']);

        $this->post_($admin, $s)->assertSessionHas('error'); // a second submit: nothing left
        $this->assertSame(3, $s->invoices()->count());

        // a charge that goes up later is billed for the difference
        $resto->update(['amount' => 56]);
        $this->assertEquals(10, $this->issue($admin, $s, ['room' => 0, 'charge_ids' => [$resto->id]])->total);
    }

    public function test_the_invoice_page_and_pdf(): void
    {
        $admin = $this->admin();
        $s = $this->stay(null, 'Amani Bora');
        $this->charge($s, 46);
        $inv = $this->issue($admin, $s);
        $this->received($s, 100);

        $this->act($admin)->get(route('admin.invoices.show', $inv))->assertOk()
            ->assertSee($inv->number)->assertSee('Bill To')->assertSee('Amani Bora')->assertSee('Room ' . $s->room->number)
            ->assertSee('Restaurant')->assertSee('546.00')->assertSee('Balance due')->assertSee('446.00');
        $this->act($admin)->get(route('admin.invoices.pdf', $inv))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_deleting_frees_what_it_billed_and_is_refused_once_paid(): void
    {
        $admin = $this->admin();
        $s = $this->stay();
        $inv = $this->issue($admin, $s);

        $this->act($admin)->delete(route('admin.invoices.destroy', $inv))->assertSessionHas('success');
        $this->assertSoftDeleted($inv);
        $this->assertEquals(500, $this->unbilled($s));

        $again = $this->issue($admin, $s);
        $this->assertNotSame($inv->number, $again->number);
        $this->received($s, 10);
        $staff = User::create(['name' => 'Staff ' . uniqid(), 'email' => uniqid('st') . '@example.test', 'password' => bcrypt('x'), 'role' => 'staff', 'permissions' => ['invoices.view', 'invoices.delete'], 'is_active' => true]);
        $this->act($staff)->delete(route('admin.invoices.destroy', $again))->assertSessionHas('error');
        $this->assertNotSoftDeleted($again);

        // a super admin may: the receipt is only money on the guest (not booked against the invoice), so it stays as it was
        $this->act($admin)->delete(route('admin.invoices.destroy', $again))->assertSessionHas('success', fn ($m) => str_contains($m, 'stays on the guests as it was'));
        $this->assertSoftDeleted($again);
        $this->assertEquals(10, $s->fresh()->load('allocations.payment')->paidTotal(today()));
    }

    public function test_an_invoiced_stay_cannot_be_removed(): void
    {
        $admin = $this->admin();
        $s = $this->stay();
        $this->issue($admin, $s); // room only: no charges, payments or factures

        $this->act($admin)->delete(route('admin.sheet.stays.destroy', $s))->assertSessionHas('error');
        $this->assertNotNull($s->fresh());

        SeedLog::mark('test', 'stay', $s->id); // neither does "Remove loaded Excel data" take it
        app(SheetSeeder::class)->remove();
        $this->assertNotNull($s->fresh());
    }

    public function test_normalisee_needs_a_payment_on_the_stay(): void
    {
        $admin = $this->admin();
        $s = $this->stay();
        $this->post_($admin, $s, ['normalisee_number' => 'NRM-1', 'normalisee_date' => '2026-12-14'])->assertSessionHasErrors('normalisee_number', null, 'stayInvoice');
        $this->assertSame(0, $s->invoices()->count());

        $inv = $this->issue($admin, $s);
        $this->act($admin)->patch(route('admin.invoices.normalisee', $inv), ['normalisee_number' => 'NRM-1', 'normalisee_date' => '2026-12-14'])->assertSessionHas('error');

        $this->received($s, 10);
        $this->act($admin)->patch(route('admin.invoices.normalisee', $inv), ['normalisee_number' => 'NRM-1', 'normalisee_date' => '2026-12-14'])->assertSessionHas('success');
        $this->assertSame('NRM-1', $inv->fresh()->normalisee_number);
    }

    public function test_the_invoices_list_shows_and_filters_guest_invoices(): void
    {
        $admin = $this->admin();
        $s = $this->stay(null, 'Listed Guest');
        $inv = $this->issue($admin, $s);
        $this->received($s, 100);

        $this->act($admin)->get(route('admin.invoices.index', ['type' => 'stay']))->assertOk()
            ->assertSee($inv->number)->assertSee('Listed Guest')->assertSee('Room ' . $s->room->number)->assertSee('100.00 paid');
        $this->act($admin)->get(route('admin.invoices.index', ['search' => 'Listed Guest']))->assertSee($inv->number);
        $this->act($admin)->get(route('admin.invoices.index', ['type' => 'internal']))->assertDontSee($inv->number);
        $this->assertStringContainsString('Listed Guest', $this->act($admin)->get(route('admin.invoices.export'))->streamedContent());
    }

    public function test_issuing_needs_its_permission(): void
    {
        $s = $this->stay();
        $this->post_($this->staff(['sheet.view', 'invoices.view']), $s)->assertForbidden();
        $this->assertSame(0, $s->invoices()->count());

        $this->post_($this->staff(['sheet.view', 'invoices.stay_create']), $s, ['_back' => '/admin/sheet'])
            ->assertRedirect('/admin/sheet?open=' . $s->id . '&focus=invoice')->assertSessionHas('success');
        $this->assertSame(1, $s->invoices()->count());
    }

    private function panel(User $u, Stay $s)
    {
        return $this->act($u)->get(route('admin.sheet.stays.show', $s))->assertOk();
    }

    public function test_the_panel_lists_invoices_and_offers_only_what_is_not_billed(): void
    {
        $admin = $this->admin();
        $s = $this->stay();
        $resto = $this->charge($s, 46);

        $this->panel($admin, $s)->assertSee('data-focus="invoice"', false)->assertSee('Not invoiced yet')
            ->assertSee('New invoice')->assertSee(route('admin.invoices.stay-store', $s))
            ->assertSee('name="charge_ids[]" value="' . $resto->id . '"', false)->assertSee('546.00');

        $inv = $this->issue($admin, $s);
        $this->panel($admin, $s)->assertSee($inv->number)->assertSee('Unpaid')->assertSee('Everything is invoiced')
            ->assertDontSee('New invoice')->assertSee(route('admin.invoices.show', $inv))->assertSee(route('admin.invoices.pdf', $inv))
            ->assertSee(route('admin.invoices.email-composer', $inv))->assertSee(route('admin.invoices.destroy', $inv));

        $this->received($s, 100);
        $this->panel($admin, $s)->assertSee('Part paid')->assertDontSee('name="_method" value="DELETE"><input type="hidden" name="_back" value="/admin/sheet"><button class="cp-x" aria-label="Delete ' . $inv->number, false);

        $resto->update(['amount' => 20]);
        $this->panel($admin, $s)->assertSee('is now $20.00');
    }

    public function test_the_panel_sends_a_collating_company_to_its_statement(): void
    {
        $admin = $this->admin();
        $only = $this->company('collate');
        $s = $this->stay($only);
        $this->panel($admin, $s)->assertSee('Add to company invoice')->assertDontSee('New invoice')
            ->assertSee(route('admin.sheet.companies.show', [$only, 'status' => 'all', 'collate_stay' => $s->id]));

        $both = $this->company('collate_individual');
        $this->panel($admin, $this->stay($both))->assertSee('Add to company invoice')->assertSee('New invoice');

        $this->panel($admin, $this->stay($this->company('individual')))->assertDontSee('Add to company invoice')->assertSee('New invoice');
    }

    public function test_the_panel_hides_invoices_without_the_permission(): void
    {
        $s = $this->stay();
        $this->panel($this->staff(['sheet.view']), $s)->assertDontSee('data-focus="invoice"', false);
        $this->panel($this->staff(['sheet.view', 'invoices.view']), $s)->assertSee('data-focus="invoice"', false)->assertDontSee('New invoice');
        $this->panel($this->staff(['sheet.view', 'invoices.stay_create']), $s)->assertSee('New invoice');
    }

    public function test_a_guest_invoice_is_emailed_to_the_guest(): void
    {
        $admin = $this->admin();
        $s = $this->stay(null, 'Amani Bora', '2026-12-10', null, ['guest_email' => 'amani@example.test']);
        $inv = $this->issue($admin, $s);

        $this->act($admin)->get(route('admin.invoices.email-composer', $inv))->assertOk()
            ->assertSee('amani@example.test')->assertSee('Dear Amani Bora')->assertSee('the stay of Amani Bora (10 Dec – 14 Dec 2026)')->assertSee('500.00');
        $this->act($admin)->post(route('admin.invoices.email-send', $inv), ['to' => 'amani@example.test', 'subject' => 'Invoice', 'body' => 'Attached.'])->assertSessionHas('success');
        $this->assertSame('amani@example.test', \App\Models\InvoiceEmail::where('invoice_id', $inv->id)->firstOrFail()->to_address);
    }

    public function test_a_company_guest_invoice_goes_to_the_company_and_a_missing_address_can_be_typed(): void
    {
        $admin = $this->admin();
        $c = $this->company('individual');
        $inv = $this->issue($admin, $this->stay($c));
        $this->act($admin)->get(route('admin.invoices.email-composer', $inv))->assertOk()->assertSee('accounts@tmb.test')->assertSee('Dear Joel Kabeya');

        $none = $this->issue($admin, $this->stay(null, 'No Address'));
        $this->act($admin)->get(route('admin.invoices.email-composer', $none))->assertOk()->assertSee('No email address is on file');
        $this->act($admin)->post(route('admin.invoices.email-send', $none), ['to' => 'typed@example.test', 'subject' => 'Invoice', 'body' => 'Attached.'])->assertSessionHas('success');
    }

    public function test_email_after_generating_opens_the_composer(): void
    {
        $admin = $this->admin();
        $s = $this->stay();
        $this->post_($admin, $s, ['email_after' => 1, '_back' => '/admin/sheet'])->assertSessionHas('open_invoice_email');
        $inv = Invoice::where('type', 'stay')->latest('id')->firstOrFail();

        $this->act($admin)->withSession(['open_invoice_email' => $inv->id])->get(route('admin.sheet.index'))->assertOk()
            ->assertSee('bmOpenComposer(' . json_encode(route('admin.invoices.email-composer', $inv->id)), false);
    }

    private function payStay(User $u, Stay $s, float $amount, array $more = [])
    {
        return $this->act($u)->post(route('admin.sheet.payments.store', $s), $this->paymentForm($amount, $more + ['_back' => '/admin/sheet']));
    }

    public function test_a_payment_can_be_recorded_against_an_invoice(): void
    {
        $admin = $this->admin();
        $s = $this->stay();
        $inv = $this->issue($admin, $s);   // 500

        $this->payStay($admin, $s, 200, ['invoice_id' => $inv->id])->assertSessionHasNoErrors();
        $this->assertSame($inv->id, \App\Models\Sheet\Payment::where('amount', 200)->firstOrFail()->invoice_id);
        $this->assertSame('part', $inv->fresh()->paidSummary()['status']);

        $this->payStay($admin, $s, 300, ['invoice_id' => $inv->id])->assertSessionHasNoErrors();
        $this->assertSame('paid', $inv->fresh()->paidSummary()['status']);
    }

    public function test_a_payment_against_an_invoice_is_limited_to_what_it_asks_of_this_guest(): void
    {
        $admin = $this->admin();
        $s = $this->stay();
        $inv = $this->issue($admin, $s);
        $other = $this->issue($admin, $this->stay(null, 'Somebody Else'));

        $this->payStay($admin, $s, 600, ['invoice_id' => $inv->id])->assertSessionHasErrors('amount', null, 'payment');
        $this->payStay($admin, $s, 100, ['invoice_id' => $other->id])->assertSessionHasErrors('invoice_id', null, 'payment');
        $this->assertSame(0, \App\Models\Sheet\Payment::whereHas('allocations', fn ($q) => $q->where('stay_id', $s->id))->count());
    }

    public function test_the_payment_dialog_gets_the_open_invoices_also_when_the_sheet_says_paid(): void
    {
        Setting::set('tax_rate', '16');
        $admin = $this->admin();
        $s = $this->stay();
        $inv = $this->issue($admin, $s);   // 580 with TVA, the sheet asks 500
        $this->received($s, 500);

        $cfg = '&quot;invoices&quot;:[{&quot;id&quot;:' . $inv->id . ',&quot;number&quot;:&quot;' . $inv->number . '&quot;,&quot;remaining&quot;:80';
        $this->act($admin)->get(route('admin.sheet.index'))->assertOk()->assertSee($cfg, false)->assertSee('Record a payment for ' . $s->guest_name)->assertSee('Against invoice');
        $this->panel($admin, $s)->assertSee($cfg, false);
    }

    public function test_the_company_statement_settles_a_one_guest_invoice(): void
    {
        $admin = $this->admin();
        $c = $this->company('individual');
        $s = $this->stay($c);
        $inv = $this->issue($admin, $s);   // 500
        $page = route('admin.sheet.companies.show', $c) . '?status=all';
        $this->act($admin)->get($page)->assertOk()->assertSee('Against invoice')->assertSee($inv->number . ' ·');

        $this->act($admin)->post(route('admin.sheet.companies.payments.store', $c), $this->paymentForm(500, ['invoice_id' => $inv->id, 'apply' => [$s->id => 500]]))->assertSessionHasNoErrors();
        $this->assertSame('paid', $inv->fresh()->paidSummary()['status']);

        // a charge added later is still payable as a general payment
        $this->charge($s, 30);
        $this->act($admin)->get($page)->assertOk()->assertSee('name="apply[' . $s->id . ']"', false);
    }

    private function collate(User $u, \App\Models\Company $c, array $stays)
    {
        return $this->act($u)->post(route('admin.invoices.collate'), ['company_id' => $c->id, 'stay_ids' => array_map(fn ($s) => $s->id, $stays), 'from_statement' => 1, 'issue_date' => '2026-12-14']);
    }

    private function collatePreview(User $u, \App\Models\Company $c, array $query): array
    {
        return $this->act($u)->getJson(route('admin.invoices.collate-preview', ['company_id' => $c->id] + $query))->assertOk()->json('lines');
    }

    public function test_a_collated_invoice_bills_only_what_the_guest_invoice_left(): void
    {
        $admin = $this->admin();
        $c = $this->company('collate_individual');
        $s = $this->stay($c);
        $resto = $this->charge($s, 46);
        $this->issue($admin, $s, ['charge_ids' => []]);   // the room only

        $lines = $this->collatePreview($admin, $c, ['stay_ids' => $s->id]);
        $this->assertEquals(46, $lines[0]['total']);
        $this->collate($admin, $c, [$s])->assertSessionHasNoErrors();

        $inv = Invoice::where('type', 'collated')->where('company_id', $c->id)->firstOrFail();
        $this->assertEquals(46, (float) $inv->total);
        $pivot = $s->fresh()->invoices->firstWhere('id', $inv->id)->pivot;
        $this->assertSame(0, (int) $pivot->days);
        $this->assertEquals([$resto->id => 46], json_decode($pivot->charges, true));
        $this->act($admin)->get(route('admin.invoices.show', $inv))->assertOk()->assertSee('extras');
    }

    public function test_an_in_house_guest_collated_today_offers_the_next_day_tomorrow(): void
    {
        $admin = $this->admin();
        $c = $this->company('collate');
        $s = $this->stay($c);
        $this->collate($admin, $c, [$s])->assertSessionHasNoErrors();
        $this->assertEquals(500, (float) Invoice::where('company_id', $c->id)->firstOrFail()->total);

        Carbon::setTestNow('2026-12-15 10:00:00');
        $line = $this->collatePreview($admin, $c, ['stay_ids' => $s->id])[0];
        $this->assertEquals(100, $line['total']);
        $this->assertNull($line['invoiced']);
        $this->collate($admin, $c, [$s])->assertSessionHasNoErrors();
        $this->assertEquals(600, (float) Invoice::where('company_id', $c->id)->sum('total'));
    }

    public function test_the_statement_says_part_invoiced_and_a_fully_billed_stay_is_not_offered_again(): void
    {
        $admin = $this->admin();
        $c = $this->company('collate_individual');
        $s = $this->stay($c, 'Amani Bora', '2026-12-10', '2026-12-12');
        $this->charge($s, 30);
        $this->issue($admin, $s, ['charge_ids' => []]);
        $page = fn (string $status) => $this->act($admin)->get(route('admin.sheet.companies.show', $c) . '?status=' . $status)->assertOk();
        $page('uninvoiced')->assertSee('Part invoiced')->assertSee('data-stay="' . $s->id . '"', false);
        $page('invoiced')->assertDontSee('data-stay="' . $s->id . '"', false);

        $this->collate($admin, $c, [$s])->assertSessionHasNoErrors();
        $page('invoiced')->assertSee('data-stay="' . $s->id . '"', false)->assertDontSee('Part invoiced');

        $this->assertSame([], $this->collatePreview($admin, $c, ['from' => '2026-12', 'to' => '2026-12', 'mode' => 'A']));
        $this->assertNotNull($this->collatePreview($admin, $c, ['stay_ids' => $s->id])[0]['invoiced']);
        $this->collate($admin, $c, [$s])->assertSessionHasErrors('booking_ids');
    }

    public function test_the_panel_link_opens_the_company_invoice_dialog_for_that_guest(): void
    {
        $admin = $this->admin();
        $c = $this->company('collate');
        $s = $this->stay($c);

        $this->act($admin)->get(route('admin.sheet.companies.show', [$c, 'status' => 'all', 'collate_stay' => $s->id]))->assertOk()
            ->assertSee('id="cpCollateStay"', false)->assertSee('data-stays="[' . $s->id . ']"', false);
        $this->act($admin)->get(route('admin.sheet.companies.show', [$this->company('collate'), 'collate_stay' => $s->id]))->assertOk()->assertDontSee('id="cpCollateStay"', false);
    }

    public function test_a_refused_payment_reopens_the_dialog_with_the_chosen_invoice(): void
    {
        $admin = $this->admin();
        $s = $this->stay();
        $inv = $this->issue($admin, $s);

        $this->act($admin)->withSession(['_old_input' => ['_stay' => $s->id, 'invoice_id' => $inv->id, 'amount' => '600']])->get(route('admin.sheet.index'))->assertOk()
            ->assertSee('invoice: ' . json_encode($inv->id), false);
    }

    public function test_a_guest_who_has_left_is_invoiced_by_nights_and_one_still_in_the_house_by_days(): void
    {
        $admin = $this->admin();

        $left = $this->stay(null, 'Nightly Guest', '2026-12-10', '2026-12-13');   // nights 10, 11 and 12
        $inv = $this->issue($admin, $left);
        $room = collect($inv->items)->firstWhere('category', 'room');
        $this->assertSame('3 nights', $room['qty_label']);
        $this->assertSame('10 Dec – 13 Dec 2026', $room['dates'], 'from the arrival to the check-out day');
        $this->assertEquals(300, (float) $left->fresh()->invoices->first()->pivot->room_amount);
        $this->assertEquals(0, $this->unbilled($left));

        $in = $this->stay(null, 'Still Here', '2026-12-10', null);                  // in the house: today counts
        $inv2 = $this->issue($admin, $in);
        $room2 = collect($inv2->items)->firstWhere('category', 'room');
        $this->assertSame('5 days', $room2['qty_label']);
        $this->assertSame('10 Dec – 14 Dec 2026', $room2['dates']);
    }
}
