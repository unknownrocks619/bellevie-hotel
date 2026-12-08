<?php

namespace Tests\Feature\Documents;

use App\Models\Document;
use App\Models\DocumentRequest;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

class DocumentModelTest extends DocumentTestCase
{
    public function test_code_is_encrypted_at_rest(): void
    {
        $doc = $this->document();
        $req = $this->linkRequest($doc, 'tok-' . uniqid(), '123456');

        $raw = DB::table('document_requests')->where('id', $req->id)->value('code');
        $this->assertNotSame('123456', $raw);
        $this->assertStringNotContainsString('123456', (string) $raw);
        $this->assertSame('123456', $req->fresh()->code);
    }

    public function test_find_by_token_uses_hash(): void
    {
        $doc = $this->document();
        $req = $this->linkRequest($doc, 'secret-token-abc', '111111');

        $this->assertSame(hash('sha256', 'secret-token-abc'), DB::table('document_requests')->where('id', $req->id)->value('token_hash'));
        $this->assertTrue(DocumentRequest::findByToken('secret-token-abc')->is($req));
        $this->assertNull(DocumentRequest::findByToken('other'));
    }

    public function test_link_request_past_expiry_is_not_usable(): void
    {
        $doc = $this->document();
        $req = $this->linkRequest($doc, 'tok-' . uniqid(), '111111');
        $this->assertTrue($req->isUsable());

        $req->update(['expires_at' => now()->subMinute()]);
        $this->assertFalse($req->fresh()->isUsable());

        $req->update(['expires_at' => now()->addDay(), 'status' => 'replaced']);
        $this->assertFalse($req->fresh()->isUsable());
    }

    public function test_display_status_expired(): void
    {
        $doc = $this->document(['status' => 'sent']);
        $req = $this->linkRequest($doc, 'tok-' . uniqid(), '111111');
        $this->assertSame('sent', $doc->fresh()->displayStatus());

        $req->update(['expires_at' => now()->subMinute()]);
        $this->assertSame('expired', $doc->fresh()->displayStatus());
    }

    public function test_categories_default_list(): void
    {
        Setting::where('key', 'document_categories')->delete();
        $this->assertSame(['Conference contract', 'Event agreement', 'Supplier agreement', 'Other'], Document::categories());
    }

    public function test_link_days_clamped(): void
    {
        Setting::set('document_link_days', '500');
        $this->assertSame(90, Document::linkDays());
        Setting::set('document_link_days', 'abc');
        $this->assertSame(14, Document::linkDays());
        Setting::set('document_link_days', '3');
        $this->assertSame(3, Document::linkDays());
    }
}
