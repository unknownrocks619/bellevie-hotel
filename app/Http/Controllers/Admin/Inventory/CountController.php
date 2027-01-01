<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Models\InvBalance;
use App\Models\InvDocument;
use App\Models\InvItem;
use App\Models\InvLocation;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockPoster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Stock counts: a count sheet lists the items of one location (all, one category or key items);
 * counted quantities are typed in count units; posting writes counted − balance as a variance.
 * Staff without inventory_counts.see_expected count blind (the system quantity is hidden).
 */
class CountController extends InventoryController
{
    public function index(Request $request)
    {
        $limit = $this->limit();
        $counts = $limit->documents(InvDocument::query())->where('type', 'count')
            ->when($request->filled('location'), fn ($q) => $q->where('from_location_id', $request->location))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->with(['fromLocation', 'creator', 'poster'])->withCount('lines')
            ->orderByDesc('doc_date')->orderByDesc('id')->paginate(30)->withQueryString();

        return view('admin.inventory.counts.index', [
            'counts' => $counts, 'locations' => $limit->locations(InvLocation::active()->ordered()->get()), 'seeCosts' => $this->seeCosts(),
        ]);
    }

    public function create()
    {
        return view('admin.inventory.counts.create', [
            'locations' => $this->limit()->locations(InvLocation::active()->ordered()->get()), 'categories' => $this->categories(),
        ]);
    }

    public function store(Request $request)
    {
        $limit = $this->limit();
        $data = $request->validate([
            'location_id' => array_merge(['required', 'exists:inv_locations,id'], $limit->active() ? [$this->locationRule($limit, false)] : []),
            'doc_date' => 'required|date|before_or_equal:today',
            'scope' => 'required|in:all,category,key', 'category_id' => 'nullable|required_if:scope,category|exists:inv_categories,id',
            'notes' => 'nullable|string|max:2000',
        ]);
        $items = $this->itemsFor((int) $data['location_id'], $data['scope'], $data['category_id'] ?? null);
        if ($items->isEmpty()) {
            return back()->withInput()->with('error', 'No items to count there yet — items appear once they have stock or a level at that location.');
        }

        $doc = DB::transaction(function () use ($data, $items) {
            $doc = InvDocument::create([
                'type' => 'count', 'number' => InvDocument::nextNumber('count'), 'status' => 'draft', 'doc_date' => $data['doc_date'],
                'from_location_id' => $data['location_id'], 'notes' => $data['notes'] ?? null, 'created_by' => $this->user()->id,
            ]);
            $balances = InvBalance::where('location_id', $data['location_id'])->pluck('qty', 'item_id');
            foreach ($items as $item) {
                $doc->lines()->create([
                    'item_id' => $item->id, 'unit' => 'count', 'unit_name' => $item->unitLabel('count'), 'unit_factor' => $item->unitFactor('count'),
                    'system_qty' => (float) ($balances[$item->id] ?? 0),
                ]);
            }
            return $doc;
        });
        return redirect()->route('admin.inventory.counts.show', $doc)->with('success', "Count sheet {$doc->number} started with {$items->count()} items.");
    }

    public function show(InvDocument $document)
    {
        abort_unless($document->type === 'count', 404);
        $document->load(['lines.item.category', 'fromLocation', 'creator', 'poster']);
        $balances = InvBalance::where('location_id', $document->from_location_id)->pluck('qty', 'item_id');
        return view('admin.inventory.counts.sheet', [
            'doc' => $document, 'balances' => $balances, 'seeCosts' => $this->seeCosts(),
            'seeExpected' => $this->can('inventory_counts', 'see_expected'),
        ]);
    }

    /** lines[line_id][counted] in count units (blank = not counted yet), lines[line_id][note]. */
    public function update(Request $request, InvDocument $document)
    {
        abort_unless($document->type === 'count', 404);
        if (!$document->isEditable()) {
            return back()->with('error', "{$document->number} is {$document->status_label}.");
        }
        $request->validate(['lines' => 'array', 'lines.*.counted' => 'nullable|numeric|min:0', 'lines.*.note' => 'nullable|string|max:255']);
        $this->saveCounts($document, $request->input('lines', []));
        return redirect()->route('admin.inventory.counts.show', $document)->with('success', 'Counts saved.');
    }

    public function destroy(InvDocument $document)
    {
        abort_unless($document->type === 'count', 404);
        try {
            $document->delete();
        } catch (LogicException $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->route('admin.inventory.counts.index')->with('success', "{$document->number} deleted.");
    }

    /** Lines left blank are dropped (those items keep their balance); the rest post their variance. */
    public function post(Request $request, InvDocument $document, StockPoster $poster)
    {
        abort_unless($document->type === 'count', 404);
        if ($request->has('lines')) {
            $this->saveCounts($document, $request->input('lines', []));
        }
        $document->lines()->whereNull('counted_qty')->delete();
        if (!$document->lines()->exists()) {
            return back()->with('error', 'Nothing has been counted yet.');
        }
        try {
            $poster->post($document, $this->user());
        } catch (StockException|LogicException $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->route('admin.inventory.counts.show', $document)->with('success', "{$document->number} posted — balances now match the count.");
    }

    private function saveCounts(InvDocument $doc, array $lines): void
    {
        $doc->load('lines.item');
        foreach ($doc->lines as $line) {
            if (!array_key_exists($line->id, $lines)) {
                continue;
            }
            $raw = $lines[$line->id]['counted'] ?? '';
            $counted = $raw === '' || $raw === null ? null : $line->item->toBase((float) $raw, 'count');
            $line->update(['counted_qty' => $counted, 'qty_entered' => $raw === '' || $raw === null ? 0 : (float) $raw, 'note' => $lines[$line->id]['note'] ?? $line->note]);
        }
    }

    private function itemsFor(int $locationId, string $scope, ?int $categoryId)
    {
        return $this->limit()->items(InvItem::active())
            ->where(fn ($q) => $q->whereHas('balances', fn ($b) => $b->where('location_id', $locationId))
                ->orWhereHas('levels', fn ($l) => $l->where('location_id', $locationId)))
            ->when($scope === 'category', fn ($q) => $q->where('category_id', $categoryId))
            ->when($scope === 'key', fn ($q) => $q->where('is_key_item', true))
            ->orderBy('category_id')->orderBy('name')->get();
    }
}
