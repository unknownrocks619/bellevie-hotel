<?php
namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Scores a website enquiry for junk. Each signal adds points; at THRESHOLD the lead is filed as spam
 * (kept in the Spam tab so it can be restored, never silently dropped).
 *
 * Signals: hidden honeypot field filled in, form sent faster than a person can type, bursts from one IP,
 * random-looking text (YtfpRtpQKxXDwZicrxrwSf), unpronounceable words, links / spam phrases, disposable emails.
 */
class SpamDetector
{
    public const THRESHOLD = 3;
    public const HONEYPOT = 'website';      // hidden field name; real people never see it
    public const STAMP = '_ft';             // encrypted time the form was shown
    private const MIN_SECONDS = 2;
    private const BURST_LIMIT = 3;          // enquiries per IP per window before it looks like a bot
    private const BURST_MINUTES = 10;

    private const DISPOSABLE = ['mailinator.com', 'guerrillamail.com', 'tempmail.com', 'temp-mail.org', '10minutemail.com', 'yopmail.com', 'trashmail.com', 'sharklasers.com', 'throwawaymail.com', 'getnada.com', 'maildrop.cc', 'dispostable.com', 'fakeinbox.com'];
    private const COMPANY_WORDS = ['llc', 'ltd', 'inc', 'sarl', 'sa', 'co', 'corp', 'gmbh', 'plc', 'sas', 'asbl', 'ong', 'ngo', 'limited'];
    private const SPAM_PHRASES = ['seo ', 'backlink', 'search engine', 'crypto', 'bitcoin', 'casino', 'viagra', 'cialis', 'forex', 'guest post', 'web design', 'website design', 'loan offer', 'earn money', 'click here', 'telegram', 'whatsapp me', 'investment opportunity', 'make money', 'free trial', 'dating', 'porn', 'escort'];

    /** Hidden form fields every public form must carry (honeypot + the time it was shown). */
    public static function stamp(): string
    {
        return Crypt::encryptString((string) now()->timestamp);
    }

    /**
     * @param array{name?:?string,email?:?string,phone?:?string,organization?:?string,message?:?string} $f
     * @return array{spam:bool,score:int,reasons:string[]}
     */
    public static function check(array $f, ?Request $request = null): array
    {
        $score = 0;
        $why = [];
        $add = function (int $points, string $reason) use (&$score, &$why) {
            $score += $points;
            $why[] = $reason;
        };

        $name = trim((string) ($f['name'] ?? ''));
        $org = trim((string) ($f['organization'] ?? ''));
        $email = strtolower(trim((string) ($f['email'] ?? '')));
        $phone = (string) ($f['phone'] ?? '');
        $message = trim((string) ($f['message'] ?? ''));

        if ($request) {
            if (filled($request->input(self::HONEYPOT))) {
                $add(10, 'A hidden form field that only robots fill in was filled.');
            }
            $seconds = self::secondsOnForm($request);
            if ($seconds !== null && $seconds < self::MIN_SECONDS) {
                $add(3, "The form was sent {$seconds}s after it opened, faster than a person can type.");
            }
            if (self::burst($request)) {
                $add(3, 'Several enquiries arrived from the same address within minutes.');
            }
        }

        // Random-looking names, organizations and messages.
        if (self::randomCase($name)) {
            $add(3, 'The name has random upper / lower case letters ("' . self::clip($name) . '").');
        }
        if (self::randomCase($org)) {
            $add(2, 'The organization has random upper / lower case letters ("' . self::clip($org) . '").');
        }
        if (self::randomCase($message)) {
            $add(2, 'The message is made of random upper / lower case letters.');
        }
        if (self::randomCase(strtok($email, '@') ?: '')) {
            $add(2, 'The email address looks randomly generated.');
        }

        $junkName = self::unpronounceable($name);
        if ($junkName >= 2) {
            $add(2, 'The name has words that can\'t be real ("' . self::clip($name) . '").');
        } elseif ($junkName === 1) {
            $add(1, 'The name has a word that looks made up.');
        }

        $orgWords = self::words($org, true);
        if (self::unpronounceable($org) >= 1) {
            $add(1, 'The organization name looks made up ("' . self::clip($org) . '").');
        }
        if ($org !== '' && count($orgWords) === 1 && preg_match('/\b(llc)\b/i', $org)) {
            $add(1, 'One word followed by "LLC", the pattern of the junk enquiries.');
        }
        if (mb_strlen($name) >= 15 && !str_contains($name, ' ')) {
            $add(1, 'The name is one long word with no spaces.');
        }

        // Message content.
        $links = preg_match_all('~(https?://|www\.)~i', $message);
        if ($links >= 2) {
            $add(2, "The message contains {$links} links.");
        } elseif ($links === 1) {
            $add(1, 'The message contains a link.');
        }
        $lower = ' ' . mb_strtolower($message) . ' ';
        foreach (self::SPAM_PHRASES as $phrase) {
            if (str_contains($lower, $phrase)) {
                $add(3, 'The message uses a typical spam phrase ("' . trim($phrase) . '").');
                break;
            }
        }
        if (mb_strlen($message) >= 12 && !preg_match('/\s/u', $message) && !preg_match('~https?://~i', $message)) {
            $add(2, 'The message is one long word with no spaces.');
        }

        // Contact details.
        $domain = substr(strrchr($email, '@') ?: '', 1);
        if ($domain && in_array($domain, self::DISPOSABLE, true)) {
            $add(3, "The email uses a throw-away address service ({$domain}).");
        }
        $digits = preg_replace('/\D+/', '', $phone);
        if ($digits !== '' && (preg_match('/^(\d)\1{5,}$/', $digits) || in_array($digits, ['1234567890', '123456789', '12345678', '0123456789'], true))) {
            $add(2, 'The phone number is a repeated or sequential pattern.');
        }

        return ['spam' => $score >= self::THRESHOLD, 'score' => $score, 'reasons' => $why];
    }

    /** A word in which lower-case letters keep switching to capitals: "YtfpRtpQKxXDwZicrxrwSf". */
    public static function randomCase(string $text): bool
    {
        foreach (preg_split('/[^\p{L}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            if (mb_strlen($word) >= 8 && preg_match_all('/\p{Ll}\p{Lu}/u', $word) >= 3) {
                return true;
            }
        }
        return false;
    }

    /**
     * How many words look unpronounceable: no vowels at all, almost none, or a run of 5+ consonants
     * (y counts as a vowel). Company suffixes (LLC, Ltd…) are ignored.
     */
    public static function unpronounceable(string $text): int
    {
        $n = 0;
        foreach (self::words($text, true) as $w) {
            $w = mb_strtolower($w);
            $len = mb_strlen($w);
            if ($len < 4) {
                continue;
            }
            $vowels = preg_match_all('/[aeiouyàâäéèêëîïôöùûüœ]/u', $w);
            if ($vowels === 0 || ($len >= 7 && $vowels / $len < 0.2) || preg_match('/[^aeiouyàâäéèêëîïôöùûüœ\W\d]{5,}/u', $w)) {
                $n++;
            }
        }
        return $n;
    }

    private static function words(string $text, bool $dropCompanyWords = false): array
    {
        $words = preg_split('/[^\p{L}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return $dropCompanyWords ? array_values(array_filter($words, fn ($w) => !in_array(mb_strtolower($w), self::COMPANY_WORDS, true))) : $words;
    }

    private static function clip(string $s): string
    {
        return mb_strlen($s) > 40 ? mb_substr($s, 0, 40) . '…' : $s;
    }

    private static function secondsOnForm(Request $request): ?int
    {
        $raw = $request->input(self::STAMP);
        if (!is_string($raw) || $raw === '') {
            return null; // old cached page or a script posting straight to the URL: no timing to judge
        }
        try {
            return max(0, now()->timestamp - (int) Crypt::decryptString($raw));
        } catch (\Throwable) {
            return null;
        }
    }

    /** True from the 4th enquiry sent by one IP inside the window. */
    private static function burst(Request $request): bool
    {
        $key = 'spam-burst:' . sha1((string) $request->ip());
        Cache::add($key, 0, now()->addMinutes(self::BURST_MINUTES));
        return Cache::increment($key) > self::BURST_LIMIT;
    }
}
