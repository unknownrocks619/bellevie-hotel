<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Stay;
use App\Services\Sheet\SheetService;
use App\Services\StayBilling;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Daily Sheet → Quick Pay: the rooms that still owe something, grouped by building and floor like the floor map, for the room picker on top of
 * the "Record payment" dialog. Read-only, and under the guest payment permission (sheet.payments): the payment itself is the normal
 * admin.sheet.payments.store.
 *
 * Listed like the floor map shows them: guests in the house and bookings for today or earlier that are not checked in yet, in active
 * buildings. A guest who has already left is not on the map and is not here (their balance is settled from Company Statements or Room history).
 */
class QuickPayController extends Controller
{
    /** Row tone on the floor map for each stay state (the cell colour). */
    private const TONE = ['overdue' => 'bad', 'noshow' => 'bad', 'departing' => 'warn', 'checkin' => 'soon', 'expected' => 'soon'];

    public function list(Request $request, SheetService $sheet, StayBilling $billing): JsonResponse
    {
        $today = today();
        $buildings = Building::active()->with('floors.rooms')->orderBy('sort_order')->orderBy('name')->get();
        $byRoom = $sheet->stays($today)->filter(fn (Stay $s) => in_array($s->status, ['in_house', 'reserved'], true))->groupBy('room_id');

        $floors = [];
        $withDue = [];
        foreach ($buildings as $b) {
            foreach ($b->floors as $f) {
                $rooms = [];
                foreach ($f->rooms->sortBy('number', SORT_NATURAL) as $room) {
                    $stays = [];
                    foreach ($byRoom->get($room->id, collect())->sortBy('arrival_date') as $s) {
                        $fig = $s->figures($today);
                        if ($fig['due'] <= 0.004) {
                            continue;
                        }
                        $stays[] = [
                            'id'      => $s->id,
                            'guest'   => $s->guest_name,
                            'name'    => $s->displayName(),
                            'company' => $s->company->name ?? 'Individual',
                            'pax'     => (int) $s->pax,
                            'from'    => $s->arrival_date->format('d/m/Y'),
                            'to'      => $s->planned_departure?->format('d/m/Y'),
                            'state'   => $s->state($today),
                            'total'   => $fig['total'],
                            'paid'    => $fig['paid'],
                            'due'     => $fig['due'],
                            // what the Record payment dialog is pointed at (the same as the cash icon on the guest's row)
                            'pay'     => ['action' => route('admin.sheet.payments.store', $s), 'ref' => $s->guest_name . ' · room ' . $room->number, 'balance' => round($fig['due'], 2), 'stay' => $s->id, 'invoices' => $billing->openInvoices($s)->all()],
                        ];
                    }
                    if ($stays) {
                        $rooms[] = ['id' => $room->id, 'number' => (string) $room->number, 'tone' => self::TONE[$stays[0]['state']] ?? 'in', 'due' => round(array_sum(array_column($stays, 'due')), 2), 'stays' => $stays];
                    }
                }
                if ($rooms) {
                    $withDue[$b->id] = ['id' => $b->id, 'name' => $b->name];
                    $floors[] = ['id' => $f->id, 'building_id' => $b->id, 'building' => $b->name, 'name' => $f->heading(), 'label' => $b->name . ' ' . $f->heading(), 'rooms' => $rooms];
                }
            }
        }

        return response()->json([
            'currency'  => Setting::get('currency_symbol', '$'),
            'amounts'   => $request->user()->hasPermission('sheet', 'map_amounts'),   // the amount on each cell is the floor map's own permission
            'buildings' => array_values($withDue),
            'floors'    => $floors,
        ])->header('Cache-Control', 'no-store');
    }
}
