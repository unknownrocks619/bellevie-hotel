<?php

namespace Tests\Feature\Companies;

use App\Models\Company;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** The one-off data migration that puts every company on "Collated and individual". */
class CompanyInvoicingMigrationTest extends TestCase
{
    use DatabaseTransactions;

    private function migration(): object
    {
        return require database_path('migrations/2026_12_26_000001_set_all_companies_to_collated_and_individual.php');
    }

    private function company(string $type, ?int $day = null, bool $deleted = false): Company
    {
        $c = Company::create(['name' => 'Co ' . uniqid(), 'invoice_type' => $type, 'collate_day' => $day]);
        if ($deleted) {
            $c->delete();
        }

        return $c;
    }

    private function now(Company $c): array
    {
        $fresh = Company::withTrashed()->findOrFail($c->id);

        return [$fresh->invoice_type, $fresh->collate_day];
    }

    public function test_every_company_becomes_collated_and_individual_with_a_due_day(): void
    {
        $individual = $this->company('individual');
        $collate = $this->company('collate', 12);
        $both = $this->company('collate_individual', 20);
        $deleted = $this->company('individual', null, true);

        $this->migration()->up();

        $this->assertSame(['collate_individual', Company::DEFAULT_COLLATE_DAY], $this->now($individual));
        $this->assertSame(['collate_individual', 12], $this->now($collate));
        $this->assertSame(['collate_individual', 20], $this->now($both));
        $this->assertSame(['collate_individual', Company::DEFAULT_COLLATE_DAY], $this->now($deleted));
    }

    public function test_rolling_back_puts_the_old_choices_back_except_where_staff_changed_them_since(): void
    {
        $individual = $this->company('individual');
        $collate = $this->company('collate', 12);
        $changedLater = $this->company('individual');

        $this->migration()->up();
        $changedLater->refresh()->update(['invoice_type' => 'collate']);
        $this->migration()->down();

        $this->assertSame(['individual', null], $this->now($individual));
        $this->assertSame(['collate', 12], $this->now($collate));
        $this->assertSame(['collate', Company::DEFAULT_COLLATE_DAY], $this->now($changedLater));
    }
}
