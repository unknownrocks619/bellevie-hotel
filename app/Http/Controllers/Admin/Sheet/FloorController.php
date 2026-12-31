<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Eng\Asset;
use App\Models\Sheet\Building;
use App\Models\Sheet\Floor;
use Illuminate\Http\Request;

/** Floors only exist inside a building; they are generated in one go from a starting number and a count. */
class FloorController extends Controller
{
    public function generate(Request $request, Building $building)
    {
        $data = $request->validate([
            'start' => ['required', 'integer', 'between:-3,200'],
            'count' => ['required', 'integer', 'between:1,60'],
        ]);

        $existing = $building->floors()->pluck('number')->all();
        $made = $skipped = 0;
        for ($n = $data['start']; $n < $data['start'] + $data['count']; $n++) {
            if (in_array($n, $existing, true)) {
                $skipped++;
                continue;
            }
            $building->floors()->create(['number' => $n]);
            $made++;
        }

        $msg = $made . ' ' . ($made === 1 ? 'floor' : 'floors') . " generated in {$building->name}.";
        if ($skipped) {
            $msg .= " {$skipped} already existed and were left as they are.";
        }

        return back()->with($made ? 'success' : 'error', $made ? $msg : 'Those floors already exist.');
    }

    public function update(Request $request, Floor $floor)
    {
        $data = $request->validate(['label' => ['nullable', 'string', 'max:80']]);
        $floor->update(['label' => $data['label'] ?: null]);

        return back()->with('success', 'Floor renamed.');
    }

    public function destroy(Floor $floor)
    {
        if ($floor->rooms()->whereHas('stays')->exists()) {
            return back()->with('error', 'This floor has rooms with guest records, so it cannot be deleted.');
        }
        if (Asset::inRooms($floor->rooms()->pluck('id'))->exists()) {
            return back()->with('error', 'This floor has rooms with machines in them, so it cannot be deleted. Move them first (Engineering → Machines).');
        }
        $title = $floor->heading();
        $floor->delete(); // its empty rooms go with it

        return back()->with('success', "{$title} deleted.");
    }
}
