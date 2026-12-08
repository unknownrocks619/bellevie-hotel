<?php

namespace Tests\Feature\Documents;

use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\DocumentEmail;
use App\Models\DocumentRequest;
use App\Models\MailAccount;
use App\Models\Setting;

class DocumentSendTest extends DocumentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        MailAccount::query()->delete(); // send through the array mailer
        Setting::set('mail_cc_all', '');
    }

    /** @return \Symfony\Component\Mailer\SentMessage[] */
    private function sent(): array
    {
        return array_values(iterator_to_array(app('mailer')->getSymfonyTransport()->messages()));
    }

    private function readyDocument(array $attrs = []): Document
    {
        $doc = $this->document($attrs);
        $this->storedVersion($doc);
        return $doc;
    }

    private function sendLink(Document $doc, $user = null, array $data = [])
    {
        return $this->actingAs($user ?? $this->user())->post(route('admin.documents.send', $doc), $data + [
            'method' => 'link', 'to' => 'client@example.test', 'subject' => 'Please sign: Hall hire contract',
            'body' => "Dear Asha,\n\nPlease sign.\n\n[sign_button]\n\nThanks",
        ]);
    }

    public function test_send_link_sends_two_emails_and_creates_request(): void
    {
        $doc = $this->readyDocument();
        $this->sendLink($doc)->assertRedirect()->assertSessionHas('success');

        $req = DocumentRequest::where('document_id', $doc->id)->firstOrFail();
        $this->assertSame('link', $req->method);
        $this->assertSame('active', $req->status);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $req->code);
        $this->assertSame('sent', $doc->fresh()->status);

        $mails = $this->sent();
        $this->assertCount(2, $mails);
        $link = quoted_printable_decode($mails[0]->toString());
        $code = quoted_printable_decode($mails[1]->toString());
        $this->assertStringContainsString('/sign/', $link);
        $this->assertStringNotContainsString($req->code, $link);
        $this->assertStringContainsString($req->code, $code);
        $this->assertStringNotContainsString('/sign/', $code);
        $this->assertSame(2, $doc->emails()->count());
    }

    public function test_code_email_stored_masked_and_staff_page_has_no_code(): void
    {
        $doc = $this->readyDocument();
        $staff = $this->user('staff', ['documents.view', 'documents.edit', 'documents.send', 'guests.see_contacts']);
        $this->sendLink($doc, $staff)->assertSessionHas('success');
        $req = DocumentRequest::where('document_id', $doc->id)->firstOrFail();

        foreach (DocumentEmail::where('document_id', $doc->id)->get() as $e) {
            $this->assertStringNotContainsString($req->code, $e->html . $e->body . $e->subject);
        }
        $codeEmail = DocumentEmail::where('document_id', $doc->id)->where('kind', 'sign_code')->firstOrFail();
        $this->assertStringContainsString('••••••', $codeEmail->html);

        $page = $this->actingAs($staff)->get(route('admin.documents.show', $doc))->assertOk()->getContent();
        $this->assertStringNotContainsString($req->code, $page);
        $this->assertStringNotContainsString(route('admin.documents.requests.code', [$doc, $req]), $page);
        foreach ($doc->emails as $e) {
            $this->assertStringNotContainsString($req->code, $this->actingAs($staff)->get(route('admin.documents.emails.show', [$doc, $e]))->getContent());
        }
    }

    public function test_stored_link_email_hides_the_link(): void
    {
        $doc = $this->readyDocument();
        $this->sendLink($doc);
        $linkEmail = DocumentEmail::where('document_id', $doc->id)->where('kind', 'sign_link')->firstOrFail();
        $this->assertStringNotContainsString('/sign/', $linkEmail->html);
    }

    public function test_history_has_no_code(): void
    {
        $doc = $this->readyDocument();
        $this->sendLink($doc);
        $req = DocumentRequest::where('document_id', $doc->id)->firstOrFail();

        $logs = ActivityLog::where('created_at', '>=', now()->subMinute())->get();
        $this->assertNotEmpty($logs);
        foreach ($logs as $l) {
            $this->assertStringNotContainsString($req->code, json_encode($l->changes) . $l->description);
        }
    }

    public function test_super_admin_can_read_code(): void
    {
        $doc = $this->readyDocument();
        $admin = $this->user();
        $this->sendLink($doc, $admin);
        $req = DocumentRequest::where('document_id', $doc->id)->firstOrFail();

        $this->actingAs($admin)->getJson(route('admin.documents.requests.code', [$doc, $req]))->assertOk()->assertJson(['code' => $req->code]);
        $this->actingAs($admin)->get(route('admin.documents.show', $doc))->assertSee(route('admin.documents.requests.code', [$doc, $req]), false);
    }

    public function test_resend_replaces_previous_request(): void
    {
        $doc = $this->readyDocument();
        $admin = $this->user();
        $this->sendLink($doc, $admin);
        $first = DocumentRequest::where('document_id', $doc->id)->firstOrFail();
        $this->sendLink($doc, $admin);

        $this->assertSame('replaced', $first->fresh()->status);
        $this->assertSame(1, DocumentRequest::where('document_id', $doc->id)->where('status', 'active')->count());
    }

    public function test_needs_a_box_before_sending_link(): void
    {
        $doc = $this->document();
        $this->storedVersion($doc, ['P'], []);
        $this->sendLink($doc)->assertSessionHas('error');
        $this->assertCount(0, $this->sent());
    }

    public function test_attachment_email_attaches_current_version(): void
    {
        $doc = $this->readyDocument();
        $this->actingAs($this->user())->post(route('admin.documents.send', $doc), [
            'method' => 'attachment', 'to' => 'client@example.test', 'subject' => 'Contract to sign', 'body' => 'Please sign and return.',
        ])->assertSessionHas('success');

        $mails = $this->sent();
        $this->assertCount(1, $mails);
        $atts = $mails[0]->getOriginalMessage()->getAttachments();
        $this->assertCount(1, $atts);
        $this->assertSame('application/pdf', $atts[0]->getMediaType() . '/' . $atts[0]->getMediaSubtype());
        $this->assertSame('attachment', DocumentRequest::where('document_id', $doc->id)->value('method'));
        $this->assertSame('sent', $doc->fresh()->status);
    }

    public function test_masked_staff_blank_to_keeps_stored_email(): void
    {
        $doc = $this->readyDocument(['signer_email' => 'hidden.person@acme.test']);
        $staff = $this->user('staff', ['documents.view', 'documents.send']);
        $this->sendLink($doc, $staff, ['to' => ''])->assertSessionHas('success');
        $this->assertSame('hidden.person@acme.test', DocumentRequest::where('document_id', $doc->id)->value('to_email'));
    }

    public function test_staff_without_send_extra_403(): void
    {
        $doc = $this->readyDocument();
        $this->sendLink($doc, $this->user('staff', ['documents.view', 'documents.edit']))->assertForbidden();
    }

    public function test_link_expiry_follows_setting(): void
    {
        Setting::set('document_link_days', '3');
        $doc = $this->readyDocument();
        $this->sendLink($doc);
        $req = DocumentRequest::where('document_id', $doc->id)->firstOrFail();
        $this->assertTrue($req->expires_at->between(now()->addDays(3)->subMinutes(2), now()->addDays(3)->addMinutes(2)));
    }

    public function test_cancel_request(): void
    {
        $doc = $this->readyDocument();
        $admin = $this->user();
        $this->sendLink($doc, $admin);
        $req = DocumentRequest::where('document_id', $doc->id)->firstOrFail();

        $this->actingAs($admin)->post(route('admin.documents.requests.cancel', [$doc, $req]))->assertRedirect();
        $this->assertSame('cancelled', $req->fresh()->status);
        $this->assertSame('draft', $doc->fresh()->status);
    }

    public function test_preview_never_shows_a_code(): void
    {
        $doc = $this->readyDocument();
        $res = $this->actingAs($this->user())->postJson(route('admin.documents.preview', $doc), [
            'kind' => 'sign_code',
        ])->assertOk();
        $this->assertStringContainsString('••••••', $res->json('html'));
    }
}
