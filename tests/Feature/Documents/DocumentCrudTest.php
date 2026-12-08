<?php

namespace Tests\Feature\Documents;

use App\Models\Document;
use App\Models\Lead;

class DocumentCrudTest extends DocumentTestCase
{
    private function lead(): Lead
    {
        return Lead::create([
            'contact_name' => 'Asha Rai', 'organization' => 'Acme NGO', 'email' => 'asha.rai@acme.test',
            'enquiry_type' => 'conference', 'source' => 'phone', 'status' => 'new', 'priority' => 'warm',
        ]);
    }

    public function test_list_shows_title_created_category(): void
    {
        $doc = $this->document(['title' => 'Venue hire agreement', 'category' => 'Event agreement']);
        $this->actingAs($this->user())->get(route('admin.documents.index'))
            ->assertOk()->assertSee('Venue hire agreement')->assertSee('Event agreement')
            ->assertSee($doc->created_at->format('d M Y'));
    }

    public function test_filters_by_category_and_status(): void
    {
        $this->document(['title' => 'Alpha contract', 'category' => 'Event agreement']);
        $this->document(['title' => 'Beta contract', 'category' => 'Other', 'status' => 'signed']);
        $admin = $this->user();

        $this->actingAs($admin)->get(route('admin.documents.index', ['category' => 'Other']))
            ->assertSee('Beta contract')->assertDontSee('Alpha contract');
        $this->actingAs($admin)->get(route('admin.documents.index', ['status' => 'draft']))
            ->assertSee('Alpha contract')->assertDontSee('Beta contract');
    }

    public function test_store_prefills_signer_from_lead(): void
    {
        $lead = $this->lead();
        $res = $this->actingAs($this->user())->post(route('admin.documents.store'), [
            'title' => 'Conference contract March', 'description' => 'Hall + lunch', 'category' => 'Conference contract', 'lead_id' => $lead->id,
        ]);
        $doc = Document::where('title', 'Conference contract March')->firstOrFail();
        $res->assertRedirect(route('admin.documents.show', $doc));
        $this->assertSame('asha.rai@acme.test', $doc->signer_email);
        $this->assertSame('Asha Rai', $doc->signer_name);
        $this->assertSame('Acme NGO', $doc->signer_company);
        $this->assertSame('draft', $doc->status);
        $this->assertNotNull($doc->created_by);
    }

    public function test_store_rejects_unknown_category(): void
    {
        $this->actingAs($this->user())->post(route('admin.documents.store'), ['title' => 'X', 'category' => 'Nope'])
            ->assertSessionHasErrors('category');
    }

    public function test_update_refused_when_signed(): void
    {
        $doc = $this->document(['status' => 'signed']);
        $this->actingAs($this->user())->put(route('admin.documents.update', $doc), ['title' => 'Changed', 'category' => 'Other'])
            ->assertSessionHas('error');
        $this->assertSame('Hall hire contract', $doc->fresh()->title);
    }

    public function test_staff_cannot_delete_signed_super_admin_can(): void
    {
        $doc = $this->document(['status' => 'signed']);
        $this->actingAs($this->user('staff', ['documents.view', 'documents.delete']))
            ->delete(route('admin.documents.destroy', $doc))->assertSessionHas('error');
        $this->assertNotNull($doc->fresh());

        $this->actingAs($this->user())->delete(route('admin.documents.destroy', $doc))->assertRedirect(route('admin.documents.index'));
        $this->assertSoftDeleted('documents', ['id' => $doc->id]);
    }

    public function test_cancel_and_reopen(): void
    {
        $doc = $this->document(['status' => 'sent']);
        $this->version($doc);
        $req = $this->linkRequest($doc, 'tok-' . uniqid(), '123123');
        $admin = $this->user();

        $this->actingAs($admin)->patch(route('admin.documents.status', $doc), ['action' => 'cancel'])->assertRedirect();
        $this->assertSame('cancelled', $doc->fresh()->status);
        $this->assertSame('cancelled', $req->fresh()->status);

        $this->actingAs($admin)->patch(route('admin.documents.status', $doc), ['action' => 'reopen'])->assertRedirect();
        $this->assertSame('draft', $doc->fresh()->status);
    }

    public function test_masked_staff_see_masked_signer_email(): void
    {
        $doc = $this->document(['signer_email' => 'secret.person@acme.test']);
        $this->actingAs($this->user('staff', ['documents.view']))->get(route('admin.documents.show', $doc))
            ->assertOk()->assertDontSee('secret.person@acme.test')->assertSee('@acme.test');
    }

    public function test_delete_is_soft_and_keeps_versions_signature_and_files(): void
    {
        $doc = $this->document(['status' => 'signed', 'signed_at' => now()]);
        $v = $this->storedVersion($doc);
        $sig = \App\Models\DocumentSignature::create([
            'document_id' => $doc->id, 'version_id' => $v->id, 'method' => 'in_person', 'signer_name' => 'Asha Rai',
            'signer_company' => 'Acme NGO', 'signer_title' => 'Director', 'signed_date' => today(), 'signed_at' => now(),
        ]);
        $files = array_keys($this->files);

        $this->actingAs($this->user())->delete(route('admin.documents.destroy', $doc))->assertRedirect(route('admin.documents.index'));

        $this->assertSoftDeleted('documents', ['id' => $doc->id]);
        $this->assertDatabaseHas('document_versions', ['id' => $v->id]);
        $this->assertDatabaseHas('document_signatures', ['id' => $sig->id]);
        $this->assertSame($files, array_keys($this->files)); // nothing removed from storage
        $this->assertNotNull(\App\Models\Document::withTrashed()->find($doc->id));
        $this->actingAs($this->user())->get(route('admin.documents.index'))->assertDontSee(route('admin.documents.show', $doc), false);
    }
}
