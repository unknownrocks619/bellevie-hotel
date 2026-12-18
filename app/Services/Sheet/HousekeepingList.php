<?php

namespace App\Services\Sheet;

use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The Housekeeping list of the Hand over dialog: one status for every room of every active building on a Daily Sheet day, the way the hotel's
 * Excel "room status report" has it (CLIENT, EMPTY, CHECK OUT), in the buildings, floors and rooms the hotel has set up (nothing hard-coded).
 *
 * The status comes from the Daily Sheet's own row states (Stay::state()), so this list and the sheet never disagree:
 *  - CLIENT    a guest is in the room and stays on: checked in today, or in the house and not leaving yet (checkin, continue);
 *  - CHECK OUT the room is being left: the guest checked out today, leaves today (departing) or is still open past the check-out date (overdue,
 *              "continue" after the date). Housekeeping has to turn that room round;
 *  - EMPTY     nobody in the room: no guest, a booking that has not arrived, or a guest who left on an earlier day.
 * A room the hotel has blocked, with nobody in it, is not on the list at all (not printed, not counted). A blocked room that has a guest is
 * listed by what the guest says. A room with a guest in it who stays on is CLIENT even if the guest before left today. OCCUPANCY is the number
 * of CLIENT rooms.
 */
class HousekeepingList
{
    /** The statuses and how they are written on paper. */
    public const STATUSES = ['client' => 'CLIENT', 'checkout' => 'CHECK OUT', 'empty' => 'EMPTY'];

    /** How many floors sit side by side on a printed row (BV2: 1-11 | 101-115 | 201-215, then 3001-3015 | 4001-4015 below). */
    public const FLOORS_PER_ROW = 3;

    /**
     * One room's status from the stays on it that day (Stay::onSheet rows); null for a blocked room with nobody in it (it is left off the list).
     *
     * @param Collection<int, Stay> $stays
     */
    public static function status(Room $room, Collection $stays, Carbon $day): ?string
    {
        $leaving = false;
        foreach ($stays as $stay) {
            switch ($stay->state($day)) {
                case 'checkin':
                case 'continue':
                    return 'client';
                case 'checkout':
                case 'departing':
                case 'overdue':
                    $leaving = true;
            }
        }

        if ($leaving) {
            return 'checkout';
        }

        return $room->isBlocked() ? null : 'empty';
    }

    /**
     * One block per building (the Daily Sheet's order, active buildings only), each with its floors (by number) and their rooms (natural order).
     * A building or floor left with no room to print is left out.
     *
     * @return array<int, array{id:int, name:string, occupancy:int, checkout:int, empty:int, floors: array<int, array{id:int, label:string, rooms: array<int, array{id:int, room:string, status:string}>}>}>
     */
    public function blocks(Carbon $day, ?int $buildingId = null): array
    {
        $buildings = app(HandoverList::class)->buildings()
            ->when($buildingId !== null, fn ($b) => $b->where('id', $buildingId))
            ->values();
        if ($buildings->isEmpty()) {
            return [];
        }
        $buildings->load(['floors.rooms']);

        $byRoom = Stay::onSheet($day)
            ->whereHas('room', fn ($r) => $r->whereIn('building_id', $buildings->pluck('id')->all()))
            ->get()
            ->groupBy('room_id');

        $out = [];
        foreach ($buildings as $building) {
            $count = array_fill_keys(array_keys(self::STATUSES), 0);
            $floors = [];
            foreach ($building->floors as $floor) {
                $rooms = [];
                foreach ($floor->rooms as $room) {
                    $status = self::status($room, $byRoom->get($room->id, collect()), $day);
                    if ($status === null) {   // blocked and empty: not printed, not counted
                        continue;
                    }
                    $count[$status]++;
                    $rooms[] = ['id' => $room->id, 'room' => (string) $room->number, 'status' => $status];
                }
                if ($rooms) {   // a floor with no room prints nothing
                    $floors[] = ['id' => $floor->id, 'label' => $floor->heading(), 'rooms' => $rooms];
                }
            }
            if (!$floors) {
                continue;
            }
            $out[] = ['id' => $building->id, 'name' => $building->name, 'occupancy' => $count['client'], 'checkout' => $count['checkout'], 'empty' => $count['empty'], 'floors' => $floors];
        }

        return $out;
    }

    /** Rooms with a client and rooms being left, over a list of blocks (what a Handover row keeps as rooms / others). */
    public static function totals(iterable $blocks): array
    {
        $t = ['occupancy' => 0, 'checkout' => 0, 'empty' => 0];
        foreach ($blocks as $b) {
            foreach ($t as $k => $_) {
                $t[$k] += (int) ($b[$k] ?? 0);
            }
        }

        return $t;
    }
}
