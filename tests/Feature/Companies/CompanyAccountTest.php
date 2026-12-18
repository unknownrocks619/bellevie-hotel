<?php

namespace Tests\Feature\Companies;

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Models\Company;
use App\Models\Document;
use App\Models\Lead;
use App\Models\Proforma;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Sheet\Building;
use App\Models\Sheet\Stay;
use App\Models\User;
use App\Services\CompanyLifecycle;
use App\Services\CompanyTimeline;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * A company's account page (System → Companies → a company): header, Overview / Timeline / Leads / Details tabs, the
 * lifecycle strip, the client financial status (opt-in extra) and who sees which part of the timeline.
 */
class CompanyAccountTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(string $role = 'super_admin', array $permissions = []): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('ca') . '@example.test', 'password' => bcrypt('password'),
            'role' => $role, 'permissions' => $permissions, 'is_active' => true]);
    }

    private function company(array $attrs = []): Company
    {
        return Company::create($attrs + ['name' => 'Kivu ' . uniqid(), 'invoice_type' => 'individual', 'collate_day' => 5, 'is_active' => true]);
    }

    private function lead(Company $co, array $over = []): Lead
    {
        return Lead::create($over + ['contact_name' => 'Asha Rai', 'email' => 'asha@example.test', 'enquiry_type' => 'conference', 'source' => 'referral',
            'status' => 'new', 'priority' => 'warm', 'organization' => $co->name, 'company_id' => $co->id]);
    }

    private function proforma(Lead $lead): Proforma
    {
        return Proforma::create([
            'lead_id' => $lead->id, 'requirement_version' => 1, 'issue_date' => today(), 'valid_until' => today()->addDays(7),
            'items' => [['category' => 'hall', 'description' => 'Main hall', 'quantity' => 1, 'duration' => 2, 'unit_price' => 500, 'amount' => 1000]],
            'subtotal' => 1000, 'discount' => 0, 'service_charge_rate' => 0, 'service_charge' => 0, 'tax_rate' => 0, 'tax' => 0,
            'tax_label' => 'VAT', 'total' => 1000, 'tax_exempt' => false,
        ]);
    }

    private function booking(Company $co, array $attrs = []): Booking
    {
        $room = Room::query()->first() ?? Room::create([
            'room_type_id' => RoomType::create(['name' => 'Test type', 'slug' => uniqid('tt-'), 'is_active' => true])->id,
            'name' => 'Test room', 'description' => 'Test', 'slug' => uniqid('tr-'), 'room_number' => '901', 'price_per_night' => 100, 'is_active' => true,
        ]);

        return Booking::create($attrs + [
            'room_id' => $room->id, 'company_id' => $co->id, 'guest_first_name' => 'Ana', 'guest_last_name' => 'Test', 'guest_email' => 'ana@example.test',
            'check_in' => today()->subDays(3), 'check_out' => today()->subDay(), 'nights' => 2, 'adults' => 1, 'children' => 0,
            'price_per_night' => 100, 'subtotal' => 200, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 200,
            'status' => 'checked_out', 'payment_status' => 'pending', 'source' => 'admin',
        ]);
    }

    private function sheetStay(Company $co, array $attrs = []): Stay
    {
        $b = Building::where('name', 'Acct block')->first() ?? Building::create(['name' => 'Acct block', 'code' => 'ACC', 'is_active' => true]);
        $floor = $b->floors()->firstOrCreate(['number' => 1]);
        $room = $floor->rooms()->create(['building_id' => $b->id, 'number' => (string) random_int(1000, 9999)]);

        return Stay::create($attrs + ['room_id' => $room->id, 'company_id' => $co->id, 'rate' => 100, 'status' => 'in_house', 'arrival_date' => today()->subDays(2), 'guest_name' => 'Sheet Guest']);
    }

    // ── The page ────────────────────────────────────────────────────────────

    public function test_the_page_opens_on_the_overview_with_header_tabs_and_insights(): void
    {
        $co = $this->company(['name' => 'Kivu Logistics SARL', 'city' => 'Kinshasa', 'country' => 'DR Congo', 'contact_name' => 'Mr Tshibangu']);

        $this->actingAs($this->user())->get(route('admin.companies.edit', $co))->assertOk()
            ->assertSee('Kivu Logistics SARL')->assertSee('Kinshasa, DR Congo')->assertSee('Mr Tshibangu')
            ->assertSee('Revenue this year')->assertSee('Balance due')->assertSee('Last stay')
            ->assertSee('Overview')->assertSee('Timeline')->assertSee('Details')
            ->assertSee('Insights')->assertSee('Account health')->assertSee('Up to date');
    }

    public function test_an_unknown_tab_falls_back_to_the_overview_and_a_new_company_is_just_the_form(): void
    {
        $co = $this->company();
        $admin = $this->user();

        $this->actingAs($admin)->get(route('admin.companies.edit', ['company' => $co, 'tab' => 'nonsense']))->assertOk()->assertSee('Account health');
        $this->actingAs($admin)->get(route('admin.companies.create'))->assertOk()->assertSee('Billing contact')->assertDontSee('Account health')->assertDontSee('Revenue this year');
    }

    public function test_the_details_tab_holds_the_company_form_and_saving_returns_to_it(): void
    {
        $co = $this->company(['name' => 'Form Co']);
        $admin = $this->user();
        $details = route('admin.companies.edit', ['company' => $co, 'tab' => 'details']);

        $this->actingAs($admin)->get($details)->assertOk()->assertSee('Billing contact')->assertSee('Contractual amount')->assertDontSee('Account health');
        $this->actingAs($admin)->from($details)->put(route('admin.companies.update', $co), ['name' => 'Form Co 2', 'invoice_type' => 'individual', 'collate_day' => 5, 'is_active' => 1])
            ->assertRedirect($details);
        $this->assertSame('Form Co 2', $co->fresh()->name);
    }

    public function test_the_organization_type_is_set_on_the_details_tab_checked_and_shown_in_the_header(): void
    {
        $co = $this->company(['name' => 'Typed Co']);
        $admin = $this->user();
        $details = route('admin.companies.edit', ['company' => $co, 'tab' => 'details']);
        $put = fn (array $extra) => $this->actingAs($admin)->from($details)->put(route('admin.companies.update', $co), $extra + ['name' => 'Typed Co', 'invoice_type' => 'individual', 'collate_day' => 5, 'is_active' => 1]);

        $this->actingAs($admin)->get($details)->assertOk()->assertSee('name="organization_type"', false)->assertSee('Government / Ministry');
        $put(['organization_type' => 'bank'])->assertSessionHasNoErrors();
        $this->assertSame('bank', $co->fresh()->organization_type);
        $this->actingAs($admin)->get(route('admin.companies.edit', $co))->assertOk()->assertSee('title="Organization type"', false);

        $put(['organization_type' => 'made-up'])->assertSessionHasErrors('organization_type');
        $this->assertSame('bank', $co->fresh()->organization_type);
        $put(['organization_type' => ''])->assertSessionHasNoErrors();
        $this->assertNull($co->fresh()->organization_type);
    }

    // ── Financial status ────────────────────────────────────────────────────

    public function test_financial_status_defaults_to_up_to_date_and_is_set_by_staff_with_the_extra(): void
    {
        $co = $this->company();
        $this->assertSame('ok', $co->fresh()->financial_status);

        $this->actingAs($this->user())->patch(route('admin.companies.financial-status', $co), ['financial_status' => 'delay'])->assertSessionHas('success');
        $this->assertSame('delay', $co->fresh()->financial_status);

        $this->actingAs($this->user())->patch(route('admin.companies.financial-status', $co), ['financial_status' => 'hold'])->assertSessionHas('success');
        $this->assertSame('hold', $co->fresh()->financial_status);

        $this->actingAs($this->user())->get(route('admin.companies.edit', $co))->assertSee('Dispute / credit hold');
        $this->actingAs($this->user())->get(route('admin.companies.index'))->assertSee('Dispute / credit hold');
    }

    public function test_an_unknown_status_is_refused(): void
    {
        $co = $this->company();
        $this->actingAs($this->user())->patch(route('admin.companies.financial-status', $co), ['financial_status' => 'whatever'])->assertSessionHasErrors('financial_status');
        $this->assertSame('ok', $co->fresh()->financial_status);
    }

    public function test_the_extra_is_opt_in_and_staff_with_all_company_rights_do_not_have_it(): void
    {
        $this->assertArrayHasKey('financial_status', Permissions::EXTRAS['companies']);

        $co = $this->company();
        $crud = $this->user('staff', ['companies.view', 'companies.create', 'companies.edit', 'companies.delete']);
        $this->actingAs($crud)->patch(route('admin.companies.financial-status', $co), ['financial_status' => 'hold'])->assertForbidden();
        $this->assertSame('ok', $co->fresh()->financial_status);
        $this->actingAs($crud)->get(route('admin.companies.edit', $co))->assertOk()->assertSee('Set by staff who have')->assertDontSee('name="financial_status"', false);

        $may = $this->user('staff', ['companies.view', 'companies.edit', 'companies.financial_status']);
        $this->actingAs($may)->patch(route('admin.companies.financial-status', $co), ['financial_status' => 'hold'])->assertSessionHas('success');
        $this->assertSame('hold', $co->fresh()->financial_status);
        $this->actingAs($may)->get(route('admin.companies.edit', $co))->assertSee('name="financial_status"', false);
    }

    // ── Timeline ────────────────────────────────────────────────────────────

    public function test_the_timeline_gathers_the_companys_records_and_nobody_elses(): void
    {
        $co = $this->company(['name' => 'Timeline Co']);
        $other = $this->company(['name' => 'Other Co']);
        $lead = $this->lead($co);
        $lead->log('call', "Called Ms Mwamba about the October invoice\nsecond line");
        $pf = $this->proforma($lead);
        $b = $this->booking($co);
        BookingPayment::create(['booking_id' => $b->id, 'amount' => 75, 'paid_at' => today(), 'method' => 'cash', 'reference' => 'PV-TL-1']);
        $this->sheetStay($co);
        $doc = Document::create(['title' => 'Hall hire contract', 'category' => 'Conference contract', 'status' => 'draft', 'company_id' => $co->id]);

        // Things of another company must not appear.
        $otherLead = $this->lead($other, ['contact_name' => 'Zed Other']);
        $this->proforma($otherLead);
        $this->booking($other);

        $res = $this->actingAs($this->user())->get(route('admin.companies.edit', ['company' => $co, 'tab' => 'timeline']))->assertOk();
        $res->assertSee("Lead {$lead->reference}")->assertSee("Proforma {$pf->number}")->assertSee('Phone Call')->assertSee('Called Ms Mwamba about the October invoice')
            ->assertDontSee('second line')
            ->assertSee("Stay {$b->booking_reference}")->assertSee('Daily sheet stay')->assertSee('Sheet Guest')
            ->assertSee('Payment received')->assertSee('PV-TL-1')->assertSee('Hall hire contract')
            ->assertDontSee($otherLead->reference)->assertDontSee('Zed Other');
    }

    public function test_the_timeline_filter_keeps_one_kind_and_counts_are_shown(): void
    {
        $co = $this->company();
        $lead = $this->lead($co);
        $this->proforma($lead);
        $this->booking($co);
        $admin = $this->user();

        $res = $this->actingAs($admin)->get(route('admin.companies.edit', ['company' => $co, 'tab' => 'timeline', 'type' => 'lead']))->assertOk();
        $res->assertSee("Lead {$lead->reference}")->assertDontSee('Proforma PF')->assertDontSee('Stay BK');

        $t = new CompanyTimeline($co, $admin);
        $this->assertSame(1, $t->counts()['lead']);
        $this->assertSame(1, $t->counts()['proforma']);
        $this->assertSame(['lead', 'proforma', 'contact', 'stay', 'invoice', 'payment', 'document'], $t->allowedTypes());
        $this->assertSame(['lead'], $t->rows('lead')->pluck('type')->unique()->all());
        $this->assertSame([], $t->rows('nonsense')->all());
    }

    public function test_rows_come_newest_first(): void
    {
        $co = $this->company();
        $this->lead($co)->forceFill(['created_at' => now()->subDays(30)])->saveQuietly();
        $this->booking($co, ['check_in' => today()->subDays(2), 'check_out' => today()->subDay()]);

        $rows = (new CompanyTimeline($co, $this->user()))->rows();
        $this->assertSame(['stay', 'lead'], $rows->pluck('type')->all());
        $this->assertTrue($rows[0]['at']->gt($rows[1]['at']));
    }

    public function test_staff_only_see_the_parts_they_may_open_and_only_their_leads(): void
    {
        $co = $this->company();
        $mine = $this->lead($co, ['contact_name' => 'Mine Lead']);
        $staff = $this->user('staff', ['companies.view', 'companies.edit', 'leads.view']);
        $mine->update(['assigned_to' => $staff->id]);
        $theirs = $this->lead($co, ['contact_name' => 'Theirs Lead', 'assigned_to' => $this->user('staff')->id]);
        $this->booking($co);
        $this->proforma($mine);

        $t = new CompanyTimeline($co, $staff);
        $this->assertSame(['lead', 'proforma', 'contact'], $t->allowedTypes(), 'leads yes; stays, invoices, payments and documents need their own rights');

        $res = $this->actingAs($staff)->get(route('admin.companies.edit', ['company' => $co, 'tab' => 'timeline']))->assertOk();
        $res->assertSee("Lead {$mine->reference}")->assertDontSee("Lead {$theirs->reference}")->assertDontSee('Stay BK');

        // Without leads.view the Leads tab is gone and the timeline says why.
        $noLeads = $this->user('staff', ['companies.view', 'companies.edit']);
        $page = $this->actingAs($noLeads)->get(route('admin.companies.edit', $co))->assertOk();
        $page->assertDontSee('>Leads', false);
        $this->actingAs($noLeads)->get(route('admin.companies.edit', ['company' => $co, 'tab' => 'leads']))->assertOk()->assertSee('Account health');
        $this->actingAs($noLeads)->get(route('admin.companies.edit', ['company' => $co, 'tab' => 'timeline']))->assertOk()->assertSee('do not include any of the parts');
    }

    // ── Leads tab ───────────────────────────────────────────────────────────

    public function test_the_leads_tab_lists_the_linked_leads_with_their_status(): void
    {
        $co = $this->company();
        $a = $this->lead($co, ['estimated_value' => 3840]);
        $unlinked = Lead::create(['contact_name' => 'Nobody', 'email' => 'n@example.test', 'enquiry_type' => 'rooms', 'source' => 'phone', 'status' => 'new', 'priority' => 'warm', 'organization' => $co->name]);

        $this->actingAs($this->user())->get(route('admin.companies.edit', ['company' => $co, 'tab' => 'leads']))->assertOk()
            ->assertSee($a->reference)->assertSee('3,840.00')->assertSee('New lead for this client')->assertDontSee($unlinked->reference);

        $this->actingAs($this->user())->get(route('admin.companies.edit', $this->company()))->assertOk(); // another, empty company still renders
        $this->actingAs($this->user())->get(route('admin.companies.edit', ['company' => $this->company(), 'tab' => 'leads']))->assertOk()->assertSee('No lead is linked to this company yet');
    }

    // ── Lifecycle strip ─────────────────────────────────────────────────────

    public function test_the_lifecycle_strip_reads_what_the_system_recorded(): void
    {
        $co = $this->company();
        $admin = $this->user();
        $insights = ['stays_month' => 0, 'stays_year' => 0, 'balance' => 0, 'status' => null];

        $steps = fn () => collect((new CompanyLifecycle)->groups($co, $admin, $insights))->flatMap(fn ($g) => $g['steps'])->keyBy('n');

        // A company with nothing: every step is still to do.
        $this->assertSame(['todo'], $steps()->pluck('state')->unique()->all());
        $this->assertSame([1, 2, 3, 4, 8, 9, 10, 11], $steps()->keys()->all(), 'steps 5 to 7 (contract) come with contracts');

        $lead = $this->lead($co);
        $lead->log('email', 'Sent the rates');
        $lead->log('call', 'Called back');
        $this->proforma($lead);
        $lead->items()->create(['category' => 'hall', 'description' => 'Main hall', 'quantity' => 1, 'duration' => 1, 'unit_price' => 500, 'amount' => 500]);
        $this->booking($co);

        $s = $steps();
        $this->assertSame('done', $s[1]['state']);
        $this->assertSame('done', $s[2]['state']);
        $this->assertSame('done', $s[3]['state']);
        $this->assertSame('done', $s[4]['state']);
        $this->assertSame('done', $s[8]['state']);
        $this->assertSame('done', $s[9]['state']);

        $s = collect((new CompanyLifecycle)->groups($co, $admin, ['stays_month' => 2, 'stays_year' => 5, 'balance' => 300.0, 'status' => ['state' => 'overdue']]))
            ->flatMap(fn ($g) => $g['steps'])->keyBy('n');
        $this->assertSame('now', $s[8]['state']);
        $this->assertSame('warn', $s[10]['state'], 'an overdue collated invoice needs attention');
        $this->assertSame('now', $s[11]['state'], 'money is owed');
        $this->assertStringContainsString('300.00', $s[11]['sub']);
    }

    public function test_the_overview_shows_the_strip_and_a_step_opens_its_filtered_timeline(): void
    {
        $co = $this->company();
        $this->lead($co);

        $this->actingAs($this->user())->get(route('admin.companies.edit', $co))->assertOk()
            ->assertSee('Where this client is')->assertSee('Initial contact')->assertSee('Follow-up call')->assertSee('Orders')
            ->assertSee('tab=timeline', false);

        // Staff without any lead, stay, invoice or payment right get no strip at all.
        $this->actingAs($this->user('staff', ['companies.view', 'companies.edit']))->get(route('admin.companies.edit', $co))->assertOk()->assertDontSee('Where this client is');
    }

    public function test_last_stay_counts_started_stays_of_both_the_bookings_and_the_daily_sheet(): void
    {
        $co = $this->company();
        $this->booking($co, ['check_in' => today()->subDays(10), 'check_out' => today()->subDays(8)]);
        $this->booking($co, ['check_in' => today()->addDays(20), 'check_out' => today()->addDays(22), 'status' => 'confirmed']); // a future one is not the last stay
        $this->sheetStay($co, ['arrival_date' => today()->subDays(3)]);

        $res = $this->actingAs($this->user())->get(route('admin.companies.edit', $co))->assertOk();
        $res->assertSee(today()->subDays(3)->format('d M Y'));
        $res->assertDontSee(today()->addDays(20)->format('d M Y'));
    }
}
