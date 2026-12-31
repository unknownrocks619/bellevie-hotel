<?php

namespace App\Http\Controllers\Admin\Engineering;

use App\Models\Eng\Asset;
use App\Models\Eng\Job;
use App\Models\Sheet\Room;
use App\Services\Engineering\EngineeringException;
use App\Services\Engineering\EngineeringSettings;
use App\Services\Engineering\Jobs;
use App\Services\Engineering\PhotoStore;
use App\Support\EngineeringUi;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * "Report a problem". Open to people who only have that tick (the front desk), so nothing here may show prices, costs or
 * anything else about a machine than what is needed to pick it.
 */
class ReportController extends EngineeringController
{
    /** ?room=12 (from the Daily Sheet) or ?asset=5 (from a machine page) fill the form in. */
    public function create(Request $request)
    {
        $asset = $request->integer('asset') ? Asset::installed()->find($request->integer('asset')) : null;
        $where = (string) old('where', $asset ? $this->whereValue($asset->room_id, $asset->place)
            : ($request->integer('room') ? $this->whereValue($request->integer('room'), null) : ''));
        [$roomId, $place] = $this->parseWhere($where);

        return view('admin.engineering.report', [
            'roomGroups' => $this->roomGroups(),
            'places' => $this->places(),
            'faults' => EngineeringSettings::faults(),
            'where' => $where,
            'assetId' => (int) old('asset_id', $asset?->id),
            'machines' => $this->machinesAt($roomId, $place),
        ]);
    }

    /** The machines of a room or place, for the picker: [{id, label}]. */
    public function machines(Request $request)
    {
        [$roomId, $place] = $this->parseWhere((string) $request->query('where', ''));

        return response()->json($this->machinesAt($roomId, $place)->map(fn ($label, $id) => ['id' => $id, 'label' => $label])->values());
    }

    public function store(Request $request, PhotoStore $store)
    {
        [$roomId, $place] = $this->spot($request);
        $data = $request->validate([
            'asset_id' => 'nullable|integer',
            'fault' => ['required', 'string', Rule::in(EngineeringSettings::faults())],
            'details' => 'nullable|required_if:fault,Other|string|max:2000',
            'noticed_by' => ['required', Rule::in(array_keys(Job::NOTICED_BY))],
            'block_room' => 'nullable|boolean',
        ] + PhotoStore::rules(), PhotoStore::messages() + [
            'fault.required' => 'Choose what kind of problem it is.',
            'details.required_if' => 'Say what is wrong.',
        ]);
        $assetId = (int) ($data['asset_id'] ?? 0) ?: null;
        if ($assetId && !$this->machinesAt($roomId, $place)->has($assetId)) {
            throw ValidationException::withMessages(['asset_id' => 'That machine is not there. Choose it again.']);
        }

        try {
            ['job' => $job, 'roomNotBlocked' => $notBlocked] = Jobs::report([
                'asset_id' => $assetId, 'room_id' => $roomId, 'place' => $place, 'fault' => $data['fault'],
                'details' => trim((string) ($data['details'] ?? '')), 'noticed_by' => $data['noticed_by'],
                'block_room' => $request->boolean('block_room'),
            ], $this->user());
        } catch (EngineeringException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $trouble = array_filter([
            $notBlocked ? $this->whyNotBlocked($roomId) : null,
            $this->attachPhotos($request, $job, $store, 'report'),
        ]);
        $next = match (true) {
            $assetId && $this->user()->canRoute('admin.engineering.machines.show') => redirect()->route('admin.engineering.machines.show', $assetId),
            $this->user()->canRoute('admin.engineering.work.index') => redirect()->route('admin.engineering.work.index'),
            default => redirect()->route('admin.engineering.report.create'),
        };

        return $trouble
            ? $next->with('error', 'Sent to Engineering. ' . implode(' ', $trouble))
            : $next->with('success', 'Sent to Engineering.');
    }

    private function whyNotBlocked(int $roomId): string
    {
        $room = Room::findOrFail($roomId);

        return $room->stays()->active()->exists()
            ? "Room {$room->number} was not blocked: a guest is staying in it."
            : "Room {$room->number} was not blocked here: it is already blocked" . ($room->block_reason ? " ({$room->block_reason})" : '') . '.';
    }

    /** id => "Air conditioner (Frostline S12)"; the serial number only tells two of the same apart. */
    private function machinesAt(?int $roomId, ?string $place): Collection
    {
        if (!$roomId && $place === null) {
            return collect();
        }
        $machines = Asset::installed()
            ->when($roomId, fn ($q) => $q->where('room_id', $roomId), fn ($q) => $q->whereNull('room_id')->where('place', $place))
            ->orderBy('type')->orderBy('id')->get();
        $names = $machines->countBy(fn (Asset $a) => EngineeringUi::machineName($a));

        return $machines->mapWithKeys(function (Asset $a) use ($names) {
            $name = EngineeringUi::machineName($a);

            return [$a->id => $names[$name] > 1 ? $name . ', ' . ($a->serial ?: '#' . $a->id) : $name];
        });
    }
}
