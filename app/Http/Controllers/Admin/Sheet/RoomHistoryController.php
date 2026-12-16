<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Setting;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Everyone who has stayed in one room, newest first, with what each stay cost and what was paid. */
class RoomHistoryController extends Controller
{
    public const PER_PAGE = 25;

    /** Sort keys and the direction a first click gives. */
    public const SORTS = ['arrival' => 'desc', 'guest' => 'asc', 'company' => 'asc', 'days' => 'desc', 'total' => 'desc', 'paid' => 'desc', 'due' => 'desc'];

    public const STATUSES = [
        ''            => 'All stays',
        'in_house'    => 'In house',
        'checked_out' => 'Checked out',
        'reserved'    => 'Reserved',
        'cancelled'   => 'Cancelled',
    ];

    public function show(Request $request, Room $room)
    {
        $f = $this->filters($request);
        $rows = $this->rows($room, $f);
        $all = $this->rows($room, $this->filters(new Request(['status' => 'all'])));

        $page = max(1, (int) $request->query('page', 1));
        $pager = new LengthAwarePaginator($rows->forPage($page, self::PER_PAGE)->values(), $rows->count(), self::PER_PAGE, $page, ['path' => $request->url(), 'query' => $request->except('page', 'restore')]);

        $room->load(['building', 'floor', 'tags']);
        $sum = $this->summarise($rows);

        return view('admin.sheet.room-history', [
            'room'      => $room,
            'f'         => $f,
            'rows'      => $pager,
            'sum'       => $sum,
            'current'   => $all->first(fn ($r) => $r['stay']->status === 'in_house'),
            'next'      => $all->filter(fn ($r) => $r['stay']->status === 'reserved')->sortBy(fn ($r) => $r['stay']->arrival_date)->first(),
            'last'      => $all->filter(fn ($r) => $r['stay']->status === 'checked_out' && $r['stay']->checked_out_on)->sortByDesc(fn ($r) => $r['stay']->checked_out_on->timestamp)->first(),
            'occupancy' => $this->occupancy($all),
            'companies' => Company::query()->whereIn('id', Stay::where('room_id', $room->id)->whereNotNull('company_id')->select('company_id'))->orderBy('name')->get(['id', 'name']),
            'syncChanges' => \App\Models\Sheet\SyncChange::where('room_id', $room->id)->orderByDesc('id')->limit(30)->get(),
            'statuses'  => self::STATUSES,
            'currency'  => Setting::get('currency_symbol', '$'),
        ]);
    }

    public function csv(Request $request, Room $room)
    {
        $rows = $this->rows($room, $this->filters($request));
        $room->load('building');
        $name = 'room-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', $room->building->name . '-' . $room->number) . '-history-' . today()->toDateString() . '.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Guest', 'Company', 'Guests', 'Arrival', 'Left', 'Planned departure', 'Status', 'Days', 'Rate', 'Room', 'Resto', 'Laundry', 'Other', 'Total', 'Paid', 'Due', 'Factures']);
            foreach ($rows as $r) {
                $s = $r['stay'];
                $fig = $r['fig'];
                fputcsv($out, [
                    $s->guest_name, $s->company->name ?? 'Individual', $s->pax, $s->arrival_date->format('Y-m-d'), $s->checked_out_on?->format('Y-m-d'),
                    $s->planned_departure?->format('Y-m-d'), Stay::STATUS_LABELS[$s->status] ?? $s->status, $fig['days'], $s->rate,
                    $fig['room'], $fig['resto'], $fig['laundry'], $fig['other'], $fig['total'], $fig['paid'], $fig['due'], $s->factures->pluck('number')->implode(' '),
                ]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filters(Request $request): array
    {
        $status = (string) $request->query('status', '');
        $sort = (string) $request->query('sort', 'arrival');
        $dir = (string) $request->query('dir', self::SORTS[$sort] ?? 'desc');

        return [
            'q'       => trim((string) $request->query('q', '')),
            'company' => (string) $request->query('company', ''),
            'status'  => $status === 'all' ? 'all' : (array_key_exists($status, self::STATUSES) ? $status : ''),
            'from'    => $this->date($request->query('from')),
            'to'      => $this->date($request->query('to')),
            'sort'    => array_key_exists($sort, self::SORTS) ? $sort : 'arrival',
            'dir'     => $dir === 'asc' ? 'asc' : 'desc',
        ];
    }

    private function date($v): string
    {
        try {
            return $v ? Carbon::parse((string) $v)->toDateString() : '';
        } catch (\Throwable) {
            return '';
        }
    }

    /** @return Collection<int, array{stay: Stay, fig: array}> */
    private function rows(Room $room, array $f): Collection
    {
        $today = today();
        $q = Stay::query()->where('room_id', $room->id)->with(['company', 'charges', 'allocations.payment', 'factures', 'people', 'invoices']);

        if ($f['status'] === '') {
            $q->where('status', '!=', 'cancelled');
        } elseif ($f['status'] !== 'all') {
            $q->where('status', $f['status']);
        }
        if ($f['company'] === 'none') {
            $q->whereNull('company_id');
        } elseif ($f['company'] !== '') {
            $q->where('company_id', (int) $f['company']);
        }
        if ($f['q'] !== '') {
            $term = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $f['q']) . '%';
            $q->where(fn ($w) => $w->where('guest_name', 'like', $term)
                ->orWhereHas('people', fn ($p) => $p->where('name', 'like', $term))
                ->orWhereHas('company', fn ($c) => $c->where('name', 'like', $term))
                ->orWhereHas('factures', fn ($x) => $x->where('number', 'like', $term)));
        }
        // stays that overlap the chosen dates
        if ($f['to'] !== '') {
            $q->whereDate('arrival_date', '<=', $f['to']);
        }
        if ($f['from'] !== '') {
            $q->where(fn ($w) => $w->whereNull('checked_out_on')->orWhereDate('checked_out_on', '>=', $f['from']));
        }

        $rows = $q->get()->map(fn (Stay $s) => ['stay' => $s, 'fig' => $s->figures($today)]);

        $key = fn (array $r) => match ($f['sort']) {
            'guest'   => mb_strtolower($r['stay']->guest_name),
            'company' => mb_strtolower($r['stay']->company->name ?? ''),
            'days'    => $r['fig']['days'],
            'total'   => $r['fig']['total'],
            'paid'    => $r['fig']['paid'],
            'due'     => $r['fig']['due'],
            default   => $r['stay']->arrival_date->timestamp,
        };

        // newest arrival breaks every tie, so the list never jumps around
        return $rows->sort(function ($a, $b) use ($key, $f) {
            $c = $key($a) <=> $key($b);
            if ($f['dir'] === 'desc') {
                $c = -$c;
            }

            return $c ?: ($b['stay']->arrival_date->timestamp <=> $a['stay']->arrival_date->timestamp) ?: ($b['stay']->id <=> $a['stay']->id);
        })->values();
    }

    private function summarise(Collection $rows): array
    {
        $live = $rows->filter(fn ($r) => $r['stay']->status !== 'cancelled');

        return [
            'stays'   => $live->count(),
            'guests'  => $live->map(fn ($r) => mb_strtolower(trim($r['stay']->guest_name)))->unique()->count(),
            'days'    => $live->sum(fn ($r) => $r['fig']['days']),
            'total'   => round($live->sum(fn ($r) => $r['fig']['total']), 2),
            'paid'    => round($live->sum(fn ($r) => $r['fig']['paid']), 2),
            'due'     => round($live->sum(fn ($r) => $r['fig']['due']), 2),
            'avg'     => $live->count() ? round($live->sum(fn ($r) => $r['fig']['days']) / $live->count(), 1) : 0,
            'first'   => $live->min(fn ($r) => $r['stay']->arrival_date),
            'cancel'  => $rows->count() - $live->count(),
        ];
    }

    /** Share of the last 365 days this room had a guest in it (all its stays, whatever the filters). */
    private function occupancy(Collection $all): array
    {
        $today = today();
        $start = $today->copy()->subDays(364);
        $days = [];
        foreach ($all as $r) {
            $s = $r['stay'];
            if (in_array($s->status, ['cancelled', 'reserved'], true)) {
                continue;
            }
            $from = $s->arrival_date->copy()->startOfDay()->max($start);
            $to = $s->lastBilledDay($today)->min($today);   // nights the room was occupied: the check-out day is not one
            for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
                $days[$d->toDateString()] = true;
            }
        }

        return ['days' => count($days), 'pct' => (int) round(count($days) / 365 * 100)];
    }
}
