<?php

namespace App\Services\Sheet;

use App\Models\Company;
use App\Models\Sheet\Building;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Room;
use App\Models\Sheet\Status;
use App\Models\Sheet\Stay;
use App\Models\Sheet\Tag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;

/**
 * Analytics → Daily Sheet report: the filters, the listed stays and their insights.
 *
 * Money is never worked out here: each row is a company statement row (CompanyStatements::rows) and the figures of the period are
 * Stay::figuresWithin(), and the two status words are the Daily Sheet's own (SheetService). Billed and days are counted inside the
 * period (when the dates mean "stayed in", or are left on All), up to today; Paid and Due are the stay's real balance and are never cut.
 */
class DailySheetReport
{
    /** What the two dates pick. Left blank (All), a stay counts if any of the three is true. */
    public const BASES = ['stayed' => 'Stayed in the period', 'arrived' => 'Arrived in the period', 'left' => 'Checked out in the period'];

    public const BALANCES = ['owing' => 'With a balance due', 'settled' => 'Settled', 'credit' => 'In credit'];

    public const INVOICED = ['none' => 'Not invoiced', 'part' => 'Part invoiced', 'full' => 'Invoiced'];

    public const EXTRAS = ['any' => 'With any extras', 'resto' => 'With restaurant', 'laundry' => 'With laundry', 'other' => 'With other charges', 'none' => 'No extras'];

    /** Room statuses a guest's row can show (EMPTY and BLOCK describe rooms, not guests). */
    private const ROOM_KEYS = ['checkin', 'continue', 'checkout', 'latecheckout', 'overdue', 'notarrived'];

    /** Stay statuses listed when none is ticked: the ones a company statement counts. */
    public const DEFAULT_STAY = ['in_house', 'checked_out'];

    /** Sortable columns and the direction each starts in. */
    public const SORTS = ['guest' => 'asc', 'company' => 'asc', 'room' => 'asc', 'arrival' => 'asc', 'days' => 'desc', 'rate' => 'desc', 'charge' => 'desc', 'extras' => 'desc', 'billed' => 'desc', 'paid' => 'desc', 'due' => 'desc'];

    public const MAX_DAYS = 731;

    public function __construct(private CompanyStatements $statements, private SheetService $sheet) {}

    // ---- the filters

    /** The query string cleaned: anything that is not offered is dropped. */
    public function filters(Request $r): array
    {
        $text = fn (string $k) => is_string($r->query($k)) ? trim($r->query($k)) : '';
        $one = fn (string $k, array $offered) => array_key_exists($text($k), $offered) ? $text($k) : '';
        $many = fn (string $k, callable $ok) => array_values(array_unique(array_filter((array) $r->query($k, []), fn ($v) => is_string($v) && $ok($v))));
        $number = fn (string $k) => is_numeric($text($k)) ? (float) $text($k) : null;

        $sort = $one('sort', self::SORTS) ?: 'arrival';
        $rooms = $this->roomStatuses();
        $pays = $this->payStatuses();

        return [
            'from'        => $r->boolean('run') ? $text('from') : today()->startOfMonth()->toDateString(),
            'to'          => $r->boolean('run') ? $text('to') : today()->toDateString(),
            'basis'       => $one('basis', self::BASES),
            'companies'   => $many('companies', fn ($v) => in_array($v, ['individual', 'companies'], true) || ctype_digit($v)),
            'stay'        => $many('stay', fn ($v) => array_key_exists($v, Stay::STATUS_LABELS)) ?: self::DEFAULT_STAY,
            'room_status' => $many('room_status', fn ($v) => $rooms->has($v)),
            'pay_status'  => $many('pay_status', fn ($v) => $pays->has($v)),
            'balance'     => $one('balance', self::BALANCES),
            'invoiced'    => $one('invoiced', self::INVOICED),
            'extras'      => $one('extras', self::EXTRAS),
            'method'      => $one('method', Payment::methods()),
            'building'    => $many('building', 'ctype_digit'),
            'tag'         => $many('tag', 'ctype_digit'),
            'rate_min'    => $number('rate_min'),
            'rate_max'    => $number('rate_max'),
            'q'           => mb_substr($text('q'), 0, 80),
            'insights'    => $r->boolean('insights'),
            'sort'        => $sort,
            'dir'         => in_array($text('dir'), ['asc', 'desc'], true) ? $text('dir') : self::SORTS[$sort],
        ];
    }

    /** Whether days and billed are only those inside the dates. "Arrived" and "Checked out" count whole stays. */
    public function cutsToPeriod(array $f): bool
    {
        return in_array($f['basis'], ['', 'stayed'], true);
    }

    /** What stops the report from being made (the dates). */
    public function problems(array $f): MessageBag
    {
        $v = Validator::make($f, [
            'from' => ['required', 'date_format:Y-m-d'],
            'to'   => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], [
            'from.required' => 'Choose the date the report starts on.',
            'to.required'   => 'Choose the date the report ends on.',
            'from.date_format' => 'The start date is not a date.',
            'to.date_format'   => 'The end date is not a date.',
            'to.after_or_equal' => 'The end date is before the start date.',
        ]);
        $errors = $v->errors();
        if ($errors->isEmpty() && Carbon::parse($f['from'])->diffInDays(Carbon::parse($f['to'])) >= self::MAX_DAYS) {
            $errors->add('to', 'A report covers at most two years.');
        }

        return $errors;
    }

    /** value => status, for the Rooms status boxes: the worked-out ones, then the custom ones. */
    public function roomStatuses(): Collection
    {
        return collect(self::ROOM_KEYS)->map(fn ($k) => Status::key('room', $k))
            ->concat(Status::cached()->filter(fn (Status $s) => $s->kind === 'room' && $s->key === null && $s->is_active))
            ->mapWithKeys(fn (Status $s) => [self::value($s) => $s]);
    }

    /** value => status, for the Payment status boxes. */
    public function payStatuses(): Collection
    {
        return collect(['due', 'paid', 'refund'])->map(fn ($k) => Status::key('payment', $k))
            ->concat(Status::cached()->filter(fn (Status $s) => $s->kind === 'payment' && $s->key === null && $s->is_active))
            ->mapWithKeys(fn (Status $s) => [self::value($s) => $s]);
    }

    /** A system status is asked for by its key, a custom one by its id. */
    private static function value(Status $s): string
    {
        return $s->key ?? (string) $s->id;
    }

    /** Everything the filter form offers. */
    public function options(): array
    {
        return [
            'companies'    => Company::orderBy('name')->get(['id', 'name']),
            'buildings'    => Building::active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'code']),
            'tags'         => Tag::has('rooms')->orderBy('name')->get(['id', 'name']),
            'roomStatuses' => $this->roomStatuses(),
            'payStatuses'  => $this->payStatuses(),
            'methods'      => Payment::methods(),
        ];
    }

    // ---- the list

    /** Every listed stay, filtered and sorted: a statement row plus 'p' (the period's figures), 'room' and 'pay' (the status words). */
    public function rows(array $f): Collection
    {
        $from = Carbon::parse($f['from'])->startOfDay();
        $to = Carbon::parse($f['to'])->startOfDay();
        $today = today();
        $stays = $this->query($f, $from, $to)->orderBy('arrival_date')->orderBy('id')->get();
        $cut = $this->cutsToPeriod($f);

        $rows = $this->statements->rows($stays, $today)->map(function (array $r) use ($cut, $from, $to, $today) {
            $s = $r['stay'];
            $r['p'] = $s->figuresWithin($today, $cut ? $from : null, $cut ? $to : null);
            $r['room'] = $this->roomStatus($s, $r['fig'], $today);
            $nothing = abs($r['fig']['total']) <= 0.004 && abs($r['fig']['paid']) <= 0.004 && !$s->payment_status_id;
            $r['pay'] = $nothing ? null : $this->sheet->payStatus(['stay' => $s, 'fig' => $r['fig']]);

            return $r;
        })->filter(fn (array $r) => $this->matches($r, $f));

        return $this->sort($rows, $f['sort'], $f['dir']);
    }

    /** What the database can narrow: the stays of the dates, their state, company, room and rate. */
    private function query(array $f, Carbon $from, Carbon $to): Builder
    {
        $range = [$from->toDateString(), $to->toDateString()];
        $ids = array_values(array_filter($f['companies'], 'ctype_digit'));

        // stayed: left, with a billed day in the period; in the house, still here (or planned to be) when it starts; booked or cancelled, due to arrive in it
        $stayed = fn ($q) => $q->whereDate('arrival_date', '<=', $range[1])->where(function ($w) use ($from, $range) {
            $w->where(fn ($x) => $x->where('status', 'checked_out')->whereRaw(Stay::sqlLastDay() . ' >= ?', [$range[0]]))
                ->orWhere(fn ($x) => $x->where('status', 'in_house')->when($from->gt(today()), fn ($y) => $y->whereDate('planned_departure', '>=', $range[0])))
                ->orWhere(fn ($x) => $x->whereIn('status', ['reserved', 'cancelled'])->whereDate('arrival_date', '>=', $range[0]));
        });
        $arrived = fn ($q) => $q->whereDate('arrival_date', '>=', $range[0])->whereDate('arrival_date', '<=', $range[1]);
        $left = fn ($q) => $q->where('status', 'checked_out')->whereDate('checked_out_on', '>=', $range[0])->whereDate('checked_out_on', '<=', $range[1]);

        return Stay::with(['room.building', 'room.tags', 'company', 'charges', 'allocations.payment', 'factures', 'invoices', 'people'])
            ->whereIn('status', $f['stay'])
            ->where(match ($f['basis']) {
                'stayed'  => $stayed,
                'arrived' => $arrived,
                'left'    => $left,
                default   => fn ($q) => $q->where($stayed)->orWhere($arrived)->orWhere($left),
            })
            ->when($f['companies'], fn ($q) => $q->where(function ($w) use ($f, $ids) {
                $w->whereRaw('0 = 1');
                if (in_array('individual', $f['companies'], true)) {
                    $w->orWhereNull('company_id');
                }
                if (in_array('companies', $f['companies'], true)) {
                    $w->orWhereNotNull('company_id');
                }
                if ($ids) {
                    $w->orWhereIn('company_id', $ids);
                }
            }))
            ->when($f['building'], fn ($q) => $q->whereHas('room', fn ($r) => $r->whereIn('building_id', $f['building'])))
            ->when($f['tag'], fn ($q) => $q->whereHas('room.tags', fn ($t) => $t->whereIn('cs_tags.id', $f['tag'])))
            ->when($f['rate_min'] !== null, fn ($q) => $q->where('rate', '>=', $f['rate_min']))
            ->when($f['rate_max'] !== null, fn ($q) => $q->where('rate', '<=', $f['rate_max']));
    }

    /**
     * The Rooms status word the Daily Sheet gives the guest: today's, except that a guest who has left keeps the word of the day they
     * left and a booking still ahead the word of the day it is for. A cancelled stay has none.
     */
    private function roomStatus(Stay $s, array $fig, Carbon $today): ?Status
    {
        if ($s->status === 'cancelled') {
            return null;
        }
        $day = match (true) {
            $s->status === 'checked_out' && $s->checked_out_on && $s->checked_out_on->lte($today) => $s->checked_out_on,
            $s->status === 'reserved' && $s->arrival_date->gt($today) => $s->arrival_date,
            default => $today,
        };

        return $this->sheet->roomStatus(['stay' => $s, 'fig' => $fig, 'state' => $s->state($day->copy())]);
    }

    /** The filters that need the worked-out figures or words. */
    private function matches(array $r, array $f): bool
    {
        $s = $r['stay'];
        $due = $r['fig']['due'];

        if ($f['room_status'] && !($r['room'] && in_array(self::value($r['room']), $f['room_status'], true))) {
            return false;
        }
        if ($f['pay_status'] && !($r['pay'] && in_array(self::value($r['pay']), $f['pay_status'], true))) {
            return false;
        }
        $balanceOk = match ($f['balance']) {
            'owing'   => $due > 0.004,
            'settled' => abs($due) <= 0.004 && $r['pay'] !== null,
            'credit'  => $due < -0.004,
            default   => true,
        };
        if (!$balanceOk || ($f['invoiced'] !== '' && $r['billing'] !== $f['invoiced'])) {
            return false;
        }
        $extrasOk = match ($f['extras']) {
            ''     => true,
            'any'  => $r['p']['charges'] > 0.004,
            'none' => $r['p']['charges'] <= 0.004,
            default => $r['p'][$f['extras']] > 0.004,
        };
        if (!$extrasOk) {
            return false;
        }
        if ($f['method'] !== '' && !$s->allocations->contains(fn ($a) => $a->payment && $a->payment->method === $f['method'] && (float) $a->amount > 0)) {
            return false;
        }
        if ($f['q'] === '') {
            return true;
        }
        $hay = implode(' ', [$s->guest_name, $s->people->pluck('name')->implode(' '), $s->room->number, $s->factures->pluck('number')->implode(' '), $s->company->name ?? 'individual']);

        return str_contains(mb_strtolower($hay), mb_strtolower($f['q']));
    }

    private function sort(Collection $rows, string $sort, string $dir): Collection
    {
        $key = fn (array $r) => match ($sort) {
            'guest'   => mb_strtolower($r['stay']->guest_name),
            'company' => mb_strtolower($r['stay']->company->name ?? 'individual'),
            'room'    => $r['stay']->room->building->tabLabel() . ' ' . $r['stay']->room->number,
            'days'    => $r['p']['days'],
            'rate'    => (float) $r['stay']->rate,
            'charge'  => $r['p']['room'],
            'extras'  => $r['p']['charges'],
            'billed'  => $r['p']['total'],
            'paid'    => $r['fig']['paid'],
            'due'     => $r['fig']['due'],
            default   => $r['stay']->arrival_date->timestamp,
        };

        return ($dir === 'desc' ? $rows->sortByDesc($key, SORT_NATURAL | SORT_FLAG_CASE) : $rows->sortBy($key, SORT_NATURAL | SORT_FLAG_CASE))->values();
    }

    /** Totals of every listed stay. `due` is net (owing less credit), so it is the sum of the Due column. */
    public function totals(Collection $rows): array
    {
        $sum = fn (callable $v) => round($rows->sum($v), 2);

        return [
            'stays'  => $rows->count(),
            'guests' => (int) $rows->sum(fn ($r) => $r['stay']->pax),
            'days'   => (int) $rows->sum(fn ($r) => $r['p']['days']),
            'room'   => $sum(fn ($r) => $r['p']['room']),
            'extras' => $sum(fn ($r) => $r['p']['charges']),
            'billed' => $sum(fn ($r) => $r['p']['total']),
            'paid'   => $sum(fn ($r) => $r['fig']['paid']),
            'due'    => $sum(fn ($r) => $r['fig']['due']),
            'owing'  => $sum(fn ($r) => max(0, $r['fig']['due'])),
            'credit' => $sum(fn ($r) => max(0, -$r['fig']['due'])),
        ];
    }

    // ---- the download

    private const CSV_HEAD = ['Guest', 'Also in the room', 'Company', 'Building', 'Room', 'Arrival', 'Checked out', 'Planned departure', 'Stay', 'Days', 'Rate',
        'Room charge', 'Restaurant', 'Laundry', 'Other', 'Extras', 'Billed', 'Paid', 'Due', 'Rooms status', 'Payment status', 'Factures'];

    /** The listed rows as lines of a spreadsheet, the head first. */
    public function csvLines(Collection $rows): array
    {
        $money = fn ($v) => number_format((float) $v, 2, '.', '');
        // a spreadsheet runs a cell that starts like a formula: names and numbers typed by people stay text
        $text = fn (?string $v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;

        return [self::CSV_HEAD, ...$rows->map(function (array $r) use ($money, $text) {
            $s = $r['stay'];

            return [
                $text($s->displayName()), $text($s->people->pluck('name')->implode(', ')), $text($s->company->name ?? 'Individual'),
                $text($s->room->building->tabLabel()), $text($s->room->number),
                $s->arrival_date->toDateString(), $s->checked_out_on?->toDateString(), $s->planned_departure?->toDateString(),
                Stay::STATUS_LABELS[$s->status] ?? $s->status, $r['p']['days'], $money($s->rate),
                $money($r['p']['room']), $money($r['p']['resto']), $money($r['p']['laundry']), $money($r['p']['other']), $money($r['p']['charges']), $money($r['p']['total']),
                $money($r['fig']['paid']), $money($r['fig']['due']), $text($r['room']?->name), $text($r['pay']?->name), $text($s->factures->pluck('number')->implode(', ')),
            ];
        })->all()];
    }

    // ---- the insights

    public function insights(Collection $rows, array $f): array
    {
        $totals = $this->totals($rows);
        [$series, $roomDays, $dayCount] = $this->series($rows, $f);

        $capacity = 0;
        if ($this->cutsToPeriod($f)) {
            $capacity = $dayCount * Room::whereHas('building', fn ($q) => $q->where('is_active', true)->when($f['building'], fn ($b) => $b->whereIn('id', $f['building'])))
                ->when($f['tag'], fn ($q) => $q->whereHas('tags', fn ($t) => $t->whereIn('cs_tags.id', $f['tag'])))->count();
        }

        return [
            'kpi' => [
                'billed'    => $totals['billed'],
                'paid'      => $totals['paid'],
                'due'       => $totals['owing'],
                'credit'    => $totals['credit'],
                'stays'     => $totals['stays'],
                'guests'    => $totals['guests'],
                'days'      => $totals['days'],
                'rate'      => $totals['days'] ? round($totals['room'] / $totals['days'], 2) : null,
                'length'    => $totals['stays'] ? round($totals['days'] / $totals['stays'], 1) : null,
                'occupancy' => $capacity ? round($roomDays / $capacity * 100, 1) : null,
            ],
            'series'     => $series,
            'mix'        => $this->bars(collect([
                'Room'       => $totals['room'],
                'Restaurant' => $rows->sum(fn ($r) => $r['p']['resto']),
                'Laundry'    => $rows->sum(fn ($r) => $r['p']['laundry']),
                'Other'      => $rows->sum(fn ($r) => $r['p']['other']),
            ])),
            'companies'  => $this->topCompanies($rows),
            'buildings'  => $this->bars($rows->groupBy(fn ($r) => $r['stay']->room->building->tabLabel())->map(fn ($g) => $g->sum(fn ($r) => $r['p']['total']))->sortDesc()),
            'methods'    => $this->bars($this->received($rows, $f)),
            'ageing'     => $this->bars(collect($this->statements->summarise($rows)['buckets'])->mapWithKeys(fn ($v, $k) => [CompanyStatements::BUCKETS[$k] => $v])),
            'roomStatus' => $this->split($rows, 'room'),
            'payStatus'  => $this->split($rows, 'pay'),
        ];
    }

    /** label => amount as bars, leaving out what is nothing. */
    private function bars(Collection $values): array
    {
        return $values->map(fn ($v) => round($v, 2))->filter(fn ($v) => abs($v) > 0.004)
            ->map(fn ($v, $label) => ['label' => (string) $label, 'value' => $v])->values()->all();
    }

    /** The eight biggest by billed, the rest folded together. */
    private function topCompanies(Collection $rows): array
    {
        $all = $rows->groupBy(fn ($r) => $r['stay']->company->name ?? 'Individual guests')->map(fn ($g) => $g->sum(fn ($r) => $r['p']['total']))->sortDesc();
        $top = $all->take(8);
        if ($all->count() > 8) {
            $top->put(($all->count() - 8) . ' others', $all->slice(8)->sum());
        }

        return $this->bars($top);
    }

    /** Money received between the two dates for the listed stays, by method. */
    private function received(Collection $rows, array $f): Collection
    {
        $from = Carbon::parse($f['from'])->startOfDay();
        $to = Carbon::parse($f['to'])->startOfDay();
        $methods = Payment::methods();

        return $rows->flatMap(fn ($r) => $r['stay']->allocations)
            ->filter(fn ($a) => $a->payment && $a->payment->paid_on->betweenIncluded($from, $to))
            ->groupBy(fn ($a) => $methods[$a->payment->method] ?? $a->payment->methodLabel())
            ->map(fn ($g) => $g->sum(fn ($a) => (float) $a->amount))->sortDesc();
    }

    /** How many stays carry each status word. */
    private function split(Collection $rows, string $which): array
    {
        return $rows->filter(fn ($r) => $r[$which])->groupBy(fn ($r) => $r[$which]->name)
            ->map(fn ($g, $name) => ['label' => (string) $name, 'value' => $g->count(), 'color' => $g->first()[$which]->color])
            ->sortByDesc('value')->values()->all();
    }

    /**
     * Billed (room and extras) and rooms occupied over time, by day, week or month depending on how long it is, never past today.
     * The room money and the charges are placed on their own days, so the columns add up to the total billed.
     *
     * @return array{0: array, 1: int, 2: int} the series, the room-days occupied and the number of days covered
     */
    private function series(Collection $rows, array $f): array
    {
        $today = today();
        $cut = $this->cutsToPeriod($f);
        $from = Carbon::parse($f['from'])->startOfDay();
        $to = Carbon::parse($f['to'])->startOfDay();
        $room = $extras = $occupied = [];

        foreach ($rows as $r) {
            $s = $r['stay'];
            $here = in_array($s->status, ['in_house', 'checked_out'], true);
            for ($i = 0; $i < $r['p']['days']; $i++) {
                $d = $r['p']['from']->copy()->addDays($i)->toDateString();
                $room[$d] = ($room[$d] ?? 0) + (float) $s->rate;
                if ($here) {
                    $occupied[$d][$s->room_id] = true;
                }
            }
            foreach ($s->charges as $c) {
                if ($c->charged_on->lte($today) && (!$cut || $c->charged_on->betweenIncluded($from, $to))) {
                    $d = $c->charged_on->toDateString();
                    $extras[$d] = ($extras[$d] ?? 0) + (float) $c->amount;
                }
            }
        }

        if (!$cut) {   // whole stays were counted: the axis runs from their first day to their last
            $days = array_merge(array_keys($room), array_keys($extras));
            [$from, $to] = $days ? [Carbon::parse(min($days)), Carbon::parse(max($days))] : [$from, $to];
        }
        $to = $to->min($today)->copy();
        $count = $from->gt($to) ? 0 : (int) $from->diffInDays($to) + 1;
        $unit = $count <= 45 ? 'day' : ($count <= 200 ? 'week' : 'month');

        $buckets = [];
        for ($d = $from->copy(); $count && $d->lte($to); $d->addDay()) {
            $label = match ($unit) {
                'day'   => $d->format('d M'),
                'week'  => 'Week of ' . $d->copy()->startOfWeek()->format('d M'),
                default => $d->format('M Y'),
            };
            $b = $buckets[$label] ?? ['room' => 0.0, 'extras' => 0.0, 'rooms' => 0, 'days' => 0];
            $key = $d->toDateString();
            $b['room'] += $room[$key] ?? 0;
            $b['extras'] += $extras[$key] ?? 0;
            $b['rooms'] += count($occupied[$key] ?? []);
            $b['days']++;
            $buckets[$label] = $b;
        }
        $roomDays = array_sum(array_column($buckets, 'rooms'));

        return [[
            'unit'   => $unit,
            'labels' => array_keys($buckets),
            'room'   => array_values(array_map(fn ($b) => round($b['room'], 2), $buckets)),
            'extras' => array_values(array_map(fn ($b) => round($b['extras'], 2), $buckets)),
            'rooms'  => array_values(array_map(fn ($b) => $unit === 'day' ? $b['rooms'] : round($b['rooms'] / $b['days'], 1), $buckets)),   // weeks and months: the average day
        ], $roomDays, $count];
    }
}
