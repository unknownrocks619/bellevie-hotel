<?php

namespace App\Services\Sheet;

use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Facture;
use App\Models\Sheet\Floor;
use App\Models\Sheet\Payment;
use App\Models\Sheet\PaymentAllocation;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Support\PersonName;
use App\Support\SheetNames;
use App\Models\Sheet\Status;
use App\Models\Sheet\SyncChange;
use App\Models\Sheet\SyncLink;
use App\Models\Sheet\SyncRun;
use App\Models\Sheet\SyncWarning;
use App\Services\HistoryRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * One-way sync: the client's Google Sheet → the Client Sheet. See docs/superpowers/specs/2026-12-15-google-sheet-sync-design.md.
 *
 * A row is identified by building (tab) + room number + arrival date. A field is only applied when the SHEET's value changed since
 * the last sync (or the stay is new / adopted), so a correction made by staff in the system is not undone every three minutes;
 * the next time the sheet changes that field the sheet wins. Rows that vanish: after a check-out they just leave the room empty;
 * without check-out information the stay is kept and a warning is raised. Every change is written to cs_sync_changes.
 */
class SheetSync
{
    public const GUARD_SHARE = 0.30; // a run that would remove / flag more than this share of the synced stays is stopped
    public const GUARD_MIN = 10;     // …but only once at least this many stays are synced
    /** Bump when the rules change: an unchanged file is then read again once, so the new rules reach rows that did not change. */
    private const LOGIC = 3;   // 3: "A & B" in the name column is a main guest and a person in the room
    /** A scheduled run gives Google this many seconds to hand over the file, then gives up so the next scheduled check can run. */
    public const SCHEDULED_LIMIT = 30;

    private array $changes = [];
    private array $counts = [];
    private SheetGuests $guests;
    private array $companies = [];
    private array $statuses = [];
    private array $links = [];
    private array $touched = [];
    private ?SyncRun $run = null;
    /** @var array{name: ?string, at: ?string}|null who last edited the sheet when this run read it */
    private ?array $editor = null;
    /** @var array{name: ?string, at: ?string}|null the file's last-modified marker read before the download */
    private ?array $preMeta = null;

    public function __construct(private GoogleSheetFetcher $google, private XlsxReader $reader, private WorkbookParser $parser, private StayService $stays)
    {
    }

    /** Syncing is on when a sheet is chosen, the key file is in place and automatic sync is not switched off. */
    public static function automatic(): bool
    {
        return GoogleSheetFetcher::enabled() && Setting::get('sheet_google_id', '') !== '' && Setting::get('sheet_sync_enabled', '1') !== '0' && app(GoogleSheetFetcher::class)->configured();
    }

    /**
     * $takeOver = a person pressed Sync now: whatever is stuck or slow is ended first (the lock is freed, runs left "running" are closed,
     * waiting periods and "stopped" markers are cleared) and the sheet is downloaded and read again even if it looks unchanged.
     * The 30% safety guard still applies unless $force ("Sync anyway").
     *
     * @return SyncRun|null null when the sheet has not changed since the last sync
     */
    public function run(string $trigger, ?int $userId = null, bool $force = false, bool $takeOver = false): ?SyncRun
    {
        if (!GoogleSheetFetcher::enabled()) {
            if ($trigger === 'schedule') {
                return null;
            }
            throw new SyncException(GoogleSheetFetcher::DISABLED);
        }
        $takeOver && self::takeOver();
        $lock = Cache::lock('sheet-sync', 900);
        if (!$lock->get()) {
            throw new SyncException('Another sync is running. Try again in a minute.');
        }
        $this->preMeta = null;
        if ($trigger === 'schedule' && !$force && $this->quietSkip()) {
            $lock->release();   // the scheduled check every few seconds is one tiny Google call when nothing changed

            return null;
        }
        // a run killed half way (Ctrl+C, server restart) is left "running": close it now that we hold the lock
        SyncRun::where('status', 'running')->where('started_at', '<', now()->subMinutes(20))->update(['status' => 'failed', 'finished_at' => now(), 'message' => 'The sync was interrupted before it finished.']);
        $this->changes = [];
        $this->editor = null;
        $this->counts = ['created' => 0, 'updated' => 0, 'checked_out' => 0, 'removed_ok' => 0, 'removed_flagged' => 0, 'restored' => 0, 'skipped' => 0, 'rooms' => 0, 'guest_list' => 0];
        $this->guests = new SheetGuests;
        $this->companies = $this->statuses = $this->links = $this->touched = [];
        $path = null;
        HistoryRecorder::$paused = true;
        PushQueue::$paused = true;   // what the sheet changes here must not be sent back to it

        $run = $this->run = SyncRun::create(['trigger' => $trigger, 'direction' => 'pull', 'user_id' => $userId, 'status' => 'running', 'started_at' => now()]);
        try {
            $id = GoogleSheetFetcher::sheetId(Setting::get('sheet_google_id', ''));
            if (!$id) {
                throw new SyncException('No Google Sheet has been chosen yet.');
            }
            $this->preMeta ??= app(GoogleSheetFetcher::class)->lastEditor($id);
            $path = app(GoogleSheetFetcher::class)->fetch($id, $trigger === 'schedule' ? self::SCHEDULED_LIMIT : null);
            $hash = hash_file('sha256', $path) . '#' . self::LOGIC;
            if (!$force && !$takeOver && Setting::get('sheet_sync_hash') === $hash) {
                // the sheet is the same as last time, so its last editor is too; ask once if we never learned it
                Setting::get('sheet_last_edited_at', '') === '' && $this->rememberEditor($this->mine(app(GoogleSheetFetcher::class)->lastEditor($id)));
                // nothing to apply. Recorded as "unchanged"; a streak of checks is one row with a counter, so the list stays readable
                $prev = SyncRun::where('direction', 'pull')->where('id', '<', $run->id)->orderByDesc('id')->first();
                if ($prev && $prev->status === 'unchanged') {
                    $counts = $prev->counts ?? [];
                    $counts['repeats'] = ($counts['repeats'] ?? 0) + 1;
                    $prev->update(['counts' => $counts, 'finished_at' => now()]);
                    $run->delete();
                } else {
                    $run->update(['status' => 'unchanged', 'finished_at' => now(), 'message' => 'The Google Sheet had not changed.']);
                }
                $this->run = null;
                Setting::set('sheet_sync_checked_at', now()->toDateTimeString(), 'sheet');
                $this->markDownloaded();

                return null;
            }

            $this->editor = $this->mine(app(GoogleSheetFetcher::class)->lastEditor($id));
            $this->rememberEditor($this->editor);
            $run->update(['editor_name' => $this->editor['name'] ?? null, 'edited_at' => $this->editorTime()]);
            $parsed = $this->parser->parse($this->reader->read($path));
            DB::transaction(fn () => $this->apply($parsed, $force));

            $run->update(['status' => 'ok', 'finished_at' => now(), 'file_hash' => substr($hash, 0, 64), 'counts' => $this->counts, 'message' => $this->summary($parsed['warnings'])]);
            Setting::set('sheet_sync_hash', $hash, 'sheet');
            Setting::set('sheet_sync_checked_at', now()->toDateTimeString(), 'sheet');
            Setting::set('sheet_sync_error', '', 'sheet');
            $this->markDownloaded();
            Setting::set('sheet_sync_stopped_modified', '', 'sheet');
        } catch (SyncStopped $e) {
            $run->update(['status' => 'stopped', 'finished_at' => now(), 'counts' => $this->counts, 'message' => $e->getMessage()]);
            Setting::set('sheet_sync_error', $e->getMessage(), 'sheet');
            Setting::set('sheet_sync_stopped_modified', (string) ($this->preMeta['at'] ?? ''), 'sheet');   // waits for a person: not asked again until the sheet changes
            $this->dedupe($run);
        } catch (Throwable $e) {
            $message = $e instanceof SyncException ? $e->getMessage() : 'The sync failed: ' . mb_substr($e->getMessage(), 0, 200);
            $e instanceof SyncException || Log::warning('Sheet sync failed', ['exception' => $e]);
            $run->update(['status' => 'failed', 'finished_at' => now(), 'counts' => $this->counts, 'message' => $message]);
            Setting::set('sheet_sync_error', $message, 'sheet');
            // scheduled checks wait a minute after a refusal; a slow or unreachable Google is simply tried again at the next check
            ($e instanceof SyncException && $e->transient) || Setting::set('sheet_sync_retry_after', now()->addSeconds(60)->toDateTimeString(), 'sheet');
            $this->dedupe($run);
        } finally {
            HistoryRecorder::$paused = false;
            PushQueue::$paused = false;
            $path && is_file($path) && @unlink($path);
            $lock->release();
        }

        return $this->run?->fresh();
    }

    /**
     * Sync now / Send now pressed by a person: free the lock a stuck or very slow run may still hold, close runs left "running",
     * and forget the "wait a minute" / "stopped" markers so nothing earlier can hold this run back. An old process that is still
     * alive cannot release the new owner's lock (locks are owner-checked).
     */
    public static function takeOver(): void
    {
        Cache::lock('sheet-sync')->forceRelease();
        SyncRun::where('status', 'running')->update(['status' => 'failed', 'finished_at' => now(), 'message' => 'Stopped because someone pressed Sync now.']);
        foreach (['sheet_sync_retry_after', 'sheet_sync_stopped_modified', 'sheet_push_retry_after'] as $key) {
            Setting::set($key, '', 'sheet');
        }
    }

    /**
     * The scheduled check, which can run every few seconds. True = nothing to do: no run row is written and the file is not downloaded.
     * Google tells us the file's modified time in one tiny call; the sheet is only downloaded when that moved, when the last
     * download is over five minutes old (a safety net in case a change was not reflected in the time yet), or after a stop / failure
     * has been dealt with. A failed run makes scheduled checks wait a minute; a stopped run waits for a person.
     */
    private function quietSkip(): bool
    {
        $retry = (string) Setting::get('sheet_sync_retry_after', '');
        if ($retry !== '' && now()->lt(Carbon::parse($retry))) {
            return true;
        }
        $id = GoogleSheetFetcher::sheetId(Setting::get('sheet_google_id', ''));
        if (!$id) {
            return false;
        }
        $this->preMeta = app(GoogleSheetFetcher::class)->lastEditor($id);
        $at = $this->preMeta['at'] ?? null;
        if (!$at) {
            return false;
        }
        if (Setting::get('sheet_sync_stopped_modified', '') === $at) {
            return true;
        }
        $downloaded = (string) Setting::get('sheet_sync_downloaded_at', '');
        if ($downloaded !== '' && Carbon::parse($downloaded)->gt(now()->subMinutes(5)) && Setting::get('sheet_sync_modified_at', '') === $at && Setting::get('sheet_sync_hash', '') !== '') {
            $checked = (string) Setting::get('sheet_sync_checked_at', '');
            if ($checked === '' || Carbon::parse($checked)->lt(now()->subSeconds(15))) {
                Setting::set('sheet_sync_checked_at', now()->toDateTimeString(), 'sheet');
            }

            return true;
        }

        return false;
    }

    /** Remember what the file looked like (its modified time) when it was last downloaded and read. */
    private function markDownloaded(): void
    {
        Setting::set('sheet_sync_modified_at', (string) ($this->preMeta['at'] ?? ''), 'sheet');
        Setting::set('sheet_sync_downloaded_at', now()->toDateTimeString(), 'sheet');
        Setting::set('sheet_sync_retry_after', '', 'sheet');
    }

    /** An edit our own push made (Google names the service account as the editor) is shown as "This system". */
    private function mine(?array $e): ?array
    {
        if ($e && !empty($e['at']) && $e['at'] === Setting::get('sheet_pushed_modified_at', '')) {
            $e['name'] = 'This system (push)';
        }

        return $e;
    }

    /** Kept for the Daily Sheet header ("Google Sheet last edited by …"); a failed lookup keeps what we had. */
    private function rememberEditor(?array $e): void
    {
        if ($e && !empty($e['at'])) {
            Setting::set('sheet_last_editor', (string) ($e['name'] ?? ''), 'sheet');
            Setting::set('sheet_last_edited_at', Carbon::parse($e['at'])->setTimezone(config('app.timezone'))->toDateTimeString(), 'sheet');
        }
    }

    private function editorTime(): ?Carbon
    {
        return !empty($this->editor['at']) ? Carbon::parse($this->editor['at'])->setTimezone(config('app.timezone')) : null;
    }

    /** The same failure over and over (Google down, wrong sharing) is one run with a repeat counter, not one per three minutes. */
    private function dedupe(SyncRun $run): void
    {
        $prev = SyncRun::query()->where('direction', 'pull')->where('id', '<', $run->id)->orderByDesc('id')->first();
        if ($prev && $prev->status === $run->status && $prev->message === $run->message && !$run->changes()->exists()) {
            $counts = $prev->counts ?? [];
            $counts['repeats'] = ($counts['repeats'] ?? 0) + 1;
            $prev->update(['counts' => $counts, 'finished_at' => now()]);
            $run->delete();
            $this->run = $prev;
        }
    }

    private function summary(array $warnings): string
    {
        $c = $this->counts;
        $parts = array_filter([
            $c['created'] ? "{$c['created']} guest(s) added" : null,
            $c['updated'] ? "{$c['updated']} change(s)" : null,
            $c['checked_out'] ? "{$c['checked_out']} checked out" : null,
            $c['removed_ok'] ? "{$c['removed_ok']} left after check-out" : null,
            $c['removed_flagged'] ? "{$c['removed_flagged']} removed without check-out" : null,
            $c['restored'] ? "{$c['restored']} row(s) came back" : null,
            $c['skipped'] ? "{$c['skipped']} not applied" : null,
            ($c['guest_list'] ?? 0) ? "{$c['guest_list']} added to the guest list" : null,
        ]);

        return $parts ? implode(' · ', $parts) : 'Nothing changed in the guest data.';
    }

    // ---------------------------------------------------------------- apply

    private function apply(array $parsed, bool $force): void
    {
        $this->loadLookups();
        $now = now();

        // what the sheet holds, by key
        $desired = [];
        foreach ($parsed['buildings'] as $b) {
            foreach ($b['rooms'] as $r) {
                if ($r['stay']) {
                    $desired[$this->stayKey($b, $r['number'], $r['stay']['from'])] = [$b, $r];
                }
            }
        }

        // rows that were in the sheet before and are not now
        $missing = collect($this->links)->filter(fn (SyncLink $l) => $l->kind === 'stay' && $l->gone_at === null && !isset($desired[$l->key]))->all();
        $missing = $this->rekey($missing, $desired);

        $active = collect($this->links)->filter(fn (SyncLink $l) => $l->kind === 'stay' && $l->gone_at === null)->count();
        if (!$force && $active >= self::GUARD_MIN && count($missing) / $active > self::GUARD_SHARE) {
            throw new SyncStopped(count($missing) . " of the {$active} guests in the system are no longer in the Google Sheet. That is more than " . (int) (self::GUARD_SHARE * 100) . '% at once, so nothing was changed. If the sheet was changed on purpose, use Sync now and confirm.');
        }

        foreach ($missing as $link) {
            $this->gone($link, $now);
        }

        foreach ($parsed['buildings'] as $b) {
            $building = $this->building($b);
            $floors = [];
            foreach ($b['rooms'] as $r) {
                $floors[$r['floor']] ??= Floor::where('building_id', $building->id)->where('number', $r['floor'])->first() ?? Floor::create(['building_id' => $building->id, 'number' => $r['floor']]);
                $room = $this->room($building, $floors[$r['floor']], $b, $r);
                $this->roomBlock($building, $room, $b, $r);
                if ($r['stay']) {
                    $this->stay($building, $room, $b, $r['stay']);
                }
            }
        }

        // Every stay is also a guest in the CRM guest list (source Google Sheet): link them, adding the ones that are new.
        $this->counts['guest_list'] = $this->guests->linkStays();

        if ($this->touched) {
            SyncLink::whereIn('id', array_unique($this->touched))->update(['last_seen_at' => $now]);
        }
        foreach (array_chunk($this->changes, 200) as $chunk) {
            SyncChange::insert($chunk);
        }
    }

    private function loadLookups(): void
    {
        foreach (SyncLink::all() as $l) {
            $this->links[$l->key] = $l;
        }
        foreach (Company::query()->orderBy('id')->get() as $c) {
            foreach (array_filter([$c->name, $c->legal_name]) as $n) {
                $this->companies[SheetSeeder::companyKey($n)] ??= $c;
            }
        }
        foreach (Status::query()->where('kind', 'room')->orderBy('id')->get() as $st) {
            $this->statuses[SheetSeeder::companyKey($st->name)] ??= $st;
        }
    }

    private function stayKey(array $b, string $number, Carbon $from): string
    {
        return 's|' . mb_strtolower($b['code']) . '|' . mb_strtolower($number) . '|' . $from->toDateString();
    }

    private function log(string $kind, array $d): void
    {
        $this->changes[] = [
            'run_id' => $this->run->id, 'occurred_at' => now(), 'kind' => $kind,
            'building' => $d['building'] ?? null, 'room' => $d['room'] ?? null, 'room_id' => $d['room_id'] ?? null,
            'stay_id' => $d['stay_id'] ?? null, 'guest' => isset($d['guest']) ? mb_substr($d['guest'], 0, 160) : null,
            'field' => $d['field'] ?? null, 'old_value' => $d['old'] ?? null, 'new_value' => $d['new'] ?? null,
            'message' => isset($d['message']) ? mb_substr($d['message'], 0, 255) : null,
            'editor_name' => $this->editor['name'] ?? null,
        ];
    }

    // ---------------------------------------------------------------- buildings, floors, rooms

    private function building(array $b): Building
    {
        return Building::query()->whereRaw('lower(code) = ?', [mb_strtolower($b['code'])])->orWhereRaw('lower(name) = ?', [mb_strtolower($b['name'])])->first()
            ?? Building::create(['name' => $b['name'], 'code' => $b['code'], 'is_active' => true, 'sort_order' => (int) Building::max('sort_order') + 1]);
    }

    private function room(Building $building, Floor $floor, array $b, array $r): Room
    {
        $room = Room::where('building_id', $building->id)->whereRaw('lower(number) = ?', [mb_strtolower($r['number'])])->first();
        if ($room) {
            return $room;
        }
        $room = Room::create([
            'building_id' => $building->id, 'floor_id' => $floor->id, 'number' => $r['number'],
            'status' => $r['blocked'] ? 'blocked' : 'active', 'block_reason' => $r['blocked'], 'default_rate' => ($r['stay']['rate'] ?? null) ?: null,
        ]);
        $this->counts['rooms']++;
        $this->log('room_added', ['building' => $b['name'], 'room' => $room->number, 'room_id' => $room->id, 'message' => "Room {$room->number} was added to {$building->name} from the sheet."]);

        return $room;
    }

    /** Blocking follows the sheet's BLOCK status, but only when the sheet itself changes it. */
    private function roomBlock(Building $building, Room $room, array $b, array $r): void
    {
        $key = 'r|' . mb_strtolower($b['code']) . '|' . mb_strtolower($r['number']);
        $link = $this->links[$key] ?? null;
        $state = ['blocked' => $r['blocked']];
        if ($r['stay'] && $room->isBlocked()) { // the sheet has a guest in a room blocked here: it is in use
            $was = $room->block_reason;
            $room->update(['status' => 'active', 'block_reason' => null]);
            $this->log('room_unblocked', ['building' => $b['name'], 'room' => $room->number, 'room_id' => $room->id, 'old' => $was, 'message' => "Room {$room->number} was unblocked: the sheet has a guest in it."]);
        }
        if (!$link) {
            $this->links[$key] = SyncLink::create(['kind' => 'room', 'key' => $key, 'room_id' => $room->id, 'last_state' => $state, 'last_seen_at' => now()]);

            return;
        }
        $this->touched[] = $link->id;
        if (($link->last_state['blocked'] ?? null) === $r['blocked']) {
            return;
        }
        $ctx = ['building' => $b['name'], 'room' => $room->number, 'room_id' => $room->id];
        if ($r['blocked']) {
            if ($room->stays()->whereIn('status', ['reserved', 'in_house'])->exists()) {
                $this->skip($ctx + ['message' => "Room {$room->number} is blocked in the sheet but a guest is still in it here; it was not blocked."]);

                return;
            }
            $room->update(['status' => 'blocked', 'block_reason' => $r['blocked']]);
            $this->log('room_blocked', $ctx + ['new' => $r['blocked'], 'message' => "Room {$room->number} was blocked: {$r['blocked']}."]);
        } elseif ($room->isBlocked()) {
            $room->update(['status' => 'active', 'block_reason' => null]);
            $this->log('room_unblocked', $ctx + ['old' => $link->last_state['blocked'] ?? null, 'message' => "Room {$room->number} was unblocked."]);
        }
        $link->update(['last_state' => $state]);
    }

    // ---------------------------------------------------------------- stays

    private function snapshot(array $s): array
    {
        $factures = array_values(array_unique(array_map('strval', $s['factures'])));
        sort($factures);

        return [
            'guest'   => $s['guest'], 'company' => $s['company'], 'pax' => (int) $s['pax'], 'rate' => round((float) $s['rate'], 2),
            'status'  => $s['status'], 'out_on' => $s['out_on']?->toDateString(),
            'resto'   => round((float) $s['resto'], 2), 'laundry' => round((float) $s['laundry'], 2), 'other' => round((float) $s['other'], 2),
            'paid'    => round((float) $s['paid'], 2), 'factures' => $factures, 'word' => $s['word'] ?? '',
        ];
    }

    private function stay(Building $building, Room $room, array $b, array $s): void
    {
        $key = $this->stayKey($b, $room->number, $s['from']);
        $snap = $this->snapshot($s);
        $names = SheetNames::people($s['guest']);   // "A & B": null when the cell holds one person
        $hash = sha1(json_encode($snap) . ($names ? '|names' : ''));   // a row with several people is read once more by this version
        $link = $this->links[$key] ?? null;
        $ctx = ['building' => $b['name'], 'room' => $room->number, 'room_id' => $room->id, 'guest' => $s['guest']];

        $stay = $link?->stay_id ? Stay::find($link->stay_id) : null;
        $restored = $link && $link->gone_at !== null;

        // nothing changed in this row since the last sync
        if ($link && $stay && !$restored && $link->row_hash === $hash) {
            $this->touched[] = $link->id;

            return;
        }

        $old = $stay ? ($link->last_state ?? null) : null; // null = compare with what the system holds
        $adopted = false;
        $moves = app(SheetMoves::class);
        if (!$stay) {
            if (PushQueue::removalPending($room->id, $s['from'])) {   // deleted here, the sheet row is about to be cleared: don't bring the guest back
                return;
            }
            $stay = Stay::where('room_id', $room->id)->whereDate('arrival_date', $s['from'])->where('status', '!=', 'cancelled')->first();
            if (!$stay) { // moved here earlier: the row may carry the day of the move as its arrival date
                $stay = Stay::where('room_id', $room->id)->whereIn('status', ['reserved', 'in_house'])->whereDate('arrival_date', '<=', $s['from'])->get()
                    ->first(fn (Stay $x) => PersonName::slug($x->guest_name) === SheetNames::key($s['guest']) && $moves->awaitsItsRow($x, $room));
            }
            if ($stay) {
                $adopted = true;
                if ($moves->awaitsItsRow($stay, $room)) {
                    $old = $moves->keepWhatTheRowDoesNotCarry($stay, $snap);
                }
            } else {
                $stay = $this->createStay($room, $s, $snap, $ctx, $b['as_of']);
                if (!$stay) {
                    return;
                }
                $this->counts['created']++;
                $this->log('created', $ctx + ['stay_id' => $stay->id, 'message' => "{$s['guest']} was added to room {$room->number} (arrived {$s['from']->format('d/m/Y')})."]);
                $this->saveLink($link, $key, $stay, $snap + ($names ? ['split' => 1] : []), $hash);

                return;
            }
        }

        $ctx['stay_id'] = $stay->id;
        $adopted && $this->log('adopted', $ctx + ['message' => "{$s['guest']} in room {$room->number} was already in the system and is now kept in step with the sheet."]);
        if ($restored) {
            $this->counts['restored']++;
            $this->log('restored', $ctx + ['message' => "The row of {$s['guest']} came back in the sheet."]);
            SyncWarning::open()->where('stay_id', $stay->id)->update(['resolved_at' => now(), 'resolution' => 'restored']);
        }

        $this->applyFields($stay, $room, $s, $snap, $old, $ctx, $b['as_of']);
        $this->saveLink($link, $key, $stay, $snap + ($names ? ['split' => 1] : []), $hash);   // 'split': this row's people were read, staff edits are theirs from now on
    }

    private function createStay(Room $room, array $s, array $snap, array $ctx, Carbon $asOf): ?Stay
    {
        try {
            $this->stays->assertRoomFree($room, $s['from'], $s['status'] === 'checked_out' ? $s['out_on']->copy()->addDay() : null);
        } catch (ValidationException $e) {
            $this->skip($ctx + ['message' => "{$s['guest']} could not be added to room {$room->number}: " . collect($e->errors())->flatten()->first()]);

            return null;
        }
        $company = $this->company($s['company'], $ctx);
        $names = SheetNames::people($s['guest']);
        $main = $names['main'] ?? PersonName::parse($s['guest']);
        $stay = Stay::create([
            'room_id' => $room->id, 'company_id' => $company?->id, 'guest_initials' => $main['initials'] ?: null, 'guest_name' => $main['name'], 'pax' => max((int) $s['pax'], $names ? 1 + count($names['others']) : 0),
            'arrival_date' => $s['from'], 'planned_departure' => null, 'checked_out_on' => $s['out_on'], 'status' => $s['status'],
            'status_id' => $this->statusId($s), 'rate' => $s['rate'],
        ]);
        $this->money($stay, $snap, null, $asOf);
        $names && $this->addPeople($stay, $names['others']);

        return $stay;
    }

    private function saveLink(?SyncLink $link, string $key, Stay $stay, array $snap, string $hash): void
    {
        $data = ['stay_id' => $stay->id, 'room_id' => $stay->room_id, 'last_state' => $snap, 'row_hash' => $hash, 'last_seen_at' => now(), 'gone_at' => null];
        if ($link) {
            $link->update($data);
        } else {
            $this->links[$key] = $link = SyncLink::create($data + ['kind' => 'stay', 'key' => $key]);
        }
        $this->touched[] = $link->id;
    }

    /** Put the sheet's changed values on an existing stay. */
    private function applyFields(Stay $stay, Room $room, array $s, array $snap, ?array $old, array $ctx, Carbon $asOf): void
    {
        $changed = fn (string $f) => $old === null || ($old[$f] ?? null) != $snap[$f];
        $update = [];
        $note = function (string $field, $from, $to) use ($ctx) {
            $this->counts['updated']++;
            $this->log('updated', $ctx + ['field' => $field, 'old' => (string) $from, 'new' => (string) $to, 'message' => "{$field}: {$from} → {$to}"]);
        };

        // "A & B": the first person is the main guest, the others are people in the room. Read when the cell changed in the sheet, and once for
        // a row seen before this existed (a stay already stored with the combined name is split then, and never again), so what staff
        // correct here is not put back every time the sheet is read.
        $names = SheetNames::people($s['guest']);
        $firstRead = $names !== null && ($old === null || empty($old['split']));
        $cell = $names ? [$names['main'], ...$names['others']] : [PersonName::parse($snap['guest'])];
        $peopleAdded = [];
        $before = $stay->displayName();
        // names are compared without initials and case ("Mr. NWANZIA Moses" = "Nwanzia Moses"); a real change is stored in the standard form
        if ($changed('guest') || $firstRead) {
            $inCell = collect($cell)->contains(fn ($p) => PersonName::slug($p['name']) === PersonName::slug($stay->guest_name));   // swapped places in the cell: nobody is renamed
            if (!$inCell) {
                $p = $cell[0];
                $note('guest', $before, PersonName::display($p['initials'], $p['name']));
                $update['guest_name'] = $p['name'];
                $update['guest_initials'] = $p['initials'] ?: null;
                if (SheetNames::split($stay->guest_name) || SheetNames::split($before)) {   // was linked to a guest-list entry called "A & B"
                    $update['guest_id'] = null;
                }
            }
        }
        $want = max($snap['pax'], $names ? count($cell) : 1);   // the sheet's number is never below the people it names
        if (($changed('pax') || $firstRead) && (int) $stay->pax !== $want) {
            $note('pax', $stay->pax, $want);
            $update['pax'] = $want;
        }
        if ($changed('rate') && round((float) $stay->rate, 2) !== $snap['rate']) {
            $note('rate', number_format((float) $stay->rate, 2, '.', ''), number_format($snap['rate'], 2, '.', ''));
            $update['rate'] = $snap['rate'];
        }
        if ($changed('company')) {
            $company = $this->company($snap['company'], $ctx);
            if (($company?->id) !== $stay->company_id) {
                $note('company', $stay->company->name ?? 'Individual', $company?->name ?? 'Individual');
                $update['company_id'] = $company?->id;
            }
        }
        $update && $stay->update($update);
        if ($changed('guest') || $firstRead) {
            foreach ($this->addPeople($stay, $cell, $update['guest_name'] ?? $stay->guest_name) as $name) {
                $note('people', '–', $name);
            }
        }

        // in the house / checked out
        if ($changed('status') || $changed('out_on') || $changed('word')) {
            if ($snap['status'] === 'checked_out') {
                $on = $s['out_on'];
                if ($stay->status !== 'checked_out') {
                    $this->stays->checkOut($stay, $on);
                    $this->counts['checked_out']++;
                    $this->log('checked_out', $ctx + ['new' => $on->toDateString(), 'message' => "{$stay->guest_name} was checked out on {$on->format('d/m/Y')} (room {$room->number})."]);
                } elseif (!$stay->checked_out_on || !$stay->checked_out_on->isSameDay($on)) {
                    $note('left on', $stay->checked_out_on?->format('d/m/Y') ?? '–', $on->format('d/m/Y'));
                    $stay->update(['checked_out_on' => $on]);
                }
            } else {
                if ($stay->status === 'reserved') {
                    $this->stays->checkIn($stay);
                    $note('status', 'Reserved', 'In house');
                } elseif ($stay->status === 'checked_out' && $old !== null && ($old['status'] ?? null) === 'checked_out') {
                    try { // the sheet put the guest back in the room
                        $this->stays->reopen($stay);
                        $this->log('reopened', $ctx + ['message' => "{$stay->guest_name} is back in room {$room->number} according to the sheet."]);
                    } catch (ValidationException $e) {
                        $this->skip($ctx + ['message' => "{$stay->guest_name} is in the room again in the sheet but it could not be reopened: " . collect($e->errors())->flatten()->first()]);
                    }
                }
                if ($stay->status === 'in_house' && $changed('word')) {
                    $id = $this->statusId($s);
                    if ($id !== ($stay->status_id ? (int) $stay->status_id : null)) {
                        $from = Status::byId($stay->status_id ? (int) $stay->status_id : null);
                        $to = Status::byId($id);
                        $stay->update(['status_id' => $id]);
                        // switching from "worked out by the system" to the default label is not worth a history line
                        if ($from || ($to && !$to->is_default)) {
                            $note('room status', $from?->name ?? 'automatic', $to?->name ?? 'automatic');
                        }
                    }
                }
            }
        }

        $this->money($stay, $snap, $old, $asOf, $ctx);
    }

    // ---------------------------------------------------------------- money lines owned by the sheet

    private function money(Stay $stay, array $snap, ?array $old, Carbon $asOf, ?array $ctx = null): void
    {
        $changed = fn (string $f) => $old === null || ($old[$f] ?? null) != $snap[$f];
        $log = $ctx !== null; // a new guest is one 'created' entry, not one per amount
        $ctx ??= [];
        foreach (['resto', 'laundry', 'other'] as $kind) {
            if (!$changed($kind)) {
                continue;
            }
            if (($diff = $this->charge($stay, $kind, $snap[$kind], $asOf)) && $log) {
                $this->counts['updated']++;
                $this->log('updated', $ctx + ['field' => $kind, 'old' => number_format($diff[0], 2, '.', ''), 'new' => number_format($diff[1], 2, '.', ''), 'message' => ucfirst($kind) . ": {$diff[0]} → {$diff[1]}"]);
            }
        }
        if ($changed('paid') && ($diff = $this->payment($stay, $snap['paid'], $asOf)) && $log) {
            $this->counts['updated']++;
            $this->log('updated', $ctx + ['field' => 'paid', 'old' => number_format($diff[0], 2, '.', ''), 'new' => number_format($diff[1], 2, '.', ''), 'message' => "Paid: {$diff[0]} → {$diff[1]}"]);
        }
        if ($changed('factures') && ($diff = $this->factures($stay, $snap['factures'])) && $log) {
            $this->counts['updated']++;
            $this->log('updated', $ctx + ['field' => 'factures', 'old' => $diff[0], 'new' => $diff[1], 'message' => "Factures: " . ($diff[0] ?: '–') . ' → ' . ($diff[1] ?: '–')]);
        }
    }

    /** @return array{0: float, 1: float}|null */
    private function charge(Stay $stay, string $kind, float $new, Carbon $asOf): ?array
    {
        $line = Charge::where('stay_id', $stay->id)->where('kind', $kind)->where('from_sheet', true)->first()
            ?? Charge::where('stay_id', $stay->id)->where('kind', $kind)->where('from_sheet', false)->where('description', 'From the Excel sheet')->first(); // loaded earlier by the Excel loader
        $had = $line ? (float) $line->amount : 0.0;
        if (abs($had - $new) < 0.005) {
            $line && !$line->from_sheet && $line->update(['from_sheet' => true]);

            return null;
        }
        if ($new <= 0) {
            // A charge that is on an invoice stays (at 0): filled in again it is the same charge, not a new one to bill twice.
            if ($line) {
                $billed = app(\App\Services\StayBilling::class)->billed($stay->load('invoices'))['charges'][$line->id] ?? 0;
                $billed > 0 ? $line->update(['amount' => 0, 'from_sheet' => true]) : $line->delete();
            }
        } elseif ($line) {
            $line->update(['amount' => $new, 'from_sheet' => true]);
        } else {
            Charge::create(['from_sheet' => true, 'stay_id' => $stay->id, 'kind' => $kind, 'amount' => $new, 'charged_on' => $asOf, 'description' => 'From the Google Sheet']);
        }

        return [$had, $new];
    }

    /** @return array{0: float, 1: float}|null */
    private function payment(Stay $stay, float $new, Carbon $asOf): ?array
    {
        $alloc = PaymentAllocation::where('stay_id', $stay->id)->whereHas('payment', fn ($q) => $q->where('from_sheet', true))->with('payment')->first()
            ?? PaymentAllocation::where('stay_id', $stay->id)->whereHas('payment', fn ($q) => $q->where('from_sheet', false)->where('reference', 'Excel sheet'))->with('payment')->first();
        $had = $alloc ? (float) $alloc->amount : 0.0;
        if (abs($had - $new) < 0.005) {
            $alloc && !$alloc->payment->from_sheet && $alloc->payment->update(['from_sheet' => true]);

            return null;
        }
        if ($new <= 0) {
            $payment = $alloc?->payment;
            $alloc?->delete();
            $payment && !$payment->allocations()->exists() && $payment->delete();
        } elseif ($alloc) {
            $alloc->update(['amount' => $new]);
            $alloc->payment->update(['amount' => $new, 'from_sheet' => true]);
        } else {
            $pay = Payment::create(['from_sheet' => true, 'amount' => $new, 'paid_on' => $asOf, 'method' => 'other', 'reference' => 'Google Sheet']);
            PaymentAllocation::create(['payment_id' => $pay->id, 'stay_id' => $stay->id, 'amount' => $new]);
        }

        return [$had, $new];
    }

    /** @return array{0: string, 1: string}|null */
    private function factures(Stay $stay, array $numbers): ?array
    {
        $rows = Facture::where('stay_id', $stay->id)->get();
        $mine = $rows->filter(fn ($f) => $f->from_sheet);
        $had = $mine->pluck('number')->map('strval')->sort()->values()->all();
        $all = $rows->pluck('number')->map('strval')->all();
        $dropped = array_diff($had, $numbers);
        $added = array_diff($numbers, $all);
        if (!$dropped && !$added) {
            $rows->each(fn ($f) => !$f->from_sheet && in_array((string) $f->number, $numbers, true) && $f->update(['from_sheet' => true])); // loaded earlier by the Excel loader

            return null;
        }
        foreach ($mine as $f) {
            in_array((string) $f->number, $dropped, true) && $f->delete();
        }
        foreach ($added as $n) {
            Facture::create(['from_sheet' => true, 'stay_id' => $stay->id, 'number' => $n]);
        }

        return [implode(' ', $had), implode(' ', array_values(array_unique(array_merge(array_diff($had, $dropped), $added))))];
    }

    /**
     * The others of a cell become people in the room: never twice, and never the main guest's own name. Each is also an entry of the guest
     * list (one per name, source Google Sheet). Returns the names added, as written ("Mrs Simakala Mutombo").
     *
     * @param array<int, array{initials: string, name: string}> $people
     * @return array<int, string>
     */
    private function addPeople(Stay $stay, array $people, ?string $main = null): array
    {
        $have = collect([$main ?? $stay->guest_name])->merge($stay->people()->pluck('name'))->map(fn ($n) => PersonName::slug($n))->all();
        $added = [];
        foreach ($people as $p) {
            $slug = PersonName::slug($p['name']);
            if ($slug === '' || in_array($slug, $have, true)) {
                continue;
            }
            $display = PersonName::display($p['initials'], $p['name']);
            $stay->people()->create(['guest_id' => $this->guests->ensure($display)?->id, 'initials' => $p['initials'] ?: null, 'name' => $p['name']]);
            $have[] = $slug;
            $added[] = $display;
        }

        return $added;
    }

    // ---------------------------------------------------------------- companies and statuses

    private function company(?string $name, array $ctx): ?Company
    {
        if (!$name) {
            return null;
        }
        $key = SheetSeeder::companyKey($name);
        if (!isset($this->companies[$key])) {
            $this->companies[$key] = Company::create(['name' => $name, 'invoice_type' => 'individual', 'is_active' => true]);
            $this->log('company_added', array_diff_key($ctx, ['stay_id' => 1]) + ['new' => $name, 'message' => "Company {$name} was added."]);
        }

        return $this->companies[$key];
    }

    /**
     * The sheet's ROOMS STATUS word is mirrored: CHECKIN, CONTINUE, OVERDUE, NOT ARRIVED or a custom word becomes the label of the stay
     * (a word with no status of that name creates one, once). Blank, EMPTY, BLOCK and CHECKOUT leave the label to the system.
     */
    private function statusId(array $s): ?int
    {
        $word = $s['word'] ?? '';
        if ($word === '' || $s['status'] !== 'in_house') {
            return null;
        }
        $k = SheetSeeder::companyKey($word);
        if (in_array($k, ['empty', 'block', 'checkout'], true)) {
            return null;
        }
        if (!isset($this->statuses[$k])) {
            $this->statuses[$k] = Status::create(['kind' => 'room', 'key' => null, 'name' => $word, 'color' => '#6B7280', 'is_default' => false, 'is_active' => true, 'sort_order' => (int) Status::max('sort_order') + 1]);
            Status::flush();
        }

        return $this->statuses[$k]->id;
    }

    // ---------------------------------------------------------------- rows that left the sheet

    /**
     * A guest whose arrival date was corrected in the sheet is the same stay, not a removal plus a new guest:
     * same room, same name, one missing row and one new row.
     *
     * @return array<string, SyncLink> the links that really are missing
     */
    private function rekey(array $missing, array $desired): array
    {
        foreach ($missing as $key => $link) {
            $stay = $link->stay_id ? Stay::with('room')->find($link->stay_id) : null;
            if (!$stay || !in_array($stay->status, ['reserved', 'in_house'], true)) {
                continue;
            }
            foreach ($desired as $newKey => [$b, $r]) {
                if (isset($this->links[$newKey]) || SheetNames::key($r['stay']['guest']) !== PersonName::slug($stay->guest_name)) {
                    continue;
                }
                $room = Room::query()->where('id', $stay->room_id)->whereRaw('lower(number) = ?', [mb_strtolower($r['number'])])->first();
                if (!$room) {
                    continue;
                }
                try {
                    $this->stays->assertRoomFree($room, $r['stay']['from'], null, $stay->id);
                } catch (ValidationException) {
                    continue;
                }
                // Same arrival date = the row was moved to the room the guest was moved to here (Move to another room): only the key changes.
                // A moved guest's row may carry the day of the move; correcting it must not shorten the whole stay.
                $rowWasTheArrival = Str::afterLast($key, '|') === $stay->arrival_date->toDateString();
                if ($rowWasTheArrival && !$stay->arrival_date->isSameDay($r['stay']['from'])) {
                    $oldDate = $stay->arrival_date->format('d/m/Y');
                    $stay->update(['arrival_date' => $r['stay']['from']]);
                    $this->counts['updated']++;
                    $this->log('updated', ['building' => $b['name'], 'room' => $room->number, 'room_id' => $room->id, 'stay_id' => $stay->id, 'guest' => $stay->guest_name, 'field' => 'arrival', 'old' => $oldDate, 'new' => $r['stay']['from']->format('d/m/Y'), 'message' => "Arrival: {$oldDate} → {$r['stay']['from']->format('d/m/Y')}"]);
                }
                unset($this->links[$key]);
                $link->update(['key' => $newKey]);
                $this->links[$newKey] = $link;
                unset($missing[$key]);
                break;
            }
        }

        return $missing;
    }

    private function gone(SyncLink $link, Carbon $now): void
    {
        $stay = $link->stay_id ? Stay::with('room.building')->find($link->stay_id) : null;
        $link->update(['gone_at' => $now]);
        if (!$stay || $stay->status === 'cancelled') {
            return;
        }
        $ctx = ['building' => $stay->room->building->name, 'room' => $stay->room->number, 'room_id' => $stay->room_id, 'stay_id' => $stay->id, 'guest' => $stay->guest_name];

        if ($stay->status === 'checked_out') {
            $this->counts['removed_ok']++;
            $this->log('removed_ok', $ctx + ['message' => "{$stay->guest_name}'s row left the sheet after check-out; room {$stay->room->number} is empty."]);

            return;
        }
        $last = $link->last_state ?? [];
        if (($last['status'] ?? null) === 'checked_out') { // the sheet had them checked out
            $on = !empty($last['out_on']) ? Carbon::parse($last['out_on']) : today();
            $this->stays->checkOut($stay, $on);
            $this->counts['removed_ok']++;
            $this->counts['checked_out']++;
            $this->log('checked_out', $ctx + ['new' => $on->toDateString(), 'message' => "{$stay->guest_name} was checked out on {$on->format('d/m/Y')}: the sheet had them checked out before the row was removed."]);
            $this->log('removed_ok', $ctx + ['message' => "{$stay->guest_name}'s row left the sheet after check-out; room {$stay->room->number} is empty."]);

            return;
        }

        $this->counts['removed_flagged']++;
        $text = "{$stay->guest_name} (room {$stay->room->number}): the row was removed from the Google Sheet without check-out information.";
        $this->log('removed_flagged', $ctx + ['message' => $text . ' The guest was left in the room here.']);
        if (!SyncWarning::open()->where('stay_id', $stay->id)->exists()) {
            SyncWarning::create(['stay_id' => $stay->id, 'kind' => 'removed_without_checkout', 'message' => $text, 'raised_at' => $now, 'editor_name' => $this->editor['name'] ?? null, 'edited_at' => $this->editorTime()]);
        }
    }

    /** Not applied: shown in the history once, not again while the same thing keeps being refused. */
    private function skip(array $d): void
    {
        $last = SyncChange::where('kind', 'skipped')->when($d['room_id'] ?? null, fn ($q, $id) => $q->where('room_id', $id))->orderByDesc('id')->first();
        if ($last && $last->message === ($d['message'] ?? null) && $last->occurred_at->gt(now()->subDay())) {
            return;
        }
        $this->counts['skipped']++;
        $this->log('skipped', $d);
    }
}
