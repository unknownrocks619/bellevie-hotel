<?php

namespace App\Services\Engineering;

use App\Models\Eng\Asset;
use App\Models\Eng\Job;
use App\Models\Sheet\Room;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Everything that writes a line of history: report a problem, finish or cancel it, mark a regular check done, move a machine.
 * The controllers validate the input; a rule that can't be met throws EngineeringException with a message for the user.
 */
class Jobs
{
    /**
     * $data: asset_id?, room_id?, place?, fault, details?, noticed_by? (guest|staff), block_room?
     * Without a room or place the report is filed where the machine is.
     *
     * @return array{job: Job, roomNotBlocked: bool} roomNotBlocked: blocking was asked for and could not be done
     */
    public static function report(array $data, User $by): array
    {
        return DB::transaction(function () use ($data, $by) {
            $asset = !empty($data['asset_id']) ? Asset::findOrFail($data['asset_id']) : null;
            [$roomId, $place] = self::spot($data['room_id'] ?? null, $data['place'] ?? null);
            if (!$roomId && $place === null && $asset) {
                [$roomId, $place] = self::spotOf($asset);
            }
            $fault = ($data['fault'] ?? null) ?: null;

            $block = false;
            $refused = false;
            if ($roomId && !empty($data['block_room'])) {
                $room = Room::findOrFail($roomId);
                // a room Engineering blocked already must stay blocked for this job too
                $block = RoomBlock::block($room, $fault ?? 'Problem') || RoomBlock::isEngineeringBlock($room);
                $refused = !$block;
            }

            $job = Job::create([
                'asset_id' => $asset?->id, 'room_id' => $roomId, 'place' => $place, 'kind' => 'problem', 'status' => 'open',
                'fault' => $fault, 'details' => ($data['details'] ?? null) ?: null, 'noticed_by' => ($data['noticed_by'] ?? null) ?: null,
                'reported_by' => $by->id, 'reported_at' => now(), 'blocked_room' => $block,
            ]);

            return ['job' => $job, 'roomNotBlocked' => $refused];
        });
    }

    /**
     * $data: done_note, done_by_name?, cost?, paid_by? (hotel|supplier), and the part used, if any: part_stock_id (a piece
     * in Engineering stock), or else for one that was not in stock: part_name?, part_serial?, part_warranty_months?
     */
    public static function finish(Job $job, array $data, User $by): Job
    {
        $note = trim((string) ($data['done_note'] ?? ''));
        if ($note === '') {
            throw new EngineeringException('Say what was done.');
        }

        return DB::transaction(function () use ($job, $data, $by, $note) {
            $job = self::lockOpen($job);
            $part = !empty($data['part_stock_id']) ? self::stockPart($job, (int) $data['part_stock_id'], $by) : self::typedPart($job, $data, $by);
            $job->update([
                'status' => 'done', 'done_note' => $note, 'done_by_name' => ($data['done_by_name'] ?? null) ?: null, 'done_at' => now(),
                'cost' => self::amount($data['cost'] ?? null), 'paid_by' => ($data['paid_by'] ?? null) ?: 'hotel', 'part_id' => $part?->id,
            ]);
            RoomBlock::release($job);

            return $job;
        });
    }

    public static function cancel(Job $job, string $reason, User $by): Job
    {
        return DB::transaction(function () use ($job, $reason) {
            $job = self::lockOpen($job);
            $job->update(['status' => 'cancelled', 'cancel_reason' => mb_substr(trim($reason), 0, 255)]);
            RoomBlock::release($job);

            return $job;
        });
    }

    /** $data: done_note?, done_by_name?, cost?, paid_by?. The next check is counted from today, the day it was done. */
    public static function checkDone(Asset $asset, array $data, User $by): Job
    {
        return DB::transaction(function () use ($asset, $data, $by) {
            $fresh = Asset::whereKey($asset->getKey())->lockForUpdate()->firstOrFail();
            if ($fresh->retired_at || !$fresh->check_every_months) {
                throw new EngineeringException('This machine has no regular check.');
            }
            [$roomId, $place] = self::spotOf($fresh);
            $job = Job::create([
                'asset_id' => $fresh->id, 'room_id' => $roomId, 'place' => $place, 'kind' => 'check', 'status' => 'done',
                'reported_by' => $by->id, 'reported_at' => now(), 'done_at' => now(),
                'done_note' => trim((string) ($data['done_note'] ?? '')) ?: null, 'done_by_name' => ($data['done_by_name'] ?? null) ?: null,
                'cost' => self::amount($data['cost'] ?? null), 'paid_by' => ($data['paid_by'] ?? null) ?: 'hotel',
            ]);
            $fresh->update(['next_check_on' => EngineeringSettings::today()->addMonthsNoOverflow($fresh->check_every_months)->toDateString()]);
            $asset->setRawAttributes($fresh->getAttributes(), true);

            return $job;
        });
    }

    /** A piece from stock put into use from its own page: into a machine, or else a room or a named place. */
    public static function install(Asset $piece, ?Asset $machine, ?int $roomId, ?string $place, User $by): Job
    {
        return DB::transaction(function () use ($piece, $machine, $roomId, $place, $by) {
            Stock::putToUse($piece, $machine, $roomId, $place, $by);
            [$roomId, $place] = self::spotOf($machine ?? $piece);

            // on the machine's history when it went into one, else the first line of the piece's own
            $job = Job::create([
                'asset_id' => ($machine ?? $piece)->id, 'part_id' => $machine ? $piece->id : null,
                'room_id' => $roomId, 'place' => $place, 'kind' => 'move', 'status' => 'done',
                'reported_by' => $by->id, 'reported_at' => now(), 'done_at' => now(), 'done_by_name' => $by->name,
                'done_note' => $machine ? "Fitted {$piece->name}" : "Put in {$piece->whereLabel()}",
            ]);
            if (!$machine) {
                $piece->update(['fitted_after_job_id' => $job->id]); // that line is the fitting itself
            }

            return $job;
        });
    }

    /**
     * A fitting recorded by mistake. A piece from stock goes back into stock (Stock::takeBack); a part typed by hand was never
     * in it and is simply removed. Returns the machine it was in, or null for a piece that was put into a room or a place.
     */
    public static function undoFitting(Asset $part, User $by): ?Asset
    {
        return DB::transaction(function () use ($part, $by) {
            $fresh = Asset::whereKey($part->getKey())->lockForUpdate()->first();
            if (!$fresh) {
                throw new EngineeringException('That part has been removed already.');
            }
            if ($fresh->retired_at) {
                throw new EngineeringException("{$fresh->name} has been retired since, so its fitting can't be undone.");
            }
            $machine = $fresh->parent;
            if ($fresh->item_id === null && !$machine) {
                throw new EngineeringException('This is not a fitted part.');
            }
            $name = $fresh->name;
            $stocked = $fresh->item_id !== null;
            [$roomId, $place] = self::spotOf($machine ?? $fresh);
            if ($stocked) {
                Stock::takeBack($fresh, $by);
            }
            // the repair stays in the history, without a part that was never used (lines about the fitting itself keep it)
            Job::where('part_id', $fresh->id)->where('kind', '!=', 'move')->get()->each->update(['part_id' => null]);
            if (!$stocked) {
                $fresh->delete();
            }
            Job::create([
                'asset_id' => ($machine ?? $fresh)->id, 'part_id' => $machine && $stocked ? $fresh->id : null,
                'room_id' => $roomId, 'place' => $place, 'kind' => 'move', 'status' => 'done',
                'reported_by' => $by->id, 'reported_at' => now(), 'done_at' => now(), 'done_by_name' => $by->name,
                'done_note' => "Fitting undone: {$name}",
            ]);

            return $machine;
        });
    }

    /** To a room or else a named place; the history stays with the machine. A piece in stock is put into use instead. */
    public static function move(Asset $asset, ?int $roomId, ?string $place, User $by): Job
    {
        [$roomId, $place] = self::spot($roomId, $place);
        if (!$roomId && $place === null) {
            throw new EngineeringException('Choose a room or a place.');
        }

        return DB::transaction(function () use ($asset, $roomId, $place, $by) {
            $fresh = Asset::whereKey($asset->getKey())->lockForUpdate()->firstOrFail();
            match (true) {
                $fresh->state() === 'retired' => throw new EngineeringException('This machine is retired.'),
                $fresh->state() === 'fitted' => throw new EngineeringException('A fitted part moves with its machine.'),
                $fresh->state() === 'stock' && $fresh->item_id !== null => throw new EngineeringException('This piece is still in stock. Put it into use first.'),
                $fresh->room_id === $roomId && $fresh->place === $place => throw new EngineeringException('It is there already.'),
                default => null,
            };
            $from = $fresh->room_id || filled($fresh->place) ? $fresh->whereLabel() : null;   // nothing to say it moved from
            $fresh->update(['room_id' => $roomId, 'place' => $place]);
            $fresh->unsetRelation('room');
            $to = $fresh->whereLabel();

            $job = Job::create([
                'asset_id' => $fresh->id, 'room_id' => $roomId, 'place' => $place, 'kind' => 'move', 'status' => 'done',
                'reported_by' => $by->id, 'reported_at' => now(), 'done_at' => now(), 'done_by_name' => $by->name,
                'done_note' => $from ? "Moved from {$from} to {$to}" : "Put in {$to}",
            ]);
            $asset->setRawAttributes($fresh->getAttributes(), true);
            $asset->unsetRelation('room');

            return $job;
        });
    }

    /** The open job, locked until the transaction ends: of two people finishing it, the second is told. */
    private static function lockOpen(Job $job): Job
    {
        // the room before the job, so two jobs of one room finished at once take turns and the last one frees it
        if ($job->room_id) {
            Room::whereKey($job->room_id)->lockForUpdate()->first();
        }
        $fresh = Job::whereKey($job->getKey())->lockForUpdate()->first();
        if (!$fresh || !$fresh->isOpen()) {
            throw new EngineeringException('This job is already finished or cancelled.');
        }

        return $fresh;
    }

    /** A piece from Engineering stock: fitted in the job's machine, or put in its room / place when no machine was picked. */
    private static function stockPart(Job $job, int $id, User $by): Asset
    {
        $piece = Asset::find($id) ?? throw new EngineeringException('That piece is no longer in stock.');
        Stock::putToUse($piece, $job->asset, $job->room_id, $job->place, $by);

        return $piece;
    }

    /** A part typed in by name: fitted in the job's machine, or kept in its room / place when no machine was picked. */
    private static function typedPart(Job $job, array $data, User $by): ?Asset
    {
        $name = trim((string) ($data['part_name'] ?? ''));
        if ($name === '') {
            return null;
        }
        $serial = trim((string) ($data['part_serial'] ?? '')) ?: null;
        $months = $data['part_warranty_months'] ?? null;

        $part = new Asset([
            'type' => mb_substr($name, 0, 255), 'serial' => $serial, 'no_serial' => $serial === null, 'created_by' => $by->id,
            'parent_id' => $job->asset_id, 'room_id' => $job->asset_id ? null : $job->room_id, 'place' => $job->asset_id ? null : $job->place,
        ]);
        $part->setWarranty($months === null || $months === '' ? null : (int) $months, EngineeringSettings::today());
        $part->save();

        return $part;
    }

    /** [room id, place]: a room wins over a typed place. */
    private static function spot(mixed $roomId, ?string $place): array
    {
        return $roomId ? [(int) $roomId, null] : [null, trim((string) $place) ?: null];
    }

    private static function spotOf(Asset $asset): array
    {
        $at = $asset->parent_id && $asset->parent ? $asset->parent : $asset;

        return self::spot($at->room_id, $at->place);
    }

    private static function amount(mixed $value): ?float
    {
        return $value === null || $value === '' ? null : (float) $value;
    }
}
