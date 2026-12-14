<?php

namespace Tests\Feature\Invoices;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Company;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Setting;
use App\Models\User;
use App\Services\InvoicePdf;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Tax exemption belongs to companies: details + certificate on file, then their stays (and exempt leads) are invoiced without tax. */
class TaxExemptionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('tax_rate', '16');
        Setting::set('service_charge_rate', '0');
        $this->app->instance(InvoicePdf::class, new class extends InvoicePdf {
            public function __construct() {}
            public function render(Invoice $invoice): string { return '%PDF-1.4 fake'; }
            protected function push(string $bytes, Invoice $invoice): array { return ['public_id' => 'test/invoices/' . $invoice->number, 'bytes' => 10]; }
            public function fetchStored(Invoice $invoice): ?string { return null; }
        });
    }

    private function user(string $role = 'super_admin', array $permissions = []): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('tx') . '@example.test', 'password' => bcrypt('password'),
            'role' => $role, 'permissions' => $permissions, 'is_active' => true]);
    }

    private function company(array $attrs = [], bool $certificate = true): Company
    {
        $c = Company::create($attrs + ['name' => 'Embassy ' . uniqid(), 'legal_name' => 'Embassy of Testland', 'tax_number' => 'A1234567B', 'address' => '1 Main St',
            'tax_exempt' => true, 'invoice_type' => 'individual', 'is_active' => true]);
        if ($certificate) {
            $this->certificate($c);
        }

        return $c;
    }

    private function certificate(Company $c, string $status = 'draft'): Document
    {
        $d = Document::create(['title' => 'Certificate', 'category' => Document::TAX_CATEGORY, 'company_id' => $c->id, 'status' => $status]);
        $v = $d->versions()->create(['version' => 1, 'original_filename' => 'c.pdf', 'public_id' => 'test/c' . uniqid(), 'bytes' => 10, 'sha256' => str_repeat('c', 64), 'page_sizes' => [[595, 842]], 'fields' => []]);
        $d->update(['current_version_id' => $v->id]);

        return $d;
    }

    private function booking(array $attrs = []): Booking
    {
        $room = Room::query()->first() ?? Room::create([
            'room_type_id' => RoomType::create(['name' => 'Test type', 'slug' => uniqid('tt-'), 'is_active' => true])->id,
            'name' => 'Test room', 'description' => 'Test', 'slug' => uniqid('tr-'), 'room_number' => '901', 'price_per_night' => 100, 'is_active' => true,
        ]);

        return Booking::create($attrs + [
            'room_id' => $room->id, 'guest_first_name' => 'Ana', 'guest_last_name' => 'Test', 'guest_email' => 'ana@example.test',
            'check_in' => today()->subDays(3), 'check_out' => today()->subDay(), 'nights' => 2, 'adults' => 1, 'children' => 0,
            'price_per_night' => 100, 'subtotal' => 200, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 200,
            'status' => 'checked_out', 'payment_status' => 'pending', 'source' => 'admin',
        ]);
    }

    private function exempt(User $u, Booking $b, int $on = 1)
    {
        return $this->actingAs($u)->patch(route('admin.bookings.tax-exempt', $b), ['tax_exempt' => $on]);
    }

    // ── Company ────────────────────────────────────────────────

    public function test_company_details_are_optional_for_exemption(): void
    {
        $c = Company::create(['name' => 'Bare Co', 'invoice_type' => 'individual', 'is_active' => true]);
        $this->actingAs($this->user())->put(route('admin.companies.update', $c), ['name' => 'Bare Co', 'invoice_type' => 'individual', 'tax_exempt' => 1])
            ->assertSessionHasNoErrors();
        $this->assertTrue($c->fresh()->tax_exempt);
    }

    public function test_company_exemption_blockers(): void
    {
        $c = Company::create(['name' => 'Co', 'invoice_type' => 'individual', 'is_active' => true]);
        $this->assertStringContainsString('not marked', $c->taxExemptionBlocker());
        $c->update(['tax_exempt' => true]);
        $this->assertStringContainsString('certificate', $c->taxExemptionBlocker());
        $this->certificate($c);
        $this->assertNull($c->fresh()->taxExemptionBlocker());
        $this->assertTrue($c->fresh()->taxExemptionReady());
    }

    public function test_company_page_creates_the_certificate_document(): void
    {
        $c = $this->company([], false);
        $this->actingAs($this->user())->post(route('admin.companies.tax-document', $c))->assertRedirect();
        $d = $c->documents()->first();
        $this->assertNotNull($d);
        $this->assertSame(Document::TAX_CATEGORY, $d->category);
        $this->assertNull($c->fresh()->taxDocument()); // no PDF yet
        // Asking again reuses the unfinished one.
        $this->actingAs($this->user())->post(route('admin.companies.tax-document', $c));
        $this->assertSame(1, $c->documents()->count());
        $this->actingAs($this->user())->get(route('admin.companies.edit', $c))->assertOk()->assertSee('exemption certificate')->assertSee('No PDF yet');
    }

    // ── Booking ────────────────────────────────────────────────

    public function test_booking_needs_a_company_with_its_papers(): void
    {
        $admin = $this->user();
        $b = $this->booking();
        $this->exempt($admin, $b)->assertSessionHas('error');
        $this->assertFalse($b->fresh()->tax_exempt);

        $notExempt = $this->company(['tax_exempt' => false]);
        $b->update(['company_id' => $notExempt->id]);
        $this->exempt($admin, $b)->assertSessionHas('error');

        $noCert = $this->company([], false);
        $b->update(['company_id' => $noCert->id]);
        $this->exempt($admin, $b)->assertSessionHas('error');
        $this->assertFalse($b->fresh()->tax_exempt);
    }

    public function test_marking_exempt_removes_tax_and_switching_off_restores_it(): void
    {
        $c = $this->company();
        $b = $this->booking(['company_id' => $c->id, 'tax_amount' => 32, 'total_amount' => 232]);
        $this->exempt($this->user(), $b)->assertSessionHas('success');
        $b->refresh();
        $this->assertTrue($b->tax_exempt);
        $this->assertEquals(0, $b->tax_amount);
        $this->assertEquals(200, $b->total_amount);

        $this->exempt($this->user(), $b, 0)->assertSessionHas('success');
        $b->refresh();
        $this->assertFalse($b->tax_exempt);
        $this->assertEquals(32, $b->tax_amount);
        $this->assertEquals(232, $b->total_amount);
    }

    public function test_marking_exempt_needs_the_extra_permission(): void
    {
        $c = $this->company();
        $b = $this->booking(['company_id' => $c->id]);
        $this->exempt($this->user('staff', ['bookings.view', 'bookings.edit']), $b)->assertForbidden();
        $this->exempt($this->user('staff', ['bookings.view', 'bookings.edit', 'bookings.tax_exempt']), $b)->assertSessionHas('success');
    }

    public function test_exempt_booking_is_invoiced_without_tax(): void
    {
        $c = $this->company();
        $b = $this->booking(['company_id' => $c->id]);
        $this->exempt($this->user(), $b);
        $this->actingAs($this->user())->post(route('admin.bookings.invoice.store', $b->fresh()), ['issue_date' => today()->toDateString(), 'tax_rate' => 16, 'exempt_consent' => 1])->assertSessionHasNoErrors();
        $inv = Invoice::where('booking_id', $b->id)->firstOrFail();
        $this->assertTrue($inv->tax_exempt);
        $this->assertEquals(0, $inv->tax);
        $this->assertEquals(0, $inv->tax_rate);
        $this->assertEquals(200, $inv->total);
        $this->actingAs($this->user())->get(route('admin.bookings.invoice.show', [$b, $inv]))->assertOk()->assertSee('EXEMPT')->assertSee('A1234567B');
    }

    public function test_exempt_booking_with_several_people_needs_the_company_billing_consent(): void
    {
        $admin = $this->user();
        $c = $this->company();
        $b = $this->booking(['company_id' => $c->id]);
        $this->exempt($admin, $b);
        app(\App\Services\BookingPeople::class)->add($b->fresh(), [
            'first_name' => 'Ben', 'last_name' => 'Second', 'email' => 'ben@example.test', 'room_id' => $b->room_id,
            'check_in' => $b->check_in->toDateString(), 'check_out' => $b->check_out->toDateString(),
        ]);
        $b = $b->fresh();
        $this->assertTrue($b->needsExemptionConsent());
        $post = ['issue_date' => today()->toDateString(), 'tax_rate' => 16];

        // The dialog shows the confirmation, and without it nothing is issued.
        $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertOk()->assertSee('payment for this booking is made through the company');
        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $b), $post)->assertSessionHasErrors('exempt_consent');
        $this->assertNull($b->fresh()->invoice);

        // Confirmed: issued without tax, and who confirmed and when is kept.
        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $b), $post + ['exempt_consent' => 1])->assertSessionHasNoErrors()->assertSessionHas('success');
        $inv = $b->fresh()->invoice;
        $this->assertTrue($inv->tax_exempt);
        $this->assertSame($admin->id, (int) $inv->exempt_consent_by);
        $this->assertNotNull($inv->exempt_consent_at);
    }

    private function exemptGroup(array $companyAttrs = [], array $bookingAttrs = []): array
    {
        $admin = $this->user();
        $c = $this->company($companyAttrs);
        $b = $this->booking(['company_id' => $c->id] + $bookingAttrs);
        $this->exempt($admin, $b);
        app(\App\Services\BookingPeople::class)->add($b->fresh(), [
            'first_name' => 'Ben', 'last_name' => 'Second', 'email' => 'ben@example.test', 'room_id' => $b->room_id,
            'check_in' => $b->check_in->toDateString(), 'check_out' => $b->check_out->toDateString(),
        ]);

        return [$admin, $c, $b->fresh()];
    }

    public function test_collated_invoice_with_an_exempt_multi_person_stay_needs_the_consent(): void
    {
        $month = today()->subMonthNoOverflow();
        [$admin, $c, $b] = $this->exemptGroup(['invoice_type' => 'collate'], ['check_in' => today()->subMonthNoOverflow()->day(3), 'check_out' => today()->subMonthNoOverflow()->day(5), 'collate_queued_at' => now()]);
        $params = ['company_id' => $c->id, 'from' => $month->format('Y-m'), 'to' => $month->format('Y-m'), 'mode' => 'B'];

        $json = $this->actingAs($admin)->getJson(route('admin.invoices.collate-preview', $params))->assertOk()->json();
        $this->assertTrue($json['lines'][0]['consent']);

        $post = $params + ['booking_ids' => [$b->id], 'issue_date' => today()->toDateString()];
        $this->actingAs($admin)->post(route('admin.invoices.collate'), $post)->assertSessionHasErrors('exempt_consent');
        $this->assertSame(0, Invoice::where('company_id', $c->id)->count());

        $this->actingAs($admin)->post(route('admin.invoices.collate'), $post + ['exempt_consent' => 1])->assertSessionHasNoErrors()->assertSessionHas('success');
        $inv = Invoice::where('company_id', $c->id)->firstOrFail();
        $this->assertSame($admin->id, (int) $inv->exempt_consent_by);
        $this->assertNotNull($inv->exempt_consent_at);
    }

    public function test_normalisee_record_for_an_exempt_multi_person_booking_needs_the_consent(): void
    {
        [$admin, , $b] = $this->exemptGroup();
        BookingPayment::create(['booking_id' => $b->id, 'amount' => 10, 'paid_at' => today(), 'method' => 'cash', 'reference' => uniqid('PV-')]);
        $send = ['normalisee_number' => 'EX-1', 'normalisee_date' => today()->toDateString(), 'amount' => 400];

        $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertOk()->assertSee('name="exempt_consent"', false);
        $this->actingAs($admin)->post(route('admin.invoices.booking-normalisee', $b), $send)->assertSessionHasErrorsIn('normalisee', ['exempt_consent']);
        $this->assertNull($b->fresh()->invoice);

        $this->actingAs($admin)->post(route('admin.invoices.booking-normalisee', $b), $send + ['exempt_consent' => 1])->assertSessionHas('success');
        $this->assertSame($admin->id, (int) $b->fresh()->invoice->exempt_consent_by);
    }

    public function test_single_person_exempt_booking_needs_the_consent_too_and_normal_bookings_do_not(): void
    {
        $admin = $this->user();
        $post = ['issue_date' => today()->toDateString(), 'tax_rate' => 16];

        $b = $this->booking(['company_id' => $this->company()->id]);
        $this->exempt($admin, $b);
        $this->assertFalse($b->fresh()->hasSeveralPeople());
        $this->assertTrue($b->fresh()->needsExemptionConsent());
        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $b->fresh()), $post)->assertSessionHasErrors('exempt_consent');
        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $b->fresh()), $post + ['exempt_consent' => 1])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertNotNull(Invoice::where('booking_id', $b->id)->first()->exempt_consent_at);

        // Not exempt: no question asked.
        $plain = $this->booking();
        $this->assertFalse($plain->needsExemptionConsent());
        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $plain), $post)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertNull(Invoice::where('booking_id', $plain->id)->first()->exempt_consent_at);
    }

    public function test_exempt_booking_invoice_strips_tax_from_a_vat_inclusive_room(): void
    {
        $c = $this->company();
        $room = Room::query()->first() ?? null;
        $b = $this->booking(['company_id' => $c->id, 'subtotal' => 232, 'total_amount' => 232, 'price_per_night' => 116]);
        $b->room->update(['price_includes_vat' => true]);
        $this->exempt($this->user(), $b);
        $b->refresh();
        $this->assertEquals(200, $b->total_amount); // 232 / 1.16
        $this->actingAs($this->user())->post(route('admin.bookings.invoice.store', $b), ['issue_date' => today()->toDateString(), 'exempt_consent' => 1])->assertSessionHasNoErrors();
        $inv = Invoice::where('booking_id', $b->id)->firstOrFail();
        $this->assertEquals(200, $inv->total);
        $this->assertEquals(0, $inv->tax);
    }

    public function test_exempt_booking_is_blocked_when_the_certificate_goes_missing(): void
    {
        $c = $this->company();
        $b = $this->booking(['company_id' => $c->id]);
        $this->exempt($this->user(), $b);
        $c->documents()->update(['status' => 'cancelled']); // certificate withdrawn

        $this->actingAs($this->user())->post(route('admin.bookings.invoice.store', $b->fresh()), ['issue_date' => today()->toDateString()])->assertSessionHas('error');
        $this->assertSame(0, Invoice::where('booking_id', $b->id)->count());
        $this->actingAs($this->user())->post(route('admin.bookings.payments.store', $b), ['method' => 'other', 'amount' => 10, 'paid_at' => today()->toDateString(),
            'details' => ['reference' => 'x', 'note' => 'y']])->assertSessionHasErrorsIn('payment', ['amount']);
        $this->actingAs($this->user())->get(route('admin.bookings.show', $b))->assertOk()->assertSee('Invoices and payments are blocked');
    }

    public function test_company_cannot_be_changed_while_exempt(): void
    {
        $c = $this->company();
        $other = $this->company();
        $b = $this->booking(['company_id' => $c->id]);
        $this->exempt($this->user(), $b);
        $this->actingAs($this->user())->patch(route('admin.bookings.company', $b), ['company_id' => $other->id])->assertSessionHas('error');
        $this->assertSame($c->id, $b->fresh()->company_id);
    }

    public function test_booking_form_validates_exemption(): void
    {
        $room = $this->booking()->room;
        $base = ['room_id' => $room->id, 'guest_first_name' => 'A', 'guest_last_name' => 'B', 'guest_email' => 'a@b.test', 'guest_phone' => '1',
            'check_in' => today()->addDays(10)->toDateString(), 'check_out' => today()->addDays(12)->toDateString(), 'adults' => 1, 'status' => 'confirmed', 'tax_exempt' => 1];
        $this->actingAs($this->user())->post(route('admin.bookings.store'), $base)->assertSessionHasErrors('tax_exempt');
        $c = $this->company();
        $this->actingAs($this->user())->post(route('admin.bookings.store'), $base + ['company_id' => $c->id])->assertSessionHasNoErrors();
        $created = Booking::where('company_id', $c->id)->latest('id')->first();
        $this->assertTrue($created->tax_exempt);
    }

    // ── Leads ──────────────────────────────────────────────────

    public function test_exempt_lead_needs_an_organization(): void
    {
        $base = ['contact_name' => 'Person', 'email' => 'p@example.test', 'enquiry_type' => 'conference', 'source' => 'phone', 'priority' => 'warm', 'tax_exempt' => 1];
        $this->actingAs($this->user())->post(route('admin.leads.store'), $base)->assertSessionHasErrors('organization');
        $this->assertSame(0, Lead::where('contact_name', 'Person')->count());
        $this->actingAs($this->user())->post(route('admin.leads.store'), $base + ['organization' => 'Embassy'])->assertSessionHasNoErrors(); // tax number optional
        $this->assertNotNull(Lead::where('contact_name', 'Person')->first());
    }

    public function test_lead_gates_name_missing_company_details(): void
    {
        $lead = Lead::create(['contact_name' => 'P', 'email' => 'p@example.test', 'enquiry_type' => 'conference', 'source' => 'phone', 'status' => 'new', 'priority' => 'warm', 'tax_exempt' => true]);
        $this->assertSame(['organization name'], $lead->taxDetailsMissing());
        $this->assertStringContainsString('fill in the organization name', $lead->taxDocumentBlocker());
        $lead->update(['organization' => 'Embassy']); // no tax number needed
        $this->assertStringContainsString('upload the exemption document', $lead->taxDocumentBlocker());
    }

    public function test_booking_from_an_exempt_lead_is_invoiced_without_tax_even_without_a_proforma(): void
    {
        $lead = Lead::create(['contact_name' => 'P', 'organization' => 'Embassy', 'tax_number' => 'A1', 'email' => 'p@example.test', 'enquiry_type' => 'rooms',
            'source' => 'phone', 'status' => 'won', 'priority' => 'warm', 'tax_exempt' => true]);
        $b = $this->booking();
        $b->forceFill(['lead_id' => $lead->id])->save();
        $draft = Invoice::draftFor($b->fresh());
        $this->assertTrue($draft['tax_exempt']);
        $this->assertEquals(0, $draft['tax_rate']);
    }

    public function test_lead_uses_its_organizations_company_certificate(): void
    {
        $company = $this->company(['name' => 'Rainforest foundation', 'legal_name' => 'Rainforest Foundation Norway']);
        $lead = Lead::create(['contact_name' => 'F', 'organization' => 'rainforest FOUNDATION', 'email' => 'f@example.test', 'enquiry_type' => 'conference',
            'source' => 'phone', 'status' => 'negotiation', 'priority' => 'warm', 'tax_exempt' => true]);
        $this->assertSame($company->id, $lead->exemptCompany()->id);
        $this->assertTrue($lead->taxDocumentReady());
        $this->assertNull($lead->taxDocumentBlocker());
        $this->assertSame($company->taxDocument()->id, $lead->taxDocument()->id);

        // The legal name matches too.
        $lead->update(['organization' => 'Rainforest Foundation Norway']);
        $this->assertTrue($lead->fresh()->taxDocumentReady());

        $this->actingAs($this->user())->get(route('admin.leads.show', $lead))->assertOk()->assertDontSee("exemption document isn't uploaded");
    }

    public function test_company_without_certificate_or_not_exempt_does_not_satisfy_the_lead(): void
    {
        $noCert = $this->company(['name' => 'No Cert Co'], false);
        $off = $this->company(['name' => 'Not Exempt Co', 'tax_exempt' => false]);
        foreach (['No Cert Co', 'Not Exempt Co', 'Unknown Co'] as $org) {
            $lead = Lead::create(['contact_name' => 'F', 'organization' => $org, 'email' => 'f@example.test', 'enquiry_type' => 'conference',
                'source' => 'phone', 'status' => 'new', 'priority' => 'warm', 'tax_exempt' => true]);
            $this->assertFalse($lead->taxDocumentReady(), $org);
        }
    }
}
