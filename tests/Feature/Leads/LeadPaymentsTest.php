<?php

namespace Tests\Feature\Leads;

use App\Models\BookingPayment;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Proforma;
use App\Models\Setting;
use App\Models\User;
use App\Services\InvoicePdf;
use App\Services\PaymentProofs;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Payments and the Normalisée number on a lead without a booking: record against the proforma, then invoice. */
class LeadPaymentsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('payment_banks', json_encode([['name' => 'Rawbank', 'account_name' => 'Bellevie', 'account_number' => '0012', 'swift' => '']]), 'payments');
        $this->app->instance(PaymentProofs::class, new class extends PaymentProofs {
            public function __construct() {}
            protected function push(UploadedFile $file, string $folder): array { return ['public_id' => 'test/proofs/' . uniqid(), 'resource_type' => 'image', 'format' => 'pdf', 'bytes' => 10]; }
            public function signedUrl(BookingPayment $p): string { return 'https://api.cloudinary.test/proof/' . $p->proof_public_id; }
            protected function remove(string $publicId, string $resourceType): void {}
        });
        $this->app->instance(InvoicePdf::class, new class extends InvoicePdf {
            public function __construct() {}
            public function render(Invoice $invoice): string { return '%PDF-1.4 fake'; }
            protected function push(string $bytes, Invoice $invoice): array { return ['public_id' => 'test/invoices/' . uniqid(), 'bytes' => 10]; }
            public function fetchStored(Invoice $invoice): ?string { return null; }
        });
    }

    private function user(string $role, array $permissions = []): User
    {
        return User::create([
            'name' => ucfirst($role) . ' ' . uniqid(), 'email' => uniqid('lp') . '@example.test',
            'password' => bcrypt('password'), 'role' => $role, 'permissions' => $permissions, 'is_active' => true,
        ]);
    }

    private function lead(bool $proforma = true, string $status = 'won'): Lead
    {
        $lead = Lead::create([
            'contact_name' => 'Asha Rai', 'organization' => 'Acme NGO', 'email' => 'asha@example.test',
            'enquiry_type' => 'conference', 'source' => 'phone', 'status' => $status, 'priority' => 'warm',
        ]);
        if ($proforma) {
            Proforma::create([
                'lead_id' => $lead->id, 'requirement_version' => 1, 'issue_date' => today(),
                'items' => [['category' => 'hall', 'description' => 'Main hall', 'quantity' => 1, 'duration' => 1, 'unit_price' => 1000, 'amount' => 1000]],
                'subtotal' => 1000, 'discount' => 0, 'service_charge_rate' => 0, 'service_charge' => 0, 'tax_rate' => 16, 'tax' => 160,
                'tax_label' => 'VAT', 'total' => 1160, 'tax_exempt' => false,
            ]);
        }

        return $lead;
    }

    /** Normalisée only after a payment is recorded: a minimal payment on the lead. */
    private function paidLead(Lead $lead): Lead
    {
        BookingPayment::create(['lead_id' => $lead->id, 'amount' => 10, 'paid_at' => today(), 'method' => 'cash', 'reference' => uniqid('PV-')]);

        return $lead;
    }

    private function cash(User $u, Lead $lead, float $amount, string $voucher = 'V-1')
    {
        return $this->actingAs($u)->post(route('admin.leads.payments.store', $lead), [
            'method' => 'cash', 'amount' => $amount, 'paid_at' => today()->toDateString(),
            'details' => ['voucher_number' => $voucher], 'proof' => UploadedFile::fake()->image('v.jpg'),
        ]);
    }

    public function test_payments_add_up_against_the_proforma(): void
    {
        $admin = $this->user('super_admin');
        $lead = $this->lead();
        $this->cash($admin, $lead, 400)->assertSessionHas('success');
        $this->assertEquals(760, $lead->fresh()->balance());
        $this->cash($admin, $lead, 760, 'V-2')->assertSessionHas('success');
        $this->assertEquals(0, $lead->fresh()->balance());
        $this->assertSame(2, $lead->payments()->count());
        // More than the balance is refused.
        $this->cash($admin, $lead, 1, 'V-3')->assertSessionHasErrorsIn('payment', ['amount']);
        $this->assertTrue($lead->activities()->where('type', 'payment')->exists());
    }

    public function test_method_rules_and_unique_voucher_are_shared_with_bookings(): void
    {
        $admin = $this->user('super_admin');
        $lead = $this->lead();
        // Cash needs the voucher number (the proof is the person's permission, see the test below).
        $this->actingAs($admin)->post(route('admin.leads.payments.store', $lead), ['method' => 'cash', 'amount' => 50, 'paid_at' => today()->toDateString()])
            ->assertSessionHasErrorsIn('payment', ['details.voucher_number'])
            ->assertSessionDoesntHaveErrors(['proof'], null, 'payment');
        $this->cash($admin, $lead, 50, 'V-9')->assertSessionHas('success');
        $other = $this->lead();
        $this->cash($admin, $other, 50, ' v-9 ')->assertSessionHasErrorsIn('payment', ['details.voucher_number']);
    }

    public function test_the_proof_follows_the_require_proof_tick_on_leads(): void
    {
        $lead = $this->lead();
        $base = ['leads.view', 'leads.payment_record'];
        $noProof = fn (User $u, string $voucher) => $this->actingAs($u)->post(route('admin.leads.payments.store', $lead), [
            'method' => 'cash', 'amount' => 20, 'paid_at' => today()->toDateString(), 'details' => ['voucher_number' => $voucher],
        ]);

        $noProof($this->user('staff', [...$base, 'leads.payment_proof_required']), 'L-1')->assertSessionHasErrorsIn('payment', ['proof']);
        $this->assertSame(0, $lead->payments()->count());
        $noProof($this->user('staff', ['bookings.payment_proof_required', ...$base]), 'L-2')->assertSessionHas('success');   // another module's tick does not count
        $noProof($this->user('staff', $base), 'L-3')->assertSessionHas('success');
        $noProof($this->user('super_admin'), 'L-4')->assertSessionHas('success');   // never forced
        $this->assertSame(3, $lead->payments()->count());

        $this->actingAs($this->user('staff', [...$base, 'leads.payment_proof_required']))->get(route('admin.leads.show', $lead))->assertOk()->assertSee('const proofRequired = true;', false);
    }

    public function test_needs_a_proforma_and_not_lost_and_not_booked(): void
    {
        $admin = $this->user('super_admin');
        $this->cash($admin, $this->lead(false), 10)->assertSessionHasErrorsIn('payment', ['amount']);
        $this->cash($admin, $this->lead(true, 'lost'), 10)->assertSessionHasErrorsIn('payment', ['amount']);
        $this->assertNull($this->lead()->paymentBlocker());
    }

    public function test_permissions_and_super_admin_only_delete_once_invoiced(): void
    {
        $lead = $this->lead();
        $this->cash($this->user('staff', ['leads.view']), $lead, 10)->assertForbidden();
        $staff = $this->user('staff', ['leads.view', 'leads.payment_record', 'leads.payment_proof', 'leads.payment_delete', 'leads.invoice_create']);
        $this->cash($staff, $lead, 100)->assertSessionHas('success');
        $pay = $lead->payments()->first();
        $this->actingAs($staff)->get(route('admin.leads.payments.proof', [$lead, $pay]))->assertRedirectContains('api.cloudinary.test');

        // Invoiced: staff can't remove it, a super admin can.
        $this->actingAs($staff)->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString()])->assertSessionHas('success');
        $this->actingAs($staff)->delete(route('admin.leads.payments.destroy', [$lead, $pay]))->assertSessionHas('error');
        $this->assertSame(1, $lead->payments()->count());
        $this->actingAs($this->user('super_admin'))->delete(route('admin.leads.payments.destroy', [$lead, $pay]))->assertSessionHas('success');
        $this->assertSame(0, $lead->payments()->count());
    }

    public function test_invoice_takes_optional_normalisee_number(): void
    {
        $admin = $this->user('super_admin');
        $lead = $this->paidLead($this->lead());
        $this->actingAs($admin)->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString(), 'normalisee_number' => 'N-77', 'normalisee_date' => today()->toDateString()])
            ->assertSessionHas('success');
        $inv = $lead->invoices()->first();
        $this->assertSame('N-77', $inv->normalisee_number);
        $this->assertSame('internal', $inv->type);

        // Another lead can't reuse it.
        $other = $this->paidLead($this->lead());
        $this->actingAs($admin)->post(route('admin.leads.invoices.store', $other), ['issue_date' => today()->toDateString(), 'normalisee_number' => 'N-77', 'normalisee_date' => today()->toDateString()])
            ->assertSessionHasErrors('normalisee_number');
        $this->assertSame(0, $other->invoices()->count());

        // Without the permission the field is refused.
        $staff = $this->user('staff', ['leads.view', 'leads.invoice_create']);
        $third = $this->paidLead($this->lead());
        $this->actingAs($staff)->post(route('admin.leads.invoices.store', $third), ['issue_date' => today()->toDateString(), 'normalisee_number' => 'N-78', 'normalisee_date' => today()->toDateString()])->assertForbidden();
    }

    public function test_send_to_normalisee_needs_a_recorded_payment(): void
    {
        $admin = $this->user('super_admin');
        $lead = $this->lead();
        $data = ['normalisee_number' => 'DGI-0', 'normalisee_date' => today()->toDateString(), 'amount' => 1160];

        $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertOk()->assertDontSee('data-open-dgi="lead-' . $lead->id . '"', false);
        $this->actingAs($admin)->post(route('admin.invoices.lead-normalisee', $lead), $data)->assertSessionHas('error', fn ($m) => str_contains($m, 'payment'));
        $this->actingAs($admin)->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString(), 'normalisee_number' => 'DGI-0', 'normalisee_date' => today()->toDateString()])
            ->assertSessionHasErrors('normalisee_number');
        $this->assertSame(0, $lead->invoices()->count());

        $this->paidLead($lead);
        $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertSee('data-open-dgi="lead-' . $lead->id . '"', false);
        $this->actingAs($admin)->post(route('admin.invoices.lead-normalisee', $lead), $data)->assertSessionHas('success');
    }

    public function test_send_to_normalisee_records_then_invoice_upgrades_it(): void
    {
        $admin = $this->user('super_admin');
        $lead = $this->paidLead($this->lead());
        $this->actingAs($admin)->post(route('admin.invoices.lead-normalisee', $lead), ['normalisee_number' => 'DGI-5', 'normalisee_date' => today()->toDateString(), 'amount' => 1160])
            ->assertRedirect()->assertSessionHas('success');
        $rec = $lead->invoices()->first();
        $this->assertSame('normalisee', $rec->type);
        $this->assertNull($rec->number);
        $this->assertEquals(1160, (float) $rec->total);
        $this->assertTrue($lead->fresh()->isInvoiced());
        $this->assertSame(['Normalisée DGI-5'], $lead->invoiceNumbers()->all());
        // The stage is locked, like an invoice.
        $this->actingAs($admin)->patch(route('admin.leads.status', $lead), ['status' => 'negotiation'])->assertSessionHasErrors();
        // Payments run against the record's amount.
        $this->cash($admin, $lead, 1150)->assertSessionHas('success');   // 10 was already recorded
        // Nothing to print yet.
        $this->actingAs($admin)->get(route('admin.leads.invoices.show', [$lead, $rec]))->assertRedirect()->assertSessionHas('error');
        // A second number can't be sent; recording again goes to the existing record (same number → unchanged).
        $this->actingAs($admin)->post(route('admin.invoices.lead-normalisee', $lead), ['normalisee_number' => 'DGI-5', 'normalisee_date' => today()->toDateString(), 'amount' => 1160])->assertSessionHas('success');
        $this->assertSame(1, $lead->invoices()->count());

        // Generating our invoice turns the record into it and keeps the number.
        $this->actingAs($admin)->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString()])->assertSessionHas('success');
        $this->assertSame(1, Invoice::where('lead_id', $lead->id)->count());
        $rec->refresh();
        $this->assertSame('internal', $rec->type);
        $this->assertStringStartsWith('INV-', $rec->number);
        $this->assertSame('DGI-5', $rec->normalisee_number);
        $this->actingAs($admin)->get(route('admin.leads.invoices.show', [$lead, $rec]))->assertOk()->assertSee('DGI-5');
    }

    public function test_send_to_normalisee_needs_both_permissions_and_a_unique_number(): void
    {
        $lead = $this->paidLead($this->lead());
        $data = ['normalisee_number' => 'DGI-9', 'normalisee_date' => today()->toDateString(), 'amount' => 1160];
        $this->actingAs($this->user('staff', ['leads.view', 'leads.invoice_create']))->post(route('admin.invoices.lead-normalisee', $lead), $data)->assertForbidden();
        $this->actingAs($this->user('staff', ['leads.view', 'invoices.normalisee']))->post(route('admin.invoices.lead-normalisee', $lead), $data)->assertForbidden();
        $ok = $this->user('staff', ['leads.view', 'leads.invoice_create', 'invoices.normalisee']);
        $this->actingAs($ok)->post(route('admin.invoices.lead-normalisee', $lead), $data)->assertSessionHas('success');
        $other = $this->paidLead($this->lead());
        $this->actingAs($ok)->post(route('admin.invoices.lead-normalisee', $other), $data)->assertSessionHasErrorsIn('normalisee', ['normalisee_number']);
        $this->assertSame(0, $other->invoices()->count());
    }

    public function test_deleting_the_record_unlocks_the_lead(): void
    {
        $admin = $this->user('super_admin');
        $lead = $this->paidLead($this->lead());
        $this->actingAs($admin)->post(route('admin.invoices.lead-normalisee', $lead), ['normalisee_number' => 'DGI-3', 'normalisee_date' => today()->toDateString(), 'amount' => 1160]);
        $rec = $lead->invoices()->first();
        $this->actingAs($admin)->delete(route('admin.leads.invoices.destroy', [$lead, $rec]))->assertSessionHas('success');
        $this->assertFalse($lead->fresh()->isInvoiced());
    }

    public function test_pages_render_with_payments(): void
    {
        $admin = $this->user('super_admin');
        $lead = $this->lead();
        $this->cash($admin, $lead, 300)->assertSessionHas('success');
        $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertOk()->assertSee('Record payment')->assertSee('Send to Normalisée')->assertSee('Cash');
        $this->actingAs($admin)->post(route('admin.leads.invoices.store', $lead), ['issue_date' => today()->toDateString()]);
        $inv = $lead->invoices()->first();
        $this->actingAs($admin)->get(route('admin.leads.invoices.show', [$lead, $inv]))->assertOk()->assertSee('Balance due');
        $this->actingAs($admin)->get(route('admin.invoices.index'))->assertOk()->assertSee($inv->number);
        $this->actingAs($admin)->get(route('admin.invoices.index', ['method' => 'cash']))->assertOk()->assertSee($inv->number);
        $this->actingAs($admin)->get(route('admin.invoices.export'))->assertOk();
    }
}
