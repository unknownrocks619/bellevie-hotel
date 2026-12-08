<?php

namespace Tests\Feature\Documents;

use App\Models\Document;
use App\Models\DocumentSignature;
use App\Models\Lead;

class DocumentSignedViewTest extends DocumentTestCase
{
    private function signed(Document $doc, array $attrs = []): DocumentSignature
    {
        $id = 'test/documents/signed/' . uniqid();
        $this->files[$id] = '%PDF signed';
        $sig = DocumentSignature::create($attrs + [
            'document_id' => $doc->id, 'version_id' => $doc->current_version_id, 'method' => 'online',
            'signer_name' => 'Asha Rai', 'signer_company' => 'Acme NGO', 'signer_title' => 'Programme Director',
            'signed_date' => today(), 'signer_email' => 'client@example.test', 'signed_at' => now(), 'ip' => '127.0.0.9',
            'signed_public_id' => $id, 'signed_resource_type' => 'image', 'signed_format' => 'pdf',
        ]);
        $doc->update(['status' => 'signed', 'signed_at' => now()]);
        return $sig;
    }

    public function test_download_needs_download_extra(): void
    {
        $doc = $this->document();
        $this->storedVersion($doc);
        $sig = $this->signed($doc);

        $this->actingAs($this->user('staff', ['documents.view']))->get(route('admin.documents.signed', $doc))->assertForbidden();
        $this->actingAs($this->user('staff', ['documents.view', 'documents.download']))->get(route('admin.documents.signed', $doc))
            ->assertRedirect('https://api.cloudinary.test/download/' . $sig->signed_public_id);
    }

    public function test_download_of_unsigned_document_is_404(): void
    {
        $doc = $this->document();
        $this->storedVersion($doc);
        $this->actingAs($this->user())->get(route('admin.documents.signed', $doc))->assertNotFound();
    }

    public function test_signed_card_shows_signer_details_and_method(): void
    {
        $doc = $this->document();
        $this->storedVersion($doc);
        $this->signed($doc, ['method' => 'in_person', 'signed_date' => '2026-12-03']);

        $this->actingAs($this->user())->get(route('admin.documents.show', $doc))->assertOk()
            ->assertSee('Programme Director')->assertSee('Acme NGO')->assertSee('03 Dec 2026')
            ->assertSee('Signed at the office')->assertSee(route('admin.documents.signed', $doc), false);

        // Without the download extra: details shown, no download link.
        $this->actingAs($this->user('staff', ['documents.view']))->get(route('admin.documents.show', $doc))->assertOk()
            ->assertSee('Programme Director')->assertDontSee(route('admin.documents.signed', $doc), false);
    }

    public function test_lead_page_lists_documents(): void
    {
        $lead = Lead::create([
            'contact_name' => 'Asha Rai', 'organization' => 'Acme NGO', 'email' => 'asha.rai@acme.test',
            'enquiry_type' => 'conference', 'source' => 'phone', 'status' => 'new', 'priority' => 'warm',
        ]);
        $doc = $this->document(['title' => 'Venue hire agreement', 'lead_id' => $lead->id]);

        $this->actingAs($this->user())->get(route('admin.leads.show', $lead))->assertOk()
            ->assertSee('Venue hire agreement')->assertSee(route('admin.documents.show', $doc), false);

        // Staff who can't open documents don't get the card.
        $this->actingAs($this->user('staff', ['leads.view']))->get(route('admin.leads.show', $lead))->assertOk()
            ->assertDontSee('Venue hire agreement');
    }

    public function test_timeline_lists_sent_viewed_signed(): void
    {
        $doc = $this->document(['status' => 'sent']);
        $this->storedVersion($doc);
        $req = $this->linkRequest($doc, 'tok-' . uniqid(), '135790', ['viewed_at' => now()->subHour(), 'verified_at' => now()->subMinutes(30)]);
        $this->signed($doc, ['request_id' => $req->id]);
        $req->update(['status' => 'signed']);

        $res = $this->actingAs($this->user())->get(route('admin.documents.show', $doc))->assertOk();
        $res->assertSee('Timeline')->assertSee('Version 1 uploaded')->assertSee('Signing link sent')
            ->assertSee('Opened by the signer')->assertSee('Code entered')->assertSee('Signed online');
        $res->assertDontSee('135790');
    }

    public function test_signing_record_is_for_super_admins_only(): void
    {
        $doc = $this->document();
        $this->storedVersion($doc);
        $rid = 'test/documents/records/' . uniqid();
        $this->files[$rid] = '%PDF record';
        $this->signed($doc, ['record_public_id' => $rid]);

        $staff = $this->user('staff', ['documents.view', 'documents.download']);
        $this->actingAs($staff)->get(route('admin.documents.signing-record', $doc))->assertForbidden();
        $this->actingAs($staff)->get(route('admin.documents.show', $doc))->assertOk()
            ->assertSee(route('admin.documents.signed', $doc), false)
            ->assertDontSee(route('admin.documents.signing-record', $doc), false)
            ->assertDontSee('IP 127');

        $admin = $this->user();
        $this->actingAs($admin)->get(route('admin.documents.show', $doc))->assertOk()
            ->assertSee(route('admin.documents.signing-record', $doc), false);
        $this->actingAs($admin)->get(route('admin.documents.signing-record', $doc))
            ->assertRedirect('https://api.cloudinary.test/download/' . $rid);
    }

    public function test_signing_record_404_when_none(): void
    {
        $doc = $this->document();
        $this->storedVersion($doc);
        $this->signed($doc, ['method' => 'in_person']);
        $this->actingAs($this->user())->get(route('admin.documents.signing-record', $doc))->assertNotFound();
    }
}
