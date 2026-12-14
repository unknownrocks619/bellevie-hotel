<?php

namespace Tests\Feature\Leads;

use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\Proforma;
use App\Models\User;
use App\Models\VisitorSession;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The lead page: hero + facts card + tabs, with Activity, Stays and Website journey fetched when opened. */
class LeadPageTabsTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $role = 'super_admin', array $permissions = []): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('lp') . '@example.test', 'password' => bcrypt('password'),
            'role' => $role, 'permissions' => $permissions, 'is_active' => true]);
    }

    private function lead(array $over = []): Lead
    {
        return Lead::create($over + ['contact_name' => 'Ram Shrestha', 'email' => 'ram@pathtest.org', 'phone' => '+977 9812345234', 'enquiry_type' => 'rooms', 'source' => 'website', 'status' => 'new', 'priority' => 'warm']);
    }

    /** The SQL of every query run while $fn executes. */
    private function queries(callable $fn): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $fn();
        $sql = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        return $sql;
    }

    public function test_the_overview_request_does_not_load_the_timeline_or_emails(): void
    {
        $lead = $this->lead();
        $lead->log('system', 'Enquiry submitted on the website.');
        $lead->log('note', "Subject: Rooms for March\n\nWe need three rooms.");
        foreach (range(1, 12) as $i) {
            $lead->log('call', "Call number {$i}");
        }
        $admin = $this->user();

        $sql = $this->queries(fn () => $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertOk()
            ->assertSee('We need three rooms.')->assertDontSee('Call number 7')->assertDontSee('id="ldTimeline"', false));

        $this->assertEmpty(array_filter($sql, fn ($q) => str_contains($q, 'lead_emails')), 'Overview must not query lead_emails');
        $this->assertEmpty(array_filter($sql, fn ($q) => str_contains($q, 'lead_activity_files')), 'Overview must not query the activity files');
        $this->assertEmpty(array_filter($sql, fn ($q) => str_contains($q, 'page_views')), 'Overview must not query the journey');
        // lead_activities: only the first message (limit 1) and the tab's count, never the whole timeline
        $act = array_filter($sql, fn ($q) => str_contains($q, 'from "lead_activities"') || str_contains($q, 'from `lead_activities`'));
        foreach ($act as $q) {
            $this->assertTrue(str_contains($q, 'limit 1') || str_contains($q, 'count(*)'), 'Unexpected lead_activities query on the Overview: ' . $q);
        }
    }

    public function test_the_page_has_the_new_structure_and_old_hash_targets(): void
    {
        $lead = $this->lead();
        $r = $this->actingAs($this->user())->get(route('admin.leads.show', $lead))->assertOk();
        foreach (['id="tab-overview"', 'id="tab-quote"', 'id="tab-activity"', 'Quote and payments', 'ld-prog', 'ld-facts',
                  'data-lazy-url="' . route('admin.leads.tab-activity', $lead) . '"'] as $needle) {
            $r->assertSee($needle, false);
        }
        $r->assertDontSee('id="tab-stays"', false)->assertDontSee('id="tab-journey"', false)   // only when they have content
            ->assertDontSee('class="ld-steps', false)
            ->assertSee('Click a step to change the status')
            ->assertSee('Back to leads')->assertSee('Change status')->assertSee('Change status to')->assertDontSee('Change stage');

        $vs = VisitorSession::create(['visitor_key' => 'v1', 'session_key' => 's1', 'source' => 'organic']);
        $lead->update(['visitor_session_id' => $vs->id]);
        $this->actingAs($this->user())->get(route('admin.leads.show', $lead->fresh()))->assertSee('id="tab-journey"', false)
            ->assertSee('data-lazy-url="' . route('admin.leads.tab-journey', $lead) . '"', false);
    }

    public function test_follow_up_and_status_information_is_shown_in_the_facts_card_and_banners(): void
    {
        $admin = $this->user();
        $show = fn (Lead $l) => $this->actingAs($admin)->get(route('admin.leads.show', $l))->assertOk();

        // Upcoming follow-up: its own cell with date and how far away it is, no "not scheduled" banner
        $soon = $this->lead(['status' => 'contacted', 'next_follow_up_at' => now()->addDays(2)->setTime(10, 0), 'expected_decision_date' => now()->addDays(9)->toDateString()]);
        $show($soon)->assertSee('class="ld-fact fu ', false)->assertSee('Next follow-up')->assertDontSee('ld-fact fu over', false)
            ->assertDontSee('No follow-up is scheduled.')->assertSee('Decision expected');

        // Overdue: red cell and the existing warning banner
        $late = $this->lead(['status' => 'contacted', 'next_follow_up_at' => now()->subDays(3)]);
        $show($late)->assertSee('ld-fact fu over', false)->assertSee('Overdue ·')->assertSee('Follow-up was due');

        // Nothing scheduled: says so and offers to set one
        $none = $this->lead(['status' => 'new']);
        $show($none)->assertSee('ld-fact fu none', false)->assertSee('Not scheduled')->assertSee('No follow-up is scheduled.')->assertSee('Set a follow-up');

        // Closed leads show the outcome instead
        $won = $this->lead(['status' => 'won', 'closed_at' => now()]);
        $show($won)->assertSee('ld-fact fu ok', false)->assertSee('This lead is confirmed')->assertDontSee('No follow-up is scheduled.');
        $lost = $this->lead(['status' => 'lost', 'lost_reason' => 'price', 'closed_at' => now()]);
        $show($lost)->assertSee('This lead was lost')->assertSee('Reason: ')->assertSee('Outcome');

        // The owner cell no longer carries the follow-up line
        $show($soon)->assertDontSee('Next follow-up · ');
    }

    public function test_the_whole_page_stays_inside_the_lead_wrapper(): void
    {
        // The scoped styles (.lx .lx-btn …) only reach what sits inside #leadPage: an extra closing div in the hero once pushed the tabs outside it.
        foreach (['quoted', 'won'] as $status) {
            $lead = $this->lead(['status' => $status]);
            $html = $this->actingAs($this->user())->get(route('admin.leads.show', $lead))->assertOk()->getContent();
            $start = strpos($html, 'id="leadPage"');
            $depth = 0;
            $closedAt = null;
            preg_match_all('#<div\b|</div>#', $html, $m, PREG_OFFSET_CAPTURE, strrpos(substr($html, 0, $start), '<div'));
            foreach ($m[0] as [$tag, $pos]) {
                $depth += $tag === '</div>' ? -1 : 1;
                if ($depth === 0) { $closedAt = $pos; break; }
            }
            $this->assertNotNull($closedAt);
            foreach (['id="tab-overview"', 'id="tab-quote"', 'id="emailModal"'] as $needle) {
                $at = strpos($html, $needle);
                $this->assertNotFalse($at, $needle);
                $this->assertGreaterThan($start, $at, $needle);
                $this->assertLessThan($closedAt, $at, $needle . ' is outside #leadPage');
            }
        }
    }

    public function test_the_dark_button_is_change_status_at_every_status(): void
    {
        $admin = $this->user();
        foreach (['new', 'contacted', 'quoted', 'negotiation', 'lost'] as $status) {
            $lead = $this->lead(['status' => $status, 'lost_reason' => $status === 'lost' ? 'price' : null]);
            $html = $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertOk()->getContent();
            $this->assertStringContainsString('class="lx-btn main" data-bs-toggle="dropdown"', $html, $status);
            $this->assertStringContainsString('</i>Change status<i class="bi bi-chevron-down"', $html, $status);
            $this->assertStringNotContainsString('Mark as contacted', $html);
        }
        // A confirmed lead still has the button (its booking and invoice actions sit beside it when they apply)
        $won = $this->lead(['status' => 'won']);
        $this->actingAs($admin)->get(route('admin.leads.show', $won))->assertOk()->assertSee('Change status');
        $lost = $this->lead(['status' => 'lost', 'lost_reason' => 'price']);
        $this->actingAs($admin)->get(route('admin.leads.show', $lost))->assertOk()->assertSee('ld-ps done lost', false);
    }

    public function test_the_progress_strip_is_clickable(): void
    {
        $lead = $this->lead(['status' => 'quoted']);
        $html = $this->actingAs($this->user())->get(route('admin.leads.show', $lead))->assertOk()->getContent();
        $this->assertStringContainsString('id="ldStripForm"', $html);
        $this->assertStringContainsString('Click a step to change the status', $html);
        foreach (['new', 'contacted'] as $step) {
            $this->assertStringContainsString('type="submit" name="status" value="' . $step . '" form="ldStripForm" class="ld-ps', $html);
        }
        $this->assertStringNotContainsString('name="status" value="quoted" form="ldStripForm"', $html);   // the current step is not a button
        $this->assertMatchesRegularExpression('/class="ld-ps[^"]*is-click" data-won/', $html);                 // Confirmed = the won flow
        $this->assertStringContainsString('data-bs-target="#lostModal" title="Mark this lead Lost"', $html);
        $this->assertStringNotContainsString('data-confirm="Reopen', $html);

        $won = $this->lead(['status' => 'won']);
        $closed = $this->actingAs($this->user())->get(route('admin.leads.show', $won))->assertOk()->getContent();
        $this->assertStringContainsString('form="ldStripForm"', $closed);
        $this->assertStringContainsString('data-confirm="Reopen this lead at', $closed);       // same question as the old bar
        $this->assertStringNotContainsString('class="ld-ps-lost"', $closed);                    // a closed lead has no Lost button
    }

    public function test_negotiation_only_shows_in_the_strip_once_the_lead_has_been_there(): void
    {
        $admin = $this->user();
        $strip = fn (Lead $l) => substr((string) str($this->actingAs($admin)->get(route('admin.leads.show', $l))->getContent())->after('class="ld-prog'), 0, 6000);
        $label = '<div class="l">Negotiation</div>';

        // Never in negotiation: not in the progress bar (it stays in the status menu)
        $lead = $this->lead(['status' => 'quoted']);
        $this->assertStringNotContainsString($label, $strip($lead));
        $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertSee('<b>Negotiation</b>', false);

        // In negotiation now: shown
        $now = $this->lead(['status' => 'negotiation']);
        $this->assertStringContainsString($label, $strip($now));

        // Chosen once, then moved on (back to Contacted, or on to Confirmed / Lost): still shown
        foreach (['contacted', 'won', 'lost'] as $later) {
            $l = $this->lead(['status' => 'quoted']);
            $this->actingAs($admin)->patch(route('admin.leads.status', $l), ['status' => 'negotiation'])->assertSessionHasNoErrors();
            $this->actingAs($admin)->patch(route('admin.leads.status', $l), ['status' => 'contacted'])->assertSessionHasNoErrors();
            if ($later !== 'contacted') {
                $l->refresh()->update(['status' => $later, 'lost_reason' => $later === 'lost' ? 'price' : null]);
            }
            $this->assertStringContainsString($label, $strip($l->fresh()), $later);
        }

        // Choosing Negotiation from the status menu / strip adds it for good
        $via = $this->lead(['status' => 'quoted']);
        $this->actingAs($admin)->patch(route('admin.leads.status', $via), ['status' => 'negotiation'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->patch(route('admin.leads.status', $via), ['status' => 'quoted'])->assertSessionHasNoErrors();
        $this->assertSame('quoted', $via->fresh()->status);
        $this->assertStringContainsString($label, $strip($via->fresh()));
    }

    public function test_strip_steps_are_locked_or_hidden_without_permission(): void
    {
        $lead = $this->lead(['status' => 'quoted']);
        $staff = $this->user('staff', ['leads.view']);
        $html = $this->actingAs($staff)->get(route('admin.leads.show', $lead))->assertOk()->getContent();
        $this->assertStringNotContainsString('id="ldStripForm"', $html);
        $this->assertStringNotContainsString('form="ldStripForm"', $html);
        $this->assertStringContainsString("You don't have permission to change the status.", str_replace('&#039;', "'", $html));
        $this->assertStringNotContainsString('Click a step to change the status', $html);

        $open = $this->lead(['status' => 'negotiation']);
        $this->invoiceFor($open);
        $inv = $this->actingAs($this->user())->get(route('admin.leads.show', $open))->assertOk()->getContent();
        $this->assertStringNotContainsString('name="status" value="contacted" form="ldStripForm"', $inv);   // working steps locked
        $this->assertStringContainsString('Invoiced: this step is locked', $inv);
        $this->assertMatchesRegularExpression('/class="ld-ps[^"]*is-click" data-won/', $inv);                  // Confirmed stays available
    }

    public function test_the_log_form_sits_on_the_overview_under_the_enquiry_card(): void
    {
        $lead = $this->lead();
        $html = $this->actingAs($this->user())->get(route('admin.leads.show', $lead))->assertOk()->getContent();
        $enquiry = strpos($html, 'id="ov-enquiry"');
        $log = strpos($html, 'id="ld-log"');
        $rates = strpos($html, 'bi-list-check"></i>Requirements and rates');
        $this->assertNotFalse($log);
        $this->assertTrue($enquiry < $log && $log < $rates, 'The log card belongs between the enquiry card and the requirements card');
        $this->assertStringContainsString('id="ldComposer"', $html);
        $this->assertStringContainsString('action="' . route('admin.leads.activity', $lead) . '"', $html);

        // Without the permission to log, the card is not there
        $staff = $this->user('staff', ['leads.view']);
        $this->actingAs($staff)->get(route('admin.leads.show', $lead))->assertOk()->assertDontSee('id="ldComposer"', false);
    }

    public function test_activity_tab_returns_the_timeline_and_composer(): void
    {
        $lead = $this->lead();
        $lead->log('note', 'First enquiry text');
        foreach (range(1, 10) as $i) {
            $lead->log('call', "Phone call {$i}");
        }
        $r = $this->actingAs($this->user())->get(route('admin.leads.tab-activity', $lead))->assertOk();
        $r->assertDontSee('id="ldComposer"', false)->assertSee('id="ldTimeline"', false)->assertSee('data-log="note"', false)->assertSee('Show all 11 activities')
            ->assertSee('Phone call 10')->assertDontSee('<html', false);
    }

    public function test_activity_tab_masks_contacts_and_leaves_other_leads_out(): void
    {
        $lead = $this->lead();
        $lead->log('note', 'Please call +977 9812345234 or mail ram@pathtest.org');
        $other = $this->lead(['contact_name' => 'Somebody Else', 'email' => 'else@elsewhere.org']);
        $other->log('note', 'ZzOtherLeadNoteZz');

        $staff = $this->user('staff', ['leads.view', 'leads.view_all']);
        $r = $this->actingAs($staff)->get(route('admin.leads.tab-activity', $lead))->assertOk();
        $r->assertDontSee('ram@pathtest.org')->assertDontSee('9812345234')->assertDontSee('ZzOtherLeadNoteZz');

        $see = $this->user('staff', ['leads.view', 'leads.view_all', 'guests.see_contacts']);
        $this->actingAs($see)->get(route('admin.leads.tab-activity', $lead))->assertOk()->assertSee('ram@pathtest.org');
    }

    public function test_tab_endpoints_are_denied_without_permission_or_lead_visibility(): void
    {
        $mine = $this->user('staff', ['leads.view']);
        $theirs = $this->lead(['assigned_to' => $this->user('staff', ['leads.view'])->id]);
        $theirs->log('note', 'Private to another owner');
        $free = $this->lead();                                             // unassigned: anyone who can see leads may open it
        $free->log('note', 'Open note');

        foreach (['activity', 'stays', 'journey'] as $t) {
            $this->actingAs($mine)->get(route('admin.leads.tab-' . $t, $theirs))->assertForbidden();
        }
        $this->actingAs($mine)->get(route('admin.leads.tab-activity', $free))->assertOk()->assertSee('Open note');

        $noLeads = $this->user('staff', ['bookings.view']);
        $this->actingAs($noLeads)->get(route('admin.leads.tab-activity', $free))->assertForbidden();

        $assigned = $this->lead(['assigned_to' => $mine->id]);
        $this->actingAs($mine)->get(route('admin.leads.tab-activity', $assigned))->assertOk();
        // never another lead's data
        $this->actingAs($mine)->get(route('admin.leads.tab-activity', $assigned))->assertDontSee('Open note')->assertDontSee('Private to another owner');
    }

    public function test_stays_and_journey_tabs(): void
    {
        $lead = $this->lead();
        $admin = $this->user();
        $this->actingAs($admin)->get(route('admin.leads.tab-stays', $lead))->assertOk()->assertSee('No stays yet');
        $this->actingAs($admin)->get(route('admin.leads.tab-journey', $lead))->assertNotFound();   // no website visit recorded

        $vs = VisitorSession::create(['visitor_key' => 'v2', 'session_key' => 's2', 'source' => 'organic']);
        $lead->update(['visitor_session_id' => $vs->id]);
        $this->actingAs($admin)->get(route('admin.leads.tab-journey', $lead->fresh()))->assertOk()->assertSee('Came from');
    }

    public function test_alert_banner_sits_above_the_tabs_with_fix_buttons(): void
    {
        $lead = $this->lead(['status' => 'contacted', 'next_follow_up_at' => now()->subDays(2)]);
        $html = $this->actingAs($this->user())->get(route('admin.leads.show', $lead))->assertOk()
            ->assertSee('Follow-up was due')->assertSee('Log a call')->assertSee('Send reminder')->getContent();
        $this->assertLessThan(strpos($html, 'class="ld-tabs"'), strpos($html, 'ld-attn warn'), 'banner comes before the tabs');
        $this->assertLessThan(strpos($html, 'ld-attn warn'), strpos($html, 'class="ld-facts"'), 'banner comes after the facts card');

        $decision = $this->lead(['status' => 'negotiation', 'expected_decision_date' => now()->subDay()->toDateString()]);
        $this->actingAs($this->user())->get(route('admin.leads.show', $decision))->assertSee('Decision was due');
    }

    public function test_email_icon_is_greyed_without_an_address(): void
    {
        $lead = $this->lead(['email' => null]);
        $this->actingAs($this->user())->get(route('admin.leads.show', $lead))->assertOk()->assertSee('This lead has no email address')->assertDontSee('id="emailModal"', false);
        $with = $this->lead();
        $this->actingAs($this->user())->get(route('admin.leads.show', $with))->assertSee('data-email-compose', false)->assertSee('id="emailModal"', false);
    }

    public function test_the_quote_tab_still_opens_first_at_proforma_sent(): void
    {
        $lead = $this->lead(['status' => 'quoted']);
        $html = $this->actingAs($this->user())->get(route('admin.leads.show', $lead))->getContent();
        $this->assertMatchesRegularExpression('/class="tab-pane fade show active" id="tab-quote"/', $html);
        $this->assertDoesNotMatchRegularExpression('/class="tab-pane fade show active" id="tab-overview"/', $html);
    }
    private function invoiceFor(Lead $lead): void
    {
        \App\Models\Invoice::create([
            'lead_id' => $lead->id, 'type' => 'internal', 'number' => 'INV-2027-' . random_int(1000, 9999), 'issue_date' => today(),
            'items' => [], 'subtotal' => 1000, 'discount' => 0, 'service_charge_rate' => 0, 'service_charge' => 0, 'tax_rate' => 0, 'tax' => 0,
            'tax_label' => 'VAT', 'total' => 1000, 'tax_exempt' => false, 'lead_snapshot' => ['contact_name' => 'Ram'],
        ]);
    }

    public function test_the_stage_pill_is_a_dropdown_with_every_stage(): void
    {
        $lead = $this->lead(['status' => 'quoted']);
        $r = $this->actingAs($this->user())->get(route('admin.leads.show', $lead))->assertOk();
        $r->assertSee('class="lx-pill ld-pill-btn"', false)->assertSee('bi-chevron-down caret', false)->assertSee('Change status to');
        $html = $r->getContent();
        foreach (['New', 'Contacted', 'Proforma Sent', 'Negotiation', 'Confirmed', 'Lost'] as $label) {
            $this->assertStringContainsString('<b>' . $label . '</b>', $html);
        }
        $this->assertSame(2, substr_count($html, 'ld-st-opt is-now'));               // the current status is marked (pill menu + Change status menu)
        $this->assertStringContainsString('name="status" value="negotiation"', $html);  // steps post to leads.status
        $this->assertStringContainsString('name="status" value="new"', $html);
        $this->assertStringContainsString('class="ld-st-opt" data-won', $html);          // Confirmed = the won flow
        $this->assertStringContainsString('class="ld-st-opt" data-bs-toggle="modal" data-bs-target="#lostModal"', $html);
        $this->assertStringNotContainsString('data-confirm="Reopen', $html);            // open lead: no reopen question
    }

    public function test_a_closed_lead_reopens_from_the_menu_with_a_question(): void
    {
        foreach (['won', 'lost'] as $status) {
            $lead = $this->lead(['status' => $status, 'lost_reason' => $status === 'lost' ? 'price' : null]);
            $html = $this->actingAs($this->user())->get(route('admin.leads.show', $lead))->assertOk()->getContent();
            $this->assertSame(2, substr_count($html, 'ld-st-opt is-now'));
            $this->assertStringContainsString('data-confirm="Reopen this lead at', $html);
            $this->assertStringContainsString('name="status" value="contacted"', $html);
        }
    }

    public function test_without_the_status_permission_the_pill_is_plain(): void
    {
        $lead = $this->lead(['status' => 'quoted']);
        $staff = $this->user('staff', ['leads.view']);
        $this->actingAs($staff)->get(route('admin.leads.show', $lead))->assertOk()
            ->assertDontSee('Change status to')->assertDontSee('class="lx-pill ld-pill-btn"', false)->assertDontSee('class="dropdown-menu ld-st-menu"', false);
    }

    public function test_an_invoiced_lead_only_offers_confirmed_and_lost_or_a_locked_pill(): void
    {
        $open = $this->lead(['status' => 'negotiation']);
        $this->invoiceFor($open);
        $html = $this->actingAs($this->user())->get(route('admin.leads.show', $open))->assertOk()->getContent();
        $this->assertStringContainsString('Change status to', $html);
        $this->assertStringContainsString('ld-st-opt is-off', $html);                        // the working steps are locked
        $this->assertStringNotContainsString('name="status" value="contacted"', $html);
        $this->assertStringContainsString('class="ld-st-opt" data-won', $html);              // Confirmed / Lost still selectable
        $this->assertStringContainsString('data-bs-target="#lostModal"', $html);

        $won = $this->lead(['status' => 'won']);
        $this->invoiceFor($won);
        $this->actingAs($this->user())->get(route('admin.leads.show', $won))->assertOk()
            ->assertDontSee('Change status to')->assertDontSee('class="lx-pill ld-pill-btn"', false)->assertSee('bi-lock-fill', false);
    }
}
