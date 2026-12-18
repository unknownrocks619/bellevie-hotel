<?php

namespace Tests\Feature\Leads;

use App\Models\Company;
use App\Models\Lead;
use App\Models\User;
use App\Services\LeadCompany;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Phase A of the client lifecycle: a lead knows which company it is for (`leads.company_id`), set by the Organization picker or
 * by an exact name, dropped when the text changes. `leads.organization` stays the text it always was.
 */
class LeadCompanyLinkTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(string $role = 'super_admin', array $permissions = []): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('lc') . '@example.test', 'password' => bcrypt('password'),
            'role' => $role, 'permissions' => $permissions, 'is_active' => true]);
    }

    private function company(?string $name = null, array $attrs = []): Company
    {
        return Company::create($attrs + ['name' => $name ?? 'Kivu ' . uniqid(), 'invoice_type' => 'individual', 'collate_day' => 5, 'is_active' => true]);
    }

    private function payload(array $extra = []): array
    {
        return $extra + ['contact_name' => 'Asha Rai', 'email' => 'asha@example.test', 'enquiry_type' => 'conference', 'source' => 'phone', 'status' => 'new', 'priority' => 'warm'];
    }

    private function lead(array $over = []): Lead
    {
        return Lead::create($over + $this->payload());
    }

    public function test_picking_a_company_links_the_lead_and_keeps_the_text(): void
    {
        $co = $this->company('Kivu Logistics SARL');
        $this->actingAs($this->user())->post(route('admin.leads.store'), $this->payload(['organization' => 'Kivu Logistics SARL', 'company_id' => $co->id]))->assertSessionHasNoErrors();

        $lead = Lead::latest('id')->first();
        $this->assertSame($co->id, $lead->company_id);
        $this->assertSame('Kivu Logistics SARL', $lead->organization);
        $this->assertSame($co->id, $lead->linkedCompany()->id);
    }

    public function test_an_exact_name_links_even_without_the_picker_and_ignores_case_and_spaces(): void
    {
        $co = $this->company('Kivu Logistics SARL', ['legal_name' => 'KIVU LOGISTICS S.A.R.L.']);
        $admin = $this->user();

        $this->actingAs($admin)->post(route('admin.leads.store'), $this->payload(['organization' => '  kivu logistics sarl ']))->assertSessionHasNoErrors();
        $this->assertSame($co->id, Lead::latest('id')->first()->company_id);

        $this->actingAs($admin)->post(route('admin.leads.store'), $this->payload(['organization' => 'Kivu Logistics S.A.R.L.']))->assertSessionHasNoErrors();
        $this->assertSame($co->id, Lead::latest('id')->first()->company_id, 'the legal name counts too');
    }

    public function test_other_text_stays_unlinked_even_if_a_stale_company_id_comes_along(): void
    {
        $co = $this->company('Kivu Logistics SARL');
        $this->actingAs($this->user())->post(route('admin.leads.store'), $this->payload(['organization' => 'Banque Horizon', 'company_id' => $co->id]))->assertSessionHasNoErrors();

        $lead = Lead::latest('id')->first();
        $this->assertNull($lead->company_id);
        $this->assertSame('Banque Horizon', $lead->organization);
    }

    public function test_changing_the_text_drops_the_link_and_an_untouched_text_keeps_it_even_after_a_rename(): void
    {
        $co = $this->company('Kivu Logistics SARL');
        $lead = $this->lead(['organization' => 'Kivu Logistics SARL', 'company_id' => $co->id]);
        $admin = $this->user();

        // Renamed company, lead text untouched: the link stays.
        $co->update(['name' => 'Kivu Logistics RDC']);
        $this->actingAs($admin)->put(route('admin.leads.update', $lead), $this->payload(['organization' => 'Kivu Logistics SARL', 'company_id' => $co->id]))->assertSessionHasNoErrors();
        $this->assertSame($co->id, $lead->fresh()->company_id);

        // Another name typed: the link goes.
        $this->actingAs($admin)->put(route('admin.leads.update', $lead), $this->payload(['organization' => 'Somebody Else', 'company_id' => $co->id]))->assertSessionHasNoErrors();
        $this->assertNull($lead->fresh()->company_id);
        $this->assertSame('Somebody Else', $lead->fresh()->organization);
    }

    public function test_a_name_two_companies_answer_to_is_not_linked(): void
    {
        $this->company('Alpha Trading');
        $this->company('Beta Trading', ['legal_name' => 'Alpha Trading']);

        $this->assertNull(app(LeadCompany::class)->resolve('Alpha Trading'));
        $this->actingAs($this->user())->post(route('admin.leads.store'), $this->payload(['organization' => 'Alpha Trading']))->assertSessionHasNoErrors();
        $this->assertNull(Lead::latest('id')->first()->company_id);
    }

    public function test_the_in_place_edit_on_the_lead_page_links_too(): void
    {
        $co = $this->company('Kivu Logistics SARL');
        $lead = $this->lead(['organization' => 'Kivu']);

        $this->actingAs($this->user())->patch(route('admin.leads.quick-update', $lead), ['_section' => 'contact', 'contact_name' => 'Asha Rai',
            'organization' => 'Kivu Logistics SARL', 'company_id' => $co->id])->assertSessionHasNoErrors();
        $this->assertSame($co->id, $lead->fresh()->company_id);

        // Saving another card keeps the link as it is.
        $this->actingAs($this->user())->patch(route('admin.leads.quick-update', $lead), ['_section' => 'pipeline', 'priority' => 'hot'])->assertSessionHasNoErrors();
        $this->assertSame($co->id, $lead->fresh()->company_id);
    }

    public function test_create_company_from_the_lead_page_makes_the_company_and_links_it(): void
    {
        $lead = $this->lead(['organization' => 'Banque Horizon', 'phone' => '+243 81 000 0000', 'address' => 'Gombe, Kinshasa']);

        $this->actingAs($this->user())->post(route('admin.leads.create-company', $lead))->assertSessionHas('success');

        $co = Company::where('name', 'Banque Horizon')->firstOrFail();
        $this->assertSame($co->id, $lead->fresh()->company_id);
        $this->assertSame('Asha Rai', $co->contact_name);
        $this->assertSame('asha@example.test', $co->email);
        $this->assertSame('Gombe, Kinshasa', $co->address);
        $this->assertSame('individual', $co->invoice_type);
        $this->assertTrue($co->is_active);
        $this->assertTrue($lead->activities()->where('type', 'system')->where('body', 'like', '%created from this lead%')->exists());
    }

    public function test_create_company_links_the_existing_one_instead_of_duplicating(): void
    {
        $co = $this->company('Banque Horizon');
        $lead = $this->lead(['organization' => 'banque horizon']);

        $this->actingAs($this->user())->post(route('admin.leads.create-company', $lead))->assertSessionHas('success');

        $this->assertSame(1, Company::where('name', 'like', 'banque horizon')->count());
        $this->assertSame($co->id, $lead->fresh()->company_id);
    }

    public function test_create_company_needs_an_organization_and_the_permission_to_add_companies(): void
    {
        $this->actingAs($this->user())->post(route('admin.leads.create-company', $this->lead()))->assertSessionHas('error');

        $lead = $this->lead(['organization' => 'Needs Permission Ltd']);
        $staff = $this->user('staff', ['leads.view', 'leads.edit', 'leads.view_all']);
        $this->actingAs($staff)->post(route('admin.leads.create-company', $lead))->assertForbidden();
        $this->assertNull(Company::where('name', 'Needs Permission Ltd')->first());

        $this->actingAs($this->user('staff', ['leads.view', 'leads.edit', 'leads.view_all', 'companies.create']))
            ->post(route('admin.leads.create-company', $lead))->assertSessionHas('success');
        $this->assertNotNull(Company::where('name', 'Needs Permission Ltd')->first());
    }

    public function test_the_form_tick_adds_the_company_when_saving_only_for_staff_who_may(): void
    {
        $this->actingAs($this->user())->post(route('admin.leads.store'), $this->payload(['organization' => 'Ticked Org SARL', 'create_company' => 1]))->assertSessionHasNoErrors();
        $lead = Lead::latest('id')->first();
        $this->assertNotNull($lead->company_id);
        $this->assertSame('Ticked Org SARL', $lead->company->name);

        $staff = $this->user('staff', ['leads.view', 'leads.create', 'leads.view_all']);
        $this->actingAs($staff)->post(route('admin.leads.store'), $this->payload(['organization' => 'Not Allowed SARL', 'create_company' => 1]))->assertSessionHasNoErrors();
        $this->assertNull(Lead::latest('id')->first()->company_id);
        $this->assertNull(Company::where('name', 'Not Allowed SARL')->first());
    }

    public function test_new_lead_from_a_company_starts_with_its_name_and_contact(): void
    {
        $co = $this->company('Kivu Logistics SARL', ['contact_name' => 'Mr Tshibangu', 'email' => 'accounts@kivu.test', 'phone' => '+243 81 111 2222']);

        $res = $this->actingAs($this->user())->get(route('admin.leads.create', ['company' => $co->id]))->assertOk()
            ->assertSee('<option value="Kivu Logistics SARL" selected>', false)
            ->assertSee('name="company_id" value="' . $co->id . '"', false)
            ->assertSee('Mr Tshibangu')->assertSee('accounts@kivu.test')
            ->assertSee('Linked company:');
        $this->assertMatchesRegularExpression('/data-org-create\s+hidden/', $res->getContent()); // already a company: no "also add" tick
    }

    public function test_the_forms_offer_the_new_sources_and_organization_type(): void
    {
        $admin = $this->user();
        $this->actingAs($admin)->post(route('admin.leads.store'), $this->payload(['source' => 'trade_show', 'organization_type' => 'bank']))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.leads.store'), $this->payload(['source' => 'field']))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('admin.leads.store'), $this->payload(['source' => 'linkedin']))->assertSessionHasNoErrors();
        $this->assertSame(3, Lead::whereIn('source', ['trade_show', 'field', 'linkedin'])->count());
        $this->actingAs($admin)->get(route('admin.leads.create'))->assertSee('Trade show / event')->assertSee('Field prospecting')->assertSee('LinkedIn')->assertSee('>Bank<', false);
    }

    public function test_a_linked_exempt_company_gives_the_lead_its_certificate(): void
    {
        // Linked by id: found even when the lead's text no longer equals the company's name.
        $co = $this->company('Rainforest Foundation', ['tax_exempt' => true]);
        $lead = $this->lead(['organization' => 'Rainforest Fdn (old spelling)', 'company_id' => $co->id]);

        $this->assertNull($lead->exemptCompany(), 'no certificate uploaded yet: the company is not ready');
        $this->assertSame($co->id, $lead->linkedCompany()->id);
    }

    public function test_a_deleted_company_keeps_its_leads_text_but_no_link_to_follow(): void
    {
        $co = $this->company('Gone Co');
        $lead = $this->lead(['organization' => 'Gone Co', 'company_id' => $co->id]);
        $co->delete();

        $this->assertSame('Gone Co', $lead->fresh()->organization);
        $this->assertNull($lead->fresh()->linkedCompany());
        $this->actingAs($this->user())->get(route('admin.leads.show', $lead))->assertOk();
    }

    public function test_the_lead_page_links_to_the_account_or_offers_to_create_the_company(): void
    {
        $admin = $this->user();
        $co = $this->company('Kivu Logistics SARL');
        $linked = $this->lead(['organization' => 'Kivu Logistics SARL', 'company_id' => $co->id]);
        $text = $this->lead(['organization' => 'Plain Text Org']);

        $this->actingAs($admin)->get(route('admin.leads.show', $linked))->assertOk()->assertSee(route('admin.companies.edit', $co), false)->assertDontSee('Create company');
        $this->actingAs($admin)->get(route('admin.leads.show', $text))->assertOk()->assertSee('Create company')->assertSee(route('admin.leads.create-company', $text), false);
    }

    // ── Organization type: copied from the company onto the lead ─────────────

    public function test_a_new_lead_for_a_company_takes_its_organization_type_as_a_copy(): void
    {
        $co = $this->company('Banque Horizon', ['organization_type' => 'bank']);

        $this->actingAs($this->user())->post(route('admin.leads.store'), $this->payload(['organization' => 'Banque Horizon', 'company_id' => $co->id]))->assertSessionHasNoErrors();
        $lead = Lead::latest('id')->first();
        $this->assertSame($co->id, $lead->company_id);
        $this->assertSame('bank', $lead->organization_type);

        // Snapshot: changing the company later (or saving the lead again) never rewrites the lead.
        $co->update(['organization_type' => 'ngo']);
        $this->assertSame('bank', $lead->fresh()->organization_type);
        $this->actingAs($this->user())->patch(route('admin.leads.quick-update', $lead), ['_section' => 'pipeline', 'priority' => 'hot'])->assertSessionHasNoErrors();
        $this->assertSame('bank', $lead->fresh()->organization_type);
    }

    public function test_a_type_chosen_on_the_lead_is_never_replaced_by_the_companys(): void
    {
        $co = $this->company('Banque Horizon', ['organization_type' => 'bank']);

        $this->actingAs($this->user())->post(route('admin.leads.store'), $this->payload(['organization' => 'Banque Horizon', 'company_id' => $co->id, 'organization_type' => 'embassy']))->assertSessionHasNoErrors();
        $this->assertSame('embassy', Lead::latest('id')->first()->organization_type);
    }

    public function test_a_company_without_a_type_leaves_the_lead_type_alone(): void
    {
        $co = $this->company('No Type Co');
        $this->actingAs($this->user())->post(route('admin.leads.store'), $this->payload(['organization' => 'No Type Co', 'company_id' => $co->id, 'organization_type' => 'ngo']))->assertSessionHasNoErrors();
        $this->assertSame('ngo', Lead::latest('id')->first()->organization_type);

        $this->actingAs($this->user())->post(route('admin.leads.store'), $this->payload(['organization' => 'No Type Co', 'company_id' => $co->id]))->assertSessionHasNoErrors();
        $this->assertNull(Lead::latest('id')->first()->organization_type);
    }

    public function test_linking_an_existing_lead_by_the_in_place_edit_fills_a_blank_type_only(): void
    {
        $co = $this->company('Banque Horizon', ['organization_type' => 'bank']);
        $blank = $this->lead(['organization' => 'Horizon']);
        $chosen = $this->lead(['organization' => 'Horizon', 'organization_type' => 'embassy']);

        foreach ([$blank, $chosen] as $lead) {
            $this->actingAs($this->user())->patch(route('admin.leads.quick-update', $lead), ['_section' => 'contact', 'contact_name' => 'Asha Rai',
                'organization' => 'Banque Horizon', 'company_id' => $co->id])->assertSessionHasNoErrors();
        }
        $this->assertSame('bank', $blank->fresh()->organization_type);
        $this->assertSame('embassy', $chosen->fresh()->organization_type);
    }

    public function test_the_company_search_sends_the_type_for_the_form_to_fill_in(): void
    {
        $this->company('Banque Horizon', ['organization_type' => 'bank']);
        $this->company('Typeless Horizon');

        $rows = collect($this->actingAs($this->user())->getJson(route('admin.companies.search', ['names' => 1, 'q' => 'Horizon']))->assertOk()->json('results'))->keyBy('text');
        $this->assertSame('bank', $rows['Banque Horizon']['organization_type']);
        $this->assertNull($rows['Typeless Horizon']['organization_type']);
    }

    public function test_new_lead_from_a_company_page_starts_with_its_type_selected(): void
    {
        $co = $this->company('Banque Horizon', ['organization_type' => 'bank']);

        $html = $this->actingAs($this->user())->get(route('admin.leads.create', ['company' => $co->id]))->assertOk()
            ->assertSee('<option value="bank" selected>Bank</option>', false)->getContent();
        $this->assertMatchesRegularExpression('/<div class="form-text" data-org-type-note(?![^>]*\bhidden\b)[^>]*>/', $html); // the "copied from the company" note is not hidden
    }

    public function test_a_website_lead_for_a_known_company_takes_its_type_and_a_company_made_from_a_lead_takes_the_leads(): void
    {
        $co = $this->company('Banque Horizon', ['organization_type' => 'bank']);
        $web = $this->lead(['organization' => 'banque horizon', 'source' => 'website_contact']);
        app(LeadCompany::class)->autoLink($web);
        $this->assertSame($co->id, $web->fresh()->company_id);
        $this->assertSame('bank', $web->fresh()->organization_type);

        $lead = $this->lead(['organization' => 'Ministry of Planning', 'organization_type' => 'government']);
        [$made, $created] = app(LeadCompany::class)->createFromLead($lead);
        $this->assertTrue($created);
        $this->assertSame('government', $made->organization_type);

        // Linking to a company that already exists fills a blank lead type from it, and never writes to the company.
        $plain = $this->lead(['organization' => 'Banque Horizon']);
        [$same, $createdAgain] = app(LeadCompany::class)->createFromLead($plain);
        $this->assertFalse($createdAgain);
        $this->assertSame('bank', $plain->fresh()->organization_type);
        $this->assertSame('bank', $same->fresh()->organization_type);
    }

    public function test_the_lead_page_header_is_one_card_with_an_account_tag_for_a_linked_lead(): void
    {
        $co = $this->company('Kivu Logistics SARL');
        $linked = $this->lead(['contact_name' => 'Sita Gurung', 'organization' => 'Kivu Logistics SARL', 'company_id' => $co->id]);
        $text = $this->lead(['organization' => 'Plain Text Org']);

        $html = $this->actingAs($this->user())->get(route('admin.leads.show', $linked))->assertOk()
            ->assertSee('class="ld-logo"', false)->assertSee('>SG</div>', false)
            ->assertSee('Kivu Logistics SARL · account')->assertSee(route('admin.companies.edit', $co), false)->getContent();

        // the name row, the five facts and the progress strip all sit inside the one card, in that order
        $this->assertSame(1, substr_count($html, 'class="ld-sum"'));
        $order = array_map(fn ($part) => strpos($html, $part), ['class="ld-sum"', 'class="ld-hero"', 'class="ld-facts"', 'class="ld-prog']);
        $this->assertNotContains(false, $order, 'every part is on the page');
        $sorted = $order;
        sort($sorted);
        $this->assertSame($sorted, $order, 'card, hero, facts, progress strip');

        // text-only organization: no tag; staff who cannot open accounts: no tag either
        $this->actingAs($this->user())->get(route('admin.leads.show', $text))->assertOk()->assertDontSee('· account');
        $this->actingAs($this->user('staff', ['leads.view', 'leads.view_all']))->get(route('admin.leads.show', $linked))->assertOk()->assertDontSee('· account');
        $this->actingAs($this->user('staff', ['leads.view', 'leads.view_all', 'companies.view', 'companies.edit']))->get(route('admin.leads.show', $linked))->assertOk()->assertSee('Kivu Logistics SARL · account');
    }
}
