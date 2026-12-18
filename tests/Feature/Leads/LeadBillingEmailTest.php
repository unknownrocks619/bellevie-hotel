<?php

namespace Tests\Feature\Leads;

use App\Models\Company;
use App\Models\EmailTemplate;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\LeadEmail;
use App\Models\Proforma;
use App\Models\User;
use App\Services\InvoicePdf;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Emailing a proforma or invoice (as a PDF) from the lead page, the standard texts, and the company contract amount. */
class LeadBillingEmailTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::fake();   // the logo lookup in the PDF render never goes out
        // dompdf for real on proformas (the whole point is the print page converts), fake invoices (they need Cloudinary to store).
        $this->app->instance(InvoicePdf::class, new class extends InvoicePdf {
            public function render(Invoice $invoice): string { return '%PDF-1.4 fake invoice ' . $invoice->number; }
        });
    }

    private function user(string $role, array $permissions = []): User
    {
        return User::create([
            'name' => 'Sam Staff', 'email' => uniqid('be') . '@example.test', 'password' => bcrypt('password'),
            'role' => $role, 'permissions' => $permissions, 'is_active' => true,
        ]);
    }

    private function lead(array $extra = []): Lead
    {
        return Lead::create($extra + [
            'contact_name' => 'Asha Rai', 'organization' => 'Acme NGO', 'email' => 'asha@example.test', 'enquiry_type' => 'conference',
            'source' => 'phone', 'status' => 'quoted', 'priority' => 'warm', 'check_in' => '2027-03-10', 'check_out' => '2027-03-12',
        ]);
    }

    private function proforma(Lead $lead): Proforma
    {
        return Proforma::create([
            'lead_id' => $lead->id, 'requirement_version' => 1, 'issue_date' => today(), 'valid_until' => today()->addDays(7),
            'items' => [['category' => 'hall', 'description' => 'Main hall', 'qty_label' => '1 × 2 days', 'quantity' => 1, 'duration' => 2, 'unit_price' => 500, 'amount' => 1000]],
            'subtotal' => 1000, 'discount' => 0, 'service_charge_rate' => 0, 'service_charge' => 0, 'tax_rate' => 0, 'tax' => 0,
            'tax_label' => 'VAT', 'total' => 1000, 'tax_exempt' => false, 'created_by' => null,
        ]);
    }

    private function send(User $u, Lead $lead, array $extra = [])
    {
        return $this->actingAs($u)->post(route('admin.leads.emails.store', $lead), $extra + [
            'to' => 'asha@example.test', 'subject' => 'Your proforma', 'body' => 'Please find it attached.',
        ]);
    }

    private function sentMessages()
    {
        return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
    }

    public function test_company_form_saves_the_contractual_amount(): void
    {
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->post(route('admin.companies.store'), [
            'name' => 'Contract Co ' . uniqid(), 'invoice_type' => 'individual', 'collate_day' => 5, 'contract_amount' => '12500.50', 'is_active' => 1,
        ])->assertRedirect();
        $company = Company::latest('id')->first();
        $this->assertSame('12500.50', (string) $company->contract_amount);

        $this->actingAs($admin)->get(route('admin.companies.edit', ['company' => $company, 'tab' => 'details']))->assertOk()->assertSee('Contractual amount')->assertSee('12500.50');
        $this->actingAs($admin)->put(route('admin.companies.update', $company), ['name' => $company->name, 'invoice_type' => 'individual', 'collate_day' => 5, 'contract_amount' => '', 'is_active' => 1])->assertRedirect();
        $this->assertNull($company->fresh()->contract_amount);
        $this->actingAs($admin)->put(route('admin.companies.update', $company), ['name' => $company->name, 'invoice_type' => 'individual', 'collate_day' => 5, 'contract_amount' => 'abc'])->assertSessionHasErrors('contract_amount');
    }

    public function test_standard_templates_exist_and_fill_the_document_numbers(): void
    {
        $this->assertSame(2, EmailTemplate::whereIn('key', ['lead_proforma', 'lead_invoice'])->count());
        $lead = $this->lead();
        $pf = $this->proforma($lead);
        $admin = $this->user('super_admin');

        $r = $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertOk();
        $r->assertSee('data-email-doc="proforma:' . $pf->id . '"', false);
        $r->assertSee('Proforma ' . $pf->number . ' \u2014', false);     // subject from the template (JSON-escaped dash), number filled in
        $r->assertDontSee('[document_number]', false);
    }

    public function test_sending_attaches_the_proforma_pdf_and_records_it(): void
    {
        $lead = $this->lead();
        $pf = $this->proforma($lead);
        $admin = $this->user('super_admin');
        $before = $this->sentMessages()->count();

        $this->send($admin, $lead, ['attach' => "proforma:{$pf->id}"])->assertRedirect()->assertSessionHas('success');

        $msg = $this->sentMessages()->last();
        $files = $msg->getOriginalMessage()->getAttachments();
        $this->assertCount(1, $files);
        $this->assertSame("Proforma-{$pf->number}.pdf", $files[0]->getFilename());
        $this->assertStringStartsWith('%PDF', $files[0]->getBody());      // a real dompdf render of the proforma page
        $this->assertSame($before + 1, $this->sentMessages()->count());

        $email = LeadEmail::latest('id')->first();
        $this->assertSame("proforma:{$pf->id}", $email->attachment_ref);
        $this->assertSame("Proforma-{$pf->number}.pdf", $email->attachment_name);
        $this->assertStringContainsString("Proforma-{$pf->number}.pdf", $email->html);
    }

    public function test_the_invoice_pdf_can_be_attached(): void
    {
        $lead = $this->lead(['status' => 'won']);
        $pf = $this->proforma($lead);
        $inv = Invoice::create([
            'lead_id' => $lead->id, 'proforma_id' => $pf->id, 'type' => 'internal', 'number' => 'INV-2027-' . random_int(1000, 9999), 'issue_date' => today(),
            'items' => $pf->items, 'subtotal' => 1000, 'discount' => 0, 'service_charge_rate' => 0, 'service_charge' => 0, 'tax_rate' => 0, 'tax' => 0,
            'tax_label' => 'VAT', 'total' => 1000, 'tax_exempt' => false, 'lead_snapshot' => ['organization' => 'Acme NGO', 'contact_name' => 'Asha Rai', 'proforma' => $pf->number],
        ]);
        $admin = $this->user('super_admin');

        $this->send($admin, $lead, ['attach' => "invoice:{$inv->id}", 'subject' => 'Invoice'])->assertSessionHas('success');
        $files = $this->sentMessages()->last()->getOriginalMessage()->getAttachments();
        $this->assertSame("Invoice-{$inv->number}.pdf", $files[0]->getFilename());
        $this->assertStringContainsString('fake invoice ' . $inv->number, $files[0]->getBody());
    }

    public function test_without_an_attachment_nothing_is_attached(): void
    {
        $lead = $this->lead();
        $this->send($this->user('super_admin'), $lead)->assertSessionHas('success');
        $this->assertCount(0, $this->sentMessages()->last()->getOriginalMessage()->getAttachments());
        $this->assertNull(LeadEmail::latest('id')->first()->attachment_ref);
    }

    public function test_another_leads_document_or_a_missing_one_is_refused(): void
    {
        $lead = $this->lead();
        $other = $this->lead(['contact_name' => 'Other Person']);
        $theirs = $this->proforma($other);
        $admin = $this->user('super_admin');

        $this->send($admin, $lead, ['attach' => "proforma:{$theirs->id}"])->assertSessionHasErrors('attach');
        $this->send($admin, $lead, ['attach' => 'proforma:99999999'])->assertSessionHasErrors('attach');
        $this->send($admin, $lead, ['attach' => '../etc/passwd'])->assertSessionHasErrors('attach');
        $this->assertSame(0, LeadEmail::where('lead_id', $lead->id)->count());
    }

    public function test_staff_who_may_not_print_proformas_cannot_attach_them(): void
    {
        $lead = $this->lead();
        $pf = $this->proforma($lead);
        $staff = $this->user('staff', ['leads.view', 'leads.edit', 'leads.view_all']);   // can email, can't open proformas

        $this->send($staff, $lead, ['attach' => "proforma:{$pf->id}"])->assertSessionHasErrors('attach');
        $this->send($staff, $lead)->assertSessionHas('success');
    }

    public function test_preview_shows_the_attachment_card(): void
    {
        $lead = $this->lead();
        $pf = $this->proforma($lead);
        $r = $this->actingAs($this->user('super_admin'))->post(route('admin.leads.emails.preview', $lead), [
            'to' => 'asha@example.test', 'subject' => 'S', 'body' => 'Hello', 'attach' => "proforma:{$pf->id}",
        ])->assertOk();
        $r->assertSee("Proforma-{$pf->number}.pdf", false)->assertSee('attached to this email', false);
    }

    public function test_generating_a_proforma_with_email_after_opens_the_email(): void
    {
        $lead = $this->lead(['status' => 'new']);
        $lead->items()->create(['category' => 'hall', 'description' => 'Main hall', 'quantity' => 1, 'duration' => 1, 'unit_price' => 300, 'amount' => 300]);
        $admin = $this->user('super_admin');

        $r = $this->actingAs($admin)->post(route('admin.leads.proformas.store', $lead), [
            'issue_date' => today()->toDateString(), 'email_after' => 1, 'tax_rate' => 0, 'service_charge_rate' => 0, 'discount' => 0,
        ]);
        $pf = $lead->proformas()->first();
        $r->assertRedirect(route('admin.leads.show', $lead) . '#quote')->assertSessionHas('open_email', "proforma:{$pf->id}");

        // Without the box it still opens the printable page.
        $lead2 = $this->lead(['status' => 'new']);
        $lead2->items()->create(['category' => 'hall', 'description' => 'Main hall', 'quantity' => 1, 'duration' => 1, 'unit_price' => 300, 'amount' => 300]);
        $this->actingAs($admin)->post(route('admin.leads.proformas.store', $lead2), ['issue_date' => today()->toDateString(), 'tax_rate' => 0, 'service_charge_rate' => 0, 'discount' => 0])
            ->assertRedirect(route('admin.leads.proformas.show', [$lead2, $lead2->proformas()->first()]));

        // The lead page then opens the composer on that document.
        $this->actingAs($admin)->withSession(['open_email' => "proforma:{$pf->id}"])->get(route('admin.leads.show', $lead))->assertSee('data-open-doc="proforma:' . $pf->id . '"', false);
    }

    public function test_the_proforma_print_page_still_renders_on_screen(): void
    {
        $lead = $this->lead();
        $pf = $this->proforma($lead);
        $this->actingAs($this->user('super_admin'))->get(route('admin.leads.proformas.show', [$lead, $pf]))->assertOk()->assertSee('Print / Save as PDF')->assertSee($pf->number);
    }
}
