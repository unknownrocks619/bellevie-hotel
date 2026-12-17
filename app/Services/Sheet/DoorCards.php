<?php

namespace App\Services\Sheet;

use App\Models\Setting;
use App\Models\Sheet\DoorDevice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Door cards: the settings and the hotel's clock in one place (see DoorCardIngest for what arrives and DoorCardCheck for what is compared).
 * Everything here only READS BTLock's data as the reader sent it; nothing ever tells the door system to do anything.
 */
class DoorCards
{
    /** Cached count shown on the Daily Sheet's Door cards button (seconds). */
    public const BADGE_TTL = 60;

    /** Switched on (false on a local computer, see config/doorcards.php). */
    public static function enabled(): bool
    {
        return (bool) config('doorcards.enabled');
    }

    public static function timezone(): string
    {
        return DayCloser::timezone();
    }

    /** The current moment on the hotel's clock (BTLock's times are on this clock too). */
    public static function now(?Carbon $at = null): Carbon
    {
        return DayCloser::clock($at);
    }

    /** Minutes a card may run past the guest's check-out time before it is flagged (BTLock's default end time is later than ours). */
    public static function graceMinutes(): int
    {
        return max(0, min(720, (int) Setting::get('doorcards_grace_minutes', '90')));
    }

    /** Minutes without a word from the reader before the page says it is silent. */
    public static function silentMinutes(): int
    {
        return max(2, min(1440, (int) Setting::get('doorcards_silent_minutes', '10')));
    }

    /** How often the reader is asked to look at BTLock (seconds). */
    public static function intervalSeconds(): int
    {
        return max(30, min(300, (int) config('doorcards.interval_seconds', 60)));
    }

    /** The BTLock logins that several people share (lower case): cards issued under them cannot be traced to one person. */
    public static function sharedIssuers(): array
    {
        $raw = (string) Setting::get('doorcards_shared_issuers', '');

        return array_values(array_unique(array_filter(array_map(fn ($s) => mb_strtolower(trim($s)), preg_split('/[,\n;]+/', $raw) ?: []))));
    }

    /** How a card type can be treated (Set up > Card types). Automatic is the default and is not stored. */
    public const TYPE_MODES = ['auto' => 'Automatic', 'master' => 'Master card', 'room' => 'Room card'];

    /**
     * The card types a person has set to "master" or "room", keyed by the type as BTLock writes it ('' = a card with no type). Anything not
     * here is Automatic. See DoorCard::scopeMaster for what each does.
     *
     * @return array<string, string>
     */
    public static function cardTypeModes(): array
    {
        $raw = json_decode((string) Setting::get('doorcards_card_types', ''), true);
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $type => $mode) {
            if (in_array($mode, ['master', 'room'], true)) {
                $out[(string) $type] = $mode;
            }
        }

        return $out;
    }

    /** @param  array<string, string>  $modes  type => auto|master|room; auto (and anything unknown) is not stored */
    public static function setCardTypeModes(array $modes): void
    {
        $keep = [];
        foreach ($modes as $type => $mode) {
            if (in_array($mode, ['master', 'room'], true)) {
                $keep[mb_substr((string) $type, 0, 8)] = $mode;
            }
        }
        Setting::set('doorcards_card_types', $keep ? json_encode($keep, JSON_FORCE_OBJECT | JSON_UNESCAPED_UNICODE) : '', 'sheet');
        self::forgetBadge();
    }

    /**
     * Every card type BTLock has reported (plus any type already set but not seen now), with what a person needs to decide how to treat it:
     * how many cards it has, how many are live, how many have no door of their own and how many open several doors.
     *
     * @return \Illuminate\Support\Collection<int, array{type:string,cards:int,live:int,no_door:int,several:int,mode:string}>
     */
    public static function cardTypesSeen(): \Illuminate\Support\Collection
    {
        $nowSql = self::now()->format('Y-m-d H:i:s');
        $modes = self::cardTypeModes();
        $rows = \App\Models\Sheet\DoorCard::query()
            ->selectRaw("COALESCE(card_type, '') as t, count(*) as n, sum(case when disabled_at is null and end_at > ? then 1 else 0 end) as live, sum(case when door_id is null or door_id = '' then 1 else 0 end) as no_door, sum(case when door_count >= 2 then 1 else 0 end) as several", [$nowSql])
            ->groupByRaw("COALESCE(card_type, '')")->orderByRaw("COALESCE(card_type, '')")->get()->keyBy(fn ($r) => (string) $r->t);

        $types = $rows->keys()->merge(array_keys($modes))->map(fn ($t) => (string) $t)->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();

        return $types->map(fn (string $t) => [
            'type'    => $t,
            'cards'   => (int) ($rows[$t]->n ?? 0),
            'live'    => (int) ($rows[$t]->live ?? 0),
            'no_door' => (int) ($rows[$t]->no_door ?? 0),
            'several' => (int) ($rows[$t]->several ?? 0),
            'mode'    => $modes[$t] ?? 'auto',
        ]);
    }

    /** The hotel's check-out time as "HH:MM" (Settings → Check-out time). */
    public static function checkOutTime(): string
    {
        $t = (string) Setting::get('check_out_time', '11:00');

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) ? $t : '11:00';
    }

    /** Has a reader been made (and not revoked)? The Daily Sheet only shows its Door cards button after the first one exists, or to people who may set it up. */
    public static function hasReader(): bool
    {
        return DoorDevice::active()->exists();
    }

    /** What the Daily Sheet's button counts: warnings right now (cached for a minute, dropped whenever the reader sends something new). Nothing before Go live. */
    public static function warningCount(): int
    {
        if (!self::isLive()) {
            return 0;
        }

        return (int) Cache::remember('doorcards.badge', self::BADGE_TTL, fn () => app(DoorCardCheck::class)->run()['counts']['warn']);
    }

    // ---- the gate: Start integration (per reader) and Go live (once) -------------------------------------------------------------------

    /** Door cards are live: the warnings, the Daily Sheet count and the "card issued" details are shown to staff. Until then only the super admin's Mockup shows cards. */
    public static function isLive(): bool
    {
        return trim((string) Setting::get('doorcards_live_at', '')) !== '';
    }

    public static function liveSince(): ?Carbon
    {
        $v = trim((string) Setting::get('doorcards_live_at', ''));

        return $v === '' ? null : Carbon::parse($v)->setTimezone(self::timezone());
    }

    public static function setLive(bool $on, ?int $userId): void
    {
        Setting::set('doorcards_live_at', $on ? now()->toDateTimeString() : '', 'sheet');
        Setting::set('doorcards_live_by', $on && $userId ? (string) $userId : '', 'sheet');
        self::forgetBadge();
    }

    /**
     * What must be true before Go live is offered: a reader was made, started and has reported, and every door that was matched to a room
     * by name has been checked by a person. Each check: key, label, ok, hint.
     */
    public static function readiness(): array
    {
        $devices = DoorDevice::active()->get();
        $started = $devices->filter->isStarted();
        $reported = $started->filter(fn (DoorDevice $d) => $d->last_seen_at && $d->last_state === 'ok');
        $doors = \App\Models\Sheet\Door::count();
        $suggested = \App\Models\Sheet\Door::whereNotNull('room_id')->whereNull('confirmed_at')->count();
        $confirmed = \App\Models\Sheet\Door::whereNotNull('room_id')->whereNotNull('confirmed_at')->count();

        $checks = [
            ['key' => 'reader',    'label' => 'A reader and its token are made', 'ok' => $devices->isNotEmpty(), 'hint' => 'Set up > 1, make a reader.'],
            ['key' => 'started',   'label' => 'Start integration was pressed',   'ok' => $started->isNotEmpty(), 'hint' => 'Until then the server refuses everything the reader sends.'],
            ['key' => 'reporting', 'label' => 'The reader has sent BTLock\'s doors and cards', 'ok' => $reported->isNotEmpty() && $doors > 0, 'hint' => 'Install the reader on the front-desk PC and let it run once.'],
            ['key' => 'confirmed', 'label' => 'Every suggested door match was checked', 'ok' => $doors > 0 && $suggested === 0 && $confirmed > 0, 'hint' => $suggested ? $suggested . ' door' . ($suggested === 1 ? '' : 's') . ' still to check (Set up > 2).' : 'Match at least one door to a room (Set up > 2).'],
        ];

        return ['checks' => $checks, 'ready' => collect($checks)->every(fn ($c) => $c['ok']), 'suggested' => $suggested, 'confirmed' => $confirmed, 'doors' => $doors];
    }

    /** Where the integration stands: none (no reader), made (not started), started (waiting for data), preview (data arrives, not live), live. */
    public static function stage(): string
    {
        if (self::isLive()) {
            return 'live';
        }
        $devices = DoorDevice::active()->get();
        if ($devices->isEmpty()) {
            return 'none';
        }
        $started = $devices->filter->isStarted();
        if ($started->isEmpty()) {
            return 'made';
        }

        return $started->contains(fn (DoorDevice $d) => $d->last_seen_at && $d->last_state === 'ok') ? 'preview' : 'started';
    }

    // ---- the program people install, and the connection it makes ------------------------------------------------------------------------

    /** The zip the hotel installs on the front-desk PC (built by tools/doorcards-reader/package.cmd and committed), or null when it is not in this copy. */
    public static function readerPackage(): ?string
    {
        $path = resource_path('door-cards/DoorCardsReader.zip');

        return is_file($path) ? $path : null;
    }

    /**
     * The connection to the front-desk PC in one word, for the pill next to the Daily Sheet's Door cards button. Null while no reader has been started
     * (nothing is connected yet). Live = the reader reported within the silent time and Door cards is live; Connected = it reports but nobody has pressed
     * Go live; Offline = not heard from for longer than the silent time; Error = it reports but cannot read BTLock; Waiting = started, no report yet.
     *
     * @return array{state:string,label:string,tone:string,title:string,live:bool}|null
     */
    public static function connection(): ?array
    {
        $device = DoorDevice::active()->whereNotNull('started_at')->orderByDesc('last_seen_at')->orderByDesc('id')->first();
        if (!$device) {
            return null;
        }
        $live = self::isLive();
        $make = fn (string $state, string $label, string $tone, string $title) => ['state' => $state, 'label' => $label, 'tone' => $tone, 'title' => $title, 'live' => $live];
        if (!$device->last_seen_at) {
            return $make('waiting', 'Waiting', 'blue', 'Integration started. Waiting for the reader on the front-desk PC to report for the first time.');
        }
        $seen = $device->last_seen_at->copy()->setTimezone(self::timezone());
        if ($device->last_state === 'error') {
            return $make('error', 'Error', 'amber', 'The reader is connected but cannot read BTLock (last report ' . $seen->format('D d/m H:i') . '). Open Door cards for the reason.');
        }
        if ($device->last_seen_at->lt(now()->subMinutes(self::silentMinutes()))) {
            return $make('offline', 'Offline', 'red', 'No word from the reader since ' . $seen->format('D d/m H:i') . '. Is the front-desk PC on? Cards shown may be out of date.');
        }

        return $live
            ? $make('live', 'Live', 'green', 'The reader reported at ' . $seen->format('H:i') . '. Door cards are live.')
            : $make('connected', 'Connected', 'blue', 'The reader reported at ' . $seen->format('H:i') . '. Door cards are not live yet (Set up > Go live).');
    }

    /**
     * What this person may see of the connection. Before Go live only the people who set Door cards up see it (staff see nothing of the integration
     * until it is live); afterwards everyone who sees Door cards does.
     */
    public static function connectionFor(\App\Models\User $user): ?array
    {
        $c = self::connection();
        if ($c === null || !$user->canRoute('admin.sheet.door-cards.index')) {
            return null;
        }

        return $c['live'] || $user->canRoute('admin.sheet.door-cards.settings') ? $c : null;
    }

    public static function forgetBadge(): void
    {
        Cache::forget('doorcards.badge');
    }

    /** How long a new reader's token stays on the Set up page, for the person who made it, if they do not press "I have copied it" first. */
    public const TOKEN_HOLD_MINUTES = 30;

    /**
     * Keep the token of a reader that was just made, so it can be shown (and copied) for a while. The database only ever keeps a fingerprint of it
     * (DoorDevice::hash); this copy is encrypted, belongs to the one person who made the reader, and is gone after TOKEN_HOLD_MINUTES or as soon as
     * they press "I have copied it". It is held here and not only in the session's one-page flash, because a flash is lost by a reload, a second
     * request in flight or a redirect, and a lost token cannot be shown again.
     */
    public static function holdToken(int $userId, string $name, string $token): void
    {
        Cache::put(self::tokenKey($userId), \Illuminate\Support\Facades\Crypt::encryptString(json_encode(['name' => $name, 'token' => $token])), now()->addMinutes(self::TOKEN_HOLD_MINUTES));
    }

    /** @return array{name: string, token: string}|null */
    public static function heldToken(int $userId): ?array
    {
        $raw = Cache::get(self::tokenKey($userId));
        if (!is_string($raw)) {
            return null;
        }
        try {
            $data = json_decode(\Illuminate\Support\Facades\Crypt::decryptString($raw), true);
        } catch (\Throwable $e) {
            return null;
        }

        return is_array($data) && isset($data['name'], $data['token']) ? ['name' => (string) $data['name'], 'token' => (string) $data['token']] : null;
    }

    public static function dropToken(int $userId): void
    {
        Cache::forget(self::tokenKey($userId));
    }

    private static function tokenKey(int $userId): string
    {
        return 'doorcards.newtoken.' . $userId;
    }
}
