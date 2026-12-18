<?php

namespace App\Services\Sheet;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Sheet\Building;
use App\Models\Sheet\Change;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Facture;
use App\Models\Sheet\Floor;
use App\Models\Sheet\Payment;
use App\Models\Sheet\PaymentAllocation;
use App\Models\Sheet\Refund;
use App\Models\Sheet\RefundSource;
use App\Models\Sheet\Room;
use App\Models\Sheet\Status;
use App\Models\Sheet\Stay;
use App\Models\Sheet\StayMove;
use App\Models\Sheet\StayPerson;
use App\Models\Sheet\SyncWarning;
use App\Models\Sheet\Tag;
use App\Services\HistoryRecorder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * The Daily Sheet change log: one short line for every change a staff member makes on the sheet, written once, after the save is complete.
 * Every open sheet polls it (admin.sheet.pulse) and refreshes itself, and the open guest panel, when something new is in it. The id of the
 * newest line is the "version" a page remembers.
 *
 * Writes are noticed in two ways: the model events of the sheet's models (who, which room, what kind of change), and, as a safety net, the
 * SQL itself (a bulk ->update(), a pivot attach): a write to a watched table that no model event explained becomes one general "other" line,
 * so a forgotten write path still makes the other screens refresh instead of going stale.
 *
 * Lines never carry amounts, payment methods or move reasons: every signed-in person with Daily Sheet view can read them.
 */
class ChangeFeed
{
    /** Models whose saves are noticed, and the events that count (a payment or invoice is noted when it is being deleted: its rooms go with it). */
    private const EVENTS = [
        Stay::class => ['created', 'updated', 'deleted'],
        Charge::class => ['created', 'updated', 'deleted'],
        Payment::class => ['created', 'updated', 'deleting'],
        PaymentAllocation::class => ['created', 'updated', 'deleted'],
        Refund::class => ['created', 'updated', 'deleted'],
        RefundSource::class => ['created', 'updated', 'deleted'],
        Facture::class => ['created', 'updated', 'deleted'],
        StayPerson::class => ['created', 'updated', 'deleted'],
        StayMove::class => ['created', 'updated', 'deleted'],
        Room::class => ['created', 'updated', 'deleted'],
        Floor::class => ['created', 'updated', 'deleted'],
        Building::class => ['created', 'updated', 'deleted'],
        Tag::class => ['created', 'updated', 'deleted'],
        Status::class => ['created', 'updated', 'deleted'],
        SyncWarning::class => ['created', 'updated', 'deleted'],
        Invoice::class => ['created', 'updated', 'deleting'],
        Company::class => ['created', 'updated', 'deleted'],
    ];

    /** Records that end because the guest is now on another record: ending stay id => ['into' => surviving stay id, 'room' => room the guest is in now]. */
    private static array $merges = [];

    /** Tables whose raw writes (no model event) still count: the sheet's own data. */
    private const WATCHED = [
        'cs_stays', 'cs_charges', 'cs_payments', 'cs_payment_allocations', 'cs_factures', 'cs_stay_people', 'cs_stay_moves',
        'cs_refunds', 'cs_rooms', 'cs_room_tag', 'cs_statuses', 'invoice_stay',
    ];

    /** Lines waiting to be written, keyed so the same kind of change on the same room is one line (saved already, no transaction around them). */
    private static array $pending = [];

    /** Lines noted inside a transaction, per transaction: written only when it commits (a rollback drops them with the transaction). */
    private static array $batches = [];

    /** Tables a model event explained / that raw SQL wrote since the last flush. */
    private static array $covered = [];
    private static array $written = [];

    /** Lines already written in this request by a commit in the middle of it (so the final flush does not write them again). */
    private static array $sent = [];

    private static array $stayRoom = [];
    private static array $roomNumber = [];

    public static function enabled(): bool
    {
        return (bool) config('sheet.live.enabled');
    }

    /** Listen to the sheet's models and to raw SQL. Called once per application boot (each boot has its own event dispatcher). */
    public static function register(): void
    {
        if (!self::enabled()) {
            return;
        }
        foreach (self::EVENTS as $class => $events) {
            foreach ($events as $event) {
                Event::listen("eloquent.{$event}: {$class}", fn (Model $model) => self::note($model, $event));
            }
        }
        DB::listen(function (QueryExecuted $q) {
            if (self::enabled() && preg_match('/^\s*(?:insert\s+(?:ignore\s+)?into|update|delete\s+from)\s+[`"]?([a-z_]+)[`"]?/i', $q->sql, $m) && in_array(strtolower($m[1]), self::WATCHED, true)) {
                self::$written[strtolower($m[1])] = true;
            }
        });
        // whatever raw SQL wrote and nobody explained, and the work of a console command, is written when the process ends
        app()->terminating(fn () => self::flush());
    }

    /** Forget everything noted and not yet written (tests, and a clean start). */
    public static function reset(): void
    {
        self::$pending = self::$batches = self::$covered = self::$written = self::$sent = self::$stayRoom = self::$roomNumber = self::$merges = [];
    }

    /**
     * Call right before $ending is deleted because its guest carries on in $survivor: the delete is then written as a "merge" into that
     * record (an open panel on $ending offers to open it) instead of a "removed" one, and $survivor is told it changed (it took over the
     * charges, payments and guests). $room is where the guest is now when that is not the survivor's room yet (a move still to be made).
     */
    public static function merged(Stay $ending, Stay $survivor, ?int $room = null): void
    {
        if (!self::enabled()) {
            return;
        }
        self::$merges[$ending->id] = ['into' => $survivor->id, 'room' => $room ?? $survivor->room_id];
        self::onStay($survivor->id, 'edit', 'changed the stay details');
    }

    /** The newest line's id: what a page remembers and polls with. 0 when the log is empty. */
    public static function version(): int
    {
        return (int) Change::max('id');
    }

    /**
     * What happened after `$after`, for a page that has `$client` as its tab id (its own changes are left out, the pointer still moves past them).
     * `reset` = the page cannot be told what changed (unknown or future pointer, or too many lines): it should refetch everything.
     *
     * @return array{v: int, reset: bool, changes: list<array<string, mixed>>}
     */
    public static function since(int $after, ?string $client, int $limit = 50): array
    {
        $v = self::version();
        if ($after < 0 || $after > $v) {
            return ['v' => $v, 'reset' => true, 'changes' => []];
        }
        if ($after === $v) {
            return ['v' => $v, 'reset' => false, 'changes' => []];
        }
        $rows = Change::where('id', '>', $after)->orderBy('id')->limit($limit + 1)->get();
        if ($rows->count() > $limit) {
            return ['v' => $v, 'reset' => true, 'changes' => []];
        }

        $numbers = DB::table('cs_rooms')->whereIn('id', $rows->pluck('room_id')->filter()->unique()->all())->pluck('number', 'id');   // "Room 216" in the toast

        return [
            'v' => (int) $rows->max('id'),
            'reset' => false,
            'changes' => $rows->filter(fn (Change $c) => !$client || $c->client !== $client)->map(fn (Change $c) => [
                'id' => (int) $c->id,
                'stay' => $c->stay_id ? (int) $c->stay_id : null,
                'room' => $c->room_id ? (int) $c->room_id : null,
                'room_no' => $c->room_id ? ($numbers[$c->room_id] ?? null) : null,
                'prev_room' => $c->prev_room_id ? (int) $c->prev_room_id : null,
                'into' => $c->into_stay_id ? (int) $c->into_stay_id : null,
                'kind' => $c->kind,
                'text' => $c->text,
                'by' => $c->user_name ?: 'System',
                'at' => DayCloser::clock($c->created_at)->format('H:i'),
            ])->values()->all(),
        ];
    }

    /**
     * Write every line that is ready: one insert, after the save is complete. Never throws: a failed log must not fail a save that already happened.
     * `$final` is the end of the request (or an explicit flush): only then are the rooms of a payment or invoice looked up (they may still be
     * attached after the transaction that created it) and unexplained raw writes turned into a general line. A commit in the middle of a request
     * writes only what is certain, and what it wrote is not written twice by the final flush.
     */
    public static function flush(bool $final = true): void
    {
        if (!self::enabled()) {
            self::reset();

            return;
        }
        $entries = $final ? self::$pending : array_filter(self::$pending, fn (array $e) => !isset($e['via']));
        self::$pending = $final ? [] : array_diff_key(self::$pending, $entries);
        if ($final) {
            // a write nobody explained (bulk update, pivot) is one general line
            foreach (array_diff(array_keys(self::$written), array_keys(self::$covered)) as $table) {
                $entries['other'] ??= self::entry('other', 'changed the sheet', null);
            }
            self::$written = self::$covered = [];
        }
        $rows = array_filter(self::expand($entries), fn (array $r) => !isset(self::$sent[self::lineKey($r)]));
        foreach ($rows as $r) {
            self::$sent[self::lineKey($r)] = true;
        }
        $final && self::$sent = [];
        if (!$rows) {
            return;
        }
        try {
            self::insert(array_values($rows));
        } catch (\Throwable $e) {
            report($e);   // e.g. the table does not exist yet while migrating
        }
    }

    /** Drop lines older than two days (the writer does it now and then; nothing else needs a schedule). */
    public static function prune(): void
    {
        Change::where('created_at', '<', now()->subDays(2))->delete();
    }

    /** One model event → the line (or lines) it stands for. */
    public static function note(Model $m, string $event): void
    {
        if (!self::enabled()) {
            return;
        }
        $table = $m->getTable();
        self::$covered[$table] = true;
        $m instanceof Invoice && self::$covered['invoice_stay'] = true;

        match (true) {
            $m instanceof Stay => self::noteStay($m, $event),
            $m instanceof Charge => self::onStay($m->stay_id, 'charge', 'changed the charges'),
            $m instanceof Facture => self::onStay($m->stay_id, 'facture', 'changed the facture numbers'),
            $m instanceof StayPerson => self::onStay($m->stay_id, 'people', 'changed the guests in the room'),
            $m instanceof StayMove => self::onStay($m->stay_id, 'move', 'moved the guest to another room'),
            $m instanceof SyncWarning => self::onStay($m->stay_id, 'edit', 'changed a sheet warning'),
            $m instanceof PaymentAllocation => self::onStay($m->stay_id, 'payment', 'changed the payments'),
            $m instanceof Refund => self::onStay($m->stay_id, 'refund', 'changed the refunds'),
            $m instanceof RefundSource => self::onStay(Refund::whereKey($m->refund_id)->value('stay_id'), 'refund', 'changed the refunds'),
            $m instanceof Payment => self::via('payment', $m->id, 'changed the payments', DB::table('cs_payment_allocations')->where('payment_id', $m->id)->pluck('stay_id')->all()),
            $m instanceof Invoice => self::via('invoice', $m->id, 'changed the invoices', DB::table('invoice_stay')->where('invoice_id', $m->id)->pluck('stay_id')->all()),
            $m instanceof Room => self::add(self::entry('room', 'changed the room', null, $m->id)),
            default => self::add(self::entry('other', 'changed the sheet setup', null)),
        };
    }

    private static function noteStay(Stay $s, string $event): void
    {
        self::$stayRoom[$s->id] = $s->room_id;

        if ($event === 'created') {
            $in = $s->status === 'in_house';
            self::add(self::entry('check_in', $in ? 'checked in' : 'added a reservation', $s->id, $s->room_id));

            return;
        }
        if ($event === 'deleted') {
            if ($m = self::$merges[$s->id] ?? null) {
                $e = self::entry('merge', 'merged this record into the record in room ' . self::roomNumber($m['room']), $s->id, $s->room_id);
                $e['into_stay_id'] = $m['into'];
                self::add($e);
            } else {
                self::add(self::entry('removed', 'removed the guest record', $s->id, $s->room_id));
            }

            return;
        }

        $changes = $s->getChanges();
        unset($changes['updated_at']);
        if (!$changes) {
            return;
        }
        $was = $s->getOriginal('status');
        $now = $s->status;

        if (isset($changes['room_id'])) {
            $from = (int) $s->getOriginal('room_id');
            $e = self::entry('move', 'moved from room ' . self::roomNumber($from) . ' to room ' . self::roomNumber($s->room_id), $s->id, $s->room_id);
            $e['prev_room_id'] = $from ?: null;
            self::add($e);
        } elseif (isset($changes['status']) && $now === 'checked_out') {
            self::add(self::entry('check_out', 'checked out', $s->id, $s->room_id));
        } elseif (isset($changes['status']) && $was === 'checked_out' && $now === 'in_house') {
            self::add(self::entry('reopen', 'undid the check-out', $s->id, $s->room_id));
        } elseif (isset($changes['status']) && $was === 'reserved' && $now === 'in_house') {
            self::add(self::entry('check_in', 'checked in', $s->id, $s->room_id));
        } elseif (!array_diff(array_keys($changes), ['status_id', 'payment_status_id'])) {
            self::add(self::entry('status', 'changed the status', $s->id, $s->room_id));
        } else {
            self::add(self::entry('edit', 'changed the stay details', $s->id, $s->room_id));
        }
    }

    private static function onStay(?int $stayId, string $kind, string $text): void
    {
        $stayId && self::add(self::entry($kind, $text, $stayId));
    }

    /** A payment or invoice: the rooms it belongs to are known now (rooms it was on) and again when the line is written (rooms it was put on since). */
    private static function via(string $what, int $id, string $text, array $stays): void
    {
        $e = self::entry($what, $text, null);
        $e['via'] = [$what === 'payment' ? 'cs_payment_allocations' : 'invoice_stay', $what === 'payment' ? 'payment_id' : 'invoice_id', $id];
        $e['stays'] = array_map('intval', $stays);
        $e['key'] = "via|{$what}|{$id}";
        self::add($e);
    }

    // ---- building and keeping lines

    private static function entry(string $kind, string $text, ?int $stayId, ?int $roomId = null): array
    {
        $user = auth()->user();
        $client = request()->header('X-Live-Client');
        $stayId && $roomId === null && $roomId = self::stayRoom($stayId);

        return [
            'key' => $stayId ? "{$kind}|stay|{$stayId}" : "{$kind}|room|{$roomId}",
            'stay_id' => $stayId, 'room_id' => $roomId, 'prev_room_id' => null, 'into_stay_id' => null,
            'user_id' => $user?->id,
            'user_name' => $user ? mb_substr((string) $user->name, 0, 120) : (HistoryRecorder::$paused ? 'Google Sheet' : 'System'),
            'client' => is_string($client) && preg_match('/^[A-Za-z0-9_-]{6,40}$/', $client) ? $client : null,
            'kind' => $kind, 'text' => mb_substr($text, 0, 160),
        ];
    }

    /** Keep a line where it belongs: inside a transaction it waits for that transaction's commit, outside it waits for the flush. */
    private static function add(array $e): void
    {
        $tx = app('db.transactions')->callbackApplicableTransactions()->last();
        if ($tx === null) {
            self::$pending[$e['key']] ??= $e;

            return;
        }
        $id = spl_object_id($tx);
        if (!isset(self::$batches[$id])) {
            self::$batches[$id] = ['tx' => $tx, 'rows' => []];   // the transaction is held, so its object id is never reused
            DB::afterCommit(fn () => self::release($id));        // a rollback throws the callback away: the lines are never written
        }
        self::$batches[$id]['rows'][$e['key']] ??= $e;
    }

    private static function release(int $id): void
    {
        foreach (self::$batches[$id]['rows'] ?? [] as $key => $e) {
            self::$pending[$key] ??= $e;
        }
        unset(self::$batches[$id]);
        self::flush(false);
    }

    /** Lines that stand for "all the rooms of this payment/invoice" become one line per room; one line per room and kind overall. */
    private static function expand(array $entries): array
    {
        $out = [];
        foreach ($entries as $e) {
            if (!isset($e['via'])) {
                unset($e['key']);
                $out[self::lineKey($e)] ??= $e;
                continue;
            }
            [$table, $column, $id] = $e['via'];
            $stays = array_unique(array_merge($e['stays'], DB::table($table)->where($column, $id)->pluck('stay_id')->map(fn ($v) => (int) $v)->all()));
            foreach ($stays as $stayId) {
                $line = ['stay_id' => $stayId, 'room_id' => self::stayRoom($stayId)] + $e;
                unset($line['via'], $line['stays'], $line['key']);
                $out[self::lineKey($line)] ??= $line;
            }
        }

        return array_values($out);
    }

    /** What makes two lines the same change: the kind of change on the same room (or, for a room-level change, the same room). */
    private static function lineKey(array $line): string
    {
        return $line['kind'] . '|' . ($line['stay_id'] ? 's' . $line['stay_id'] : 'r' . ($line['room_id'] ?? ''));
    }

    private static function insert(array $rows): void
    {
        $now = now();
        $rows = array_map(fn (array $r) => $r + ['created_at' => $now], $rows);
        $mysql = DB::getDriverName() === 'mysql';
        // one writer at a time, so ids become visible in the order they are numbered: a page that has seen id 7 has also seen 6
        $locked = $mysql && (int) (DB::selectOne('select get_lock(?, 2) as l', ['cs_changes'])->l ?? 0) === 1;
        try {
            Change::insert($rows);
        } finally {
            $locked && DB::select('select release_lock(?)', ['cs_changes']);
        }
        random_int(1, 100) === 1 && self::prune();
    }

    private static function stayRoom(int $stayId): ?int
    {
        if (!array_key_exists($stayId, self::$stayRoom)) {
            self::$stayRoom[$stayId] = ($r = DB::table('cs_stays')->where('id', $stayId)->value('room_id')) ? (int) $r : null;
        }

        return self::$stayRoom[$stayId];
    }

    private static function roomNumber(?int $roomId): string
    {
        if (!$roomId) {
            return '?';
        }

        return self::$roomNumber[$roomId] ??= (string) (DB::table('cs_rooms')->where('id', $roomId)->value('number') ?? '?');
    }
}
