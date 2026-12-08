<?php

namespace Tests\Feature\Documents;

use App\Models\Document;
use App\Support\Permissions;

class DocumentPermissionsTest extends DocumentTestCase
{
    public function test_documents_module_in_crm_group(): void
    {
        $mods = Permissions::modules();
        $this->assertArrayHasKey('documents', $mods);
        $this->assertSame('CRM', $mods['documents']['group']);
        $this->assertSame('Documents', $mods['documents']['label']);
        foreach (['view', 'create', 'edit', 'delete', 'history', 'send', 'record', 'download'] as $a) {
            $this->assertContains($a, $mods['documents']['actions']);
        }
    }

    public function test_routes_map_to_actions(): void
    {
        $this->assertSame(['documents', 'view'], Permissions::forRoute('admin.documents.index'));
        $this->assertSame(['documents', 'send'], Permissions::forRoute('admin.documents.send'));
        $this->assertSame(['documents', 'send'], Permissions::forRoute('admin.documents.composer'));
        $this->assertSame(['documents', 'record'], Permissions::forRoute('admin.documents.record'));
        $this->assertSame(['documents', 'download'], Permissions::forRoute('admin.documents.signed'));
        $this->assertSame(['documents', 'edit'], Permissions::forRoute('admin.documents.versions.store'));
        $this->assertTrue(Permissions::isSuperAdminOnly('admin.documents.requests.code'));
    }

    public function test_staff_without_view_gets_403_on_index(): void
    {
        $this->actingAs($this->user('staff', ['guests.view']))
            ->get(route('admin.documents.index'))->assertForbidden();
    }

    public function test_sidebar_shows_documents_only_with_view(): void
    {
        $this->actingAs($this->user('staff', ['guests.view']))
            ->get(route('admin.guests.index'))->assertOk()->assertDontSee(route('admin.documents.index'), false);
        $this->actingAs($this->user('staff', ['guests.view', 'documents.view']))
            ->get(route('admin.guests.index'))->assertOk()->assertSee(route('admin.documents.index'), false);
    }

    public function test_send_route_needs_send_extra(): void
    {
        $doc = $this->document();
        $this->actingAs($this->user('staff', ['documents.view', 'documents.edit']))
            ->post(route('admin.documents.send', $doc), [])->assertForbidden();
    }

    public function test_show_code_route_super_admin_only(): void
    {
        $doc = $this->document();
        $this->version($doc);
        $req = $this->linkRequest($doc, 'tok-' . uniqid(), '654321');
        $this->actingAs($this->user('staff', ['documents.view', 'documents.edit', 'documents.send']))
            ->getJson(route('admin.documents.requests.code', [$doc, $req]))->assertForbidden();
    }

    public function test_settings_save_link_days_and_categories(): void
    {
        $admin = $this->user();
        $this->actingAs($admin)->post(route('admin.settings.update'), [
            'document_settings_present' => 1, 'document_link_days' => 7,
            'document_categories' => [' NDA ', 'nda', '', 'Conference contract'],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(7, Document::linkDays());
        $this->assertSame(['NDA', 'Conference contract'], Document::categories());

        $this->actingAs($admin)->post(route('admin.settings.update'), ['document_settings_present' => 1, 'document_link_days' => 500])
            ->assertSessionHasErrors('document_link_days');
    }
}
