<?php

namespace App\Services\Sheet;

use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\DayClose;
use App\Models\Sheet\DayCloseLine;
use App\Models\Sheet\Payment;
use App\Models\Sheet\PushItem;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\Sheet\SyncRun;
use App\Models\Sheet\SyncWarning;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Day Close (night audit) of the Client Sheet. A close is a snapshot of one business day: rooms, money, one line per guest and a
 * list of checks. Opening balance (the previous close) + billed - collected is compared with the real closing balance, so changes
 * made to earlier days after they were closed show up. Closing never blocks edits (the Google Sheet sync keeps writing to past
 * stays); it records what the day looked like and flags any later drift.
 */
class DayCloser
{
    /** Guests who left longer ago than this are summed with one query instead of loaded (unless they had activity that day). */
    public const WINDOW_DAYS = 45;
    /** Most missed days closed in one catch-up. */
    public const CATCHUP_MAX = 31;
    /** Most guests listed under "changed since the previous close". */
    public const LIST_MAX = 50;

    // ------------------------------------------------------------------ schedule

    public static function enabled(): bool
    {
        return Setting::get('sheet_eod_enabled', '0') === '1';
    }

    /** The close time, "HH:MM" (24 hours). */
    public static function time(): string
    {
        $t = (string) Setting::get('sheet_eod_time', '03:00');

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) ? $t : '03:00';
    }

    public static function timezone(): string
    {
        $z = (string) Setting::get('sheet_eod_timezone', 'Africa/Kinshasa');

        return in_array($z, timezone_identifiers_list(), true) ? $z : 'Africa/Kinshasa';
    }

    /** The current moment on the hotel's clock. */
    public static function clock(?Carbon $now = null): Carbon
    {
        return ($now ?? now())->copy()->setTimezone(self::timezone());
    }

    /**
     * The latest business date that is due to be closed. A close time before noon (the audit runs after midnight) closes yesterday;
     * noon or later closes the same day.
     */
    public function dueDate(?Carbon $now = null): Carbon
    {
        $local = self::clock($now);
        [$h, $m] = array_map('intval', explode(':', self::time()));
        $passed = $local->gte($local->copy()->setTime($h, $m, 0));
        $sameDay = $h >= 12;
        $back = $passed ? ($sameDay ? 0 : 1) : ($sameDay ? 1 : 2);

        return Carbon::parse($local->copy()->startOfDay()->subDays($back)->toDateString())->startOfDay();
    }

    /** When the next automatic close happens, on the hotel's clock. */
    public function nextRun(?Carbon $now = null): Carbon
    {
        $local = self::clock($now);
        [$h, $m] = array_map('intval', explode(':', self::time()));
        $at = $local->copy()->setTime($h, $m, 0);

        return $local->gte($at) ? $at->addDay() : $at;
    }

    /** The business date a hand close or the picker may use at most: today on the hotel's clock. */
    public function today(?Carbon $now = null): Carbon
    {
        return Carbon::parse(self::clock($now)->toDateString())->startOfDay();
    }

    /**
     * Close what is due: the latest due day, plus any earlier days nobody closed (oldest first, at most CATCHUP_MAX).
     * Does nothing while the automatic close is off. Returns the closes it made.
     *
     * @return array<int, DayClose>
     */
    public function runDue(?Carbon $now = null): array
    {
        if (!self::enabled() || (int) Setting::get('sheet_eod_retry_after', '0') > time()) {
            return [];
        }
        $lock = Cache::lock('sheet-day-close', 600);
        if (!$lock->get()) {
            return [];
        }
        try {
            $due = $this->dueDate($now);
            $last = DayClose::max('business_date');
            $dates = [];
            if (!$last) {
                $dates[] = $due->copy();
            } else {
                for ($d = Carbon::parse($last)->addDay(); $d->lte($due); $d->addDay()) {
                    $dates[] = $d->copy();
                }
                $dates = array_slice($dates, -self::CATCHUP_MAX);
            }
            $made = [];
            foreach ($dates as $i => $date) {
                try {
                    $made[] = $this->close($date, null, $i === count($dates) - 1 ? 'auto' : 'catchup');
                    Setting::set('sheet_eod_error', '');
                    Setting::set('sheet_eod_retry_after', '0');
                } catch (\Throwable $e) {
                    report($e);
                    Setting::set('sheet_eod_error', mb_substr($date->toDateString() . ': ' . $e->getMessage(), 0, 250));
                    Setting::set('sheet_eod_retry_after', (string) (time() + 300));   // try again in five minutes, not every minute
                    break;
                }
            }
            if ($made) {
                Setting::set('sheet_eod_last_run_at', now()->toDateTimeString());
            }

            return $made;
        } finally {
            $lock->release();
        }
    }

    // ------------------------------------------------------------------ actions

    /** Close a business day: store its snapshot. Refuses a day that is closed already or lies in the future. */
    public function close(Carbon $date, ?User $by = null, string $method = 'manual'): DayClose
    {
        $date = $date->copy()->startOfDay();
        if ($date->gt($this->today())) {
            throw new \DomainException('A day that has not started yet cannot be closed.');
        }
        if (DayClose::whereDate('business_date', $date)->exists()) {
            throw new \DomainException($date->format('d M Y') . ' is already closed.');
        }

        return DB::transaction(function () use ($date, $by, $method) {
            $snap = $this->snapshot($date);
            $close = DayClose::create([
                'business_date' => $date->toDateString(), 'status' => 'closed', 'method' => $method, 'revision' => 1,
                'closed_at' => now(), 'closed_by' => $by?->id,
            ] + $snap['columns']);
            $this->storeLines($close, $snap['lines']);
            $this->revision($close, 'closed', $by, null, null, $close->headline());

            return $close;
        });
    }

    /** Take the snapshot again from the live data (after the underlying data was corrected). Keeps what it was before. */
    public function retake(DayClose $close, ?User $by, string $reason): DayClose
    {
        return DB::transaction(function () use ($close, $by, $reason) {
            $before = $close->headline();
            $snap = $this->snapshot($close->business_date);
            $close->fill($snap['columns'])->fill([
                'status' => 'closed', 'revision' => $close->revision + 1, 'closed_at' => now(), 'closed_by' => $by?->id,
                'reopened_at' => null, 'reopened_by' => null, 'reopen_reason' => null, 'reviewed_at' => null, 'reviewed_by' => null,
            ])->save();
            $close->lines()->delete();
            $this->storeLines($close, $snap['lines']);
            $this->revision($close, 'retaken', $by, $reason, $before, $close->headline());

            return $close->refresh();
        });
    }

    /** Mark a closed day as being corrected. Its figures stay as they were until it is re-taken. */
    public function reopen(DayClose $close, ?User $by, string $reason): DayClose
    {
        $close->update(['status' => 'reopened', 'reopened_at' => now(), 'reopened_by' => $by?->id, 'reopen_reason' => $reason, 'reviewed_at' => null, 'reviewed_by' => null]);
        $this->revision($close, 'reopened', $by, $reason);

        return $close;
    }

    public function review(DayClose $close, ?User $by): DayClose
    {
        $close->update(['reviewed_at' => now(), 'reviewed_by' => $by?->id]);
        $this->revision($close, 'reviewed', $by);

        return $close;
    }

    public function note(DayClose $close, ?User $by, ?string $note): DayClose
    {
        $before = ['note' => $close->note];
        $close->update(['note' => $note !== null && trim($note) !== '' ? trim($note) : null]);
        $this->revision($close, 'note', $by, null, $before, ['note' => $close->note]);

        return $close;
    }

    public function delete(DayClose $close): void
    {
        DB::transaction(function () use ($close) {
            $close->lines()->delete();
            DB::table('cs_day_close_revisions')->where('close_id', $close->id)->delete();
            $close->delete();
        });
    }

    private function revision(DayClose $close, string $action, ?User $by, ?string $reason = null, ?array $before = null, ?array $after = null): void
    {
        DB::table('cs_day_close_revisions')->insert([
            'close_id' => $close->id, 'revision' => $close->revision, 'action' => $action, 'user_id' => $by?->id, 'user_name' => $by?->name ?? 'The system',
            'reason' => $reason, 'before' => $before === null ? null : json_encode($before), 'after' => $after === null ? null : json_encode($after), 'created_at' => now(),
        ]);
    }

    private function storeLines(DayClose $close, array $lines): void
    {
        foreach (array_chunk($lines, 200) as $chunk) {
            DayCloseLine::insert(array_map(fn (array $l) => ['close_id' => $close->id] + $l, $chunk));
        }
    }

    // ------------------------------------------------------------------ snapshot

    /**
     * Everything a close stores for a business date, from the live data.
     *
     * @return array{columns: array, lines: array<int, array>}
     */
    public function snapshot(Carbon $date): array
    {
        $d = $date->copy()->startOfDay();
        $prev = $d->copy()->subDay();
        $windowStart = $d->copy()->subDays(self::WINDOW_DAYS);

        $rooms = Room::with('building')->whereHas('building', fn ($q) => $q->where('is_active', true))->get();

        // guests who had a charge or a payment on the day are always loaded, so their movement is never lost in the older sum
        $touched = Stay::query()
            ->whereHas('charges', fn ($q) => $q->whereDate('charged_on', $d))
            ->orWhereHas('allocations', fn ($q) => $q->whereHas('payment', fn ($p) => $p->whereDate('paid_on', $d)))
            ->pluck('id')->all();

        $stays = Stay::with(['room.building', 'company', 'charges', 'allocations.payment'])
            ->where('status', '!=', 'cancelled')
            ->where(function ($q) use ($d, $windowStart, $touched) {
                $q->where(fn ($w) => $w->whereDate('arrival_date', '<=', $d)
                    ->where(fn ($x) => $x->where('status', '!=', 'checked_out')->orWhereNull('checked_out_on')->orWhereDate('checked_out_on', '>=', $windowStart)->orWhereIn('id', $touched)))
                  // a guest who has not arrived yet but already paid a deposit (or was charged): that money is part of the day
                  ->orWhere(fn ($w) => $w->whereDate('arrival_date', '>', $d)
                    ->where(fn ($x) => $x->whereHas('charges', fn ($c) => $c->whereDate('charged_on', '<=', $d))
                        ->orWhereHas('allocations', fn ($a) => $a->whereHas('payment', fn ($p) => $p->whereDate('paid_on', '<=', $d)))));
            })
            ->get();

        $old = $this->olderGuests($d, $windowStart, $touched);

        $sum = array_fill_keys(['room', 'resto', 'laundry', 'other', 'billed', 'collected', 'closing', 'opening', 'outstanding', 'credit'], 0.0);
        $occupiedRooms = $pax = $arrivals = $departures = $noShows = $overdue = 0;
        $occupiedIds = [];
        $lines = [];
        $byBuilding = [];
        $prevDue = [];
        foreach ($stays as $s) {
            $f = $s->figures($d);
            $p = $s->figures($prev);
            $state = $this->state($s, $d);
            $soldToday = $f['days'] > $p['days'] && $s->status !== 'reserved';
            $dayBilled = round($f['total'] - $p['total'], 2);
            $dayPaid = round($f['paid'] - $p['paid'], 2);

            $sum['room'] += $f['room'] - $p['room'];
            $sum['resto'] += $f['resto'] - $p['resto'];
            $sum['laundry'] += $f['laundry'] - $p['laundry'];
            $sum['other'] += $f['other'] - $p['other'];
            $sum['billed'] += $dayBilled;
            $sum['collected'] += $dayPaid;
            $sum['closing'] += $f['due'];
            $sum['opening'] += $p['due'];
            $f['due'] > 0 ? $sum['outstanding'] += $f['due'] : $sum['credit'] += -$f['due'];
            $prevDue[$s->id] = $p['due'];

            if ($soldToday) {
                $occupiedIds[$s->room_id] = true;
                $pax += (int) $s->pax;
            }
            $state === 'checkin' && $arrivals++;
            $state === 'checkout' && $departures++;
            $state === 'noshow' && $noShows++;
            $state === 'overdue' && $overdue++;

            $b = $s->room?->building;
            $bid = $b?->id ?? 0;
            $byBuilding[$bid] ??= ['id' => $bid, 'name' => $b?->name ?? 'Unknown', 'occupied' => [], 'pax' => 0, 'room_revenue' => 0.0, 'extras' => 0.0, 'collected' => 0.0, 'due' => 0.0];
            if ($soldToday) {
                $byBuilding[$bid]['occupied'][$s->room_id] = true;
                $byBuilding[$bid]['pax'] += (int) $s->pax;
            }
            $byBuilding[$bid]['room_revenue'] += $f['room'] - $p['room'];
            $byBuilding[$bid]['extras'] += $f['charges'] - $p['charges'];
            $byBuilding[$bid]['collected'] += $dayPaid;
            $byBuilding[$bid]['due'] += $f['due'];

            if ($soldToday || in_array($state, ['noshow', 'overdue'], true) || abs($f['due']) > 0.004 || $state === 'checkin') {
                $lines[] = [
                    'stay_id' => $s->id, 'room_id' => $s->room_id, 'building_id' => $b?->id,
                    'room_label' => ($b?->tabLabel() ?? '?') . ' · ' . ($s->room?->number ?? '?'),
                    'guest_name' => mb_substr($s->displayName(), 0, 160), 'company_name' => $s->company?->name ? mb_substr($s->company->name, 0, 160) : null,
                    'state' => $state, 'pax' => (int) $s->pax, 'days' => $f['days'], 'rate' => (float) $s->rate,
                    'room' => $f['room'], 'resto' => $f['resto'], 'laundry' => $f['laundry'], 'other' => $f['other'], 'total' => $f['total'], 'paid' => $f['paid'], 'due' => $f['due'],
                    'day_billed' => $dayBilled, 'day_paid' => $dayPaid,
                ];
            }
        }

        // guests who left long ago: the same figures in one query, the same on both days
        $sum['closing'] += $old['owing'] - $old['credit'];
        $sum['opening'] += $old['owing'] - $old['credit'];
        $sum['outstanding'] += $old['owing'];
        $sum['credit'] += $old['credit'];

        $previousClose = DayClose::whereDate('business_date', $prev)->first();
        $opening = $previousClose ? (float) $previousClose->closing_due : $sum['opening'];
        $expected = $opening + $sum['billed'] - $sum['collected'];
        $difference = round($sum['closing'] - $expected, 2);

        $occupiedRooms = count($occupiedIds);
        $blocked = $rooms->filter(fn (Room $r) => $r->isBlocked() && !isset($occupiedIds[$r->id]))->count();
        $roomsTotal = $rooms->count();

        $buildings = [];
        $roomsByBuilding = $rooms->groupBy('building_id');
        foreach ($byBuilding as $bid => $b) {
            $buildings[$bid] = ['rooms' => $roomsByBuilding->get($bid, collect())->count()] + $b;
        }
        foreach ($roomsByBuilding as $bid => $rs) {
            $buildings[$bid] ??= ['id' => $bid, 'name' => $rs->first()->building?->name ?? 'Unknown', 'occupied' => [], 'pax' => 0, 'room_revenue' => 0.0, 'extras' => 0.0, 'collected' => 0.0, 'due' => 0.0, 'rooms' => $rs->count()];
        }
        $byBuildingOut = array_values(array_map(fn (array $b) => [
            'id' => $b['id'], 'name' => $b['name'], 'rooms' => $b['rooms'], 'occupied' => count($b['occupied']), 'pax' => $b['pax'],
            'room_revenue' => round($b['room_revenue'], 2), 'extras' => round($b['extras'], 2), 'collected' => round($b['collected'], 2), 'due' => round($b['due'], 2),
        ], $buildings));
        usort($byBuildingOut, fn ($a, $b) => strcmp($a['name'], $b['name']));

        $methods = Payment::query()->whereDate('paid_on', $d)->select('method', DB::raw('SUM(amount) as total'))->groupBy('method')->pluck('total', 'method')
            ->map(fn ($v) => round((float) $v, 2))->sortDesc()->all();
        $paymentsReceived = round(array_sum($methods), 2);

        $earlier = $previousClose ? $this->earlierChanges($previousClose, $prevDue) : ['count' => 0, 'items' => []];

        $columns = [
            'rooms_total' => $roomsTotal, 'rooms_occupied' => $occupiedRooms, 'rooms_blocked' => $blocked, 'rooms_empty' => max(0, $roomsTotal - $occupiedRooms - $blocked),
            'pax' => $pax, 'arrivals' => $arrivals, 'departures' => $departures, 'no_shows' => $noShows, 'overdue' => $overdue,
            'room_revenue' => round($sum['room'], 2), 'resto' => round($sum['resto'], 2), 'laundry' => round($sum['laundry'], 2), 'other' => round($sum['other'], 2),
            'billed' => round($sum['billed'], 2), 'collected' => round($sum['collected'], 2),
            'opening_due' => round($opening, 2), 'closing_due' => round($sum['closing'], 2), 'expected_closing' => round($expected, 2), 'difference' => $difference,
            'outstanding' => round($sum['outstanding'], 2), 'credit' => round($sum['credit'], 2),
            'opening_source' => $previousClose ? 'frozen' : 'live',
            'payments_by_method' => $methods, 'by_building' => $byBuildingOut,
            'earlier_changes' => $earlier,
        ];

        $checks = $this->checks($d, $stays, $lines, $columns, $paymentsReceived, $previousClose);
        $columns['checks'] = $checks;
        $columns['issues'] = count(array_filter($checks, fn (array $c) => $c['level'] !== 'ok'));
        $columns['sync'] = $this->syncState();

        return ['columns' => $columns, 'lines' => $lines];
    }

    /** The state of a stay on a business date (the Daily Sheet's own `state()` looks at today; this one looks at that day). */
    public function state(Stay $s, Carbon $d): string
    {
        if ($s->arrival_date->gt($d)) {
            return 'expected';   // not due yet (only here because it already has a deposit or a charge)
        }
        if ($s->status === 'reserved') {
            return 'noshow';
        }
        $left = $s->status === 'checked_out' ? $s->checked_out_on : null;
        if ($left && $left->lt($d)) {
            return 'left';
        }
        if ($left && $left->isSameDay($d)) {
            return 'checkout';
        }
        if ($s->arrival_date->isSameDay($d)) {
            return 'checkin';
        }
        if ($s->planned_departure) {
            if ($s->planned_departure->isSameDay($d)) {
                return 'departing';
            }
            if ($s->planned_departure->lt($d)) {
                return 'overdue';
            }
        }

        return 'continue';
    }

    /** Guests who left before the window: billed, paid, owing and credit as of the day, summed in the database. */
    private function olderGuests(Carbon $d, Carbon $windowStart, array $touched): array
    {
        $incl = Stay::inclusiveDays() ? 1 : 0;
        $skip = $touched ? 'AND s.id NOT IN (' . implode(',', array_map('intval', $touched)) . ')' : '';
        $row = DB::selectOne("
            SELECT COALESCE(SUM(CASE WHEN billed - paid > 0.004 THEN billed - paid ELSE 0 END), 0) AS owing,
                   COALESCE(SUM(CASE WHEN billed - paid < -0.004 THEN paid - billed ELSE 0 END), 0) AS credit
            FROM (
                SELECT (CASE WHEN s.checked_out_on >= s.arrival_date THEN (DATEDIFF(" . Stay::sqlLastDay('s.checked_out_on', 's.arrival_date') . ", s.arrival_date) + ?) * s.rate ELSE 0 END)
                       + COALESCE((SELECT SUM(c.amount) FROM cs_charges c WHERE c.stay_id = s.id AND c.charged_on <= ?), 0) AS billed,
                       COALESCE((SELECT SUM(a.amount) FROM cs_payment_allocations a JOIN cs_payments p ON p.id = a.payment_id WHERE a.stay_id = s.id AND p.paid_on <= ?), 0) AS paid
                FROM cs_stays s
                WHERE s.status = 'checked_out' AND s.checked_out_on IS NOT NULL AND s.checked_out_on < ? AND s.arrival_date <= ? {$skip}
            ) t
        ", [$incl, $d->toDateString(), $d->toDateString(), $windowStart->toDateString(), $d->toDateString()]);

        return ['owing' => round((float) ($row->owing ?? 0), 2), 'credit' => round((float) ($row->credit ?? 0), 2)];
    }

    /**
     * Guests whose balance, as of the day before, is not what the previous close stored: someone changed an earlier day after it closed.
     *
     * @param array<int, float> $nowDue stay id => balance as of the previous day, from live data
     */
    private function earlierChanges(DayClose $previous, array $nowDue): array
    {
        $was = $previous->lines()->get()->keyBy('stay_id');
        $items = [];
        foreach ($nowDue as $stayId => $due) {
            $old = (float) ($was->get($stayId)->due ?? 0);
            if (abs($old - $due) > 0.004) {
                $items[$stayId] = ['stay_id' => $stayId, 'was' => round($old, 2), 'now' => round($due, 2)];
            }
        }
        // guests the previous close had a balance for that are no longer in the live set: deleted, cancelled or moved to the older sum
        $missing = $was->keys()->filter(fn ($id) => $id && !isset($nowDue[$id]))->all();
        if ($missing) {
            $stillThere = Stay::whereIn('id', $missing)->where('status', '!=', 'cancelled')->pluck('id')->flip();
            foreach ($missing as $id) {
                $old = (float) $was->get($id)->due;
                if (!isset($stillThere[$id]) && abs($old) > 0.004) {
                    $items[$id] = ['stay_id' => $id, 'was' => round($old, 2), 'now' => 0.0];
                }
            }
        }
        $labels = $was->mapWithKeys(fn ($l) => [$l->stay_id => [$l->room_label, $l->guest_name]]);
        $need = array_diff(array_keys($items), $labels->keys()->all());
        if ($need) {
            Stay::with('room.building')->whereIn('id', $need)->get()->each(function (Stay $s) use (&$labels) {
                $labels[$s->id] = [($s->room?->building?->tabLabel() ?? '?') . ' · ' . ($s->room?->number ?? '?'), $s->displayName()];
            });
        }
        $out = [];
        foreach ($items as $id => $it) {
            [$room, $guest] = $labels[$id] ?? ['?', 'Deleted guest'];
            $out[] = $it + ['room' => $room, 'guest' => $guest];
        }
        usort($out, fn ($a, $b) => abs($b['now'] - $b['was']) <=> abs($a['now'] - $a['was']));

        return ['count' => count($out), 'items' => array_slice($out, 0, self::LIST_MAX)];
    }

    // ------------------------------------------------------------------ checks

    /**
     * The audit's exception list. Each check: key, label, level (ok | warn | bad), count, detail and up to ten examples.
     *
     * @param \Illuminate\Support\Collection $stays
     */
    private function checks(Carbon $d, $stays, array $lines, array $c, float $paymentsReceived, ?DayClose $previousClose): array
    {
        $cur = Setting::get('currency_symbol', '$');
        $money = fn (float $v) => ($v < 0 ? '−' : '') . $cur . number_format(abs($v), 2);
        $label = fn (Stay $s) => ($s->room?->building?->tabLabel() ?? '?') . ' ' . ($s->room?->number ?? '?') . ' · ' . $s->displayName();
        $out = [];
        $add = function (string $key, string $title, string $level, int $count, string $detail, array $examples = []) use (&$out) {
            $out[] = ['key' => $key, 'label' => $title, 'level' => $level, 'count' => $count, 'detail' => $detail, 'examples' => array_slice($examples, 0, 10)];
        };
        $plural = fn (int $n, string $one, string $many) => $n . ' ' . ($n === 1 ? $one : $many);

        // 1. one room, two guests that night
        $nightOf = $stays->filter(fn (Stay $s) => in_array($this->state($s, $d), ['checkin', 'continue', 'departing', 'overdue'], true))->groupBy('room_id')->filter(fn ($g) => $g->count() > 1);
        $add('double', 'One guest per room', $nightOf->isEmpty() ? 'ok' : 'bad', $nightOf->count(),
            $nightOf->isEmpty() ? 'No room has two guests at the same time.' : $plural($nightOf->count(), 'room has', 'rooms have') . ' more than one guest recorded for the night.',
            $nightOf->map(fn ($g) => $label($g->first()) . ' (+' . ($g->count() - 1) . ')')->values()->all());

        // 2. should have left
        $over = $stays->filter(fn (Stay $s) => $this->state($s, $d) === 'overdue');
        $add('overdue', 'Departures on time', $over->isEmpty() ? 'ok' : 'warn', $over->count(),
            $over->isEmpty() ? 'Everybody due to leave has left.' : $plural($over->count(), 'guest is', 'guests are') . ' still in the room after the planned departure.',
            $over->map($label)->values()->all());

        // 3. never arrived
        $no = $stays->filter(fn (Stay $s) => $this->state($s, $d) === 'noshow');
        $add('noshow', 'Arrivals', $no->isEmpty() ? 'ok' : 'warn', $no->count(),
            $no->isEmpty() ? 'Every expected guest has arrived.' : $plural($no->count(), 'reserved guest has', 'reserved guests have') . ' not arrived.',
            $no->map($label)->values()->all());

        // 4. left owing
        $owing = $stays->filter(fn (Stay $s) => $this->state($s, $d) === 'checkout' && $s->figures($d)['due'] > 0.004);
        $add('owing', 'Guests who left', $owing->isEmpty() ? 'ok' : 'warn', $owing->count(),
            $owing->isEmpty() ? 'Everybody who left today has settled.' : $plural($owing->count(), 'guest', 'guests') . ' left with ' . $money((float) $owing->sum(fn (Stay $s) => $s->figures($d)['due'])) . ' still to collect.',
            $owing->map(fn (Stay $s) => $label($s) . ' · ' . $money($s->figures($d)['due']))->values()->all());

        // 5. credits
        $credit = collect($lines)->filter(fn ($l) => $l['due'] < -0.004);
        $add('credit', 'Balances in credit', $credit->isEmpty() ? 'ok' : 'warn', $credit->count(),
            $credit->isEmpty() ? 'Nobody has paid more than they owe.' : $plural($credit->count(), 'guest has', 'guests have') . ' paid ' . $money((float) -$credit->sum('due')) . ' more than billed.',
            $credit->map(fn ($l) => $l['room_label'] . ' · ' . $l['guest_name'] . ' · ' . $money(-$l['due']))->values()->all());

        // 6. no rate / no pax on a guest we bill
        $bad = $stays->filter(fn (Stay $s) => in_array($this->state($s, $d), ['checkin', 'continue', 'departing', 'overdue', 'checkout'], true) && ((float) $s->rate <= 0 || (int) $s->pax < 1));
        $add('data', 'Rates and guest counts', $bad->isEmpty() ? 'ok' : 'warn', $bad->count(),
            $bad->isEmpty() ? 'Every guest in a room has a rate and a head count.' : $plural($bad->count(), 'guest has', 'guests have') . ' no rate or no head count.',
            $bad->map($label)->values()->all());

        // 7. money received is spread over guests
        $gap = round($paymentsReceived - (float) $c['collected'], 2);
        $add('payments', 'Payments received', abs($gap) > 0.004 ? 'warn' : 'ok', abs($gap) > 0.004 ? 1 : 0,
            abs($gap) > 0.004 ? 'Payments entered today total ' . $money($paymentsReceived) . ' but ' . $money((float) $c['collected']) . ' is on guests: ' . $money(abs($gap)) . ' is not spread over a guest.' : 'All ' . $money($paymentsReceived) . ' received is on guests.');

        // 8. the roll-forward
        $diff = (float) $c['difference'];
        $changed = (int) ($c['earlier_changes']['count'] ?? 0);
        if ($c['opening_source'] === 'live') {
            $first = !DayClose::whereDate('business_date', '<', $d)->exists();
            $add('rollforward', 'Matches the previous close', $first ? 'ok' : 'warn', 0, $first
                ? 'This is the first close, so there is nothing to compare with yet: the opening balance is taken from live data.'
                : 'The day before was not closed, so the opening balance is taken from live data and cannot be compared with a frozen one.');
        } else {
            $add('rollforward', 'Matches the previous close', abs($diff) > 0.004 || $changed ? 'bad' : 'ok', max($changed, abs($diff) > 0.004 ? 1 : 0),
                abs($diff) > 0.004 || $changed
                    ? 'Earlier days were changed after they closed: the closing balance is ' . $money(abs($diff)) . ($diff > 0 ? ' higher' : ' lower') . ' than opening + billed - collected.'
                    : 'Opening balance + billed - collected equals the closing balance.',
                collect($c['earlier_changes']['items'] ?? [])->map(fn ($i) => $i['room'] . ' · ' . $i['guest'] . ' · ' . $money($i['was']) . ' → ' . $money($i['now']))->all());
        }

        // 9. Google Sheet
        $sync = $this->syncState();
        if ($sync['connected']) {
            $problems = [];
            $sync['error'] && $problems[] = 'the last sync failed (' . $sync['error'] . ')';
            $sync['warnings'] > 0 && $problems[] = $plural($sync['warnings'], 'row removed from the sheet needs', 'rows removed from the sheet need') . ' attention';
            $sync['queued'] > 0 && $problems[] = $plural($sync['queued'], 'change is', 'changes are') . ' still waiting to be sent to the sheet';
            $add('sheet', 'Google Sheet in step', $problems ? 'warn' : 'ok', count($problems),
                $problems ? ucfirst(implode('; ', $problems)) . '.' : 'The Google Sheet and the system agree' . ($sync['last_ok_at'] ? ' (last read ' . $sync['last_ok_at'] . ').' : '.'));
        }

        return $out;
    }

    /** What the Google Sheet connection looks like now, kept with the close. */
    public function syncState(): array
    {
        $connected = Setting::get('sheet_google_id', '') !== '';
        $lastOk = $connected ? SyncRun::where('status', 'ok')->orWhere('status', 'unchanged')->orderByDesc('id')->first() : null;

        return [
            'connected' => $connected,
            'error'     => $connected ? (mb_substr((string) Setting::get('sheet_sync_error', ''), 0, 160) ?: null) : null,
            'warnings'  => $connected ? SyncWarning::open()->count() : 0,
            'queued'    => $connected && Setting::get('sheet_push_mode', 'off') === 'on' ? PushItem::pending()->count() : 0,
            'last_ok_at' => $lastOk?->finished_at?->format('d M H:i') ?? $lastOk?->started_at?->format('d M H:i'),
        ];
    }

    // ------------------------------------------------------------------ compare with live data

    /**
     * Compare a closed day with the live data: which headline figures and which guests differ now. Returns
     * ['same' => bool, 'totals' => [label => [then, now]], 'guests' => [...up to LIST_MAX], 'guest_count' => n].
     */
    public function drift(DayClose $close): array
    {
        $live = $this->snapshot($close->business_date);
        $c = $live['columns'];
        $totals = [];
        foreach (['rooms_occupied' => 'Rooms occupied', 'room_revenue' => 'Room revenue', 'billed' => 'Billed that day', 'collected' => 'Collected that day', 'closing_due' => 'Closing balance'] as $k => $label) {
            $then = (float) $close->{$k};
            $now = (float) $c[$k];
            if (abs($then - $now) > 0.004) {
                $totals[$label] = [$then, $now, $k !== 'rooms_occupied'];
            }
        }
        $was = $close->lines()->get()->keyBy('stay_id');
        $now = collect($live['lines'])->keyBy('stay_id');
        $guests = [];
        foreach ($now as $id => $l) {
            $old = $was->get($id);
            $oldDue = (float) ($old->due ?? 0);
            $oldBilled = (float) ($old->total ?? 0);
            $oldPaid = (float) ($old->paid ?? 0);
            if (abs($oldDue - $l['due']) > 0.004 || abs($oldBilled - $l['total']) > 0.004 || abs($oldPaid - $l['paid']) > 0.004) {
                $guests[] = ['room' => $l['room_label'], 'guest' => $l['guest_name'], 'was' => $oldDue, 'now' => (float) $l['due'], 'kind' => $old ? 'changed' : 'added'];
            }
        }
        foreach ($was as $id => $old) {
            if (!$now->has($id) && abs((float) $old->due) > 0.004) {
                $guests[] = ['room' => $old->room_label, 'guest' => $old->guest_name, 'was' => (float) $old->due, 'now' => 0.0, 'kind' => 'removed'];
            }
        }
        usort($guests, fn ($a, $b) => abs($b['now'] - $b['was']) <=> abs($a['now'] - $a['was']));

        return ['same' => !$totals && !$guests, 'totals' => $totals, 'guests' => array_slice($guests, 0, self::LIST_MAX), 'guest_count' => count($guests)];
    }
}
