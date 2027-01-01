<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Models\InvItem;
use App\Models\InvLocation;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Models\Setting;
use App\Services\Inventory\PurchaseReceiver;
use App\Services\Inventory\ReceiptStore;
use App\Services\Inventory\StockException;
use App\Support\DepartmentLimit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Purchase orders: draft → (awaiting approval) → awaiting supplier → partially received → received,
 * or closed short / cancelled. Receiving creates a goods-received entry through PurchaseReceiver.
 */
class PurchaseOrderController extends InventoryController
{
    public const TABS = [
        'open' => ['Open', InvPurchaseOrder::OPEN],
        'pending_approval' => ['Awaiting approval', ['pending_approval']],
        'ordered' => ['Awaiting supplier', ['ordered']],
        'partial' => ['Partially received', ['partial']],
        'received' => ['Received', ['received']],
        'closed' => ['Closed / cancelled', ['closed_short', 'cancelled']],
        'all' => ['All', null],
    ];

    public function index(Request $request)
    {
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : 'open';
        $limit = $this->limit();
        $base = $limit->orders(InvPurchaseOrder::query())
            ->when($request->filled('supplier'), fn ($q) => $q->where('supplier_id', $request->supplier))
            ->when($request->filled('q'), fn ($q) => $q->where('number', 'like', '%' . $request->q . '%'));
        $byStatus = (clone $base)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $counts = collect(self::TABS)->map(fn ($t) => $t[1] ? $byStatus->only($t[1])->sum() : $byStatus->sum());

        $orders = (clone $base)->when(self::TABS[$tab][1], fn ($q, $s) => $q->whereIn('status', $s))
            ->with(['supplier', 'location', 'lines', 'creator'])->orderByDesc('order_date')->orderByDesc('id')
            ->paginate(30)->withQueryString();
        $limit->trimEach($orders->getCollection());

        $waiting = fn () => $limit->orders(InvPurchaseOrder::query())->whereIn('status', ['ordered', 'partial']);
        $kpi = [
            'awaiting_value' => $limit->active()
                ? (float) $limit->trimEach($waiting()->with('lines')->get())->sum('total')
                : (float) $waiting()->sum('total'),
            'overdue' => $waiting()->whereDate('expected_date', '<', now()->toDateString())->count(),
            'approval' => (int) ($byStatus['pending_approval'] ?? 0),
            'received_month' => $limit->orders(InvPurchaseOrder::query())->where('status', 'received')->where('closed_at', '>=', now()->startOfMonth())->count(),
        ];

        return view('admin.inventory.purchase-orders.index', [
            'orders' => $orders, 'tab' => $tab, 'counts' => $counts, 'kpi' => $kpi,
            'suppliers' => InvSupplier::notMerged()->orderBy('name')->get(), 'seeCosts' => $this->seeCosts(),
        ]);
    }

    public function create(Request $request)
    {
        $po = new InvPurchaseOrder([
            'order_date' => now(), 'expected_date' => now()->addDays(2),
            'location_id' => InvLocation::defaultStore()?->id, 'supplier_id' => $request->query('supplier'),
            'prices_include_tax' => InvPurchaseOrder::pricesIncludeTaxByDefault(),
        ]);
        return $this->form($po);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $po = DB::transaction(function () use ($data) {
            $po = InvPurchaseOrder::create($data['header'] + ['prices_include_tax' => InvPurchaseOrder::pricesIncludeTaxByDefault()] + [
                'number' => InvPurchaseOrder::nextNumber(), 'status' => 'draft', 'created_by' => $this->user()->id,
            ]);
            $this->syncLines($po, $data['lines']);
            return $po;
        });
        return $this->afterSave($request, $po, 'created');
    }

    public function show(InvPurchaseOrder $purchaseOrder)
    {
        $limit = $this->limit();
        $mayChange = $limit->owns($purchaseOrder);
        $purchaseOrder->load(['lines.item', 'lines.department', 'supplier', 'location', 'creator', 'approver', 'receipts.creator', 'receipts.lines']);
        if ($limit->active()) {
            $limit->trim($purchaseOrder);
            $purchaseOrder->setRelation('receipts', $limit->trimEach($purchaseOrder->receipts->filter(fn ($r) => $limit->sees($r))->values()));
        }

        return view('admin.inventory.purchase-orders.show', [
            'po' => $purchaseOrder, 'seeCosts' => $this->seeCosts(), 'limit' => InvPurchaseOrder::approvalLimit(), 'mayChange' => $mayChange,
            'canRecordDetails' => $mayChange && $this->mayRecordDetails() && in_array($purchaseOrder->status, InvPurchaseOrder::OPEN, true),
        ] + ($mayChange ? [] : ['historyRecord' => false]));
    }

    /**
     * Make, model and warranty months of the lines that keep a record per piece, while the order is open: whoever writes
     * the order or approves it. It changes nothing else, so the order keeps its status.
     */
    public function recordDetails(Request $request, InvPurchaseOrder $purchaseOrder)
    {
        abort_unless($this->mayRecordDetails(), 403);
        if (!in_array($purchaseOrder->status, InvPurchaseOrder::OPEN, true)) {
            return back()->with('error', "{$purchaseOrder->number} is {$purchaseOrder->status_label}: fill in the details under Engineering, Needs details.");
        }
        $lines = $request->validate(['lines' => 'required|array'] + self::recordRules(), self::RECORD_MESSAGES)['lines'];

        DB::transaction(function () use ($purchaseOrder, $lines) {
            foreach ($purchaseOrder->lines()->with('item')->get() as $line) {
                if ($line->item->keeps_record && isset($lines[$line->id])) {
                    $line->update(self::recordFields($lines[$line->id]));
                }
            }
        });

        return redirect()->route('admin.inventory.purchase-orders.show', $purchaseOrder)->with('success', 'Machine details saved.');
    }

    public function edit(InvPurchaseOrder $purchaseOrder)
    {
        if (!$purchaseOrder->isEditable()) {
            return redirect()->route('admin.inventory.purchase-orders.show', $purchaseOrder)->with('error', "{$purchaseOrder->number} is {$purchaseOrder->status_label} and can't be edited.");
        }
        return $this->form($purchaseOrder->load('lines.item'));
    }

    public function update(Request $request, InvPurchaseOrder $purchaseOrder)
    {
        if (!$purchaseOrder->isEditable()) {
            return back()->with('error', "{$purchaseOrder->number} is {$purchaseOrder->status_label} and can't be edited.");
        }
        $data = $this->validated($request, $purchaseOrder->lines);
        $wasStatus = $purchaseOrder->status_label;
        $reopened = $purchaseOrder->status !== 'draft';
        DB::transaction(function () use ($purchaseOrder, $data) {
            $purchaseOrder->reopen($this->user());
            $purchaseOrder->update($data['header']);
            $this->syncLines($purchaseOrder, $data['lines']);
        });
        if ($reopened && $request->input('action') !== 'submit') {
            return redirect()->route('admin.inventory.purchase-orders.show', $purchaseOrder)
                ->with('success', "{$purchaseOrder->number} changed. It was {$wasStatus}; it is a draft again, so submit it again when ready.");
        }
        return $this->afterSave($request, $purchaseOrder, 'saved');
    }

    public function destroy(InvPurchaseOrder $purchaseOrder)
    {
        if ($purchaseOrder->status !== 'draft') {
            return back()->with('error', 'Only draft orders can be deleted — cancel it instead.');
        }
        $purchaseOrder->delete();
        return redirect()->route('admin.inventory.purchase-orders.index')->with('success', "{$purchaseOrder->number} deleted.");
    }

    /* ---------- workflow ---------- */

    public function submit(InvPurchaseOrder $purchaseOrder)
    {
        return $this->transition($purchaseOrder, fn () => $purchaseOrder->submit($this->user()), function () use ($purchaseOrder) {
            return $purchaseOrder->status === 'ordered'
                ? "{$purchaseOrder->number} is approved and awaiting the supplier."
                : "{$purchaseOrder->number} is over the approval limit and is waiting for approval.";
        });
    }

    public function approve(InvPurchaseOrder $purchaseOrder)
    {
        return $this->transition($purchaseOrder, fn () => $purchaseOrder->approve($this->user()), "{$purchaseOrder->number} approved — awaiting the supplier.");
    }

    public function reject(Request $request, InvPurchaseOrder $purchaseOrder)
    {
        $note = $request->validate(['note' => 'required|string|max:1000'])['note'];
        return $this->transition($purchaseOrder, fn () => $purchaseOrder->reject($this->user(), $note), "{$purchaseOrder->number} sent back to draft.");
    }

    public function send(InvPurchaseOrder $purchaseOrder)
    {
        return $this->transition($purchaseOrder, fn () => $purchaseOrder->markSent($this->user()), "{$purchaseOrder->number} marked as sent to the supplier.");
    }

    public function close(Request $request, InvPurchaseOrder $purchaseOrder)
    {
        $note = $request->validate(['note' => 'required|string|max:1000'])['note'];
        return $this->transition($purchaseOrder, fn () => $purchaseOrder->closeShort($this->user(), $note), "{$purchaseOrder->number} closed short — the rest won't be received.");
    }

    public function cancel(InvPurchaseOrder $purchaseOrder)
    {
        return $this->transition($purchaseOrder, fn () => $purchaseOrder->cancel($this->user()), "{$purchaseOrder->number} cancelled.");
    }

    public function receive(InvPurchaseOrder $purchaseOrder)
    {
        if (!$purchaseOrder->isReceivable()) {
            return redirect()->route('admin.inventory.purchase-orders.show', $purchaseOrder)->with('error', "{$purchaseOrder->number} is {$purchaseOrder->status_label} — goods can't be received on it.");
        }
        $limit = $this->limit();
        $mayChange = $limit->owns($purchaseOrder);
        $purchaseOrder->load(['lines.item', 'lines.department', 'supplier', 'location']);
        $limit->trim($purchaseOrder);

        return view('admin.inventory.purchase-orders.receive', [
            'po' => $purchaseOrder, 'seeCosts' => $this->seeCosts(), 'priceAlertPct' => (float) Setting::get('inventory_price_alert_pct', 15),
            'mayChange' => $mayChange,
        ] + ($mayChange ? [] : ['historyRecord' => false]));
    }

    public function receiveStore(Request $request, InvPurchaseOrder $purchaseOrder, PurchaseReceiver $receiver)
    {
        $header = $request->validate([
            'doc_date' => 'required|date|before_or_equal:today', 'bill_number' => 'nullable|string|max:60',
            'bill_amount' => 'nullable|numeric|min:0', 'notes' => 'nullable|string|max:2000',
            'lines' => 'required|array', 'lines.*.qty_entered' => 'nullable|numeric|min:0', 'lines.*.rejected' => 'nullable|numeric|min:0',
            'lines.*.unit' => 'nullable|in:base,count,purchase', 'lines.*.unit_price' => 'nullable|numeric|min:0',
            'lines.*.arrived' => 'nullable|numeric|min:0', 'lines.*.reject_unit' => 'nullable|in:base,count,purchase',
            'lines.*.reject_reason' => 'nullable|string|max:40', 'lines.*.expiry_date' => 'nullable|date',
        ] + ReceiptStore::rules(), ReceiptStore::messages());
        $header = collect($header)->except(['receipts'])->all();
        $lines = $request->input('lines', []);
        // Limited: only their own lines are received, and an order with others' items can't be closed short by them.
        $limit = $this->limit();
        $closeShort = $request->boolean('close_short') && $limit->owns($purchaseOrder);
        if ($limit->active()) {
            $mine = $purchaseOrder->lines()->get()
                ->filter(fn ($l) => $limit->has((int) ($l->department_id ?: $purchaseOrder->location_id)))->pluck('id')->all();
            $lines = array_intersect_key($lines, array_flip($mine));
        }
        if (!$this->seeCosts()) {
            foreach ($lines as &$l) {
                unset($l['unit_price']); // staff who can't see costs receive at the ordered price
            }
            unset($l);
        }
        try {
            $doc = $receiver->receive($purchaseOrder, $header, $lines, $this->user(), post: true, closeShort: $closeShort);
        } catch (StockException|LogicException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $po = $purchaseOrder->fresh();
        $back = redirect()->route('admin.inventory.purchase-orders.show', $po);
        // Receipts are uploaded after the goods are posted: a failed upload never undoes the receipt.
        [$done, $error] = app(ReceiptStore::class)->attach($doc, $request->file('receipts', []), $this->user());
        if ($error) {
            return $back->with('error', "{$doc->number} posted, but {$error}");
        }
        $files = $done ? ' with ' . $done . ' ' . \Illuminate\Support\Str::plural('receipt', $done) : '';
        return $back->with('success', "{$doc->number} posted{$files} — {$po->number} is now {$po->status_label}.");
    }

    public function print(InvPurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load(['lines.item', 'lines.department', 'supplier', 'location', 'creator', 'approver']);
        return view('admin.inventory.purchase-orders.print', ['po' => $purchaseOrder, 'hotel' => Setting::hotelProfile()]);
    }

    /* ---------- helpers ---------- */

    private const RECORD_MESSAGES = ['lines.*.eng_warranty_months.integer' => 'Give the warranty in whole months.'];

    private static function recordRules(): array
    {
        return [
            'lines.*.eng_make' => 'nullable|string|max:120', 'lines.*.eng_model' => 'nullable|string|max:120',
            'lines.*.eng_warranty_months' => 'nullable|integer|min:0|max:600',
        ];
    }

    private static function recordFields(array $line): array
    {
        $months = $line['eng_warranty_months'] ?? null;

        return [
            'eng_make' => ($line['eng_make'] ?? null) ?: null, 'eng_model' => ($line['eng_model'] ?? null) ?: null,
            'eng_warranty_months' => $months === null || $months === '' ? null : (int) $months,
        ];
    }

    private function mayRecordDetails(): bool
    {
        return $this->can('inventory_purchases', 'edit') || $this->can('inventory_purchases', 'po_approve');
    }

    private function form(InvPurchaseOrder $po)
    {
        $limit = $this->limit();

        return view('admin.inventory.purchase-orders.form', [
            'po' => $po, 'suppliers' => InvSupplier::active()->orderBy('name')->get(),
            'locations' => $limit->places(InvLocation::active()->ordered()->get()), 'items' => $this->itemOptions(null, null, true, $this->lineItemIds($po->exists ? $po->lines : [])),
            'limit' => InvPurchaseOrder::approvalLimit(), 'departments' => $limit->locations(InvLocation::departments()),
            'mustChoose' => $limit->active(), 'taxRates' => InvPurchaseOrder::taxRates(),
        ]);
    }

    /** With exactly one department, a limited person's lines are for it without choosing. */
    private function fillOnlyDepartment(Request $request, DepartmentLimit $limit): void
    {
        if ($only = $limit->only()) {
            $request->merge(['lines' => array_map(fn ($l) => is_array($l) && empty($l['department_id']) ? ['department_id' => $only] + $l : $l,
                (array) $request->input('lines'))]);
        }
    }

    private function validated(Request $request, $savedLines = []): array
    {
        $limit = $this->limitForWriting();
        $this->fillOnlyDepartment($request, $limit);

        $v = $request->validate([
            'supplier_id' => 'required|exists:inv_suppliers,id',
            'location_id' => array_merge(['required', 'exists:inv_locations,id'], $limit->active() ? [$this->locationRule($limit, true)] : []),
            'order_date' => 'required|date', 'expected_date' => 'nullable|date|after_or_equal:order_date', 'notes' => 'nullable|string|max:2000',
            'lines' => 'required|array|min:1', 'lines.*.item_id' => $this->itemRules($limit, $savedLines),
            'lines.*.qty_entered' => 'required|numeric|gt:0', 'lines.*.unit' => 'required|in:base,count,purchase',
            'lines.*.unit_price' => 'required|numeric|min:0',
            'lines.*.department_id' => $this->departmentRules($limit),
            'prices_include_tax' => 'nullable|boolean',
            'lines.*.discount_pct' => 'nullable|numeric|min:0|max:100',
            'lines.*.tax_rate' => ['nullable', 'numeric', function ($attr, $value, $fail) {
                if ($value !== null && $value !== '' && !in_array((float) $value, InvPurchaseOrder::taxRates(), true)) {
                    $fail('Choose one of the tax rates set in Inventory Setup → Rules.');
                }
            }],
        ] + self::recordRules(), ['lines.required' => 'Add at least one item.', 'lines.*.qty_entered.gt' => 'Quantities must be more than zero.']
            + self::DEPARTMENT_MESSAGES + self::RECORD_MESSAGES);

        return [
            // Prices with or without VAT: as chosen on the form; left as it is when not posted.
            'header' => collect($v)->only(['supplier_id', 'location_id', 'order_date', 'expected_date', 'notes'])->all()
                + ($request->has('prices_include_tax') ? ['prices_include_tax' => $request->boolean('prices_include_tax')] : []),
            'lines' => array_values($v['lines']),
        ];
    }

    private function syncLines(InvPurchaseOrder $po, array $lines): void
    {
        $po->lines()->delete();
        $items = InvItem::whereIn('id', array_column($lines, 'item_id'))->get()->keyBy('id');
        foreach ($lines as $l) {
            $item = $items[$l['item_id']];
            $po->lines()->create([
                'item_id' => $item->id, 'department_id' => ($l['department_id'] ?? null) ?: null, 'qty_entered' => $l['qty_entered'], 'unit' => $l['unit'], 'unit_name' => $item->unitLabel($l['unit']),
                'unit_factor' => $item->unitFactor($l['unit']), 'qty' => $item->toBase((float) $l['qty_entered'], $l['unit']),
                'unit_price' => $l['unit_price'], 'discount_pct' => $disc = (float) ($l['discount_pct'] ?? 0),
                'tax_rate' => $rate = (float) ($l['tax_rate'] ?? 0),
                ...array_combine(['amount', 'tax_amount'], InvPurchaseOrder::lineAmounts(
                    (float) $l['qty_entered'], (float) $l['unit_price'], $disc, $rate, (bool) $po->prices_include_tax)),
                ...self::recordFields($item->keeps_record ? $l : []),
            ]);
        }
        $po->recalculateTotal();
    }

    private function afterSave(Request $request, InvPurchaseOrder $po, string $verb)
    {
        if ($request->input('action') === 'submit') {
            return $this->submit($po->fresh());
        }
        return redirect()->route('admin.inventory.purchase-orders.show', $po)->with('success', "{$po->number} {$verb} as a draft.");
    }

    private function transition(InvPurchaseOrder $po, callable $do, string|callable $message)
    {
        try {
            DB::transaction($do);
        } catch (LogicException $e) {
            return back()->with('error', $e->getMessage());
        }
        $po->refresh();
        return redirect()->route('admin.inventory.purchase-orders.show', $po)->with('success', is_callable($message) ? $message() : $message);
    }
}
