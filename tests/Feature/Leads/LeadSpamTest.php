<?php

namespace Tests\Feature\Leads;

use App\Models\Lead;
use App\Models\Proforma;
use App\Models\User;
use App\Services\LeadAlertService;
use App\Services\SpamDetector;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Junk website enquiries are detected, filed in the Spam tab, and kept out of the pipeline. */
class LeadSpamTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(string $role = 'staff', array $permissions = []): User
    {
        return User::create([
            'name' => 'U ' . uniqid(), 'email' => uniqid('sp') . '@example.test', 'password' => bcrypt('password'),
            'role' => $role, 'permissions' => $permissions, 'is_active' => true,
        ]);
    }

    private function lead(array $extra = []): Lead
    {
        return Lead::create($extra + ['contact_name' => 'Asha Rai', 'email' => 'asha@example.test', 'enquiry_type' => 'conference', 'source' => 'website_conference', 'status' => 'new', 'priority' => 'warm']);
    }

    private function conferencePost(array $extra = [])
    {
        return $this->post(route('conference.inquiry'), $extra + [
            'name' => 'Asha Rai', 'email' => 'asha@example.test', 'phone' => '+243 81 555 0100', 'company' => 'Rainforest Foundation',
            'guests_count' => 40, 'message' => 'We would like to hold a two day workshop for forty people in March.',
        ]);
    }

    public function test_the_random_names_from_the_junk_enquiries_are_spam(): void
    {
        foreach ([['YtfpRtpQKxXDwZicrxrwSf', 'Cpeer LLC'], ['qJxxcROIOGVUdplkV', 'Vuyesm LLC'], ['IhchalDmnSCOnNJGXfIXAT', 'Lnzltd LLC'], ['FFhHSismiOBkLcZww', 'Lhtptsc LLC'], ['iAQxMbmQNDySqYsOY', 'Jpyksrdol LLC']] as [$name, $org]) {
            $r = SpamDetector::check(['name' => $name, 'organization' => $org, 'email' => 'x@example.test', 'message' => 'Need a conference hall for 83 people']);
            $this->assertTrue($r['spam'], "$name should be spam");
        }
    }

    public function test_real_enquiries_are_not_spam(): void
    {
        foreach ([
            ['Jean-Baptiste Mbuyi', 'Rainforest Foundation'], ['Ntumba Tshisekedi', 'Mpoyi SARL'], ['Christophe Nkurunziza', 'NGO Mbwambo'],
            ['McDonald Smith', 'Acme LLC'], ['Binod Giri', ''], ['Amina Mwamba-Kalala', 'Ministère de la Santé'], ['MARIE LOUISE KABEYA', 'UNICEF'],
        ] as [$name, $org]) {
            $r = SpamDetector::check(['name' => $name, 'organization' => $org, 'email' => 'person@example.org', 'phone' => '+243815550100', 'message' => 'We would like to book a conference room for a workshop.']);
            $this->assertFalse($r['spam'], "$name / $org should not be spam: " . implode(' ', $r['reasons']));
        }
    }

    public function test_other_signals(): void
    {
        $this->assertTrue(SpamDetector::check(['name' => 'Tom Lee', 'message' => 'Cheap SEO and backlinks for your site, visit www.x.com now'])['spam']);
        $this->assertTrue(SpamDetector::check(['name' => 'Tom Lee', 'email' => 'tom@mailinator.com', 'message' => 'Hello there, a room please'])['spam']);
        $this->assertTrue(SpamDetector::check(['name' => 'Tom Lee', 'message' => 'See https://a.example and https://b.example'])['spam'] === false); // two links alone are only 2 points
        $this->assertFalse(SpamDetector::check(['name' => 'Tom Lee', 'message' => 'Please call me about a room for the weekend'])['spam']);
    }

    public function test_a_spam_enquiry_is_filed_without_alert_conversion_or_inquiry(): void
    {
        $alerts = \Mockery::mock(LeadAlertService::class);
        $alerts->shouldNotReceive('newLead');
        $this->app->instance(LeadAlertService::class, $alerts);

        $before = \App\Models\ConferenceInquiry::count();
        $this->conferencePost(['name' => 'YtfpRtpQKxXDwZicrxrwSf', 'company' => 'Cpeer LLC'])->assertSessionHas('conference_success');

        $lead = Lead::where('contact_name', 'YtfpRtpQKxXDwZicrxrwSf')->firstOrFail();
        $this->assertTrue($lead->isSpam());
        $this->assertNull($lead->spam_by);
        $this->assertNull($lead->next_follow_up_at);
        $this->assertSame($before, \App\Models\ConferenceInquiry::count());
        $this->assertTrue($lead->activities()->where('type', 'system')->where('body', 'like', 'Filed as spam automatically%')->exists());
    }

    public function test_a_real_enquiry_still_alerts_and_creates_the_inquiry(): void
    {
        $alerts = \Mockery::mock(LeadAlertService::class);
        $alerts->shouldReceive('newLead')->once();
        $this->app->instance(LeadAlertService::class, $alerts);

        $before = \App\Models\ConferenceInquiry::count();
        $this->conferencePost(['name' => 'Amina Mwamba'])->assertSessionHas('conference_success');
        $this->assertFalse(Lead::where('contact_name', 'Amina Mwamba')->firstOrFail()->isSpam());
        $this->assertSame($before + 1, \App\Models\ConferenceInquiry::count());
    }

    public function test_the_honeypot_and_a_too_fast_form_are_spam(): void
    {
        $this->conferencePost(['name' => 'Normal Person', SpamDetector::HONEYPOT => 'http://spam.example'])->assertSessionHas('conference_success');
        $this->assertTrue(Lead::where('contact_name', 'Normal Person')->firstOrFail()->isSpam());

        $this->conferencePost(['name' => 'Quick Person', SpamDetector::STAMP => SpamDetector::stamp()])->assertSessionHas('conference_success');
        $this->assertTrue(Lead::where('contact_name', 'Quick Person')->firstOrFail()->isSpam());

        $stamp = SpamDetector::stamp();
        $this->travel(5)->seconds();
        $this->conferencePost(['name' => 'Slow Person', SpamDetector::STAMP => $stamp]);
        $this->assertFalse(Lead::where('contact_name', 'Slow Person')->firstOrFail()->isSpam());
    }

    public function test_spam_is_hidden_from_the_pipeline_and_shown_in_the_spam_tab(): void
    {
        $spam = $this->lead(['contact_name' => 'ZzSpamLeadZz']);
        $spam->markSpam('test');
        $real = $this->lead(['contact_name' => 'ZzRealLeadZz']);
        $admin = $this->user('super_admin');

        $all = $this->actingAs($admin)->get(route('admin.leads.index', ['search' => 'Zz']))->assertOk();
        $all->assertSee('ZzRealLeadZz')->assertDontSee('ZzSpamLeadZz');

        $tab = $this->actingAs($admin)->get(route('admin.leads.index', ['status' => 'spam']))->assertOk();
        $tab->assertSee('ZzSpamLeadZz')->assertDontSee('ZzRealLeadZz');

        $this->actingAs($admin)->get(route('admin.leads.show', $spam))->assertOk()->assertSee('This lead is filed as spam')->assertSee('Not spam');
        $this->actingAs($admin)->get(route('admin.leads.show', $real))->assertOk()->assertSee('Mark as spam')->assertDontSee('This lead is filed as spam');

        $this->assertFalse(Lead::visibleTo($admin)->whereKey($spam->id)->exists());
        $this->assertTrue(Lead::visibleTo($admin, true)->spam()->whereKey($spam->id)->exists());
        $this->assertFalse(Lead::needsAttention()->whereKey($spam->id)->exists());
    }

    public function test_only_a_super_admin_can_mark_spam_but_staff_can_restore(): void
    {
        $lead = $this->lead();
        $staff = $this->user('staff', ['leads.view', 'leads.edit', 'leads.delete', 'leads.view_all']);
        $admin = $this->user('super_admin');

        $this->actingAs($staff)->post(route('admin.leads.spam', $lead))->assertForbidden();
        $this->assertFalse($lead->fresh()->isSpam());
        $this->actingAs($staff)->get(route('admin.leads.show', $lead))->assertOk()->assertDontSee('Mark as spam');

        $this->actingAs($admin)->post(route('admin.leads.spam', $lead))->assertRedirect();
        $lead->refresh();
        $this->assertTrue($lead->isSpam());
        $this->assertSame($admin->id, (int) $lead->spam_by);

        $this->actingAs($staff)->delete(route('admin.leads.spam.restore', $lead))->assertRedirect();
        $lead->refresh();
        $this->assertFalse($lead->isSpam());
        $this->assertNotNull($lead->next_follow_up_at);
        $this->assertSame(2, $lead->activities()->where('type', 'system')->count());
    }

    public function test_a_lead_with_a_proforma_or_won_cannot_be_marked_spam(): void
    {
        $won = $this->lead(['status' => 'won']);
        $staff = $this->user('super_admin');
        $this->actingAs($staff)->post(route('admin.leads.spam', $won))->assertSessionHas('error');
        $this->assertFalse($won->fresh()->isSpam());
    }

    public function test_without_edit_permission_nothing_changes(): void
    {
        $lead = $this->lead();
        $viewer = $this->user('staff', ['leads.view']);
        $this->actingAs($viewer)->post(route('admin.leads.spam', $lead))->assertForbidden();
        $this->assertFalse($lead->fresh()->isSpam());
    }

    public function test_delete_all_spam_needs_delete_permission(): void
    {
        $a = $this->lead(['contact_name' => 'Aa']); $a->markSpam('t');
        $b = $this->lead(['contact_name' => 'Bb']);
        $editor = $this->user('staff', ['leads.view', 'leads.edit']);
        $this->actingAs($editor)->delete(route('admin.leads.spam.purge'))->assertForbidden();
        $this->assertNotNull(Lead::find($a->id));

        $admin = $this->user('super_admin');
        $this->actingAs($admin)->delete(route('admin.leads.spam.purge'))->assertRedirect();
        $this->assertNull(Lead::find($a->id));
        $this->assertNotNull(Lead::find($b->id));
    }

    public function test_the_scan_command_files_old_junk_but_not_touched_leads(): void
    {
        $junk = $this->lead(['contact_name' => 'qJxxcROIOGVUdplkV', 'organization' => 'Vuyesm LLC']);
        $quoted = $this->lead(['contact_name' => 'iAQxMbmQNDySqYsOY', 'organization' => 'Jpyksrdol LLC']);
        Proforma::unguarded(fn () => \DB::table('proformas')->insert(['lead_id' => $quoted->id, 'number' => 'PF-T-' . uniqid(), 'issue_date' => today(), 'items' => '[]', 'created_at' => now(), 'updated_at' => now()]));
        $real = $this->lead(['contact_name' => 'Amina Mwamba']);
        $phone = $this->lead(['contact_name' => 'IhchalDmnSCOnNJGXfIXAT', 'source' => 'phone']);

        $this->artisan('leads:mark-spam')->assertSuccessful();
        $this->assertFalse($junk->fresh()->isSpam(), 'dry run changes nothing');

        $this->artisan('leads:mark-spam', ['--apply' => true])->assertSuccessful();
        $this->assertTrue($junk->fresh()->isSpam());
        $this->assertFalse($quoted->fresh()->isSpam());
        $this->assertFalse($real->fresh()->isSpam());
        $this->assertFalse($phone->fresh()->isSpam());
    }
}
