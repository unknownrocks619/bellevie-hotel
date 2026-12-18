<?php

namespace Tests\Feature\Admin;

use App\Models\MailAccount;
use App\Models\Setting;
use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Layout of Settings: side menu, one pane per group, one save bar. Saving itself is covered by the feature tests of each group. */
class SettingsPageTest extends TestCase
{
    use DatabaseTransactions;

    private const SECTIONS = ['general', 'appearance', 'social', 'pricing', 'payments', 'invoices', 'bookings', 'documents', 'leads', 'statuses', 'email', 'security'];

    private function as(string $role, array $permissions = []): static
    {
        $u = User::create([
            'name' => 'Sp ' . uniqid(), 'email' => uniqid('sp') . '@example.test', 'password' => bcrypt('secret-pass1'),
            'role' => $role, 'permissions' => $permissions, 'is_active' => true,
        ]);

        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    public function test_every_group_has_a_menu_entry_and_a_pane_and_old_links_still_work(): void
    {
        $page = $this->as('super_admin')->get(route('admin.settings.index'))->assertOk()->getContent();

        foreach (self::SECTIONS as $id) {
            $this->assertStringContainsString('data-bs-target="#' . $id . '"', $page, "menu entry for #{$id}");
            $this->assertMatchesRegularExpression('/<section class="tab-pane st-pane[^"]*" id="' . $id . '"/', $page, "pane for #{$id}");
        }
        // Pages elsewhere link to Settings#email, #payments and #bookings.
        $this->assertSame(count(self::SECTIONS), substr_count($page, 'data-bs-toggle="pill"'));
        // One form, one save bar.
        $this->assertSame(1, substr_count($page, 'id="settingsForm"'));
        $this->assertSame(1, substr_count($page, 'id="stSave"'));
        // Markers the controller looks for before it touches a group's settings.
        foreach (['payment_settings_present', 'invoice_settings_present', 'document_settings_present', 'no_show_reasons_present', 'two_factor_present', 'protect_present'] as $marker) {
            $this->assertStringContainsString('name="' . $marker . '"', $page, $marker);
        }
        // Check-in / check-out time (Daily Sheet late check-out reads check_out_time).
        $this->assertStringContainsString('name="check_in_time"', $page);
        $this->assertStringContainsString('name="check_out_time"', $page);
    }

    public function test_the_values_are_shown_in_their_fields(): void
    {
        Setting::set('hotel_name', 'Hotel Layout Test');
        Setting::set('check_out_time', '10:30');
        Setting::set('vat_label', 'TVA');

        $page = $this->as('super_admin')->get(route('admin.settings.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/name="hotel_name"[^>]*value="Hotel Layout Test"/', $page);
        $this->assertMatchesRegularExpression('/name="check_out_time"[^>]*value="10:30"/', $page);
        $this->assertMatchesRegularExpression('/name="vat_label"[^>]*value="TVA"/', $page);
    }

    public function test_mail_accounts_are_listed_with_their_actions(): void
    {
        MailAccount::create(['name' => 'Reservations Layout', 'host' => 'smtp.layout.test', 'port' => 587, 'encryption' => 'tls', 'from_address' => 'res@layout.test',
            'from_name' => 'Bellevie Reservations', 'is_default' => true, 'is_active' => true]);
        MailAccount::create(['name' => 'Sales Layout', 'host' => 'mail.layout.test', 'port' => 465, 'encryption' => 'ssl', 'from_address' => 'sales@layout.test', 'is_active' => false]);

        $this->as('super_admin')->get(route('admin.settings.index'))->assertOk()
            ->assertSee('Reservations Layout')->assertSee('smtp.layout.test:587')->assertSee('Default')
            ->assertSee('Sales Layout')->assertSee('mail.layout.test:465')
            ->assertSee('data-mail-account="new"', false)->assertSee('data-mail-test=', false);
    }

    public function test_the_save_bar_is_only_for_people_who_can_edit_settings(): void
    {
        $this->as('staff', ['settings.view', 'settings_sections.general'])->get(route('admin.settings.index'))->assertOk()
            ->assertSee('Hotel settings')->assertDontSee('id="stSave"', false);

        $this->as('staff', ['settings.view', 'settings.edit', 'settings_sections.general'])->get(route('admin.settings.index'))->assertOk()
            ->assertSee('id="stSave"', false);
    }
}
