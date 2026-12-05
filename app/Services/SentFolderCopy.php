<?php
namespace App\Services;

use App\Models\MailAccount;
use App\Support\ImapClient;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Log;

/**
 * Saves a copy of every email the app sends into the sending mailbox's Sent folder over IMAP,
 * for accounts with "Save a copy in the Sent folder" on (Settings → Email / SMTP).
 * SMTP alone never does this — mail clients upload the copy themselves, and so do we.
 *
 * The upload runs after the response has gone to the browser, so sending never waits on it;
 * a failure is logged and shown on the account, the email itself is already sent.
 */
class SentFolderCopy
{
    /** Common Sent folder names, tried when the server doesn't flag one as \Sent. */
    private const SENT_NAMES = ['INBOX.Sent', 'Sent', 'INBOX/Sent', 'Sent Items', 'Sent Messages', 'INBOX.Sent Items', 'INBOX.Sent Messages'];

    /** Run the upload inline instead of after the response (the account Test button). */
    public static bool $inline = false;

    public static function handle(MessageSent $event): void
    {
        try {
            $account = self::accountFor($event);
            if (!$account || !$account->save_to_sent) {
                return;
            }
            $raw = $event->sent->toString(); // exactly what was sent (Bcc header excluded)
        } catch (\Throwable $e) {
            Log::warning('Sent folder copy skipped: ' . $e->getMessage());
            return;
        }

        $run = function () use ($account, $raw) {
            try {
                self::save($account, $raw);
            } catch (\Throwable $e) {
                Log::warning("Sent folder copy failed for mail account #{$account->id}: " . $e->getMessage());
            }
        };

        self::$inline ? $run() : app()->terminating($run);
    }

    /** Upload $raw to the account's Sent folder; records the outcome on the account. Returns the folder used. */
    public static function save(MailAccount $account, string $raw): string
    {
        try {
            $imap = self::open($account);
            $folder = self::folder($account, $imap);
            $imap->append($folder, $raw);
            $imap->logout();
        } catch (\Throwable $e) {
            $account->recordSentCopy($e->getMessage());
            throw $e;
        }
        $account->recordSentCopy(null, $folder);
        return $folder;
    }

    /** Log in and find the Sent folder without storing anything. Returns the folder name. */
    public static function check(MailAccount $account): string
    {
        $imap = self::open($account);
        $folder = self::folder($account, $imap);
        $imap->logout();
        return $folder;
    }

    private static function open(MailAccount $account): ImapClient
    {
        if (!$account->username || !$account->password) {
            throw new \RuntimeException('The account needs a username and password to reach the mailbox.');
        }
        return (new ImapClient($account->imapHost(), $account->imap_port ?: 993, $account->imap_encryption ?: null))
            ->connect()
            ->login($account->username, $account->password);
    }

    /** The configured folder (must exist), else the one flagged \Sent, else a common name. */
    private static function folder(MailAccount $account, ImapClient $imap): string
    {
        $folders = $imap->folders();

        if ($account->sent_folder) {
            foreach (array_keys($folders) as $name) {
                if (strcasecmp($name, $account->sent_folder) === 0) {
                    return $name;
                }
            }
            throw new \RuntimeException("Folder \"{$account->sent_folder}\" not found. Folders on the server: " . implode(', ', array_keys($folders)) . '.');
        }

        foreach ($folders as $name => $flags) {
            if (in_array('\\sent', $flags, true)) {
                return $name;
            }
        }
        foreach (self::SENT_NAMES as $candidate) {
            foreach (array_keys($folders) as $name) {
                if (strcasecmp($name, $candidate) === 0) {
                    return $name;
                }
            }
        }
        throw new \RuntimeException('No Sent folder found — enter its name on the account. Folders on the server: ' . implode(', ', array_keys($folders)) . '.');
    }

    /** The account the email went out through: its own mailer (account_N), else the From address, else the default account. */
    private static function accountFor(MessageSent $event): ?MailAccount
    {
        $mailer = (string) ($event->data['mailer'] ?? '');
        if (preg_match('/^account_(\d+)$/', $mailer, $m)) {
            return MailAccount::find($m[1]);
        }

        $from = strtolower((string) ($event->message->getFrom()[0] ?? null)?->getAddress());
        $accounts = MailAccount::active()->get();
        $match = $accounts->first(fn (MailAccount $a) => strtolower($a->from_address) === $from);
        if ($match) {
            return $match;
        }

        // The default mailer sends through the default account outside local dev (AppServiceProvider::configureMail).
        if (!app()->environment('local', 'testing') && ($mailer === '' || $mailer === config('mail.default'))) {
            return MailAccount::default();
        }
        return null;
    }
}
