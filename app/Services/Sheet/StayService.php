<?php

namespace App\Services\Sheet;

use App\Models\Sheet\Room;
use App\Models\Sheet\Stay;
use App\Models\Sheet\StayMove;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Stay lifecycle rules: a room holds one guest at a time (same-day turnover is fine). */
class StayService
{
    /**
     * Which of these rooms can't take a guest for [from, to] (`to` null = open ended): room id => why. One query for all rooms.
     * Same rule as assertRoomFree(): a blocked room, or another stay that overlaps (the check-out day itself is free).
     */
    public function unavailable(\Illuminate\Support\Collection $rooms, Carbon $from, ?Carbon $to): array
    {
        $out = [];
        foreach ($rooms as $room) {
            if ($room->isBlocked()) {
                $out[$room->id] = 'Blocked' . ($room->block_reason ? ' (' . $room->block_reason . ')' : '');
            }
        }
        $stays = Stay::whereIn('room_id', $rooms->pluck('id'))->where('status', '!=', 'cancelled')->get(['id', 'room_id', 'guest_name', 'arrival_date', 'planned_departure', 'checked_out_on']);
        foreach ($stays as $other) {
            if (isset($out[$other->room_id])) {
                continue;
            }
            $otherEnd = $other->checked_out_on ?? $other->planned_departure;
            if (($to === null || $other->arrival_date->lt($to)) && ($otherEnd === null || $otherEnd->gt($from))) {
                $out[$other->room_id] = "Taken by {$other->guest_name} from {$other->arrival_date->format('d M')}" . ($otherEnd ? ' to ' . $otherEnd->format('d M') : '');
            }
        }

        return $out;
    }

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

        // all or nothing: a refused guest or companion leaves no half-made check-in behind
        return DB::transaction(function () use ($room, $d, $userId, $arrival, $planned) {
            // the guest is saved in the guest list first (or an existing guest is chosen), then those details go onto the stay
            $who = (new SheetGuests)->forForm($d);

            $others = StayPeople::filled($d['people'] ?? []);

            $stay = Stay::create($who + [
                'room_id'           => $room->id,
                'company_id'        => $d['company_id'] ?? null,
                'pax'               => max((int) ($d['pax'] ?? 1), 1 + count($others)),
                'arrival_date'      => $arrival,
                'planned_departure' => $planned,
                'rate'              => $d['rate'] ?? 0,
                'notes'             => $d['notes'] ?? null,
                'status'            => ($d['arrived'] ?? true) ? 'in_house' : 'reserved',
                'created_by'        => $userId,
            ]);
            foreach ($others as $person) {
                app(StayPeople::class)->add($stay, $person);
            }

            return $stay;
        });
    }

    /**
     * Move a guest to another room during the stay: the same stay continues (arrival, days, charges and payments stay as they are),
     * the old room is free from now on and the new room holds the guest from `$on`. Every move is recorded with its reason.
     */
    public function move(Stay $stay, Room $to, Carbon $on, string $reason, ?int $userId): StayMove
    {
        $reason = trim($reason);
        $on = $on->copy()->startOfDay();
        $fail = fn (string $m) => throw ValidationException::withMessages(['to_room_id' => $m]);

        if (!in_array($stay->status, ['reserved', 'in_house'], true)) {
            $fail('Only a guest who is reserved or in the house can be moved to another room.');
        }
        if ($to->id === $stay->room_id) {
            $fail('The guest is already in that room.');
        }
        if ($on->lt($stay->arrival_date)) {
            $fail('The move date cannot be before the arrival date (' . $stay->arrival_date->format('d/m/Y') . ').');
        }
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Say why the guest is being moved.']);
        }
        $planned = $stay->planned_departure && $stay->planned_departure->gt($on) ? $stay->planned_departure : null;   // overdue = still open
        $this->assertRoomFree($to, $on, $planned, $stay->id);

        $label = fn (Room $r) => $r->building->name . ' · ' . $r->floor->heading() . ' · Room ' . $r->number;

        return DB::transaction(function () use ($stay, $to, $on, $reason, $userId, $label) {
            $from = $stay->room()->with('building', 'floor')->first();
            $to->loadMissing('building', 'floor');
            $stay->update(['room_id' => $to->id]);

            return StayMove::create([
                'stay_id' => $stay->id, 'from_room_id' => $from->id, 'to_room_id' => $to->id,
                'from_label' => $label($from), 'to_label' => $label($to),
                'moved_on' => $on, 'reason' => mb_substr($reason, 0, 255), 'user_id' => $userId,
            ]);
        });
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
