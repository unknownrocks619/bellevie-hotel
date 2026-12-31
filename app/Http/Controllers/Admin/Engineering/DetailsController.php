<?php

namespace App\Http\Controllers\Admin\Engineering;

use App\Models\Eng\Asset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Needs details": pieces bought or moved into Engineering that still lack make, warranty or a serial number. They are
 * listed and filled in by stock entry and item; {asset} in the address is any piece of that group.
 */
class DetailsController extends EngineeringController
{
    public function index()
    {
        $groups = Asset::needsDetails()->with(['document', 'supplier'])->orderByDesc('document_id')->orderBy('id')->get()
            ->groupBy(fn (Asset $a) => $a->document_id . '-' . $a->item_id)
            ->map(fn (Collection $pieces) => [
                'first' => $pieces->first(), 'qty' => $pieces->count(),
                'filled' => $this->filled($pieces), 'missing' => $this->missing($pieces),
            ])->values();

        return view('admin.engineering.details.index', ['groups' => $groups]);
    }

    public function edit(Asset $asset)
    {
        $pieces = $this->group($asset)->with(['document', 'supplier'])->orderBy('id')->get();
        if ($pieces->isEmpty()) {
            return redirect()->route('admin.engineering.details.index')->with('success', 'Those details are filled in already.');
        }
        // a field is filled in for them all when they agree, else left blank: blank keeps what each piece has
        $shared = [];
        $differ = false;
        foreach (['make', 'model', 'warranty_months', 'warranty_starts_on'] as $field) {
            $values = $pieces->map(fn (Asset $a) => $field === 'warranty_starts_on' ? $a->warranty_starts_on?->toDateString() : $a->{$field})->uniqueStrict();
            $shared[$field] = $values->count() === 1 ? $values->first() : null;
            $differ = $differ || $values->count() > 1;
        }

        return view('admin.engineering.details.edit', ['asset' => $asset, 'pieces' => $pieces, 'shared' => $shared, 'differ' => $differ]);
    }

    /** Saves what was given: a piece stays on the list until make, warranty and serial number (or none) are all in. */
    public function update(Request $request, Asset $asset)
    {
        $data = $request->validate([
            'make' => 'nullable|string|max:120', 'model' => 'nullable|string|max:120',
            'warranty_months' => 'nullable|integer|min:0|max:600', 'warranty_starts_on' => 'nullable|date',
            'pieces' => 'required|array', 'pieces.*.serial' => 'nullable|string|max:120', 'pieces.*.no_serial' => 'nullable|boolean',
        ], ['warranty_months.integer' => 'Give the warranty in whole months (0 for none).']);

        $left = DB::transaction(function () use ($asset, $data) {
            // only those still waiting: one that somebody else has filled in since is left as it is
            foreach ($this->group($asset)->whereIn('id', array_keys($data['pieces']))->lockForUpdate()->get() as $piece) {
                $row = $data['pieces'][$piece->id];
                $serial = trim((string) ($row['serial'] ?? '')) ?: $piece->serial;
                $months = $data['warranty_months'] ?? null;
                $months = $months === null ? $piece->warranty_months : (int) $months;
                $start = ($data['warranty_starts_on'] ?? null) ?: ($piece->warranty_starts_on ?? $piece->document?->doc_date);
                $piece->fill([
                    'make' => ($data['make'] ?? null) ?: $piece->make, 'model' => ($data['model'] ?? null) ?: $piece->model,
                    'serial' => $serial, 'no_serial' => !$serial && !empty($row['no_serial']),
                ]);
                $piece->setWarranty($months, $start ? Carbon::parse($start) : null);
                $piece->save();
            }

            return $this->group($asset)->count();
        });

        return redirect()->route('admin.engineering.details.index')->with('success', $left
            ? "Saved. {$left} " . ($left === 1 ? 'piece of this delivery still needs' : 'pieces of this delivery still need') . ' details.'
            : 'Saved. ' . (count($data['pieces']) === 1 ? 'It can' : 'They can') . ' now be put into use.');
    }

    /** The pieces filled in together: still waiting, of one item, brought in by one entry. */
    private function group(Asset $asset): Builder
    {
        return Asset::needsDetails()->where('item_id', $asset->item_id)->where('document_id', $asset->document_id);
    }

    /** "Make, warranty 24 months" */
    private function filled(Collection $pieces): string
    {
        $out = [];
        if ($pieces->every(fn (Asset $a) => filled($a->make))) {
            $out[] = 'make ' . $pieces->pluck('make')->unique()->implode(' / ');
        }
        if ($pieces->every(fn (Asset $a) => $a->warranty_months !== null)) {
            $out[] = 'warranty ' . $pieces->pluck('warranty_months')->unique()->implode(' / ') . ' months';
        }

        return ucfirst(implode(', ', $out));
    }

    /** "Make, serial, warranty", or how many serial numbers when that is all. */
    private function missing(Collection $pieces): string
    {
        $make = $pieces->contains(fn (Asset $a) => blank($a->make));
        $warranty = $pieces->contains(fn (Asset $a) => $a->warranty_months === null);
        $serials = $pieces->filter(fn (Asset $a) => blank($a->serial) && !$a->no_serial)->count();
        if (!$make && !$warranty) {
            return $serials . ' serial ' . ($serials === 1 ? 'number' : 'numbers');
        }

        return ucfirst(implode(', ', array_filter([$make ? 'make' : null, $serials ? 'serial' : null, $warranty ? 'warranty' : null])));
    }
}
