<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Eng\Asset;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Stay;
use App\Models\Sheet\Tag;
use Illuminate\Http\Request;

/** Client Sheet → Setup: the hotel's buildings. Floors and rooms are managed inside each building. */
class BuildingController extends Controller
{
    public function index()
    {
        $buildings = Building::query()
            ->withCount(['floors', 'rooms', 'rooms as blocked_count' => fn ($q) => $q->where('status', 'blocked')])
            ->with(['floors' => fn ($q) => $q->withCount('rooms')])
            ->orderBy('sort_order')->orderBy('name')->get();

        return view('admin.sheet.setup.buildings', [
            'buildings' => $buildings,
            'hotel'     => Setting::get('hotel_name', 'Bellevie Hotel'),
        ]);
    }

    public function show(Building $building)
    {
        $building->load(['floors.rooms.tags']);

        return view('admin.sheet.setup.building', [
            'building' => $building,
            'hotel'    => Setting::get('hotel_name', 'Bellevie Hotel'),
            'allTags'  => Tag::orderBy('name')->get(),
            'tagChoices' => Tag::choices(),
            'inUse'    => Stay::active()->whereIn('room_id', $building->rooms()->pluck('id'))->pluck('room_id')->flip()->all(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['sort_order'] = (int) Building::max('sort_order') + 1;
        $building = Building::create($data);

        return redirect()->route('admin.sheet-setup.buildings.show', $building)
            ->with('success', "{$building->name} added. Generate its floors next.");
    }

    public function update(Request $request, Building $building)
    {
        $building->update($this->validated($request, $building));

        return back()->with('success', 'Building saved.');
    }

    public function destroy(Building $building)
    {
        if ($building->rooms()->whereHas('stays')->exists()) {
            return back()->with('error', 'This building has guest records, so it cannot be deleted. Switch it off instead.');
        }
        if (Asset::inRooms($building->rooms()->pluck('id'))->exists()) {
            return back()->with('error', 'This building has machines in its rooms, so it cannot be deleted. Move them first (Engineering → Machines).');
        }
        $name = $building->name;
        $building->delete();

        return redirect()->route('admin.sheet-setup.buildings.index')->with('success', "{$name} deleted.");
    }

    private function validated(Request $request, ?Building $building = null): array
    {
        $data = $request->validate([
            'name'      => ['required', 'string', 'max:120', \Illuminate\Validation\Rule::unique('cs_buildings', 'name')->ignore($building?->id)],
            'code'      => ['nullable', 'string', 'max:20'],
            'address'   => ['nullable', 'string', 'max:255'],
            'notes'     => ['nullable', 'string', 'max:2000'],
        ]);
        if ($building) {
            $data['is_active'] = $request->boolean('is_active');
        }

        return $data;
    }
}
