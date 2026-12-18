<?php

namespace Tests\Feature\Leads;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * `leads.first_contact_at`: when the client first got in touch, picked on the Contact card. It is its own date, separate from
 * `created_at` (when the lead was entered): staff often record a lead the day after the first call.
 */
class LeadFirstContactTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function admin(): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('fc') . '@example.test', 'password' => bcrypt('password'),
            'role' => 'super_admin', 'permissions' => [], 'is_active' => true]);
    }

    private function payload(array $extra = []): array
    {
        return $extra + ['contact_name' => 'Asha Rai', 'email' => 'asha@example.test', 'enquiry_types' => ['conference'], 'source' => 'phone', 'status' => 'new', 'priority' => 'warm'];
    }

    public function test_the_picked_first_contact_is_stored_apart_from_the_creation_time(): void
    {
        $when = now()->subDays(2)->setTime(14, 30, 0);

        $this->actingAs($this->admin())->post(route('admin.leads.store'), $this->payload(['first_contact_at' => $when->format('Y-m-d\TH:i')]))->assertSessionHasNoErrors();

        $lead = Lead::latest('id')->first();
        $this->assertSame($when->format('Y-m-d H:i'), $lead->first_contact_at->format('Y-m-d H:i'));
        $this->assertTrue($lead->first_contact_at->lt($lead->created_at->subDay()), 'first contact is two days before the lead was entered');
    }

    public function test_a_lead_without_one_starts_at_the_moment_it_was_entered(): void
    {
        $this->actingAs($this->admin())->post(route('admin.leads.store'), $this->payload(['first_contact_at' => '']))->assertSessionHasNoErrors();
        $lead = Lead::latest('id')->first();
        $this->assertEqualsWithDelta($lead->created_at->timestamp, $lead->first_contact_at->timestamp, 2);

        // Website forms and other code that create a lead directly get the same.
        $web = Lead::create($this->payload(['enquiry_type' => 'conference']));
        $this->assertNotNull($web->fresh()->first_contact_at);
    }

    public function test_it_cannot_be_in_the_future(): void
    {
        $this->actingAs($this->admin())->post(route('admin.leads.store'), $this->payload(['first_contact_at' => now()->addDays(2)->format('Y-m-d\TH:i')]))
            ->assertSessionHasErrors(['first_contact_at' => 'The first contact cannot be in the future.']);
    }

    public function test_editing_changes_it_and_clearing_the_box_keeps_the_old_value(): void
    {
        $admin = $this->admin();
        $lead = Lead::create($this->payload(['enquiry_type' => 'conference', 'first_contact_at' => now()->subDays(5)->setTime(9, 0)]));
        $new = now()->subDays(3)->setTime(16, 45, 0);

        $this->actingAs($admin)->put(route('admin.leads.update', $lead), $this->payload(['first_contact_at' => $new->format('Y-m-d\TH:i')]))->assertSessionHasNoErrors();
        $this->assertSame($new->format('Y-m-d H:i'), $lead->fresh()->first_contact_at->format('Y-m-d H:i'));
        $this->assertStringContainsString('First contact:', (string) $lead->activities()->where('type', 'change')->value('body'));

        $this->actingAs($admin)->put(route('admin.leads.update', $lead), $this->payload(['first_contact_at' => '']))->assertSessionHasNoErrors();
        $this->assertSame($new->format('Y-m-d H:i'), $lead->fresh()->first_contact_at->format('Y-m-d H:i'));
    }

    public function test_the_contact_card_on_the_lead_page_saves_it_and_other_cards_leave_it_alone(): void
    {
        $admin = $this->admin();
        $lead = Lead::create($this->payload(['enquiry_type' => 'conference']));
        $when = now()->subDay()->setTime(11, 15, 0);

        $this->actingAs($admin)->patch(route('admin.leads.quick-update', $lead), [
            '_section' => 'contact', 'contact_name' => 'Asha Rai', 'email' => 'asha@example.test', 'first_contact_at' => $when->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();
        $this->assertSame($when->format('Y-m-d H:i'), $lead->fresh()->first_contact_at->format('Y-m-d H:i'));

        $this->actingAs($admin)->patch(route('admin.leads.quick-update', $lead), ['_section' => 'pipeline', 'priority' => 'hot'])->assertSessionHasNoErrors();
        $this->assertSame($when->format('Y-m-d H:i'), $lead->fresh()->first_contact_at->format('Y-m-d H:i'));
    }

    public function test_the_form_and_the_lead_page_show_it_in_the_contact_card(): void
    {
        $admin = $this->admin();

        // New lead: the box is there and starts at "now".
        $new = $this->actingAs($admin)->get(route('admin.leads.create'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<input type="datetime-local" id="lfFirstContact" name="first_contact_at"[^>]*value="\d{4}-\d\d-\d\dT\d\d:\d\d"/', $new);
        $this->assertStringContainsString('First contact date &amp; time', $new);

        // Edit and lead page: the saved value.
        $lead = Lead::create($this->payload(['enquiry_type' => 'conference', 'first_contact_at' => '2026-11-03 09:05:00']));
        $edit = $this->actingAs($admin)->get(route('admin.leads.edit', $lead))->assertOk()->getContent();
        $this->assertStringContainsString('name="first_contact_at"', $edit);
        $this->assertStringContainsString('value="2026-11-03T09:05"', $edit);

        $page = $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertOk();
        $page->assertSee('First contact')->assertSee('Tue, 03 Nov 2026 · 9:05 AM', false)->assertSee('value="2026-11-03T09:05"', false);
    }
}
