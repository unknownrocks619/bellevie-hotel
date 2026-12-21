<?php

namespace Tests\Feature\Sheet;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Payment;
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
 * Deleting a collated invoice that has money on its stays. For a super admin only money booked against the invoice itself
 * blocks (remove that first); every other receipt on the guests, before or after the invoice was made, is left as it
 * was. Everyone else keeps the strict rule (any money counted on the invoice blocks).
 */
class InvoiceDeleteWithPaymentsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::fake();
        Setting::set('sheet_inclusive_days', '1');
        Setting::set('tax_rate', '0');
        $this->at('2026-12-14 08:00');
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

    /** The clock of the test: what happens next is recorded at this moment. */
    private function at(string $time): void
    {
        Carbon::setTestNow($time);
    }

    private function admin(): User
    {
        return User::create(['name' => 'Super ' . uniqid(), 'email' => uniqid('di') . '@example.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function company(): Company
    {
        return Company::create(['name' => 'MoP ' . uniqid(), 'invoice_type' => 'collate', 'is_active' => true, 'email' => 'accounts@mop.test', 'contact_name' => 'Joel Kabeya']);
    }

    private function stay(Company $c, string $guest): Stay
    {
        $b = Building::create(['name' => 'BV' . uniqid()]);
        $room = $b->floors()->create(['number' => 1])->rooms()->create(['building_id' => $b->id, 'number' => (string) random_int(100, 999)]);

        return Stay::create(['room_id' => $room->id, 'guest_name' => $guest, 'company_id' => $c->id, 'arrival_date' => '2026-12-01', 'checked_out_on' => '2026-12-04', 'planned_departure' => '2026-12-03', 'rate' => 100, 'status' => 'checked_out']);
    }

    private function receive(User $u, Company $c, Stay $s, float $amount): void
    {
        $this->act($u)->post(route('admin.sheet.companies.payments.store', $c), [
            'method' => 'other', 'amount' => $amount, 'paid_at' => '2026-12-14', 'apply' => [$s->id => $amount],
            'details' => ['reference' => 'R-' . uniqid(), 'note' => 'Cash'], 'proof' => UploadedFile::fake()->image('slip.jpg'),
        ])->assertSessionHasNoErrors();
    }

    private function issue(User $u, Company $c, Stay $s): Invoice
    {
        $this->act($u)->post(route('admin.invoices.collate'), ['company_id' => $c->id, 'stay_ids' => [$s->id], 'issue_date' => '2026-12-14', 'from_statement' => 1])->assertSessionHasNoErrors();

        return Invoice::where('company_id', $c->id)->where('type', 'collated')->latest('id')->firstOrFail();
    }

    public function test_a_super_admin_can_delete_an_invoice_whose_money_was_received_before_it_was_made(): void
    {
        $admin = $this->admin();
        $c = $this->company();
        $ann = $this->stay($c, 'Ann');
        $this->at('2026-12-14 09:00');
        $this->receive($admin, $c, $ann, 100);
        $this->at('2026-12-14 11:00');
        $inv = $this->issue($admin, $c, $ann);
        $this->assertSame('part', $inv->paidSummary()['status'], 'the money counts on the invoice, which is why the old rule refused to delete it');

        $this->at('2026-12-14 12:00');
        $this->act($admin)->delete(route('admin.invoices.destroy', $inv))->assertSessionHas('success', fn ($m) => str_contains($m, '100.00') && str_contains($m, 'stays'));

        $this->assertSoftDeleted('invoices', ['id' => $inv->id]);
        $this->assertSame(0, $ann->fresh()->invoices()->count());
        $this->assertSame(1, Payment::where('company_id', $c->id)->count(), 'the receipt is left as it was');
        $this->assertEquals(100, $ann->fresh()->load('allocations.payment')->paidTotal(today()));
    }

    public function test_money_received_after_the_invoice_but_not_booked_against_it_does_not_block_a_super_admin(): void
    {
        $admin = $this->admin();
        $c = $this->company();
        $ann = $this->stay($c, 'Ann');
        $this->at('2026-12-14 09:00');
        $this->receive($admin, $c, $ann, 40);
        $this->at('2026-12-14 11:00');
        $inv = $this->issue($admin, $c, $ann);
        $this->at('2026-12-14 13:00');
        $this->receive($admin, $c, $ann, 60);   // e.g. a laundry bill added after the invoice: not "against" the invoice

        $this->at('2026-12-14 14:00');
        $this->act($admin)->delete(route('admin.invoices.destroy', $inv))->assertSessionHas('success', fn ($m) => str_contains($m, '100.00') && str_contains($m, 'stays on the guests as it was'));

        $this->assertSoftDeleted('invoices', ['id' => $inv->id]);
        $this->assertSame(2, Payment::where('company_id', $c->id)->count(), 'both receipts are left as they were');
        $this->assertEquals(100, $ann->fresh()->load('allocations.payment')->paidTotal(today()));
    }

    public function test_money_booked_against_the_invoice_itself_blocks_a_super_admin_until_it_is_removed(): void
    {
        $admin = $this->admin();
        $c = $this->company();
        $ann = $this->stay($c, 'Ann');
        $this->at('2026-12-14 09:00');
        $this->receive($admin, $c, $ann, 40);   // received before and not against the invoice: stays whatever happens
        $this->at('2026-12-14 11:00');
        $inv = $this->issue($admin, $c, $ann);
        $this->at('2026-12-14 12:00');
        $this->act($admin)->post(route('admin.sheet.companies.payments.store', $c), [
            'method' => 'other', 'amount' => 60, 'paid_at' => '2026-12-14', 'invoice_id' => $inv->id, 'apply' => [$ann->id => 60],
            'details' => ['reference' => 'R-' . uniqid(), 'note' => 'Settlement'], 'proof' => UploadedFile::fake()->image('slip.jpg'),
        ])->assertSessionHasNoErrors();
        $against = Payment::where('invoice_id', $inv->id)->firstOrFail();

        $this->act($admin)->delete(route('admin.invoices.destroy', $inv))
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Delete those payments first') && str_contains($m, 'Ann') && str_contains($m, '60.00') && !str_contains($m, '40.00'));
        $this->assertNull(Invoice::find($inv->id)->deleted_at);

        $this->act($admin)->delete(route('admin.sheet.companies.payments.destroy', [$c, $against]))->assertSessionHas('success');
        $this->act($admin)->delete(route('admin.invoices.destroy', $inv))->assertSessionHas('success');
        $this->assertSoftDeleted('invoices', ['id' => $inv->id]);
        $this->assertSame(1, Payment::where('company_id', $c->id)->count(), 'the receipt that was not against the invoice is left');
    }

    public function test_the_statement_trash_icon_follows_the_same_rule(): void
    {
        $admin = $this->admin();
        $staff = User::create(['name' => 'Staff ' . uniqid(), 'email' => uniqid('st') . '@example.test', 'password' => bcrypt('x'), 'role' => 'staff', 'permissions' => ['invoices.view', 'invoices.delete'], 'is_active' => true]);
        $c = $this->company();
        $ann = $this->stay($c, 'Ann');
        $ben = $this->stay($c, 'Ben');
        $this->at('2026-12-14 09:00');
        $this->receive($admin, $c, $ann, 100);   // money on a guest, not booked against any invoice
        $this->at('2026-12-14 11:00');
        $plain = $this->issue($admin, $c, $ann);
        $against = $this->issue($admin, $c, $ben);
        $this->act($admin)->post(route('admin.sheet.companies.payments.store', $c), [
            'method' => 'other', 'amount' => 30, 'paid_at' => '2026-12-14', 'invoice_id' => $against->id, 'apply' => [$ben->id => 30],
            'details' => ['reference' => 'R-' . uniqid(), 'note' => 'Settlement'], 'proof' => UploadedFile::fake()->image('slip.jpg'),
        ])->assertSessionHasNoErrors();

        $this->assertSame('part', $plain->fresh()->paidSummary()['status'], 'the Paid column does count the guest\'s money on it');
        $this->assertFalse($plain->fresh()->deleteBlockedByPayments($admin));
        $this->assertTrue($plain->fresh()->deleteBlockedByPayments($staff));
        $this->assertTrue($against->fresh()->deleteBlockedByPayments($admin));

        $page = $this->act($admin)->get(route('admin.sheet.companies.show', $c) . '?status=all')->assertOk();
        $page->assertSee('Delete ' . $plain->number . '?', false)->assertDontSee('data-inv-del-blocked="' . $plain->displayNumber() . '"', false);
        $page->assertSee('data-inv-del-blocked="' . $against->displayNumber() . '"', false);
    }

    public function test_staff_who_are_not_super_admin_keep_the_strict_rule(): void
    {
        $admin = $this->admin();
        $staff = User::create(['name' => 'Staff ' . uniqid(), 'email' => uniqid('st') . '@example.test', 'password' => bcrypt('x'), 'role' => 'staff', 'permissions' => ['invoices.view', 'invoices.delete'], 'is_active' => true]);
        $c = $this->company();
        $ann = $this->stay($c, 'Ann');
        $this->at('2026-12-14 09:00');
        $this->receive($admin, $c, $ann, 100);
        $this->at('2026-12-14 11:00');
        $inv = $this->issue($admin, $c, $ann);

        $this->at('2026-12-14 12:00');
        $this->act($staff)->delete(route('admin.invoices.destroy', $inv))->assertSessionHas('error', fn ($m) => str_contains($m, 'Delete those payments first'));
        $this->assertNull(Invoice::find($inv->id)->deleted_at);
    }

    public function test_an_invoice_without_any_money_is_deleted_as_before(): void
    {
        $admin = $this->admin();
        $c = $this->company();
        $ann = $this->stay($c, 'Ann');
        $inv = $this->issue($admin, $c, $ann);

        $this->act($admin)->delete(route('admin.invoices.destroy', $inv))->assertSessionHas('success', fn ($m) => !str_contains($m, 'received before'));
        $this->assertSoftDeleted('invoices', ['id' => $inv->id]);
    }
}
