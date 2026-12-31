<?php

namespace App\Http\Controllers\Admin\Engineering;

use App\Http\Controllers\Controller;
use App\Models\Eng\Asset;
use App\Models\Eng\Job;
use App\Models\Sheet\Room;
use App\Models\User;
use App\Services\Engineering\PhotoStore;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Shared helpers for the Engineering admin controllers. */
abstract class EngineeringController extends Controller
{
    protected function user(): User
    {
        return auth()->user();
    }

    /** Prices of machines and parts, and what repairs cost, are hidden from staff without engineering.see_costs. */
    protected function seeCosts(): bool
    {
        return $this->user()->hasPermission('engineering', 'see_costs');
    }

    /** Rooms for the "Room or place" picker, by building, in room-number order. */
    protected function roomGroups(): Collection
    {
        return Room::with('building')->get()
            ->sort(fn (Room $a, Room $b) => [$a->building->sort_order, $a->building->name] <=> [$b->building->sort_order, $b->building->name]
                ?: strnatcasecmp($a->number, $b->number))
            ->groupBy(fn (Room $r) => $r->building->name);
    }

    /** The named places (Reception, Roof…) used so far. */
    protected function places(): array
    {
        return Asset::query()->whereNotNull('place')->where('place', '!=', '')->distinct()->pluck('place')
            ->merge(Job::query()->whereNotNull('place')->where('place', '!=', '')->distinct()->pluck('place'))
            ->unique(fn ($p) => mb_strtolower($p))->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /** The value of the "Room or place" picker for a spot: "room:12", "place:Reception" or "". */
    protected function whereValue(?int $roomId, ?string $place): string
    {
        return $roomId ? "room:{$roomId}" : (filled($place) ? "place:{$place}" : '');
    }

    /** [room id, place] of a picker value; [null, null] when nothing usable was chosen. */
    protected function parseWhere(string $where, string $newPlace = ''): array
    {
        if (str_starts_with($where, 'room:')) {
            $id = (int) substr($where, 5);

            return Room::whereKey($id)->exists() ? [$id, null] : [null, null];
        }
        $place = trim(str_starts_with($where, 'place:') ? substr($where, 6) : ($where === 'new' ? $newPlace : ''));

        return [null, $place !== '' ? $place : null];
    }

    /** The chosen room or place of a submitted form, or back to it with a message. */
    protected function spot(Request $request): array
    {
        $request->validate(['where' => 'required|string|max:130', 'place_new' => 'nullable|required_if:where,new|string|max:120'],
            ['where.required' => 'Choose a room or a place.', 'place_new.required_if' => 'Type the name of the place.']);
        [$roomId, $place] = $this->parseWhere((string) $request->input('where'), (string) $request->input('place_new'));
        if (!$roomId && $place === null) {
            throw ValidationException::withMessages(['where' => 'Choose a room or a place.']);
        }

        return [$roomId, $place === null ? null : mb_substr($place, 0, 120)];
    }

    /** Upload the form's photos to the job. Returns a message when some could not be uploaded. */
    protected function attachPhotos(Request $request, Job $job, PhotoStore $store, string $stage): ?string
    {
        $files = array_values((array) $request->file('photos', []));

        return $files ? $store->attach($job, $files, $this->user(), $stage)[1] : null;
    }
}
