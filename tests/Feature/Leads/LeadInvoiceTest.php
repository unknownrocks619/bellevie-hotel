<?php

namespace Tests\Feature\Leads;

use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Proforma;
use App\Models\User;
use App\Services\InvoicePdf;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Invoices issued from a won lead with no booking, its PDF copy, permissions and the stage lock. */
class LeadInvoiceTest extends TestCase
{
    use DatabaseTransactions;

    public array $stored = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $test = $this;
        // No Cloudinary / dompdf in tests: record what would be stored.
        $this->app->instance(InvoicePdf::class, new class($test) extends InvoicePdf {
            public function __construct(private $test) {}
            public function render(Invoice $invoice): string { return '%PDF-1.4 fake ' . $invoice->number; }
            protected function push(string $bytes, Invoice $invoice): array { $this->test->stored[] = $invoice->number; return ['public_id' => 'test/invoices/' . $invoice->number, 'bytes' => strlen($bytes)]; }
            public function signedUrl(Invoice $invoice): string { return 'https://api.cloudinary.test/download/' . $invoice->pdf_public_id; }
            public function fetchStored(Invoice $invoice): ?string { return $invoice->pdf_public_id ? '%PDF-1.4 stored ' . $invoice->pdf_public_id : null; }
        });
    }

    private function user(string $role, array $permissions = []): User
    {
        return User::create([
            'name' => ucfirst($role) . ' ' . uniqid(), 'email' => uniqid('li') . '@example.test',
            'password' => bcrypt('password'), 'role' => $role, 'permissions' => $permissions, 'is_active' => true,
        ]);
    }

    private function wonLead(bool $withProforma = true): Lead
    {
        $lead = Lead::create([
            'contact_name' => 'Asha Rai', 'organization' => 'Acme NGO', 'email' => 'asha@example.test',
            'enquiry_type' => 'conference', 'source' => 'phone', 'status' => 'won', 'priority' => 'warm', 'closed_at' => now(),
        ]);
        if ($withProforma) {
            Proforma::create([
                'lead_id' => $lead->id, 'requirement_version' => 1, 'issue_date' => today(),
                'items' => [['category' => 'hall', 'description' => 'Main hall', 'qty_label' => '1 × 2 days', 'quantity' => 1, 'duration' => 2, 'unit_price' => 500, 'amount' => 1000]],
                'subtotal' => 1000, 'discount' => 100, 'service_charge_rate' => 10, 'service_charge' => 90, 'tax_rate' => 13, 'tax' => 128.7,
                'tax_label' => 'VAT', 'total' => 1118.7, 'tax_exempt' => false,
            ]);
        }
        return $lead;
    }

    public function test_generates_invoice_from_latest_proforma_and_stores_pdf(): void
    {
        $lead = $this->wonLead();
        $this->actingAs($this->user('staff', ['leads.view', 'leads.invoice_create']))
            ->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString(), 'notes' => 'Thanks'])
            ->assertRedirect()->assertSessionHas('success');

        $inv = $lead->invoices()->first();
        $this->assertNotNull($inv);
        $this->assertNull($inv->booking_id);
        $this->assertEquals(1118.7, (float) $inv->total);
        $this->assertEquals(100, (float) $inv->discount);
        $this->assertSame('Main hall', $inv->items[0]['description']);
        $this->assertSame('test/invoices/' . $inv->number, $inv->pdf_public_id);
        $this->assertNotNull($inv->pdf_stored_at);
        $this->assertSame([$inv->number], $this->stored);
    }

    public function test_needs_open_or_won_lead_without_booking_and_with_proforma(): void
    {
        $admin = $this->user('super_admin');
        $noPf = $this->wonLead(false);
        $this->actingAs($admin)->post(route('admin.leads.invoices.store', $noPf), ['issue_date' => today()->toDateString()])->assertSessionHas('error');

        $lost = $this->wonLead();
        $lost->update(['status' => 'lost', 'lost_reason' => array_key_first(Lead::LOST_REASONS)]);
        $this->post(route('admin.leads.invoices.store', $lost), ['issue_date' => today()->toDateString()])->assertSessionHas('error');

        $lead = $this->wonLead();
        $this->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString()])->assertSessionHas('success');
        $this->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString()])->assertSessionHas('error');
        $this->assertSame(1, $lead->invoices()->count());
    }

    public function test_permissions_for_staff(): void
    {
        $lead = $this->wonLead();
        $this->actingAs($this->user('staff', ['leads.view']))
            ->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString()])->assertForbidden();

        $this->actingAs($this->user('super_admin'))->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString()]);
        $inv = $lead->invoices()->first();

        $viewer = $this->user('staff', ['leads.view']);
        $this->actingAs($viewer)->get(route('admin.leads.invoices.pdf', [$lead, $inv]))->assertForbidden();
        $this->actingAs($viewer)->delete(route('admin.leads.invoices.destroy', [$lead, $inv]))->assertForbidden();

        $printer = $this->user('staff', ['leads.view', 'leads.invoice_print']);
        $res = $this->actingAs($printer)->get(route('admin.leads.invoices.pdf', [$lead, $inv]))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="' . $inv->number . '.pdf"');
        $this->assertSame('%PDF-1.4 stored test/invoices/' . $inv->number, $res->getContent());
        $this->actingAs($printer)->get(route('admin.leads.invoices.show', [$lead, $inv]))->assertOk()->assertSee($inv->number)->assertSee('Download PDF');

        $this->actingAs($this->user('staff', ['leads.view', 'leads.invoice_delete']))
            ->delete(route('admin.leads.invoices.destroy', [$lead, $inv]))->assertSessionHas('success');
        $this->assertSoftDeleted($inv);
    }

    public function test_pdf_is_rendered_and_stored_again_when_missing(): void
    {
        $lead = $this->wonLead();
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString()]);
        $inv = $lead->invoices()->first();
        $inv->forceFill(['pdf_public_id' => null, 'pdf_stored_at' => null])->save();

        $this->get(route('admin.leads.invoices.pdf', [$lead, $inv]))->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="' . $inv->number . '.pdf"');
        $this->assertNotNull($inv->fresh()->pdf_public_id);
        $this->assertCount(2, $this->stored);
    }

    public function test_invoiced_lead_stage_is_locked(): void
    {
        $lead = $this->wonLead();
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString()]);

        $this->patch(route('admin.leads.status', $lead), ['status' => 'negotiation'])->assertSessionHasErrors('status');
        $this->patchJson(route('admin.leads.status', $lead), ['status' => 'lost', 'lost_reason' => array_key_first(Lead::LOST_REASONS)])->assertStatus(422);
        $this->assertSame('won', $lead->fresh()->status);

        $this->get(route('admin.leads.show', $lead))->assertOk()->assertSee('Invoiced · ' . $lead->invoices()->value('number'));

        // Delete the invoice → the stage can move again.
        $this->delete(route('admin.leads.invoices.destroy', [$lead, $lead->invoices()->first()]));
        $this->patch(route('admin.leads.status', $lead), ['status' => 'negotiation'])->assertSessionHasNoErrors();
        $this->assertSame('negotiation', $lead->fresh()->status);
    }

    public function test_only_the_latest_proforma_can_be_invoiced(): void
    {
        $lead = $this->wonLead();
        $old = $lead->proformas()->first();
        $latest = Proforma::create(['lead_id' => $lead->id, 'requirement_version' => 2, 'issue_date' => today(), 'items' => $old->items,
            'subtotal' => 900, 'discount' => 0, 'service_charge_rate' => 0, 'service_charge' => 0, 'tax_rate' => 0, 'tax' => 0, 'tax_label' => 'VAT', 'total' => 900, 'tax_exempt' => false]);
        $this->actingAs($this->user('super_admin'));

        $this->get(route('admin.leads.show', $lead))->assertSee('Generate invoice from ' . $latest->number)->assertDontSee('Generate invoice from ' . $old->number);

        $this->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString(), 'proforma_id' => $old->id])->assertSessionHas('error');
        $this->assertSame(0, $lead->invoices()->count());

        $this->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString(), 'proforma_id' => $latest->id])->assertSessionHas('success');
        $this->assertEquals(900, (float) $lead->invoices()->first()->total);
        $this->assertSame($latest->id, $lead->invoices()->first()->proforma_id);
    }

    public function test_real_pdf_renders_with_dompdf(): void
    {
        $this->assertTrue(InvoicePdf::available(), 'dompdf/dompdf is not installed');
        $lead = $this->wonLead();
        $this->actingAs($this->user('super_admin'))->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString()]);
        $inv = $lead->invoices()->first();

        $real = new class extends InvoicePdf {
            protected function logoDataUri(): ?string { return null; } // no network in tests
        };
        $bytes = $real->render($inv);
        $this->assertStringStartsWith('%PDF-', $bytes);
        $this->assertGreaterThan(5000, strlen($bytes));
    }

    public function test_open_lead_can_be_invoiced_then_only_won_or_lost(): void
    {
        $lead = $this->wonLead();
        $lead->update(['status' => 'negotiation', 'closed_at' => null]);
        $this->actingAs($this->user('super_admin'));

        $this->get(route('admin.leads.show', $lead))->assertSee('Generate invoice from ' . $lead->proformas()->value('number'));
        $this->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString()])->assertSessionHas('success');
        $number = $lead->invoices()->value('number');

        $this->get(route('admin.leads.show', $lead))->assertOk()->assertSee('Invoiced · ' . $number)->assertSee('data-won', false);
        $this->get(route('admin.leads.edit', $lead))->assertOk()->assertSee('only Confirmed or Lost can be chosen');

        // Other stages are refused; Confirmed is allowed, then everything is locked.
        $this->patchJson(route('admin.leads.status', $lead), ['status' => 'contacted'])->assertStatus(422)->assertJsonPath('errors.status.0', fn ($m) => str_contains($m, 'only be marked Confirmed or Lost'));
        $this->patchJson(route('admin.leads.status', $lead), ['status' => 'won', 'create_booking' => 0])->assertOk();
        $this->assertSame('won', $lead->fresh()->status);
        $this->patchJson(route('admin.leads.status', $lead), ['status' => 'lost', 'lost_reason' => array_key_first(Lead::LOST_REASONS)])->assertStatus(422);
        $this->assertSame('won', $lead->fresh()->status);
    }

    public function test_invoiced_open_lead_can_be_marked_lost_then_locked(): void
    {
        $lead = $this->wonLead();
        $lead->update(['status' => 'quoted', 'closed_at' => null]);
        $this->actingAs($this->user('super_admin'));
        $this->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString()]);

        $this->patchJson(route('admin.leads.status', $lead), ['status' => 'lost', 'lost_reason' => array_key_first(Lead::LOST_REASONS)])->assertOk();
        $this->patchJson(route('admin.leads.status', $lead), ['status' => 'won'])->assertStatus(422);
        $this->assertSame('lost', $lead->fresh()->status);
    }

    public function test_lead_list_and_board_render_with_invoiced_lead(): void
    {
        $lead = $this->wonLead();
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString()]);

        $this->get(route('admin.leads.index', ['view' => 'list']))->assertOk()->assertSee('Invoiced');
        $this->get(route('admin.leads.index', ['view' => 'board']))->assertOk()->assertSee('Invoiced');
    }

    public function test_lead_page_shows_generate_button_only_when_allowed(): void
    {
        $lead = $this->wonLead();
        $this->actingAs($this->user('staff', ['leads.view', 'leads.invoice_create']))->get(route('admin.leads.show', $lead))
            ->assertOk()->assertSee('id="leadInvoiceModal"', false);
        $this->actingAs($this->user('staff', ['leads.view']))->get(route('admin.leads.show', $lead))
            ->assertOk()->assertDontSee('id="leadInvoiceModal"', false);
    }
}
