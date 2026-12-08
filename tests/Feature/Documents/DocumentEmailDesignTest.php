<?php

namespace Tests\Feature\Documents;

class DocumentEmailDesignTest extends DocumentTestCase
{
    public function test_previews_render(): void
    {
        $admin = $this->user();
        $this->actingAs($admin)->get(route('admin.email-design.index'))->assertOk()
            ->assertSee('Document signing link')->assertSee('Document signing code');

        $this->get(route('admin.email-design.preview', 'doc_sign_link'))->assertOk()->assertSee('Sample hall hire agreement');
        $this->get(route('admin.email-design.preview', 'doc_sign_code'))->assertOk()->assertSee('123456');
        $this->get(route('admin.email-design.preview', 'doc_attachment'))->assertOk()->assertSee('Sample hall hire agreement');
        $this->get(route('admin.email-design.preview', 'doc_signed'))->assertOk()->assertSee('Sample hall hire agreement');
    }

    public function test_previews_save_nothing(): void
    {
        $before = \App\Models\Document::withTrashed()->count();
        $this->actingAs($this->user())->get(route('admin.email-design.preview', 'doc_sign_link'))->assertOk();
        $this->assertSame($before, \App\Models\Document::withTrashed()->count());
    }
}
