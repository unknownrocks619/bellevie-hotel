<?php

namespace Tests\Feature\Documents;

use App\Models\ActivityLog;
use App\Models\MailAccount;
use App\Services\HistoryRecorder;
use App\Services\SentFolderCopy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class SentCopyMaskTest extends DocumentTestCase
{
    /** Raw messages SentFolderCopy would have uploaded. */
    private array $uploaded = [];

    protected function setUp(): void
    {
        parent::setUp();
        MailAccount::create([
            'name' => 'Sales', 'host' => 'smtp.example.test', 'port' => 587, 'username' => 'sales', 'password' => 'x',
            'from_address' => 'sales@hotel.test', 'from_name' => 'Hotel Sales', 'is_active' => true, 'save_to_sent' => true,
        ]);
        SentFolderCopy::$inline = true;
        SentFolderCopy::$saver = function (MailAccount $a, string $raw) { $this->uploaded[] = $raw; };
    }

    protected function tearDown(): void
    {
        SentFolderCopy::$inline = false;
        SentFolderCopy::$saver = null;
        SentFolderCopy::clearMask();
        parent::tearDown();
    }

    private function send(string $subject, string $html): void
    {
        Mail::html($html, function ($m) use ($subject) {
            $m->from('sales@hotel.test', 'Hotel Sales')->to('client@example.test')->subject($subject);
        });
    }

    public function test_masked_copy_hides_code(): void
    {
        SentFolderCopy::maskNext(['482913' => '••••••']);
        $this->send('Your code 482913', '<p>Your signing code is <strong>482913</strong>.</p>');

        $this->assertCount(1, $this->uploaded);
        $raw = quoted_printable_decode($this->uploaded[0]);
        $this->assertStringNotContainsString('482913', $raw);
        $this->assertStringNotContainsString('482913', $this->uploaded[0]);
        $this->assertStringContainsString('Message-ID', $this->uploaded[0]);

        // What the recipient got still has the code.
        $sent = app('mailer')->getSymfonyTransport()->messages()->last();
        $this->assertStringContainsString('482913', quoted_printable_decode($sent->toString()));
    }

    public function test_mask_applies_to_one_message_only(): void
    {
        SentFolderCopy::maskNext(['111222' => '••••••']);
        $this->send('First', '<p>111222</p>');
        $this->send('Second', '<p>111222</p>');

        $this->assertStringNotContainsString('111222', quoted_printable_decode($this->uploaded[0]));
        $this->assertStringContainsString('111222', quoted_printable_decode($this->uploaded[1]));
    }

    public function test_log_with_actor_name_has_no_user(): void
    {
        $doc = $this->document();
        app(HistoryRecorder::class)->log('documents', 'edit', 'signed', 'Signed by Asha Rai', Request::create('/sign/x', 'POST'), $doc, 'Signer · client@example.test');

        $log = ActivityLog::latest('id')->first();
        $this->assertNull($log->user_id);
        $this->assertSame('Signer · client@example.test', $log->user_name);
        $this->assertSame($doc->id, (int) $log->subject_id);
    }
}
