<?php

namespace App\Http\Controllers\Admin\Engineering;

use App\Models\Eng\Asset;
use App\Models\Eng\Job;
use App\Models\Sheet\Room;
use App\Services\Engineering\EngineeringException;
use App\Services\Engineering\EngineeringSettings;
use App\Services\Engineering\Jobs;
use App\Services\Engineering\PhotoStore;
use App\Services\Engineering\ReportAlert;
use App\Support\EngineeringUi;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use function Illuminate\Support\defer;

/**
 * "Report a problem". Open to people who only have that tick (the front desk), so nothing here may show prices, costs or
 * anything else about a machine than what is needed to pick it.
 */
class ReportController extends EngineeringController
{
    /**
     * ?room=12 (from the Daily Sheet) or ?asset=5 (from a machine page) fill the form in. ?embed=1: the form alone, for the
     * popup the header button opens (_page-header).
     */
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
            'bare' => $request->boolean('embed'),
        ]);
    }

    /** The machines to pick from, for a room or place: [{id, label, anywhere?}]. "anywhere": no place recorded. */
    public function machines(Request $request)
    {
        [$roomId, $place] = $this->parseWhere((string) $request->query('where', ''));

        $anywhere = Asset::unplaced()->pluck('id')->flip();

        return response()->json($this->machinesAt($roomId, $place)
            ->map(fn ($label, $id) => ['id' => $id, 'label' => $label] + ($anywhere->has($id) ? ['anywhere' => true] : []))->values());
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
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->withInput()->with('error', $e->getMessage());
        }

        $trouble = array_filter([
            $notBlocked ? $this->whyNotBlocked($roomId) : null,
            $this->attachPhotos($request, $job, $store, 'report'),
        ]);
        defer(fn () => ReportAlert::send($job));   // after the answer: nobody waits for the mail server
        // the popup sends in the background; the page underneath shows this
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Problem reported. Sent to Engineering.', 'trouble' => $trouble ? implode(' ', $trouble) : null]);
        }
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

    /**
     * id => "Air conditioner (Frostline S12)": the machines of the room or place, then those with no place recorded, which
     * can be reported from anywhere. The serial number only tells two of the same apart.
     */
    private function machinesAt(?int $roomId, ?string $place): Collection
    {
        $here = !$roomId && $place === null ? collect() : Asset::installed()
            ->when($roomId, fn ($q) => $q->where('room_id', $roomId), fn ($q) => $q->whereNull('room_id')->where('place', $place))
            ->orderBy('type')->orderBy('id')->get();
        $anywhere = Asset::unplaced()->orderBy('type')->orderBy('id')->get();
        $name = fn (Asset $a) => EngineeringUi::machineName($a)
            . (!$a->room_id && blank($a->place) ? ' · no place set' : '');
        $machines = $here->concat($anywhere);
        $names = $machines->countBy($name);

        return $machines->mapWithKeys(fn (Asset $a) => [
            $a->id => $names[$name($a)] > 1 ? $name($a) . ', ' . ($a->serial ?: '#' . $a->id) : $name($a),
        ]);
    }
}
