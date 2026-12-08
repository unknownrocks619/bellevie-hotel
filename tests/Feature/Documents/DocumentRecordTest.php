<?php

namespace Tests\Feature\Documents;

use Illuminate\Http\UploadedFile;

class DocumentRecordTest extends DocumentTestCase
{
    private function input(array $over = []): array
    {
        return $over + [
            'file' => UploadedFile::fake()->createWithContent('signed-scan.pdf', PdfInspectorTest::pdf()),
            'method' => 'in_person', 'name' => 'Asha Rai', 'company' => 'Acme NGO', 'title' => 'Director', 'date' => today()->toDateString(),
        ];
    }

    public function test_record_marks_signed_and_cancels_active_link(): void
    {
        $doc = $this->document(['status' => 'sent']);
        $this->storedVersion($doc);
        $req = $this->linkRequest($doc, 'tok-' . uniqid(), '246802');

        $this->actingAs($this->user())->post(route('admin.documents.record', $doc), $this->input())->assertRedirect()->assertSessionHas('success');

        $doc->refresh();
        $this->assertSame('signed', $doc->status);
        $this->assertSame('cancelled', $req->fresh()->status);
        $sig = $doc->signature;
        $this->assertSame('in_person', $sig->method);
        $this->assertSame('Director', $sig->signer_title);
        $this->assertNotNull($sig->recorded_by);
        $this->assertArrayHasKey($sig->signed_public_id, $this->files);
    }

    public function test_record_accepts_a_photo(): void
    {
        $doc = $this->document();
        $this->storedVersion($doc);
        $this->actingAs($this->user())->post(route('admin.documents.record', $doc), $this->input([
            'file' => UploadedFile::fake()->image('scan.jpg', 800, 1100), 'method' => 'returned',
        ]))->assertSessionHas('success');
        $sig = $doc->fresh()->signature;
        $this->assertSame('jpg', $sig->signed_format);
        $this->assertSame('returned', $sig->method);
    }

    public function test_record_needs_record_extra(): void
    {
        $doc = $this->document();
        $this->storedVersion($doc);
        $this->actingAs($this->user('staff', ['documents.view', 'documents.edit']))
            ->post(route('admin.documents.record', $doc), $this->input())->assertForbidden();
    }

    public function test_record_requires_all_four_fields(): void
    {
        $doc = $this->document();
        $this->storedVersion($doc);
        $this->actingAs($this->user())->post(route('admin.documents.record', $doc), $this->input(['company' => '', 'title' => '']))
            ->assertSessionHasErrors(['company', 'title']);
        $this->assertSame('draft', $doc->fresh()->status);
    }
}
