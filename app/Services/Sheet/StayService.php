<?php

namespace App\Services\Sheet;

use App\Models\Setting;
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

        if ($other = $this->conflicts($room, $from, $to, $ignoreStayId)->first()) {
            $otherEnd = $other->checked_out_on ?? $other->planned_departure;
            throw ValidationException::withMessages(['room_id' => "Room {$room->number} is taken by {$other->guest_name} from {$other->arrival_date->format('d M')}" . ($otherEnd ? ' to ' . $otherEnd->format('d M') : '') . '.']);
        }
    }

    /** The stays of the room that overlap [from, to] (`to` null = open ended); the check-out day itself is free. */
    public function conflicts(Room $room, Carbon $from, ?Carbon $to, ?int $ignoreStayId = null): \Illuminate\Support\Collection
    {
        return $room->stays()->where('status', '!=', 'cancelled')->when($ignoreStayId, fn ($q) => $q->where('id', '!=', $ignoreStayId))->get()
            ->filter(function (Stay $other) use ($from, $to) {
                $otherEnd = $other->checked_out_on ?? $other->planned_departure; // null = still open

                return ($to === null || $other->arrival_date->lt($to)) && ($otherEnd === null || $otherEnd->gt($from));
            })->values();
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
        $this->assertMovable($stay, $to, $on, $reason);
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

    /** What has to be true before a guest can be moved (to a free room, or merged into the same guest's record): not the room they are in, a date and a reason. */
    public function assertMovable(Stay $stay, Room $to, Carbon $on, string $reason): void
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
    }

    public function checkIn(Stay $stay): void
    {
        $stay->update(['status' => 'in_house', 'status_id' => null]);
    }

    /**
     * The hotel's check-out time (Settings), "HH:MM". Anything that is not a time falls back to 11:00.
     */
    public static function checkOutTime(): string
    {
        $t = (string) Setting::get('check_out_time', '11:00');

        return preg_match('/^([01]?\d|2[0-3]):([0-5]\d)/', $t, $m) ? sprintf('%02d:%s', $m[1], $m[2]) : '11:00';
    }

    /**
     * Is the "past the check-out time + grace, a guest due out today and still in the house shows CONTINUE by itself" routine switched on?
     * Settings → Pricing → Stay times (`sheet_auto_continue`, '1' / '0'). Nothing saved = off, so it changes nothing until the hotel turns it on.
     * Only the automatic part follows it: CONTINUE picked by hand (a label) works either way.
     */
    public static function autoContinueOn(): bool
    {
        return Setting::get('sheet_auto_continue', '0') === '1';
    }

    /**
     * Minutes after the check-out time a guest is still given to leave. It is the Door cards grace (`doorcards_grace_minutes`, Door cards →
     * Set up, 90 unless changed): one "how long past check-out time is still on time" for the hotel.
     */
    public static function graceMinutes(): int
    {
        return DoorCards::graceMinutes();
    }

    /**
     * The moment, on the hotel's clock, after which a guest due out on `$day` and still in the house is no longer "leaving": the check-out time
     * of that day plus the grace (12:00 + 30 minutes = 12:30).
     */
    public static function leaveByAt(Carbon $day): Carbon
    {
        return Carbon::parse($day->toDateString() . ' ' . self::checkOutTime() . ':00', DayCloser::timezone())->addMinutes(self::graceMinutes());
    }

    /**
     * Has that moment passed (hotel clock)? Minute by minute like isLate(): exactly at 12:30 the guest is still on time, 12:31 is past it.
     */
    public static function pastLeaveBy(Carbon $day, ?Carbon $now = null): bool
    {
        return DayCloser::clock($now)->format('Y-m-d H:i') > self::leaveByAt($day)->format('Y-m-d H:i');
    }

    /**
     * Is a check-out recorded at this moment, for this check-out date, after the hotel's check-out time? The time of day is only known
     * for a check-out recorded on the day itself (on the hotel's clock), so a back-dated check-out is never late.
     */
    public static function isLate(Carbon $on, ?Carbon $at): bool
    {
        if (!$at) {
            return false;
        }
        $hotel = DayCloser::clock($at);

        return $hotel->toDateString() === $on->toDateString() && $hotel->format('H:i') > self::checkOutTime();
    }

    /**
     * Check the guest out. Pass `$at` (the moment of the check-out) to have a check-out after the hotel's check-out time marked as a late
     * check-out, or `$late` to force it (the LATE CHECKOUT choice in the Rooms status menu). A late check-out is still a check-out: the
     * room is freed and nothing is charged for it. Without `$at` (a check-out read from the Google Sheet) the time is unknown.
     */
    public function checkOut(Stay $stay, Carbon $on, ?Carbon $at = null, ?bool $late = null): void
    {
        $on = $on->copy()->startOfDay();
        $stay->update([
            'status' => 'checked_out', 'status_id' => null, 'checked_out_on' => $on,
            'checked_out_at' => $at?->copy()->utc(), 'late_checkout' => $late ?? self::isLate($on, $at),
        ]);
    }

    /**
     * Undo a check-out. The guest is in the room again today, so the room must have stayed theirs up to today: the
     * planned dates alone miss someone who took it on the departure day, which counts as a normal turnover.
     */
    public function reopen(Stay $stay): void
    {
        if ($other = $stay->room->stays()->where('status', 'in_house')->where('id', '!=', $stay->id)->first()) {
            throw ValidationException::withMessages(['room_id' => "Room {$stay->room->number} has {$other->guest_name} in the house, so this check-out cannot be undone. Move {$other->guest_name} to another room first."]);
        }
        // Past the planned departure the guest is overdue: they hold the room until today (null = open ended).
        $this->assertRoomFree($stay->room, $stay->arrival_date, $stay->planned_departure?->max(today()), $stay->id);
        $stay->update(['status' => 'in_house', 'status_id' => null, 'checked_out_on' => null, 'checked_out_at' => null, 'late_checkout' => false]);
    }
}
