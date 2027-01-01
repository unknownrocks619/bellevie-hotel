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
use App\Support\DepartmentLimit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
        $from = $request->query('from') ?? $this->defaultFrom($type);
        $to = $request->query('to') ?? (in_array($type, ['purchase', 'opening'], true) ? InvLocation::defaultStore()?->id : null);
        if ($this->limit()->active()) {
            [$from, $to] = $this->theirEnds($this->limit(), $type, $from, $to);
        }
        $doc = new InvDocument([
            'type' => $type, 'doc_date' => now(), 'status' => 'draft', 'from_location_id' => $from, 'to_location_id' => $to,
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
        $request->merge(['type' => $document->type]); // checked as what it is, whatever the request calls it
        $data = $this->validated($request, $group, $document->lines);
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

    /**
     * Where a new entry of someone limited starts: a store or their own department, filling their only department
     * into the empty end.
     */
    private function theirEnds(DepartmentLimit $limit, string $type, $from, $to): array
    {
        $only = $limit->only();
        if (in_array($type, ['wastage', 'complimentary', 'purchase_return'], true)) {
            $from = $from && $limit->has((int) $from) ? $from : $only;
        } elseif ($type === 'opening') {
            $to = $to && $limit->has((int) $to) ? $to : $only;
        } elseif ($type === 'purchase') {
            $to = $to && $limit->mayUse((int) $to) ? $to : $only;
        } else {
            $from = $from && $limit->mayUse((int) $from) ? $from : null;
            $to = $to && $limit->mayUse((int) $to) ? $to : null;
            if (!$to && (int) $from !== $only) {
                $to = $only;
            }
        }

        return [$from, $to];
    }

    /** With exactly one department, what a limited person leaves empty is that department. */
    private function fillOnlyDepartment(Request $request, string $type, DepartmentLimit $limit): void
    {
        if (!$only = $limit->only()) {
            return;
        }
        $fill = [];
        if (in_array($type, ['wastage', 'complimentary', 'purchase_return'], true) && !$request->filled('from_location_id')) {
            $fill['from_location_id'] = $only;
        }
        if ($type === 'opening' && !$request->filled('to_location_id')) {
            $fill['to_location_id'] = $only;
        }
        if (in_array($type, ['issue', 'transfer'], true)) {
            foreach (['to_location_id' => 'from_location_id', 'from_location_id' => 'to_location_id'] as $end => $other) {
                if (!$request->filled($end) && (int) $request->input($other) !== $only) {
                    $fill[$end] = $only;
                    break;
                }
            }
        }
        if ($type === 'purchase') {
            $fill['lines'] = array_map(fn ($l) => is_array($l) && empty($l['department_id']) ? ['department_id' => $only] + $l : $l,
                (array) $request->input('lines'));
        }
        $request->merge($fill);
    }

    private function form(string $group, InvDocument $doc)
    {
        $limit = $this->limit();
        $all = InvLocation::active()->ordered()->get();
        // Goods may come from or go to a store; everything else happens in one of their own departments.
        $options = fn (bool $storeToo) => $storeToo ? $limit->places($all) : $limit->locations($all);
        $issue = in_array($doc->type, ['issue', 'transfer'], true);
        $from = old('from_location_id', $doc->from_location_id);
        return view('admin.inventory.documents.form', [
            'group' => $group, 'def' => self::GROUPS[$group], 'doc' => $doc,
            'fromLocations' => $options($issue), 'toLocations' => $options($issue || $doc->type === 'purchase'),
            'suppliers' => InvSupplier::active()->orderBy('name')->get(),
            'items' => $this->itemOptions($location = in_array($doc->type, self::NEEDS_FROM, true) && $from ? (int) $from : null, null, $this->seeCosts(), $this->lineItemIds($doc->exists ? $doc->lines : [])),
            'stockLocation' => $location,
            'needsFrom' => self::NEEDS_FROM, 'needsTo' => self::NEEDS_TO, 'priced' => self::PRICED,
            'canPost' => $this->can(...self::GROUPS[$group]['post']), 'seeCosts' => $this->seeCosts(),
            'approvalValue' => $this->approvalValue(), 'departments' => $limit->locations(InvLocation::departments()), 'mustChoose' => $limit->active(),
        ]);
    }

    private function validated(Request $request, string $group, $savedLines = []): array
    {
        $types = self::GROUPS[$group]['types'];
        $type = $request->input('type');
        $priced = in_array($type, self::PRICED, true);
        $limit = $this->limitForWriting();
        $this->fillOnlyDepartment($request, (string) $type, $limit);

        // A limited person's extra rules for the two ends of an entry.
        $mine = fn (array $needs, bool $storeToo) => $limit->active() && in_array($type, $needs, true) ? [$this->locationRule($limit, $storeToo)] : [];
        $issue = in_array($type, ['issue', 'transfer'], true);
        $v = $request->validate([
            'type' => ['required', Rule::in($types)],
            'doc_date' => 'required|date|before_or_equal:today',
            'from_location_id' => array_merge([Rule::requiredIf(in_array($type, self::NEEDS_FROM, true)), 'nullable', 'exists:inv_locations,id'],
                $mine(self::NEEDS_FROM, $issue)),
            'to_location_id' => array_merge([Rule::requiredIf(in_array($type, self::NEEDS_TO, true)), 'nullable', 'exists:inv_locations,id', 'different:from_location_id'],
                $mine(self::NEEDS_TO, $issue || $type === 'purchase')),
            'supplier_id' => [Rule::requiredIf(in_array($type, ['purchase', 'purchase_return'], true)), 'nullable', 'exists:inv_suppliers,id'],
            'bill_number' => 'nullable|string|max:60', 'bill_amount' => 'nullable|numeric|min:0',
            'reason' => 'nullable|string|max:40', 'notes' => 'nullable|string|max:2000',
            'lines' => 'required|array|min:1',
            'lines.*.item_id' => $this->itemRules($limit, $savedLines),
            'lines.*.qty_entered' => 'required|numeric|gt:0',
            'lines.*.unit' => 'required|in:base,count,purchase',
            'lines.*.unit_price' => [$priced && $type !== 'purchase_return' ? 'required' : 'nullable', 'numeric', 'min:0'],
            'lines.*.reason' => [in_array($type, ['wastage', 'complimentary'], true) && !$request->filled('reason') ? 'required' : 'nullable', 'string', 'max:40'],
            'lines.*.note' => 'nullable|string|max:255',
            'lines.*.department_id' => $type === 'purchase' ? $this->departmentRules($limit) : 'nullable|exists:inv_locations,id',
            'lines.*.expiry_date' => 'nullable|date',
            'lines.*.empties_returned' => 'nullable|integer|min:0',
        ], [
            'lines.required' => 'Add at least one item.', 'lines.*.qty_entered.gt' => 'Quantities must be more than zero.',
            'lines.*.reason.required' => 'Give a reason for each line (or one for the whole entry).',
            'to_location_id.different' => 'From and To must be different locations.',
        ] + self::DEPARTMENT_MESSAGES);
        if ($limit->active() && $issue && !$limit->has((int) ($v['from_location_id'] ?? 0)) && !$limit->has((int) ($v['to_location_id'] ?? 0))) {
            throw ValidationException::withMessages(['to_location_id' => 'One end must be one of your own departments.']);
        }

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
