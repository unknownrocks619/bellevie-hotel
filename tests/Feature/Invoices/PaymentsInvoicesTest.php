<?php

namespace Tests\Feature\Invoices;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use App\Services\InvoicePdf;
use App\Services\PaymentProofs;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Payments with proof, Normalisée numbers, companies, the collation queue and collated invoices, the Invoices menu. */
class PaymentsInvoicesTest extends TestCase
{
    use DatabaseTransactions;

    public array $uploaded = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Setting::set('payment_banks', json_encode([['name' => 'Rawbank', 'account_name' => 'Bellevie', 'account_number' => '0012', 'swift' => '']]), 'payments');
        Setting::set('tax_rate', '0');
        Setting::set('service_charge_rate', '0');
        $test = $this;
        $this->app->instance(PaymentProofs::class, new class($test) extends PaymentProofs {
            public function __construct(private $test) {}
            protected function push(UploadedFile $file, string $folder): array { $this->test->uploaded[] = $file->getClientOriginalName(); return ['public_id' => 'test/proofs/' . uniqid(), 'resource_type' => 'image', 'format' => 'pdf', 'bytes' => 10]; }
            public function signedUrl(BookingPayment $p): string { return 'https://api.cloudinary.test/proof/' . $p->proof_public_id; }
            protected function remove(string $publicId, string $resourceType): void {}
        });
        $this->app->instance(InvoicePdf::class, new class extends InvoicePdf {
            public function __construct() {}
            public function render(Invoice $invoice): string { return '%PDF-1.4 fake'; }
            protected function push(string $bytes, Invoice $invoice): array { return ['public_id' => 'test/invoices/' . $invoice->number, 'bytes' => 10]; }
            public function fetchStored(Invoice $invoice): ?string { return null; }
        });
    }

    private function user(string $role, array $permissions = []): User
    {
        return User::create([
            'name' => ucfirst($role) . ' ' . uniqid(), 'email' => uniqid('pi') . '@example.test',
            'password' => bcrypt('password'), 'role' => $role, 'permissions' => $permissions, 'is_active' => true,
        ]);
    }

    private function admin(): User
    {
        return $this->user('super_admin');
    }

    private function company(string $type = 'individual', array $attrs = []): Company
    {
        return Company::create($attrs + ['name' => 'Acme ' . uniqid(), 'invoice_type' => $type, 'collate_day' => 5, 'is_active' => true]);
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

    /** Normalisée only after a payment is recorded: a minimal payment on the booking. */
    private function paid(Booking $b, float $amount = 10): Booking
    {
        BookingPayment::create(['booking_id' => $b->id, 'amount' => $amount, 'paid_at' => today(), 'method' => 'cash', 'reference' => uniqid('PV-')]);

        return $b;
    }

    private function pay(User $u, Booking $b, array $data)
    {
        return $this->actingAs($u)->post(route('admin.bookings.payments.store', $b), $data + ['paid_at' => today()->toDateString()]);
    }

    // ── Payments ────────────────────────────────────────────────────────────

    public function test_cash_needs_a_voucher_number(): void
    {
        $b = $this->booking();
        $this->pay($this->admin(), $b, ['method' => 'cash', 'amount' => 50])
            ->assertSessionHasErrorsIn('payment', ['details.voucher_number'])
            ->assertSessionDoesntHaveErrors(['proof'], null, 'payment');   // the proof is the person's permission, not the method's
        $this->assertSame(0, $b->payments()->count());
    }

    // ── "Require proof of payment" (bookings.payment_proof_required) ──────────

    public function test_the_proof_is_required_only_for_staff_with_the_tick_whatever_the_method(): void
    {
        $must = $this->user('staff', ['bookings.view', 'bookings.payment_record', 'bookings.payment_proof_required']);
        $b = $this->booking();
        $cash = ['method' => 'cash', 'amount' => 20, 'details' => ['voucher_number' => 'MP-1']];
        $other = ['method' => 'other', 'amount' => 20, 'details' => ['reference' => 'MM-1', 'note' => 'Mobile money']];
        $card = ['method' => 'card', 'amount' => 20, 'details' => ['bank' => 'Rawbank · 0012', 'auth_code' => 'AUTH-1']];   // a method that never needed one

        foreach ([$cash, $other, $card] as $data) {
            $this->pay($must, $b, $data)->assertSessionHasErrorsIn('payment', ['proof']);
        }
        $this->assertSame(0, $b->payments()->count());
        $this->assertStringContainsString('required for you', session('errors')->getBag('payment')->first('proof'));

        $this->pay($must, $b, $card + ['proof' => UploadedFile::fake()->image('slip.jpg')])->assertSessionHas('success');
        $this->assertTrue($b->payments()->first()->proof_public_id !== null);
    }

    public function test_the_proof_is_optional_without_the_tick_and_for_a_super_admin(): void
    {
        $staff = $this->user('staff', ['bookings.view', 'bookings.payment_record']);   // existing staff start unticked
        $b = $this->booking();
        // cash, cheque, transfer and other used to need a proof: now optional unless it is ticked
        $this->pay($staff, $b, ['method' => 'cash', 'amount' => 20, 'details' => ['voucher_number' => 'MP-2']])->assertSessionHas('success');
        $this->pay($this->admin(), $b, ['method' => 'other', 'amount' => 20, 'details' => ['reference' => 'MM-2', 'note' => 'Mobile money']])->assertSessionHas('success');
        $this->assertSame(2, $b->payments()->count());
        $this->assertSame(0, $b->payments()->whereNotNull('proof_public_id')->count());

        // a proof that is attached is still checked and stored
        $this->pay($staff, $b, ['method' => 'cash', 'amount' => 10, 'details' => ['voucher_number' => 'MP-3'], 'proof' => UploadedFile::fake()->create('v.exe', 5)])
            ->assertSessionHasErrorsIn('payment', ['proof']);
    }

    public function test_the_payment_dialog_shows_required_or_optional_from_the_permission(): void
    {
        $b = $this->booking();
        $url = route('admin.bookings.show', $b);
        $show = fn (User $u) => $this->actingAs($u)->get($url);
        $base = ['bookings.view', 'bookings.payment_record'];

        $show($this->user('staff', [...$base, 'bookings.payment_proof_required']))->assertOk()->assertSee('const proofRequired = true;', false);
        $show($this->user('staff', $base))->assertOk()->assertSee('const proofRequired = false;', false);
        $show($this->admin())->assertOk()->assertSee('const proofRequired = false;', false);
    }

    public function test_the_extra_is_opt_in_and_the_user_helper_never_forces_a_super_admin(): void
    {
        foreach (['bookings', 'leads', 'sheet'] as $module) {
            $this->assertArrayHasKey('payment_proof_required', \App\Support\Permissions::EXTRAS[$module]);
            $this->assertTrue($this->user('staff', ["$module.payment_proof_required"])->mustAttachProof($module));
            $this->assertFalse($this->user('staff', ["$module.payment_record"])->mustAttachProof($module));
            $this->assertFalse($this->admin()->mustAttachProof($module), 'a super admin is never forced');
        }
        $this->assertFalse($this->user('staff', ['bookings.payment_proof_required'])->mustAttachProof('leads'), 'the tick is per module');
    }

    public function test_cheque_needs_its_fields(): void
    {
        $b = $this->booking();
        $this->pay($this->admin(), $b, ['method' => 'cheque', 'amount' => 50, 'details' => ['cheque_number' => '123'], 'proof' => UploadedFile::fake()->create('c.pdf', 20, 'application/pdf')])
            ->assertSessionHasErrorsIn('payment', ['details.bank_name', 'details.account_owner', 'details.cheque_date']);
    }

    public function test_other_needs_its_reference_and_note(): void
    {
        $b = $this->booking();
        $this->pay($this->admin(), $b, ['method' => 'other', 'amount' => 50])
            ->assertSessionHasErrorsIn('payment', ['details.reference', 'details.note']);
    }

    public function test_voucher_number_is_unique(): void
    {
        $admin = $this->admin();
        $first = $this->booking();
        $this->pay($admin, $first, ['method' => 'cash', 'amount' => 20, 'details' => ['voucher_number' => 'V-100'], 'proof' => UploadedFile::fake()->image('v.jpg')])->assertSessionHas('success');

        $other = $this->booking();
        $this->pay($admin, $other, ['method' => 'cash', 'amount' => 20, 'details' => ['voucher_number' => ' v-100 '], 'proof' => UploadedFile::fake()->image('v.jpg')])
            ->assertSessionHasErrorsIn('payment', ['details.voucher_number' => 'Voucher number v-100 is already used on booking ' . $first->booking_reference . '.']);

        // The same text as another method's reference is fine, and a deleted payment frees the number.
        $this->pay($admin, $other, ['method' => 'card', 'amount' => 20, 'details' => ['bank' => 'Rawbank · 0012', 'auth_code' => 'V-100']])->assertSessionHas('success');
        $this->actingAs($admin)->delete(route('admin.bookings.payments.destroy', [$first, $first->payments()->first()]));
        $this->pay($admin, $other, ['method' => 'cash', 'amount' => 20, 'details' => ['voucher_number' => 'V-100'], 'proof' => UploadedFile::fake()->image('v.jpg')])->assertSessionHas('success');
    }

    public function test_card_bank_must_come_from_settings(): void
    {
        $b = $this->booking();
        $this->pay($this->admin(), $b, ['method' => 'card', 'amount' => 50, 'details' => ['bank' => 'Unknown bank', 'auth_code' => 'A1']])
            ->assertSessionHasErrorsIn('payment', ['details.bank']);
        $this->pay($this->admin(), $b, ['method' => 'card', 'amount' => 50, 'details' => ['bank' => 'Rawbank · 0012', 'auth_code' => 'A1', 'last4' => '4242']])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $p = $b->payments()->first();
        $this->assertSame('A1', $p->reference);
        $this->assertSame('Rawbank · 0012', $p->bank_name);
        $this->assertNull($p->proof_public_id);
    }

    public function test_partial_then_paid_status_follows_payments(): void
    {
        $b = $this->booking();
        $admin = $this->admin();
        $this->pay($admin, $b, ['method' => 'cash', 'amount' => 80, 'details' => ['voucher_number' => 'V-1'], 'proof' => UploadedFile::fake()->image('v.jpg')])->assertSessionHas('success');
        $this->assertSame('partial', $b->fresh()->payment_status);
        $this->assertSame(['v.jpg'], $this->uploaded);

        // More than the balance is refused.
        $this->pay($admin, $b, ['method' => 'virtual_card', 'amount' => 150, 'details' => ['transaction_id' => 'T1', 'transaction_date' => today()->toDateString(), 'card_holder' => 'Ana']])
            ->assertSessionHasErrorsIn('payment', ['amount']);

        $this->pay($admin, $b, ['method' => 'bank_transfer', 'amount' => 120, 'details' => [
            'received_into' => 'Rawbank · 0012', 'sender_name' => 'Ana', 'sender_bank' => 'Equity', 'transfer_reference' => 'TR9', 'transfer_date' => today()->toDateString(),
        ], 'proof' => UploadedFile::fake()->create('slip.pdf', 20, 'application/pdf')])->assertSessionHas('success');
        $b->refresh();
        $this->assertSame('paid', $b->payment_status);
        $this->assertSame('bank_transfer', $b->payment_method);
        $this->assertEquals(0, $b->balance());

        // Removing one goes back to partial.
        $this->actingAs($admin)->delete(route('admin.bookings.payments.destroy', [$b, $b->payments()->first()]))->assertSessionHas('success');
        $this->assertSame('partial', $b->fresh()->payment_status);
    }

    public function test_payment_permissions(): void
    {
        $b = $this->booking();
        $staff = $this->user('staff', ['bookings.view', 'bookings.edit']);
        $this->pay($staff, $b, ['method' => 'other', 'amount' => 10, 'details' => ['reference' => 'X', 'note' => 'Voucher'], 'proof' => UploadedFile::fake()->image('o.jpg')])->assertForbidden();

        $staff = $this->user('staff', ['bookings.view', 'bookings.payment_record']);
        $this->pay($staff, $b, ['method' => 'other', 'amount' => 10, 'details' => ['reference' => 'X', 'note' => 'Voucher'], 'proof' => UploadedFile::fake()->image('o.jpg')])->assertSessionHas('success');
        $p = $b->payments()->first();
        $this->actingAs($staff)->delete(route('admin.bookings.payments.destroy', [$b, $p]))->assertForbidden();
    }

    public function test_proof_opens_through_signed_link(): void
    {
        $b = $this->booking();
        $admin = $this->admin();
        $this->pay($admin, $b, ['method' => 'cash', 'amount' => 10, 'details' => ['voucher_number' => 'V'], 'proof' => UploadedFile::fake()->image('v.jpg')]);
        $p = $b->payments()->first();
        $this->actingAs($admin)->get(route('admin.bookings.payments.proof', [$b, $p]))->assertRedirect('https://api.cloudinary.test/proof/' . $p->proof_public_id);
        $this->actingAs($this->user('staff', ['bookings.view']))->get(route('admin.bookings.payments.proof', [$b, $p]))->assertForbidden();
    }

    public function test_payments_still_recorded_on_invoiced_booking_but_only_super_admin_deletes(): void
    {
        $b = $this->booking();
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $b), ['issue_date' => today()->toDateString(), 'tax_rate' => 0])->assertSessionHas('success');
        $this->assertTrue($b->fresh()->isInvoiced());

        $staff = $this->user('staff', ['bookings.view', 'bookings.payment_record', 'bookings.payment_delete']);
        $this->pay($staff, $b, ['method' => 'other', 'amount' => 200, 'details' => ['reference' => 'X', 'note' => 'Company paid'], 'proof' => UploadedFile::fake()->image('o.jpg')])->assertSessionHas('success');
        $this->assertSame('paid', $b->fresh()->payment_status);
        $this->actingAs($staff)->delete(route('admin.bookings.payments.destroy', [$b, $b->payments()->first()]))->assertSessionHas('error');
        $this->assertSame(1, $b->payments()->count());
    }

    // ── Normalisée ──────────────────────────────────────────────────────────

    public function test_send_to_normalisee_records_unique_number_and_locks(): void
    {
        $admin = $this->admin();
        $b = $this->paid($this->booking());
        $this->actingAs($admin)->post(route('admin.invoices.booking-normalisee', $b), ['normalisee_number' => 'DGI-001', 'normalisee_date' => today()->toDateString(), 'amount' => 232])
            ->assertRedirect()->assertSessionHas('success');
        $inv = $b->fresh()->invoice;
        $this->assertSame('normalisee', $inv->type);
        $this->assertNull($inv->number);
        $this->assertEquals(232, (float) $inv->total);
        $this->assertEquals(32, (float) $inv->tax);
        $this->assertTrue($b->fresh()->isInvoiced());
        $this->assertEquals(232, $b->fresh()->amountDue());

        // The same number can't go on another booking.
        $other = $this->paid($this->booking());
        $this->actingAs($admin)->post(route('admin.invoices.booking-normalisee', $other), ['normalisee_number' => 'DGI-001', 'normalisee_date' => today()->toDateString(), 'amount' => 200])
            ->assertSessionHasErrorsIn('normalisee', ['normalisee_number']);
        $this->assertFalse($other->fresh()->isInvoiced());

        // Generating our own invoice upgrades the same row and keeps the number.
        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $b), ['issue_date' => today()->toDateString(), 'tax_rate' => 16])->assertSessionHas('success');
        $this->assertSame(1, Invoice::where('booking_id', $b->id)->count());
        $inv->refresh();
        $this->assertSame('internal', $inv->type);
        $this->assertStringStartsWith('INV-', $inv->number);
        $this->assertSame('DGI-001', $inv->normalisee_number);
    }

    public function test_normalisee_needs_a_recorded_payment(): void
    {
        $admin = $this->admin();
        $b = $this->booking();
        $send = ['normalisee_number' => 'NP-1', 'normalisee_date' => today()->toDateString(), 'amount' => 200];

        // No payment: the page hides the button and every way of recording a number refuses.
        $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertOk()->assertDontSee('data-open-dgi="booking-' . $b->id . '"', false)->assertSee('record a payment first');
        $this->actingAs($admin)->post(route('admin.invoices.booking-normalisee', $b), $send)->assertSessionHas('error', fn ($m) => str_contains($m, 'payment'));
        $this->assertNull($b->fresh()->invoice);
        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $b), ['issue_date' => today()->toDateString(), 'tax_rate' => 0, 'normalisee_number' => 'NP-1', 'normalisee_date' => today()->toDateString()])
            ->assertSessionHasErrors('normalisee_number');
        $this->assertNull($b->fresh()->invoice);

        // An invoice without a number can't get one either, until a payment is recorded.
        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $b), ['issue_date' => today()->toDateString(), 'tax_rate' => 0])->assertSessionHas('success');
        $inv = $b->fresh()->invoice;
        $this->actingAs($admin)->patch(route('admin.invoices.normalisee', $inv), ['normalisee_number' => 'NP-1', 'normalisee_date' => today()->toDateString()])->assertSessionHas('error');
        $this->assertNull($inv->fresh()->normalisee_number);

        $this->paid($b);
        $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertSee('data-open-dgi="invoice-' . $inv->id . '"', false);
        $this->actingAs($admin)->patch(route('admin.invoices.normalisee', $inv), ['normalisee_number' => 'NP-1', 'normalisee_date' => today()->toDateString()])->assertSessionHas('success');
        $this->assertSame('NP-1', $inv->fresh()->normalisee_number);
    }

    public function test_collated_normalisee_needs_a_paid_stay(): void
    {
        $admin = $this->admin();
        $co = $this->company('collate');
        $month = today()->subMonthNoOverflow();
        $b = $this->booking(['company_id' => $co->id, 'check_in' => $month->copy()->day(3), 'check_out' => $month->copy()->day(5), 'collate_queued_at' => now()]);
        $params = ['company_id' => $co->id, 'from' => $month->format('Y-m'), 'to' => $month->format('Y-m'), 'mode' => 'B', 'booking_ids' => [$b->id], 'issue_date' => today()->toDateString()];

        $this->actingAs($admin)->post(route('admin.invoices.collate'), $params + ['normalisee_number' => 'COL-9', 'normalisee_date' => today()->toDateString()])->assertSessionHasErrors('normalisee_number');
        $this->assertSame(0, Invoice::where('company_id', $co->id)->count());

        $this->actingAs($admin)->post(route('admin.invoices.collate'), $params)->assertSessionHas('success');
        $inv = Invoice::where('company_id', $co->id)->firstOrFail();
        $this->actingAs($admin)->patch(route('admin.invoices.normalisee', $inv), ['normalisee_number' => 'COL-9', 'normalisee_date' => today()->toDateString()])->assertSessionHas('error');
        $this->paid($b);
        $this->actingAs($admin)->patch(route('admin.invoices.normalisee', $inv->fresh()), ['normalisee_number' => 'COL-9', 'normalisee_date' => today()->toDateString()])->assertSessionHas('success');
    }

    public function test_amending_a_number_needs_permission(): void
    {
        $b = $this->paid($this->booking());
        $this->actingAs($this->admin())->post(route('admin.bookings.invoice.store', $b), ['issue_date' => today()->toDateString(), 'tax_rate' => 0]);
        $inv = $b->fresh()->invoice;

        $staff = $this->user('staff', ['invoices.view', 'invoices.normalisee']);
        $this->actingAs($staff)->patch(route('admin.invoices.normalisee', $inv), ['normalisee_number' => 'N-1', 'normalisee_date' => today()->toDateString()])->assertSessionHas('success');
        $this->assertSame('N-1', $inv->fresh()->normalisee_number);
        $this->actingAs($staff)->patch(route('admin.invoices.normalisee', $inv), ['normalisee_number' => 'N-2', 'normalisee_date' => today()->toDateString()])->assertSessionHas('error');
        $this->assertSame('N-1', $inv->fresh()->normalisee_number);

        $amender = $this->user('staff', ['invoices.view', 'invoices.normalisee', 'invoices.normalisee_amend']);
        $this->actingAs($amender)->patch(route('admin.invoices.normalisee', $inv), ['normalisee_number' => 'N-2', 'normalisee_date' => today()->toDateString()])->assertSessionHas('success');
        $this->assertSame('N-2', $inv->fresh()->normalisee_number);

        $this->actingAs($this->user('staff', ['invoices.view']))->patch(route('admin.invoices.normalisee', $inv), ['normalisee_number' => 'N-3', 'normalisee_date' => today()->toDateString()])->assertForbidden();
    }

    public function test_deleted_invoice_number_can_be_reused(): void
    {
        $admin = $this->admin();
        $b = $this->paid($this->booking());
        $this->actingAs($admin)->post(route('admin.invoices.booking-normalisee', $b), ['normalisee_number' => 'R-1', 'normalisee_date' => today()->toDateString(), 'amount' => 200]);
        $this->actingAs($admin)->delete(route('admin.bookings.invoice.destroy', $b))->assertSessionHas('success');
        $this->assertFalse($b->fresh()->isInvoiced());
        $this->actingAs($admin)->post(route('admin.invoices.booking-normalisee', $b), ['normalisee_number' => 'R-1', 'normalisee_date' => today()->toDateString(), 'amount' => 200])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'deleted invoice'));
    }

    // ── Companies and collation ─────────────────────────────────────────────

    public function test_collate_only_company_queues_instead_of_individual_invoice(): void
    {
        $admin = $this->admin();
        $co = $this->company('collate');
        $b = $this->booking(['company_id' => $co->id]);

        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $b), ['issue_date' => today()->toDateString()])->assertSessionHas('error');
        $this->actingAs($admin)->post(route('admin.invoices.booking-normalisee', $b), ['normalisee_number' => 'Q1', 'normalisee_date' => today()->toDateString(), 'amount' => 200])->assertSessionHas('error');
        $this->actingAs($admin)->post(route('admin.bookings.queue', $b))->assertSessionHas('success');
        $this->assertNotNull($b->fresh()->collate_queued_at);

        $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertOk()->assertSee('In collation queue');
    }

    public function test_collate_mode_b_takes_queued_stays_and_can_be_undone(): void
    {
        $admin = $this->admin();
        $co = $this->company('collate');
        $month = today()->subMonthNoOverflow();
        $q1 = $this->paid($this->booking(['company_id' => $co->id, 'check_in' => $month->copy()->day(3), 'check_out' => $month->copy()->day(5), 'collate_queued_at' => now()]));
        $q2 = $this->booking(['company_id' => $co->id, 'check_in' => $month->copy()->day(10), 'check_out' => $month->copy()->day(12), 'collate_queued_at' => now(), 'discount_amount' => 20, 'total_amount' => 180]);
        $notQueued = $this->booking(['company_id' => $co->id, 'check_in' => $month->copy()->day(14), 'check_out' => $month->copy()->day(16)]);

        $this->assertSame('overdue', $co->collationStatus(today()->startOfMonth()->day(20))['state']);

        $params = ['company_id' => $co->id, 'from' => $month->format('Y-m'), 'to' => $month->format('Y-m'), 'mode' => 'B'];
        $json = $this->actingAs($admin)->getJson(route('admin.invoices.collate-preview', $params))->assertOk()->json();
        $this->assertEqualsCanonicalizing([$q1->id, $q2->id], array_column($json['lines'], 'id'));
        $this->assertEquals(380, $json['totals']['total']);
        $this->assertSame(1, $json['not_queued']);

        $this->actingAs($admin)->post(route('admin.invoices.collate'), $params + ['booking_ids' => [$q1->id, $q2->id], 'issue_date' => today()->toDateString(), 'normalisee_number' => 'COL-1', 'normalisee_date' => today()->toDateString()])
            ->assertRedirect()->assertSessionHas('success');
        $inv = Invoice::where('type', 'collated')->where('company_id', $co->id)->firstOrFail();
        $this->assertEquals(380, (float) $inv->total);
        $this->assertEquals(20, (float) $inv->discount);
        $this->assertSame('COL-1', $inv->normalisee_number);
        $this->assertSame('test/invoices/' . $inv->number, $inv->fresh()->pdf_public_id);
        $this->assertTrue($q1->fresh()->isInvoiced());
        $this->assertNull($q1->fresh()->collate_queued_at);
        $this->assertFalse($notQueued->fresh()->isInvoiced());
        $this->assertSame($month->copy()->endOfMonth()->toDateString(), $co->fresh()->last_collated_until->toDateString());
        $this->assertEquals(180, $q2->fresh()->amountDue());

        // Locked stays can't be changed.
        $this->actingAs($admin)->patch(route('admin.bookings.price', $q1), ['price_per_night' => 50])->assertSessionHasErrors('invoice');

        // A stay is never on two collated invoices.
        $this->actingAs($admin)->post(route('admin.invoices.collate'), array_merge($params, ['mode' => 'A']) + ['booking_ids' => [$q1->id], 'issue_date' => today()->toDateString()])
            ->assertSessionHasErrors('booking_ids');

        $this->actingAs($admin)->get(route('admin.invoices.show', $inv))->assertOk()->assertSee($q2->booking_reference)->assertSee('COL-1');

        // With payments recorded on its stays the invoice can't be deleted by staff: the payments must be removed first.
        $staff = $this->user('staff', ['invoices.view', 'invoices.delete']);
        $this->actingAs($staff)->delete(route('admin.invoices.destroy', $inv))->assertSessionHas('error');
        $this->assertTrue($q1->fresh()->isInvoiced());

        // A super admin may: a booking's payment is not recorded against the invoice, so it stays as it was.
        $this->actingAs($admin)->delete(route('admin.invoices.destroy', $inv))->assertSessionHas('success');
        $this->assertSame(1, \App\Models\BookingPayment::whereIn('booking_id', [$q1->id, $q2->id])->count());
        $this->assertFalse($q1->fresh()->isInvoiced());
        $this->assertNotNull($q1->fresh()->collate_queued_at);
        $this->assertNull($co->fresh()->last_collated_until);
    }

    public function test_super_admin_deletes_a_collated_invoice_and_booking_payments_before_and_after_it_are_left_as_they_were(): void
    {
        $admin = $this->admin();
        $co = $this->company('collate');
        $month = today()->subMonthNoOverflow();
        $q1 = $this->paid($this->booking(['company_id' => $co->id, 'check_in' => $month->copy()->day(3), 'check_out' => $month->copy()->day(5), 'collate_queued_at' => now()]));
        $params = ['company_id' => $co->id, 'from' => $month->format('Y-m'), 'to' => $month->format('Y-m'), 'mode' => 'B'];
        $this->actingAs($admin)->post(route('admin.invoices.collate'), $params + ['booking_ids' => [$q1->id], 'issue_date' => today()->toDateString()])->assertSessionHas('success');
        $inv = Invoice::where('type', 'collated')->where('company_id', $co->id)->firstOrFail();
        $this->paid($q1, 25);   // a second payment, received after the invoice: a booking's money cannot be booked against an invoice
        $this->assertTrue($inv->fresh()->hasPayments());

        $this->actingAs($admin)->delete(route('admin.invoices.destroy', $inv))->assertSessionHas('success', fn ($m) => str_contains($m, 'stays on the guests as it was'));
        $this->assertSoftDeleted('invoices', ['id' => $inv->id]);
        $this->assertFalse($q1->fresh()->isInvoiced());
        $this->assertSame(2, BookingPayment::where('booking_id', $q1->id)->count(), 'both payments are untouched');
    }

    public function test_collate_mode_a_includes_individually_invoiced_stays(): void
    {
        $admin = $this->admin();
        $co = $this->company('collate_individual');
        $month = today()->subMonthNoOverflow();
        $own = $this->booking(['company_id' => $co->id, 'check_in' => $month->copy()->day(3), 'check_out' => $month->copy()->day(5)]);
        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $own), ['issue_date' => today()->toDateString(), 'tax_rate' => 10])->assertSessionHas('success');
        $plain = $this->booking(['company_id' => $co->id, 'check_in' => $month->copy()->day(8), 'check_out' => $month->copy()->day(10)]);

        $params = ['company_id' => $co->id, 'from' => $month->format('Y-m'), 'to' => $month->format('Y-m'), 'mode' => 'A'];
        $json = $this->actingAs($admin)->getJson(route('admin.invoices.collate-preview', $params))->json();
        $this->assertCount(2, $json['lines']);
        $line = collect($json['lines'])->firstWhere('id', $own->id);
        $this->assertNotNull($line['own']);
        $this->assertEquals(220, $line['total']);

        $this->actingAs($admin)->post(route('admin.invoices.collate'), $params + ['booking_ids' => [$own->id, $plain->id], 'issue_date' => today()->toDateString()])->assertSessionHas('success');
        // Its own invoice still decides what the guest owes.
        $this->assertEquals(220, $own->fresh()->amountDue());
        $this->assertSame('internal', $own->fresh()->lockingInvoice()->type);
    }

    public function test_company_crud_and_booking_link(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.companies.store'), ['name' => 'Gecamines', 'invoice_type' => 'collate', 'collate_day' => 7, 'is_active' => 1, 'last_collated_until' => today()->subMonthsNoOverflow(2)->format('Y-m')])
            ->assertRedirect();
        $co = Company::where('name', 'Gecamines')->firstOrFail();
        $this->assertSame(7, $co->collate_day);
        $this->assertSame(today()->subMonthsNoOverflow(2)->endOfMonth()->toDateString(), $co->last_collated_until->toDateString());
        $this->actingAs($admin)->post(route('admin.companies.store'), ['name' => 'gecamines', 'invoice_type' => 'individual'])->assertSessionHasErrors('name');

        $this->actingAs($admin)->get(route('admin.companies.index'))->assertOk()->assertSee('Gecamines');
        $this->actingAs($admin)->get(route('admin.companies.edit', $co))->assertOk()->assertSee('Insights');
        $this->actingAs($admin)->getJson(route('admin.companies.search', ['q' => 'Geca', 'collating' => 1]))->assertOk()->assertJsonPath('results.0.id', $co->id);

        $b = $this->booking(['status' => 'confirmed']);
        $this->actingAs($admin)->patch(route('admin.bookings.company', $b), ['company_id' => $co->id])->assertSessionHas('success');
        $this->assertSame($co->id, $b->fresh()->company_id);

        $staff = $this->user('staff', ['companies.view']);
        $this->actingAs($staff)->get(route('admin.companies.index'))->assertOk();
        $this->actingAs($staff)->post(route('admin.companies.store'), ['name' => 'X', 'invoice_type' => 'individual'])->assertForbidden();
        $this->actingAs($this->user('staff', ['bookings.view']))->getJson(route('admin.companies.search'))->assertForbidden();
    }

    public function test_bookings_list_shows_and_filters_by_company(): void
    {
        $admin = $this->admin();
        $co = $this->company('collate_individual', ['name' => 'Monusco Logistics']);
        $with = $this->booking(['company_id' => $co->id, 'guest_first_name' => 'Withco']);
        $without = $this->booking(['guest_first_name' => 'Noco']);

        $this->actingAs($admin)->get(route('admin.bookings.index'))->assertOk()->assertSee('Monusco Logistics')->assertSee('Any company');
        $this->actingAs($admin)->get(route('admin.bookings.index', ['company' => $co->id]))->assertOk()
            ->assertSee($with->booking_reference)->assertDontSee($without->booking_reference);

        $csv = $this->actingAs($admin)->get(route('admin.bookings.export', ['company' => $co->id]))->assertOk()->streamedContent();
        $this->assertStringContainsString('Company', $csv);
        $this->assertStringContainsString('Monusco Logistics', $csv);
        $this->assertStringNotContainsString($without->booking_reference, $csv);
    }

    public function test_invoice_list_shows_tax_and_totals(): void
    {
        $admin = $this->admin();
        Invoice::query()->delete();
        $a = $this->booking();
        $b = $this->booking();
        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $a), ['issue_date' => today()->toDateString(), 'tax_rate' => 16])->assertSessionHas('success');
        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $b), ['issue_date' => today()->toDateString(), 'tax_rate' => 10])->assertSessionHas('success');
        $this->assertEquals(52, (float) Invoice::sum('tax'));

        $label = Setting::vatLabel();
        $this->actingAs($admin)->get(route('admin.invoices.index'))->assertOk()
            ->assertSee('<th class="num">' . $label . '</th>', false)
            ->assertSee('16%')->assertSee('2 invoices')
            ->assertSeeInOrder(['Total', '$ 52.00', '$ 452.00'], false);

        $this->actingAs($admin)->get(route('admin.invoices.index', ['search' => $a->booking_reference]))->assertOk()
            ->assertSee('1 invoice matching the filters')->assertSeeInOrder(['$ 32.00', '$ 232.00']);

        $csv = $this->actingAs($admin)->get(route('admin.invoices.export'))->streamedContent();
        $this->assertStringContainsString($label . ' rate', $csv);
        $this->assertStringContainsString(',32.00,232.00,', $csv);
    }

    // ── Pages ───────────────────────────────────────────────────────────────

    public function test_pages_render(): void
    {
        $admin = $this->admin();
        $co = $this->company('collate');
        $b = $this->booking(['company_id' => $co->id, 'check_in' => today()->subMonthNoOverflow()->day(2), 'check_out' => today()->subMonthNoOverflow()->day(4)]);
        $this->pay($admin, $b, ['method' => 'cash', 'amount' => 50, 'details' => ['voucher_number' => 'V-7'], 'proof' => UploadedFile::fake()->image('v.jpg')]);
        $c = $this->booking();
        $this->actingAs($admin)->post(route('admin.bookings.invoice.store', $c), ['issue_date' => today()->toDateString(), 'tax_rate' => 0]);

        $this->actingAs($admin)->get(route('admin.bookings.show', $b))->assertOk()->assertSee('V-7')->assertSee('Record payment')->assertSee('Add to queue');
        $this->actingAs($admin)->get(route('admin.bookings.show', $c))->assertOk()->assertSee('Send to Normalisée');
        $this->actingAs($admin)->get(route('admin.invoices.index'))->assertOk()->assertSee($c->fresh()->invoice->number)->assertSee('collated invoice');
        $this->actingAs($admin)->get(route('admin.invoices.index', ['view' => 'missing', 'method' => 'cash', 'search' => 'INV']))->assertOk();
        $this->actingAs($admin)->get(route('admin.invoices.index', ['view' => 'waiting']))->assertOk()->assertSee($b->booking_reference);
        $this->actingAs($admin)->get(route('admin.invoices.export'))->assertOk();
        $this->actingAs($admin)->get(route('admin.invoices.index', ['collate' => $co->id]))->assertOk();
        $this->actingAs($admin)->get(route('admin.bookings.create'))->assertOk()->assertSee('Search companies');
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee('Rawbank');

        $staff = $this->user('staff', ['bookings.view']);
        $this->actingAs($staff)->get(route('admin.invoices.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.bookings.show', $b))->assertOk()->assertDontSee('Record payment');
    }

    public function test_settings_save_banks(): void
    {
        $this->actingAs($this->admin())->post(route('admin.settings.update'), [
            'payment_settings_present' => 1,
            'payment_banks' => [['name' => 'Equity BCDC', 'account_number' => '99'], ['name' => ''], ['name' => 'equity bcdc', 'account_number' => '99']],
            'normalisee_url' => 'https://edef.dgirdc.cd/esfe/pos',
        ])->assertSessionHas('success');
        $this->assertSame(['Equity BCDC'], array_column(BookingPayment::banks(), 'name'));
    }
}
