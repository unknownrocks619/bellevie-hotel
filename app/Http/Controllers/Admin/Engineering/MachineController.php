<?php

namespace App\Http\Controllers\Admin\Engineering;

use App\Models\Eng\Asset;
use App\Models\Eng\Job;
use App\Models\InvSupplier;
use App\Services\Engineering\EngineeringException;
use App\Services\Engineering\EngineeringSettings;
use App\Services\Engineering\Jobs;
use App\Services\Engineering\PhotoStore;
use App\Services\Engineering\Warnings;
use App\Services\HistoryRecorder;
use App\Services\Inventory\ExchangeRates;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** The machines: the list, one machine's page, and what is done to it. */
class MachineController extends EngineeringController
{
    public const CHECK_MONTHS = [1, 3, 6, 12];

    /** ?show= '' (in rooms and places) | stock (pieces not in use) | retired */
    public function index(Request $request)
    {
        $show = in_array($request->query('show'), ['stock', 'retired'], true) ? $request->query('show') : '';
        $q = trim((string) $request->query('q'));
        $number = trim((string) preg_replace('/^room\s+/i', '', $q));

        $machines = Asset::query()
            ->when($show === '', fn ($w) => $w->installed())
            ->when($show === 'stock', fn ($w) => $w->inStock())
            ->when($show === 'retired', fn ($w) => $w->whereNotNull('retired_at'))
            ->when($q !== '', fn ($w) => $w->where(function ($s) use ($q, $number) {
                foreach (['type', 'make', 'model', 'serial', 'place'] as $column) {
                    $s->orWhere("eng_assets.$column", 'like', "%{$q}%");
                }
                $s->orWhereHas('room', fn ($r) => $r->where('number', 'like', "%{$number}%"));
            }))
            ->leftJoin('cs_rooms', 'cs_rooms.id', '=', 'eng_assets.room_id')
            ->select('eng_assets.*')
            ->with(['room', 'parent.room', 'location'])
            ->withCount(['jobs as open_problems' => fn ($j) => $j->open()])
            ->orderByRaw('cs_rooms.id is null, CAST(cs_rooms.number AS UNSIGNED), cs_rooms.number, eng_assets.place, eng_assets.type, eng_assets.id')
            ->paginate(50)->withQueryString();

        return view('admin.engineering.machines.index', ['machines' => $machines, 'show' => $show, 'q' => $q]);
    }

    public function create(Request $request)
    {
        return view('admin.engineering.machines.create', $this->formData() + [
            'roomGroups' => $this->roomGroups(),
            'places' => $this->places(),
            'where' => (string) old('where', $request->integer('room') ? $this->whereValue($request->integer('room'), null) : ''),
        ]);
    }

    public function store(Request $request)
    {
        // the room or place is optional here: with none chosen there is nothing to check
        [$roomId, $place] = filled($request->input('where')) ? $this->spot($request) : [null, null];
        $data = $this->validatedAbout($request) + $this->validatedCheck($request);
        $asset = new Asset(['created_by' => $this->user()->id]);
        $this->fillAbout($asset, $data);
        $this->fillCheck($asset, $data);

        DB::transaction(function () use ($asset, $roomId, $place) {
            $asset->save();
            if ($roomId || $place !== null) {
                Jobs::move($asset, $roomId, $place, $this->user()); // the first line of its history: "Put in Room 204"
            }
        });

        return redirect()->route('admin.engineering.machines.show', $asset)->with('success', 'Machine added.');
    }

    public function show(Asset $asset)
    {
        $asset->load(['room', 'parent.room', 'location', 'supplier', 'document.attachments', 'parts']);
        // a piece from stock whose details are in can be put into use: into one of these machines, or a room or place
        $ready = $asset->item_id && $asset->state() === 'stock' && $asset->detailsDone();
        $jobs = $asset->jobs()->with(['photos', 'reporter', 'room', 'part'])->get()
            // open ones first, then the newest
            ->sortByDesc(fn (Job $j) => [(int) $j->isOpen(), ($j->done_at ?? $j->reported_at)->getTimestamp(), $j->id])->values();
        // when each part went in: the job that used it, else the day it was recorded
        $fittedOn = Job::whereIn('part_id', $asset->parts->pluck('id'))->pluck('done_at', 'part_id');

        return view('admin.engineering.machines.show', $this->formData() + [
            'asset' => $asset,
            'jobs' => $jobs,
            'openJobs' => $jobs->filter->isOpen()->values(),
            'warnings' => Warnings::for($asset),
            'fittedOn' => $fittedOn,
            'roomGroups' => $this->roomGroups(),
            'places' => $this->places(),
            'ready' => $ready,
            'machines' => $ready ? Asset::installed()->with('room')->get()->sortBy(fn (Asset $a) => $a->whereLabel() . ' ' . $a->type, SORT_NATURAL) : collect(),
        ]);
    }

    /** A piece from stock is put into use. where: "machine:5", "room:12", "place:Roof" or "new" (with place_new). */
    public function install(Request $request, Asset $asset)
    {
        $request->validate(['where' => 'required|string|max:130'], ['where.required' => 'Choose where it goes.']);
        $where = (string) $request->input('where');
        $machine = $roomId = $place = null;
        if (str_starts_with($where, 'machine:')) {
            $machine = Asset::installed()->find((int) substr($where, 8));
            if (!$machine) {
                return back()->with('error', 'That machine is not in a room or a place. Choose again.');
            }
        } else {
            [$roomId, $place] = $this->spot($request);
        }

        try {
            Jobs::install($asset, $machine, $roomId, $place, $this->user());
        } catch (EngineeringException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.engineering.machines.show', $machine ?? $asset)->with('success', 'Put into use. One less in stock.');
    }

    /** A fitting recorded by mistake: a piece from stock goes back into stock, a part typed by hand is removed. */
    public function undoFitting(Asset $asset, HistoryRecorder $history)
    {
        $done = $asset->item_id ? "{$asset->name} is back in Engineering stock." : "{$asset->name} was removed.";
        try {
            $machine = Jobs::undoFitting($asset, $this->user());
        } catch (EngineeringException $e) {
            return back()->with('error', $e->getMessage());
        }
        if ($machine) {
            $history->subjectAs($machine); // it shows in the machine's history; a typed part is gone
        }

        return redirect()->route('admin.engineering.machines.show', $machine ?? $asset)->with('success', "Fitting undone. {$done}");
    }

    /** Two forms post here: "About this machine" and "Regular check" (_section=check). */
    public function update(Request $request, Asset $asset)
    {
        if ($asset->retired_at) {
            return back()->with('error', 'This machine is retired.');
        }
        if ($request->input('_section') === 'check') {
            if ($asset->state() !== 'installed') {
                return back()->with('error', 'Only a machine in a room or a place has a regular check.');
            }
            $this->fillCheck($asset, $this->validatedCheck($request));
        } else {
            $this->fillAbout($asset, $this->validatedAbout($request));
        }
        $asset->save();

        return redirect()->route('admin.engineering.machines.show', $asset)->with('success', 'Saved.');
    }

    public function move(Request $request, Asset $asset)
    {
        [$roomId, $place] = $this->spot($request);
        try {
            Jobs::move($asset, $roomId, $place, $this->user());
        } catch (EngineeringException $e) {
            return back()->with('error', $e->getMessage());
        }
        $asset->load('room');

        return redirect()->route('admin.engineering.machines.show', $asset)->with('success', "Moved to {$asset->whereLabel()}.");
    }

    public function retire(Request $request, Asset $asset)
    {
        $data = $request->validate(['retired_note' => 'nullable|string|max:255']);

        $error = DB::transaction(function () use ($asset, $data) {
            $fresh = Asset::whereKey($asset->getKey())->lockForUpdate()->firstOrFail();
            if ($fresh->retired_at) {
                return 'This machine is retired already.';
            }
            // the stock count still holds it: it leaves through an entry, which removes the record too
            if ($fresh->item_id && $fresh->state() === 'stock') {
                return 'This piece is still in stock. Take it out with a wastage entry instead.';
            }
            // it would leave the job on the work list for a machine nobody can see any more
            if ($fresh->jobs()->where('status', 'open')->exists()) {
                return 'Finish or cancel its open job first.';
            }
            $fresh->update(['retired_at' => now(), 'retired_note' => ($data['retired_note'] ?? null) ?: null, 'next_check_on' => null]);

            return null;
        });

        return redirect()->route('admin.engineering.machines.show', $asset)
            ->with($error ? 'error' : 'success', $error ?? 'Retired. Its history is kept.');
    }

    /** GET: the form. POST: the regular check was done. */
    public function check(Request $request, Asset $asset, PhotoStore $store)
    {
        $page = redirect()->route('admin.engineering.machines.show', $asset);
        if ($asset->retired_at || !$asset->check_every_months) {
            return $page->with('error', 'This machine has no regular check.');
        }
        if ($request->isMethod('GET')) {
            $asset->load(['room', 'parent.room']);

            return view('admin.engineering.finish', [
                'job' => null, 'asset' => $asset, 'warnings' => Warnings::for($asset), 'seeCosts' => $this->seeCosts(),
            ]);
        }

        $data = $request->validate(['due' => 'nullable|date'] + JobController::doneRules($this->seeCosts()), PhotoStore::messages());

        try {
            $job = DB::transaction(function () use ($asset, $data) {
                $fresh = Asset::whereKey($asset->getKey())->lockForUpdate()->firstOrFail();
                // the date the form was opened with: somebody else (or a second click) has done this check since
                if (!empty($data['due']) && $fresh->next_check_on?->toDateString() !== Carbon::parse($data['due'])->toDateString()) {
                    throw new EngineeringException('This check was already saved.');
                }

                return Jobs::checkDone($asset, $data, $this->user());
            });
        } catch (EngineeringException $e) {
            return $page->with('error', $e->getMessage());
        }
        $trouble = $this->attachPhotos($request, $job, $store, 'finish');
        $next = 'Next check on ' . $asset->next_check_on->format('j M Y') . '.';

        return $trouble ? $page->with('error', "Check saved. {$trouble}") : $page->with('success', "Check saved. {$next}");
    }

    /* ---------- the "About this machine" and "Regular check" fields ---------- */

    private function formData(): array
    {
        return [
            'types' => Asset::query()->distinct()->orderBy('type')->pluck('type'),
            'suppliers' => InvSupplier::query()->notMerged()->orderBy('name')->get(['id', 'name']),
            'seeCosts' => $this->seeCosts(),
            'currency' => ExchangeRates::symbol(),
            'checkMonths' => self::CHECK_MONTHS,
        ];
    }

    private function validatedAbout(Request $request): array
    {
        $rules = [
            'type' => 'required|string|max:255',
            'make' => 'nullable|string|max:120',
            'model' => 'nullable|string|max:120',
            'serial' => 'nullable|string|max:120',
            'no_serial' => 'nullable|boolean',
            'supplier_id' => ['nullable', 'integer', Rule::exists('inv_suppliers', 'id')],
            'bought_on' => 'nullable|date',
            'warranty_months' => 'nullable|integer|min:0|max:600',
            'warranty_starts_on' => 'nullable|date',
        ];
        // without "See costs" the price is not on the form and is left as it is
        if ($this->seeCosts()) {
            $rules['price'] = 'nullable|numeric|min:0|max:999999999';
        }

        return $request->validate($rules, ['type.required' => 'Say what kind of machine it is.']) + ['no_serial' => false];
    }

    private function validatedCheck(Request $request): array
    {
        return $request->validate([
            'check_every_months' => ['nullable', 'integer', Rule::in(self::CHECK_MONTHS)],
            'next_check_on' => 'nullable|date',
        ]);
    }

    private function fillAbout(Asset $asset, array $data): void
    {
        $serial = trim((string) ($data['serial'] ?? '')) ?: null;
        $months = $data['warranty_months'] ?? null;
        $asset->fill([
            'type' => trim($data['type']), 'make' => ($data['make'] ?? null) ?: null, 'model' => ($data['model'] ?? null) ?: null,
            'serial' => $serial, 'no_serial' => $serial === null && $data['no_serial'],
            'supplier_id' => ($data['supplier_id'] ?? null) ?: null, 'bought_on' => ($data['bought_on'] ?? null) ?: null,
        ]);
        if (array_key_exists('price', $data)) {
            $asset->price = $data['price'];
        }
        // the warranty runs from the day typed, else the day it was bought, else what is known already, else today
        $start = ($data['warranty_starts_on'] ?? null) ?: (($data['bought_on'] ?? null) ?: $asset->warranty_starts_on);
        $asset->setWarranty(
            $months === null ? null : (int) $months,
            $months ? ($start ? Carbon::parse($start) : EngineeringSettings::today()) : null,
        );
    }

    /** Without a date the first check is one period from today. */
    private function fillCheck(Asset $asset, array $data): void
    {
        $every = (int) ($data['check_every_months'] ?? 0) ?: null;
        $asset->check_every_months = $every;
        $asset->next_check_on = $every
            ? (($data['next_check_on'] ?? null) ?: EngineeringSettings::today()->addMonthsNoOverflow($every)->toDateString())
            : null;
    }
}
