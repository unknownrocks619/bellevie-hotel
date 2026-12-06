<?php

namespace App\Services\Inventory;

use App\Models\InvDocument;
use App\Models\InvPurchaseOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Receives goods against a purchase order: builds a goods-received entry (type `purchase`)
 * whose lines point at the PO lines, refuses more than is pending, and optionally posts it
 * and closes the rest of the order short.
 */
class PurchaseReceiver
{
    public function __construct(private StockPoster $poster)
    {
    }

    /**
     * @param array $header  doc_date, bill_number, bill_amount, notes
     * @param array $lines   po_line_id => [arrived | qty_entered, unit, rejected, reject_unit, reject_reason, unit_price, expiry_date]
     *
     * Two ways to give the quantities:
     *  - `arrived` (the receive form): everything the supplier delivered, rejected goods included, in `unit`;
     *    `rejected` is part of it, counted in `reject_unit` (default: `unit`), e.g. 2 cases arrived, 3 bottles broken
     *    → 21 bottles into stock. The stock line is kept in the arrived unit when that is a whole number, else in the
     *    reject unit, else the base unit, with the price converted to match.
     *  - `qty_entered` (older callers): what goes into stock, in `unit`; `rejected` comes on top of it.
     * `unit_price` is per `unit`.
     */
    public function receive(InvPurchaseOrder $po, array $header, array $lines, User $by, bool $post = true, bool $closeShort = false, ?InvDocument $draft = null): InvDocument
    {
        return DB::transaction(function () use ($po, $header, $lines, $by, $post, $closeShort, $draft) {
            $po = InvPurchaseOrder::whereKey($po->id)->lockForUpdate()->with('lines.item')->firstOrFail();
            if (!$po->isReceivable()) {
                throw ValidationException::withMessages(['po' => "{$po->number} is {$po->status_label} — goods can't be received on it."]);
            }

            $rows = [];
            $errors = [];
            foreach ($po->lines as $poLine) {
                $in = $lines[$poLine->id] ?? null;
                if (!$in) {
                    continue;
                }
                $item = $poLine->item;
                $unit = $in['unit'] ?? 'count';
                $rejectUnit = $in['reject_unit'] ?? $unit;
                $rejected = $item->toBase((float) ($in['rejected'] ?? 0), $rejectUnit);
                $arrivedMode = array_key_exists('arrived', $in);
                if ($arrivedMode) {
                    $arrived = $item->toBase((float) ($in['arrived'] ?? 0), $unit);
                    if ($rejected > $arrived + 0.0005) {
                        $errors["lines.{$poLine->id}.rejected"] = "{$item->name}: rejected ({$item->formatQty($rejected)}) can't be more than what arrived ({$item->formatQty($arrived)}).";
                        continue;
                    }
                    $qty = round(max(0, $arrived - $rejected), 3);
                } else {
                    $qty = $item->toBase((float) ($in['qty_entered'] ?? 0), $unit);
                }
                if ($qty < 0 || $rejected < 0) {
                    $errors["lines.{$poLine->id}.qty_entered"] = "{$item->name}: quantities can't be negative.";
                    continue;
                }
                if ($qty + $rejected <= 0) {
                    continue;
                }
                if ($qty + $rejected > $poLine->pendingQty() + 0.0005) {
                    $errors["lines.{$poLine->id}." . ($arrivedMode ? 'arrived' : 'qty_entered')] = "{$item->name}: only {$item->formatQty($poLine->pendingQty())} is still pending on this order.";
                    continue;
                }
                if ($rejected > 0 && empty($in['reject_reason'])) {
                    $errors["lines.{$poLine->id}.reject_reason"] = "{$item->name}: say why goods were rejected.";
                }
                $enteredFactor = $item->unitFactor($unit);
                // The PO price after its discount (and VAT, when VAT goes into stock cost).
                $poPricePerBase = $poLine->unit_factor > 0 ? $poLine->netUnitPrice() / $poLine->unit_factor : 0;
                $pricePerBase = isset($in['unit_price']) && $in['unit_price'] !== '' ? (float) $in['unit_price'] / $enteredFactor : $poPricePerBase;
                // Unit the stock line is written in: one that gives a whole number (21 bottles, not 1.75 cases).
                $unit = $this->lineUnit($item, $qty, $arrivedMode ? [$unit, $rejectUnit] : [$unit]);
                $factor = $item->unitFactor($unit);
                $price = round($pricePerBase * $factor, 4);
                $rows[] = [
                    'item_id' => $item->id, 'po_line_id' => $poLine->id, 'department_id' => $poLine->department_id,
                    'qty_entered' => $arrivedMode ? round($qty / $factor, 3) : (float) ($in['qty_entered'] ?? 0),
                    'unit' => $unit, 'unit_name' => $item->unitLabel($unit), 'unit_factor' => $factor, 'qty' => $qty,
                    'rejected_qty' => $rejected, 'reason' => $rejected > 0 ? $in['reject_reason'] : null,
                    'unit_price' => $price, 'amount' => round($qty / $factor * $price, 2),
                    'expiry_date' => $in['expiry_date'] ?? null,
                ];
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            if (!$rows) {
                throw ValidationException::withMessages(['lines' => 'Enter the quantity received for at least one item.']);
            }

            $data = [
                'doc_date' => $header['doc_date'] ?? now()->toDateString(), 'bill_number' => $header['bill_number'] ?? null,
                'bill_amount' => $header['bill_amount'] ?? null, 'notes' => $header['notes'] ?? null,
            ];
            if ($draft) {
                $draft->update($data);
                $draft->lines()->delete();
                $doc = $draft;
            } else {
                $doc = InvDocument::create($data + [
                    'type' => 'purchase', 'number' => InvDocument::nextNumber('purchase'), 'status' => 'draft',
                    'to_location_id' => $po->location_id, 'supplier_id' => $po->supplier_id,
                    'purchase_order_id' => $po->id, 'currency' => $po->currency, 'created_by' => $by->id,
                ]);
            }
            $doc->lines()->createMany($rows);

            if ($post) {
                $doc = $this->poster->post($doc, $by);
                if ($closeShort) {
                    $po->refresh();
                    if (in_array($po->status, ['ordered', 'partial'], true)) {
                        $po->closeShort($by, 'Closed short when goods were received (' . $doc->number . ').');
                    }
                }
            }
            return $doc;
        });
    }

    /** The first of $units in which $qty (base) is a whole number; else the base unit. Older callers keep their unit. */
    private function lineUnit(\App\Models\InvItem $item, float $qty, array $units): string
    {
        if (count($units) === 1) {
            return $units[0];
        }
        foreach (array_unique($units) as $u) {
            $n = $qty / $item->unitFactor($u);
            if (abs($n - round($n)) < 0.0005) {
                return $u;
            }
        }
        return 'base';
    }
}
