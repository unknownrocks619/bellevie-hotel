<?php

namespace Tests\Feature\Documents;

use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\DocumentRequest;
use App\Models\DocumentVersion;
use App\Models\MailAccount;
use App\Services\Documents\DocumentStamper;

class DocumentSignTest extends DocumentTestCase
{
    public bool $stamperFails = false;
    public int $stamped = 0;

    protected function setUp(): void
    {
        parent::setUp();
        MailAccount::query()->delete();
        $test = $this;
        $this->app->instance(DocumentStamper::class, new class($test) extends DocumentStamper {
            public function __construct(private $test) {}
            public function stamp(DocumentVersion $v, string $sourceBytes, array $sig): string
            {
                if ($this->test->stamperFails) {
                    throw new \RuntimeException('stamp failed');
                }
                $this->test->stamped++;
                return '%PDF-1.4 signed by ' . $sig['name'];
            }
            public function record(array $sig): string
            {
                return '%PDF-1.4 signing record for ' . $sig['name'] . ' · ' . $sig['signed_sha256'];
            }
        });
    }

    /** A sent document with an active link; returns [doc, request, token, code]. */
    private function sentDoc(array $reqAttrs = []): array
    {
        $doc = $this->document(['status' => 'sent']);
        $this->storedVersion($doc);
        $token = 'tok' . bin2hex(random_bytes(16));
        $req = $this->linkRequest($doc, $token, '135790', $reqAttrs);
        return [$doc, $req, $token, '135790'];
    }

    /** Session of a browser that entered the right code (as DocumentSigning::verify leaves it). */
    private function verified(DocumentRequest $req): array
    {
        $req->forceFill(['verified_at' => $req->verified_at ?? now()])->save();
        return ["doc_sign.{$req->id}" => $req->version_id];
    }

    private function signInput(array $over = []): array
    {
        $img = imagecreatetruecolor(300, 100);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imageline($img, 10, 80, 290, 20, imagecolorallocate($img, 0, 0, 0));
        ob_start();
        imagepng($img);
        $png = ob_get_clean();

        return $over + [
            'name' => 'Asha Rai', 'company' => 'Acme NGO', 'title' => 'Director', 'date' => today()->toDateString(),
            'signature' => 'data:image/png;base64,' . base64_encode($png), 'agree' => '1',
        ];
    }

    public function test_page_asks_for_code_and_marks_viewed(): void
    {
        [$doc, $req, $token] = $this->sentDoc();
        $this->get(route('documents.sign.show', $token))->assertOk()->assertSee('6-digit code')->assertDontSee($req->code);
        $this->assertNotNull($req->fresh()->viewed_at);
        $this->assertTrue(ActivityLog::where('subject_type', Document::class)->where('subject_id', $doc->id)->where('event', 'opened')->exists());
    }

    public function test_right_code_verifies(): void
    {
        [$doc, $req, $token, $code] = $this->sentDoc();
        $this->post(route('documents.sign.verify', $token), ['code' => $code])
            ->assertRedirect(route('documents.sign.show', $token))->assertSessionHas("doc_sign.{$req->id}", $req->version_id);
        $this->assertNotNull($req->fresh()->verified_at);
    }

    public function test_wrong_code_five_times_locks(): void
    {
        [$doc, $req, $token] = $this->sentDoc();
        for ($i = 1; $i <= 4; $i++) {
            $this->post(route('documents.sign.verify', $token), ['code' => '000000'])->assertSessionHas('error');
        }
        $this->assertSame(4, (int) $req->fresh()->attempts);
        $this->assertSame('active', $req->fresh()->status);
        $this->post(route('documents.sign.verify', $token), ['code' => '000000']);
        $this->assertSame('locked', $req->fresh()->status);

        // Even the right code no longer works.
        $this->post(route('documents.sign.verify', $token), ['code' => '135790'])->assertSessionMissing("doc_sign.{$req->id}");
        $this->get(route('documents.sign.show', $token))->assertSee('too many');
    }

    public function test_expired_link_shows_invalid(): void
    {
        [, , $token] = $this->sentDoc(['expires_at' => now()->subDay()]);
        $this->get(route('documents.sign.show', $token))->assertOk()->assertSee('expired')->assertDontSee('6-digit code');
    }

    public function test_replaced_token_shows_invalid(): void
    {
        [, $req, $token] = $this->sentDoc();
        $req->update(['status' => 'replaced']);
        $this->get(route('documents.sign.show', $token))->assertOk()->assertSee('newer link');
        $this->get(route('documents.sign.show', 'nope'))->assertOk()->assertSee('no longer valid');
    }

    public function test_file_requires_verification(): void
    {
        [, $req, $token] = $this->sentDoc();
        $this->get(route('documents.sign.file', $token))->assertForbidden();
        $this->withSession($this->verified($req))->get(route('documents.sign.file', $token))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_sign_happy_path_stores_signature_and_marks_signed(): void
    {
        [$doc, $req, $token] = $this->sentDoc();
        $this->withSession($this->verified($req))->post(route('documents.sign.store', $token), $this->signInput())
            ->assertRedirect(route('documents.sign.show', $token));

        $doc->refresh();
        $this->assertSame('signed', $doc->status);
        $this->assertNotNull($doc->signed_at);
        $this->assertSame('signed', $req->fresh()->status);
        $sig = $doc->signature;
        $this->assertSame('online', $sig->method);
        $this->assertSame('Asha Rai', $sig->signer_name);
        $this->assertSame('Acme NGO', $sig->signer_company);
        $this->assertSame('Director', $sig->signer_title);
        $this->assertSame($doc->currentVersion->sha256, $sig->source_sha256);
        $this->assertSame('%PDF-1.4 signed by Asha Rai', $this->files[$sig->signed_public_id]);
        $this->assertSame(hash('sha256', '%PDF-1.4 signed by Asha Rai'), $sig->signed_sha256);
        $this->assertNotNull($sig->ip);
        $this->assertNotNull($sig->code_verified_at);

        // The signing record is a separate private file, never part of the signed copy.
        $this->assertNotNull($sig->record_public_id);
        $this->assertNotSame($sig->signed_public_id, $sig->record_public_id);
        $this->assertSame('%PDF-1.4 signing record for Asha Rai · ' . $sig->signed_sha256, $this->files[$sig->record_public_id]);
        $this->assertSame(hash('sha256', $this->files[$sig->record_public_id]), $sig->record_sha256);
    }

    public function test_done_page_and_download_after_signing(): void
    {
        [, $req, $token] = $this->sentDoc();
        $this->withSession($this->verified($req))->post(route('documents.sign.store', $token), $this->signInput());
        $this->withSession($this->verified($req) + ["doc_signed.{$req->id}" => true])->get(route('documents.sign.show', $token))
            ->assertOk()->assertSee('Thank you');
        $res = $this->withSession(["doc_signed.{$req->id}" => true])->get(route('documents.sign.download', $token))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('%PDF-1.4 signed by Asha Rai', $res->getContent()); // no signing record for the signer
        $this->flushSession();
        $this->get(route('documents.sign.download', $token))->assertForbidden();
    }

    public function test_sign_refused_after_new_version(): void
    {
        [$doc, $req, $token] = $this->sentDoc();
        $session = $this->verified($req);
        // A new version is uploaded while the signer has the page open.
        $this->storedVersion($doc);
        $doc->closeActiveRequests('replaced');

        $this->withSession($session)->post(route('documents.sign.store', $token), $this->signInput())->assertRedirect();
        $this->get(route('documents.sign.show', $token))->assertSee('This document was changed');
        $this->assertNull($doc->fresh()->signature);
        $this->assertSame(0, $this->stamped);
    }

    public function test_second_submit_refused(): void
    {
        [$doc, $req, $token] = $this->sentDoc();
        $this->withSession($this->verified($req))->post(route('documents.sign.store', $token), $this->signInput());
        $this->withSession($this->verified($req))->post(route('documents.sign.store', $token), $this->signInput(['name' => 'Someone Else']));

        $this->assertSame(1, $doc->fresh()->signature()->getQuery()->count());
        $this->assertSame(1, $this->stamped);
        $this->assertSame('Asha Rai', $doc->fresh()->signature->signer_name);
    }

    public function test_stamper_failure_leaves_request_active(): void
    {
        [$doc, $req, $token] = $this->sentDoc();
        $this->stamperFails = true;
        $this->withSession($this->verified($req))->post(route('documents.sign.store', $token), $this->signInput())
            ->assertSessionHas('error', "We couldn't save your signature, please try again in a minute.");
        $this->assertSame('active', $req->fresh()->status);
        $this->assertSame('sent', $doc->fresh()->status);
        $this->assertNull($doc->fresh()->signature);
    }

    public function test_history_entries_have_signer_actor(): void
    {
        [$doc, $req, $token] = $this->sentDoc();
        $this->withSession($this->verified($req))->post(route('documents.sign.store', $token), $this->signInput());
        $log = ActivityLog::where('subject_id', $doc->id)->where('subject_type', Document::class)->where('event', 'signed')->firstOrFail();
        $this->assertNull($log->user_id);
        $this->assertSame('Signer · client@example.test', $log->user_name);
        $this->assertStringContainsString('Asha Rai', $log->description);
    }

    public function test_missing_company_rejected(): void
    {
        [$doc, $req, $token] = $this->sentDoc();
        $this->withSession($this->verified($req))->post(route('documents.sign.store', $token), $this->signInput(['company' => '']))
            ->assertSessionHasErrors('company');
        $this->assertSame('sent', $doc->fresh()->status);
    }

    public function test_sign_requires_verification(): void
    {
        [$doc, , $token] = $this->sentDoc();
        $this->post(route('documents.sign.store', $token), $this->signInput())->assertRedirect();
        $this->assertSame('sent', $doc->fresh()->status);
        $this->assertSame(0, $this->stamped);
    }
}
