<?php

namespace Tests\Feature\Documents;

use Illuminate\Http\UploadedFile;

class DocumentVersionTest extends DocumentTestCase
{
    private function upload(array $pages = ['P'], string $name = 'contract.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, PdfInspectorTest::pdf($pages));
    }

    public function test_first_upload_creates_v1(): void
    {
        $doc = $this->document();
        $this->actingAs($this->user())->post(route('admin.documents.versions.store', $doc), ['file' => $this->upload(['P', 'L'])])
            ->assertRedirect()->assertSessionHas('success');

        $doc->refresh();
        $v = $doc->currentVersion;
        $this->assertSame(1, (int) $v->version);
        $this->assertSame('contract.pdf', $v->original_filename);
        $this->assertCount(2, $v->page_sizes);
        $this->assertSame([], $v->boxes());
        $this->assertSame(hash('sha256', $this->files[$v->public_id]), $v->sha256);
    }

    public function test_second_upload_copies_boxes_and_drops_missing_pages(): void
    {
        $doc = $this->document();
        $this->storedVersion($doc, ['P', 'P', 'P'], [
            ['id' => 'a', 'page' => 1, 'x' => 0.1, 'y' => 0.1, 'w' => 0.3, 'h' => 0.1],
            ['id' => 'c', 'page' => 3, 'x' => 0.1, 'y' => 0.8, 'w' => 0.3, 'h' => 0.1],
        ]);
        $this->actingAs($this->user())->post(route('admin.documents.versions.store', $doc), ['file' => $this->upload(['P', 'P'])])->assertRedirect();

        $v = $doc->fresh()->currentVersion;
        $this->assertSame(2, (int) $v->version);
        $this->assertSame(['a'], array_column($v->boxes(), 'id'));
    }

    public function test_upload_replaces_active_requests_and_returns_to_draft(): void
    {
        $doc = $this->document(['status' => 'sent']);
        $this->storedVersion($doc);
        $req = $this->linkRequest($doc, 'tok-' . uniqid(), '222222');

        $this->actingAs($this->user())->post(route('admin.documents.versions.store', $doc), ['file' => $this->upload()])->assertRedirect();
        $this->assertSame('replaced', $req->fresh()->status);
        $this->assertSame('draft', $doc->fresh()->status);
    }

    public function test_invalid_pdf_refused(): void
    {
        $doc = $this->document();
        $bad = UploadedFile::fake()->createWithContent('broken.pdf', "%PDF-1.7\nthis is not really a pdf");
        $this->actingAs($this->user())->post(route('admin.documents.versions.store', $doc), ['file' => $bad])
            ->assertSessionHasErrors('file');
        $this->assertNull($doc->fresh()->current_version_id);
        // The real reason is added in brackets so a refusal can be diagnosed.
        $this->assertStringContainsString('[', session('errors')->first('file'));
    }

    public function test_upload_refused_when_signed(): void
    {
        $doc = $this->document(['status' => 'signed']);
        $this->actingAs($this->user())->post(route('admin.documents.versions.store', $doc), ['file' => $this->upload()])
            ->assertSessionHas('error');
        $this->assertSame(0, $doc->versions()->count());
    }

    public function test_old_version_super_admin_only(): void
    {
        $doc = $this->document();
        $old = $this->storedVersion($doc);
        $cur = $this->storedVersion($doc);
        $staff = $this->user('staff', ['documents.view']);

        $this->actingAs($staff)->get(route('admin.documents.versions.show', [$doc, $cur]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($staff)->get(route('admin.documents.versions.show', [$doc, $old]))->assertForbidden();
        $this->actingAs($this->user())->get(route('admin.documents.versions.show', [$doc, $old]))->assertOk();
    }

    public function test_fields_saved_and_validated(): void
    {
        $doc = $this->document();
        $this->storedVersion($doc, ['P', 'P'], []);
        $admin = $this->user();

        $this->actingAs($admin)->putJson(route('admin.documents.fields', $doc), ['fields' => [
            ['page' => 2, 'x' => 0.5, 'y' => 0.8, 'w' => 0.4, 'h' => 0.1],
        ]])->assertOk();
        $boxes = $doc->fresh()->currentVersion->boxes();
        $this->assertCount(1, $boxes);
        $this->assertSame(2, $boxes[0]['page']);
        $this->assertNotEmpty($boxes[0]['id']);

        // Box running off the right edge, and a page that doesn't exist.
        $this->actingAs($admin)->putJson(route('admin.documents.fields', $doc), ['fields' => [['page' => 1, 'x' => 0.8, 'y' => 0.1, 'w' => 0.4, 'h' => 0.1]]])->assertStatus(422);
        $this->actingAs($admin)->putJson(route('admin.documents.fields', $doc), ['fields' => [['page' => 3, 'x' => 0.1, 'y' => 0.1, 'w' => 0.4, 'h' => 0.1]]])->assertStatus(422);
        $this->assertCount(1, $doc->fresh()->currentVersion->boxes());
    }
}
