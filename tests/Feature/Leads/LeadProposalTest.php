<?php

namespace Tests\Feature\Leads;

use App\Models\Lead;
use App\Models\LeadActivityFile;
use App\Models\LeadProposal;
use App\Models\LeadStatusTrigger;
use App\Models\Proforma;
use App\Models\RateType;
use App\Models\RoomType;
use App\Models\User;
use App\Services\LeadFiles;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Stage 2 of the client lifecycle, "Service proposal submitted": the lead page's Proposal tab (by email / physical delivery) and rate types. */
class LeadProposalTest extends TestCase
{
    use DatabaseTransactions;

    public array $pushed = [];
    public bool $fail = false;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::fake();
        $t = $this;
        $this->app->instance(LeadFiles::class, new class($t) extends LeadFiles {
            public function __construct(private $t) {}
            protected function push(UploadedFile $file, string $folder): array
            {
                if ($this->t->fail) {
                    throw new \RuntimeException('cloudinary down');
                }
                $id = $folder . '/' . uniqid();
                $this->t->pushed[] = $id;
                return ['public_id' => $id, 'resource_type' => 'image', 'format' => strtolower($file->getClientOriginalExtension()), 'bytes' => $file->getSize()];
            }
            public function signedUrl(LeadActivityFile $f): string { return 'https://api.cloudinary.test/private/' . $f->public_id; }
            protected function remove(string $publicId, string $resourceType): void { $this->t->pushed = array_values(array_diff($this->t->pushed, [$publicId])); }
        });
    }

    private function user(string $role = 'super_admin', array $permissions = []): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('pp') . '@example.test', 'password' => bcrypt('password'),
            'role' => $role, 'permissions' => $permissions, 'is_active' => true]);
    }

    private function recorder(): User
    {
        return $this->user('staff', ['leads.view', 'leads.edit', 'leads.proposal_record', 'leads.proposal_file', 'guests.see_contacts']);
    }

    private function lead(array $extra = []): Lead
    {
        return Lead::create($extra + ['contact_name' => 'Sita Gurung', 'position' => 'Under Secretary', 'organization' => 'Ministry', 'email' => 'sita@example.test',
            'enquiry_type' => 'rooms', 'source' => 'phone', 'status' => 'new', 'priority' => 'warm']);
    }

    private function proforma(Lead $lead, array $extra = []): Proforma
    {
        return Proforma::create($extra + [
            'lead_id' => $lead->id, 'requirement_version' => 1, 'issue_date' => today(), 'valid_until' => today()->addDays(10),
            'items' => [['category' => 'room', 'description' => 'Deluxe Room', 'qty_label' => '2 × 2 nights', 'quantity' => 2, 'duration' => 2, 'unit_price' => 100, 'amount' => 400],
                ['category' => 'hall', 'description' => 'Main hall', 'qty_label' => '1 × 1 day', 'quantity' => 1, 'duration' => 1, 'unit_price' => 500, 'amount' => 500]],
            'subtotal' => 900, 'discount' => 0, 'service_charge_rate' => 0, 'service_charge' => 0, 'tax_rate' => 0, 'tax' => 0, 'tax_label' => 'VAT', 'total' => 900, 'tax_exempt' => false,
        ]);
    }

    private function emailData(array $extra = []): array
    {
        return $extra + [
            'channel' => 'email', 'occurred_at' => today()->toDateString(),
            'recipients' => [['name' => 'Sita Gurung', 'title' => 'Under Secretary', 'email' => 'sita@example.test'], ['name' => 'Paul Mbuyi', 'title' => 'Finance Manager', 'email' => 'paul@example.test']],
            'rooms' => ['Deluxe'], 'services' => ['Breakfast', 'Airport shuttle'],
        ];
    }

    private function physicalData(array $extra = []): array
    {
        return $extra + [
            'channel' => 'physical', 'occurred_at' => now()->subHour()->format('Y-m-d\TH:i'), 'delivered_by' => 'Joseph Kabila',
            'receiver_name' => 'Mr Tshibangu', 'receiver_title' => 'Head of Procurement', 'summary' => 'Corporate rate, breakfast included.',
            'proof' => UploadedFile::fake()->image('receipt.jpg'),
        ];
    }

    private function record(User $u, Lead $lead, array $data)
    {
        return $this->actingAs($u)->post(route('admin.leads.proposals.store', $lead), $data);
    }

    // ── Permissions ─────────────────────────────────────────────

    public function test_recording_and_opening_files_are_opt_in_extras(): void
    {
        $this->assertArrayHasKey('proposal_record', Permissions::EXTRAS['leads']);
        $this->assertArrayHasKey('proposal_file', Permissions::EXTRAS['leads']);
        $this->assertArrayHasKey('rate_types', Permissions::EXTRAS['settings']);
        foreach (['store', 'update', 'status', 'destroy'] as $a) {
            $this->assertSame(['leads', 'proposal_record'], Permissions::forRoute("admin.leads.proposals.{$a}"), $a);
        }
        $this->assertSame(['leads', 'proposal_file'], Permissions::forRoute('admin.leads.proposals.file'));
        foreach (['store', 'update', 'destroy'] as $a) {
            $this->assertSame(['settings', 'rate_types'], Permissions::forRoute("admin.settings.rate-types.{$a}"), $a);
        }

        $lead = $this->lead();
        $plain = $this->user('staff', ['leads.view', 'leads.edit']);   // existing staff: leads, but not the extra
        $this->record($plain, $lead, $this->emailData())->assertForbidden();
        $this->assertSame(0, $lead->proposals()->count());

        $this->record($this->recorder(), $lead, $this->emailData())->assertRedirect();
        $this->record($this->user(), $lead, $this->emailData())->assertRedirect();   // the super admin always can
        $this->assertSame(2, $lead->proposals()->count());
    }

    public function test_everyone_who_opens_the_lead_sees_the_tab_but_only_recorders_get_the_buttons(): void
    {
        $lead = $this->lead();
        $this->actingAs($this->user('staff', ['leads.view']))->get(route('admin.leads.show', $lead))->assertOk()
            ->assertSee('id="tab-proposal"', false)->assertSee('Service proposal submitted')
            ->assertDontSee('id="ppNewBtn"', false)->assertDontSee('id="ppFormEmail"', false);

        $this->actingAs($this->recorder())->get(route('admin.leads.show', $lead))->assertOk()
            ->assertSee('id="ppNewBtn"', false)->assertSee('id="ppFormEmail"', false)->assertSee('id="ppFormPhys"', false);
    }

    // ── By email ────────────────────────────────────────────────

    public function test_an_email_proposal_is_recorded_with_recipients_rate_and_attachments(): void
    {
        $lead = $this->lead();
        $pf = $this->proforma($lead);
        $rate = RateType::where('name', 'Corporate rate')->first();
        $me = $this->recorder();

        $this->record($me, $lead, $this->emailData([
            'proforma_id' => $pf->id, 'rate_type_id' => $rate->id, 'valid_until' => today()->addDays(10)->toDateString(), 'status' => 'opened',
            'files' => [UploadedFile::fake()->createWithContent('rate-card.pdf', '%PDF-1.4 x'), UploadedFile::fake()->image('brochure.jpg')],
        ]))->assertRedirect()->assertSessionHas('success');

        $p = $lead->proposals()->with('files')->first();
        $this->assertSame('email', $p->channel);
        $this->assertSame($pf->number, $p->reference);
        $this->assertSame('Corporate rate −15%', $p->rate_type_name);
        $this->assertSame(['Deluxe'], $p->rooms);
        $this->assertSame(['Breakfast', 'Airport shuttle'], $p->services);   // a service typed in by hand is kept
        $this->assertSame('opened', $p->status);
        $this->assertSame($me->id, $p->created_by);
        $this->assertSame(['Sita Gurung', 'Paul Mbuyi'], array_column($p->recipients, 'name'));
        $this->assertSame('Finance Manager', $p->recipients[1]['title']);
        $this->assertCount(2, $p->files);
        $this->assertSame(['attachment'], $p->files->pluck('kind')->unique()->values()->all());
        $this->assertCount(2, $this->pushed);

        $this->assertDatabaseHas('lead_activities', ['lead_id' => $lead->id, 'type' => 'proposal']);
        $this->assertStringContainsString('Sita Gurung, Paul Mbuyi', $lead->activities()->where('type', 'proposal')->first()->body);
    }

    public function test_recording_a_proposal_moves_the_lead_and_notes_the_contact(): void
    {
        $lead = $this->lead();
        $this->assertSame('new', $lead->status);
        $this->record($this->recorder(), $lead, $this->emailData(['occurred_at' => today()->subDays(2)->toDateString()]))->assertRedirect();

        $lead = $lead->fresh();
        $this->assertSame('quoted', $lead->status);   // New → Proforma Sent through the new "A service proposal is submitted" step
        $this->assertNotNull($lead->last_contacted_at);
        $this->assertTrue($lead->last_contacted_at->isSameDay(today()->subDays(2)));
    }

    public function test_the_new_step_is_seeded_next_to_the_proforma_step(): void
    {
        $this->assertArrayHasKey('proposal_submitted', LeadStatusTrigger::TYPES['progress']['events']);
        $issued = LeadStatusTrigger::where(['type' => 'progress', 'event' => 'proforma_issued'])->first();
        $submitted = LeadStatusTrigger::where(['type' => 'progress', 'event' => 'proposal_submitted'])->first();
        $this->assertNotNull($submitted);
        $this->assertSame($issued->lead_status_id, $submitted->lead_status_id);
        $this->assertSame($issued->from_keys, $submitted->from_keys);
    }

    public function test_an_email_proposal_needs_a_recipient_with_a_name_and_a_valid_address(): void
    {
        $lead = $this->lead();
        $me = $this->recorder();

        $this->record($me, $lead, $this->emailData(['recipients' => []]))->assertSessionHasErrors('recipients', null, 'proposal');
        $this->record($me, $lead, $this->emailData(['recipients' => [['name' => '', 'title' => '', 'email' => 'x@example.test']]]))->assertSessionHasErrors('recipients.0.name', null, 'proposal');
        $this->record($me, $lead, $this->emailData(['recipients' => [['name' => 'Sita', 'title' => '', 'email' => 'not-an-email']]]))->assertSessionHasErrors('recipients.0.email', null, 'proposal');
        $this->record($me, $lead, $this->emailData(['occurred_at' => today()->addDays(3)->toDateString()]))->assertSessionHasErrors('occurred_at', null, 'proposal');
        $this->record($me, $lead, $this->emailData(['valid_until' => today()->subDays(3)->toDateString()]))->assertSessionHasErrors('valid_until', null, 'proposal');
        $this->record($me, $lead, $this->emailData(['status' => 'read']))->assertSessionHasErrors('status', null, 'proposal');

        $this->assertSame(0, $lead->proposals()->count());
        $this->assertSame('new', $lead->fresh()->status);   // nothing recorded, nothing moved
    }

    public function test_blank_recipient_rows_are_ignored_and_a_proforma_of_another_lead_is_refused(): void
    {
        $lead = $this->lead();
        $other = $this->proforma($this->lead(['email' => 'other@example.test']));
        $me = $this->recorder();

        $this->record($me, $lead, $this->emailData(['recipients' => [['name' => 'Sita Gurung', 'title' => '', 'email' => 'sita@example.test'], ['name' => '', 'title' => '', 'email' => '']]]))->assertRedirect();
        $this->assertCount(1, $lead->proposals()->first()->recipients);

        $this->record($me, $lead, $this->emailData(['proforma_id' => $other->id]))->assertSessionHasErrors('proforma_id', null, 'proposal');
    }

    public function test_the_status_is_set_by_hand_and_logged(): void
    {
        $lead = $this->lead();
        $me = $this->recorder();
        $this->record($me, $lead, $this->emailData());
        $p = $lead->proposals()->first();
        $this->assertSame('sent', $p->status);

        $this->actingAs($me)->patch(route('admin.leads.proposals.status', [$lead, $p]), ['status' => 'awaiting'])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('awaiting', $p->fresh()->status);
        $this->assertStringContainsString('Awaiting feedback', $lead->activities()->where('type', 'proposal')->latest('id')->first()->body);
        $this->actingAs($me)->patch(route('admin.leads.proposals.status', [$lead, $p]), ['status' => 'gone'])->assertSessionHasErrors('status');

        $this->actingAs($this->user('staff', ['leads.view', 'leads.edit']))->patch(route('admin.leads.proposals.status', [$lead, $p]), ['status' => 'opened'])->assertForbidden();
        $this->assertSame('awaiting', $p->fresh()->status);
    }

    public function test_an_email_record_can_be_edited_and_its_attachments_changed(): void
    {
        $lead = $this->lead();
        $me = $this->recorder();
        $this->record($me, $lead, $this->emailData(['files' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]]));
        $p = $lead->proposals()->with('files')->first();
        [$keep, $drop] = [$p->files[0], $p->files[1]];
        $this->assertCount(2, $this->pushed);

        $this->actingAs($me)->put(route('admin.leads.proposals.update', [$lead, $p]), $this->emailData([
            'recipients' => [['name' => 'Sita Gurung', 'title' => 'Director', 'email' => 'sita@example.test']], 'rooms' => ['Deluxe', 'Standard'],
            'remove_files' => [$drop->id], 'files' => [UploadedFile::fake()->image('c.jpg')], 'status' => 'awaiting',
        ]))->assertRedirect()->assertSessionHas('success');

        $p = $p->fresh('files');
        $this->assertSame('Director', $p->recipients[0]['title']);
        $this->assertSame(['Deluxe', 'Standard'], $p->rooms);
        $this->assertSame('awaiting', $p->status);
        $this->assertSame(['a.jpg', 'c.jpg'], $p->files->pluck('name')->all());
        $this->assertCount(2, $this->pushed);   // b.jpg is gone from storage, c.jpg is in
        $this->assertDatabaseMissing('lead_proposal_files', ['id' => $drop->id]);
        $this->assertDatabaseHas('lead_proposal_files', ['id' => $keep->id]);
    }

    public function test_a_proposal_of_another_lead_cannot_be_reached_through_this_one(): void
    {
        $a = $this->lead();
        $b = $this->lead(['email' => 'b@example.test']);
        $me = $this->recorder();
        $this->record($me, $a, $this->emailData(['files' => [UploadedFile::fake()->image('a.jpg')]]));
        $p = $a->proposals()->with('files')->first();

        $this->actingAs($me)->patch(route('admin.leads.proposals.status', [$b, $p]), ['status' => 'opened'])->assertNotFound();
        $this->actingAs($me)->delete(route('admin.leads.proposals.destroy', [$b, $p]))->assertNotFound();
        $this->actingAs($me)->get(route('admin.leads.proposals.file', [$b, $p->files[0]]))->assertNotFound();
        $this->actingAs($me)->put(route('admin.leads.proposals.update', [$b, $p]), $this->emailData())->assertNotFound();
        $this->assertSame(1, $a->proposals()->count());
    }

    public function test_a_failed_upload_saves_nothing_and_keeps_what_was_typed(): void
    {
        $lead = $this->lead();
        $this->fail = true;
        $this->record($this->recorder(), $lead, $this->emailData(['files' => [UploadedFile::fake()->image('a.jpg')]]))
            ->assertSessionHas('error')->assertSessionHasInput('recipients');
        $this->assertSame(0, $lead->proposals()->count());
        $this->assertSame('new', $lead->fresh()->status);
    }

    public function test_deleting_a_record_removes_its_files(): void
    {
        $lead = $this->lead();
        $me = $this->recorder();
        $this->record($me, $lead, $this->emailData(['files' => [UploadedFile::fake()->image('a.jpg')]]));
        $p = $lead->proposals()->first();
        $this->assertCount(1, $this->pushed);

        $this->actingAs($me)->delete(route('admin.leads.proposals.destroy', [$lead, $p]))->assertRedirect()->assertSessionHas('success');
        $this->assertSame(0, $lead->proposals()->count());
        $this->assertSame(0, \App\Models\LeadProposalFile::count());
        $this->assertSame([], $this->pushed);
        $this->assertDatabaseHas('lead_activities', ['lead_id' => $lead->id, 'type' => 'proposal', 'body' => 'Proposal record (email) deleted']);
    }

    // ── Physical delivery ───────────────────────────────────────

    public function test_a_delivery_cannot_be_saved_without_its_proof_of_receipt(): void
    {
        $lead = $this->lead();
        $me = $this->recorder();

        $this->record($me, $lead, $this->physicalData(['proof' => null]))->assertSessionHasErrors('proof', null, 'proposal');
        $this->record($me, $lead, $this->physicalData(['proof' => UploadedFile::fake()->create('notes.txt', 3, 'text/plain')]))->assertSessionHasErrors('proof', null, 'proposal');
        $this->record($me, $lead, $this->physicalData(['receiver_name' => '']))->assertSessionHasErrors('receiver_name', null, 'proposal');
        $this->record($me, $lead, $this->physicalData(['receiver_title' => '']))->assertSessionHasErrors('receiver_title', null, 'proposal');
        $this->record($me, $lead, $this->physicalData(['delivered_by' => '']))->assertSessionHasErrors('delivered_by', null, 'proposal');
        $this->record($me, $lead, $this->physicalData(['occurred_at' => now()->addDay()->format('Y-m-d\TH:i')]))->assertSessionHasErrors('occurred_at', null, 'proposal');

        $this->assertSame(0, $lead->proposals()->count());
        $this->assertSame([], $this->pushed);
    }

    public function test_a_delivery_is_recorded_with_its_receiver_and_proof(): void
    {
        $lead = $this->lead();
        $pf = $this->proforma($lead);
        $this->record($this->recorder(), $lead, $this->physicalData(['proforma_id' => $pf->id]))->assertRedirect()->assertSessionHas('success');

        $p = $lead->proposals()->with('files')->first();
        $this->assertSame('physical', $p->channel);
        $this->assertSame('Joseph Kabila', $p->delivered_by);
        $this->assertSame('Mr Tshibangu', $p->receiver_name);
        $this->assertSame('Head of Procurement', $p->receiver_title);
        $this->assertSame($pf->number, $p->reference);
        $this->assertSame('receipt.jpg', $p->proof()->name);
        $this->assertSame('proof', $p->proof()->kind);
        $this->assertNull($p->status);
        $this->assertSame('quoted', $lead->fresh()->status);
        $this->assertStringContainsString('received by Mr Tshibangu (Head of Procurement)', $lead->activities()->where('type', 'proposal')->first()->body);
    }

    public function test_editing_a_delivery_keeps_the_proof_unless_a_new_one_is_sent(): void
    {
        $lead = $this->lead();
        $me = $this->recorder();
        $this->record($me, $lead, $this->physicalData());
        $p = $lead->proposals()->first();
        $firstProof = $p->proof();

        $this->actingAs($me)->put(route('admin.leads.proposals.update', [$lead, $p]), $this->physicalData(['receiver_name' => 'Ms Ilunga', 'proof' => null]))->assertRedirect()->assertSessionHas('success');
        $p = $p->fresh('files');
        $this->assertSame('Ms Ilunga', $p->receiver_name);
        $this->assertSame($firstProof->id, $p->proof()->id);

        $this->actingAs($me)->put(route('admin.leads.proposals.update', [$lead, $p]), $this->physicalData(['proof' => UploadedFile::fake()->image('second.png')]))->assertRedirect();
        $p = $p->fresh('files');
        $this->assertSame('second.png', $p->proof()->name);
        $this->assertCount(1, $p->files);   // the old proof was replaced, not kept beside it
        $this->assertCount(1, $this->pushed);
    }

    public function test_status_is_for_email_proposals_only(): void
    {
        $lead = $this->lead();
        $me = $this->recorder();
        $this->record($me, $lead, $this->physicalData());
        $this->actingAs($me)->patch(route('admin.leads.proposals.status', [$lead, $lead->proposals()->first()]), ['status' => 'opened'])->assertNotFound();
    }

    // ── Opening files ───────────────────────────────────────────

    public function test_files_open_through_a_signed_link_for_those_allowed(): void
    {
        $lead = $this->lead();
        $this->record($this->recorder(), $lead, $this->physicalData());
        $proof = $lead->proposals()->first()->proof();

        $this->actingAs($this->recorder())->get(route('admin.leads.proposals.file', [$lead, $proof]))->assertRedirect('https://api.cloudinary.test/private/' . $proof->public_id);
        $this->actingAs($this->user('staff', ['leads.view', 'leads.proposal_record']))->get(route('admin.leads.proposals.file', [$lead, $proof]))->assertForbidden();

        // The tab links the file only for someone who may open it.
        $url = route('admin.leads.proposals.file', [$lead, $proof]);
        $this->actingAs($this->recorder())->get(route('admin.leads.show', $lead))->assertSee($url, false);
        $this->actingAs($this->user('staff', ['leads.view', 'leads.proposal_record']))->get(route('admin.leads.show', $lead))->assertDontSee($url, false)->assertSee('receipt.jpg');
    }

    // ── An email sent with a proforma records itself ────────────

    public function test_an_email_sent_with_a_proforma_is_recorded_as_a_proposal_by_itself(): void
    {
        $lead = $this->lead();
        $pf = $this->proforma($lead, ['rate_type_id' => RateType::where('name', 'Corporate rate')->value('id'), 'rate_type_name' => 'Corporate rate', 'rate_type_percent' => 15]);
        $me = $this->user();

        $this->actingAs($me)->post(route('admin.leads.emails.store', $lead), [
            'to' => 'sita@example.test', 'subject' => 'Your proposal', 'body' => 'Attached.', 'attach' => "proforma:{$pf->id}",
        ])->assertRedirect()->assertSessionHas('success');

        $p = $lead->proposals()->first();
        $this->assertNotNull($p, 'the email should have been recorded on the Proposal tab');
        $this->assertSame('email', $p->channel);
        $this->assertSame($pf->number, $p->reference);
        $this->assertSame('Corporate rate −15%', $p->rate_type_name);
        $this->assertSame('sita@example.test', $p->recipients[0]['email']);
        $this->assertSame('Sita Gurung', $p->recipients[0]['name']);
        $this->assertSame('Under Secretary', $p->recipients[0]['title']);
        $this->assertSame('sent', $p->status);
        $this->assertContains('Meeting hall', $p->services);
        $this->assertNotNull($p->lead_email_id);
        $this->assertSame('quoted', $lead->fresh()->status);

        $this->actingAs($me)->get(route('admin.leads.show', $lead))->assertOk()->assertSee('Recorded from the email');
    }

    public function test_an_email_without_a_proforma_is_not_a_proposal(): void
    {
        $lead = $this->lead();
        $this->actingAs($this->user())->post(route('admin.leads.emails.store', $lead), ['to' => 'sita@example.test', 'subject' => 'Hello', 'body' => 'Just a hello.'])->assertRedirect();
        $this->assertSame(0, $lead->proposals()->count());
    }

    // ── Sending from the tab ────────────────────────────────────

    public function test_the_tab_has_a_send_button_that_opens_the_email_window_with_the_latest_proforma(): void
    {
        $lead = $this->lead();
        $me = $this->user();

        // no proforma yet: the button is there, but there is nothing to send
        $html = $this->actingAs($me)->get(route('admin.leads.show', $lead))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="ppSendBtn"[^>]*disabled/', $html);
        $this->assertStringContainsString('Generate a proforma on the Quote tab first', $html);

        $this->proforma($lead);
        $latest = $this->proforma($lead, ['requirement_version' => 2]);
        $html = $this->actingAs($me)->get(route('admin.leads.show', $lead))->assertOk()->getContent();
        $this->assertStringContainsString('id="ppSendBtn" data-email-doc="proforma:' . $latest->id . '" data-email-back="proposal"', $html);
        $this->assertStringContainsString('id="emBack"', $html);   // the email window knows where to return to

        // a lead without an address, or staff who may not email, get no button
        $noMail = $this->lead(['email' => null]);
        $this->proforma($noMail);
        $this->actingAs($me)->get(route('admin.leads.show', $noMail))->assertOk()->assertDontSee('id="ppSendBtn"', false);
        $this->actingAs($this->user('staff', ['leads.view']))->get(route('admin.leads.show', $lead))->assertOk()->assertDontSee('id="ppSendBtn"', false);
    }

    public function test_sending_from_the_tab_records_everyone_who_was_copied_and_returns_to_the_tab(): void
    {
        $lead = $this->lead();
        $pf = $this->proforma($lead);

        $res = $this->actingAs($this->user())->post(route('admin.leads.emails.store', $lead), [
            'to' => 'sita@example.test', 'cc' => 'paul@example.test, sita@example.test', 'subject' => 'Your proposal', 'body' => 'Attached.',
            'attach' => "proforma:{$pf->id}", 'back' => 'proposal',
        ]);

        $p = $lead->proposals()->first();
        $this->assertNotNull($p);
        $res->assertRedirect(route('admin.leads.show', $lead) . '#proposal-' . $p->id)->assertSessionHas('success');
        $this->assertSame(['sita@example.test', 'paul@example.test'], array_column($p->recipients, 'email'));   // the To address, then the Cc, each once
        $this->assertSame('Sita Gurung', $p->recipients[0]['name']);
        $this->assertSame('paul@example.test', $p->recipients[1]['name']);   // no name known for a copied address: the address stands in
        $this->assertSame(1, $lead->activities()->where('type', 'email')->count(), 'the email is still on the timeline');
    }

    public function test_the_hotels_own_copy_of_every_email_is_not_a_recipient(): void
    {
        \App\Models\Setting::set('mail_cc_all', 'system@example.test');
        $lead = $this->lead();
        $pf = $this->proforma($lead);

        // staff cannot choose the Cc: the hotel's list is added to what they send
        $this->actingAs($this->user('staff', ['leads.view', 'leads.edit', 'leads.proforma_print']))->post(route('admin.leads.emails.store', $lead), [
            'to' => 'sita@example.test', 'subject' => 'Your proposal', 'body' => 'Attached.', 'attach' => "proforma:{$pf->id}",
        ])->assertRedirect();

        $this->assertSame(['sita@example.test'], array_column($lead->proposals()->first()->recipients, 'email'));
    }

    public function test_the_record_form_can_keep_a_copy_of_the_proforma_pdf(): void
    {
        $lead = $this->lead();
        $pf = $this->proforma($lead);
        $me = $this->recorder();
        $me->update(['permissions' => array_merge($me->permissions, ['leads.proforma_print'])]);

        $this->actingAs($me)->get(route('admin.leads.show', $lead))->assertOk()->assertSee('name="attach_proforma_pdf"', false);

        $this->actingAs($me)->post(route('admin.leads.proposals.store', $lead), $this->emailData(['proforma_id' => $pf->id, 'attach_proforma_pdf' => 1]))->assertRedirect();
        $p = $lead->proposals()->first();
        $this->assertSame(["Proforma-{$pf->number}.pdf"], $p->attachments()->pluck('name')->all());
        $this->assertSame(1, count($this->pushed));

        // without the tick, or without a proforma, nothing is made
        $this->actingAs($me)->post(route('admin.leads.proposals.store', $lead), $this->emailData(['proforma_id' => $pf->id]))->assertRedirect();
        $this->actingAs($me)->post(route('admin.leads.proposals.store', $lead), $this->emailData(['attach_proforma_pdf' => 1]))->assertRedirect();
        $this->assertSame(1, count($this->pushed));

        // editing a record that already has the copy does not add it twice
        $this->actingAs($me)->put(route('admin.leads.proposals.update', [$lead, $p]), $this->emailData(['proforma_id' => $pf->id, 'attach_proforma_pdf' => 1]))->assertRedirect();
        $this->assertSame(1, $p->fresh()->attachments()->count());

        // staff who may not open proformas cannot get the PDF through this form, nor see the tick
        $plain = $this->recorder();
        $this->actingAs($plain)->get(route('admin.leads.show', $lead))->assertOk()->assertDontSee('name="attach_proforma_pdf"', false);
        $this->actingAs($plain)->post(route('admin.leads.proposals.store', $lead), $this->emailData(['proforma_id' => $pf->id, 'attach_proforma_pdf' => 1]))->assertRedirect();
        $this->assertSame(0, $lead->proposals()->latest('id')->first()->attachments()->count());
    }

    // ── Staff who do not see contact details ────────────────────

    public function test_staff_who_cannot_see_contacts_can_only_write_to_the_lead_itself(): void
    {
        $lead = $this->lead();
        $masked = $this->user('staff', ['leads.view', 'leads.edit', 'leads.proposal_record']);

        $this->record($masked, $lead, $this->emailData(['recipients' => [['name' => 'Sita Gurung', 'title' => 'Director', 'email' => 'someone.else@example.test']]]))->assertRedirect();
        $p = $lead->proposals()->first();
        $this->assertCount(1, $p->recipients);
        $this->assertSame('sita@example.test', $p->recipients[0]['email']);   // forced to the lead's own address
        $this->assertSame('Director', $p->recipients[0]['title']);

        $this->actingAs($masked)->get(route('admin.leads.show', $lead))->assertOk()->assertDontSee('sita@example.test');
    }

    // ── Rate types ──────────────────────────────────────────────

    public function test_three_rate_types_are_there_to_start_with(): void
    {
        $this->assertSame(['Public rate', 'Corporate rate', 'Embassy / NGO rate'], RateType::ordered()->pluck('name')->all());
        $this->assertSame('Corporate rate −15%', RateType::where('name', 'Corporate rate')->first()->label());
        $this->assertSame('Public rate', RateType::where('name', 'Public rate')->first()->label());   // no discount, no percentage
        $this->assertSame('Corporate rate', RateType::suggestedFor('corporate')->name);
        $this->assertSame('Embassy / NGO rate', RateType::suggestedFor('ngo')->name);
        $this->assertNull(RateType::suggestedFor('individual'));
        $this->assertNull(RateType::suggestedFor(null));
    }

    public function test_rate_types_are_managed_in_settings_by_those_with_the_extra(): void
    {
        $plain = $this->user('staff', ['settings.view', 'settings.edit']);
        $granted = $this->user('staff', ['settings.view', 'settings.rate_types', 'settings_sections.leads']);   // the card is in the Leads & Analytics section

        $this->actingAs($plain)->postJson(route('admin.settings.rate-types.store'), ['name' => 'Nope', 'discount_percent' => 5])->assertForbidden();
        $this->actingAs($plain)->get(route('admin.settings.index'))->assertOk()->assertDontSee('id="rateTypes"', false);
        $this->actingAs($this->user('staff', ['settings.view', 'settings.rate_types']))->postJson(route('admin.settings.rate-types.store'), ['name' => 'Nope', 'discount_percent' => 5])->assertForbidden();   // without the section tick
        $this->actingAs($granted)->get(route('admin.settings.index'))->assertOk()->assertSee('id="rateTypes"', false)->assertSee('Corporate rate');

        $res = $this->actingAs($granted)->postJson(route('admin.settings.rate-types.store'), ['name' => 'Tour operator rate', 'discount_percent' => 12.5, 'suggested_for' => ['tour_operator', 'travel_agent']])->assertOk()->assertJsonPath('ok', true);
        $rate = RateType::find($res->json('row.id'));
        $this->assertSame('Tour operator rate −12.5%', $rate->label());
        $this->assertSame(['tour_operator', 'travel_agent'], $rate->suggested_for);
        $this->assertSame(4, RateType::ordered()->count());
        $this->assertSame('Tour operator rate', RateType::ordered()->last()->name);

        $this->actingAs($granted)->patchJson(route('admin.settings.rate-types.update', $rate), ['name' => 'Agent rate', 'discount_percent' => 20, 'suggested_for' => []])->assertOk();
        $this->assertSame('Agent rate −20%', $rate->fresh()->label());
        $this->actingAs($granted)->deleteJson(route('admin.settings.rate-types.destroy', $rate))->assertOk();
        $this->assertNull(RateType::find($rate->id));
    }

    public function test_rate_type_input_is_checked(): void
    {
        $admin = $this->user();
        $this->actingAs($admin)->postJson(route('admin.settings.rate-types.store'), ['name' => '', 'discount_percent' => 5])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->actingAs($admin)->postJson(route('admin.settings.rate-types.store'), ['name' => 'Corporate RATE', 'discount_percent' => 5])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->actingAs($admin)->postJson(route('admin.settings.rate-types.store'), ['name' => 'Too generous', 'discount_percent' => 101])->assertStatus(422)->assertJsonValidationErrors('discount_percent');
        $this->actingAs($admin)->postJson(route('admin.settings.rate-types.store'), ['name' => 'Negative', 'discount_percent' => -1])->assertStatus(422)->assertJsonValidationErrors('discount_percent');
        $this->actingAs($admin)->postJson(route('admin.settings.rate-types.store'), ['name' => 'Odd org', 'discount_percent' => 5, 'suggested_for' => ['martians']])->assertStatus(422)->assertJsonValidationErrors('suggested_for.0');
        $this->assertSame(3, RateType::count());
    }

    public function test_a_rate_type_sets_the_discount_of_the_proforma_and_is_remembered_on_it(): void
    {
        $lead = $this->lead(['organization_type' => 'corporate']);
        $lead->items()->create(['category' => 'hall', 'description' => 'Main hall', 'quantity' => 1, 'duration' => 1, 'unit_price' => 1000, 'amount' => 1000]);
        $admin = $this->user();
        $corporate = RateType::where('name', 'Corporate rate')->first();

        $this->actingAs($admin)->post(route('admin.leads.proformas.store', $lead), [
            'issue_date' => today()->toDateString(), 'tax_rate' => 0, 'service_charge_rate' => 0, 'discount' => 999, 'rate_type_id' => $corporate->id,
        ])->assertRedirect();

        $pf = $lead->proformas()->first();
        $this->assertSame('150.00', (string) $pf->discount);        // 15% of 1000: the typed amount is not used
        $this->assertSame('850.00', (string) $pf->total);
        $this->assertSame($corporate->id, $pf->rate_type_id);
        $this->assertSame('Corporate rate', $pf->rate_type_name);
        $this->assertSame('15.00', (string) $pf->rate_type_percent);
        $this->assertStringContainsString('at Corporate rate −15%', $lead->activities()->where('type', 'proforma')->first()->body);

        // The printout says which rate it is.
        $this->actingAs($admin)->get(route('admin.leads.proformas.show', [$lead, $pf]))->assertOk()->assertSee('Discount (Corporate rate −15%)', false);

        // Renaming or deleting the rate type changes nothing already issued.
        $corporate->update(['name' => 'Renamed', 'discount_percent' => 30]);
        $this->assertSame('150.00', (string) $pf->fresh()->discount);
        $corporate->delete();
        $this->assertSame('Corporate rate', $pf->fresh()->rate_type_name);
        $this->assertNull($pf->fresh()->rate_type_id);
    }

    public function test_a_rate_without_a_discount_keeps_the_typed_discount(): void
    {
        $lead = $this->lead();
        $lead->items()->create(['category' => 'hall', 'description' => 'Main hall', 'quantity' => 1, 'duration' => 1, 'unit_price' => 1000, 'amount' => 1000]);
        $public = RateType::where('name', 'Public rate')->first();

        $this->actingAs($this->user())->post(route('admin.leads.proformas.store', $lead), [
            'issue_date' => today()->toDateString(), 'tax_rate' => 0, 'service_charge_rate' => 0, 'discount' => 40, 'rate_type_id' => $public->id,
        ])->assertRedirect();
        $pf = $lead->proformas()->first();
        $this->assertSame('40.00', (string) $pf->discount);
        $this->assertSame('Public rate', $pf->rate_type_name);
    }

    public function test_the_proforma_form_offers_the_rate_types_and_pre_selects_the_one_for_the_organization(): void
    {
        $lead = $this->lead(['organization_type' => 'corporate']);
        $lead->items()->create(['category' => 'hall', 'description' => 'Main hall', 'quantity' => 1, 'duration' => 1, 'unit_price' => 1000, 'amount' => 1000]);
        $corporate = RateType::where('name', 'Corporate rate')->first();

        $html = $this->actingAs($this->user())->get(route('admin.leads.show', $lead))->assertOk()->getContent();
        $this->assertStringContainsString('name="rate_type_id"', $html);
        $this->assertMatchesRegularExpression('/<option value="' . $corporate->id . '" data-pct="15" selected>Corporate rate −15%<\/option>/u', $html);
    }

    public function test_the_proposal_form_starts_from_what_the_proforma_offers(): void
    {
        RoomType::firstOrCreate(['name' => 'Deluxe'], ['slug' => 'deluxe', 'is_active' => true]);
        $lead = $this->lead(['organization_type' => 'ngo']);
        $pf = $this->proforma($lead);
        $offered = LeadProposal::offeredBy($pf);

        $this->assertSame(['Deluxe'], $offered['rooms']);          // "Deluxe Room" names the Deluxe room type
        $this->assertSame(['Meeting hall'], $offered['services']); // a hall line is the meeting hall

        $html = $this->actingAs($this->recorder())->get(route('admin.leads.show', $lead))->assertOk()->getContent();
        $this->assertStringContainsString('"pf":{"' . $pf->id . '":{"rooms":["Deluxe"],"services":["Meeting hall"]', $html);
        $this->assertStringContainsString('"rate":' . RateType::where('name', 'Embassy / NGO rate')->value('id'), $html);   // suggested for an NGO
    }

    public function test_a_failed_save_comes_back_with_the_errors_and_what_was_typed(): void
    {
        $lead = $this->lead();
        $me = $this->recorder();
        $res = $this->actingAs($me)->from(route('admin.leads.show', $lead))->post(route('admin.leads.proposals.store', $lead), $this->physicalData(['receiver_name' => 'Mr Tshibangu', 'receiver_title' => '', 'proof' => null]));
        $res->assertRedirect(route('admin.leads.show', $lead))->assertSessionHasErrors(['receiver_title', 'proof'], null, 'proposal');

        $this->actingAs($me)->get(route('admin.leads.show', $lead))->assertOk()
            ->assertSee('The proposal was not saved')->assertSee('Upload the signed proof of receipt')->assertSee('"serverOpen":"physical"', false);
    }
}
