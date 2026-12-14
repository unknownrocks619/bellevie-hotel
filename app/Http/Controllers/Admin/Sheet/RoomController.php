<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Sheet\Building;
use App\Models\Sheet\Floor;
use App\Models\Sheet\Room;
use App\Models\Sheet\Tag;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Rooms of a floor, and the tags put on them ("101 → Double bed"). */
class RoomController extends Controller
{
    /** Several rooms in one go: first number, how many, optional prefix, tags and rate for all of them. */
    public function generate(Request $request, Floor $floor)
    {
        $data = $request->validate([
            'first'        => ['required', 'integer', 'min:0', 'max:99999'],
            'count'        => ['required', 'integer', 'between:1,100'],
            'prefix'       => ['nullable', 'string', 'max:10'],
            'default_rate' => ['nullable', 'numeric', 'min:0'],
            'tags'         => ['nullable', 'array'],
            'tags.*'       => ['string', 'max:60'],
        ]);

        $prefix = trim((string) ($data['prefix'] ?? ''));
        $existing = Room::where('building_id', $floor->building_id)->pluck('number')->map(fn ($n) => mb_strtolower($n))->flip();
        $made = $skipped = 0;
        for ($i = 0; $i < $data['count']; $i++) {
            $number = $prefix . ($data['first'] + $i);
            if ($existing->has(mb_strtolower($number))) {
                $skipped++;
                continue;
            }
            $room = $floor->rooms()->create(['building_id' => $floor->building_id, 'number' => $number, 'default_rate' => $data['default_rate'] ?? null]);
            if (!empty($data['tags'])) {
                $room->syncTagNames($data['tags']);
            }
            $made++;
        }

        $msg = "{$made} " . ($made === 1 ? 'room' : 'rooms') . ' added to ' . $floor->heading() . '.';
        if ($skipped) {
            $msg .= " {$skipped} already existed in this building and were skipped.";
        }

        return back()->with($made ? 'success' : 'error', $made ? $msg : 'Those room numbers already exist in this building.');
    }

    public function update(Request $request, Room $room)
    {
        $data = $request->validate([
            'number'       => ['required', 'string', 'max:30', Rule::unique('cs_rooms', 'number')->where('building_id', $room->building_id)->ignore($room->id)],
            'status'       => ['required', Rule::in(['active', 'blocked'])],
            'block_reason' => ['nullable', 'string', 'max:120'],
            'default_rate' => ['nullable', 'numeric', 'min:0'],
            'notes'        => ['nullable', 'string', 'max:255'],
            'tags'         => ['nullable', 'array'],
            'tags.*'       => ['string', 'max:60'],
        ], ['number.unique' => 'This building already has a room with that number.']);

        if ($data['status'] === 'blocked' && $room->stays()->active()->exists()) {
            return back()->with('error', "Room {$room->number} has a guest in it and cannot be blocked.");
        }

        $room->update([
            'number'       => trim($data['number']),
            'status'       => $data['status'],
            'block_reason' => $data['status'] === 'blocked' ? ($data['block_reason'] ?: 'Blocked') : null,
            'default_rate' => $data['default_rate'] ?? null,
            'notes'        => $data['notes'] ?? null,
        ]);
        $room->syncTagNames($data['tags'] ?? []);

        return back()->with('success', "Room {$room->number} saved.");
    }

    /** Add a tag to, or take it off, several rooms of the building at once. */
    public function bulkTags(Request $request, Building $building)
    {
        $data = $request->validate([
            'rooms'   => ['required', 'array', 'min:1'],
            'rooms.*' => ['integer'],
            'tag'     => ['required', 'string', 'max:60'],
            'mode'    => ['required', Rule::in(['add', 'remove'])],
        ]);

        $rooms = $building->rooms()->whereIn('id', $data['rooms'])->get();
        if ($data['mode'] === 'add') {
            $tag = Tag::named($data['tag']);
            foreach ($rooms as $r) {
                $r->tags()->syncWithoutDetaching([$tag->id]);
            }
            $msg = "Tagged {$rooms->count()} " . ($rooms->count() === 1 ? 'room' : 'rooms') . " “{$tag->name}”.";
        } else {
            $tag = Tag::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['tag']))])->first();
            if ($tag) {
                foreach ($rooms as $r) {
                    $r->tags()->detach($tag->id);
                }
            }
            $msg = "Removed the tag from {$rooms->count()} " . ($rooms->count() === 1 ? 'room' : 'rooms') . '.';
        }

        return back()->with('success', $msg);
    }

    public function destroy(Room $room)
    {
        if ($room->stays()->exists()) {
            return back()->with('error', "Room {$room->number} has guest records, so it cannot be deleted. Block it instead.");
        }
        $n = $room->number;
        $room->delete();

        return back()->with('success', "Room {$n} deleted.");
    }
}
