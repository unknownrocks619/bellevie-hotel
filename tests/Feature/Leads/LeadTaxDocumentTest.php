<?php

namespace Tests\Feature\Leads;

use App\Models\Document;
use App\Models\Lead;
use App\Models\Proforma;
use App\Models\User;
use App\Services\LeadBooking;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** A tax-exempt lead can't be quoted, won, booked, invoiced or paid until its exemption document is uploaded. */
class LeadTaxDocumentTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin ' . uniqid(), 'email' => uniqid('td') . '@example.test', 'password' => bcrypt('password'),
            'role' => 'super_admin', 'permissions' => [], 'is_active' => true,
        ]);
    }

    private function lead(bool $exempt = true, string $status = 'negotiation', bool $proforma = true): Lead
    {
        $lead = Lead::create([
            'contact_name' => 'Fatouma M', 'organization' => 'Embassy', 'email' => 'f@example.test', 'enquiry_type' => 'conference',
            'source' => 'phone', 'status' => $status, 'priority' => 'warm', 'tax_exempt' => $exempt, 'tax_number' => 'A1234567B',
        ]);
        $lead->items()->create(['category' => 'hall', 'description' => 'Main hall', 'quantity' => 1, 'duration' => 1, 'unit_price' => 500, 'amount' => 500]);
        if ($proforma) {
            Proforma::create([
                'lead_id' => $lead->id, 'requirement_version' => 1, 'issue_date' => today(),
                'items' => [['category' => 'hall', 'description' => 'Main hall', 'quantity' => 1, 'duration' => 1, 'unit_price' => 500, 'amount' => 500]],
                'subtotal' => 500, 'discount' => 0, 'service_charge_rate' => 0, 'service_charge' => 0, 'tax_rate' => 0, 'tax' => 0,
                'tax_label' => 'VAT', 'total' => 500, 'tax_exempt' => $exempt,
            ]);
        }

        return $lead;
    }

    /** A document on the lead; $withFile = it has its PDF (a current version). */
    private function document(Lead $lead, string $category = Document::TAX_CATEGORY, bool $withFile = true): Document
    {
        $doc = Document::create(['title' => 'Certificate', 'category' => $category, 'lead_id' => $lead->id, 'status' => 'draft']);
        if ($withFile) {
            $v = $doc->versions()->create([
                'version' => 1, 'original_filename' => 'cert.pdf', 'public_id' => 'test/cert', 'bytes' => 10,
                'sha256' => str_repeat('a', 64), 'page_sizes' => [[595, 842]], 'fields' => [],
            ]);
            $doc->update(['current_version_id' => $v->id]);
        }

        return $doc;
    }

    public function test_document_must_be_in_the_tax_category_and_have_its_pdf(): void
    {
        $lead = $this->lead();
        $this->assertFalse($lead->taxDocumentReady());
        $this->assertStringContainsString('upload the exemption document', $lead->taxDocumentBlocker());

        $this->document($lead, 'Other');                              // wrong category
        $this->document($lead, Document::TAX_CATEGORY, false);        // no file yet
        $this->assertFalse($lead->fresh()->taxDocumentReady());

        $ok = $this->document($lead);
        $this->assertTrue($lead->fresh()->taxDocumentReady());
        $this->assertNull($lead->fresh()->taxDocumentBlocker());

        $ok->delete();                                                // a deleted document doesn't count
        $this->assertFalse($lead->fresh()->taxDocumentReady());
    }

    public function test_not_exempt_leads_are_never_blocked(): void
    {
        $this->assertTrue($this->lead(false)->taxDocumentReady());
    }

    public function test_cannot_quote_win_invoice_or_pay_without_the_document(): void
    {
        $admin = $this->admin();
        $lead = $this->lead();

        // Quote
        $this->actingAs($admin)->post(route('admin.leads.proformas.store', $lead), ['issue_date' => today()->toDateString()])->assertSessionHasErrors('proforma');
        // Win
        $this->actingAs($admin)->patch(route('admin.leads.status', $lead), ['status' => 'won'])->assertSessionHasErrors('status');
        $this->assertSame('negotiation', $lead->fresh()->status);
        // Invoice, Normalisée, payment
        $this->actingAs($admin)->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString()])->assertSessionHas('error');
        $this->actingAs($admin)->post(route('admin.invoices.lead-normalisee', $lead), ['normalisee_number' => 'N-1', 'normalisee_date' => today()->toDateString(), 'amount' => 500])->assertSessionHas('error');
        $this->actingAs($admin)->post(route('admin.leads.payments.store', $lead), ['method' => 'cash', 'amount' => 10, 'paid_at' => today()->toDateString(), 'details' => ['voucher_number' => 'V-1']])->assertSessionHasErrorsIn('payment', ['amount']);
        $this->assertSame(0, $lead->invoices()->count());
        $this->assertSame(0, $lead->payments()->count());
        // Booking
        try {
            app(LeadBooking::class)->create($lead->fresh());
            $this->fail('A booking should be refused.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('exemption document', json_encode($e->errors()));
        }
    }

    public function test_everything_opens_once_the_document_is_uploaded(): void
    {
        $admin = $this->admin();
        $lead = $this->lead();
        $this->document($lead);

        $this->actingAs($admin)->post(route('admin.leads.proformas.store', $lead), ['issue_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->actingAs($admin)->patch(route('admin.leads.status', $lead), ['status' => 'won'])->assertSessionHasNoErrors();
        $this->assertSame('won', $lead->fresh()->status);
        $this->assertNull($lead->fresh()->invoiceBlocker());
        $this->assertNull($lead->fresh()->paymentBlocker());
    }

    public function test_exempt_lead_invoice_and_normalisee_need_the_company_payment_consent(): void
    {
        $admin = $this->admin();
        $lead = $this->lead(true, 'won');
        $this->document($lead);
        $this->assertTrue($lead->needsExemptionConsent());
        $this->assertFalse($this->lead(false, 'won')->needsExemptionConsent());

        $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertOk()->assertSee('name="exempt_consent"', false);

        // Invoice: refused without the confirmation (nothing is issued, so no PDF is made).
        $this->actingAs($admin)->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString()])->assertSessionHasErrors('exempt_consent');
        $this->assertSame(0, $lead->invoices()->count());

        // Normalisée record: needs a payment first, then the confirmation.
        \App\Models\BookingPayment::create(['lead_id' => $lead->id, 'amount' => 10, 'paid_at' => today(), 'method' => 'cash', 'reference' => uniqid('PV-')]);
        $send = ['normalisee_number' => 'LX-1', 'normalisee_date' => today()->toDateString(), 'amount' => 500];
        $this->actingAs($admin)->post(route('admin.invoices.lead-normalisee', $lead), $send)->assertSessionHasErrorsIn('normalisee', ['exempt_consent']);
        $this->assertSame(0, $lead->invoices()->count());
        $this->actingAs($admin)->post(route('admin.invoices.lead-normalisee', $lead), $send + ['exempt_consent' => 1])->assertSessionHas('success');
        $rec = $lead->invoices()->firstOrFail();
        $this->assertSame($admin->id, (int) $rec->exempt_consent_by);
        $this->assertNotNull($rec->exempt_consent_at);
    }

    public function test_new_exempt_lead_cannot_start_as_won(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.leads.store'), [
            'contact_name' => 'New Person', 'email' => 'n@example.test', 'enquiry_type' => 'conference', 'source' => 'phone',
            'status' => 'won', 'priority' => 'warm', 'tax_exempt' => 1, 'organization' => 'Embassy', 'tax_number' => 'A1234567B',
        ])->assertSessionHasErrors('status');
        $this->assertSame(0, Lead::where('contact_name', 'New Person')->count());
    }

    public function test_tax_category_is_always_offered_and_pages_render(): void
    {
        $this->assertContains(Document::TAX_CATEGORY, Document::categoriesForUse());
        \App\Models\Setting::set('document_categories', json_encode(['Contract']), 'documents');
        $this->assertContains(Document::TAX_CATEGORY, Document::categoriesForUse());
        $this->assertNotContains(Document::TAX_CATEGORY, Document::categories()); // Settings stays as configured

        $admin = $this->admin();
        $lead = $this->lead();
        $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertOk()
            ->assertSee('Back to leads')->assertSee("exemption document isn&#039;t uploaded", false)->assertSee('Tax exemption certificate');
        $this->actingAs($admin)->get(route('admin.leads.edit', $lead))->assertOk()->assertSee('Back to lead');
        $this->document($lead);
        $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertOk()->assertDontSee("exemption document isn&#039;t uploaded", false)->assertSee('exemption document on file');
    }
}
