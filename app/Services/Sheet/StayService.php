<?php

namespace App\Services\Sheet;

use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Stay lifecycle rules: a room holds one guest at a time (same-day turnover is fine). */
class StayService
{
    /** Refuse when another stay overlaps [from, to] in the room. `to` null = open ended. */
    public function assertRoomFree(Room $room, Carbon $from, ?Carbon $to, ?int $ignoreStayId = null): void
    {
        if ($room->isBlocked()) {
            throw ValidationException::withMessages(['room_id' => "Room {$room->number} is blocked ({$room->block_reason})."]);
        }

        foreach ($room->stays()->where('status', '!=', 'cancelled')->when($ignoreStayId, fn ($q) => $q->where('id', '!=', $ignoreStayId))->get() as $other) {
            $otherEnd = $other->checked_out_on ?? $other->planned_departure; // null = still open
            $startsBeforeNewEnds = $to === null || $other->arrival_date->lt($to);
            $endsAfterNewStarts = $otherEnd === null || $otherEnd->gt($from);
            if ($startsBeforeNewEnds && $endsAfterNewStarts) {
                throw ValidationException::withMessages(['room_id' => "Room {$room->number} is taken by {$other->guest_name} from {$other->arrival_date->format('d M')}" . ($otherEnd ? ' to ' . $otherEnd->format('d M') : '') . '.']);
            }
        }
    }

    public function create(Room $room, array $d, ?int $userId): Stay
    {
        $arrival = Carbon::parse($d['arrival_date'])->startOfDay();
        $planned = !empty($d['planned_departure']) ? Carbon::parse($d['planned_departure'])->startOfDay() : null;
        $this->assertRoomFree($room, $arrival, $planned);

        return Stay::create([
            'room_id'           => $room->id,
            'company_id'        => $d['company_id'] ?? null,
            'guest_name'        => trim($d['guest_name']),
            'pax'               => $d['pax'] ?? 1,
            'arrival_date'      => $arrival,
            'planned_departure' => $planned,
            'rate'              => $d['rate'] ?? 0,
            'notes'             => $d['notes'] ?? null,
            'status'            => ($d['arrived'] ?? true) ? 'in_house' : 'reserved',
            'created_by'        => $userId,
        ]);
    }

    public function checkIn(Stay $stay): void
    {
        $stay->update(['status' => 'in_house', 'status_id' => null]);
    }

    public function checkOut(Stay $stay, Carbon $on): void
    {
        $stay->update(['status' => 'checked_out', 'status_id' => null, 'checked_out_on' => $on->copy()->startOfDay()]);
    }

    public function reopen(Stay $stay): void
    {
        $this->assertRoomFree($stay->room, $stay->arrival_date, $stay->planned_departure, $stay->id);
        $stay->update(['status' => 'in_house', 'status_id' => null, 'checked_out_on' => null]);
    }
}
