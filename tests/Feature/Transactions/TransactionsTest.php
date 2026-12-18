<?php

namespace Tests\Feature\Transactions;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Company;
use App\Models\Lead;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Transactions menu: one list of every payment (bookings, leads, daily sheet guests and companies). */
class TransactionsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow('2026-12-14 10:00:00');
        Setting::set('currency_symbol', '$');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function admin(): User
    {
        return User::create(['name' => 'Super ' . uniqid(), 'email' => uniqid('tx') . '@example.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'is_active' => true]);
    }

    protected function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    protected function stay(?Company $c, string $guest): Stay
    {
        $b = Building::create(['name' => 'BV' . uniqid()]);
        $room = $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => (string) random_int(100, 999)]);

        return Stay::create(['room_id' => $room->id, 'guest_name' => $guest, 'company_id' => $c?->id, 'arrival_date' => '2026-12-01', 'checked_out_on' => '2026-12-03', 'planned_departure' => '2026-12-03', 'rate' => 100, 'status' => 'checked_out']);
    }

    /** One payment of each kind: returns the company. */
    protected function makePayments(): Company
    {
        $c = Company::create(['name' => 'TMB ' . uniqid(), 'invoice_type' => 'collate', 'is_active' => true]);
        $room = Room::query()->first() ?? Room::create([
            'room_type_id' => RoomType::create(['name' => 'T', 'slug' => uniqid('t-'), 'is_active' => true])->id, 'name' => 'R', 'description' => 'R', 'slug' => uniqid('r-'), 'room_number' => '901', 'price_per_night' => 100, 'is_active' => true,
        ]);
        $booking = Booking::create(['room_id' => $room->id, 'company_id' => $c->id, 'guest_first_name' => 'Ana', 'guest_last_name' => 'Booker', 'guest_email' => 'a@example.test', 'check_in' => '2026-12-01', 'check_out' => '2026-12-03', 'nights' => 2, 'adults' => 1, 'children' => 0,
            'price_per_night' => 100, 'subtotal' => 200, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 200, 'status' => 'confirmed', 'payment_status' => 'pending', 'source' => 'admin']);
        BookingPayment::create(['booking_id' => $booking->id, 'amount' => 50, 'paid_at' => '2026-12-05', 'method' => 'cash', 'reference' => 'PV-BOOK']);
        $lead = Lead::create(['contact_name' => 'Asha Leadwoman', 'organization' => 'Acme', 'email' => 'asha@example.test', 'enquiry_type' => 'conference', 'source' => 'phone', 'status' => 'won', 'priority' => 'warm']);
        BookingPayment::create(['lead_id' => $lead->id, 'amount' => 70, 'paid_at' => '2026-11-20', 'method' => 'cheque', 'reference' => 'CHQ-LEAD', 'bank_name' => 'Rawbank', 'account_holder' => 'Acme']);
        $guestStay = $this->stay($c, 'Gus Guest');
        $p = Payment::create(['company_id' => null, 'amount' => 30, 'paid_on' => '2026-12-10', 'method' => 'card', 'reference' => 'AUTH-GUEST']);
        $p->allocations()->create(['stay_id' => $guestStay->id, 'amount' => 30]);
        $s1 = $this->stay($c, 'Cora Company');
        $s2 = $this->stay($c, 'Dan Company');
        $cp = Payment::create(['company_id' => $c->id, 'amount' => 200, 'paid_on' => '2026-12-12', 'method' => 'bank_transfer', 'reference' => 'WIRE-CO', 'bank_name' => 'Equity']);
        $cp->allocations()->create(['stay_id' => $s1->id, 'amount' => 120]);
        $cp->allocations()->create(['stay_id' => $s2->id, 'amount' => 80]);

        return $c;
    }

    public function test_every_kind_of_payment_is_in_one_list_with_totals(): void
    {
        $c = $this->makePayments();
        $admin = $this->admin();

        $resp = $this->act($admin)->get(route('admin.transactions.index'))->assertOk();
        $resp->assertSee('PV-BOOK')->assertSee('CHQ-LEAD')->assertSee('AUTH-GUEST')->assertSee('WIRE-CO')
            ->assertSee('Booking')->assertSee('Lead')->assertSee('Daily sheet · guest')->assertSee('Daily sheet · company')
            ->assertSee('for Cora Company, Dan Company');
        $summary = $resp->viewData('summary');
        $mine = collect($resp->viewData('rows')->items())->whereIn('reference', ['PV-BOOK', 'CHQ-LEAD', 'AUTH-GUEST', 'WIRE-CO']);
        $this->assertSame(4, $mine->count());
        $this->assertEquals(350, $mine->sum('amount'));
        $this->assertGreaterThanOrEqual(350, $summary['total']);
    }

    public function test_a_card_payment_shows_the_last_four_digits_next_to_the_method(): void
    {
        $lead = Lead::create(['contact_name' => 'Cardy Lead', 'organization' => 'Acme', 'email' => 'cardy@example.test', 'enquiry_type' => 'conference', 'source' => 'phone', 'status' => 'won', 'priority' => 'warm']);
        BookingPayment::create(['lead_id' => $lead->id, 'amount' => 41, 'paid_at' => '2026-12-13', 'method' => 'card', 'reference' => 'AUTH-LEAD-CARD', 'details' => ['auth_code' => 'AUTH-LEAD-CARD', 'last4' => '4242']]);
        BookingPayment::create(['lead_id' => $lead->id, 'amount' => 42, 'paid_at' => '2026-12-13', 'method' => 'cash', 'reference' => 'PV-NOT-CARD', 'details' => ['last4' => '9999']]);   // only a card shows it
        BookingPayment::create(['lead_id' => $lead->id, 'amount' => 43, 'paid_at' => '2026-12-13', 'method' => 'card', 'reference' => 'AUTH-NO-DIGITS', 'details' => ['auth_code' => 'AUTH-NO-DIGITS']]);   // last 4 is optional
        $guestStay = $this->stay(null, 'Sheet Carder');
        $p = Payment::create(['amount' => 44, 'paid_on' => '2026-12-13', 'method' => 'card', 'reference' => 'AUTH-SHEET-CARD', 'details' => ['last4' => '1234']]);
        $p->allocations()->create(['stay_id' => $guestStay->id, 'amount' => 44]);

        $html = $this->act($this->admin())->get(route('admin.transactions.index'))->assertOk()->assertSee('AUTH-LEAD-CARD')->assertSee('AUTH-SHEET-CARD')->assertSee('AUTH-NO-DIGITS')->getContent();
        $this->assertMatchesRegularExpression('/Card\s*<span class="cs-muted" title="Last 4 digits of the card">•••• 4242<\/span>/u', $html);
        $this->assertMatchesRegularExpression('/Card\s*<span class="cs-muted" title="Last 4 digits of the card">•••• 1234<\/span>/u', $html);
        $this->assertStringNotContainsString('•••• 9999', $html);
        $this->assertSame(2, substr_count($html, 'Last 4 digits of the card'));
    }

    public function test_filters_narrow_the_list_and_the_totals(): void
    {
        $c = $this->makePayments();
        $admin = $this->admin();
        $get = fn (array $q) => $this->act($admin)->get(route('admin.transactions.index', $q))->assertOk();
        $refs = fn ($resp) => collect($resp->viewData('rows')->items())->pluck('reference')->all();

        $r = $get(['company' => $c->id]);
        $this->assertEqualsCanonicalizing(['PV-BOOK', 'AUTH-GUEST', 'WIRE-CO'], $refs($r));   // the lead payment has no company
        $this->assertEquals(280, $r->viewData('summary')['total']);

        $this->assertSame(['CHQ-LEAD'], $refs($get(['source' => 'lead', 'q' => 'CHQ'])));
        $this->assertSame(['WIRE-CO'], $refs($get(['company' => $c->id, 'method' => 'bank_transfer'])));
        $this->assertSame(['WIRE-CO'], $refs($get(['company' => $c->id, 'min' => 100])));
        // dates: 5 Dec booking payment and 20 Nov lead payment fall in this range, the 10 / 12 Dec ones do not
        $in = $refs($get(['from' => '2026-11-01', 'to' => '2026-12-05']));
        $this->assertContains('PV-BOOK', $in); $this->assertContains('CHQ-LEAD', $in); $this->assertNotContains('WIRE-CO', $in);
        $this->assertSame(['CHQ-LEAD'], $refs($get(['company' => '', 'proof' => 'missing', 'method' => 'cheque'])));
        $this->assertSame(['WIRE-CO'], $refs($get(['company' => $c->id, 'period' => '30', 'source' => 'sheet_company'])));
        $this->assertSame([], $refs($get(['q' => 'definitely-not-there'])));
        $get(['q' => 'definitely-not-there'])->assertSee('No payments match these filters');
    }

    public function test_sorting_by_amount_and_date(): void
    {
        $c = $this->makePayments();
        $admin = $this->admin();
        $order = fn (array $q) => collect($this->act($admin)->get(route('admin.transactions.index', ['company' => $c->id] + $q))->viewData('rows')->items())->pluck('reference')->all();

        $this->assertSame(['WIRE-CO', 'PV-BOOK', 'AUTH-GUEST'], $order(['sort' => 'amount']));
        $this->assertSame(['AUTH-GUEST', 'PV-BOOK', 'WIRE-CO'], $order(['sort' => 'amount', 'dir' => 'asc']));
        $this->assertSame(['WIRE-CO', 'AUTH-GUEST', 'PV-BOOK'], $order(['sort' => 'date']));
        $this->assertSame(['PV-BOOK', 'AUTH-GUEST', 'WIRE-CO'], $order(['sort' => 'date', 'dir' => 'asc']));
    }

    public function test_csv_export_follows_the_filters_and_needs_the_permission(): void
    {
        $c = $this->makePayments();
        $admin = $this->admin();
        $csv = $this->act($admin)->get(route('admin.transactions.csv', ['company' => $c->id]))->assertOk()->streamedContent();
        $this->assertStringContainsString('WIRE-CO', $csv);
        $this->assertStringContainsString('PV-BOOK', $csv);
        $this->assertStringNotContainsString('CHQ-LEAD', $csv);

        $viewer = User::create(['name' => 'Viewer', 'email' => uniqid('v') . '@example.test', 'password' => bcrypt('x'), 'role' => 'staff', 'is_active' => true, 'permissions' => ['transactions.view']]);
        $this->act($viewer)->get(route('admin.transactions.index'))->assertOk()->assertDontSee('filetype-csv', false);
        $this->act($viewer)->get(route('admin.transactions.csv'))->assertForbidden();
        $nobody = User::create(['name' => 'Nobody', 'email' => uniqid('n') . '@example.test', 'password' => bcrypt('x'), 'role' => 'staff', 'is_active' => true, 'permissions' => []]);
        $this->act($nobody)->get(route('admin.transactions.index'))->assertForbidden();
    }

    public function test_the_sidebar_and_header_link_to_transactions(): void
    {
        $this->makePayments();
        $admin = $this->admin();
        $this->act($admin)->get(route('admin.transactions.index'))->assertSee(route('admin.transactions.index', ['restore' => 1]), false);
    }

    public function test_the_company_statement_has_a_payments_tab_with_only_that_companys_payments(): void
    {
        $c = $this->makePayments();
        $other = Company::create(['name' => 'Other ' . uniqid(), 'invoice_type' => 'collate', 'is_active' => true]);
        $os = $this->stay($other, 'Olga Other');
        $op = Payment::create(['company_id' => $other->id, 'amount' => 999, 'paid_on' => '2026-12-11', 'method' => 'cash', 'reference' => 'OTHER-CO']);
        $op->allocations()->create(['stay_id' => $os->id, 'amount' => 999]);
        $admin = $this->admin();

        $page = $this->act($admin)->get(route('admin.sheet.companies.show', $c))->assertOk();
        $page->assertSee('Payments')->assertDontSee('AUTH-GUEST')->assertDontSee('WIRE-CO');   // stays tab is the default

        $tab = $this->act($admin)->get(route('admin.sheet.companies.show', [$c, 'view' => 'payments']))->assertOk();
        $tab->assertSee('WIRE-CO')->assertSee('AUTH-GUEST')->assertSee('PV-BOOK')->assertDontSee('OTHER-CO')->assertDontSee('CHQ-LEAD');
        $this->assertEquals(280, $tab->viewData('paymentsTab')['summary']['total']);

        // the company can't be overridden from the address, filters and sorting work inside the tab
        $this->act($admin)->get(route('admin.sheet.companies.show', [$c, 'view' => 'payments']) . '&company=' . $other->id)->assertOk()->assertDontSee('OTHER-CO')->assertSee('WIRE-CO');
        $this->act($admin)->get(route('admin.sheet.companies.show', [$c, 'view' => 'payments', 'method' => 'card']))->assertSee('AUTH-GUEST')->assertDontSee('WIRE-CO');
        $this->act($admin)->get(route('admin.sheet.companies.show', [$c, 'view' => 'payments', 'sort' => 'amount', 'dir' => 'asc']))->assertSeeInOrder(['AUTH-GUEST', 'PV-BOOK', 'WIRE-CO']);
    }

    public function test_payments_tab_delete_follows_the_delete_permission(): void
    {
        $c = $this->makePayments();
        $mk = fn (array $perms) => User::create(['name' => 'S' . uniqid(), 'email' => uniqid('s') . '@example.test', 'password' => bcrypt('x'), 'role' => 'staff', 'is_active' => true, 'permissions' => $perms]);
        $url = route('admin.sheet.companies.show', [$c, 'view' => 'payments']);

        $this->act($mk(['sheet_companies.view']))->get($url)->assertOk()->assertSee('WIRE-CO')->assertDontSee('Remove payment');
        $this->act($mk(['sheet_companies.view', 'sheet_companies.payment_delete']))->get($url)->assertOk()->assertSee('Remove payment');
        $admin = $this->admin();
        $wire = Payment::where('reference', 'WIRE-CO')->firstOrFail();
        $this->act($admin)->delete(route('admin.sheet.companies.payments.destroy', [$c, $wire]))->assertSessionHas('success');
        $this->act($admin)->get($url)->assertDontSee('WIRE-CO');
    }
}
