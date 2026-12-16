<?php

namespace Tests\Feature\Invoices;

use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Settings → Invoices: the prefix, the format, yearly or running numbers and the old system's last number. */
class InvoiceNumberingTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow('2026-12-16 10:00:00');
        DB::table('invoices')->delete();   // inside the test's transaction: every test starts with no invoices
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function settings(array $s): void
    {
        foreach ($s as $key => $value) {
            Setting::set('invoice_' . $key, (string) $value, 'invoices');
        }
    }

    private function issue(string $date = '2026-12-16', array $more = []): Invoice
    {
        return Invoice::create($more + ['type' => 'stay', 'issue_date' => $date, 'items' => [], 'subtotal' => 100, 'total' => 100, 'discount' => 0,
            'service_charge' => 0, 'service_charge_rate' => 0, 'tax' => 0, 'tax_rate' => 0]);
    }

    public function test_nothing_set_keeps_the_numbers_as_they_were(): void
    {
        $this->assertSame('INV-2026-0001', $this->issue()->number);
        $this->assertSame('INV-2026-0002', $this->issue()->number);
    }

    public function test_the_prefix_and_each_format_shape_the_number(): void
    {
        $this->settings(['prefix' => 'BLV', 'last_number' => 35, 'last_number_year' => 2026]);
        $expect = [
            'year-number'  => 'BLV-2026-0036',
            'short-number' => 'BLV-26-0037',
            'number-short' => 'BLV-0038/26',
            'number-year'  => 'BLV-0039/2026',
            'slashes'      => 'BLV/2026/0040',
        ];
        foreach ($expect as $format => $number) {
            $this->settings(['format' => $format]);
            $this->assertSame($number, $this->issue()->number);
        }

        $this->settings(['include_year' => 0, 'digits' => 5]);
        $this->assertSame('BLV-00041', $this->issue()->number);
    }

    public function test_yearly_numbers_start_again_and_running_numbers_carry_on_after_the_old_systems_last_one(): void
    {
        $this->settings(['last_number' => 35, 'last_number_year' => 2026]);
        $this->assertSame('INV-2026-0036', $this->issue()->number);
        $this->assertSame('INV-2026-0037', $this->issue()->number);
        $this->assertSame('INV-2027-0001', $this->issue('2027-01-02')->number);   // the year comes from the invoice date

        $this->settings(['numbering' => 'continuous']);
        $this->assertSame('INV-2027-0038', $this->issue('2027-01-03')->number);
        $this->assertSame('INV-2028-0039', $this->issue('2028-01-01')->number);
    }

    public function test_running_numbers_start_after_the_old_systems_last_one_even_in_a_later_year(): void
    {
        $this->settings(['numbering' => 'continuous', 'last_number' => 35, 'last_number_year' => 2026]);
        $this->assertSame('INV-2027-0036', $this->issue('2027-03-01')->number);
    }

    public function test_without_the_year_a_number_repeats_next_year_but_never_within_one(): void
    {
        $this->settings(['include_year' => 0]);
        $first = $this->issue();
        $this->assertSame('INV-0001', $first->number);
        $this->assertSame('INV-0002', $this->issue()->number);
        $this->assertSame('INV-0001', $this->issue('2027-01-02')->number);

        $this->expectException(UniqueConstraintViolationException::class);   // the database itself refuses a second one in 2026
        DB::table('invoices')->insert(['type' => 'stay', 'number' => 'INV-0001', 'number_year' => 2026, 'issue_date' => '2026-12-16', 'items' => '[]',
            'subtotal' => 1, 'total' => 1, 'discount' => 0, 'service_charge' => 0, 'service_charge_rate' => 0, 'tax' => 0, 'tax_rate' => 0]);
    }

    public function test_changing_the_prefix_does_not_restart_and_a_deleted_number_is_not_used_again(): void
    {
        $this->issue();
        $this->issue()->delete();
        $this->settings(['prefix' => 'FAC']);
        $this->assertSame('FAC-2026-0003', $this->issue()->number);

        $this->settings(['last_number' => 1, 'last_number_year' => 2026]);   // lower than what is already used: ignored
        $this->assertSame('FAC-2026-0004', $this->issue()->number);
    }

    public function test_a_normalisee_record_takes_a_number_only_when_it_becomes_our_invoice(): void
    {
        $record = $this->issue('2026-12-16', ['type' => 'normalisee', 'normalisee_number' => 'DGI-' . uniqid()]);
        $this->assertNull($record->number);

        $record->forceFill(['type' => 'internal'])->save();
        $this->assertSame('INV-2026-0001', $record->refresh()->number);
        $this->assertSame('INV-2026-0002', $this->issue()->number);
    }

    public function test_a_slash_in_the_number_never_reaches_a_file_name(): void
    {
        $this->settings(['format' => 'number-short']);
        $this->assertSame('INV-0001-26.pdf', $this->issue()->pdfFilename());
    }

    private function admin(): User
    {
        return User::create(['name' => 'A', 'email' => uniqid('nr') . '@example.test', 'password' => bcrypt('x'), 'role' => 'super_admin', 'is_active' => true]);
    }

    public function test_the_settings_tab_saves_and_remembers_the_year_of_the_last_number(): void
    {
        $u = $this->admin();
        $act = fn () => $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
        $this->issue();

        $post = ['invoice_settings_present' => 1, 'invoice_prefix' => 'FAC-', 'invoice_numbering' => 'continuous', 'invoice_include_year' => 1,
            'invoice_format' => 'number-short', 'invoice_digits' => 4, 'invoice_last_number' => 35];
        $act()->post(route('admin.settings.update'), $post)->assertSessionHasNoErrors();
        $this->assertSame(['FAC', 'continuous', '1', 'number-short', '4', '35', '2026'], array_map(fn ($k) => (string) Setting::get('invoice_' . $k),
            ['prefix', 'numbering', 'include_year', 'format', 'digits', 'last_number', 'last_number_year']));
        $this->assertSame('FAC-0036/26', $this->issue()->number);

        Carbon::setTestNow('2027-02-01');
        $act()->post(route('admin.settings.update'), $post);   // saved again, number unchanged: still the 2026 figure
        $this->assertSame('2026', (string) Setting::get('invoice_last_number_year'));

        $page = $act()->get(route('admin.settings.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-bs-target="#invoices"', $page);
        $this->assertStringContainsString('name="invoice_prefix"', $page);

        $act()->post(route('admin.settings.update'), ['invoice_prefix' => 'bad prefix!', 'invoice_format' => 'nonsense', 'invoice_digits' => 12] + $post)
            ->assertSessionHasErrors(['invoice_prefix', 'invoice_format', 'invoice_digits']);
    }

    private function renumber(Invoice $invoice, string $number, ?User $u = null)
    {
        $u ??= $this->admin();

        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->from(route('admin.invoices.index'))
            ->patch(route('admin.invoices.number', $invoice), ['number' => $number]);
    }

    public function test_a_super_admin_can_change_a_number_and_the_count_follows_it(): void
    {
        $first = $this->issue();
        $second = $this->issue();

        $this->renumber($second, 'INV-2026-0036')->assertSessionHasNoErrors();
        $this->assertSame('INV-2026-0036', $second->refresh()->number);
        $this->assertSame('INV-2026-0037', $this->issue()->number);

        // a number written another way (the old system's) doesn't move the count, and doesn't free the old one
        $this->renumber($first, 'OLD/2019/88')->assertSessionHasNoErrors();
        $this->assertSame('OLD/2019/88', $first->refresh()->number);
        $this->assertSame('INV-2026-0038', $this->issue()->number);
    }

    public function test_a_changed_number_must_be_free_within_its_year(): void
    {
        $taken = $this->issue();
        $deleted = $this->issue();
        $deleted->delete();
        $invoice = $this->issue();
        $nextYear = $this->issue('2027-01-05');

        foreach ([$taken->number, $deleted->number, 'bad<number>', ''] as $number) {
            $this->renumber($invoice, $number)->assertSessionHasErrors('number');
        }
        $this->assertSame('INV-2026-0003', $invoice->refresh()->number);
        $this->renumber($nextYear, $taken->number)->assertSessionHasNoErrors();   // another year
        $this->renumber($invoice, $invoice->number)->assertSessionHasNoErrors();   // unchanged
    }

    public function test_only_a_super_admin_can_change_a_number_and_the_pdf_copy_is_made_again(): void
    {
        $fake = new class extends \App\Services\InvoicePdf {
            public array $stored = [];

            public function store(Invoice $invoice): bool
            {
                $this->stored[] = $invoice->number;

                return true;
            }
        };
        $this->app->instance(\App\Services\InvoicePdf::class, $fake);
        $invoice = $this->issue();
        Invoice::whereKey($invoice->id)->update(['pdf_public_id' => 'old-copy']);
        $staff = User::create(['name' => 'S', 'email' => uniqid('nr') . '@example.test', 'password' => bcrypt('x'), 'role' => 'staff', 'is_active' => true,
            'permissions' => ['invoices.view', 'invoices.delete', 'invoices.print', 'invoices.normalisee']]);

        $this->renumber($invoice, 'FAC-9', $staff)->assertForbidden();
        $this->assertSame('INV-2026-0001', $invoice->refresh()->number);
        $page = $this->actingAs($staff)->withSession([TwoFactor::SESSION => $staff->id])->get(route('admin.invoices.index'))->getContent();
        $this->assertStringNotContainsString('data-renumber data-action', $page);

        $admin = $this->admin();
        $page = $this->actingAs($admin)->withSession([TwoFactor::SESSION => $admin->id])->get(route('admin.invoices.index'))->getContent();
        $this->assertStringContainsString('data-action="' . route('admin.invoices.number', $invoice) . '" data-number="INV-2026-0001"', $page);

        $this->renumber($invoice->refresh(), 'FAC-9', $admin);
        $this->assertSame(['FAC-9'], $fake->stored);
    }
}
