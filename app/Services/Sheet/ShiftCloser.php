<?php

namespace App\Services\Sheet;

use App\Models\Setting;
use App\Models\Sheet\Charge;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Room;
use App\Models\Sheet\ShiftClose;
use App\Models\Sheet\Stay;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Shift close. "Close my shift" takes every payment, refund and charge typed into the app that no earlier close has taken, and freezes
 * it with the rooms as they are at that moment. What the Google Sheet brought in is nobody's shift.
 */
class ShiftCloser
{
    public const DEFAULT_SHIFTS = ['Day', 'Night'];

    public function __construct(private SheetService $sheet)
    {
    }

    /** @return array<int, string> in the order they happen on a business date */
    public static function shifts(): array
    {
        $list = json_decode((string) Setting::get('sheet_shifts', ''), true);

        return is_array($list) && $list ? array_values($list) : self::DEFAULT_SHIFTS;
    }

    public function last(): ?ShiftClose
    {
        return ShiftClose::orderByDesc('id')->first();
    }

    /**
     * The date and shift the close dialog starts on: the one after the last close while that is recent, else by the hotel clock
     * (before noon the last shift of yesterday is ending, after it the first shift of today).
     *
     * @return array{0: string, 1: string}
     */
    public function suggest(): array
    {
        $shifts = self::shifts();
        $local = DayCloser::clock();
        $yesterday = $local->copy()->subDay()->toDateString();
        $today = $local->toDateString();

        if ($last = $this->last()) {
            $i = array_search($last->shift, $shifts, true);
            if ($i !== false) {
                [$date, $next] = isset($shifts[$i + 1]) ? [$last->business_date->toDateString(), $shifts[$i + 1]] : [$last->business_date->copy()->addDay()->toDateString(), $shifts[0]];
                if ($date >= $yesterday && $date <= $today) {
                    return [$date, $next];
                }
            }
        }

        return $local->hour < 12 ? [$yesterday, $shifts[count($shifts) - 1]] : [$today, $shifts[0]];
    }

    /** What is waiting for the next close. */
    public function open(): array
    {
        $payments = $this->openPayments()->with(['creator', 'allocations.stay.room.building', 'company'])->orderBy('id')->get();

        return $this->totals($payments) + ['since' => $this->since(), 'lines' => $payments->map(fn (Payment $p) => $this->paymentLine($p))->all()];
    }

    public function close(Carbon $date, string $shift, User $by, ?string $note = null): ShiftClose
    {
        $date = $date->copy()->startOfDay();
        if (!in_array($shift, self::shifts(), true)) {
            throw new \DomainException('That shift does not exist.');
        }
        if ($date->toDateString() > DayCloser::clock()->toDateString()) {
            throw new \DomainException('A day that has not started yet cannot be closed.');
        }

        return Cache::lock('sheet-shift-close', 60)->block(10, fn () => DB::transaction(function () use ($date, $shift, $by, $note) {
            if (ShiftClose::whereDate('business_date', $date)->where('shift', $shift)->exists()) {
                throw new \DomainException("The {$shift} shift of {$date->format('d M Y')} is already closed.");
            }
            $from = $this->since();
            $payments = $this->openPayments()->with(['creator', 'allocations.stay.room.building', 'company'])->orderBy('id')->lockForUpdate()->get();
            $charges = $this->openCharges()->with(['creator', 'stay.room.building'])->orderBy('id')->lockForUpdate()->get();
            $totals = $this->totals($payments);
            $rooms = $this->rooms();

            $close = ShiftClose::create([
                'business_date' => $date->toDateString(), 'shift' => $shift, 'from_at' => $from, 'closed_at' => now(), 'closed_by' => $by->id, 'closed_by_name' => $by->name,
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'collected' => $totals['collected'], 'refunded' => $totals['refunded'], 'net' => $totals['net'], 'payments_count' => $totals['count'],
                'by_method' => $totals['by_method'], 'by_person' => $totals['by_person'],
                'charged' => round((float) $charges->sum('amount'), 2),
                'rooms_total' => Room::whereHas('building', fn ($q) => $q->where('is_active', true))->count(),
                'rooms_occupied' => $rooms['occupancy']['rooms'], 'pax' => $rooms['occupancy']['pax'],
                'snapshot' => [
                    'payments' => $payments->map(fn (Payment $p) => $this->paymentLine($p))->all(),
                    'charges' => $charges->map(fn (Charge $c) => [
                        'id' => $c->id, 'kind' => $c->kind, 'amount' => (float) $c->amount, 'room' => $this->roomLabel($c->stay), 'guest' => $c->stay?->displayName(), 'by' => $c->creator?->name,
                    ])->all(),
                    'checkins' => $this->stayLines(Stay::where('status', '!=', 'cancelled')->where('status', '!=', 'reserved')->where('created_at', '>', $from)),
                    'checkouts' => $this->stayLines(Stay::where('status', 'checked_out')->where('checked_out_at', '>', $from)),
                    'rooms' => $rooms['lines'],
                ],
            ]);

            // Query builder on purpose: stamping is not an edit of the payment (no History diff, nothing sent to the Google Sheet).
            DB::table('cs_payments')->whereIn('id', $payments->pluck('id'))->update(['shift_close_id' => $close->id]);
            DB::table('cs_charges')->whereIn('id', $charges->pluck('id'))->update(['shift_close_id' => $close->id]);

            return $close;
        }));
    }

    /** Only the newest close can go: taking one out of the middle would leave a hole between two handovers. */
    public function undo(ShiftClose $close): void
    {
        if ($this->last()?->id !== $close->id) {
            throw new \DomainException('Only the latest shift close can be undone.');
        }
        DB::transaction(function () use ($close) {
            DB::table('cs_payments')->where('shift_close_id', $close->id)->update(['shift_close_id' => null]);
            DB::table('cs_charges')->where('shift_close_id', $close->id)->update(['shift_close_id' => null]);
            $close->delete();
        });
    }

    /** Counted payments that have since been removed or changed. The snapshot itself never changes. */
    public function changes(ShiftClose $close): array
    {
        $now = Payment::whereIn('id', collect($close->snapshot['payments'] ?? [])->pluck('id'))->get()->keyBy('id');
        $out = [];
        foreach ($close->snapshot['payments'] ?? [] as $line) {
            $p = $now->get($line['id']);
            if (!$p) {
                $out[] = ['kind' => 'removed', 'was' => $line['amount'], 'now' => 0.0] + $line;
            } elseif (abs((float) $p->amount - $line['amount']) > 0.004 || $p->method !== $line['method']) {
                $out[] = ['kind' => 'changed', 'was' => $line['amount'], 'now' => (float) $p->amount] + $line;
            }
        }

        return $out;
    }

    /**
     * Business dates, newest first, each with its closes by shift name and the total.
     *
     * @return array<int, array{date: Carbon, shifts: array<string, ShiftClose>, net: float, by_method: array<string, float>}>
     */
    public function days(int $limit = 31, ?Carbon $only = null): array
    {
        $dates = $only ? collect([$only->toDateString()])
            : ShiftClose::query()->select('business_date')->distinct()->orderByDesc('business_date')->limit($limit)->get()->map(fn ($c) => $c->business_date->toDateString());
        if ($dates->isEmpty()) {
            return [];
        }
        $closes = ShiftClose::whereIn('business_date', $dates)->orderBy('id')->get()->groupBy(fn ($c) => $c->business_date->toDateString());

        return $dates->filter(fn ($d) => $closes->has($d))->map(function (string $d) use ($closes) {
            $by = [];
            foreach ($closes[$d] as $c) {
                foreach ($c->by_method ?? [] as $m => $v) {
                    $by[$m] = round(($by[$m] ?? 0) + $v, 2);
                }
            }

            return ['date' => Carbon::parse($d), 'shifts' => $closes[$d]->keyBy('shift')->all(), 'net' => round((float) $closes[$d]->sum('net'), 2), 'by_method' => $by];
        })->values()->all();
    }

    // ------------------------------------------------------------------ parts

    private function since(): Carbon
    {
        $last = $this->last()?->closed_at;
        $installed = Setting::get('sheet_shift_since');

        return $last ?? ($installed ? Carbon::parse($installed) : Carbon::createFromTimestamp(0));
    }

    private function openPayments()
    {
        return Payment::whereNull('shift_close_id')->where('from_sheet', false)->where('created_at', '>=', Setting::get('sheet_shift_since', '1970-01-01 00:00:00'));
    }

    private function openCharges()
    {
        return Charge::whereNull('shift_close_id')->where('from_sheet', false)->where('created_at', '>=', Setting::get('sheet_shift_since', '1970-01-01 00:00:00'));
    }

    private function totals(Collection $payments): array
    {
        $people = $payments->groupBy(fn (Payment $p) => $p->creator?->name ?? 'Unknown')
            ->map(fn (Collection $g, string $name) => ['name' => $name, 'count' => $g->count(), 'net' => round((float) $g->sum('amount'), 2)])
            ->sortByDesc('net')->values()->all();

        return [
            'count'     => $payments->count(),
            'collected' => round((float) $payments->filter(fn ($p) => $p->amount > 0)->sum('amount'), 2),
            'refunded'  => round(-(float) $payments->filter(fn ($p) => $p->amount < 0)->sum('amount'), 2),
            'net'       => round((float) $payments->sum('amount'), 2),
            'by_method' => $payments->groupBy('method')->map(fn ($g) => round((float) $g->sum('amount'), 2))->sortDesc()->all(),
            'by_person' => $people,
        ];
    }

    private function paymentLine(Payment $p): array
    {
        $stays = $p->allocations->map->stay->filter();

        return [
            'id' => $p->id, 'amount' => (float) $p->amount, 'method' => $p->method, 'reference' => $p->reference,
            'paid_on' => $p->paid_on?->toDateString(), 'at' => $p->created_at?->toDateTimeString(), 'by' => $p->creator?->name,
            'room' => $stays->map(fn (Stay $s) => $this->roomLabel($s))->unique()->implode(', '),
            'guest' => $p->company?->name ?? $stays->first()?->displayName(),
        ];
    }

    private function roomLabel(?Stay $s): string
    {
        return $s ? ($s->room?->building?->tabLabel() ?? '?') . ' · ' . ($s->room?->number ?? '?') : '';
    }

    private function stayLines($query): array
    {
        return $query->with('room.building')->orderBy('id')->get()
            ->map(fn (Stay $s) => ['room' => $this->roomLabel($s), 'guest' => $s->displayName(), 'rate' => (float) $s->rate, 'pax' => (int) $s->pax])->all();
    }

    /** The rooms in use right now, with their price and balance, and the Daily Sheet's own occupancy count. */
    private function rooms(): array
    {
        $day = today();
        $stays = $this->sheet->stays($day)->load('room.building');
        $in = $stays->filter(fn (Stay $s) => in_array($s->state($day), SheetService::OCCUPYING, true));
        $lines = $in->map(function (Stay $s) use ($day) {
            $f = $s->figures($day);

            return ['room' => $this->roomLabel($s), 'guest' => $s->displayName(), 'company' => $s->company?->name, 'pax' => (int) $s->pax,
                'rate' => (float) $s->rate, 'total' => $f['total'], 'paid' => $f['paid'], 'due' => $f['due']];
        })->sortBy('room', SORT_NATURAL)->values()->all();

        return ['occupancy' => $this->sheet->occupancyOnDay($stays, $day), 'lines' => $lines];
    }
}
