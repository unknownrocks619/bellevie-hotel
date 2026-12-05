<?php
namespace App\Support;

use App\Models\Setting;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Address;

/**
 * Copies every outgoing email to the addresses in the "mail_cc_all" setting
 * (Settings → Email / SMTP → "CC every outgoing email").
 * Addresses already on the message (To / Cc / Bcc) are not added twice.
 */
class MailCc
{
    /** "a@x.com, b@y.com" → ['a@x.com', 'b@y.com'] */
    public static function parse(?string $value): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) $value)))));
    }

    /** The system CC addresses that will be added to an email sent to $to (excluding $to itself). */
    public static function current(?string $to = null): array
    {
        try {
            $list = self::parse(Setting::get('mail_cc_all'));
        } catch (\Throwable) {
            return [];
        }
        return array_values(array_filter($list, fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL) && strcasecmp($a, (string) $to) !== 0));
    }

    public static function apply(MessageSending $event): void
    {
        try {
            $extra = self::parse(Setting::get('mail_cc_all'));
        } catch (\Throwable) {
            return; // settings table not ready (fresh install / migrations)
        }
        if (!$extra) {
            return;
        }

        $message = $event->message;
        $present = collect([...$message->getTo(), ...$message->getCc(), ...$message->getBcc()])
            ->map(fn (Address $a) => strtolower($a->getAddress()));

        foreach ($extra as $addr) {
            if (filter_var($addr, FILTER_VALIDATE_EMAIL) && !$present->contains(strtolower($addr))) {
                $message->addCc($addr);
            }
        }
    }
}
