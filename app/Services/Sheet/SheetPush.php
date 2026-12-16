<?php

namespace App\Services\Sheet;

use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\PushItem;
use App\Models\Sheet\Stay;
use App\Support\PersonName;
use App\Support\SheetNames;
use App\Models\Sheet\Status;
use App\Models\Sheet\SyncChange;
use App\Models\Sheet\SyncLink;
use App\Models\Sheet\SyncRun;
use App\Services\HistoryRecorder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The system → Google Sheet side of the sync. See docs/superpowers/specs/2026-12-15-google-sheet-push-design.md.
 *
 * The outbox (PushQueue) says which fields of which guests staff changed; this reads the real tab, works out the cells to change,
 * and writes them in one request. The tab is the building's tab by name, the row is found by room number and checked against the
 * guest the sheet held at the last pull, and a cell is only written when the sheet still holds what it held at that pull (the sheet
 * wins). Formula cells (days, total, due, status) are never overwritten. In Preview mode nothing is written: the history shows what
 * would be.
 */
class SheetPush
{
    /** Columns of the sheet that can be switched on / off (setting sheet_push_columns). */
    public const COLUMNS = [
        'name' => 'Guest name', 'pax' => 'Pax', 'company' => 'Company', 'arrival' => 'Date from', 'departure' => 'Date to (check-out)',
        'rate' => 'Rent', 'resto' => 'Resto', 'laundry' => 'Laundry', 'other' => 'Other', 'paid' => 'Payment', 'status' => 'Rooms status',
    ];
    /** The words the sheet's ROOMS STATUS dropdown accepts that the system may set. */
    public const WORDS = ['CHECKIN', 'CHECKOUT', 'CONTINUE', 'RESERVED', 'EXPECTED CHECK-OUT'];
    public const EXPIRE_DAYS = 3;
    public const MAX_ATTEMPTS = 5;

    /** What the sheet calls each field, for the history. */
    private const LABELS = [
        'B' => 'Guest', 'D' => 'Pax', 'E' => 'Company', 'F' => 'Date from', 'G' => 'Date to', 'H' => 'Rent', 'I' => 'Days', 'J' => 'Total',
        'K' => 'Resto', 'L' => 'Laundry', 'M' => 'Other', 'N' => 'Payment', 'O' => 'Amount due', 'P' => 'Status', 'Q' => 'Rooms status',
    ];

    private array $cells = [];
    private array $entries = [];
    private array $notes = [];
    private array $after = [];
    private array $done = [];
    private array $counts = [];
    private array $tabs = [];
    private ?array $tabList = null;
    private bool $tabsFresh = false;
    private bool $single = false;   // one guest sent by hand (sendStay): reasons are never hidden as repeats
    private ?SyncRun $run = null;

    public function __construct(private GoogleSheetsApi $api, private WorkbookParser $parser)
    {
    }

    // ---------------------------------------------------------------- settings

    /** @return string[] */
    public static function enabledColumns(): array
    {
        $saved = json_decode((string) Setting::get('sheet_push_columns', ''), true);

        return is_array($saved) ? array_values(array_intersect($saved, array_keys(self::COLUMNS))) : array_keys(self::COLUMNS);
    }

    /** A sheet is chosen and the key file is in place. */
    public static function ready(): bool
    {
        return GoogleSheetFetcher::enabled() && Setting::get('sheet_google_id', '') !== '' && app(GoogleSheetFetcher::class)->configured();
    }

    // ---------------------------------------------------------------- run

    /**
     * Send what is waiting in the outbox. Returns null when there was nothing to do (no run is recorded for that).
     *
     * @throws SyncException when a manual run cannot start
     */
    public function run(string $trigger, ?int $userId = null, bool $takeOver = false): ?SyncRun
    {
        if (!GoogleSheetFetcher::enabled()) {
            if ($trigger === 'schedule') {
                return null;
            }
            throw new SyncException(GoogleSheetFetcher::DISABLED);
        }
        $takeOver && SheetSync::takeOver();   // Send now: end a stuck run first
        $mode = PushQueue::mode();
        if ($mode === 'off') {
            return null;
        }
        if ($trigger === 'schedule') {
            $wait = (string) Setting::get('sheet_push_retry_after', '');
            if (!self::ready() || ($wait !== '' && now()->lt(Carbon::parse($wait)))) {
                return null;
            }
        }
        if (!PushItem::pending()->exists()) {
            return null;
        }
        $lock = Cache::lock('sheet-sync', 900);   // the same lock as the pull: they never interleave
        if (!$lock->get()) {
            if ($trigger === 'schedule') {
                return null;
            }
            throw new SyncException('Another sync is running. Try again in a minute.');
        }
        try {
            return $this->process($trigger, $userId, $mode);
        } finally {
            $lock->release();
        }
    }

    /**
     * "Send" on a row of the Daily Sheet: write ONE guest's whole row to the Google Sheet now and replace what the sheet holds for that
     * room. Unlike the outbox it does not wait for a change and skips the "the sheet wins" and "the row must be empty" checks, because a
     * person asked for exactly this. It still never overwrites the sheet's own formulas (days, total, amount due, status), a BLOCKed
     * room, or a column that is switched off. In Preview mode it only lists what would be written.
     *
     * @throws SyncException when it cannot start
     */
    public function sendStay(Stay $stay, ?int $userId = null): SyncRun
    {
        if (!GoogleSheetFetcher::enabled()) {
            throw new SyncException(GoogleSheetFetcher::DISABLED);
        }
        $mode = PushQueue::mode();
        if ($mode === 'off') {
            throw new SyncException('Sending to the Google Sheet is switched off. Switch it on under Client Sheet → Excel data → Send changes to the Google Sheet.');
        }
        if (!self::ready()) {
            throw new SyncException('Choose the Google Sheet and set up the service account key first (Client Sheet → Excel data).');
        }
        if ($stay->status === 'cancelled') {
            throw new SyncException('A cancelled stay is not in the sheet, so there is nothing to send.');
        }
        $lock = Cache::lock('sheet-sync', 900);   // the same lock as the pull and the outbox; a running sync is not cut short for one row
        if (!$lock->get()) {
            throw new SyncException('Another sync is running. Try again in a minute.');
        }
        try {
            return $this->process('manual', $userId, $mode, $stay);
        } finally {
            $lock->release();
        }
    }

    private function process(string $trigger, ?int $userId, string $mode, ?Stay $only = null): SyncRun
    {
        $this->cells = $this->entries = $this->notes = $this->after = $this->done = $this->tabs = [];
        $this->single = $only !== null;
        $this->tabList = null;
        $this->tabsFresh = false;
        $this->counts = ['pushed' => 0, 'previewed' => 0, 'skipped' => 0, 'guests' => 0];
        HistoryRecorder::$paused = true;
        PushQueue::$paused = true;
        $run = $this->run = SyncRun::create(['trigger' => $trigger, 'direction' => 'push', 'user_id' => $userId, 'status' => 'running', 'started_at' => now()]);
        $items = collect();

        try {
            $id = GoogleSheetFetcher::sheetId(Setting::get('sheet_google_id', ''));
            if (!$id) {
                throw new SyncException('No Google Sheet has been chosen yet.');
            }
            if ($only) {
                // the whole row is sent, so whatever was waiting for this guest is covered by it
                $this->done = PushItem::pending()->where('stay_id', $only->id)->pluck('id')->all();
                $this->forceStay($only, $id, $userId);
            } else {
                $items = PushItem::pending()->orderBy('id')->get();
                $fresh = $items->filter(fn ($i) => $i->queued_at->gt(now()->subDays(self::EXPIRE_DAYS)));
                foreach ($items->diffKeys($fresh) as $old) {
                    $this->done[] = $old->id;
                    $this->notes[] = ['stay_id' => $old->stay_id, 'message' => 'A change waited more than ' . self::EXPIRE_DAYS . ' days to be sent (the Google Sheet could not be updated), so it was dropped.', 'user_id' => $old->user_id, 'user_name' => $old->user_name, 'field' => $old->field];
                }
                foreach ($fresh->groupBy('stay_id') as $stayId => $group) {
                    $this->planStay((int) $stayId, $group, $id);
                }
            }

            if ($mode === 'on' && $this->cells) {
                $this->api->write($id, array_values($this->cells));
            }
            DB::transaction(function () use ($mode, $run) {
                if ($mode === 'on') {
                    foreach ($this->after as $fn) {
                        $fn();
                    }
                }
                $this->flush($mode);
                PushItem::whereIn('id', $this->done)->update(['processed_at' => now()]);
                PushItem::whereNotNull('processed_at')->where('processed_at', '<', now()->subDays(14))->delete();
            });
            $mode === 'on' && $this->cells && $this->rememberWrite($id);

            $message = $this->summary($mode);
            $only && ($message = $only->displayName() . ' · room ' . $only->room->number . ' — ' . $message);
            $run->update(['status' => 'ok', 'finished_at' => now(), 'counts' => $this->counts, 'message' => $message]);
            Setting::set('sheet_push_error', '', 'sheet');
            Setting::set('sheet_push_last_at', now()->toDateTimeString(), 'sheet');
            Setting::set('sheet_push_retry_after', '', 'sheet');
        } catch (Throwable $e) {
            $message = $e instanceof SyncException ? $e->getMessage() : 'Sending to the sheet failed: ' . mb_substr($e->getMessage(), 0, 200);
            $e instanceof SyncException || Log::warning('Sheet push failed', ['exception' => $e]);
            $run->update(['status' => 'failed', 'finished_at' => now(), 'counts' => $this->counts, 'message' => $message]);
            Setting::set('sheet_push_error', $message, 'sheet');
            ($e instanceof SyncException && $e->transient) || Setting::set('sheet_push_retry_after', now()->addSeconds(60)->toDateTimeString(), 'sheet');
            $this->giveUp($items, $message);
            $this->dedupe($run);
        } finally {
            HistoryRecorder::$paused = false;
            PushQueue::$paused = false;
        }

        return $this->run?->fresh() ?? $run;
    }

    /** A failed run leaves the changes waiting; after several failures they are dropped with a history line. */
    private function giveUp(Collection $items, string $message): void
    {
        foreach ($items as $i) {
            $attempts = $i->attempts + 1;
            if ($attempts >= self::MAX_ATTEMPTS) {
                $i->update(['attempts' => $attempts, 'last_error' => mb_substr($message, 0, 255), 'processed_at' => now()]);
                $this->insert([['kind' => 'push_failed', 'stay_id' => $i->stay_id, 'field' => $i->field, 'message' => 'Could not be sent after ' . self::MAX_ATTEMPTS . ' tries: ' . $message, 'user_id' => $i->user_id, 'user_name' => $i->user_name]]);
            } else {
                $i->update(['attempts' => $attempts, 'last_error' => mb_substr($message, 0, 255)]);
            }
        }
    }

    private function dedupe(SyncRun $run): void
    {
        $prev = SyncRun::query()->where('id', '<', $run->id)->where('direction', 'push')->orderByDesc('id')->first();
        if ($prev && $prev->status === 'failed' && $prev->message === $run->message && !$run->changes()->exists()) {
            $counts = $prev->counts ?? [];
            $counts['repeats'] = ($counts['repeats'] ?? 0) + 1;
            $prev->update(['counts' => $counts, 'finished_at' => now()]);
            $run->delete();
            $this->run = $prev;
        }
    }

    private function summary(string $mode): string
    {
        $c = $this->counts;
        $parts = array_filter([
            $c['pushed'] ? "{$c['pushed']} cell(s) updated in the sheet for {$c['guests']} guest(s)" : null,
            $c['previewed'] ? "Preview: {$c['previewed']} cell(s) would be updated for {$c['guests']} guest(s)" : null,
            $c['skipped'] ? "{$c['skipped']} not sent" : null,
        ]);

        return $parts ? implode(' · ', $parts) : ($mode === 'preview' ? 'Preview: the sheet already had these values.' : 'The sheet already had these values.');
    }

    /** Remember Google's modified time after our write, so the next pull names this edit "This system" instead of the service account. */
    private function rememberWrite(string $sheetId): void
    {
        try {
            $e = app(GoogleSheetFetcher::class)->lastEditor($sheetId);
            $e && !empty($e['at']) && Setting::set('sheet_pushed_modified_at', (string) $e['at'], 'sheet');
        } catch (Throwable) {
        }
    }

    // ---------------------------------------------------------------- test sending

    /**
     * "Test sending": can the account reach the Sheets API, does every building have its tab, can the account edit. Writes nothing.
     *
     * @return array{ok: bool, steps: array<int, array{ok: bool, label: string, detail: string}>}
     */
    public function check(): array
    {
        $steps = [];
        $step = function (bool $ok, string $label, string $detail = '') use (&$steps) {
            $steps[] = ['ok' => $ok, 'label' => $label, 'detail' => $detail];

            return $ok;
        };
        $done = function () use (&$steps) {   // by reference: an arrow function would copy the (still empty) list
            return ['ok' => collect($steps)->every(fn ($s) => $s['ok']), 'steps' => $steps];
        };
        $google = app(GoogleSheetFetcher::class);

        if (!GoogleSheetFetcher::enabled()) {
            $step(false, 'Google Sheet sync', GoogleSheetFetcher::DISABLED);

            return $done();
        }
        if ($problem = $google->keyProblem()) {
            $step(false, 'Service account key', $problem);

            return $done();
        }
        $id = GoogleSheetFetcher::sheetId(Setting::get('sheet_google_id', ''));
        if (!$id) {
            $step(false, 'Google Sheet address', 'No Google Sheet has been chosen yet (see the card above).');

            return $done();
        }
        try {
            $tabs = $this->api->tabs($id, true);
        } catch (SyncException $e) {
            $step(false, 'Reach the sheet through the Google Sheets API', $e->getMessage());

            return $done();
        }
        $step(true, 'Reached the sheet through the Google Sheets API', count($tabs) . ' ' . (count($tabs) === 1 ? 'tab' : 'tabs') . ': ' . implode(', ', array_column($tabs, 'title')));

        $this->tabList = $tabs;
        $this->tabsFresh = true;
        $this->tabs = [];
        foreach (Building::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get() as $b) {
            try {
                $tab = $this->tab($id, $b);
            } catch (SyncException $e) {
                $step(false, "Read tab for {$b->name}", $e->getMessage());
                continue;
            }
            if (!$tab) {
                $step(false, "Building {$b->name}", "No tab called “{$b->code}” in the Google Sheet. Rename the tab or the building's code so they match.");
                continue;
            }
            $rooms = $b->rooms()->get();
            $found = $rooms->filter(fn ($room) => $tab->findRoom($room->number) !== null)->count();
            $step($found === $rooms->count(), "Building {$b->name} → tab “{$tab->title}”", "{$found} of {$rooms->count()} rooms found on that tab" . ($found < $rooms->count() ? ' (the rest cannot be written to)' : ''));
        }
        $edit = $this->api->canEdit($id);
        $email = $google->serviceEmail() ?: 'the service account';
        $edit === null
            ? $step(true, 'Permission to edit', 'Google did not say. If sending fails, make sure ' . $email . ' is an Editor of the sheet.')
            : $step($edit, $edit ? 'The service account can edit the sheet' : 'The service account can only view the sheet', $edit ? '' : "Share the sheet with {$email} as Editor, then test again.");

        return $done();
    }

    // ---------------------------------------------------------------- tabs

    private function tab(string $sheetId, Building $b): ?SheetTab
    {
        $names = array_values(array_unique(array_filter([trim((string) $b->code), trim((string) $b->name)])));
        $key = mb_strtolower($names[0] ?? '');
        if (array_key_exists($key, $this->tabs)) {
            return $this->tabs[$key] ?: null;
        }
        $find = fn (array $list) => collect($list)->first(fn ($t) => in_array(mb_strtolower(trim($t['title'])), array_map('mb_strtolower', $names), true));
        $this->tabList ??= $this->api->tabs($sheetId);
        $hit = $find($this->tabList);
        if (!$hit && !$this->tabsFresh) {   // a tab may have been added or renamed since we last asked
            $this->tabsFresh = true;
            $this->tabList = $this->api->tabs($sheetId, true);
            $hit = $find($this->tabList);
        }

        return ($this->tabs[$key] = $hit ? new SheetTab($hit['title'], $hit['id'], $this->api->read($sheetId, $hit['title']), $this->parser) : false) ?: null;
    }

    // ---------------------------------------------------------------- planning

    private function planStay(int $stayId, Collection $items, string $sheetId): void
    {
        $this->done = array_merge($this->done, $items->pluck('id')->all());
        $stay = Stay::with(['room.building', 'company', 'charges', 'allocations.payment'])->find($stayId);
        if (!$stay && ($rm = $items->firstWhere('field', 'remove'))) {
            $this->removeRow($stayId, $rm, $items, $sheetId);

            return;
        }
        if (!$stay) {
            $this->note(['stay_id' => $stayId, 'message' => 'The guest was removed here before the change was sent.'], $items);

            return;
        }
        if ($stay->status === 'cancelled') {
            return;
        }
        $room = $stay->room;
        $b = $room->building;
        $ctx = ['building' => $b->name, 'room' => $room->number, 'room_id' => $room->id, 'stay_id' => $stay->id, 'guest' => $stay->guest_name];

        $tab = $this->tab($sheetId, $b);
        if (!$tab) {
            $this->note($ctx + ['message' => "There is no tab called “{$b->code}” in the Google Sheet, so nothing was sent for room {$room->number}."], $items);

            return;
        }
        $row = $tab->findRoom($room->number);
        if ($row === null) {
            $this->note($ctx + ['message' => "Room {$room->number} was not found on tab “{$tab->title}” of the Google Sheet."], $items);

            return;
        }
        $r = new PushRow($stay, $tab, $row, $ctx, $items, self::enabledColumns());
        $link = SyncLink::where('kind', 'stay')->where('stay_id', $stay->id)->orderByDesc('id')->first();

        if ($link && $link->gone_at) {
            $this->note($ctx + ['message' => "{$stay->guest_name}'s row is no longer in the sheet, so nothing was sent."], $items);

            return;
        }
        $link ? $this->existingRow($r, $link) : $this->newRow($r);
    }

    // ---- a guest that was deleted here

    /** Clear the row of a guest deleted in the system, when the sheet still shows that same guest. Formula cells are left alone. */
    private function removeRow(int $stayId, PushItem $rm, Collection $items, string $sheetId): void
    {
        $snap = json_decode((string) $rm->old_value, true) ?: [];
        $guest = (string) ($snap['guest'] ?? '');
        $room = \App\Models\Sheet\Room::with('building')->find((int) ($snap['room_id'] ?? 0));
        if (!$room || empty($snap['arrival'])) {
            $this->note(['stay_id' => $stayId, 'guest' => $guest, 'message' => "{$guest} was deleted here, but the room is gone too, so the sheet was not changed."], $items);

            return;
        }
        $b = $room->building;
        $arrival = Carbon::parse($snap['arrival'])->startOfDay();
        $ctx = ['building' => $b->name, 'room' => $room->number, 'room_id' => $room->id, 'stay_id' => $stayId, 'guest' => $guest];
        $cols = self::enabledColumns();
        if (!in_array('name', $cols, true) || !in_array('arrival', $cols, true)) {
            $this->note($ctx + ['message' => 'A deleted guest is only cleared from the sheet when "Guest name" and "Date from" are both switched on.'], $items);

            return;
        }
        $tab = $this->tab($sheetId, $b);
        if (!$tab) {
            $this->note($ctx + ['message' => "There is no tab called “{$b->code}” in the Google Sheet, so room {$room->number} was not cleared."], $items);

            return;
        }
        $row = $tab->findRoom($room->number);
        if ($row === null) {
            $this->note($ctx + ['message' => "Room {$room->number} was not found on tab “{$tab->title}” of the Google Sheet."], $items);

            return;
        }
        $link = SyncLink::where('kind', 'stay')->where('stay_id', $stayId)->orderByDesc('id')->first();
        $st = $link?->last_state ?? [];

        $sheetGuest = $this->norm($tab->text($row, 'B'));
        if ($sheetGuest === '') {   // nothing there (never written, or already cleared)
            $link && !$link->gone_at && $this->after[] = fn () => $link->update(['gone_at' => now()]);

            return;
        }
        $from = $tab->date($row, 'F');
        if (SheetNames::key($sheetGuest) !== PersonName::slug($guest) || !$from || !$from->isSameDay($arrival)) {   // "A & B" is still A's row
            $this->note($ctx + ['message' => "Room {$room->number} on tab “{$tab->title}” now shows {$sheetGuest} instead of {$guest}, so the row was not cleared."], $items);

            return;
        }
        // money typed into the sheet since the last read is not ours to wipe
        foreach (['K' => 'resto', 'L' => 'laundry', 'M' => 'other', 'N' => 'paid'] as $col => $key) {
            $now = SheetTab::numOf($tab->raw($row, $col)) ?? 0.0;
            if (abs($now - (float) ($st[$key] ?? 0)) >= 0.005) {
                $this->note($ctx + ['message' => "{$tab->label($row, $col)} was changed in the sheet to " . $this->show($tab->raw($row, $col)) . ' since it was last read, so the row was not cleared. The sheet wins.'], $items);

                return;
            }
        }

        $r = new PushRow((new Stay)->forceFill(['id' => $stayId, 'guest_name' => $guest, 'room_id' => $room->id]), $tab, $row, $ctx, $items, $cols);
        $blank = function (string $col, bool $allowFormula = false) use ($r, $tab, $row) {
            $raw = $tab->raw($row, $col);
            if ($raw === '' || $raw === null || ($tab->isFormula($raw) && !$allowFormula)) {
                return;
            }
            $r->put($col, 'blank', '', 'remove', $this->show($raw), '');
        };
        foreach (['B', 'D', 'E', 'F', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P'] as $col) {
            $blank($col);
        }
        $g = $tab->raw($row, 'G');   // the sheet's own "still here" formula goes too
        $blank('G', is_string($g) && str_replace(' ', '', strtoupper($g)) === '=$B$1');
        if ($tab->text($row, 'Q') !== '' && strtoupper($this->norm($tab->text($row, 'Q'))) !== 'EMPTY') {
            $r->put('Q', 'string', 'EMPTY', 'remove', $tab->text($row, 'Q'), 'EMPTY');
        }

        $this->commit($r, function () use ($link) {
            $link && $link->update(['gone_at' => now(), 'last_seen_at' => now()]);
        });
    }

    // ---- a guest that has no row in the sheet yet

    private function newRow(PushRow $r): void
    {
        $stay = $r->stay;
        $tab = $r->tab;
        $row = $r->row;
        if (!$r->enabled('name') || !$r->enabled('arrival')) {
            $this->note($r->ctx + ['message' => 'A new guest is only written to the sheet when "Guest name" and "Date from" are both switched on.'], $r->items);

            return;
        }
        $there = $tab->text($row, 'B');
        $q = strtoupper($this->norm($tab->text($row, 'Q')));
        if ($q === 'BLOCK') {
            $this->note($r->ctx + ['message' => "Room {$stay->room->number} is marked BLOCK in the sheet, so {$stay->guest_name} was not written there."], $r->items);

            return;
        }
        if ($there !== '' || !in_array($q, ['', 'EMPTY'], true)) {
            $this->note($r->ctx + ['message' => "Room {$stay->room->number} already has " . ($there !== '' ? $there : 'a status') . " in the sheet, so {$stay->guest_name} was not written there."], $r->items);

            return;
        }
        $f = fn (string $col) => $tab->raw($row, $col);

        $names = $this->nameCell($stay, '', false);
        $r->put('B', 'string', $names, 'guest', $this->show($f('B')), $names);
        if ($r->enabled('pax')) {
            $r->put('D', 'number', (int) $stay->pax, 'pax', $this->show($f('D')), (string) (int) $stay->pax);
        }
        if ($r->enabled('company')) {
            $name = $stay->company?->name ?? 'INDIVIDUAL';
            $r->put('E', 'string', $name, 'company', $this->show($f('E')), $name);
        }
        $r->put('F', 'number', SheetTab::dateToSerial($stay->arrival_date), 'arrival', $this->show($f('F')), $stay->arrival_date->format('d/m/Y'));
        if ($r->enabled('departure')) {
            if ($stay->status === 'checked_out' && $stay->checked_out_on) {
                $r->put('G', 'number', SheetTab::dateToSerial($stay->checked_out_on), 'departure', $this->show($f('G')), $stay->checked_out_on->format('d/m/Y'));
            } elseif ($tab->isEmpty($row, 'G') && $stay->status === 'in_house') {
                $r->put('G', 'formula', '=$B$1', 'departure', '', '=$B$1');
            }
        }
        if ($r->enabled('rate')) {
            $r->put('H', 'number', round((float) $stay->rate, 2), 'rate', $this->show($f('H')), $this->n((float) $stay->rate));
        }
        $this->money($r, null, true);
        if ($r->enabled('status') && ($word = $this->wordFor($stay))) {
            $r->put('Q', 'string', $word, 'status', $this->show($f('Q')), $word);
        }
        $this->computed($r, true);

        $key = $this->stayKey($tab->title, $stay->room->number, $stay->arrival_date);
        $this->commit($r, function () use ($r, $key, $stay) {
            SyncLink::updateOrCreate(['key' => $key], [
                'kind' => 'stay', 'stay_id' => $stay->id, 'room_id' => $stay->room_id, 'last_state' => $this->snapshot($r), 'row_hash' => null,
                'last_seen_at' => now(), 'gone_at' => null,
            ]);
        });
    }

    // ---- one guest sent by hand: the whole row, replacing what the sheet holds for the room

    private function forceStay(Stay $stay, string $sheetId, ?int $userId): void
    {
        $stay = Stay::with(['room.building', 'company', 'charges', 'allocations.payment'])->findOrFail($stay->id);
        $room = $stay->room;
        $b = $room->building;
        $user = $userId ? \App\Models\User::find($userId) : null;
        // PushRow / note() read who did it from the items: one stand-in item (never saved) carries the person who pressed Send
        $who = collect([(new PushItem)->forceFill(['user_id' => $user?->id, 'user_name' => $user ? mb_substr((string) $user->name, 0, 120) : null, 'field' => 'send'])]);
        $ctx = ['building' => $b->name, 'room' => $room->number, 'room_id' => $room->id, 'stay_id' => $stay->id, 'guest' => $stay->guest_name];

        $tab = $this->tab($sheetId, $b);
        if (!$tab) {
            $this->note($ctx + ['message' => "There is no tab called “{$b->code}” in the Google Sheet, so nothing was sent for room {$room->number}."], $who);

            return;
        }
        $row = $tab->findRoom($room->number);
        if ($row === null) {
            $this->note($ctx + ['message' => "Room {$room->number} was not found on tab “{$tab->title}” of the Google Sheet."], $who);

            return;
        }
        $this->forceRow(new PushRow($stay, $tab, $row, $ctx, $who, self::enabledColumns()));
    }

    /** Every switched-on column of the guest into the room's row; only cells that differ are written, and formula cells of the sheet are never touched. */
    private function forceRow(PushRow $r): void
    {
        $stay = $r->stay;
        $tab = $r->tab;
        $row = $r->row;
        $skip = fn (string $field, string $why) => $this->note($r->ctx + ['field' => $field, 'message' => $why], $r->items);
        if (!$r->enabled('name') || !$r->enabled('arrival')) {
            $skip('Guest', 'A guest is only sent to the sheet when "Guest name" and "Date from" are both switched on in the Google Sheet settings.');

            return;
        }
        if (strtoupper($this->norm($tab->text($row, 'Q'))) === 'BLOCK') {
            $skip('Rooms status', "Room {$stay->room->number} is marked BLOCK in the sheet, so {$stay->guest_name} was not written there. Remove the block in the sheet first.");

            return;
        }
        $f = fn (string $col) => $tab->raw($row, $col);

        $name = $this->nameCell($stay, $tab->isFormula($f('B')) ? '' : $tab->text($row, 'B'), false);   // null: the cell already has this guest and everyone in the room
        if ($name !== null) {
            $r->put('B', 'string', $name, 'guest', $this->show($f('B')), $name);
        }
        if ($r->enabled('pax')) {
            $cur = $tab->num($row, 'D');
            ($cur === null || (int) $cur !== (int) $stay->pax) && $r->put('D', 'number', (int) $stay->pax, 'pax', $this->show($f('D')), (string) (int) $stay->pax);
        }
        if ($r->enabled('company')) {
            $co = $stay->company?->name ?? 'INDIVIDUAL';
            ($tab->isFormula($f('E')) || $this->companyKey($tab->text($row, 'E')) !== $this->companyKey($co)) && $r->put('E', 'string', $co, 'company', $this->show($f('E')), $co);
        }
        $from = $tab->date($row, 'F');
        if (!$from || !$from->isSameDay($stay->arrival_date)) {
            $r->put('F', 'number', SheetTab::dateToSerial($stay->arrival_date), 'arrival', $this->show($f('F')), $stay->arrival_date->format('d/m/Y'));
        }
        if ($r->enabled('departure')) {
            $curG = $f('G');
            if ($stay->status === 'checked_out' && $stay->checked_out_on) {
                $to = $tab->date($row, 'G');
                if (!$to || !$to->isSameDay($stay->checked_out_on) || $tab->isFormula($curG)) {
                    $r->put('G', 'number', SheetTab::dateToSerial($stay->checked_out_on), 'departure', $this->show($curG), $stay->checked_out_on->format('d/m/Y'));
                }
            } elseif ($stay->status === 'in_house') {
                str_replace(' ', '', strtoupper((string) $curG)) !== '=$B$1' && $r->put('G', 'formula', '=$B$1', 'departure', $this->show($curG), '=$B$1');
            } elseif (!$tab->isEmpty($row, 'G')) {   // not arrived yet: the previous guest's date must not stay behind
                $r->put('G', 'blank', '', 'departure', $this->show($curG), '');
            }
        }
        if ($r->enabled('rate')) {
            $cur = $tab->num($row, 'H');
            ($cur === null || abs($cur - (float) $stay->rate) >= 0.005) && $r->put('H', 'number', round((float) $stay->rate, 2), 'rate', $this->show($f('H')), $this->n((float) $stay->rate));
        }
        $this->money($r, null, true, null, $skip, true);
        if ($r->enabled('status')) {
            $word = $this->wordFor($stay);
            if ($word === null) {
                $skip('Rooms status', '“' . (Status::byId($stay->status_id ? (int) $stay->status_id : null)?->name ?? '') . '” is not one of the sheet\'s room statuses, so it was not sent.');
            } elseif (strtoupper($this->norm($tab->text($row, 'Q'))) !== $word) {
                $r->put('Q', 'string', $word, 'status', $this->show($f('Q')), $word);
            }
        }
        $this->computed($r, true);

        $key = $this->stayKey($tab->title, $stay->room->number, $stay->arrival_date);
        $link = function () use ($r, $key, $stay) {
            // whoever the sheet showed in this room before is replaced: mark them gone so the next read does not report a vanished row
            SyncLink::where('kind', 'stay')->where('stay_id', '!=', $stay->id)->whereNull('gone_at')
                ->where('key', 'like', 's|' . mb_strtolower($r->tab->title) . '|' . mb_strtolower($stay->room->number) . '|%')->update(['gone_at' => now()]);
            $own = SyncLink::where('kind', 'stay')->where('stay_id', $stay->id)->orderByDesc('id')->first();
            $data = ['kind' => 'stay', 'stay_id' => $stay->id, 'room_id' => $stay->room_id, 'last_state' => $this->snapshot($r), 'row_hash' => null, 'last_seen_at' => now(), 'gone_at' => null];
            if ($own && ($own->key === $key || !SyncLink::where('key', $key)->where('id', '!=', $own->id)->exists())) {
                $own->update($data + ['key' => $key]);
            } else {
                SyncLink::updateOrCreate(['key' => $key], $data);
            }
        };
        if ($r->writes) {
            $this->commit($r, $link);
        } else {
            $this->after[] = $link;   // nothing to change: the link is still set, so later edits are sent as usual
        }
    }

    // ---- a guest that is already in the sheet

    private function existingRow(PushRow $r, SyncLink $link): void
    {
        $stay = $r->stay;
        $tab = $r->tab;
        $row = $r->row;
        $st = $link->last_state ?? [];
        $fields = $r->items->pluck('field')->all();
        $has = fn (string ...$f) => (bool) array_intersect($f, $fields);

        // this must still be the guest the sheet had at the last pull
        $parts = explode('|', $link->key);
        $keyDate = Carbon::parse(end($parts))->startOfDay();
        $sheetGuest = $this->norm($tab->text($row, 'B'));
        $from = $tab->date($row, 'F');
        $sameGuest = SheetNames::key($sheetGuest) === SheetNames::key($st['guest'] ?? '') || SheetNames::key($sheetGuest) === PersonName::slug($stay->guest_name);   // the first person of "A & B" is the guest
        $sameDay = $from && ($from->isSameDay($keyDate) || $from->isSameDay($stay->arrival_date));
        if (!$sameGuest || !$sameDay) {
            $this->note($r->ctx + ['message' => "Room {$stay->room->number} on tab “{$tab->title}” now shows " . ($sheetGuest !== '' ? $sheetGuest : 'no guest') . ' instead of ' . $stay->guest_name . ', so nothing was sent.'], $r->items);

            return;
        }

        $skip = function (string $field, string $why) use ($r) {
            $this->note($r->ctx + ['field' => $field, 'message' => $why], $r->items);
        };
        $off = function (string $key, string $label) use ($skip) {
            $skip($label, "{$label} is switched off in the Google Sheet settings, so it was not sent.");
        };
        $conflict = function (string $col, string $label, $sheetNow, $before) use ($skip, $tab, $row) {
            $skip($label, "{$tab->label($row, $col)} was changed in the sheet to " . $this->show($sheetNow) . ' (it was ' . $this->show($before) . " when last read), so the system's value was not sent. The sheet wins.");
        };

        // ---- name, pax, company, date from, rent
        if ($has('guest')) {
            if (!$r->enabled('name')) {
                $off('name', 'Guest name');
            } elseif (($name = $this->nameCell($stay, $sheetGuest, true)) !== null) {
                $r->put('B', 'string', $name, 'guest', $sheetGuest, $name);
            }
        }
        if ($has('pax')) {
            $cur = $tab->num($row, 'D');
            if (!$r->enabled('pax')) {
                $off('pax', 'Pax');
            } elseif ($cur === null) {
                $skip('Pax', "{$tab->label($row, 'D')} holds a formula, so it was not changed.");
            } elseif ((int) $cur !== (int) $stay->pax) {
                if (isset($st['pax']) && (int) $cur !== (int) $st['pax']) {
                    $conflict('D', 'Pax', $cur, $st['pax']);
                } else {
                    $r->put('D', 'number', (int) $stay->pax, 'pax', $this->show($tab->raw($row, 'D')), (string) (int) $stay->pax);
                }
            }
        }
        if ($has('company')) {
            $name = $stay->company?->name ?? 'INDIVIDUAL';
            $cur = $tab->text($row, 'E');
            $curKey = $this->companyKey($cur);
            if (!$r->enabled('company')) {
                $off('company', 'Company');
            } elseif ($curKey !== $this->companyKey($name)) {
                $base = $st['company'] ?? null;
                if (array_key_exists('company', $st) && $curKey !== $this->companyKey((string) $base)) {
                    $conflict('E', 'Company', $cur, $base ?? 'INDIVIDUAL');
                } else {
                    $r->put('E', 'string', $name, 'company', $cur, $name);
                }
            }
        }
        if ($has('arrival')) {
            if (!$r->enabled('arrival')) {
                $off('arrival', 'Date from');
            } elseif (!$from->isSameDay($stay->arrival_date)) {
                $r->put('F', 'number', SheetTab::dateToSerial($stay->arrival_date), 'arrival', $from->format('d/m/Y'), $stay->arrival_date->format('d/m/Y'));
            }
        }
        if ($has('rate')) {
            $cur = $tab->num($row, 'H');
            if (!$r->enabled('rate')) {
                $off('rate', 'Rent');
            } elseif ($cur === null) {
                $skip('Rent', "{$tab->label($row, 'H')} holds a formula, so it was not changed.");
            } elseif (abs($cur - (float) $stay->rate) >= 0.005) {
                if (isset($st['rate']) && abs($cur - (float) $st['rate']) >= 0.005) {
                    $conflict('H', 'Rent', $cur, $st['rate']);
                } else {
                    $r->put('H', 'number', round((float) $stay->rate, 2), 'rate', $this->show($tab->raw($row, 'H')), $this->n((float) $stay->rate));
                }
            }
        }

        // ---- rooms status (+ the check-out date)
        if ($has('status', 'word')) {
            if (!$r->enabled('status')) {
                $off('status', 'Rooms status');
            } else {
                $this->status($r, $st, $has('status'), $skip, $conflict);
            }
        }

        // ---- amounts
        $this->money($r, $st, false, $conflict, $skip);
        $this->computed($r, false);

        $newKey = isset($r->writes['F']) ? $this->stayKey($tab->title, $stay->room->number, $stay->arrival_date) : $link->key;
        $this->commit($r, function () use ($r, $link, $st, $newKey) {
            $snap = $this->snapshot($r);
            $map = ['B' => ['guest'], 'D' => ['pax'], 'E' => ['company'], 'G' => ['out_on', 'status'], 'H' => ['rate'], 'K' => ['resto'], 'L' => ['laundry'], 'M' => ['other'], 'N' => ['paid'], 'Q' => ['word', 'status', 'out_on']];
            foreach (array_keys($r->writes) as $col) {
                foreach ($map[$col] ?? [] as $k) {
                    array_key_exists($k, $snap) && ($st[$k] = $snap[$k]);
                }
            }
            $data = ['last_state' => $st, 'row_hash' => null, 'last_seen_at' => now()];
            isset($r->writes['F']) && $newKey !== $link->key && !SyncLink::where('key', $newKey)->where('id', '!=', $link->id)->exists() && ($data['key'] = $newKey);
            $link->update($data);
        });
    }

    private function status(PushRow $r, array $st, bool $withDate, callable $skip, callable $conflict): void
    {
        $stay = $r->stay;
        $tab = $r->tab;
        $row = $r->row;
        $word = $this->wordFor($stay);
        if ($word === null) {
            $label = Status::byId($stay->status_id ? (int) $stay->status_id : null)?->name;
            $skip('Rooms status', "“{$label}” is not one of the sheet's room statuses, so it was not sent.");

            return;
        }
        $cur = strtoupper($this->norm($tab->text($row, 'Q')));
        if ($cur === 'BLOCK') {
            $skip('Rooms status', "Room {$stay->room->number} is marked BLOCK in the sheet, so its status was not changed.");

            return;
        }
        $base = $st['word'] ?? null;
        if ($cur !== $word && $base !== null && $cur !== $base) {
            $conflict('Q', 'Rooms status', $cur, $base);

            return;
        }
        if ($withDate && $r->enabled('departure')) {
            if ($stay->status === 'checked_out' && $stay->checked_out_on) {
                $curG = $tab->date($row, 'G');
                // a formula (=$B$1) would drift with the sheet's date, so a checked-out guest always gets the real date
                if (!$curG || !$curG->isSameDay($stay->checked_out_on) || $tab->isFormula($tab->raw($row, 'G'))) {
                    if (($st['status'] ?? null) === 'checked_out' && $curG && !empty($st['out_on']) && !$curG->isSameDay(Carbon::parse($st['out_on']))) {
                        $conflict('G', 'Date to', $curG->format('d/m/Y'), Carbon::parse($st['out_on'])->format('d/m/Y'));

                        return;
                    }
                    $r->put('G', 'number', SheetTab::dateToSerial($stay->checked_out_on), 'departure', $this->show($tab->raw($row, 'G')), $stay->checked_out_on->format('d/m/Y'));
                }
            } elseif (($st['status'] ?? null) === 'checked_out' && !$tab->isFormula($tab->raw($row, 'G'))) {
                $r->put('G', 'formula', '=$B$1', 'departure', $this->show($tab->raw($row, 'G')), '=$B$1');   // reopened: back to the sheet's "today"
            }
        }
        if ($cur !== $word) {
            $r->put('Q', 'string', $word, 'status', $cur, $word);
        }
    }

    /** RESTO / LAUNDRY / OTHER / PAYMENT. $new = a brand new row: empty cells are written too, and leftovers cleared. */
    private function money(PushRow $r, ?array $st, bool $new, ?callable $conflict = null, ?callable $skip = null, bool $replace = false): void
    {
        $stay = $r->stay;
        $tab = $r->tab;
        $row = $r->row;
        $fields = $r->items->pluck('field')->all();
        $totals = $stay->chargeTotals(today()) + ['paid' => $stay->paidTotal(today())];
        $cols = ['resto' => ['K', 'Resto'], 'laundry' => ['L', 'Laundry'], 'other' => ['M', 'Other'], 'paid' => ['N', 'Payment']];
        foreach ($cols as $kind => [$col, $label]) {
            if (!$new && !in_array($kind, $fields, true)) {
                continue;
            }
            if (!$r->enabled($kind)) {
                !$new && $skip && $skip($label, "{$label} is switched off in the Google Sheet settings, so it was not sent.");
                continue;
            }
            $want = round((float) $totals[$kind], 2);
            $raw = $tab->raw($row, $col);
            $cur = $tab->num($row, $col);
            if ($cur === null) {
                ($replace || !$new) && $skip && $skip($label, "{$tab->label($row, $col)} holds a formula the system cannot " . ($replace ? 'replace' : 'extend') . ' (' . $this->show($raw) . '), so it was not changed.');
                continue;
            }
            if (abs($cur - $want) < 0.005) {
                continue;
            }
            if (!$new && isset($st[$kind]) && abs($cur - (float) $st[$kind]) >= 0.005) {
                $conflict && $conflict($col, $label, $cur, $st[$kind]);
                continue;
            }
            if ($want < 0.005) {
                $r->put($col, 'blank', null, $kind, $this->show($raw), '');
            } elseif (!$replace && SheetTab::isSimpleSum($raw)) {   // a typed sum such as =46+32+20: keep it and add the difference (a replaced row starts afresh)
                $delta = round($want - $cur, 2);
                $extended = $raw . ($delta >= 0 ? '+' : '-') . $this->n(abs($delta));
                $r->put($col, 'formula', $extended, $kind, $this->show($raw), $extended);
            } else {
                $r->put($col, 'number', $want, $kind, $this->show($raw), $this->n($want));
            }
        }
    }

    /** DAYS, TOTAL, AMT DUE and STATUS: never written over a formula; plain cells are brought in line when something they depend on changed. */
    private function computed(PushRow $r, bool $newRow): void
    {
        $inputs = array_intersect(array_keys($r->writes), ['F', 'G', 'H', 'K', 'L', 'M', 'N']);
        if (!$inputs && !$newRow) {
            return;
        }
        $tab = $r->tab;
        $row = $r->row;
        $from = $tab->dateOf($r->final('F'));
        $to = $tab->dateOf($r->final('G'));
        $rate = SheetTab::numOf($r->final('H'));
        $k = [SheetTab::numOf($r->final('K')), SheetTab::numOf($r->final('L')), SheetTab::numOf($r->final('M')), SheetTab::numOf($r->final('N'))];
        if (!$from || !$to || $to->lt($from) || $rate === null || in_array(null, $k, true)) {
            return;
        }
        $days = (int) $from->diffInDays($to) + (Stay::inclusiveDays() ? 1 : 0);
        $total = round($rate * $days, 2);
        $due = round($total + $k[0] + $k[1] + $k[2] - $k[3], 2);
        $plain = function (string $col) use ($tab, $row, $newRow) {
            $raw = $tab->raw($row, $col);

            return !$tab->isFormula($raw) && ($newRow || ($raw !== '' && $raw !== null));
        };
        foreach (['I' => $days, 'J' => $total, 'O' => $due] as $col => $want) {
            $cur = SheetTab::numOf($r->tab->raw($row, $col));
            if ($plain($col) && ($cur === null || abs($cur - $want) >= 0.005)) {
                $r->put($col, 'number', $want, 'computed', $this->show($tab->raw($row, $col)), $this->n((float) $want));
            }
        }
        $word = $due <= 0 ? 'PAID' : 'DUE';
        $curP = strtoupper($this->norm($tab->text($row, 'P')));
        if ($plain('P') && ($newRow || in_array($curP, ['DUE', 'PAID'], true)) && $curP !== $word) {
            $r->put('P', 'string', $word, 'computed', $curP, $word);
        }
    }

    // ---------------------------------------------------------------- the result of a plan

    /** Record the cells of one guest: queued for Google, with what they replace and who changed it in the system. */
    private function commit(PushRow $r, callable $after): void
    {
        if (!$r->writes) {
            return;
        }
        $this->counts['guests']++;
        foreach ($r->writes as $col => $w) {
            $this->cells[$r->tab->sheetId . ':' . $r->row . ':' . $col] = ['sheet' => $r->tab->sheetId, 'row' => $r->row, 'col' => SheetTab::col($col), 'type' => $w['type'], 'value' => $w['value']];
            [$uid, $uname] = $w['field'] === 'computed' ? $r->who() : $r->who($w['field'], ...($w['field'] === 'departure' ? ['status', 'word'] : ($w['field'] === 'status' ? ['word'] : [])));
            $this->entries[] = $r->ctx + [
                'field' => self::LABELS[$col] ?? $col, 'old' => $w['before'], 'new' => $w['after'], 'cell' => $r->tab->label($r->row, $col),
                'user_id' => $uid, 'user_name' => $uname,
                'message' => (self::LABELS[$col] ?? $col) . ': ' . ($w['before'] !== '' ? $w['before'] : '–') . ' → ' . ($w['after'] !== '' ? $w['after'] : '–'),
            ];
        }
        $this->after[] = $after;
    }

    private function note(array $d, Collection $items): void
    {
        $last = $items->last();
        $this->notes[] = $d + ['user_id' => $last?->user_id, 'user_name' => $last?->user_name];
    }

    private function flush(string $mode): void
    {
        $rows = [];
        foreach ($this->entries as $e) {
            $this->counts[$mode === 'on' ? 'pushed' : 'previewed']++;
            $rows[] = $e + ['kind' => $mode === 'on' ? 'pushed' : 'push_preview'];
        }
        foreach ($this->notes as $n) {
            $dupe = !$this->single && SyncChange::where('direction', 'push')->where('kind', 'push_skipped')->where('stay_id', $n['stay_id'] ?? 0)->where('message', mb_substr((string) ($n['message'] ?? ''), 0, 255))->where('occurred_at', '>', now()->subHour())->exists();
            if ($dupe) {
                continue;
            }
            $this->counts['skipped']++;
            $rows[] = $n + ['kind' => 'push_skipped'];
        }
        $this->insert($rows);
    }

    private function insert(array $rows): void
    {
        $out = [];
        foreach ($rows as $d) {
            $out[] = [
                'run_id' => $this->run->id, 'occurred_at' => now(), 'kind' => $d['kind'], 'direction' => 'push',
                'building' => $d['building'] ?? null, 'room' => $d['room'] ?? null, 'room_id' => $d['room_id'] ?? null, 'stay_id' => $d['stay_id'] ?? null,
                'guest' => isset($d['guest']) ? mb_substr($d['guest'], 0, 160) : null, 'field' => $d['field'] ?? null,
                'old_value' => $d['old'] ?? null, 'new_value' => $d['new'] ?? null, 'message' => isset($d['message']) ? mb_substr($d['message'], 0, 255) : null,
                'editor_name' => null, 'user_id' => $d['user_id'] ?? null, 'user_name' => $d['user_name'] ?? null, 'cell' => $d['cell'] ?? null,
            ];
        }
        foreach (array_chunk($out, 200) as $chunk) {
            SyncChange::insert($chunk);
        }
    }

    // ---------------------------------------------------------------- helpers

    /** The word the sheet's ROOMS STATUS column should show for a guest, or null when the system's label has no equivalent there. */
    public function wordFor(Stay $stay): ?string
    {
        if ($stay->status === 'checked_out') {
            return 'CHECKOUT';
        }
        if ($stay->status === 'reserved') {
            return 'RESERVED';
        }
        $label = $stay->status_id ? Status::byId((int) $stay->status_id)?->name : null;
        if ($label) {
            $k = strtoupper($this->norm($label));
            $k = ['OVERDUE' => 'CONTINUE', 'NOT ARRIVED' => 'RESERVED'][$k] ?? $k;

            return in_array($k, self::WORDS, true) ? $k : null;
        }

        return $stay->arrival_date->isSameDay(today()) ? 'CHECKIN' : 'CONTINUE';
    }

    /** What the sheet will hold for this row once the writes are in, in the shape the pull compares (cs_sync_links.last_state). */
    private function snapshot(PushRow $r): array
    {
        $t = $r->tab;
        $txt = fn (string $c) => ($v = $r->final($c)) === null || $t->isFormula($v) ? '' : trim((string) $v);
        $company = $txt('E');
        $word = strtoupper($this->norm($txt('Q')));
        $out = [
            'guest' => $this->norm($txt('B')), 'company' => ($company === '' || strcasecmp($company, 'INDIVIDUAL') === 0) ? null : $company,
            'pax' => max(1, (int) $txt('D')), 'word' => $word, 'status' => $word === 'CHECKOUT' ? 'checked_out' : 'in_house',
        ];
        $out['out_on'] = $out['status'] === 'checked_out' ? $t->dateOf($r->final('G'))?->toDateString() : null;
        foreach (['rate' => 'H', 'resto' => 'K', 'laundry' => 'L', 'other' => 'M', 'paid' => 'N'] as $k => $col) {
            ($n = SheetTab::numOf($r->final($col))) !== null && ($out[$k] = $n);
        }
        $out += ['factures' => []];

        return $out;
    }

    private function stayKey(string $tab, string $number, Carbon $from): string
    {
        return 's|' . mb_strtolower($tab) . '|' . mb_strtolower($number) . '|' . $from->toDateString();
    }

    /**
     * What column B has to read for a guest, or null when it already does and is left alone. The cell holds everyone in the room
     * ("Mr A & Mrs B"): when its first person is this guest it is never cut down to the guest alone, and people this system has that the
     * cell lacks are added to it. For another guest (a replaced row, a renamed main guest) it is the main guest and the people here;
     * `$keepSheetNames` also keeps the other names the sheet had (a rename is the same room, so nobody it names is dropped).
     */
    private function nameCell(Stay $stay, string $sheetText, bool $keepSheetNames): ?string
    {
        $main = $this->norm($stay->displayName());
        $mine = $stay->people()->get()->map(fn ($p) => $this->norm($p->displayName()))->filter()->values()->all();
        $text = $this->norm($sheetText);
        $parts = SheetNames::split($text) ?? ($text === '' ? [] : [$text]);

        if ($parts && PersonName::slug($parts[0]) === PersonName::slug($stay->guest_name)) {
            $have = array_map(fn ($p) => PersonName::slug($p), $parts);
            $missing = array_values(array_filter($mine, fn ($n) => !in_array(PersonName::slug($n), $have, true)));

            return $missing ? SheetNames::compose($parts[0], [...array_slice($parts, 1), ...$missing]) : null;
        }

        return SheetNames::compose($main, [...($keepSheetNames ? array_slice($parts, 1) : []), ...$mine]);
    }

    private function norm(?string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', (string) $s));
    }

    private function companyKey(string $s): string
    {
        $k = SheetSeeder::companyKey($s);

        return in_array($k, ['', 'individual'], true) ? '' : $k;
    }

    private function show(mixed $v): string
    {
        if ($v === null || $v === '') {
            return '';
        }
        if (is_numeric($v) && (float) $v > 30000 && (float) $v < 80000) {
            return SheetTab::serialToDate($v)?->format('d/m/Y') ?? (string) $v;
        }

        return (string) $v;
    }

    private function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
}
