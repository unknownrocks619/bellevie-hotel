<?php

namespace Tests\Feature\Invoices;

use App\Models\Booking;
use App\Models\Company;
use App\Models\EmailTemplate;
use App\Models\Invoice;
use App\Models\InvoiceEmail;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use App\Services\InvoicePdf;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Emailing a booking invoice (guest) or a collated invoice (company) as a PDF. */
class InvoiceEmailTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::fake();
        Setting::set('tax_rate', '0');
        Setting::set('service_charge_rate', '0');
        // Booking invoices go through the real dompdf (the print page must convert); collated ones are faked.
        $this->app->instance(InvoicePdf::class, new class extends InvoicePdf {
            public function __construct() {}
            public function render(Invoice $invoice): string { return $invoice->type === 'collated' ? '%PDF-1.4 fake collated' : parent::render($invoice); }
            protected function push(string $bytes, Invoice $invoice): array { return ['public_id' => 'test/invoices/' . $invoice->number, 'bytes' => 10]; }
            public function fetchStored(Invoice $invoice): ?string { return null; }
        });
    }

    private function user(string $role, array $permissions = []): User
    {
        return User::create([
            'name' => 'Sam Staff', 'email' => uniqid('ie') . '@example.test', 'password' => bcrypt('password'),
            'role' => $role, 'permissions' => $permissions, 'is_active' => true,
        ]);
    }

    private function booking(array $attrs = []): Booking
    {
        $room = Room::query()->first() ?? Room::create([
            'room_type_id' => \App\Models\RoomType::create(['name' => 'Test type', 'slug' => uniqid('tt-'), 'is_active' => true])->id,
            'name' => 'Test room', 'description' => 'Test', 'slug' => uniqid('tr-'), 'room_number' => '901', 'price_per_night' => 100, 'is_active' => true,
        ]);

        return Booking::create($attrs + [
            'room_id' => $room->id, 'guest_first_name' => 'Ana', 'guest_last_name' => 'Test', 'guest_email' => 'ana@example.test',
            'check_in' => today()->subDays(3), 'check_out' => today()->subDay(), 'nights' => 2, 'adults' => 1, 'children' => 0,
            'price_per_night' => 100, 'subtotal' => 200, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 200,
            'status' => 'checked_out', 'payment_status' => 'pending', 'source' => 'admin',
        ]);
    }

    private function invoiceFor(User $admin, Booking $b, array $extra = [])
    {
        return $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $b), $extra + ['issue_date' => today()->toDateString(), 'tax_rate' => 0]);
    }

    private function sent()
    {
        return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
    }

    public function test_booking_invoice_page_renders_as_pdf_without_flexbox(): void
    {
        $admin = $this->user('super_admin');
        $b = $this->booking();
        $this->invoiceFor($admin, $b)->assertSessionHas('success');
        $invoice = $b->fresh()->invoice;

        $html = view('admin.bookings.invoice', ['booking' => $b->fresh(), 'invoice' => $invoice, 'currency' => '$', 'hotel' => Setting::hotelProfile(), 'pdf' => true])->render();
        $this->assertStringNotContainsString('display:flex', $html);
        $this->assertStringNotContainsString('window.print', $html);
        $bytes = app(InvoicePdf::class)->render($invoice);
        $this->assertStringStartsWith('%PDF', $bytes);
    }

    public function test_generate_with_email_after_opens_the_composer_and_sends_nothing(): void
    {
        $admin = $this->user('super_admin');
        $b = $this->booking();
        $before = $this->sent()->count();

        $this->invoiceFor($admin, $b, ['email_after' => 1])->assertSessionHas('open_invoice_email', $b->fresh()->invoice->id);
        $this->assertSame($before, $this->sent()->count());

        $b2 = $this->booking();
        $this->invoiceFor($admin, $b2)->assertSessionMissing('open_invoice_email');
    }

    public function test_sending_from_a_dialog_over_the_guest_panel_is_answered_with_json(): void
    {
        $admin = $this->user('super_admin');
        $b = $this->booking();
        $this->invoiceFor($admin, $b);
        $invoice = $b->fresh()->invoice;

        $before = $this->sent()->count();
        $this->actingAs($admin)->postJson(route('admin.invoices.email-send', $invoice), ['to' => 'ana@example.test', 'subject' => 'Your invoice', 'body' => 'Here it is.'])
            ->assertOk()->assertJsonPath('ok', true)->assertJsonPath('message', fn ($m) => is_string($m) && $m !== '');
        $this->assertSame($before + 1, $this->sent()->count());

        // a refusal is a 422 with the reasons (what the dialog shows under the field), not a redirect
        $this->actingAs($admin)->postJson(route('admin.invoices.email-send', $invoice), ['to' => 'not-an-address', 'subject' => 'Your invoice', 'body' => 'Here it is.'])
            ->assertStatus(422)->assertJsonStructure(['errors']);
        $this->assertSame($before + 1, $this->sent()->count());
    }

    public function test_composer_has_the_standard_text_and_sends_the_pdf_to_the_guest(): void
    {
        $admin = $this->user('super_admin');
        $b = $this->booking();
        $this->invoiceFor($admin, $b);
        $invoice = $b->fresh()->invoice;

        $this->actingAs($admin)->get(route('admin.invoices.email-composer', $invoice))
            ->assertOk()->assertSee('ana@example.test')->assertSee($invoice->number)->assertSee('Dear Ana');

        $before = $this->sent()->count();
        $this->actingAs($admin)->post(route('admin.invoices.email-send', $invoice), ['to' => 'ana@example.test', 'subject' => 'Your invoice', 'body' => 'Here it is.'])
            ->assertSessionHas('success');
        $this->assertSame($before + 1, $this->sent()->count());
        $msg = $this->sent()->last()->getOriginalMessage();
        $this->assertSame('Your invoice', $msg->getSubject());
        $this->assertCount(1, $msg->getAttachments());
        $this->assertSame('Invoice-' . $invoice->number . '.pdf', $msg->getAttachments()[0]->getFilename());
        $this->assertStringStartsWith('%PDF', $msg->getAttachments()[0]->getBody());

        $copy = InvoiceEmail::where('invoice_id', $invoice->id)->firstOrFail();
        $this->assertStringContainsString('Here it is.', $copy->html);
        $this->assertStringContainsString($invoice->number, $copy->html);
        $this->assertSame('invoice', $b->emails()->first()->kind);   // also in the booking's "Emails sent"
        $this->actingAs($admin)->get(route('admin.invoices.emails.show', [$invoice, $copy]))->assertOk()->assertSee('Here it is.', false);
    }

    public function test_collated_invoice_goes_to_the_company(): void
    {
        $admin = $this->user('super_admin');
        $co = Company::create(['name' => 'Gamma Mining', 'invoice_type' => 'collate', 'collate_day' => 5, 'is_active' => true, 'email' => 'accounts@gamma.test', 'contact_name' => 'Joel Kabeya']);
        $month = today()->subMonthNoOverflow();
        $b = $this->booking(['company_id' => $co->id, 'check_in' => $month->copy()->day(3), 'check_out' => $month->copy()->day(5), 'collate_queued_at' => now()]);
        $params = ['company_id' => $co->id, 'from' => $month->format('Y-m'), 'to' => $month->format('Y-m'), 'mode' => 'B'];
        $this->actingAs($admin)->post(route('admin.invoices.collate'), $params + ['booking_ids' => [$b->id], 'issue_date' => today()->toDateString(), 'email_after' => 1])
            ->assertRedirect()->assertSessionHas('open_invoice_email');
        $invoice = Invoice::where('type', 'collated')->where('company_id', $co->id)->firstOrFail();

        $this->actingAs($admin)->get(route('admin.invoices.email-composer', $invoice))
            ->assertOk()->assertSee('accounts@gamma.test')->assertSee('Dear Joel Kabeya')->assertSee('Gamma Mining');

        $before = $this->sent()->count();
        $this->actingAs($admin)->post(route('admin.invoices.email-send', $invoice), ['to' => 'accounts@gamma.test', 'subject' => 'Invoice', 'body' => 'Attached.'])->assertSessionHas('success');
        $this->assertSame($before + 1, $this->sent()->count());
        $this->assertSame('%PDF-1.4 fake collated', $this->sent()->last()->getOriginalMessage()->getAttachments()[0]->getBody());
        $this->assertSame(1, InvoiceEmail::where('invoice_id', $invoice->id)->count());
    }

    public function test_company_without_email_can_be_emailed_to_a_typed_address_and_it_can_be_kept(): void
    {
        $admin = $this->user('super_admin');
        $co = Company::create(['name' => 'No Mail Ltd', 'invoice_type' => 'collate', 'collate_day' => 5, 'is_active' => true]);
        $month = today()->subMonthNoOverflow();
        $b = $this->booking(['company_id' => $co->id, 'check_in' => $month->copy()->day(3), 'check_out' => $month->copy()->day(5), 'collate_queued_at' => now()]);
        $this->actingAs($admin)->post(route('admin.invoices.collate'), ['company_id' => $co->id, 'from' => $month->format('Y-m'), 'to' => $month->format('Y-m'), 'mode' => 'B', 'booking_ids' => [$b->id], 'issue_date' => today()->toDateString()]);
        $invoice = Invoice::where('company_id', $co->id)->firstOrFail();

        // the composer opens with an empty, editable To field
        $this->actingAs($admin)->get(route('admin.invoices.email-composer', $invoice))->assertOk()
            ->assertSee('No email address is on file for No Mail Ltd')->assertSee('Type the address to send to')->assertSee('Save it on the company');

        // nothing typed: refused; typed: sent, and kept on the company when asked
        $before = $this->sent()->count();
        $this->actingAs($admin)->post(route('admin.invoices.email-send', $invoice), ['subject' => 'S', 'body' => 'B'])->assertSessionHasErrors('to');
        $this->assertSame($before, $this->sent()->count());
        $this->actingAs($admin)->post(route('admin.invoices.email-send', $invoice), ['to' => 'billing@nomail.test', 'subject' => 'S', 'body' => 'B', 'save_address' => 1])->assertSessionHas('success');
        $this->assertSame($before + 1, $this->sent()->count());
        $this->assertSame('billing@nomail.test', $co->fresh()->email);
    }

    public function test_needs_the_email_permission(): void
    {
        $admin = $this->user('super_admin');
        $b = $this->booking();
        $this->invoiceFor($admin, $b);
        $invoice = $b->fresh()->invoice;

        $without = $this->user('staff', ['invoices.view', 'bookings.view']);
        $this->actingAs($without)->get(route('admin.invoices.email-composer', $invoice))->assertForbidden();
        $this->actingAs($without)->post(route('admin.invoices.email-send', $invoice), ['to' => 'a@b.test', 'subject' => 'S', 'body' => 'B'])->assertForbidden();

        $with = $this->user('staff', ['invoices.view', 'bookings.view', 'invoices.email']);
        $this->actingAs($with)->get(route('admin.invoices.email-composer', $invoice))->assertOk();
    }

    public function test_masked_users_cannot_pick_another_address(): void
    {
        $admin = $this->user('super_admin');
        $b = $this->booking();
        $this->invoiceFor($admin, $b);
        $invoice = $b->fresh()->invoice;

        $staff = $this->user('staff', ['invoices.view', 'invoices.email']);
        $this->actingAs($staff)->post(route('admin.invoices.email-send', $invoice), ['to' => 'attacker@example.test', 'subject' => 'S', 'body' => 'B'])->assertSessionHas('success');
        $this->assertSame('ana@example.test', InvoiceEmail::where('invoice_id', $invoice->id)->firstOrFail()->to_address);
    }

    public function test_standard_texts_are_editable_templates(): void
    {
        $this->assertNotNull(EmailTemplate::where('key', 'invoice_booking')->first());
        $this->assertNotNull(EmailTemplate::where('key', 'invoice_collated')->first());
    }

    public function test_lead_and_normalisee_only_invoices_cannot_be_emailed_here(): void
    {
        $admin = $this->user('super_admin');
        $b = $this->booking();
        $inv = Invoice::create([
            'booking_id' => $b->id, 'type' => 'normalisee', 'number' => null, 'issue_date' => today(), 'items' => [], 'subtotal' => 200, 'total' => 200,
            'normalisee_number' => 'N-1', 'normalisee_date' => today(), 'created_by' => $admin->id,
        ]);
        $this->actingAs($admin)->get(route('admin.invoices.email-composer', $inv))->assertStatus(422);
    }
}
