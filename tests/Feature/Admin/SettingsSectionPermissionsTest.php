<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\LeadStatus;
use App\Models\Setting;
use App\Models\Sheet\Status;
use App\Models\User;
use App\Services\TwoFactor;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Per-section permissions for Settings: Settings → View, then one View tick per section (General … Security), then Statuses (View / Edit)
 * with Lead status, Daily Sheet · Rooms status and Daily Sheet · Payment status under it (each View / Create / Edit / Delete; Create is
 * the "Add a … status" card). A person sees only the sections and cards they were given, and opens straight onto the only one.
 */
class SettingsSectionPermissionsTest extends TestCase
{
    use DatabaseTransactions;

    /** Every section that has no permission of its own beyond its View tick. */
    private const TICKED = ['general', 'appearance', 'social', 'pricing', 'payments', 'invoices', 'bookings', 'documents', 'leads', 'email', 'security'];

    /** The example from the request: Settings view → Statuses view + edit → Lead status view + edit + create. */
    private const LEAD_ONLY = ['settings.view', 'settings_statuses.view', 'settings_statuses.edit', 'settings_lead_statuses.view', 'settings_lead_statuses.create', 'settings_lead_statuses.edit'];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function staff(array $permissions, string $role = 'staff'): User
    {
        return User::create(['name' => 'Sp ' . uniqid(), 'email' => uniqid('sp') . '@example.test', 'password' => bcrypt('secret-pass1'),
            'role' => $role, 'permissions' => $role === 'super_admin' ? null : $permissions, 'is_active' => true]);
    }

    private function open(User $u): static
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    private function sections(string $page): array
    {
        preg_match_all('/data-bs-target="#([a-z]+)"/', $page, $m);

        return $m[1];
    }

    private function leadStatus(string $key): LeadStatus
    {
        return LeadStatus::where('key', $key)->firstOrFail();
    }

    // ── What the permission editor offers ───────────────────────

    public function test_the_new_options_exist_and_nobody_has_them_by_default(): void
    {
        $mods = Permissions::modules();
        $this->assertEqualsCanonicalizing(['view', 'edit'], $mods['settings_statuses']['actions']);
        foreach (['settings_lead_statuses', 'settings_room_statuses', 'settings_payment_statuses'] as $m) {
            $this->assertEqualsCanonicalizing(['view', 'create', 'edit', 'delete'], $mods[$m]['actions'], $m);
        }
        $this->assertEqualsCanonicalizing(self::TICKED, array_keys(Permissions::EXTRAS['settings_sections']));
        $this->assertArrayNotHasKey('lead_statuses', Permissions::EXTRAS['settings'], 'replaced by the Lead status row');
        $this->assertArrayHasKey('rate_types', Permissions::EXTRAS['settings'], 'the rate types extra is untouched');
        foreach (['settings_lead_statuses.create', 'settings_statuses.edit', 'settings_sections.security', 'settings_room_statuses.delete'] as $p) {
            $this->assertContains($p, Permissions::all(), $p);
        }

        // A staff member who has only "Settings → View" (a new account) is given none of them.
        $plain = $this->staff(['settings.view', 'settings.edit']);
        $this->assertFalse($plain->hasPermission('settings_statuses', 'view'));
        $this->assertFalse($plain->hasPermission('settings_sections', 'general'));
        $this->assertFalse($plain->hasPermission('settings_lead_statuses', 'view'));
        $this->assertTrue($this->staff([], 'super_admin')->hasPermission('settings_lead_statuses', 'delete'), 'the super admin always has everything');
    }

    public function test_routes_resolve_to_the_new_options(): void
    {
        $this->assertSame(['settings_lead_statuses', 'create'], Permissions::forRoute('admin.settings.lead-statuses.store'));
        foreach (['update', 'reorder', 'triggers'] as $a) {
            $this->assertSame(['settings_lead_statuses', 'edit'], Permissions::forRoute("admin.settings.lead-statuses.{$a}"), $a);
        }
        $this->assertSame(['settings_lead_statuses', 'delete'], Permissions::forRoute('admin.settings.lead-statuses.destroy'));

        // The Daily Sheet status forms post for both kinds, so the route needs Statuses; the card inside is checked by the controller.
        $this->assertSame(['settings_statuses', 'view'], Permissions::forRoute('admin.sheet-setup.statuses.index'));
        foreach (['store', 'update', 'destroy'] as $a) {
            $this->assertSame(['settings_statuses', 'edit'], Permissions::forRoute("admin.sheet-setup.statuses.{$a}"), $a);
        }
    }

    public function test_each_level_needs_the_levels_above_it(): void
    {
        $has = fn (array $perms, string $m, string $a) => $this->staff($perms)->hasPermission($m, $a);

        $this->assertTrue($has(self::LEAD_ONLY, 'settings_lead_statuses', 'edit'));
        $this->assertTrue($has(self::LEAD_ONLY, 'settings_lead_statuses', 'create'));
        $this->assertFalse($has(self::LEAD_ONLY, 'settings_lead_statuses', 'delete'), 'delete was not ticked');

        // Without Settings → View nothing under it works, whatever else is ticked.
        $this->assertFalse($has(array_diff(self::LEAD_ONLY, ['settings.view']), 'settings_statuses', 'view'));
        $this->assertFalse($has(array_diff(self::LEAD_ONLY, ['settings.view']), 'settings_lead_statuses', 'view'));
        // Lead status needs the Statuses section: View to see it, Edit to change it.
        $this->assertFalse($has(array_diff(self::LEAD_ONLY, ['settings_statuses.view', 'settings_statuses.edit']), 'settings_lead_statuses', 'view'));
        $this->assertTrue($has(array_diff(self::LEAD_ONLY, ['settings_statuses.edit']), 'settings_lead_statuses', 'view'));
        foreach (['create', 'edit'] as $a) {
            $this->assertFalse($has(array_diff(self::LEAD_ONLY, ['settings_statuses.edit']), 'settings_lead_statuses', $a), "{$a} is capped by Statuses → Edit");
        }
        // Create / Edit also need the card's own View.
        $this->assertFalse($has(array_diff(self::LEAD_ONLY, ['settings_lead_statuses.view']), 'settings_lead_statuses', 'edit'));
        // Statuses → Edit does not need Settings → Edit (that one saves the General … Security forms).
        $this->assertTrue($has(self::LEAD_ONLY, 'settings_statuses', 'edit'));
        // A section tick needs Settings → View.
        $this->assertTrue($has(['settings.view', 'settings_sections.general'], 'settings_sections', 'general'));
        $this->assertFalse($has(['settings_sections.general'], 'settings_sections', 'general'));
    }

    public function test_the_staff_editor_lists_the_options_and_saving_adds_the_levels_above(): void
    {
        $admin = $this->staff([], 'super_admin');
        $form = $this->open($admin)->get(route('admin.staff.create'))->assertOk()->getContent();
        foreach (['settings_sections.general', 'settings_sections.security', 'settings_statuses.view', 'settings_statuses.edit',
                  'settings_lead_statuses.view', 'settings_lead_statuses.create', 'settings_lead_statuses.edit', 'settings_lead_statuses.delete',
                  'settings_room_statuses.create', 'settings_payment_statuses.edit'] as $value) {
            $this->assertStringContainsString('value="' . $value . '"', $form, $value);
        }
        foreach (['Lead status', 'Daily Sheet · Rooms status', 'Daily Sheet · Payment status', 'Settings sections', 'Add a room status', 'Add a payment status'] as $label) {
            $this->assertStringContainsString($label, $form, $label);
        }

        // Only Lead status → Create ticked: the account is still saved with Settings → View, Statuses → View + Edit and the card's View.
        $this->open($admin)->post(route('admin.staff.store'), [
            'name' => 'Lead Person', 'login_type' => 'email', 'email' => uniqid('lp') . '@example.test', 'role' => 'staff', 'is_active' => 1,
            'password' => 'Secret-pass1', 'password_confirmation' => 'Secret-pass1', 'permissions' => ['settings_lead_statuses.create'],
        ])->assertRedirect();
        $saved = User::where('name', 'Lead Person')->firstOrFail();
        foreach (['settings.view', 'settings_statuses.view', 'settings_statuses.edit', 'settings_lead_statuses.view', 'settings_lead_statuses.create'] as $p) {
            $this->assertContains($p, $saved->permissions, $p);
        }
        $this->assertNotContains('settings_lead_statuses.edit', $saved->permissions);
        $this->assertNotContains('settings_sections.general', $saved->permissions);
    }

    // ── The example person: Settings → Statuses → Lead status ───

    public function test_that_person_lands_on_statuses_and_sees_only_lead_status(): void
    {
        $page = $this->open($this->staff(self::LEAD_ONLY))->get(route('admin.settings.index'))->assertOk()->getContent();

        $this->assertSame(['statuses'], $this->sections($page), 'the menu offers Statuses and nothing else');
        $this->assertMatchesRegularExpression('/<section class="tab-pane st-pane active" id="statuses"/', $page, 'it is already open');
        $this->assertStringContainsString('class="st-link active" id="statuses-tab"', $page);
        $this->assertStringContainsString('id="leadStatuses"', $page);
        $this->assertStringContainsString('id="lsAdd"', $page, 'Create: the add bar');
        foreach (['Daily Sheet · Rooms status', 'Daily Sheet · Payment status', 'Add a room status', 'Add a payment status'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $page, $hidden);
        }
        foreach (self::TICKED as $id) {
            $this->assertStringNotContainsString('<section class="tab-pane st-pane" id="' . $id . '"', $page);
            $this->assertStringNotContainsString('id="' . $id . '-tab"', $page);
        }
        $this->assertStringNotContainsString('id="settingsForm"', $page, 'no settings form to save');
        $this->assertStringNotContainsString('id="stSave"', $page);
    }

    public function test_that_person_can_add_edit_and_reorder_but_not_delete(): void
    {
        $p = $this->staff(self::LEAD_ONLY);
        $this->open($p)->postJson(route('admin.settings.lead-statuses.store'), ['name' => 'Site visit', 'color' => '#0E7490'])->assertOk()->assertJsonPath('ok', true);
        $added = LeadStatus::where('name', 'Site visit')->firstOrFail();
        $this->open($p)->patchJson(route('admin.settings.lead-statuses.update', $added), ['name' => 'Site tour'])->assertOk();
        $this->assertSame('Site tour', $added->fresh()->name);
        $this->open($p)->putJson(route('admin.settings.lead-statuses.reorder'), ['order' => [$added->key, 'new']])->assertOk();
        $this->open($p)->deleteJson(route('admin.settings.lead-statuses.destroy', $added))->assertForbidden();
        $this->assertNotNull($added->fresh());
    }

    public function test_view_only_shows_lead_status_without_add_or_edit_controls(): void
    {
        $p = $this->staff(['settings.view', 'settings_statuses.view', 'settings_lead_statuses.view']);
        $page = $this->open($p)->get(route('admin.settings.index'))->assertOk()->getContent();
        $this->assertSame(['statuses'], $this->sections($page));
        $this->assertStringContainsString('id="leadStatuses"', $page);
        $this->assertStringNotContainsString('id="lsAdd"', $page);
        $this->assertStringNotContainsString('data-ls-del title="Delete"', $page, 'no delete buttons');
        $this->assertMatchesRegularExpression('/<input class="form-control" type="text" value="New"[^>]* disabled/', $page, 'names are read-only');

        $contacted = $this->leadStatus('contacted');
        $this->open($p)->postJson(route('admin.settings.lead-statuses.store'), ['name' => 'Nope', 'color' => '#112233'])->assertForbidden();
        $this->open($p)->patchJson(route('admin.settings.lead-statuses.update', $contacted), ['name' => 'Nope'])->assertForbidden();
        $this->open($p)->putJson(route('admin.settings.lead-statuses.reorder'), ['order' => ['quoted', 'new']])->assertForbidden();
        $this->assertSame('Contacted', $contacted->fresh()->name);
    }

    public function test_lead_status_changes_need_statuses_edit_as_well(): void
    {
        $p = $this->staff(['settings.view', 'settings_statuses.view', 'settings_lead_statuses.view', 'settings_lead_statuses.edit', 'settings_lead_statuses.create']);
        $this->open($p)->patchJson(route('admin.settings.lead-statuses.update', $this->leadStatus('contacted')), ['name' => 'Nope'])->assertForbidden();
        $this->open($p)->postJson(route('admin.settings.lead-statuses.store'), ['name' => 'Nope', 'color' => '#112233'])->assertForbidden();
    }

    public function test_that_person_cannot_reach_other_parts_of_settings(): void
    {
        $p = $this->staff(self::LEAD_ONLY);
        $this->open($p)->post(route('admin.settings.update'), ['hotel_name' => 'Hacked'])->assertForbidden();
        $this->open($p)->post(route('admin.settings.mail-accounts.store'), ['name' => 'X'])->assertForbidden();
        $this->open($p)->post(route('admin.settings.rate-types.store'), ['name' => 'X'])->assertForbidden();
        $this->open($p)->post(route('admin.sheet-setup.statuses.store'), ['name' => 'NOPE', 'color' => '#112233'])->assertForbidden();
        $this->open($p)->post(route('admin.sheet-setup.statuses.store'), ['kind' => 'payment', 'name' => 'NOPE', 'color' => '#112233'])->assertForbidden();
        $this->open($p)->put(route('admin.sheet-setup.statuses.update'), ['statuses' => [], 'default' => 1])->assertForbidden();
        $this->assertNotSame('Hacked', Setting::get('hotel_name'));
        $this->assertFalse(Status::where('name', 'NOPE')->exists());
    }

    // ── The other sections: a View tick each ────────────────────

    public function test_the_menu_and_panes_follow_the_section_ticks(): void
    {
        $p = $this->staff(['settings.view', 'settings.edit', 'settings_sections.general', 'settings_sections.security']);
        $page = $this->open($p)->get(route('admin.settings.index'))->assertOk()->getContent();

        $this->assertSame(['general', 'security'], $this->sections($page));
        $this->assertMatchesRegularExpression('/<section class="tab-pane st-pane active" id="general"/', $page, 'the first one is open');
        $this->assertMatchesRegularExpression('/<section class="tab-pane st-pane" id="security"/', $page);
        $this->assertSame(2, preg_match_all('/<section class="tab-pane st-pane/', $page));
        $this->assertStringContainsString('id="settingsForm"', $page);
        $this->assertStringContainsString('id="stSave"', $page, 'Settings → Edit saves the sections they can open');
        $this->assertStringNotContainsString('id="statuses-tab"', $page);
        $this->assertStringNotContainsString('name="payment_settings_present"', $page);
        $this->assertStringNotContainsString('name="facebook_url"', $page);
    }

    public function test_when_exactly_one_section_is_open_to_them_settings_opens_on_it(): void
    {
        $page = $this->open($this->staff(['settings.view', 'settings_sections.security']))->get(route('admin.settings.index'))->assertOk()->getContent();
        $this->assertSame(['security'], $this->sections($page));
        $this->assertMatchesRegularExpression('/<section class="tab-pane st-pane active" id="security"/', $page);
        $this->assertMatchesRegularExpression('/class="st-link active" id="security-tab"/', $page);
        $this->assertStringNotContainsString('id="stSave"', $page, 'no Settings → Edit');
    }

    public function test_settings_view_alone_opens_a_page_that_says_nothing_is_switched_on(): void
    {
        $page = $this->open($this->staff(['settings.view']))->get(route('admin.settings.index'))->assertOk()
            ->assertSee('None of the Settings sections is switched on for you yet.')->getContent();
        $this->assertSame([], $this->sections($page));
        $this->assertStringNotContainsString('id="settingsForm"', $page);
    }

    public function test_the_super_admin_and_everyone_with_all_the_ticks_still_see_everything(): void
    {
        $all = array_merge(['settings.view', 'settings.edit', 'settings_statuses.view', 'settings_lead_statuses.view', 'settings_room_statuses.view', 'settings_payment_statuses.view'],
            array_map(fn ($s) => "settings_sections.{$s}", self::TICKED));
        foreach ([$this->staff([], 'super_admin'), $this->staff($all)] as $u) {
            $page = $this->open($u)->get(route('admin.settings.index'))->assertOk()->getContent();
            $this->assertCount(12, $this->sections($page));
            $this->assertStringContainsString('id="leadStatuses"', $page);
            $this->assertStringContainsString('Daily Sheet · Rooms status', $page);
        }
    }

    public function test_saving_only_touches_the_sections_the_person_may_open(): void
    {
        foreach (['recaptcha_enabled' => '1', 'analytics_enabled' => '1', 'show_featured_room_price' => '1', 'facebook_url' => 'https://old.example.test', 'hotel_pan_number' => 'PAN-OLD'] as $k => $v) {
            Setting::set($k, $v);
        }
        $p = $this->staff(['settings.view', 'settings.edit', 'settings_sections.general']);
        $this->open($p)->post(route('admin.settings.update'), [
            'hotel_name' => 'Saved By General', 'facebook_url' => 'https://new.example.test', 'hotel_pan_number' => 'PAN-NEW',
            'payment_settings_present' => 1, 'payment_banks' => [['name' => 'Sneaky Bank']],
        ])->assertRedirect();

        $this->assertSame('Saved By General', Setting::get('hotel_name'));
        $this->assertSame('https://old.example.test', Setting::get('facebook_url'), 'Social Media is not theirs');
        $this->assertSame('PAN-OLD', Setting::get('hotel_pan_number'), 'Leads & Analytics is not theirs');
        $this->assertStringNotContainsString('Sneaky Bank', (string) Setting::get('payment_banks'), 'Payments is not theirs');
        // Switches live in sections they cannot see; a save from General must not flip them off.
        $this->assertSame('1', Setting::get('recaptcha_enabled'));
        $this->assertSame('1', Setting::get('analytics_enabled'));
        $this->assertSame('1', Setting::get('show_featured_room_price'));

        // …while in a section they can open, an unticked switch is off, as it always was.
        $q = $this->staff(['settings.view', 'settings.edit', 'settings_sections.security']);
        $this->open($q)->post(route('admin.settings.update'), ['hotel_name' => 'Not Theirs'])->assertRedirect();
        $this->assertSame('0', Setting::get('recaptcha_enabled'));
        $this->assertSame('Saved By General', Setting::get('hotel_name'));
    }

    public function test_a_person_with_edit_but_no_section_cannot_save_and_mail_accounts_and_rate_types_follow_their_section(): void
    {
        $this->open($this->staff(['settings.view', 'settings.edit']))->post(route('admin.settings.update'), ['hotel_name' => 'Nope'])->assertForbidden();
        $this->assertNotSame('Nope', Setting::get('hotel_name'));

        $general = $this->staff(['settings.view', 'settings.edit', 'settings_sections.general']);
        $this->open($general)->post(route('admin.settings.mail-accounts.store'), ['name' => 'X'])->assertForbidden();   // Email / SMTP is not ticked
        $emailer = $this->staff(['settings.view', 'settings.edit', 'settings_sections.email']);
        $this->open($emailer)->post(route('admin.settings.mail-accounts.store'), ['name' => 'X'])->assertSessionHasErrors();   // allowed in, then rejected by its own validation

        $rates = $this->staff(['settings.view', 'settings.rate_types']);
        $this->open($rates)->post(route('admin.settings.rate-types.store'), ['name' => 'Nope'])->assertForbidden();   // Leads & Analytics is not ticked
        $this->open($this->staff(['settings.view', 'settings.rate_types', 'settings_sections.leads']))->post(route('admin.settings.rate-types.store'), ['name' => ''])->assertSessionHasErrors();
    }

    // ── Daily Sheet cards: each has its own permission ──────────

    public function test_each_daily_sheet_card_shows_only_with_its_own_permission(): void
    {
        $rooms = $this->staff(['settings.view', 'settings_statuses.view', 'settings_statuses.edit', 'settings_room_statuses.view', 'settings_room_statuses.create']);
        $page = $this->open($rooms)->get(route('admin.settings.index'))->assertOk()->getContent();
        $this->assertSame(['statuses'], $this->sections($page));
        $this->assertStringContainsString('Daily Sheet · Rooms status', $page);
        $this->assertStringContainsString('Add a room status', $page);
        foreach (['Daily Sheet · Payment status', 'Add a payment status', 'id="leadStatuses"'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $page, $hidden);
        }

        $payments = $this->staff(['settings.view', 'settings_statuses.view', 'settings_payment_statuses.view']);
        $page = $this->open($payments)->get(route('admin.settings.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Daily Sheet · Payment status', $page);
        foreach (['Daily Sheet · Rooms status', 'Add a payment status', 'Add a room status', 'id="leadStatuses"', 'Save sheet statuses'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $page, $hidden);
        }

        // Statuses → View with no card behind it opens nothing.
        $none = $this->staff(['settings.view', 'settings_statuses.view']);
        $this->assertSame([], $this->sections($this->open($none)->get(route('admin.settings.index'))->assertOk()->getContent()));
    }

    public function test_adding_a_status_needs_the_create_tick_of_its_kind(): void
    {
        $p = $this->staff(['settings.view', 'settings_statuses.view', 'settings_statuses.edit', 'settings_room_statuses.view', 'settings_room_statuses.create']);
        $this->open($p)->post(route('admin.sheet-setup.statuses.store'), ['kind' => 'payment', 'name' => 'CHEQUE LATE', 'color' => '#0E7490'])->assertForbidden();
        $this->assertFalse(Status::where('name', 'CHEQUE LATE')->exists());
        $this->open($p)->post(route('admin.sheet-setup.statuses.store'), ['name' => 'DEPOSIT WAIT', 'color' => '#7C3AED'])->assertRedirect();   // no kind = room
        $this->assertTrue(Status::where(['name' => 'DEPOSIT WAIT', 'kind' => 'room'])->exists());
        $this->open($p)->post(route('admin.sheet-setup.statuses.store'), ['kind' => 'room', 'name' => 'KEYS OUT', 'color' => '#7C3AED'])->assertRedirect();

        $q = $this->staff(['settings.view', 'settings_statuses.view', 'settings_statuses.edit', 'settings_payment_statuses.view', 'settings_payment_statuses.create']);
        $this->open($q)->post(route('admin.sheet-setup.statuses.store'), ['kind' => 'payment', 'name' => 'CHEQUE LATE', 'color' => '#0E7490', 'trigger' => 'record_payment'])->assertRedirect();
        $this->assertTrue(Status::where(['name' => 'CHEQUE LATE', 'kind' => 'payment'])->exists());
        $this->open($q)->post(route('admin.sheet-setup.statuses.store'), ['name' => 'ROOM ONE', 'color' => '#0E7490'])->assertForbidden();
    }

    public function test_saving_the_daily_sheet_form_changes_only_the_kinds_the_person_may_edit(): void
    {
        $continue = Status::where(['kind' => 'room', 'key' => 'continue'])->firstOrFail();
        $paid = Status::where(['kind' => 'payment', 'key' => 'paid'])->firstOrFail();
        $roomName = $continue->name;
        $payName = $paid->name;

        $rooms = $this->staff(['settings.view', 'settings_statuses.view', 'settings_statuses.edit', 'settings_room_statuses.view', 'settings_room_statuses.edit']);
        $this->open($rooms)->put(route('admin.sheet-setup.statuses.update'), [
            'default' => $continue->id,
            'statuses' => [$continue->id => ['name' => 'CARRY ON', 'color' => '#64748B'], $paid->id => ['name' => 'SETTLED', 'color' => '#16A34A']],   // the payment row is posted by hand
        ])->assertRedirect();
        $this->assertSame('CARRY ON', $continue->fresh()->name);
        $this->assertSame($payName, $paid->fresh()->name, 'Payment status is not theirs');

        $payments = $this->staff(['settings.view', 'settings_statuses.view', 'settings_statuses.edit', 'settings_payment_statuses.view', 'settings_payment_statuses.edit']);
        $this->open($payments)->put(route('admin.sheet-setup.statuses.update'), [   // no default: the room card is not theirs, so the form does not post one
            'statuses' => [$continue->id => ['name' => 'HIJACKED', 'color' => '#000000'], $paid->id => ['name' => 'SETTLED', 'color' => '#16A34A']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('SETTLED', $paid->fresh()->name);
        $this->assertSame('CARRY ON', $continue->fresh()->name, 'Rooms status is not theirs');

        $viewer = $this->staff(['settings.view', 'settings_statuses.view', 'settings_statuses.edit', 'settings_room_statuses.view']);
        $this->open($viewer)->put(route('admin.sheet-setup.statuses.update'), ['default' => $continue->id, 'statuses' => [$continue->id => ['name' => 'VIEWER', 'color' => '#64748B']]])->assertForbidden();
        $this->assertSame('CARRY ON', $continue->fresh()->name);

        $continue->update(['name' => $roomName]);
        $paid->update(['name' => $payName]);
    }

    public function test_deleting_a_custom_daily_sheet_status_needs_the_delete_tick_of_its_kind(): void
    {
        $room = Status::create(['kind' => 'room', 'name' => 'TMP ROOM', 'color' => '#112233', 'sort_order' => 90]);
        $pay = Status::create(['kind' => 'payment', 'name' => 'TMP PAY', 'color' => '#112233', 'sort_order' => 90]);
        $p = $this->staff(['settings.view', 'settings_statuses.view', 'settings_statuses.edit', 'settings_room_statuses.view', 'settings_room_statuses.delete']);

        $this->open($p)->delete(route('admin.sheet-setup.statuses.destroy', $pay))->assertForbidden();
        $this->assertNotNull($pay->fresh());
        $this->open($p)->delete(route('admin.sheet-setup.statuses.destroy', $room))->assertRedirect();
        $this->assertNull($room->fresh());

        $edit = $this->staff(['settings.view', 'settings_statuses.view', 'settings_statuses.edit', 'settings_payment_statuses.view', 'settings_payment_statuses.edit']);
        $this->open($edit)->delete(route('admin.sheet-setup.statuses.destroy', $pay))->assertForbidden();   // Edit is not Delete
        $this->assertNotNull($pay->fresh());
    }

    // ── History stays where it was ──────────────────────────────

    public function test_history_still_files_these_changes_under_the_same_modules(): void
    {
        $p = $this->staff(self::LEAD_ONLY);
        $this->open($p)->postJson(route('admin.settings.lead-statuses.store'), ['name' => 'History probe', 'color' => '#0E7490'])->assertOk();
        $this->assertSame('settings', ActivityLog::where('route', 'admin.settings.lead-statuses.store')->latest('id')->value('module'));

        $q = $this->staff(['settings.view', 'settings_statuses.view', 'settings_statuses.edit', 'settings_room_statuses.view', 'settings_room_statuses.create']);
        $this->open($q)->post(route('admin.sheet-setup.statuses.store'), ['name' => 'HISTORY PROBE', 'color' => '#0E7490'])->assertRedirect();
        $this->assertSame('sheet_statuses', ActivityLog::where('route', 'admin.sheet-setup.statuses.store')->latest('id')->value('module'));
        $this->assertArrayHasKey('sheet_statuses', Permissions::modules(), 'its History tick is still in the editor');
        $this->assertEqualsCanonicalizing(['history'], Permissions::modules()['sheet_statuses']['actions']);
    }

    // ── Existing staff keep exactly what they had ───────────────

    public function test_the_migration_gives_existing_staff_the_new_ticks_for_what_they_could_already_do(): void
    {
        $migration = require base_path('database/migrations/2026_12_18_000090_settings_section_permissions.php');
        $users = [
            'settings'   => $this->staff(['settings.view', 'settings.edit', 'settings.rate_types']),
            'lead'       => $this->staff(['settings.view', 'settings.lead_statuses']),
            'sheet_view' => $this->staff(['settings.view', 'sheet_statuses.view', 'sheet_statuses.history']),
            'sheet_all'  => $this->staff(['settings.view', 'sheet_statuses.view', 'sheet_statuses.create', 'sheet_statuses.edit', 'sheet_statuses.delete']),
            'no_settings' => $this->staff(['rooms.view', 'sheet_statuses.view']),
            'other'      => $this->staff(['rooms.view', 'rooms.edit']),
        ];
        $migration->up();
        $migration->up();   // safe to run again
        $perms = fn (string $k) => $users[$k]->fresh()->permissions;
        $sections = array_map(fn ($s) => "settings_sections.{$s}", self::TICKED);

        // Everyone who could open Settings can still open every section; nothing else was added.
        $this->assertEqualsCanonicalizing(array_merge(['settings.view', 'settings.edit', 'settings.rate_types'], $sections), $perms('settings'));
        // "Manage lead statuses" became Statuses view + edit and the four Lead status ticks.
        $this->assertEqualsCanonicalizing(array_merge(['settings.view', 'settings_statuses.view', 'settings_statuses.edit',
            'settings_lead_statuses.view', 'settings_lead_statuses.create', 'settings_lead_statuses.edit', 'settings_lead_statuses.delete'], $sections), $perms('lead'));
        // Sheet Statuses → View became the two Daily Sheet cards (read-only); its History tick stays.
        $this->assertEqualsCanonicalizing(array_merge(['settings.view', 'settings_statuses.view', 'settings_room_statuses.view', 'settings_payment_statuses.view', 'sheet_statuses.history'], $sections), $perms('sheet_view'));
        $this->assertEqualsCanonicalizing(array_merge(['settings.view', 'settings_statuses.view', 'settings_statuses.edit',
            'settings_room_statuses.view', 'settings_room_statuses.create', 'settings_room_statuses.edit', 'settings_room_statuses.delete',
            'settings_payment_statuses.view', 'settings_payment_statuses.create', 'settings_payment_statuses.edit', 'settings_payment_statuses.delete'], $sections), $perms('sheet_all'));
        // No Settings → View: no sections; the old Sheet Statuses tick is converted all the same (it cannot open the page without Settings).
        $this->assertNotContains('settings_sections.general', $perms('no_settings'));
        $this->assertNotContains('sheet_statuses.view', $perms('no_settings'));
        $this->assertSame(['rooms.view', 'rooms.edit'], $perms('other'));

        // …and they can do what they did before.
        $lead = $users['lead']->fresh();
        $this->assertTrue($lead->canRoute('admin.settings.lead-statuses.destroy'));
        $this->assertTrue($lead->canRoute('admin.settings.lead-statuses.store'));
        $all = $users['sheet_all']->fresh();
        $this->assertTrue($all->canRoute('admin.sheet-setup.statuses.update'));
        $this->assertTrue($all->hasPermission('settings_payment_statuses', 'delete'));
        $this->assertFalse($users['sheet_view']->fresh()->canRoute('admin.sheet-setup.statuses.update'));
    }
}
