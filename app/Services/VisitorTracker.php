<?php
namespace App\Services;

use App\Models\PageView;
use App\Models\VisitorSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * First-party website analytics: sessions, acquisition source and page journeys.
 *
 * Two cookies are used:
 *  - blv_vid: long-lived visitor id (new vs returning visitors)
 *  - blv_sid: session id, expires after SESSION_TIMEOUT minutes of inactivity
 */
class VisitorTracker
{
    public const VISITOR_COOKIE  = 'blv_vid';
    public const SESSION_COOKIE  = 'blv_sid';
    public const SESSION_TIMEOUT = 30; // minutes

    private const BOT_PATTERN = '/bot|crawl|spider|slurp|facebookexternalhit|embedly|quora link|whatsapp|telegrambot|preview|curl|wget|python|java\/|go-http|httpclient|okhttp|headless|lighthouse|pingdom|uptime|monitor|scan/i';

    private const SEARCH_ENGINES = ['google.', 'bing.', 'yahoo.', 'duckduckgo.', 'baidu.', 'yandex.', 'ecosia.', 'ask.com', 'naver.'];

    private const SOCIAL_NETWORKS = [
        'facebook.', 'fb.com', 'fb.me', 'instagram.', 't.co', 'twitter.', 'x.com', 'linkedin.', 'lnkd.in',
        'youtube.', 'youtu.be', 'tiktok.', 'pinterest.', 'reddit.', 'whatsapp.', 'wa.me', 'messenger.', 'threads.net',
    ];

    private const EMAIL_HOSTS = ['mail.google.', 'outlook.', 'mail.yahoo.', 'webmail'];

    public function isBot(?string $ua): bool
    {
        return !$ua || preg_match(self::BOT_PATTERN, $ua) === 1;
    }

    /** The session currently attached to this browser, if any (used to attribute leads/bookings). */
    public function currentSession(Request $request): ?VisitorSession
    {
        $key = $request->cookie(self::SESSION_COOKIE) ?: $request->attributes->get('visitor_session_key');
        return $key ? VisitorSession::where('session_key', $key)->first() : null;
    }

    public function track(Request $request): void
    {
        $now        = now();
        $visitorKey = $request->cookie(self::VISITOR_COOKIE);
        $isNewVisitor = !$visitorKey || !Str::isUuid($visitorKey);
        if ($isNewVisitor) {
            $visitorKey = (string) Str::uuid();
        }

        $session = null;
        $sessionKey = $request->cookie(self::SESSION_COOKIE);
        if ($sessionKey && Str::isUuid($sessionKey)) {
            $session = VisitorSession::where('session_key', $sessionKey)
                ->where('last_activity_at', '>=', $now->copy()->subMinutes(self::SESSION_TIMEOUT))
                ->first();
        }

        // A new campaign click always starts a fresh session (same rule GA uses)
        if ($session && $request->filled('utm_campaign') && $request->query('utm_campaign') !== $session->utm_campaign) {
            $session = null;
        }

        $path = '/' . ltrim($request->path(), '/');

        if (!$session) {
            $session = VisitorSession::create(array_merge(
                [
                    'session_key'      => (string) Str::uuid(),
                    'visitor_key'      => $visitorKey,
                    'is_new_visitor'   => $isNewVisitor || !VisitorSession::where('visitor_key', $visitorKey)->exists(),
                    'landing_page'     => Str::limit($path, 495, ''),
                    'ip_address'       => $request->ip(),
                    'user_agent'       => Str::limit((string) $request->userAgent(), 495, ''),
                    'language'         => Str::limit((string) $request->getPreferredLanguage(), 18, ''),
                    'started_at'       => $now,
                    'last_activity_at' => $now,
                ],
                $this->acquisition($request),
                $this->parseUserAgent((string) $request->userAgent()),
            ));
        } else {
            // Close out time-on-page for the previous page in this session
            $last = PageView::where('visitor_session_id', $session->id)->latest('viewed_at')->first();
            if ($last && $last->seconds_on_page === null) {
                $last->update(['seconds_on_page' => min(1800, $last->viewed_at->diffInSeconds($now, true))]);
            }
        }

        PageView::create([
            'visitor_session_id' => $session->id,
            'path'               => Str::limit($path, 495, ''),
            'full_url'           => Str::limit($request->fullUrl(), 995, ''),
            'route_name'         => optional($request->route())->getName(),
            'viewed_at'          => $now,
        ]);

        $session->forceFill([
            'page_views'       => $session->page_views + 1,
            'exit_page'        => Str::limit($path, 495, ''),
            'last_activity_at' => $now,
        ])->save();

        $request->attributes->set('visitor_session_key', $session->session_key);

        Cookie::queue(Cookie::make(self::VISITOR_COOKIE, $visitorKey, 60 * 24 * 730));
        Cookie::queue(Cookie::make(self::SESSION_COOKIE, $session->session_key, self::SESSION_TIMEOUT));
    }

    /** Work out where the visitor came from. */
    public function acquisition(Request $request): array
    {
        $utm = [
            'utm_source'   => $request->query('utm_source'),
            'utm_medium'   => $request->query('utm_medium'),
            'utm_campaign' => $request->query('utm_campaign'),
            'utm_term'     => $request->query('utm_term'),
            'utm_content'  => $request->query('utm_content'),
        ];
        $utm = array_map(fn ($v) => is_string($v) ? Str::limit($v, 250, '') : null, $utm);

        $referrer = $request->headers->get('referer');
        $refHost  = $referrer ? strtolower((string) parse_url($referrer, PHP_URL_HOST)) : null;
        $refHost  = $refHost ? preg_replace('/^www\./', '', $refHost) : null;

        // Internal navigation is not a referral
        if ($refHost && $refHost === preg_replace('/^www\./', '', strtolower($request->getHost()))) {
            $referrer = $refHost = null;
        }

        $source = 'direct';
        $medium = strtolower((string) $utm['utm_medium']);

        if ($request->filled('gclid') || $request->filled('msclkid') || in_array($medium, ['cpc', 'ppc', 'paid', 'paidsearch', 'display', 'paid_social'])) {
            $source = 'paid';
            $utm['utm_source'] ??= $request->filled('gclid') ? 'google' : ($request->filled('msclkid') ? 'bing' : null);
        } elseif ($medium === 'email' || $medium === 'newsletter') {
            $source = 'email';
        } elseif ($utm['utm_source'] || $utm['utm_campaign']) {
            $source = $this->matches($utm['utm_source'] ?? '', self::SOCIAL_NETWORKS) || $medium === 'social' ? 'social' : 'campaign';
        } elseif ($request->filled('fbclid')) {
            $source = 'social';
            $utm['utm_source'] = 'facebook';
        } elseif ($refHost) {
            $source = match (true) {
                $this->matches($refHost, self::SEARCH_ENGINES)  => 'organic',
                $this->matches($refHost, self::SOCIAL_NETWORKS) => 'social',
                $this->matches($refHost, self::EMAIL_HOSTS)     => 'email',
                default                                         => 'referral',
            };
        }

        return array_merge($utm, [
            'source'        => $source,
            'referrer'      => $referrer ? Str::limit($referrer, 2000, '') : null,
            'referrer_host' => $refHost,
        ]);
    }

    private function matches(string $host, array $needles): bool
    {
        $host = strtolower($host);
        foreach ($needles as $n) {
            $n = rtrim($n, '.');
            if ($host === $n || str_starts_with($host, $n . '.') || str_contains($host, '.' . $n) || str_starts_with($host, $n)) {
                return true;
            }
        }
        return false;
    }

    public function parseUserAgent(string $ua): array
    {
        $device = 'desktop';
        if (preg_match('/iPad|Tablet|PlayBook|Silk|(Android(?!.*Mobile))/i', $ua)) {
            $device = 'tablet';
        } elseif (preg_match('/Mobile|iPhone|iPod|Android|BlackBerry|Opera Mini|IEMobile/i', $ua)) {
            $device = 'mobile';
        }

        $browser = match (true) {
            (bool) preg_match('/Edg\//i', $ua)              => 'Edge',
            (bool) preg_match('/OPR\/|Opera/i', $ua)        => 'Opera',
            (bool) preg_match('/SamsungBrowser/i', $ua)     => 'Samsung Internet',
            (bool) preg_match('/Firefox|FxiOS/i', $ua)      => 'Firefox',
            (bool) preg_match('/Chrome|CriOS/i', $ua)       => 'Chrome',
            (bool) preg_match('/Safari/i', $ua)             => 'Safari',
            default                                         => 'Other',
        };

        $os = match (true) {
            (bool) preg_match('/Windows/i', $ua)            => 'Windows',
            (bool) preg_match('/iPhone|iPad|iPod/i', $ua)   => 'iOS',
            (bool) preg_match('/Mac OS X|Macintosh/i', $ua) => 'macOS',
            (bool) preg_match('/Android/i', $ua)            => 'Android',
            (bool) preg_match('/Linux/i', $ua)              => 'Linux',
            default                                         => 'Other',
        };

        return ['device_type' => $device, 'browser' => $browser, 'os' => $os];
    }
}
