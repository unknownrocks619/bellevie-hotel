<?php

namespace Tests\Feature\Leads;

use App\Models\Company;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The lead's Organization is typed freely or picked from the companies list; either way it is saved as text. */
class LeadOrganizationPickerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(string $role, array $permissions = []): User
    {
        return User::create([
            'name' => 'U ' . uniqid(), 'email' => uniqid('op') . '@example.test', 'password' => bcrypt('password'),
            'role' => $role, 'permissions' => $permissions, 'is_active' => true,
        ]);
    }

    private function payload(array $extra = []): array
    {
        return $extra + ['contact_name' => 'Asha Rai', 'email' => 'asha@example.test', 'enquiry_type' => 'conference', 'source' => 'phone', 'status' => 'new', 'priority' => 'warm'];
    }

    public function test_search_by_name_returns_names_as_values(): void
    {
        $zephyr = Company::create(['name' => 'Zephyr Mining SARL', 'city' => 'Kinshasa', 'contact_name' => 'Mr Tshibangu', 'invoice_type' => 'individual', 'collate_day' => 5, 'is_active' => true]);
        Company::create(['name' => 'Zephyr Dormant', 'invoice_type' => 'individual', 'collate_day' => 5, 'is_active' => false]);
        $staff = $this->user('staff', ['leads.view', 'leads.create']);

        $r = $this->actingAs($staff)->getJson(route('admin.companies.search', ['names' => 1, 'q' => 'zephyr']))->assertOk();
        // The name is the value (typed and picked names are saved alike); company_id links the lead, organization_type is copied onto
        // it (null when the company has none), hint is the second line.
        $this->assertSame([['id' => 'Zephyr Mining SARL', 'text' => 'Zephyr Mining SARL', 'company_id' => $zephyr->id, 'organization_type' => null, 'hint' => 'Kinshasa · Mr Tshibangu']], $r->json('results'));
    }

    public function test_search_needs_a_lead_or_company_permission(): void
    {
        $this->actingAs($this->user('staff', ['rooms.view']))->getJson(route('admin.companies.search', ['names' => 1]))->assertForbidden();
        $this->actingAs($this->user('staff', ['leads.edit', 'leads.view']))->getJson(route('admin.companies.search', ['names' => 1]))->assertOk();
    }

    public function test_typed_new_name_and_picked_company_are_both_saved(): void
    {
        $admin = $this->user('super_admin');
        $this->actingAs($admin)->post(route('admin.leads.store'), $this->payload(['organization' => 'Brand New Org']))->assertSessionHasNoErrors();
        $this->assertSame('Brand New Org', Lead::latest('id')->first()->organization);

        $co = Company::create(['name' => 'Known Company', 'invoice_type' => 'individual', 'collate_day' => 5, 'is_active' => true]);
        $this->actingAs($admin)->post(route('admin.leads.store'), $this->payload(['organization' => $co->name]))->assertSessionHasNoErrors();
        $this->assertSame('Known Company', Lead::latest('id')->first()->organization);
    }

    public function test_forms_render_the_picker_with_the_current_value(): void
    {
        $admin = $this->user('super_admin');
        $lead = Lead::create($this->payload(['organization' => 'Existing Org']));
        $this->actingAs($admin)->get(route('admin.leads.create'))->assertOk()->assertSee('data-org-picker', false);
        $this->actingAs($admin)->get(route('admin.leads.edit', $lead))->assertOk()->assertSee('<option value="Existing Org" selected>', false);
        $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertOk()->assertSee('data-org-picker', false);
    }
}
