<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Models\Eng\Asset;
use App\Models\InvDocument;
use App\Models\InvItem;
use App\Models\InvLocation;
use App\Models\InvSupplier;
use App\Models\Setting;
use App\Services\Inventory\StockException;
use App\Services\Inventory\ReceiptStore;
use App\Services\Inventory\StockPoster;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * Stock entries typed by hand, by route group (the route default `group`):
 *   purchases → direct purchase (no PO) and purchase return   issues  → issue and transfer
 *   wastage   → wastage and complimentary                       opening → opening stock
 * Saving keeps a draft; "Save & post" posts it through StockPoster when the user may post.
 * Wastage worth more than inventory_wastage_approval_value from someone without wastage.approve waits for approval.
 */
class DocumentController extends InventoryController
{
    /** group => types, permission module, permission needed to post */
    public const GROUPS = [
        'purchases' => ['types' => ['purchase', 'purchase_return'], 'module' => 'inventory_purchases', 'post' => ['inventory_purchases', 'receive'], 'title' => 'Direct purchase'],
        'issues'    => ['types' => ['issue', 'transfer'],            'module' => 'inventory_issues',    'post' => ['inventory_issues', 'post'],      'title' => 'Issue / transfer'],
        'wastage'   => ['types' => ['wastage', 'complimentary'],     'module' => 'inventory_wastage',   'post' => ['inventory_wastage', 'post'],     'title' => 'Wastage / complimentary'],
        'opening'   => ['types' => ['opening'],                      'module' => 'inventory_setup',     'post' => ['inventory_setup', 'edit'],       'title' => 'Opening stock'],
    ];

    /** Which locations a type moves stock out of / into. */
    private const NEEDS_FROM = ['purchase_return', 'issue', 'transfer', 'wastage', 'complimentary'];
    private const NEEDS_TO = ['purchase', 'opening', 'issue', 'transfer'];
    private const PRICED = ['purchase', 'purchase_return', 'opening'];

    private function mayStart(string $type): bool
    {
        return $this->user()->hasPermission('inventory_entries', \App\Support\Permissions::ENTRY_TICKS[$type]);
    }

    public function create(Request $request)
    {
        $group = $this->group();
        $types = self::GROUPS[$group]['types'];
        $allowed = array_values(array_filter($types, fn ($t) => $this->mayStart($t)));
        $type = $request->query('type');
        if (!in_array($type, $types, true)) {
            $type = $allowed[0] ?? $types[0];
        }
        abort_unless($this->mayStart($type), 403, 'You do not have permission to make this kind of entry.');
        $doc = new InvDocument([
            'type' => $type, 'doc_date' => now(), 'status' => 'draft',
            'from_location_id' => $request->query('from') ?? $this->defaultFrom($type),
            'to_location_id' => $request->query('to') ?? (in_array($type, ['purchase', 'opening'], true) ? InvLocation::defaultStore()?->id : null),
        ]);
        return $this->form($group, $doc);
    }

    public function store(Request $request, StockPoster $poster)
    {
        $group = $this->group();
        $request->validate(ReceiptStore::rules(), ReceiptStore::messages());
        $data = $this->validated($request, $group);
        abort_unless($this->mayStart($data['header']['type']), 403, 'You do not have permission to make this kind of entry.');
        $doc = DB::transaction(function () use ($data) {
            $doc = InvDocument::create($data['header'] + [
                'number' => InvDocument::nextNumber($data['header']['type']), 'status' => 'draft', 'created_by' => $this->user()->id,
            ]);
            $this->syncLines($doc, $data['lines']);
            return $doc;
        });
        return $this->afterSave($request, $group, $doc, $poster, 'saved');
    }

    public function edit(InvDocument $document)
    {
        $group = $this->group();
        $this->assertGroup($group, $document);
        if (!$document->isEditable()) {
            return redirect()->route('admin.inventory.entries.show', $document);
        }
        return $this->form($group, $document->load('lines.item'));
    }

    public function update(Request $request, InvDocument $document, StockPoster $poster)
    {
        $group = $this->group();
        $this->assertGroup($group, $document);
        if ($document->status !== 'draft') {
            return back()->with('error', "{$document->number} is {$document->status_label} and can't be edited.");
        }
        $request->validate(ReceiptStore::rules(), ReceiptStore::messages());
        $data = $this->validated($request, $group);
        DB::transaction(function () use ($document, $data) {
            unset($data['header']['type']); // the type (and number) never change
            $document->update($data['header']);
            $this->syncLines($document, $data['lines']);
        });
        return $this->afterSave($request, $group, $document->fresh(), $poster, 'saved');
    }

    public function destroy(InvDocument $document)
    {
        $group = $this->group();
        $this->assertGroup($group, $document);
        try {
            $files = $document->attachments()->get();   // the rows go with the draft (cascade)
            DB::transaction(function () use ($document) {
                $document->delete();
            });
            // A deleted draft's receipts are removed from storage too.
            foreach ($files as $a) {
                rescue(fn () => app(ReceiptStore::class)->delete($a), report: true);
            }
        } catch (LogicException $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->route('admin.inventory.entries.index')->with('success', "{$document->number} deleted.");
    }

    public function post(InvDocument $document, StockPoster $poster)
    {
        $group = $this->group();
        $this->assertGroup($group, $document);
        return $this->tryPost($group, $document, $poster);
    }

    /** Approve a wastage / complimentary entry waiting for approval: it is posted under the approver's name. */
    public function approve(InvDocument $document, StockPoster $poster)
    {
        $group = $this->group();
        $this->assertGroup($group, $document);
        if ($document->status !== 'pending_approval') {
            return back()->with('error', "{$document->number} isn't waiting for approval.");
        }
        $document->update(['approved_by' => $this->user()->id, 'approved_at' => now()]);
        try {
            $poster->post($document, $this->user());
        } catch (StockException|LogicException $e) {
            return back()->with('error', $e->getMessage());
        }
        return $this->redirectTo($group, $document->fresh())->with('success', "{$document->number} approved and posted.");
    }

    /* ---------- helpers ---------- */

    /** The route group (purchases, issues, wastage, opening), set as a route default in routes/inventory.php. */
    private function group(): string
    {
        $group = (string) request()->route('group');
        abort_unless(isset(self::GROUPS[$group]), 404);
        return $group;
    }

    private function afterSave(Request $request, string $group, InvDocument $doc, StockPoster $poster, string $verb)
    {
        // Supplier bill / receipts on purchases and returns (private files); a failed upload keeps the entry.
        if (in_array($doc->type, AttachmentController::TYPES, true) && $request->hasFile('receipts')) {
            [, $error] = app(ReceiptStore::class)->attach($doc, $request->file('receipts', []), $this->user());
            if ($error) {
                session()->flash('error', $error);
            }
        }
        if ($request->input('action') === 'post') {
            return $this->tryPost($group, $doc, $poster);
        }
        return redirect()->route("admin.inventory.{$group}.edit", $doc)->with('success', "{$doc->number} {$verb} as a draft.");
    }

    private function tryPost(string $group, InvDocument $doc, StockPoster $poster)
    {
        [$module, $action] = self::GROUPS[$group]['post'];
        if (!$this->can($module, $action)) {
            return redirect()->route("admin.inventory.{$group}.edit", $doc)
                ->with('success', "{$doc->number} saved as a draft. Someone who may post {$doc->type_label} entries needs to post it.");
        }
        if ($group === 'wastage' && $this->needsApproval($doc)) {
            $doc->update(['status' => 'pending_approval']);
            return redirect()->route("admin.inventory.{$group}.edit", $doc)
                ->with('success', "{$doc->number} is worth more than " . \App\Services\Inventory\ExchangeRates::symbol() . number_format($this->approvalValue()) . ' and is waiting for approval.');
        }
        try {
            $doc = $poster->post($doc, $this->user());
        } catch (StockException|LogicException $e) {
            return redirect()->route("admin.inventory.{$group}.edit", $doc)->with('error', $e->getMessage());
        }
        // goods issued or moved into Engineering by hand: its pieces need their details before they can be used
        if ($group === 'issues' && $waiting = Asset::needsDetails()->where('document_id', $doc->id)->count()) {
            $text = "{$doc->number} posted. {$waiting} " . ($waiting === 1 ? 'piece needs details before it' : 'pieces need details before they') . ' can be put into use.';

            return $this->user()->canRoute('admin.engineering.details.index')
                ? redirect()->route('admin.engineering.details.index')->with('success', $text)
                : $this->redirectTo($group, $doc)->with('success', $text);
        }
        return $this->redirectTo($group, $doc)->with('success', "{$doc->number} posted.");
    }

    private function needsApproval(InvDocument $doc): bool
    {
        if ($this->can('inventory_wastage', 'approve')) {
            return false;
        }
        $value = $doc->lines()->with('item')->get()->sum(fn ($l) => $l->qty * $l->item->avg_cost);
        return $value > $this->approvalValue();
    }

    private function approvalValue(): float
    {
        return (float) Setting::get('inventory_wastage_approval_value', 5000);
    }

    /** Entry view when the user may open it, otherwise a fresh form of the same kind. */
    private function redirectTo(string $group, InvDocument $doc)
    {
        if ($this->user()->canRoute('admin.inventory.entries.show')) {
            return redirect()->route('admin.inventory.entries.show', $doc);
        }
        return redirect()->route("admin.inventory.{$group}.create", ['type' => $doc->type]);
    }

    private function assertGroup(string $group, InvDocument $doc): void
    {
        abort_unless(in_array($doc->type, self::GROUPS[$group]['types'], true), 404);
    }

    private function defaultFrom(string $type): ?int
    {
        return match ($type) {
            'issue', 'transfer', 'purchase_return' => InvLocation::defaultStore()?->id,
            default => null,
        };
    }

    private function form(string $group, InvDocument $doc)
    {
        $from = old('from_location_id', $doc->from_location_id);
        return view('admin.inventory.documents.form', [
            'group' => $group, 'def' => self::GROUPS[$group], 'doc' => $doc,
            'locations' => InvLocation::active()->ordered()->get(), 'suppliers' => InvSupplier::active()->orderBy('name')->get(),
            'items' => $this->itemOptions($location = in_array($doc->type, self::NEEDS_FROM, true) && $from ? (int) $from : null, null, $this->seeCosts(), $this->lineItemIds($doc->exists ? $doc->lines : [])),
            'stockLocation' => $location,
            'needsFrom' => self::NEEDS_FROM, 'needsTo' => self::NEEDS_TO, 'priced' => self::PRICED,
            'canPost' => $this->can(...self::GROUPS[$group]['post']), 'seeCosts' => $this->seeCosts(),
            'approvalValue' => $this->approvalValue(), 'departments' => InvLocation::departments(),
        ]);
    }

    private function validated(Request $request, string $group): array
    {
        $types = self::GROUPS[$group]['types'];
        $type = $request->input('type');
        $priced = in_array($type, self::PRICED, true);
        $v = $request->validate([
            'type' => ['required', Rule::in($types)],
            'doc_date' => 'required|date|before_or_equal:today',
            'from_location_id' => [Rule::requiredIf(in_array($type, self::NEEDS_FROM, true)), 'nullable', 'exists:inv_locations,id'],
            'to_location_id' => [Rule::requiredIf(in_array($type, self::NEEDS_TO, true)), 'nullable', 'exists:inv_locations,id', 'different:from_location_id'],
            'supplier_id' => [Rule::requiredIf(in_array($type, ['purchase', 'purchase_return'], true)), 'nullable', 'exists:inv_suppliers,id'],
            'bill_number' => 'nullable|string|max:60', 'bill_amount' => 'nullable|numeric|min:0',
            'reason' => 'nullable|string|max:40', 'notes' => 'nullable|string|max:2000',
            'lines' => 'required|array|min:1',
            'lines.*.item_id' => 'required|exists:inv_items,id',
            'lines.*.qty_entered' => 'required|numeric|gt:0',
            'lines.*.unit' => 'required|in:base,count,purchase',
            'lines.*.unit_price' => [$priced && $type !== 'purchase_return' ? 'required' : 'nullable', 'numeric', 'min:0'],
            'lines.*.reason' => [in_array($type, ['wastage', 'complimentary'], true) && !$request->filled('reason') ? 'required' : 'nullable', 'string', 'max:40'],
            'lines.*.note' => 'nullable|string|max:255',
            'lines.*.department_id' => 'nullable|exists:inv_locations,id',
            'lines.*.expiry_date' => 'nullable|date',
            'lines.*.empties_returned' => 'nullable|integer|min:0',
        ], [
            'lines.required' => 'Add at least one item.', 'lines.*.qty_entered.gt' => 'Quantities must be more than zero.',
            'lines.*.reason.required' => 'Give a reason for each line (or one for the whole entry).',
            'to_location_id.different' => 'From and To must be different locations.',
        ]);

        $header = collect($v)->only(['type', 'doc_date', 'from_location_id', 'to_location_id', 'supplier_id', 'bill_number', 'bill_amount', 'reason', 'notes'])->all();
        foreach (['from_location_id' => self::NEEDS_FROM, 'to_location_id' => self::NEEDS_TO] as $field => $needs) {
            if (!in_array($type, $needs, true)) {
                $header[$field] = null;
            }
        }
        if (!in_array($type, ['purchase', 'purchase_return'], true)) {
            $header['supplier_id'] = null;
        }
        return ['header' => $header, 'lines' => array_values($v['lines'])];
    }

    private function syncLines(InvDocument $doc, array $lines): void
    {
        $doc->lines()->delete();
        $items = InvItem::whereIn('id', array_column($lines, 'item_id'))->get()->keyBy('id');
        foreach ($lines as $l) {
            $item = $items[$l['item_id']];
            $price = isset($l['unit_price']) && $l['unit_price'] !== '' ? (float) $l['unit_price'] : null;
            $doc->lines()->create([
                'item_id' => $item->id, 'department_id' => $doc->type === 'purchase' ? ($l['department_id'] ?? null) ?: null : null, 'qty_entered' => $l['qty_entered'], 'unit' => $l['unit'], 'unit_name' => $item->unitLabel($l['unit']),
                'unit_factor' => $item->unitFactor($l['unit']), 'qty' => $item->toBase((float) $l['qty_entered'], $l['unit']),
                'unit_price' => $price, 'amount' => $price !== null ? round($l['qty_entered'] * $price, 2) : 0,
                'reason' => $l['reason'] ?? null, 'note' => $l['note'] ?? null, 'expiry_date' => $l['expiry_date'] ?? null,
                'empties_returned' => $l['empties_returned'] ?? null,
            ]);
        }
    }
}
