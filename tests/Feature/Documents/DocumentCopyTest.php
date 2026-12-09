<?php

namespace Tests\Feature\Documents;

use App\Models\Document;
use App\Models\Lead;
use Illuminate\Http\UploadedFile;

/** One original document added to several leads: each lead gets its own copy (status, signing, completion, file). */
class DocumentCopyTest extends DocumentTestCase
{
    private function lead(string $name, string $org): Lead
    {
        return Lead::create(['contact_name' => $name, 'organization' => $org, 'email' => strtolower($name) . '@example.test',
            'enquiry_type' => 'conference', 'source' => 'phone', 'status' => 'new', 'priority' => 'warm']);
    }

    private function original(): Document
    {
        $doc = $this->document(['title' => 'Marketing Email', 'category' => 'Other']);
        $v = $this->storedVersion($doc, ['P'], [['id' => 'a', 'page' => 1, 'x' => 0.1, 'y' => 0.1, 'w' => 0.3, 'h' => 0.08]]);
        $doc->update(['current_version_id' => $v->id]);

        return $doc->fresh();
    }

    private function pdfUpload(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('v.pdf', PdfInspectorTest::pdf(['P']));
    }

    private function attach(Document $doc, Lead $lead)
    {
        return $this->actingAs($this->user())->patch(route('admin.documents.attach', $doc), ['lead_id' => $lead->id]);
    }

    public function test_each_lead_gets_its_own_copy_with_the_file_and_boxes(): void
    {
        $doc = $this->original();
        $ram = $this->lead('Ram', 'Company A');
        $shyam = $this->lead('Shyam', 'Company B');
        $this->attach($doc, $ram)->assertSessionHas('success');
        $this->attach($doc, $shyam)->assertSessionHas('success');

        $this->assertNull($doc->fresh()->lead_id);
        $copies = $doc->copies()->get();
        $this->assertCount(2, $copies);
        $c = $copies->firstWhere('lead_id', $ram->id);
        $this->assertSame('Marketing Email', $c->title);
        $this->assertSame('draft', $c->status);
        $this->assertSame('Ram', $c->signer_name);
        $this->assertSame('Company A', $c->signer_company);
        $this->assertSame($doc->currentVersion->public_id, $c->currentVersion->public_id);
        $this->assertCount(1, $c->currentVersion->boxes());
        $this->assertTrue($c->follows_master);
        $this->assertTrue($ram->activities()->where('body', 'like', '%own copy%')->exists());
    }

    public function test_cannot_add_the_same_original_twice_to_a_lead(): void
    {
        $doc = $this->original();
        $ram = $this->lead('Ram', 'Company A');
        $this->attach($doc, $ram);
        $this->attach($doc, $ram)->assertSessionHas('error');
        $this->assertSame(1, $doc->copies()->count());
    }

    public function test_completing_one_copy_leaves_the_other_open(): void
    {
        $doc = $this->original();
        $ram = $this->lead('Ram', 'Company A');
        $shyam = $this->lead('Shyam', 'Company B');
        $this->attach($doc, $ram);
        $this->attach($doc, $shyam);
        $ramCopy = $doc->copies()->where('lead_id', $ram->id)->first();
        $shyamCopy = $doc->copies()->where('lead_id', $shyam->id)->first();
        $shyamCopy->update(['status' => 'sent']);

        $this->actingAs($this->user())->patch(route('admin.documents.status', $ramCopy), ['action' => 'complete', 'back_to_lead' => 1])->assertSessionHas('success');
        $this->assertSame('completed', $ramCopy->fresh()->status);
        $this->assertSame('sent', $shyamCopy->fresh()->status);
        $this->assertSame('draft', $doc->fresh()->status);
    }

    public function test_removing_from_a_lead_deletes_only_that_copy(): void
    {
        $doc = $this->original();
        $ram = $this->lead('Ram', 'Company A');
        $shyam = $this->lead('Shyam', 'Company B');
        $this->attach($doc, $ram);
        $this->attach($doc, $shyam);
        $ramCopy = $doc->copies()->where('lead_id', $ram->id)->first();

        $this->actingAs($this->user())->delete(route('admin.documents.detach', $ramCopy))->assertRedirect(route('admin.leads.show', $ram) . '#documents');
        $this->assertSoftDeleted('documents', ['id' => $ramCopy->id]);
        $this->assertSame(1, $doc->copies()->count());
        $this->assertNotNull($doc->fresh());
        // The lead can get a fresh copy again afterwards.
        $this->attach($doc, $ram)->assertSessionHas('success');
        $this->assertSame(2, $doc->copies()->count());
    }

    public function test_staff_cannot_remove_a_signed_copy_but_super_admin_can(): void
    {
        $doc = $this->original();
        $ram = $this->lead('Ram', 'Company A');
        $this->attach($doc, $ram);
        $copy = $doc->copies()->first();
        $copy->update(['status' => 'signed']);

        $this->actingAs($this->user('staff', ['leads.view', 'documents.view', 'documents.detach']))
            ->delete(route('admin.documents.detach', $copy))->assertSessionHas('error');
        $this->assertNull($copy->fresh()->deleted_at);
        $this->actingAs($this->user())->delete(route('admin.documents.detach', $copy))->assertSessionHas('success');
        $this->assertSoftDeleted('documents', ['id' => $copy->id]);
    }

    public function test_new_file_on_the_original_reaches_following_draft_copies_only(): void
    {
        $doc = $this->original();
        $leads = [$this->lead('Ram', 'A'), $this->lead('Shyam', 'B'), $this->lead('Hari', 'C'), $this->lead('Sita', 'D')];
        foreach ($leads as $l) {
            $this->attach($doc, $l);
        }
        [$draft, $sent, $own, $done] = collect($leads)->map(fn ($l) => $doc->copies()->where('lead_id', $l->id)->first())->all();
        $sent->update(['status' => 'sent']);
        $done->update(['status' => 'completed']);
        $oldFile = $doc->currentVersion->public_id;
        // "own": customised copy (own file)
        $own->update(['follows_master' => false]);

        $this->actingAs($this->user())->post(route('admin.documents.versions.store', $doc), ['file' => $this->pdfUpload()])->assertRedirect();
        $newFile = $doc->fresh()->currentVersion->public_id;
        $this->assertNotSame($oldFile, $newFile);

        $this->assertSame($newFile, $draft->fresh()->currentVersion->public_id);   // follows, still draft → updated
        $this->assertSame($oldFile, $sent->fresh()->currentVersion->public_id);    // already sent → untouched
        $this->assertSame($oldFile, $done->fresh()->currentVersion->public_id);    // completed → untouched
        $this->assertSame($oldFile, $own->fresh()->currentVersion->public_id);     // own file → untouched
        $this->assertTrue($sent->fresh()->masterHasNewerVersion());
        $this->assertFalse($own->fresh()->masterHasNewerVersion());
    }

    public function test_new_file_on_one_copy_changes_only_that_copy(): void
    {
        $doc = $this->original();
        $ram = $this->lead('Ram', 'A');
        $shyam = $this->lead('Shyam', 'B');
        $this->attach($doc, $ram);
        $this->attach($doc, $shyam);
        $ramCopy = $doc->copies()->where('lead_id', $ram->id)->first();
        $shyamCopy = $doc->copies()->where('lead_id', $shyam->id)->first();
        $oldFile = $doc->currentVersion->public_id;

        $this->actingAs($this->user())->post(route('admin.documents.versions.store', $ramCopy), ['file' => $this->pdfUpload()])->assertRedirect();
        $this->assertNotSame($oldFile, $ramCopy->fresh()->currentVersion->public_id);
        $this->assertFalse($ramCopy->fresh()->follows_master);
        $this->assertSame($oldFile, $doc->fresh()->currentVersion->public_id);
        $this->assertSame($oldFile, $shyamCopy->fresh()->currentVersion->public_id);

        // A later file on the original no longer reaches Ram's copy, but does reach Shyam's.
        $this->actingAs($this->user())->post(route('admin.documents.versions.store', $doc), ['file' => $this->pdfUpload()])->assertRedirect();
        $newMaster = $doc->fresh()->currentVersion->public_id;
        $this->assertSame($newMaster, $shyamCopy->fresh()->currentVersion->public_id);
        $this->assertNotSame($newMaster, $ramCopy->fresh()->currentVersion->public_id);

        // "Use the original again" re-links Ram's copy.
        $this->actingAs($this->user())->patch(route('admin.documents.use-master', $ramCopy))->assertSessionHas('success');
        $this->assertSame($newMaster, $ramCopy->fresh()->currentVersion->public_id);
        $this->assertTrue($ramCopy->fresh()->follows_master);
    }

    public function test_use_master_replaces_the_file_on_a_sent_copy_and_cancels_its_link(): void
    {
        $doc = $this->original();
        $ram = $this->lead('Ram', 'A');
        $this->attach($doc, $ram);
        $copy = $doc->copies()->first();
        $copy->update(['status' => 'sent']);
        $req = $copy->requests()->create(['method' => 'link', 'status' => 'active', 'token_hash' => hash('sha256', 'x'), 'code' => '123456', 'to_email' => 'r@example.test', 'expires_at' => now()->addDays(3)]);

        $this->actingAs($this->user())->post(route('admin.documents.versions.store', $doc), ['file' => $this->pdfUpload()]);
        $this->assertTrue($copy->fresh()->masterHasNewerVersion());
        $this->actingAs($this->user())->get(route('admin.documents.show', $copy))->assertOk()->assertSee('The original has a newer file');

        $this->actingAs($this->user())->patch(route('admin.documents.use-master', $copy))->assertSessionHas('success');
        $this->assertSame('replaced', $req->fresh()->status);
        $this->assertSame('draft', $copy->fresh()->status);
        $this->assertFalse($copy->fresh()->masterHasNewerVersion());
    }

    public function test_search_lists_originals_only_and_hides_ones_the_lead_already_has(): void
    {
        $doc = $this->original();
        $ram = $this->lead('Ram', 'A');
        $other = $this->document(['title' => 'Marketing Plan']);
        $this->attach($doc, $ram);
        $copy = $doc->copies()->first();

        $ids = collect($this->actingAs($this->user())->getJson(route('admin.documents.search', ['q' => 'Marketing', 'lead' => $ram->id]))->json('results'))->pluck('id');
        $this->assertContains($other->id, $ids);
        $this->assertNotContains($doc->id, $ids);   // this lead already has a copy
        $this->assertNotContains($copy->id, $ids);  // a copy is never offered

        $ids2 = collect($this->actingAs($this->user())->getJson(route('admin.documents.search', ['q' => 'Marketing']))->json('results'))->pluck('id');
        $this->assertContains($doc->id, $ids2);
        $this->assertNotContains($copy->id, $ids2);
    }

    public function test_pages_show_copy_markers_and_the_original_lists_its_leads(): void
    {
        $doc = $this->original();
        $ram = $this->lead('Ram', 'Company A');
        $this->attach($doc, $ram);
        $copy = $doc->copies()->first();
        $admin = $this->user();

        $this->actingAs($admin)->get(route('admin.documents.show', $doc))->assertOk()->assertSee('Added to leads')->assertSee('Ram');
        $this->actingAs($admin)->get(route('admin.documents.show', $copy))->assertOk()->assertSee('Copy');
        $this->actingAs($admin)->get(route('admin.documents.index', ['kind' => 'copy']))->assertOk()->assertSee(route('admin.documents.show', $copy), false)->assertDontSee(route('admin.documents.show', $doc), false);
        $this->actingAs($admin)->get(route('admin.documents.index', ['kind' => 'original']))->assertOk()->assertSee(route('admin.documents.show', $doc), false)->assertDontSee(route('admin.documents.show', $copy), false);
    }

    public function test_a_copy_stays_on_its_lead_when_details_are_saved(): void
    {
        $doc = $this->original();
        $ram = $this->lead('Ram', 'A');
        $other = $this->lead('Other', 'B');
        $this->attach($doc, $ram);
        $copy = $doc->copies()->first();
        $this->actingAs($this->user())->put(route('admin.documents.update', $copy), ['title' => 'Marketing Email (Ram)', 'category' => 'Other', 'lead_id' => $other->id])->assertRedirect();
        $this->assertSame($ram->id, $copy->fresh()->lead_id);
        $this->assertSame('Marketing Email (Ram)', $copy->fresh()->title);
        $this->assertSame('Marketing Email', $doc->fresh()->title);
    }
}
