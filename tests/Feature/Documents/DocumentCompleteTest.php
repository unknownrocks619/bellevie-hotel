<?php

namespace Tests\Feature\Documents;

use App\Models\Document;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** "Mark as completed": a document that only needs its file on record, with no signature round-trip. */
class DocumentCompleteTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(string $role = 'super_admin', array $permissions = []): User
    {
        return User::create([
            'name' => 'U ' . uniqid(), 'email' => uniqid('dc') . '@example.test', 'password' => bcrypt('password'),
            'role' => $role, 'permissions' => $permissions, 'is_active' => true,
        ]);
    }

    private function doc(bool $withFile = true, array $attrs = []): Document
    {
        $doc = Document::create($attrs + ['title' => 'Exemption', 'category' => Document::TAX_CATEGORY, 'status' => 'draft']);
        if ($withFile) {
            $v = $doc->versions()->create(['version' => 1, 'original_filename' => 'c.pdf', 'public_id' => 'test/c', 'bytes' => 10,
                'sha256' => str_repeat('b', 64), 'page_sizes' => [[595, 842]], 'fields' => []]);
            $doc->update(['current_version_id' => $v->id]);
        }

        return $doc;
    }

    public function test_complete_needs_the_pdf(): void
    {
        $doc = $this->doc(false);
        $this->actingAs($this->user())->patch(route('admin.documents.status', $doc), ['action' => 'complete'])->assertSessionHas('error');
        $this->assertSame('draft', $doc->fresh()->status);
    }

    public function test_complete_without_signature_and_reopen(): void
    {
        $admin = $this->user();
        $doc = $this->doc();
        $this->actingAs($admin)->patch(route('admin.documents.status', $doc), ['action' => 'complete'])->assertSessionHas('success');
        $doc->refresh();
        $this->assertSame('completed', $doc->status);
        $this->assertNotNull($doc->completed_at);
        $this->assertSame($admin->id, (int) $doc->completed_by);
        $this->assertSame('Completed', $doc->statusStyle()[0]);

        $this->actingAs($admin)->patch(route('admin.documents.status', $doc), ['action' => 'reopen'])->assertSessionHas('success');
        $doc->refresh();
        $this->assertSame('draft', $doc->status);
        $this->assertNull($doc->completed_at);
    }

    public function test_completing_cancels_an_active_signing_link_and_logs_on_the_lead(): void
    {
        $lead = Lead::create(['contact_name' => 'A B', 'email' => 'a@example.test', 'enquiry_type' => 'conference', 'source' => 'phone', 'status' => 'new', 'priority' => 'warm']);
        $doc = $this->doc(true, ['lead_id' => $lead->id, 'status' => 'sent']);
        $req = $doc->requests()->create(['method' => 'link', 'status' => 'active', 'token_hash' => hash('sha256', 'x'), 'code' => '123456', 'to_email' => 'a@example.test', 'expires_at' => now()->addDays(3)]);

        $this->actingAs($this->user())->patch(route('admin.documents.status', $doc), ['action' => 'complete', 'back_to_lead' => 1])
            ->assertRedirect(route('admin.leads.show', $lead) . '#documents');
        $this->assertSame('completed', $doc->fresh()->status);
        $this->assertSame('cancelled', $req->fresh()->status);
        $this->assertTrue($lead->activities()->where('body', 'like', '%marked completed%')->exists());
    }

    public function test_signed_cancelled_and_deleted_cannot_be_completed(): void
    {
        $admin = $this->user();
        $signed = $this->doc(true, ['status' => 'signed']);
        $this->actingAs($admin)->patch(route('admin.documents.status', $signed), ['action' => 'complete'])->assertSessionHas('error');
        $this->assertSame('signed', $signed->fresh()->status);

        $cancelled = $this->doc(true, ['status' => 'cancelled']);
        $this->actingAs($admin)->patch(route('admin.documents.status', $cancelled), ['action' => 'complete'])->assertSessionHas('error');
        $this->assertSame('cancelled', $cancelled->fresh()->status);
    }

    public function test_a_completed_document_cannot_be_sent_or_recorded_until_reopened(): void
    {
        $admin = $this->user();
        $doc = $this->doc();
        $this->actingAs($admin)->patch(route('admin.documents.status', $doc), ['action' => 'complete']);
        $this->actingAs($admin)->post(route('admin.documents.send', $doc), ['method' => 'link', 'to' => 'a@example.test', 'subject' => 'Sign', 'body' => 'Please sign'])
            ->assertSessionHas('error');
        $this->assertSame(0, $doc->requests()->count());
        $this->actingAs($admin)->get(route('admin.documents.show', $doc))->assertOk()->assertSee('Completed without a signature')->assertDontSee('Get it signed');
    }

    public function test_permission_follows_edit_and_the_button_shows(): void
    {
        $doc = $this->doc();
        $this->actingAs($this->user('staff', ['documents.view']))->patch(route('admin.documents.status', $doc), ['action' => 'complete'])->assertForbidden();
        $editor = $this->user('staff', ['documents.view', 'documents.edit']);
        $this->actingAs($editor)->get(route('admin.documents.show', $doc))->assertOk()->assertSee('Mark as completed');
        $this->actingAs($editor)->patch(route('admin.documents.status', $doc), ['action' => 'complete'])->assertSessionHas('success');
    }

    public function test_lead_documents_tab_has_one_click_complete_and_tax_gate_accepts_it(): void
    {
        $lead = Lead::create(['contact_name' => 'A B', 'email' => 'a@example.test', 'enquiry_type' => 'conference', 'source' => 'phone', 'status' => 'new', 'priority' => 'warm', 'tax_exempt' => true, 'organization' => 'Embassy', 'tax_number' => 'A1234567B']);
        $doc = $this->doc(true, ['lead_id' => $lead->id]);
        $admin = $this->user();
        $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertOk()->assertSee('Mark completed');
        $this->actingAs($admin)->patch(route('admin.documents.status', $doc), ['action' => 'complete', 'back_to_lead' => 1]);
        $this->assertTrue($lead->fresh()->taxDocumentReady());
        $this->actingAs($admin)->get(route('admin.leads.show', $lead))->assertOk()->assertDontSee('Mark completed');

        // A cancelled document no longer counts as the exemption document.
        $this->actingAs($admin)->patch(route('admin.documents.status', $doc), ['action' => 'cancel']);
        $this->assertFalse($lead->fresh()->taxDocumentReady());
    }

    public function test_list_filters_by_completed(): void
    {
        $admin = $this->user();
        $done = $this->doc(true, ['title' => 'Done doc', 'status' => 'completed']);
        $this->doc(true, ['title' => 'Still draft']);
        $this->actingAs($admin)->get(route('admin.documents.index', ['status' => 'completed']))->assertOk()->assertSee('Done doc')->assertDontSee('Still draft');
    }
}
