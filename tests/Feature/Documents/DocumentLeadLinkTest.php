<?php

namespace Tests\Feature\Documents;

use App\Models\Document;
use App\Models\Lead;
use App\Support\Permissions;

/** Documents on the lead page (tab, create, attach, unlink, delete) and the search-as-you-type pickers. */
class DocumentLeadLinkTest extends DocumentTestCase
{
    private function lead(array $attrs = []): Lead
    {
        return Lead::create($attrs + [
            'contact_name' => 'Asha Rai', 'organization' => 'Acme NGO', 'email' => 'asha.rai@acme.test',
            'enquiry_type' => 'conference', 'source' => 'phone', 'status' => 'new', 'priority' => 'warm',
        ]);
    }

    // ── Lead page tab ───────────────────────────────────────────

    public function test_lead_page_has_documents_tab_with_count_for_document_viewers(): void
    {
        $lead = $this->lead();
        $this->document(['title' => 'Hall hire contract', 'lead_id' => $lead->id]);
        $this->document(['title' => 'Catering agreement', 'lead_id' => $lead->id]);

        $this->actingAs($this->user('staff', ['leads.view', 'documents.view']))
            ->get(route('admin.leads.show', $lead))->assertOk()
            ->assertSee('data-bs-target="#tab-documents"', false)
            ->assertSee('id="tab-documents"', false)
            ->assertSee('Hall hire contract')->assertSee('Catering agreement');
    }

    public function test_no_documents_tab_without_documents_view(): void
    {
        $lead = $this->lead();
        $this->document(['title' => 'Secret contract', 'lead_id' => $lead->id]);

        $this->actingAs($this->user('staff', ['leads.view']))
            ->get(route('admin.leads.show', $lead))->assertOk()
            ->assertDontSee('id="tab-documents"', false)
            ->assertDontSee('Secret contract');
    }

    public function test_tab_buttons_follow_permissions(): void
    {
        $lead = $this->lead();
        $doc = $this->document(['lead_id' => $lead->id]);

        $this->actingAs($this->user('staff', ['leads.view', 'documents.view']))
            ->get(route('admin.leads.show', $lead))->assertOk()
            ->assertDontSee('id="leadDocCreateModal"', false)
            ->assertDontSee('id="leadDocAttachModal"', false)
            ->assertDontSee(route('admin.documents.detach', $doc), false)
            ->assertDontSee('action="' . route('admin.documents.destroy', $doc) . '"', false);

        $this->actingAs($this->user('staff', ['leads.view', 'documents.view', 'documents.create', 'documents.attach', 'documents.detach', 'documents.delete']))
            ->get(route('admin.leads.show', $lead))->assertOk()
            ->assertSee('id="leadDocCreateModal"', false)
            ->assertSee('id="leadDocAttachModal"', false)
            ->assertSee(route('admin.documents.detach', $doc), false)
            ->assertSee('action="' . route('admin.documents.destroy', $doc) . '"', false);
    }

    public function test_creating_from_the_lead_links_it(): void
    {
        $lead = $this->lead();
        $this->actingAs($this->user('staff', ['leads.view', 'documents.view', 'documents.create']))
            ->post(route('admin.documents.store'), [
                'title' => 'Hall contract from lead', 'category' => 'Conference contract', 'lead_id' => $lead->id,
            ])->assertRedirect();

        $doc = Document::where('title', 'Hall contract from lead')->firstOrFail();
        $this->assertSame($lead->id, $doc->lead_id);
        $this->assertSame('asha.rai@acme.test', $doc->signer_email);
    }

    public function test_deleting_from_the_lead_returns_to_the_lead(): void
    {
        $lead = $this->lead();
        $doc = $this->document(['lead_id' => $lead->id]);
        $this->actingAs($this->user('staff', ['leads.view', 'documents.view', 'documents.delete']))
            ->delete(route('admin.documents.destroy', $doc), ['back_to_lead' => 1])
            ->assertRedirect(route('admin.leads.show', $lead) . '#documents');
        $this->assertSoftDeleted($doc);
    }

    // ── Attach / unlink ─────────────────────────────────────────

    public function test_attach_existing_document_to_lead(): void
    {
        $lead = $this->lead();
        $doc = $this->document();
        $this->actingAs($this->user('staff', ['leads.view', 'documents.view', 'documents.attach']))
            ->patch(route('admin.documents.attach', $doc), ['lead_id' => $lead->id])->assertRedirect();
        // The lead gets its own copy; the original stays unattached.
        $this->assertNull($doc->fresh()->lead_id);
        $copy = $doc->copies()->first();
        $this->assertNotNull($copy);
        $this->assertSame($lead->id, $copy->lead_id);
    }

    public function test_unlink_document_from_lead(): void
    {
        $lead = $this->lead();
        $doc = $this->document(['lead_id' => $lead->id, 'status' => 'signed']);
        $this->actingAs($this->user('staff', ['leads.view', 'documents.view', 'documents.detach']))
            ->delete(route('admin.documents.detach', $doc))->assertRedirect(route('admin.leads.show', $lead) . '#documents');
        $this->assertNull($doc->fresh()->lead_id);
    }

    public function test_remove_needs_detach_not_attach(): void
    {
        $lead = $this->lead();
        $doc = $this->document(['lead_id' => $lead->id]);
        $this->actingAs($this->user('staff', ['leads.view', 'documents.view', 'documents.attach', 'documents.edit']))
            ->delete(route('admin.documents.detach', $doc))->assertForbidden();
        $this->assertSame($lead->id, $doc->fresh()->lead_id);
    }

    public function test_another_leads_own_document_cannot_be_added_to_a_lead(): void
    {
        $from = $this->lead(['contact_name' => 'From Lead']);
        $to = $this->lead(['contact_name' => 'To Lead']);
        $doc = $this->document(['lead_id' => $from->id]);
        $this->actingAs($this->user('staff', ['leads.view', 'documents.view', 'documents.attach', 'documents.detach']))
            ->patch(route('admin.documents.attach', $doc), ['lead_id' => $to->id])->assertRedirect()->assertSessionHas('error');
        $this->assertSame($from->id, $doc->fresh()->lead_id);
        $this->assertSame(0, $doc->copies()->count());
    }

    public function test_attach_needs_a_lead(): void
    {
        $doc = $this->document();
        $this->actingAs($this->user('staff', ['leads.view', 'documents.view', 'documents.attach']))
            ->patch(route('admin.documents.attach', $doc), ['lead_id' => ''])->assertSessionHasErrors('lead_id');
    }

    public function test_buttons_split_by_permission(): void
    {
        $lead = $this->lead();
        $doc = $this->document(['lead_id' => $lead->id]);
        $this->actingAs($this->user('staff', ['leads.view', 'documents.view', 'documents.attach']))
            ->get(route('admin.leads.show', $lead))->assertOk()
            ->assertSee('id="leadDocAttachModal"', false)
            ->assertDontSee(route('admin.documents.detach', $doc), false);
        $this->actingAs($this->user('staff', ['leads.view', 'documents.view', 'documents.detach']))
            ->get(route('admin.leads.show', $lead))->assertOk()
            ->assertDontSee('id="leadDocAttachModal"', false)
            ->assertSee(route('admin.documents.detach', $doc), false);
    }

    public function test_attach_needs_attach_permission_not_edit(): void
    {
        $lead = $this->lead();
        $doc = $this->document();
        $this->actingAs($this->user('staff', ['leads.view', 'documents.view', 'documents.create']))
            ->patch(route('admin.documents.attach', $doc), ['lead_id' => $lead->id])->assertForbidden();
        $this->actingAs($this->user('staff', ['leads.view', 'documents.view', 'documents.edit']))
            ->patch(route('admin.documents.attach', $doc), ['lead_id' => $lead->id])->assertForbidden();
        $this->assertNull($doc->fresh()->lead_id);
    }

    public function test_edit_alone_shows_no_attach_or_remove_buttons(): void
    {
        $lead = $this->lead();
        $doc = $this->document(['lead_id' => $lead->id]);
        $this->actingAs($this->user('staff', ['leads.view', 'documents.view', 'documents.edit']))
            ->get(route('admin.leads.show', $lead))->assertOk()
            ->assertDontSee('id="leadDocAttachModal"', false)
            ->assertDontSee(route('admin.documents.detach', $doc), false);
    }

    public function test_attach_and_detach_extras_are_listed_under_documents(): void
    {
        foreach (['attach', 'detach'] as $a) {
            $this->assertArrayHasKey($a, Permissions::EXTRAS['documents']);
            $this->assertContains($a, Permissions::modules()['documents']['actions']);
        }
        $this->assertArrayNotHasKey('link', Permissions::EXTRAS['documents']);
    }

    public function test_cannot_attach_to_a_lead_the_user_cannot_see(): void
    {
        $other = $this->user('staff', ['leads.view']);
        $lead = $this->lead(['assigned_to' => $other->id]);
        $doc = $this->document();
        $this->actingAs($this->user('staff', ['leads.view', 'documents.view', 'documents.attach']))
            ->patch(route('admin.documents.attach', $doc), ['lead_id' => $lead->id])->assertForbidden();
        $this->assertNull($doc->fresh()->lead_id);
    }

    public function test_saving_details_keeps_a_lead_the_user_cannot_see(): void
    {
        $other = $this->user('staff', ['leads.view']);
        $lead = $this->lead(['assigned_to' => $other->id]);
        $doc = $this->document(['lead_id' => $lead->id]);
        $this->actingAs($this->user('staff', ['documents.view', 'documents.edit']))
            ->put(route('admin.documents.update', $doc), [
                'title' => 'Renamed', 'category' => $doc->category, 'lead_id' => $lead->id,
            ])->assertRedirect();
        $this->assertSame('Renamed', $doc->fresh()->title);
        $this->assertSame($lead->id, $doc->fresh()->lead_id);
    }

    // ── Lead search (Select2) ───────────────────────────────────

    public function test_lead_search_by_reference_name_or_organization(): void
    {
        $a = $this->lead(['contact_name' => 'Bimala Thapa', 'organization' => 'Sunrise Travels']);
        $b = $this->lead(['contact_name' => 'Kiran Shah', 'organization' => 'Blue Lake Hotel']);
        $user = $this->user('staff', ['documents.view', 'documents.create']);

        $ids = fn ($q) => collect($this->actingAs($user)->getJson(route('admin.documents.lead-search', ['q' => $q]))
            ->assertOk()->json('results'))->pluck('id')->all();

        $this->assertContains($a->id, $ids('Bimala'));
        $this->assertNotContains($b->id, $ids('Bimala'));
        $this->assertContains($b->id, $ids('Blue Lake'));
        $this->assertContains($a->id, $ids($a->reference));
        $this->assertNotContains($b->id, $ids($a->reference));
    }

    public function test_lead_search_result_shows_reference_and_name(): void
    {
        $a = $this->lead(['contact_name' => 'Bimala Thapa', 'organization' => 'Sunrise Travels']);
        $row = collect($this->actingAs($this->user())->getJson(route('admin.documents.lead-search', ['q' => 'Bimala']))->json('results'))
            ->firstWhere('id', $a->id);
        $this->assertStringContainsString($a->reference, $row['text']);
        $this->assertStringContainsString('Bimala Thapa', $row['text']);
    }

    public function test_lead_search_only_returns_visible_leads(): void
    {
        $other = $this->user('staff', ['leads.view']);
        $hidden = $this->lead(['contact_name' => 'Hidden Person', 'assigned_to' => $other->id]);
        $open = $this->lead(['contact_name' => 'Hidden Unassigned']);

        $ids = collect($this->actingAs($this->user('staff', ['documents.view', 'documents.create']))
            ->getJson(route('admin.documents.lead-search', ['q' => 'Hidden']))->assertOk()->json('results'))->pluck('id');
        $this->assertNotContains($hidden->id, $ids);
        $this->assertContains($open->id, $ids);
    }

    public function test_lead_search_works_for_list_viewers_with_their_leads_only(): void
    {
        $me = $this->user('staff', ['documents.view']);
        $other = $this->user('staff', ['leads.view']);
        $mine = $this->lead(['contact_name' => 'Filter Mine', 'assigned_to' => $me->id]);
        $free = $this->lead(['contact_name' => 'Filter Free']);
        $theirs = $this->lead(['contact_name' => 'Filter Theirs', 'assigned_to' => $other->id]);

        $ids = collect($this->actingAs($me)->getJson(route('admin.documents.lead-search', ['q' => 'Filter']))
            ->assertOk()->json('results'))->pluck('id');
        $this->assertContains($mine->id, $ids);
        $this->assertContains($free->id, $ids);
        $this->assertNotContains($theirs->id, $ids);
    }

    public function test_lead_search_needs_documents_view(): void
    {
        $this->actingAs($this->user('staff', ['leads.view']))
            ->getJson(route('admin.documents.lead-search', ['q' => 'a']))->assertForbidden();
        $this->actingAs($this->user('staff', ['documents.view', 'documents.edit']))
            ->getJson(route('admin.documents.lead-search', ['q' => 'a']))->assertOk();
    }

    public function test_lead_search_pages(): void
    {
        for ($i = 0; $i < 22; $i++) {
            $this->lead(['contact_name' => "Pager Person {$i}"]);
        }
        $user = $this->user();
        $p1 = $this->actingAs($user)->getJson(route('admin.documents.lead-search', ['q' => 'Pager Person']))->json();
        $this->assertCount(20, $p1['results']);
        $this->assertTrue($p1['more']);
        $p2 = $this->actingAs($user)->getJson(route('admin.documents.lead-search', ['q' => 'Pager Person', 'page' => 2]))->json();
        $this->assertCount(2, $p2['results']);
        $this->assertFalse($p2['more']);
    }

    // ── Document search (Select2) ───────────────────────────────

    public function test_document_search_by_title_leaves_out_this_leads_documents(): void
    {
        $lead = $this->lead();
        $free = $this->document(['title' => 'Zebra venue contract']);
        $mine = $this->document(['title' => 'Zebra catering contract', 'lead_id' => $lead->id]);
        $other = $this->document(['title' => 'Something else']);

        $ids = collect($this->actingAs($this->user('staff', ['documents.view', 'documents.attach', 'documents.detach']))
            ->getJson(route('admin.documents.search', ['q' => 'Zebra', 'lead' => $lead->id]))->assertOk()->json('results'))->pluck('id');
        $this->assertContains($free->id, $ids);
        $this->assertNotContains($mine->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_document_search_hides_other_leads_documents_without_detach(): void
    {
        $lead = $this->lead();
        $other = $this->lead(['contact_name' => 'Other Lead']);
        $free = $this->document(['title' => 'Yak free contract']);
        $onOther = $this->document(['title' => 'Yak other contract', 'lead_id' => $other->id]);

        $ids = collect($this->actingAs($this->user('staff', ['documents.view', 'documents.attach']))
            ->getJson(route('admin.documents.search', ['q' => 'Yak', 'lead' => $lead->id]))->assertOk()->json('results'))->pluck('id');
        $this->assertContains($free->id, $ids);
        $this->assertNotContains($onOther->id, $ids);
    }

    public function test_document_search_needs_attach(): void
    {
        $this->actingAs($this->user('staff', ['documents.view', 'documents.edit']))
            ->getJson(route('admin.documents.search', ['q' => 'a']))->assertForbidden();
    }

    public function test_document_search_skips_deleted(): void
    {
        $gone = $this->document(['title' => 'Quokka contract']);
        $gone->delete();
        $ids = collect($this->actingAs($this->user())->getJson(route('admin.documents.search', ['q' => 'Quokka']))->json('results'))->pluck('id');
        $this->assertNotContains($gone->id, $ids);
    }

    // ── Pickers on the forms ────────────────────────────────────

    public function test_create_form_uses_ajax_lead_picker_with_only_the_chosen_lead(): void
    {
        $lead = $this->lead(['contact_name' => 'Chosen Lead']);
        $this->lead(['contact_name' => 'Unchosen Lead']);
        $this->actingAs($this->user())->get(route('admin.documents.create', ['lead' => $lead->id]))->assertOk()
            ->assertSee('data-dx-lead-picker', false)
            ->assertSee(route('admin.documents.lead-search'), false)
            ->assertSee('Chosen Lead')
            ->assertDontSee('Unchosen Lead');
    }

    // ── List page: created by, last updated, creator filter, saved filters ──

    public function test_list_shows_created_by_and_last_updated(): void
    {
        $maker = $this->user('staff', ['documents.view']);
        $doc = $this->document(['title' => 'Owl contract', 'created_by' => $maker->id]);
        Document::whereKey($doc->id)->update(['updated_at' => now()->setDate(2026, 11, 20)]);

        $this->actingAs($this->user())->get(route('admin.documents.index'))->assertOk()
            ->assertSee('Created by')->assertSee('Last updated')
            ->assertSee($maker->name)->assertSee('20 Nov 2026');
    }

    public function test_super_admin_filters_by_creator(): void
    {
        $ann = $this->user('staff', ['documents.view']);
        $ben = $this->user('staff', ['documents.view']);
        $this->document(['title' => 'Ann document', 'created_by' => $ann->id]);
        $this->document(['title' => 'Ben document', 'created_by' => $ben->id]);

        $this->actingAs($this->user())->get(route('admin.documents.index', ['created_by' => $ann->id]))->assertOk()
            ->assertSee('name="created_by"', false)
            ->assertSee('Ann document')->assertDontSee('Ben document');
    }

    public function test_staff_get_no_creator_filter_and_it_is_ignored(): void
    {
        $ann = $this->user('staff', ['documents.view']);
        $this->document(['title' => 'Ann document', 'created_by' => $ann->id]);
        $this->document(['title' => 'Other document']);

        $this->actingAs($this->user('staff', ['documents.view']))
            ->get(route('admin.documents.index', ['created_by' => $ann->id]))->assertOk()
            ->assertDontSee('name="created_by"', false)
            ->assertSee('Ann document')->assertSee('Other document');
    }

    public function test_filters_are_remembered(): void
    {
        $admin = $this->user();
        $ann = $this->user('staff', ['documents.view']);
        $this->document(['title' => 'Ann document', 'category' => 'Other', 'created_by' => $ann->id]);
        $this->document(['title' => 'Ben document', 'category' => 'Other']);

        $this->actingAs($admin)->get(route('admin.documents.index', ['category' => 'Other', 'created_by' => $ann->id]))->assertOk();
        $this->actingAs($admin)->get(route('admin.documents.index', ['restore' => 1]))
            ->assertRedirect(route('admin.documents.index', ['category' => 'Other', 'created_by' => $ann->id]));
    }

    public function test_list_ignores_a_lead_filter_for_someone_elses_lead(): void
    {
        $other = $this->user('staff', ['leads.view']);
        $theirs = $this->lead(['assigned_to' => $other->id]);
        $this->document(['title' => 'On their lead', 'lead_id' => $theirs->id]);
        $this->document(['title' => 'Not on a lead']);

        $this->actingAs($this->user('staff', ['documents.view']))
            ->get(route('admin.documents.index', ['lead' => $theirs->id]))->assertOk()
            ->assertSee('Not on a lead');
    }

    public function test_creator_filter_label_says_created_by(): void
    {
        $this->actingAs($this->user())->get(route('admin.documents.index'))->assertOk()
            ->assertSee('Created by: anyone');
    }

    public function test_list_lead_filter_uses_ajax_picker(): void
    {
        $lead = $this->lead(['contact_name' => 'Filter Lead Person']);
        $this->actingAs($this->user())->get(route('admin.documents.index', ['lead' => $lead->id]))->assertOk()
            ->assertSee('data-dx-lead-picker', false)
            ->assertSee('Filter Lead Person');
    }

    public function test_routes_map_to_permissions(): void
    {
        $this->assertSame(['documents', 'attach'], Permissions::forRoute('admin.documents.attach'));
        $this->assertSame(['documents', 'detach'], Permissions::forRoute('admin.documents.detach'));
        $this->assertSame(['documents', 'attach'], Permissions::forRoute('admin.documents.search'));
    }
}
