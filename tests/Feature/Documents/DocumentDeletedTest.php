<?php

namespace Tests\Feature\Documents;

use App\Models\Document;

/** Deleted documents: a super-admin "Deleted" tab, read-only page, restore. */
class DocumentDeletedTest extends DocumentTestCase
{
    private function deleted(array $attrs = []): Document
    {
        $doc = $this->document($attrs + ['title' => 'Old supplier agreement ' . uniqid()]);
        $this->storedVersion($doc);
        $this->actingAs($this->user())->delete(route('admin.documents.destroy', $doc));
        $this->flushSession(); // the "… deleted." message names the title
        return $doc->fresh() ?? Document::withTrashed()->find($doc->id);
    }

    public function test_delete_records_who_deleted(): void
    {
        $admin = $this->user();
        $doc = $this->document();
        $this->actingAs($admin)->delete(route('admin.documents.destroy', $doc));
        $this->assertSame($admin->id, (int) Document::withTrashed()->find($doc->id)->deleted_by);
    }

    public function test_deleted_tab_lists_deleted_documents_for_super_admin(): void
    {
        $doc = $this->deleted();
        $admin = $this->user();

        $this->actingAs($admin)->get(route('admin.documents.index'))->assertOk()
            ->assertDontSee($doc->title)->assertSee('Deleted');
        $this->actingAs($admin)->get(route('admin.documents.index', ['deleted' => 1]))->assertOk()
            ->assertSee($doc->title)->assertSee(route('admin.documents.restore', $doc), false);
    }

    public function test_staff_never_see_deleted_documents(): void
    {
        $doc = $this->deleted();
        $staff = $this->user('staff', ['documents.view', 'documents.edit', 'documents.delete']);

        $this->actingAs($staff)->get(route('admin.documents.index', ['deleted' => 1]))->assertOk()
            ->assertDontSee($doc->title)->assertDontSee('?deleted=1', false);
        $this->actingAs($staff)->get(route('admin.documents.show', $doc))->assertNotFound();
        $this->actingAs($staff)->patch(route('admin.documents.restore', $doc))->assertForbidden();
        $this->assertTrue(Document::withTrashed()->find($doc->id)->trashed());
    }

    public function test_super_admin_opens_deleted_document_read_only(): void
    {
        $doc = $this->deleted();
        $admin = $this->user();

        $this->actingAs($admin)->get(route('admin.documents.show', $doc))->assertOk()
            ->assertSee('This document was deleted')->assertSee(route('admin.documents.restore', $doc), false)
            ->assertDontSee('Get it signed')->assertDontSee('action="' . route('admin.documents.versions.store', $doc) . '"', false);
        $this->actingAs($admin)->get(route('admin.documents.versions.show', [$doc, $doc->current_version_id]))->assertOk();

        // Nothing can be changed while deleted.
        $this->actingAs($admin)->put(route('admin.documents.update', $doc), ['title' => 'X', 'category' => 'Other'])->assertNotFound();
    }

    public function test_restore_brings_it_back_as_draft(): void
    {
        $doc = $this->deleted(['status' => 'sent']);
        $this->actingAs($this->user())->patch(route('admin.documents.restore', $doc))
            ->assertRedirect(route('admin.documents.show', $doc))->assertSessionHas('success');

        $doc = Document::find($doc->id);
        $this->assertNotNull($doc);
        $this->assertNull($doc->deleted_by);
        $this->assertSame('draft', $doc->status); // its signing link was cancelled on delete
    }

    public function test_restored_signed_document_stays_signed(): void
    {
        $doc = $this->deleted(['status' => 'signed', 'signed_at' => now()]);
        $this->actingAs($this->user())->patch(route('admin.documents.restore', $doc));
        $this->assertSame('signed', Document::find($doc->id)->status);
    }
}
