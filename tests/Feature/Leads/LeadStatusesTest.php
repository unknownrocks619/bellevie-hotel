<?php

namespace Tests\Feature\Leads;

use App\Models\Lead;
use App\Models\LeadStatus;
use App\Models\LeadStatusTrigger;
use App\Models\User;
use App\Services\LeadProgress;
use App\Support\Permissions;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Lead statuses live in the database (Settings → Statuses → Lead status): the seeded ones are exactly the old hard-coded stages,
 * they can be added, renamed, recoloured, reordered and deleted (leads still on one move to a status the admin picks), and the
 * "Progress movement" trigger decides which step of a lead's life moves it into which status.
 */
class LeadStatusesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(string $role = 'super_admin', array $permissions = []): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('ls') . '@example.test', 'password' => bcrypt('password'),
            'role' => $role, 'permissions' => $permissions, 'is_active' => true]);
    }

    private function lead(array $over = []): Lead
    {
        return Lead::create($over + ['contact_name' => 'Ram Shrestha', 'email' => 'ram@statuses.test', 'phone' => '+977 9812345234', 'enquiry_type' => 'rooms', 'source' => 'website', 'status' => 'new', 'priority' => 'warm']);
    }

    private function leadStatus(string $key): LeadStatus
    {
        return LeadStatus::where('key', $key)->firstOrFail();
    }

    /** Adds a status through the screen's own endpoint and returns it. */
    private function addStatus(User $as, string $name = 'Site visit', string $color = '#0E7490'): LeadStatus
    {
        $this->actingAs($as)->postJson(route('admin.settings.lead-statuses.store'), ['name' => $name, 'color' => $color])->assertOk()->assertJsonPath('ok', true);

        return LeadStatus::where('name', $name)->firstOrFail();
    }

    private function triggersOf(string $key): array
    {
        LeadStatus::forget();

        return LeadStatus::book()->triggersOf($this->leadStatus($key))->mapWithKeys(fn ($t) => [$t->event => $t->from_keys])->all();
    }

    private function setTriggers(User $as, string $key, array $events)
    {
        return $this->actingAs($as)->putJson(route('admin.settings.lead-statuses.triggers', $this->leadStatus($key)), ['type' => 'progress', 'events' => (object) $events]);
    }

    // ── What the migration seeds ────────────────────────────────

    public function test_the_seeded_statuses_are_the_old_hard_coded_ones(): void
    {
        $book = LeadStatus::book();
        $this->assertSame(['new', 'contacted', 'quoted', 'negotiation', 'won', 'lost'], $book->keys());
        $this->assertSame(['New', 'Contacted', 'Proforma Sent', 'Negotiation', 'Confirmed', 'Lost'], $book->all()->pluck('name')->values()->all());
        $this->assertSame(['new', 'contacted', 'quoted', 'negotiation'], $book->openKeys());
        $this->assertSame(['new', 'contacted', 'quoted', 'negotiation', 'won'], $book->pipeline());
        $this->assertSame('new', $book->entryKey());

        // colours and pills are what the screens always showed
        foreach (['new' => ['#EFF4FF', '#2563EB'], 'contacted' => ['#F4EFFE', '#7C3AED'], 'quoted' => ['#FBF6E6', '#8A6D12'], 'negotiation' => ['#FEF5E7', '#B45309'], 'won' => ['#ECFDF3', '#15803D'], 'lost' => ['#F3F4F6', '#4B5563']] as $key => [$bg, $fg]) {
            $this->assertSame(['bg' => $bg, 'fg' => $fg], Lead::stageStyle($key), $key);
        }
        $this->assertSame(['new' => 10, 'contacted' => 25, 'quoted' => 50, 'negotiation' => 75, 'won' => 100, 'lost' => 0], $book->all()->map->probability->all());
        $this->assertSame(['negotiation'], $book->all()->filter->optional->keys()->all());

        // the automatic moves that used to be written into the controllers, plus the proposal step of the Proposal tab (it moves a lead where a proforma does)
        $this->assertSame(['enquiry_received' => null], $this->triggersOf('new'));
        $this->assertSame(['contact_made' => ['new']], $this->triggersOf('contacted'));
        $this->assertSame(['proforma_issued' => ['new', 'contacted'], 'proposal_submitted' => ['new', 'contacted']], $this->triggersOf('quoted'));
        $this->assertSame(['quote_amended' => ['quoted']], $this->triggersOf('negotiation'));
        $this->assertSame([], $this->triggersOf('won'));
        $this->assertSame([], $this->triggersOf('lost'));
    }

    public function test_a_lead_can_only_have_a_status_that_exists(): void
    {
        $this->expectException(QueryException::class);
        $this->lead(['status' => 'no_such_status']);
    }

    // ── Who may change them ─────────────────────────────────────

    public function test_changing_lead_statuses_is_an_opt_in_row_under_settings_statuses(): void
    {
        // The "Lead status" row under Settings → Statuses (see SettingsSectionPermissionsTest for the whole tree): Create adds, Edit changes, Delete removes.
        $this->assertEqualsCanonicalizing(['view', 'create', 'edit', 'delete'], Permissions::modules()['settings_lead_statuses']['actions']);
        foreach (['store' => 'create', 'update' => 'edit', 'reorder' => 'edit', 'triggers' => 'edit', 'destroy' => 'delete'] as $route => $action) {
            $this->assertSame(['settings_lead_statuses', $action], Permissions::forRoute("admin.settings.lead-statuses.{$route}"), $route);
        }

        $plain = $this->user('staff', ['settings.view', 'settings.edit']);   // existing staff: Settings, but not the row
        $granted = $this->user('staff', ['settings.view', 'settings_statuses.view', 'settings_statuses.edit', 'settings_lead_statuses.view', 'settings_lead_statuses.edit']);
        $status = $this->leadStatus('contacted');

        $this->actingAs($plain)->postJson(route('admin.settings.lead-statuses.store'), ['name' => 'Nope', 'color' => '#112233'])->assertForbidden();
        $this->actingAs($plain)->patchJson(route('admin.settings.lead-statuses.update', $status), ['name' => 'Nope'])->assertForbidden();
        $this->actingAs($plain)->putJson(route('admin.settings.lead-statuses.reorder'), ['order' => ['quoted', 'new']])->assertForbidden();
        $this->actingAs($plain)->putJson(route('admin.settings.lead-statuses.triggers', $status), ['events' => (object) []])->assertForbidden();
        $this->actingAs($plain)->deleteJson(route('admin.settings.lead-statuses.destroy', $status))->assertForbidden();
        $this->assertSame('Contacted', $status->fresh()->name);

        $this->actingAs($granted)->patchJson(route('admin.settings.lead-statuses.update', $status), ['name' => 'Spoken to'])->assertOk();
        $this->assertSame('Spoken to', $status->fresh()->name);
        $this->actingAs($this->user())->patchJson(route('admin.settings.lead-statuses.update', $status), ['name' => 'Contacted'])->assertOk();   // the super admin always can
    }

    public function test_the_statuses_tab_shows_what_the_person_may_change(): void
    {
        $this->actingAs($this->user('staff', ['settings.view']))->get(route('admin.settings.index'))->assertOk()
            ->assertDontSee('id="statuses-tab"', false)->assertDontSee('id="leadStatuses"', false);

        $this->actingAs($this->user('staff', ['settings.view', 'settings_statuses.view', 'settings_lead_statuses.view']))->get(route('admin.settings.index'))->assertOk()
            ->assertSee('id="statuses-tab"', false)->assertSee('id="leadStatuses"', false)->assertDontSee('Daily Sheet · Rooms status');

        // Daily Sheet statuses moved here too, each card under its own permission
        $this->actingAs($this->user('staff', ['settings.view', 'settings_statuses.view', 'settings_room_statuses.view']))->get(route('admin.settings.index'))->assertOk()
            ->assertSee('id="statuses-tab"', false)->assertSee('Daily Sheet · Rooms status')->assertDontSee('id="leadStatuses"', false);

        $r = $this->actingAs($this->user())->get(route('admin.settings.index'))->assertOk()
            ->assertSee('id="leadStatuses"', false)->assertSee('Daily Sheet · Rooms status')->assertSee('Daily Sheet · Payment status')->assertSee('Add a room status');
        foreach (['New', 'Contacted', 'Proforma Sent', 'Negotiation', 'Confirmed', 'Lost'] as $name) {
            $r->assertSee('value="' . $name . '"', false);
        }
    }

    public function test_the_statuses_menu_item_left_the_client_sheet(): void
    {
        $r = $this->actingAs($this->user())->get(route('admin.sheet.index'))->assertOk();
        $r->assertDontSee(route('admin.sheet-setup.statuses.index'), false);
        $this->assertNotContains('admin.sheet-setup.statuses.index', array_column(\App\Support\SheetNav::linksFor($this->user()), 'route'));
    }

    // ── Add, rename, recolour ───────────────────────────────────

    public function test_a_status_can_be_added_renamed_and_recoloured(): void
    {
        $admin = $this->user();
        $r = $this->actingAs($admin)->postJson(route('admin.settings.lead-statuses.store'), ['name' => ' Site visit ', 'color' => '#0e7490'])->assertOk()->assertJsonPath('ok', true);
        $s = LeadStatus::where('name', 'Site visit')->firstOrFail();
        $this->assertSame('site_visit', $s->key);
        $this->assertSame('#0E7490', $s->color);
        $this->assertSame(LeadStatus::tintFor('#0E7490'), $s->tint);
        $this->assertSame(0, $s->probability);
        $this->assertStringContainsString('data-key="site_visit"', $r->json('row'));

        // it joins the open stages (last of them, before Confirmed and Lost) and the progress bar
        $this->assertSame(['new', 'contacted', 'quoted', 'negotiation', 'site_visit'], LeadStatus::book()->openKeys());
        $this->assertSame(['new', 'contacted', 'quoted', 'negotiation', 'site_visit', 'won'], LeadStatus::book()->pipeline());
        $this->assertSame(['site_visit' => 5, 'won' => 6, 'lost' => 7], LeadStatus::whereIn('key', ['site_visit', 'won', 'lost'])->orderBy('sort_order')->pluck('sort_order', 'key')->all());

        // the key never changes when the name does
        $this->actingAs($admin)->patchJson(route('admin.settings.lead-statuses.update', $s), ['name' => 'Hotel tour', 'color' => '#DB2777', 'probability' => 40, 'description' => 'They came to see the rooms'])
            ->assertOk()->assertJsonPath('status.key', 'site_visit')->assertJsonPath('status.name', 'Hotel tour');
        $s->refresh();
        $this->assertSame(['site_visit', 'Hotel tour', '#DB2777', 40, 'They came to see the rooms'], [$s->key, $s->name, $s->color, $s->probability, $s->description]);
        $this->assertSame(LeadStatus::tintFor('#DB2777'), $s->tint);

        // names are unique ignoring case; colours are hex; a status always has a name
        $this->actingAs($admin)->postJson(route('admin.settings.lead-statuses.store'), ['name' => 'HOTEL TOUR', 'color' => '#112233'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->actingAs($admin)->patchJson(route('admin.settings.lead-statuses.update', $s), ['name' => 'contacted'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->actingAs($admin)->patchJson(route('admin.settings.lead-statuses.update', $s), ['color' => 'pink'])->assertStatus(422)->assertJsonValidationErrors('color');
        $this->actingAs($admin)->patchJson(route('admin.settings.lead-statuses.update', $s), ['name' => ''])->assertStatus(422);
        $this->actingAs($admin)->postJson(route('admin.settings.lead-statuses.store'), ['name' => 'X', 'color' => 'red'])->assertStatus(422);
        $this->assertSame('Hotel tour', $s->fresh()->name);
    }

    public function test_keys_made_from_names_are_unique_and_never_reserved(): void
    {
        $admin = $this->user();
        foreach (['Spam', 'Open', 'Site visit', 'Site-visit!', 'Ünïcode stage'] as $i => $name) {
            $this->actingAs($admin)->postJson(route('admin.settings.lead-statuses.store'), ['name' => $name, 'color' => '#334455'])->assertOk();
        }
        $keys = LeadStatus::pluck('key')->all();
        $this->assertSame(count($keys), count(array_unique($keys)));
        $this->assertNotContains('spam', $keys);
        $this->assertNotContains('open', $keys);
        $this->assertTrue(collect($keys)->every(fn ($k) => strlen($k) <= 20 && preg_match('/^[a-z0-9_]+$/', $k)), implode(',', $keys));
    }

    public function test_confirmed_and_lost_can_be_renamed_but_keep_their_chance(): void
    {
        $admin = $this->user();
        $this->actingAs($admin)->patchJson(route('admin.settings.lead-statuses.update', $this->leadStatus('won')), ['name' => 'Booked', 'color' => '#047857', 'probability' => 5, 'optional' => true])->assertOk();
        $won = $this->leadStatus('won');
        $this->assertSame(['won', 'Booked', '#047857', 100, false], [$won->key, $won->name, $won->color, $won->probability, $won->optional]);
        $this->assertSame('Booked', $this->lead(['status' => 'won'])->status_label);
    }

    // ── Reorder ─────────────────────────────────────────────────

    public function test_statuses_can_be_dragged_into_a_new_order_with_the_outcomes_always_last(): void
    {
        $admin = $this->user();
        $this->addStatus($admin);

        // Confirmed / Lost / unknown keys in the posted order are ignored; a missing key keeps its place after the listed ones
        $this->actingAs($admin)->putJson(route('admin.settings.lead-statuses.reorder'), ['order' => ['site_visit', 'won', 'nonsense', 'new', 'quoted', 'lost']])
            ->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(['site_visit', 'new', 'quoted', 'contacted', 'negotiation'], LeadStatus::book()->openKeys());
        $this->assertSame(['site_visit', 'new', 'quoted', 'contacted', 'negotiation', 'won', 'lost'], LeadStatus::book()->keys());
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], LeadStatus::orderBy('sort_order')->pluck('sort_order')->all());
        $this->assertSame(['site_visit', 'new', 'quoted', 'contacted', 'negotiation', 'won'], LeadStatus::book()->pipeline());

        // the board shows its columns in that order
        $html = $this->actingAs($admin)->get(route('admin.leads.index', ['view' => 'board']))->assertOk()->getContent();
        $at = function (string $name) use ($html): int {
            $p = strpos($html, '>' . $name . '<');
            $this->assertNotFalse($p, "{$name} is a column of the board");

            return $p;
        };
        $this->assertLessThan($at('New'), $at('Site visit'));
        $this->assertLessThan($at('Proforma Sent'), $at('New'));
        $this->assertLessThan($at('Confirmed'), $at('Negotiation'));
    }

    // ── Delete ──────────────────────────────────────────────────

    public function test_deleting_a_status_that_leads_use_moves_them_to_the_status_the_admin_picks(): void
    {
        $admin = $this->user();
        $site = $this->addStatus($admin);
        $a = $this->lead(['status' => 'site_visit']);
        $b = $this->lead(['status' => 'site_visit', 'email' => 'b@statuses.test']);
        $trashed = $this->lead(['status' => 'site_visit', 'email' => 'c@statuses.test']);
        $trashed->delete();
        $other = $this->lead(['status' => 'contacted', 'email' => 'd@statuses.test']);

        // it says how many are there, and won't go until it is told where they go
        $this->actingAs($admin)->deleteJson(route('admin.settings.lead-statuses.destroy', $site))->assertStatus(422)->assertJsonValidationErrors('move_to');
        $this->actingAs($admin)->deleteJson(route('admin.settings.lead-statuses.destroy', $site), ['move_to' => 'site_visit'])->assertStatus(422)->assertJsonValidationErrors('move_to');
        $this->actingAs($admin)->deleteJson(route('admin.settings.lead-statuses.destroy', $site), ['move_to' => 'won'])->assertStatus(422)->assertJsonValidationErrors('move_to');   // only an open stage
        $this->actingAs($admin)->deleteJson(route('admin.settings.lead-statuses.destroy', $site), ['move_to' => 'ghost'])->assertStatus(422)->assertJsonValidationErrors('move_to');
        $this->assertNotNull(LeadStatus::where('key', 'site_visit')->first());

        $r = $this->actingAs($admin)->deleteJson(route('admin.settings.lead-statuses.destroy', $site), ['move_to' => 'contacted'])->assertOk()->assertJsonPath('ok', true);
        $this->assertStringContainsString('3 leads moved to “Contacted”', $r->json('message'));
        $this->assertNull(LeadStatus::where('key', 'site_visit')->first());
        $this->assertSame('contacted', $a->fresh()->status);
        $this->assertSame('contacted', $b->fresh()->status);
        $this->assertSame('contacted', Lead::withTrashed()->find($trashed->id)->status);   // deleted leads keep a valid status too
        $this->assertSame('contacted', $other->fresh()->status);

        // each moved lead says so on its timeline
        $act = $a->activities()->where('type', 'status')->latest('id')->first();
        $this->assertSame('Site visit → Contacted (the status “Site visit” was deleted)', $act->body);
        $this->assertSame(['from' => 'site_visit', 'to' => 'contacted', 'deleted_status' => true], $act->meta);
        $this->assertSame($admin->id, $act->user_id);
        $this->assertSame(0, $other->activities()->where('type', 'status')->count());

        // the order closes up and the counts the screen redraws are right
        $this->assertSame([1, 2, 3, 4, 5, 6], LeadStatus::orderBy('sort_order')->pluck('sort_order')->all());
        $this->assertSame(4, $r->json('counts.contacted'));
    }

    public function test_an_unused_status_is_deleted_without_asking_where_leads_go(): void
    {
        $admin = $this->user();
        $site = $this->addStatus($admin);
        $this->actingAs($admin)->deleteJson(route('admin.settings.lead-statuses.destroy', $site))->assertOk()->assertJsonPath('ok', true);
        $this->assertNull(LeadStatus::where('key', 'site_visit')->first());
    }

    public function test_confirmed_lost_and_the_status_new_leads_start_in_cannot_be_deleted(): void
    {
        $admin = $this->user();
        foreach (['won', 'lost'] as $key) {
            $this->actingAs($admin)->deleteJson(route('admin.settings.lead-statuses.destroy', $this->leadStatus($key)))->assertStatus(422)->assertJsonValidationErrors('status');
        }
        $this->actingAs($admin)->deleteJson(route('admin.settings.lead-statuses.destroy', $this->leadStatus('new')))->assertStatus(422)->assertJsonValidationErrors('status');
        $this->assertSame(6, LeadStatus::count());
    }

    public function test_deleting_the_status_a_trigger_pointed_at_leaves_the_others_triggers_intact(): void
    {
        $admin = $this->user();
        $lead = $this->lead(['status' => 'quoted']);
        $this->actingAs($admin)->deleteJson(route('admin.settings.lead-statuses.destroy', $this->leadStatus('quoted')), ['move_to' => 'contacted'])->assertOk();

        $this->assertSame('contacted', $lead->fresh()->status);
        // nothing moves leads to Proforma Sent any more, and "client asks for changes" no longer waits for leads at a status that is gone
        $this->assertNull(LeadStatus::book()->trigger('progress', 'proforma_issued'));
        $this->assertSame(['quote_amended' => null], $this->triggersOf('negotiation'));
        $this->assertSame(['contact_made' => ['new']], $this->triggersOf('contacted'));
    }

    // ── The Progress movement trigger ───────────────────────────

    public function test_the_existing_automatic_moves_still_happen(): void
    {
        $admin = $this->user();

        // contact_made: a logged call moves a New lead to Contacted, and only once
        $lead = $this->lead();
        $this->actingAs($admin)->post(route('admin.leads.activity', $lead), ['type' => 'call', 'body' => 'Spoke to Ram'])->assertSessionHasNoErrors();
        $this->assertSame('contacted', $lead->fresh()->status);
        $move = $lead->activities()->where('type', 'status')->first();
        $this->assertSame('New → Contacted', $move->body);
        $this->assertSame(['from' => 'new', 'to' => 'contacted', 'trigger' => 'contact_made'], $move->meta);
        $this->actingAs($admin)->post(route('admin.leads.activity', $lead), ['type' => 'call', 'body' => 'Again'])->assertSessionHasNoErrors();
        $this->assertSame(1, $lead->activities()->where('type', 'status')->count());

        // a note is not contact
        $noted = $this->lead(['email' => 'n@statuses.test']);
        $this->actingAs($admin)->post(route('admin.leads.activity', $noted), ['type' => 'note', 'body' => 'Internal'])->assertSessionHasNoErrors();
        $this->assertSame('new', $noted->fresh()->status);

        // proforma_issued: a proforma moves a New lead to Proforma Sent; amending the quote moves it on to Negotiation
        $deal = $this->lead(['email' => 'p@statuses.test']);
        $deal->items()->create(['category' => 'hall', 'description' => 'Main hall', 'quantity' => 1, 'duration' => 1, 'unit_price' => 300, 'amount' => 300]);
        $this->actingAs($admin)->post(route('admin.leads.proformas.store', $deal), ['issue_date' => today()->toDateString(), 'tax_rate' => 0, 'service_charge_rate' => 0, 'discount' => 0]);
        $this->assertSame('quoted', $deal->fresh()->status);
        $this->assertSame('proforma_issued', $deal->activities()->where('type', 'status')->first()->meta['trigger']);

        $this->actingAs($admin)->post(route('admin.leads.requirements.amend', $deal))->assertSessionHasNoErrors();
        $this->assertSame('negotiation', $deal->fresh()->status);
        $this->assertSame('quote_amended', $deal->activities()->where('type', 'status')->latest('id')->first()->meta['trigger']);

        // moving by hand still works, and the move is recorded with where it came from
        $this->actingAs($admin)->patch(route('admin.leads.status', $deal), ['status' => 'contacted'])->assertSessionHasNoErrors();
        $this->assertSame('contacted', $deal->fresh()->status);
        $this->assertSame(['from' => 'negotiation', 'to' => 'contacted'], $deal->activities()->where('type', 'status')->latest('id')->first()->meta);
        $this->actingAs($admin)->patch(route('admin.leads.status', $deal), ['status' => 'not_a_status'])->assertSessionHasErrors('status');
    }

    public function test_automatic_moves_respect_where_the_lead_is_and_never_touch_a_closed_lead(): void
    {
        $this->assertFalse(LeadProgress::fire($this->lead(['status' => 'negotiation']), 'proforma_issued'));   // only from New / Contacted
        $this->assertFalse(LeadProgress::fire($this->lead(['status' => 'new', 'email' => 'a@statuses.test']), 'quote_amended'));   // only from Proforma Sent
        $this->assertFalse(LeadProgress::fire($this->lead(['status' => 'contacted', 'email' => 'b@statuses.test']), 'contact_made'));   // already past it
        foreach (['won', 'lost'] as $closed) {
            $lead = $this->lead(['status' => $closed, 'email' => "{$closed}@statuses.test"]);
            $this->assertFalse(LeadProgress::fire($lead, 'contact_made'));
            $this->assertFalse(LeadProgress::fire($lead, 'proforma_issued'));
            $this->assertSame($closed, $lead->fresh()->status);
        }
        $this->assertFalse(LeadProgress::fire($this->lead(['email' => 'c@statuses.test']), 'enquiry_received'));   // that step is where leads start, not a move
        $this->assertTrue(LeadProgress::fire($this->lead(['email' => 'd@statuses.test']), 'proforma_issued'));
    }

    public function test_a_step_can_be_pointed_at_another_status_and_leaves_the_old_one(): void
    {
        $admin = $this->user();
        $site = $this->addStatus($admin);

        // "client is contacted" now moves New leads to Site visit; Contacted loses it
        $this->setTriggers($admin, 'site_visit', ['contact_made' => ['from' => ['new']]])->assertOk()->assertJsonPath('ok', true)
            ->assertJsonPath('summaries.site_visit', 'Moves here when the client is contacted')->assertJsonPath('summaries.contacted', '');
        $this->assertSame(['contact_made' => ['new']], $this->triggersOf('site_visit'));
        $this->assertSame([], $this->triggersOf('contacted'));

        $lead = $this->lead();
        $this->actingAs($admin)->post(route('admin.leads.activity', $lead), ['type' => 'call', 'body' => 'Spoke'])->assertSessionHasNoErrors();
        $this->assertSame('site_visit', $lead->fresh()->status);

        // an empty "from" list means from any open status; the lead's own status and closed ones are ignored
        $this->setTriggers($admin, 'site_visit', ['contact_made' => ['from' => ['site_visit', 'won', 'ghost']]])->assertOk();
        $this->assertSame(['contact_made' => null], $this->triggersOf('site_visit'));
        $other = $this->lead(['status' => 'negotiation', 'email' => 'o@statuses.test']);
        $this->assertTrue(LeadProgress::fire($other, 'contact_made'));
        $this->assertSame('site_visit', $other->fresh()->status);

        // turning every step off leaves leads where they are
        $this->setTriggers($admin, 'site_visit', [])->assertOk();
        $this->assertSame([], $this->triggersOf('site_visit'));
        $this->assertNull(LeadStatus::book()->trigger('progress', 'contact_made'));
        $stay = $this->lead(['email' => 'q@statuses.test']);
        $this->assertFalse(LeadProgress::fire($stay, 'contact_made'));
        $this->assertSame('new', $stay->fresh()->status);
    }

    public function test_new_leads_start_where_the_new_enquiry_step_says(): void
    {
        $admin = $this->user();
        $this->assertSame('new', $this->lead(['status' => null, 'email' => 'e1@statuses.test'])->fresh()->status);

        // moved to Contacted: "New" no longer holds it, and a lead made without a stage starts at Contacted
        $this->setTriggers($admin, 'contacted', ['enquiry_received' => (object) []])->assertOk();
        $this->assertSame(['enquiry_received' => null], $this->triggersOf('contacted'));
        $this->assertSame([], $this->triggersOf('new'));
        $this->assertSame('contacted', LeadStatus::book()->entryKey());
        $this->assertSame('contacted', $this->lead(['status' => null, 'email' => 'e2@statuses.test'])->fresh()->status);

        // the website forms start leads there too
        $this->post(route('conference.inquiry'), [
            'name' => 'Asha Rai', 'email' => 'asha@example.test', 'phone' => '+243 81 555 0100', 'company' => 'Rainforest Foundation',
            'guests_count' => 40, 'message' => 'We would like to hold a two day workshop for forty people in March.',
        ]);
        $this->assertSame('contacted', Lead::where('email', 'asha@example.test')->firstOrFail()->status);

        // the form on the screen offers it too
        $this->actingAs($admin)->get(route('admin.leads.create'))->assertOk()->assertSee('value="contacted" selected', false);
    }

    public function test_the_new_enquiry_step_always_has_a_status_and_outcomes_have_no_trigger(): void
    {
        $admin = $this->user();
        // "New" can't give the step up without another status taking it
        $this->setTriggers($admin, 'new', [])->assertStatus(422)->assertJsonValidationErrors('events');
        $this->assertSame(['enquiry_received' => null], $this->triggersOf('new'));
        // and nothing is half-saved when one step fails
        $this->setTriggers($admin, 'new', ['contact_made' => (object) []])->assertStatus(422);
        $this->assertSame(['contact_made' => ['new']], $this->triggersOf('contacted'));

        foreach (['won', 'lost'] as $key) {
            $this->setTriggers($admin, $key, ['contact_made' => (object) []])->assertStatus(422)->assertJsonValidationErrors('events');
        }
        $this->assertSame(['contact_made' => ['new']], $this->triggersOf('contacted'));
        // steps that don't exist are ignored
        $this->setTriggers($admin, 'contacted', ['contact_made' => (object) [], 'moon_landing' => (object) []])->assertOk();
        $this->assertSame(['contact_made' => null], $this->triggersOf('contacted'));
    }

    // ── What the screens show ───────────────────────────────────

    public function test_a_renamed_or_custom_status_shows_everywhere_a_status_does(): void
    {
        $admin = $this->user();
        $this->actingAs($admin)->patchJson(route('admin.settings.lead-statuses.update', $this->leadStatus('quoted')), ['name' => 'Offer out', 'color' => '#DB2777'])->assertOk();
        $site = $this->addStatus($admin, 'Site visit', '#0E7490');
        $this->actingAs($admin)->patchJson(route('admin.settings.lead-statuses.update', $site), ['probability' => 50])->assertOk();

        $offer = $this->lead(['status' => 'quoted', 'contact_name' => 'Offer Person', 'estimated_value' => 1000]);
        $visit = $this->lead(['status' => 'site_visit', 'contact_name' => 'Visit Person', 'email' => 'v@statuses.test', 'estimated_value' => 2000]);

        $this->assertSame('Offer out', $offer->status_label);
        $this->assertSame('Site visit', $visit->status_label);
        $this->assertSame(1000.0, $visit->weighted_value);   // 50% of 2,000
        $this->assertTrue($visit->isOpen());

        // the list, with its filter, and the board
        $list = $this->actingAs($admin)->get(route('admin.leads.index', ['view' => 'list']))->assertOk();
        $list->assertSee('Offer out')->assertSee('Site visit')->assertDontSee('Proforma Sent')->assertSee('value="site_visit"', false);
        $this->actingAs($admin)->get(route('admin.leads.index', ['view' => 'list', 'stage' => ['site_visit']]))->assertOk()->assertSee('Visit Person')->assertDontSee('Offer Person');
        $this->actingAs($admin)->get(route('admin.leads.index', ['view' => 'board']))->assertOk()->assertSee('Site visit')->assertSee('Visit Person')->assertSee('Offer Person');
        $this->actingAs($admin)->get(route('admin.leads.index', ['view' => 'list', 'status' => 'open']))->assertOk()->assertSee('Visit Person');
        $this->actingAs($admin)->get(route('admin.leads.index', ['view' => 'list', 'stage' => ['nonsense']]))->assertOk();   // unknown stages are ignored, not an error

        // the lead page: status button, menu, progress bar
        $this->actingAs($admin)->get(route('admin.leads.show', $visit))->assertOk()->assertSee('Site visit')->assertSee('Offer out')->assertDontSee('Proforma Sent');
        $this->actingAs($admin)->get(route('admin.leads.show', $offer))->assertOk()->assertSee('Offer out');

        // the Lead Report and the dashboard read the same list
        $this->actingAs($admin)->get(route('admin.analytics.leads'))->assertOk()->assertSee('Offer out')->assertDontSee('Proforma Sent');
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();

        // the status menu offers a lead every status, and a lead can be moved to a custom one
        $this->actingAs($admin)->patch(route('admin.leads.status', $offer), ['status' => 'site_visit'])->assertSessionHasNoErrors();
        $this->assertSame('site_visit', $offer->fresh()->status);
        $this->assertSame('Offer out → Site visit', $offer->activities()->where('type', 'status')->latest('id')->first()->body);
    }

    public function test_the_lead_report_counts_open_leads_from_the_open_statuses(): void
    {
        $admin = $this->user();
        $this->addStatus($admin);
        $before = $this->actingAs($admin)->get(route('admin.analytics.leads', ['range' => 30]))->assertOk()->getContent();
        $this->lead(['status' => 'site_visit', 'estimated_value' => 4321]);
        $after = $this->actingAs($admin)->get(route('admin.analytics.leads', ['range' => 30]))->assertOk()->getContent();
        $this->assertNotSame($before, $after);
        $this->assertStringContainsString('4,321', $after);   // the new status counts as open pipeline
    }
}
