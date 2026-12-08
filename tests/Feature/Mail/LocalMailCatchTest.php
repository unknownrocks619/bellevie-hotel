<?php

namespace Tests\Feature\Mail;

use App\Models\MailAccount;
use App\Models\User;
use App\Services\SentFolderCopy;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Mailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Tests\TestCase;

/** Local development: every email goes to MailHog, except a mail account's Test button. */
class LocalMailCatchTest extends TestCase
{
    use DatabaseTransactions;

    private array $uploaded = [];
    private MailAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->account = MailAccount::create([
            'name' => 'Sales', 'host' => 'smtp.hotel.test', 'port' => 465, 'encryption' => 'ssl', 'username' => 'sales', 'password' => 'x',
            'from_address' => 'sales@hotel.test', 'from_name' => 'Hotel Sales', 'is_active' => true, 'save_to_sent' => true,
        ]);
        config(['mail.catch_all' => true, 'mail.mailers.catch.host' => '127.0.0.1', 'mail.mailers.catch.port' => 1025]);
        SentFolderCopy::$inline = true;
        SentFolderCopy::$saver = function (MailAccount $a, string $raw) { $this->uploaded[] = $raw; };
    }

    protected function tearDown(): void
    {
        SentFolderCopy::$inline = false;
        SentFolderCopy::$saver = null;
        parent::tearDown();
    }

    private function hostPort(Mailer $mailer): string
    {
        $t = $mailer->getSymfonyTransport();
        $this->assertInstanceOf(EsmtpTransport::class, $t);
        return $t->getStream()->getHost() . ':' . $t->getStream()->getPort();
    }

    public function test_account_mail_goes_to_mailhog_when_catching(): void
    {
        $this->assertSame('127.0.0.1:1025', $this->hostPort($this->account->mailer()));
    }

    public function test_real_flag_uses_the_account_server(): void
    {
        $this->assertSame('smtp.hotel.test:465', $this->hostPort($this->account->mailer(real: true)));
    }

    public function test_account_server_used_when_not_catching(): void
    {
        config(['mail.catch_all' => false]);
        $this->assertSame('smtp.hotel.test:465', $this->hostPort($this->account->mailer()));
    }

    public function test_caught_mail_gets_no_sent_folder_copy(): void
    {
        config(['mail.mailers.catch' => ['transport' => 'array']]);
        $this->account->mailer()->raw('Hello', fn ($m) => $m->from('sales@hotel.test')->to('client@example.test')->subject('Hi'));
        \Illuminate\Support\Facades\Mail::raw('Alert', fn ($m) => $m->from('sales@hotel.test')->to('staff@example.test')->subject('Alert'));

        $this->assertCount(1, app('mail.manager')->mailer('catch')->getSymfonyTransport()->messages());
        $this->assertSame([], $this->uploaded);
    }

    public function test_test_button_sends_through_the_real_account(): void
    {
        $admin = User::create([
            'name' => 'Admin ' . uniqid(), 'email' => uniqid('ma') . '@example.test', 'password' => bcrypt('password'),
            'role' => 'super_admin', 'permissions' => [], 'is_active' => true,
        ]);
        // smtp.hotel.test can't be reached, so the error names the server it really tried.
        $this->actingAs($admin)->post(route('admin.settings.mail-accounts.test', $this->account), ['to' => 'me@example.test'])
            ->assertSessionHas('error', fn ($e) => str_contains($e, 'smtp.hotel.test') && !str_contains($e, '1025'));
    }
}
