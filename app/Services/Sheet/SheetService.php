<?php

namespace App\Services\Sheet;

use App\Models\Sheet\Building;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\Sheet\Status;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Builds what the Daily Sheet shows for a day: rows per floor, day totals, and what needs attention. */
class SheetService
{
    /** Every stay that appears on the sheet of a day, with what the figures need. */
    public function stays(Carbon $day): Collection
    {
        return Stay::onSheet($day)->with(['company', 'charges', 'allocations.payment', 'factures', 'moves', 'invoices', 'people'])->get();
    }

    /**
     * Row states that have a guest in the room on the day looked at: arrived today (checkin), staying on (continue, which is also a guest who
     * is due out today and still here after the check-out time), due out today and not left yet (departing), or past their planned
     * departure and still in (overdue). Not these: checkout (the guest has left), expected and noshow (a booking that has not arrived).
     */
    public const OCCUPYING = ['checkin', 'continue', 'departing', 'overdue'];

    /**
     * THE occupancy calculation of the Daily Sheet. The top "Rooms occupied" card, every floor line ("Rooms occupied n · Pax n") and the table
     * footer all call this, so they cannot disagree; the dashboard and the housekeeping hand-over read the same states. Each room counts once,
     * whatever stays are on it (a guest who left plus the one who came in; two stays on one room); pax adds up the people of the stays that
     * are in it. Blocked rooms are counted when a guest is in them, and not when they are empty.
     *
     * @param iterable $rooms room entries as board() / filter() make them: ['room' => Room, 'rows' => [['stay' => Stay, 'state' => string, ...]]]
     *
     * @return array{rooms: int, pax: int, stays: int}
     */
    public function occupancy(iterable $rooms): array
    {
        $out = ['rooms' => 0, 'pax' => 0, 'stays' => 0];
        foreach ($rooms as $r) {
            $in = array_filter($r['rows'], fn (array $row) => in_array($row['state'], self::OCCUPYING, true));
            if ($in) {
                $out['rooms']++;
                $out['stays'] += count($in);
                $out['pax'] += array_sum(array_map(fn (array $row) => (int) $row['stay']->pax, $in));
            }
        }

        return $out;
    }

    /** The same rule for a caller that has stays but no board (the dashboard): the stays of a day, grouped per room, each with its state that day. */
    public function occupancyOnDay(Collection $stays, Carbon $day): array
    {
        return $this->occupancy($stays->groupBy('room_id')->map(fn (Collection $g) => ['rows' => $g->map(fn (Stay $s) => ['stay' => $s, 'state' => $s->state($day)])->all()]));
    }

    /**
     * Floors of a building with their rooms; each room carries the stays on it that day (two when a guest leaves and another arrives).
     * `occupied` and `pax` of a floor come from occupancy().
     *
     * @return array<int, array{floor: \App\Models\Sheet\Floor, building: Building, rooms: array, occupied: int, pax: int, due: float}>
     */
    public function board(Building $building, Carbon $day, Collection $stays): array
    {
        $byRoom = $stays->groupBy('room_id');
        $out = [];
        foreach ($building->floors as $floor) {
            $rooms = [];
            $due = 0.0;
            foreach ($floor->rooms as $room) {
                $rows = [];
                foreach ($byRoom->get($room->id, collect())->sortBy('arrival_date') as $stay) {
                    $fig = $stay->figures($day);
                    $rows[] = ['stay' => $stay, 'fig' => $fig, 'state' => $stay->state($day), 'auto' => $stay->autoContinued($day)];
                    $due += max(0, $fig['due']);
                }
                $rooms[] = ['room' => $room, 'rows' => $rows];
            }
            $occ = $this->occupancy($rooms);
            $out[] = ['floor' => $floor, 'building' => $building, 'rooms' => $rooms, 'occupied' => $occ['rooms'], 'pax' => $occ['pax'], 'due' => round($due, 2)];
        }

        return $out;
    }

    /** Quick filters of the ledger: key => label. */
    public const QUICK = [
        'action'   => 'Needs action',
        'owing'    => 'Due',
        'leaving'  => 'Check-out',
        'arriving' => 'Check-in',
        'inhouse'  => 'Continue',
        'credit'   => 'In credit',
        'empty'    => 'Empty',
        'auto'     => 'Auto continued',   // today's guests the sheet moved to CONTINUE on its own after check-out time + grace (Stay::autoContinued)
    ];

    /** The query keys that make up a filter (a saved view stores exactly these). */
    public const FILTER_KEYS = ['building', 'f', 'company', 'floor', 'tag', 'q', 'sort', 'dir'];

    /** Does one stay row pass a quick filter? */
    public function rowMatches(array $row, string $quick): bool
    {
        $stay = $row['stay'];
        if ($row['state'] === 'checkout') { // a guest who has left is only listed under Check-out, never as a live row (and under Auto continued if they were moved to CONTINUE before they left)
            return $quick === 'leaving' || ($quick === 'auto' && !empty($row['auto']));
        }

        return match ($quick) {
            'auto'     => !empty($row['auto']),
            // needs a person to do something: not arrived, should have left, leaves today, or expected today and not checked in yet
            'action'   => in_array($row['state'], ['noshow', 'overdue', 'departing', 'expected'], true),
            'owing'    => $row['fig']['due'] > 0.004,
            'leaving'  => in_array($row['state'], ['departing', 'checkout'], true),
            'arriving' => in_array($row['state'], ['checkin', 'expected'], true),
            'inhouse'  => in_array($row['state'], ['continue', 'overdue'], true),
            'credit'   => $row['fig']['due'] < -0.004,
            default    => true,
        };
    }

    /**
     * A guest who checked out on the day looked at has left: the room shows as empty and the guest is listed only under the Check-out
     * filter (whatever was paid, since sheet guests often have no payment history). Rooms that lose their only row become empty rooms.
     *
     * @param array $blocks board() / filter() blocks
     */
    public function hideLeft(array $blocks): array
    {
        foreach ($blocks as &$block) {
            $due = 0.0;
            foreach ($block['rooms'] as &$r) {
                $r['rows'] = array_values(array_filter($r['rows'], fn (array $row) => $row['state'] !== 'checkout'));
                foreach ($r['rows'] as $row) {
                    $due += max(0, $row['fig']['due']);
                }
            }
            unset($r);
            $block['due'] = round($due, 2);
        }
        unset($block);

        return $blocks;
    }

    /**
     * Keep only what matches the filters: search (room, guest, company, facture, tag), company, floor, tag and the quick filter.
     * Rooms with no stay are kept for "Empty" (and for plain searches that name them); blocked rooms only without a quick filter.
     *
     * @param array $blocks board() blocks (each may carry 'building')
     * @param array{q?: string, f?: string, company?: string, floor?: int|string, tag?: string} $f
     */
    public function filter(array $blocks, array $f): array
    {
        $q = mb_strtolower(trim((string) ($f['q'] ?? '')));
        $quick = (string) ($f['f'] ?? '');
        $company = (string) ($f['company'] ?? '');
        $floorId = (int) ($f['floor'] ?? 0);
        $tag = mb_strtolower(trim((string) ($f['tag'] ?? '')));
        $out = [];
        foreach ($blocks as $block) {
            if ($floorId && $block['floor']->id !== $floorId) {
                continue;
            }
            $rooms = [];
            foreach ($block['rooms'] as $r) {
                $room = $r['room'];
                if ($tag && !$room->tags->contains(fn ($t) => mb_strtolower($t->name) === $tag)) {
                    continue;
                }
                $hay = fn (array $row = null) => mb_strtolower($room->number . ' ' . $room->tags->pluck('name')->implode(' ') . ($row ? ' ' . $row['stay']->guest_name . ' ' . $row['stay']->people->pluck('name')->implode(' ') . ' ' . ($row['stay']->company->name ?? 'individual') . ' ' . $row['stay']->factures->pluck('number')->implode(' ') : ($room->isBlocked() ? ' blocked ' . $room->block_reason : ' vacant empty')));
                if (!$r['rows']) {
                    if ($company !== '' || ($quick !== '' && $quick !== 'empty') || ($quick === 'empty' && $room->isBlocked())) {
                        continue;
                    }
                    if ($q !== '' && !str_contains($hay(), $q)) {
                        continue;
                    }
                    $rooms[] = $r;
                    continue;
                }
                $rows = array_values(array_filter($r['rows'], function (array $row) use ($company, $quick, $q, $hay) {
                    if ($company !== '' && ($company === 'none' ? $row['stay']->company_id !== null : (string) $row['stay']->company_id !== $company)) {
                        return false;
                    }
                    if ($quick === 'empty') {
                        return false;
                    }
                    if ($quick !== '' && !$this->rowMatches($row, $quick)) {
                        return false;
                    }

                    return $q === '' || str_contains($hay($row), $q);
                }));
                if ($rows) {
                    $rooms[] = ['room' => $room, 'rows' => $rows];
                }
            }
            if ($rooms) {
                $due = 0.0;
                foreach ($rooms as $r) {
                    foreach ($r['rows'] as $row) {
                        $due += max(0, $row['fig']['due']);
                    }
                }
                $occ = $this->occupancy($rooms);   // of the rooms that passed the filters
                $out[] = ['rooms' => $rooms, 'occupied' => $occ['rooms'], 'pax' => $occ['pax'], 'due' => round($due, 2)] + $block;
            }
        }

        return $out;
    }

    /** How many rows each quick filter would show (over blocks already narrowed by the other filters). */
    public function counts(array $blocks): array
    {
        $c = array_fill_keys(array_keys(self::QUICK), 0);
        $c['all'] = 0;
        foreach ($blocks as $block) {
            foreach ($block['rooms'] as $r) {
                $live = array_values(array_filter($r['rows'], fn (array $row) => $row['state'] !== 'checkout'));
                foreach ($r['rows'] as $row) {
                    if ($row['state'] === 'checkout') {
                        $c['leaving']++;
                        !empty($row['auto']) && $c['auto']++;   // moved to CONTINUE earlier today, then left
                    }
                }
                if (!$live) { // empty, or only a guest who has already left
                    $c['all']++;
                    $c['empty'] += $r['room']->isBlocked() ? 0 : 1;
                    continue;
                }
                foreach ($live as $row) {
                    $c['all']++;
                    foreach (array_keys(self::QUICK) as $k) {
                        if ($k !== 'empty' && $this->rowMatches($row, $k)) {
                            $c[$k]++;
                        }
                    }
                }
            }
        }

        return $c;
    }

    /** The room status a row shows: a custom one picked by hand, else what the sheet works out from the dates. */
    public function roomStatus(array $row): Status
    {
        $stay = $row['stay'];
        if ($stay->status_id && in_array($stay->status, ['reserved', 'in_house'], true)) {
            $custom = Status::byId((int) $stay->status_id);
            // CONTINUE put by hand only covers the day the guest was due out: once the date has passed they are OVERDUE again, whatever label is left
            $staleContinue = $custom && $custom->key === 'continue' && ($row['state'] ?? null) === 'overdue';
            if ($custom && $custom->is_active && $custom->kind === 'room' && !$staleContinue) {
                return $custom;
            }
        }
        $key = match ($row['state']) {
            'checkin', 'expected' => 'checkin',
            'checkout' => $stay->late_checkout ? 'latecheckout' : 'checkout',   // a late check-out is a check-out that happened after the hotel's check-out time
            'departing' => 'checkout',
            'noshow' => 'notarrived',
            'overdue' => 'overdue',
            default => null,
        };

        return $key ? Status::key('room', $key) : Status::default();
    }

    /**
     * The payment status of a row: the one put on the guest by hand (REFUND after a refund, or a custom one) while it is still there,
     * else the DUE / PAID worked out from what is owed (an advance payment counts as PAID, like the Excel formula).
     */
    public function payStatus(array $row): Status
    {
        $stay = $row['stay'];
        if ($stay->payment_status_id) {
            $label = Status::byId((int) $stay->payment_status_id);
            if ($label && $label->is_active && $label->kind === 'payment') {
                return $label;
            }
        }

        return Status::key('payment', $row['fig']['due'] > 0.004 ? 'due' : 'paid');
    }

    /**
     * What the Payment status menu of a guest offers. Every active payment status is listed in its order; what picking one does follows its
     * trigger: "record payment" opens the payment dialogue, "refund" opens the refund dialogue, none = a label put on the guest. DUE (and PAID
     * with no trigger) are worked out from the amounts, so picking the one that is current only takes a label off.
     *
     * @return array<int, array{id:int,name:string,color:string,hint:string,state:string,why:string,confirm:string,act:string}>
     */
    public function payMenu(array $row, bool $canPay, bool $canRefund, bool $canLabel): array
    {
        $stay = $row['stay'];
        $due = (float) $row['fig']['due'];
        $worked = $this->payStatus(['stay' => new Stay(), 'fig' => $row['fig']]);   // what the amounts alone say
        $now = $this->payStatus($row);
        $items = [];
        foreach (Status::cached()->filter(fn (Status $s) => $s->kind === 'payment' && $s->is_active) as $st) {
            [$state, $why, $hint, $act] = ['ok', '', 'Label only: it does not change what is owed', 'post'];
            $isWorked = $st->id === $worked->id;
            if ($st->trigger_key === 'record_payment' && !($isWorked && $due <= 0.004)) {
                $act = 'pay';
                $hint = $due > 0.004 ? 'Record the payment that settles it' : 'Record a payment (paying ahead)';
                if (!$canPay) { [$state, $why] = ['off', 'You cannot record payments']; }
            } elseif ($st->trigger_key === 'refund') {
                $act = 'refund';
                $hint = 'Pay money back: choose the payments, the amount and the reason';
                if (!$canRefund) { [$state, $why] = ['off', 'You cannot refund payments']; }
            } elseif ($isWorked) {
                // What the amounts say (DUE, or PAID with nothing owed): the sheet decides it. Picking it while a label is on the guest takes the label off.
                if ($stay->payment_status_id) {
                    $hint = 'Back to the automatic status';
                    if (!$canLabel) { [$state, $why] = ['off', 'You cannot change payment statuses']; }
                } else {
                    [$state, $act, $hint] = ['current', 'none', $due > 0.004 ? 'Automatic: it stays due until payments cover the amount' : 'Nothing is owed'];
                }
            } elseif (in_array($st->key, ['due', 'paid'], true)) {
                [$state, $why, $act] = ['off', 'Set by the amounts, not by hand', 'none'];
            } elseif (!$canLabel) {
                [$state, $why] = ['off', 'You cannot change payment statuses'];
            }
            if ($st->id === $now->id && !$isWorked && $state === 'ok') {
                $state = 'current';   // the label the guest carries now
            }
            $items[] = ['id' => $st->id, 'name' => $st->name, 'color' => $st->color, 'hint' => $hint, 'state' => $state, 'why' => $why, 'confirm' => '', 'act' => $act];
        }

        return $items;
    }

    /**
     * What the Rooms status menu of a stay offers: the statuses it can move to, which one is current, and why a status is out of reach.
     *
     * @return array<int, array{id:int,name:string,color:string,hint:string,state:string,why:string,confirm:string}>
     */
    public function roomMenu(array $row): array
    {
        $s = $row['stay'];
        $now = $this->roomStatus($row);
        $due = $s->status === 'in_house' ? $s->figuresIfLeftOn(today())['due'] : $row['fig']['due'];   // what is still due once they have left (nights)
        $cur = \App\Models\Setting::get('currency_symbol', '$');
        $items = [];
        foreach (Status::pickable() as $st) {
            [$state, $why, $hint, $confirm] = ['ok', '', 'Label only: it does not move the guest', ''];
            if ($st->key === 'checkin') {
                $hint = 'The guest has arrived';
                if ($s->status !== 'reserved') { $state = 'off'; $why = 'Already checked in'; }
            } elseif ($st->key === 'continue') {
                $hint = $s->status === 'checked_out' ? 'Undo the check-out: the guest is still here' : 'The guest is staying on';
                if ($s->status === 'reserved') { $state = 'off'; $why = 'Not arrived yet'; }
                if ($s->status === 'in_house' && $row['state'] === 'overdue') { $state = 'off'; $why = 'Planned departure ' . $s->planned_departure->format('d/m') . ' has passed: change the date on the guest'; }   // CONTINUE is a label, it cannot keep an overdue guest
            } elseif (in_array($st->key, ['checkout', 'latecheckout'], true)) {
                $hint = $st->key === 'latecheckout' ? 'The guest leaves after the check-out time; the room is freed like any check-out' : 'The guest leaves and the stay is closed';
                if ($s->status === 'reserved') { $state = 'off'; $why = 'Not arrived yet'; }
                if ($s->status === 'in_house' && $due > 0.004) { $confirm = "Check out {$s->guest_name}? {$cur}" . number_format($due, 2) . ' is still due.'; }
            } elseif ($s->status === 'checked_out') {
                $state = 'off'; $why = 'Already left';
            }
            // A guest who leaves today only has CHECKOUT as the label the sheet works out; they are not checked out, so it can still be picked.
            $leaving = $s->status === 'in_house' && in_array($st->key, ['checkout', 'latecheckout'], true);
            if (!$leaving && ($st->id === $now->id || ($s->status === 'checked_out' && in_array($st->key, ['checkout', 'latecheckout'], true) && $st->key === $now->key))) {
                $state = 'current';
            }
            $items[] = ['id' => $st->id, 'name' => $st->name, 'color' => $st->color, 'hint' => $hint, 'state' => $state, 'why' => $why, 'confirm' => $confirm, 'act' => 'post'];
        }

        return $items;
    }

    /** One line saying what is wrong with a row, or null. [tone, text] */
    public function issue(array $row, Carbon $day): ?array
    {
        $s = $row['stay'];

        return match ($row['state']) {
            'overdue'   => ['red', 'Should have left ' . $s->planned_departure->format('d M') . ' · ' . (int) abs($s->planned_departure->diffInDays($day)) . ' d ago'],
            'noshow'    => ['red', 'Expected ' . $s->arrival_date->format('d M') . ', not arrived'],
            'departing' => ['amber', 'Leaves today'],
            // due out today and still here after the check-out time + grace: the sheet moved them to CONTINUE itself (or staff did, by hand)
            'continue'  => match ($s->stayingOn($day)) {
                'late'  => ['amber', 'Was due out ' . StayService::checkOutTime() . ' · still in house'],
                'label' => ['blue', 'Due out today · marked CONTINUE'],
                default => null,
            },
            // moved to CONTINUE earlier today, then checked out
            'checkout'  => ($row['auto'] ?? false) ? ['amber', 'Auto continued ' . StayService::leaveByAt($s->planned_departure)->format('H:i') . ', left ' . DayCloser::clock($s->checked_out_at)->format('H:i')] : null,
            'checkin'   => ['blue', 'Arriving today'],
            'expected'  => ['blue', 'Arrives ' . $s->arrival_date->format('d M')],
            default     => null,
        };
    }

    /**
     * Whole-hotel figures for a day. Rooms occupied, guests (pax) and the split per building are worked out by occupancy() over the same
     * floors the ledger draws (`$blocks`: board() of every active building), so the card is the sum of the floor lines by construction.
     *
     * @param array|null $blocks board() blocks of every active building; null = no board at hand, the stays are grouped per room instead
     */
    public function summary(Collection $stays, Carbon $day, int $roomsTotal, ?array $blocks = null): array
    {
        $sum = ['billed' => 0.0, 'paid' => 0.0, 'outstanding' => 0.0, 'credit' => 0.0];
        foreach ($stays as $s) {
            $f = $s->figures($day);
            $sum['billed'] += $f['total'];
            $sum['paid'] += $f['paid'];
            $f['due'] > 0 ? $sum['outstanding'] += $f['due'] : $sum['credit'] += -$f['due'];
        }

        $buildings = [];
        if ($blocks === null) {
            $occ = $this->occupancyOnDay($stays, $day);
        } else {
            $occ = $this->occupancy(collect($blocks)->flatMap(fn (array $b) => $b['rooms']));
            foreach (collect($blocks)->groupBy(fn (array $b) => $b['building']->id) as $id => $group) {
                $b = $group->first()['building'];
                $buildings[] = ['id' => (int) $id, 'name' => $b->tabLabel(), 'rooms' => $group->sum(fn (array $blk) => count($blk['rooms'])), 'occupied' => $group->sum('occupied'), 'pax' => $group->sum('pax')];
            }
        }

        return [
            'rooms'       => $roomsTotal,
            'occupied'    => $occ['rooms'],
            'pax'         => $occ['pax'],
            'buildings'   => $buildings,
            'arrivals'    => $stays->filter(fn (Stay $s) => $s->arrival_date->isSameDay($day) && in_array($s->status, ['in_house', 'checked_out'], true))->count(),
            'departures'  => $stays->filter(fn (Stay $s) => in_array($s->state($day), ['departing', 'checkout'], true))->count(),
            'billed'      => round($sum['billed'], 2),
            'paid'        => round($sum['paid'], 2),
            'outstanding' => round($sum['outstanding'], 2),
            'credit'      => round($sum['credit'], 2),
        ];
    }

    /** What changed since the day before (their Total / Opening / Diff rows): room nights, extras and money received. */
    public function movement(Carbon $day): array
    {
        $prev = $day->copy()->subDay();
        $stays = Stay::with(['charges', 'allocations.payment'])
            ->where('status', '!=', 'cancelled')
            ->whereDate('arrival_date', '<=', $day)
            ->where(fn ($q) => $q->whereNull('checked_out_on')->orWhereDate('checked_out_on', '>=', $prev))
            ->get();

        $zero = ['room' => 0.0, 'resto' => 0.0, 'laundry' => 0.0, 'other' => 0.0, 'paid' => 0.0, 'due' => 0.0];
        $acc = ['now' => $zero, 'then' => $zero];
        foreach ($stays as $s) {
            foreach (['now' => $day, 'then' => $prev] as $k => $d) {
                $f = $s->figures($d);
                foreach (array_keys($zero) as $col) {
                    $acc[$k][$col] += $f[$col];
                }
            }
        }
        [$now, $then] = [$acc['now'], $acc['then']];
        $diff = [];
        foreach ($now as $k => $v) {
            $diff[$k] = round($v - $then[$k], 2);
        }

        return ['today' => array_map(fn ($v) => round($v, 2), $now), 'opening' => array_map(fn ($v) => round($v, 2), $then), 'diff' => $diff];
    }

    /** Things the front office has to chase today. */
    public function attention(Carbon $today): array
    {
        $stays = Stay::with(['room.building', 'company', 'charges', 'allocations.payment'])
            ->where(fn ($q) => $q->whereIn('status', ['reserved', 'in_house'])
                ->orWhere(fn ($w) => $w->where('status', 'checked_out')->whereDate('checked_out_on', '>=', $today->copy()->subDays(30))))
            ->get();

        $out = ['overdue' => [], 'noshow' => [], 'owing' => [], 'credit' => [], 'leaving' => []];
        foreach ($stays as $s) {
            $f = $s->figures($today);
            $state = $s->state($today);
            if ($state === 'overdue') {
                $out['overdue'][] = ['stay' => $s, 'fig' => $f];
            } elseif ($state === 'noshow') {
                $out['noshow'][] = ['stay' => $s, 'fig' => $f];
            } elseif ($state === 'departing') {
                $out['leaving'][] = ['stay' => $s, 'fig' => $f];
            }
            if ($s->status === 'checked_out' && $f['due'] > 0.004) {
                $out['owing'][] = ['stay' => $s, 'fig' => $f];
            }
            if ($f['due'] < -0.004 && $s->status !== 'cancelled') {
                $out['credit'][] = ['stay' => $s, 'fig' => $f];
            }
        }

        return $out;
    }

    public function roomCount(): int
    {
        return Room::whereHas('building', fn ($q) => $q->where('is_active', true))->count();
    }
}
