<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Models\InvBalance;
use App\Models\InvCategory;
use App\Models\InvDocument;
use App\Models\InvDocumentLine;
use App\Models\InvItem;
use App\Models\InvLocation;
use App\Services\Inventory\BarMath;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockPoster;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Daily bar closing sheet: one per bar location per date. For each liquor / beverage item: pegs sold,
 * complimentary, the closing count (full bottles + open ml or weight). Posting writes sold, complimentary
 * and the variance (see BarMath). A red variance needs a note.
 */
class BarSheetController extends InventoryController
{
    public function index(Request $request)
    {
        $bars = $this->barLocations();
        $sheets = $this->limit()->documents(InvDocument::query())->where('type', 'bar_sheet')->with(['fromLocation', 'poster'])->withCount('lines')
            ->when($request->filled('location'), fn ($q) => $q->where('from_location_id', $request->location))
            ->orderByDesc('doc_date')->orderByDesc('id')->paginate(30)->withQueryString();
        return view('admin.inventory.bar-sheet.index', ['bars' => $bars, 'sheets' => $sheets, 'seeCosts' => $this->seeCosts()]);
    }

    public function show(InvLocation $location, string $date)
    {
        $day = $this->day($date);
        $doc = $this->sheet($location, $day);
        $items = $this->items($location, $doc);
        $balances = InvBalance::where('location_id', $location->id)->pluck('qty', 'item_id');
        $lines = $doc ? $doc->lines->keyBy('item_id') : collect();

        $rows = $items->map(function (InvItem $item) use ($lines, $balances) {
            $line = $lines[$item->id] ?? new InvDocumentLine(['item_id' => $item->id]);
            $balance = $line->exists && $line->document?->status === 'posted' ? (float) $line->system_qty : (float) ($balances[$item->id] ?? 0);
            return ['item' => $item, 'line' => $line, 'balance' => $balance, 'calc' => BarMath::evaluate($item, $line, $balance)];
        });

        return view('admin.inventory.bar-sheet.show', [
            'location' => $location, 'day' => $day, 'doc' => $doc, 'rows' => $rows, 'bars' => $this->barLocations(),
            // The "<record> | History" tabs belong to that day's sheet (none yet → no tabs), not to the bar.
            'historyRecord' => $doc ?: false,
            'seeCosts' => $this->seeCosts(), 'seeExpected' => $this->can('inventory_counts', 'see_expected'),
            'prev' => $day->copy()->subDay()->toDateString(), 'next' => $day->copy()->addDay()->toDateString(),
        ]);
    }

    /** lines[item_id][sold_small|sold_large|comp_qty|full_bottles|open_ml|open_weight_g|note] */
    public function update(Request $request, InvLocation $location, string $date)
    {
        $day = $this->day($date);
        $request->validate([
            'lines' => 'array', 'lines.*.sold_small' => 'nullable|numeric|min:0', 'lines.*.sold_large' => 'nullable|numeric|min:0',
            'lines.*.comp_qty' => 'nullable|numeric|min:0', 'lines.*.full_bottles' => 'nullable|numeric|min:0',
            'lines.*.open_ml' => 'nullable|numeric|min:0', 'lines.*.open_weight_g' => 'nullable|numeric|min:0', 'lines.*.note' => 'nullable|string|max:255',
        ]);
        $doc = $this->sheet($location, $day);
        if ($doc && !$doc->isEditable()) {
            return back()->with('error', "The sheet for {$day->format('j M')} is already posted.");
        }
        $this->save($location, $day, $doc, $request->input('lines', []));
        if ($request->input('action') === 'post' && $this->user()->canRoute('admin.inventory.bar-sheet.post')) {
            return $this->post($location, $date, app(StockPoster::class));
        }
        return redirect()->route('admin.inventory.bar-sheet.show', [$location->id, $day->toDateString()])->with('success', 'Bar sheet saved.');
    }

    public function post(InvLocation $location, string $date, StockPoster $poster)
    {
        $day = $this->day($date);
        $doc = $this->sheet($location, $day);
        if (!$doc) {
            return back()->with('error', 'Nothing has been entered on this sheet yet.');
        }
        $doc->load('lines.item');
        $problems = [];
        foreach ($doc->lines as $line) {
            $entered = $line->sold_small || $line->sold_large || $line->comp_qty;
            if ($line->counted_qty === null) {
                if ($entered) {
                    $problems[] = "{$line->item->name}: enter the closing count.";
                }
                continue;
            }
            $calc = BarMath::evaluate($line->item, $line, $line->item->balanceAt($location->id));
            if ($calc['red'] && !trim((string) $line->note)) {
                $problems[] = "{$line->item->name}: short by {$line->item->formatQty(abs($calc['variance']))} — add a note.";
            }
        }
        if ($problems) {
            return back()->with('error', implode(' ', $problems));
        }
        $doc->lines()->whereNull('counted_qty')->delete();
        if (!$doc->lines()->exists()) {
            return back()->with('error', 'Nothing has been counted on this sheet.');
        }
        try {
            $poster->post($doc, $this->user());
        } catch (StockException|LogicException $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->route('admin.inventory.bar-sheet.show', [$location->id, $day->toDateString()])->with('success', "Bar sheet {$doc->number} posted.");
    }

    /* ---------- helpers ---------- */

    private function save(InvLocation $location, Carbon $day, ?InvDocument $doc, array $input): InvDocument
    {
        return DB::transaction(function () use ($location, $day, $doc, $input) {
            $doc ??= InvDocument::create([
                'type' => 'bar_sheet', 'number' => InvDocument::nextNumber('bar_sheet'), 'status' => 'draft',
                'doc_date' => $day->toDateString(), 'from_location_id' => $location->id, 'created_by' => $this->user()->id,
            ]);
            $limit = $this->limit();
            $items = InvItem::whereIn('id', array_keys($input))
                // Limited: their departments' items, and any already on the sheet.
                ->when($limit->active(), fn ($q) => $q->where(fn ($w) => $limit->items($w)->orWhereIn('id', $doc->lines()->pluck('item_id'))))
                ->get()->keyBy('id');
            $num = fn ($v) => $v === null || $v === '' ? null : (float) $v;
            foreach ($input as $itemId => $row) {
                $item = $items[$itemId] ?? null;
                if (!$item) {
                    continue;
                }
                $vals = [
                    'sold_small' => $num($row['sold_small'] ?? null), 'sold_large' => $num($row['sold_large'] ?? null),
                    'comp_qty' => $num($row['comp_qty'] ?? null), 'full_bottles' => $num($row['full_bottles'] ?? null),
                    'open_ml' => $num($row['open_ml'] ?? null), 'open_weight_g' => $num($row['open_weight_g'] ?? null),
                    'note' => trim((string) ($row['note'] ?? '')) ?: null,
                ];
                $vals['counted_qty'] = BarMath::countedQty($item, $vals['full_bottles'], $vals['open_ml'], $vals['open_weight_g']);
                $line = $doc->lines()->where('item_id', $item->id)->first();
                if (!$line && $vals['counted_qty'] === null && !$vals['sold_small'] && !$vals['sold_large'] && !$vals['comp_qty']) {
                    continue; // nothing typed for this item
                }
                $vals += ['unit' => 'base', 'unit_name' => $item->base_unit, 'unit_factor' => 1, 'reason' => $vals['comp_qty'] ? 'complimentary_guest' : null];
                $line ? $line->update($vals) : $doc->lines()->create($vals + ['item_id' => $item->id]);
            }
            return $doc;
        });
    }

    private function sheet(InvLocation $location, Carbon $day): ?InvDocument
    {
        return InvDocument::where('type', 'bar_sheet')->where('from_location_id', $location->id)->whereDate('doc_date', $day)
            ->where('status', '!=', 'reversed')->with('lines.document')->first();
    }

    /** Liquor and beverage items stocked at (or with a level at) the location, plus any already on the sheet. */
    private function items(InvLocation $location, ?InvDocument $doc)
    {
        $onSheet = $doc ? $doc->lines->pluck('item_id')->all() : [];
        return InvItem::with('category')
            ->where(fn ($q) => $q->where(fn ($w) => $this->limit()->items($w->where('is_active', true))
                ->whereHas('category', fn ($c) => $c->whereIn('group', InvCategory::BAR_GROUPS))
                ->where(fn ($s) => $s->whereHas('balances', fn ($b) => $b->where('location_id', $location->id))
                    ->orWhereHas('levels', fn ($l) => $l->where('location_id', $location->id))))
                ->orWhereIn('id', $onSheet))
            ->orderBy('category_id')->orderBy('name')->get();
    }

    private function barLocations()
    {
        return $this->limit()->locations(InvLocation::active()->ordered()->get())->filter(fn ($l) => in_array($l->type, ['bar', 'minibar', 'banquet'], true))->values();
    }

    private function day(string $date): Carbon
    {
        $day = Carbon::createFromFormat('Y-m-d', $date)->startOfDay();
        abort_if($day->isFuture() && !$day->isToday(), 404);
        return $day;
    }
}
