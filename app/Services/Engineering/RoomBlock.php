<?php

namespace App\Services\Engineering;

use App\Models\Eng\Job;
use App\Models\Sheet\Room;
use Illuminate\Support\Facades\DB;

/**
 * "The room cannot be sold until this is fixed": blocks the room on the Daily Sheet with a reason that starts with
 * "Engineering:", and frees it when no open job needs it any more. A block made for another reason is never touched.
 */
class RoomBlock
{
    public const PREFIX = 'Engineering:';

    /** False when a guest has the room (the rule of Buildings & Rooms: in house or reserved) or it is blocked already. */
    public static function block(Room $room, string $fault): bool
    {
        return DB::transaction(function () use ($room, $fault) {
            $fresh = Room::whereKey($room->getKey())->lockForUpdate()->firstOrFail();
            $can = !$fresh->isBlocked() && !$fresh->stays()->active()->exists();
            if ($can) {
                $fresh->update(['status' => 'blocked', 'block_reason' => mb_substr(self::PREFIX . ' ' . $fault, 0, 120)]);
            }
            $room->setRawAttributes($fresh->getAttributes(), true);

            return $can;
        });
    }

    public static function isEngineeringBlock(Room $room): bool
    {
        return $room->isBlocked() && str_starts_with((string) $room->block_reason, self::PREFIX);
    }

    /** Call once $job is no longer open. */
    public static function release(Job $job): void
    {
        if (!$job->blocked_room || !$job->room_id) {
            return;
        }
        DB::transaction(function () use ($job) {
            $room = Room::whereKey($job->room_id)->lockForUpdate()->first();
            if (!$room || !self::isEngineeringBlock($room)
                || Job::open()->where('room_id', $room->id)->where('blocked_room', true)->where('id', '!=', $job->getKey())->exists()) {
                return;
            }
            $room->update(['status' => 'active', 'block_reason' => null]);
        });
    }
}
