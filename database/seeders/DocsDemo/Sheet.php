<?php

namespace Database\Seeders\DocsDemo;

use App\Http\Controllers\Admin\Sheet\CompanyStatementController;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Facture;
use App\Models\Sheet\Handover;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\Sheet\SyncWarning;
use App\Services\Sheet\DayCloser;
use App\Services\Sheet\HandoverList;
use App\Services\Sheet\HousekeepingList;
use App\Services\Sheet\PaymentSplits;
use App\Services\Sheet\Refunds;
use App\Services\Sheet\ShiftCloser;
use App\Services\Sheet\StayPeople;
use App\Services\Sheet\StayService;
use App\Services\StayBilling;
use Closure;

/**
 * The Daily Sheet: two buildings of 24 rooms, stays in every state, money, factures, a room move, shift and day closes, hand-overs.
 * Everything is played in time order through the app's own services, so the figures agree with each other.
 */
class Sheet
{
    /** @var array<int, array{0:int,1:string,2:int,3:Closure}> */
    private array $events = [];

    /** @var array<string, Stay> */
    private array $stays = [];

    /** @var array<string, Room> */
    private array $rooms = [];

    public function __construct(private Demo $demo)
    {
    }

    public function run(): void
    {
        $this->rooms();
        $this->stays();
        $this->money();
        $this->shiftCloses();
        $this->play();
        $this->invoicesAndStatement();
        $this->dayCloses();
        $this->handovers();

        $this->demo->keep('sheetStays', $this->stays);
        $this->demo->keep('sheetRooms', $this->rooms);
    }

    private function rooms(): void
    {
        $d = $this->demo;
        $d->at(-200, '09:00', fn () => $d->as($d->get('owner'), function () {
            $main = Building::create(['name' => 'Main Building', 'code' => 'MB', 'address' => '1 Example Avenue', 'sort_order' => 1, 'is_active' => true]);
            $garden = Building::create(['name' => 'Garden Wing', 'code' => 'GW', 'address' => '1 Example Avenue (behind the garden)', 'sort_order' => 2, 'is_active' => true]);
            $layout = [
                [$main, 1, ['101' => 90, '102' => 80, '103' => 80, '104' => 80, '105' => 130, '106' => 90]],
                [$main, 2, ['201' => 120, '202' => 120, '203' => 120, '204' => 100, '205' => 70, '206' => 70]],
                [$main, 3, ['301' => 220, '302' => 180, '303' => 220, '304' => 160]],
                [$garden, 0, ['G11' => 65, 'G12' => 65, 'G13' => 65, 'G14' => 65]],
                [$garden, 1, ['G21' => 75, 'G22' => 75, 'G23' => 75, 'G24' => 75]],
            ];
            foreach ($layout as [$building, $level, $list]) {
                $floor = $building->floors()->create(['number' => $level, 'label' => null]);
                foreach ($list as $number => $rate) {
                    $this->rooms[$number] = Room::create(['building_id' => $building->id, 'floor_id' => $floor->id, 'number' => (string) $number, 'status' => 'active', 'default_rate' => $rate]);
                }
            }
            $tags = [
                '101' => ['Street view'], '103' => ['Twin beds'], '105' => ['Quiet side'], '201' => ['Quiet side', 'VIP'], '205' => ['Long stay'], '206' => ['Long stay', 'Twin beds'],
                '301' => ['VIP'], 'G11' => ['Accessible'], 'G13' => ['Quiet side'],
            ];
            foreach ($tags as $number => $names) {
                $this->rooms[$number]->syncTagNames($names);
            }
        }));
    }

    private function stays(): void
    {
        $mining = ['company' => 'mining'];

        // In the house.
        $this->stay('felix', '101', 'felix', -3, 2, 90);
        $this->stay('owen', '102', 'Mr Owen Placeholder', -2, 3, 80, $mining);
        $this->stay('paula', '103', 'Ms Paula Specimen', -2, 3, 80, $mining);
        $this->stay('quentin', '104', 'Mr Quentin Demo', -2, 3, 80, $mining);
        $this->stay('couple', '105', 'chloe', -1, 4, 130, ['with' => 'daniel', 'notes' => 'Two keys. Anniversary: fruit basket delivered.']);
        $this->stay('kira', '201', 'kira', -1, 1, 120);
        $this->stay('leon', '202', 'leon', -3, 0, 120);
        $this->stay('mira', '203', 'mira', -2, 0, 120);
        $this->stay('nolan', '204', 'nolan', -6, -1, 100, ['notes' => 'Has not come to the desk: overdue.']);
        $this->stay('irene', '205', 'irene', -20, 10, 70);
        $this->stay('julian', '206', 'julian', -20, 10, 70);
        $this->stay('samuel', '301', 'samuel', -5, 2, 220);
        $this->stay('tara', '302', 'tara', 0, 3, 180, ['time' => '07:15']);

        // Booked, not arrived yet (and one who should have arrived yesterday).
        $this->stay('ulric', '303', 'ulric', 0, 4, 220, ['arrived' => false, 'created' => -6]);
        $this->stay('vera', '304', 'vera', 0, 2, 160, ['arrived' => false, 'created' => -4, 'company' => 'travel']);
        $this->stay('noshow', 'G11', 'Mrs Wendy Specimen', -1, 2, 65, ['arrived' => false, 'created' => -7]);
        $this->stay('future', 'G24', 'alice', 5, 9, 75, ['arrived' => false, 'created' => -2]);

        // Left.
        $this->stay('xavier', 'G12', 'xavier', -3, 0, 65);
        $this->stay('yara', 'G13', 'yara', -2, 0, 65);
        $this->stay('zane', 'G14', 'zane', -12, -9, 65);
        $this->stay('rhea', 'G21', 'Ms Rhea Mockley', -16, -12, 75, $mining);
        $this->stay('old1', 'G22', 'Mr Silas Testwell', -50, -45, 75, $mining);
        $this->stay('old2', 'G23', 'Ms Tess Fixture', -44, -40, 75, ['company' => 'travel']);
        $this->event(0, '10:05', fn () => $this->leave('yara', 0, '10:05', false));
        $this->event(0, '13:30', fn () => $this->leave('xavier', 0, '13:30', true));
        $this->event(-9, '10:30', fn () => $this->leave('zane', -9, '10:30', false));
        $this->event(-12, '10:15', fn () => $this->leave('rhea', -12, '10:15', false));
        $this->event(-45, '10:45', fn () => $this->leave('old1', -45, '10:45', false));
        $this->event(-40, '10:20', fn () => $this->leave('old2', -40, '10:20', false));

        // A room move: air conditioning in 106 failed, the guest went to the Garden Wing and 106 is blocked for repair.
        $this->stay('grace', '106', 'grace', -4, 2, 90);
        $this->event(-2, '18:40', function () {
            app(StayService::class)->move($this->stays['grace'], $this->rooms['G21'], $this->demo->day(-2), 'Air conditioning fault in room 106', $this->demo->get('front')->id);
            $this->rooms['106']->update(['status' => 'blocked', 'block_reason' => 'Air conditioning repair']);
        });
    }

    private function money(): void
    {
        // Before the shift closes start (three days back).
        $this->pay('old1', 150, 'cash', -45, '10:30');
        $this->charge('rhea', 'resto', 42, -14, 'Dinner');
        $this->charge('zane', 'resto', 18, -11, 'Breakfast');
        $this->charge('zane', 'laundry', 9, -10, 'Shirts');
        $this->pay('zane', 222, 'card', -9, '10:20');
        $this->charge('irene', 'laundry', 14, -8, 'Weekly laundry');
        $this->pay('samuel', 1500, 'bank_transfer', -5, '15:00');

        // One transfer covering two long stays, shared between their rooms.
        $this->event(-6, '11:00', function () {
            $pay = $this->payment('irene', 980, 'bank_transfer', -6);
            app(PaymentSplits::class)->apply($pay, [$this->stays['irene']->id => 490.0, $this->stays['julian']->id => 490.0]);
        });

        // Day -3 onwards: inside the shift closes.
        $this->pay('felix', 200, 'cash', -3, '10:40');
        $this->pay('irene', 100, 'cash', -2, '09:10');
        $this->pay('owen', 60, 'cash', -2, '23:20');
        $this->pay('julian', 70, 'card', -1, '11:40');
        $this->pay('leon', 150, 'cash', -3, '15:20');
        $this->charge('leon', 'resto', 27, -3, 'Room service');
        $this->charge('felix', 'resto', 24, -2, 'Dinner', '20:30');
        $this->pay('mira', 360, 'card', -2, '15:00');
        $this->pay('owen', 240, 'cheque', -2, '16:10');
        $this->charge('couple', 'other', 35, -1, 'Airport pick-up', '09:30');
        $this->charge('felix', 'laundry', 12, -1, 'Laundry bag', '11:15');
        $this->pay('kira', 360, 'virtual_card', -1, '16:00');
        $this->pay('couple', 260, 'card', -1, '18:00');
        $this->event(-1, '17:05', fn () => app(Refunds::class)->record(
            $this->stays['samuel']->fresh(), 120, [$this->stays['samuel']->fresh()->allocations()->first()->payment_id], 'cash', $this->demo->date(-1),
            'One night moved to a cheaper rate', [], $this->demo->get('owner')->id, Refunds::paymentFields('cash', ['voucher_number' => 'DEMO-RV-0001']),
            ['by' => 'Samuel Sample', 'signature' => $this->demo->signature()]
        ));

        // Today: still open, no shift has been closed over them.
        $this->pay('tara', 200, 'other', 0, '07:30');
        $this->charge('owen', 'resto', 18, 0, 'Breakfast', '08:10');
        $this->charge('couple', 'resto', 46, 0, 'Lunch', '09:05');
        $this->pay('leon', 100, 'cash', 0, '09:20');

        foreach ([['felix', 'DEMO-F-0001', 236, -1], ['couple', 'DEMO-F-0002', 65, 0], ['zane', 'DEMO-F-0003', 222, -9]] as [$key, $number, $amount, $on]) {
            $this->event($on, '12:30', fn () => Facture::create([
                'stay_id' => $this->stays[$key]->id, 'number' => $number, 'amount' => $amount, 'issued_on' => $this->demo->date($on), 'note' => 'Demo facture', 'created_by' => $this->demo->get('front')->id,
            ]));
        }

        // A row that vanished from the synced sheet without a check-out (the warning the sync raises).
        $this->event(-1, '19:45', fn () => SyncWarning::create([
            'stay_id' => $this->stays['nolan']->id, 'kind' => 'removed_without_checkout', 'raised_at' => now(), 'editor_name' => 'Demo Front Desk',
            'message' => 'The row of Mr Nolan Specimen (room 204) was removed from the sheet although the guest was never checked out. Check them out here, or put the row back.',
        ]));
    }

    /** Three closes a day; the night shift is closed early the next morning, so today's money is still open. */
    private function shiftCloses(): void
    {
        foreach ([-3, -2, -1] as $day) {
            foreach ([['Morning', $day, '14:00'], ['Afternoon', $day, '22:00'], ['Night', $day + 1, '06:00']] as [$shift, $at, $time]) {
                $this->event($at, $time, fn () => app(ShiftCloser::class)->close(
                    $this->demo->day($day), $shift, $this->demo->get('front'), $shift === 'Night' && $day === -1 ? 'Cash counted and put in the safe.' : null
                ), 1);
            }
        }
    }

    private function play(): void
    {
        $d = $this->demo;
        usort($this->events, fn ($a, $b) => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);
        foreach ($this->events as [$day, $time, , $fn]) {
            $d->at($day, $time, fn () => $d->as($d->get('front'), $fn));
        }
    }

    private function invoicesAndStatement(): void
    {
        $d = $this->demo;
        $owner = $d->get('owner');
        $companies = $d->get('companies');

        // An invoice per stay: one with its Normalisée number, one still without.
        $zane = $d->at(-9, '11:00', fn () => $d->as($owner, fn () => app(StayBilling::class)->issue($this->stays['zane']->fresh(), [
            'issue_date' => $d->date(-9), 'room' => true, 'charge_ids' => $this->stays['zane']->charges()->pluck('id')->all(), 'prices_include_tax' => true,
            'normalisee_number' => 'DEMO-NRM-0004', 'normalisee_date' => $d->date(-9), 'terms' => Setting::get('invoice_terms'),
        ], $owner)));
        $rhea = $d->at(-11, '09:30', fn () => $d->as($owner, fn () => app(StayBilling::class)->issue($this->stays['rhea']->fresh(), [
            'issue_date' => $d->date(-11), 'room' => true, 'charge_ids' => $this->stays['rhea']->charges()->pluck('id')->all(), 'prices_include_tax' => true,
            'terms' => Setting::get('invoice_terms'),
        ], $owner)));
        $d->keep('stayInvoice', $zane);
        $d->keep('companyStayInvoice', $rhea);

        // A company payment over two stays, then a printed statement.
        $d->at(-5, '14:20', function () use ($d, $companies) {
            $input = $d->paymentInput('bank_transfer', $companies['mining']->name, $d->date(-5));
            $payment = Payment::create(['amount' => 300, 'paid_on' => $d->date(-5), 'method' => 'bank_transfer', 'company_id' => $companies['mining']->id, 'created_by' => $d->get('accounts')->id]
                + Refunds::paymentFields('bank_transfer', $input));
            $payment->allocations()->create(['stay_id' => $this->stays['old1']->id, 'amount' => 150]);
            $payment->allocations()->create(['stay_id' => $this->stays['rhea']->id, 'amount' => 150]);
        });
        $d->at(-2, '10:00', fn () => $d->call(CompanyStatementController::class, 'print', ['company' => $companies['mining']], [], $owner));
    }

    private function dayCloses(): void
    {
        $d = $this->demo;
        $closer = app(DayCloser::class);
        foreach ([-3, -2, -1] as $day) {
            $close = $d->at($day + 1, '03:10', fn () => $d->as($d->get('owner'), fn () => $closer->close($d->day($day), $d->get('owner'))));
            if ($day < -1) {
                $d->at($day + 1, '09:00', fn () => $closer->review($close, $d->get('owner')));
            }
            if ($day === -2) {
                $d->at($day + 1, '09:05', fn () => $closer->note($close, $d->get('owner'), 'Room 106 blocked for air conditioning repair; guest moved to G21.'));
            }
            $d->keep('dayClose', $close);
        }
    }

    private function handovers(): void
    {
        $d = $this->demo;
        $front = $d->get('front');
        foreach ([[-1, '18:30'], [0, '07:45']] as [$day, $time]) {
            $d->at($day, $time, fn () => $d->as($front, function () use ($d, $front) {
                $rows = app(HandoverList::class)->rows(today(), false, null);
                $d->keep('handover', Handover::create([
                    'user_id' => $front->id, 'user_name' => $front->name, 'building_id' => null, 'building_label' => 'All buildings', 'everything' => false,
                    'for_date' => today()->toDateString(), 'rows' => collect($rows)->values()->all(),
                ] + HandoverList::totals($rows)));
                $house = app(HousekeepingList::class)->blocks(today());
                $totals = HousekeepingList::totals($house);
                $d->keep('housekeepingList', Handover::create([
                    'user_id' => $front->id, 'user_name' => $front->name, 'building_id' => null, 'building_label' => 'All buildings', 'everything' => false,
                    'for_date' => today()->toDateString(), 'kind' => 'housekeeping', 'rows' => $house, 'rooms' => $totals['occupancy'], 'others' => $totals['checkout'], 'pax' => 0, 'others_pax' => 0,
                ]));
            }));
        }
    }

    // ------------------------------------------------------------------ building blocks (queued, then played in time order)

    private function event(int $day, string $time, Closure $fn, int $rank = 0): void
    {
        $this->events[] = [$day, $time, $rank * 100000 + count($this->events), $fn];
    }

    /** $who is a key of the guest list, or a new name ("Mr Owen Placeholder"). */
    private function stay(string $key, string $room, string $who, int $arrive, int $leave, float $rate, array $o = []): void
    {
        $created = $o['created'] ?? $arrive;
        $this->event($created, $o['time'] ?? '08:' . str_pad((string) (count($this->events) % 55), 2, '0', STR_PAD_LEFT), function () use ($key, $room, $who, $arrive, $leave, $rate, $o) {
            $d = $this->demo;
            $guests = $d->get('guests');
            if (isset($guests[$who])) {
                $data = ['guest_id' => $guests[$who]->id, 'guest_name' => trim($guests[$who]->first_name . ' ' . $guests[$who]->last_name)];
            } else {
                [$title, $name] = explode(' ', $who, 2);
                $data = ['guest_initials' => $title, 'guest_name' => $name];
            }
            $data += [
                'arrival_date' => $d->date($arrive), 'planned_departure' => $d->date($leave), 'rate' => $rate, 'arrived' => $o['arrived'] ?? true,
                'company_id' => isset($o['company']) ? $d->get('companies')[$o['company']]->id : null, 'notes' => $o['notes'] ?? null, 'pax' => 1,
            ];
            $stay = app(StayService::class)->create($this->rooms[$room], $data, $d->get('front')->id);
            if (isset($o['with'])) {
                $other = $guests[$o['with']];
                app(StayPeople::class)->add($stay, ['guest_id' => $other->id, 'initials' => $other->initials, 'name' => trim($other->first_name . ' ' . $other->last_name)]);
            }
            $this->stays[$key] = $stay->fresh();
        });
    }

    private function leave(string $key, int $day, string $time, bool $late): void
    {
        app(StayService::class)->checkOut($this->stays[$key]->fresh(), $this->demo->day($day), $this->demo->moment($day, $time), $late);
    }

    private function charge(string $key, string $kind, float $amount, int $day, string $what, string $time = '13:00'): void
    {
        $this->event($day, $time, fn () => $this->stays[$key]->charges()->create([
            'kind' => $kind, 'amount' => $amount, 'charged_on' => $this->demo->date($day), 'description' => $what, 'created_by' => $this->demo->get('front')->id,
        ]));
    }

    private function pay(string $key, float $amount, string $method, int $day, string $time): void
    {
        $this->event($day, $time, fn () => $this->payment($key, $amount, $method, $day));
    }

    private function payment(string $key, float $amount, string $method, int $day): Payment
    {
        $d = $this->demo;
        $stay = $this->stays[$key]->fresh();
        $payment = Payment::create([
            'amount' => $amount, 'paid_on' => $d->date($day), 'method' => $method, 'created_by' => $d->get('front')->id,
        ] + Refunds::paymentFields($method, $d->paymentInput($method, $stay->guest_name, $d->date($day))));
        $payment->allocations()->create(['stay_id' => $stay->id, 'amount' => $amount]);
        Refunds::afterPayment($stay);

        return $payment;
    }
}
