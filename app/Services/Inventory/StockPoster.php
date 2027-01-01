<?php

namespace App\Services\Inventory;

use App\Models\InvBalance;
use App\Models\InvDocument;
use App\Models\InvDocumentLine;
use App\Models\InvItem;
use App\Models\InvLocation;
use App\Models\InvMovement;
use App\Models\User;
use App\Services\Engineering\Stock;
use Illuminate\Support\Facades\DB;

/**
 * Posts stock entries: turns a draft document into signed rows in inv_movements, keeps
 * inv_balances (qty + value per item × location) and each item's weighted-average cost in step.
 * Everything happens in one transaction; a shortage anywhere means nothing is written.
 * Engineering's records of single pieces (App\Services\Engineering\Stock) are kept in step inside the same transaction.
 *
 * Costing: one average cost per item. Purchases and opening stock come in at their price,
 * a reversal moves at the original movement's cost, everything else at the current average.
 * After every movement: avg = (total_qty × avg + qty × cost) / (total_qty + qty).
 */
class StockPoster
{
    public function post(InvDocument $doc, User $by): InvDocument
    {
        return DB::transaction(function () use ($doc, $by) {
            /** @var InvDocument $doc */
            $doc = InvDocument::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            if (!$doc->isEditable()) {
                throw new StockException("{$doc->number} is already {$doc->status_label}.");
            }
            $doc->load('lines.item', 'fromLocation', 'toLocation');
            $this->setCurrency($doc);

            $plan = $this->plan($doc);
            $this->assertAvailable($plan, $by);
            $this->apply($doc, $plan);

            $doc->forceFill([
                'status' => 'posted', 'posted_by' => $by->id, 'posted_at' => now(),
                'total_value' => $this->totalValue($doc),
            ])->save();

            if ($doc->type === 'purchase' && $doc->purchase_order_id) {
                $doc->purchaseOrder->applyReceipt($doc, 1);
            }
            Stock::sync($doc); // before the hand-over, which takes pieces out again
            if ($doc->type === 'purchase') {
                $this->handOver($doc, $by);
            }

            return $doc->fresh(['lines.item']);
        });
    }

    /** Post a `reversal` entry with every movement of $doc turned around, at the original cost. */
    public function reverse(InvDocument $doc, User $by, string $note): InvDocument
    {
        return DB::transaction(function () use ($doc, $by, $note) {
            $doc = InvDocument::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            if ($doc->status !== 'posted' || $doc->type === 'reversal') {
                throw new StockException("{$doc->number} can't be reversed (it is {$doc->status_label}).");
            }
            if ($doc->parent_id && $doc->parent?->status === 'posted') {
                throw new StockException("{$doc->number} was made automatically from {$doc->parent->number}. Reverse {$doc->parent->number} instead, or move the stock back with an issue.");
            }
            // Take the department handovers back first, so the goods are in the store to return.
            foreach ($doc->handovers()->where('status', 'posted')->get() as $handover) {
                $this->reverseOne($handover, $by, "Goods received {$doc->number} reversed: {$note}");
            }
            return $this->reverseOne($doc, $by, $note);
        });
    }

    /** Takes a `fitted` entry back. Only Engineering does this (App\Services\Engineering\Stock::takeBack): the piece goes with it. */
    public function reverseFitting(InvDocument $doc, User $by, string $note): InvDocument
    {
        return DB::transaction(function () use ($doc, $by, $note) {
            $doc = InvDocument::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            if ($doc->type !== 'fitted' || $doc->status !== 'posted') {
                throw new StockException("{$doc->number} can't be reversed (it is {$doc->status_label}).");
            }

            return $this->reverseOne($doc, $by, $note, fitting: true);
        });
    }

    private function reverseOne(InvDocument $doc, User $by, string $note, bool $fitting = false): InvDocument
    {
        return DB::transaction(function () use ($doc, $by, $note, $fitting) {
            $doc = InvDocument::whereKey($doc->id)->lockForUpdate()->firstOrFail();
            $doc->load('movements.item', 'lines');
            if (!$fitting) {
                Stock::assertReversible($doc); // which refuses a fitted entry
            }

            $rev = InvDocument::create([
                'type' => 'reversal', 'number' => InvDocument::nextNumber('reversal'), 'status' => 'draft',
                'doc_date' => now()->toDateString(), 'from_location_id' => $doc->from_location_id,
                'to_location_id' => $doc->to_location_id, 'supplier_id' => $doc->supplier_id,
                'reverses_id' => $doc->id, 'notes' => $note, 'created_by' => $by->id,
            ]);

            $lineMap = [];
            foreach ($doc->lines as $line) {
                $lineMap[$line->id] = $rev->lines()->create([
                    // the order line and department go along, so reports take it off where it was counted
                    'item_id' => $line->item_id, 'po_line_id' => $line->po_line_id, 'department_id' => $line->department_id,
                    'qty_entered' => $line->qty, 'unit' => 'base', 'unit_factor' => 1,
                    'qty' => $line->qty, 'unit_cost' => $line->unit_cost, 'amount' => $line->amount, 'reason' => $line->reason,
                ])->id;
            }

            $plan = [];
            foreach ($doc->movements as $m) {
                $plan[] = [
                    'item' => $m->item, 'location_id' => $m->location_id, 'qty' => -$m->qty, 'cost' => $m->unit_cost,
                    'kind' => 'reversal', 'reason' => $m->kind, 'line_id' => $lineMap[$m->document_line_id] ?? null,
                ];
            }

            $this->assertAvailable($plan, $by);
            $this->apply($rev, $plan);

            $rev->forceFill(['status' => 'posted', 'posted_by' => $by->id, 'posted_at' => now(), 'total_value' => -$doc->total_value])->save();
            $doc->update(['status' => 'reversed']);

            if ($doc->type === 'purchase' && $doc->purchase_order_id) {
                $doc->purchaseOrder->applyReceipt($doc, -1);
            }
            Stock::sync($rev);

            return $rev->fresh(['lines.item']);
        });
    }

    /**
     * Goods bought for a department (line department_id) go straight on to it: one posted issue
     * per department, from the receiving location, dated like the goods-received entry.
     */
    private function handOver(InvDocument $grn, User $by): void
    {
        $byDept = $grn->lines()->whereNotNull('department_id')->where('department_id', '!=', $grn->to_location_id)
            ->where('qty', '>', 0)->get()->groupBy('department_id');
        foreach ($byDept as $deptId => $lines) {
            $issue = InvDocument::create([
                'type' => 'issue', 'number' => InvDocument::nextNumber('issue'), 'status' => 'draft',
                'doc_date' => $grn->doc_date, 'from_location_id' => $grn->to_location_id, 'to_location_id' => $deptId,
                'parent_id' => $grn->id, 'notes' => "Handed over on receipt ({$grn->number}).", 'created_by' => $by->id,
            ]);
            foreach ($lines as $line) {
                $issue->lines()->create([
                    'item_id' => $line->item_id, 'qty_entered' => $line->qty_entered, 'unit' => $line->unit,
                    'unit_name' => $line->unit_name, 'unit_factor' => $line->unit_factor, 'qty' => $line->qty,
                ]);
            }
            $this->post($issue, $by);
        }
    }

    /**
     * The movements a document will write: list of
     * [item, location_id, qty (signed, base), cost (null = average), kind, reason, line_id].
     */
    private function plan(InvDocument $doc): array
    {
        $plan = [];
        $add = function (InvDocumentLine $line, ?int $loc, float $qty, ?float $cost, string $kind, ?string $reason = null) use (&$plan, $doc) {
            if (!$loc) {
                throw new StockException("{$doc->type_label} needs a location.");
            }
            if (abs($qty) < 0.0005) {
                return;
            }
            $plan[] = ['item' => $line->item, 'location_id' => $loc, 'qty' => round($qty, 3), 'cost' => $cost,
                'kind' => $kind, 'reason' => $reason, 'line_id' => $line->id];
        };

        if ($doc->lines->isEmpty()) {
            throw new StockException("{$doc->number} has no items.");
        }

        $rate = (float) ($doc->exchange_rate ?: 1);
        foreach ($doc->lines as $line) {
            $from = $doc->from_location_id;
            $to = $doc->to_location_id;
            $reason = $line->reason ?: $doc->reason;

            switch ($doc->type) {
                case 'purchase':
                case 'opening':
                    $add($line, $to, $line->qty, $line->basePrice() * $rate, $doc->type);
                    break;
                case 'fitted': // a piece put into use from Engineering
                    $add($line, $from, -$line->qty, null, 'fitted');
                    break;
                case 'purchase_return':
                    $add($line, $from, -$line->qty, $line->unit_price ? $line->basePrice() * $rate : null, 'purchase_return', $reason);
                    break;
                case 'issue':
                case 'transfer':
                    if ($from === $to) {
                        throw new StockException('From and To must be different locations.');
                    }
                    $add($line, $from, -$line->qty, null, $doc->type . '_out');
                    $add($line, $to, $line->qty, null, $doc->type . '_in');
                    break;
                case 'wastage':
                case 'complimentary':
                    if (!$reason) {
                        throw new StockException("Give a reason for {$line->item->name}.");
                    }
                    $add($line, $from, -$line->qty, null, $doc->type, $reason);
                    break;
                case 'count':
                    $system = $line->item->balanceAt($from);
                    $variance = round((float) $line->counted_qty - $system, 3);
                    $line->forceFill(['system_qty' => $system, 'variance_qty' => $variance])->save();
                    $add($line, $from, $variance, null, 'count_variance', 'count_correction');
                    break;
                case 'bar_sheet':
                    $system = $line->item->balanceAt($from);
                    $sold = BarMath::soldQty($line->item, $line);
                    $comp = (float) $line->comp_qty;
                    $variance = round((float) $line->counted_qty - ($system - $sold - $comp), 3);
                    $line->forceFill(['system_qty' => $system, 'qty' => $sold, 'variance_qty' => $variance])->save();
                    $add($line, $from, -$sold, null, 'sold', 'sold');
                    $add($line, $from, -$comp, null, 'complimentary', $line->reason ?: 'complimentary_guest');
                    $add($line, $from, $variance, null, 'count_variance', 'count_correction');
                    break;
                default:
                    throw new StockException("Entries of type {$doc->type} can't be posted directly.");
            }
        }
        return $plan;
    }

    /**
     * Prices on purchases and returns are in the supplier's currency (the PO's for goods received).
     * Fix the currency and the official rate on the entry date, so stock is costed in the hotel currency.
     * Everything else (opening stock, issues, counts…) is in the hotel currency.
     */
    private function setCurrency(InvDocument $doc): void
    {
        $rates = app(ExchangeRates::class);
        $home = $rates->home();
        $currency = $home;
        if (in_array($doc->type, ['purchase', 'purchase_return'], true)) {
            $currency = $doc->currency
                ?: ($doc->purchase_order_id ? $doc->purchaseOrder?->currency : null)
                ?: ($doc->supplier_id ? $doc->supplier?->currency : null)
                ?: $home;
        }
        $doc->forceFill(['currency' => strtoupper($currency), 'exchange_rate' => $rates->rate($currency, $home, $doc->doc_date)])->save();
    }

    /** Refuse when any item × location would end below zero (unless allowed). */
    private function assertAvailable(array $plan, User $by): void
    {
        // Ticked explicitly, even for a super admin: going below zero is a data mistake, not an access question.
        if (in_array('inventory_stock.negative', $by->permissions ?? [], true)) {
            return;
        }
        $net = [];
        foreach ($plan as $m) {
            $key = $m['item']->id . ':' . $m['location_id'];
            $net[$key] ??= ['item' => $m['item'], 'location_id' => $m['location_id'], 'out' => 0.0, 'delta' => 0.0];
            $net[$key]['delta'] += $m['qty'];
            if ($m['qty'] < 0) {
                $net[$key]['out'] -= $m['qty'];
            }
        }

        $problems = [];
        $locations = InvLocation::whereIn('id', array_column($net, 'location_id'))->get()->keyBy('id');
        $limit = \App\Support\DepartmentLimit::for($by);
        foreach ($net as $n) {
            $loc = $locations[$n['location_id']];
            if ($loc->allows_negative || $n['delta'] >= 0) {
                continue;
            }
            $have = (float) InvBalance::where('item_id', $n['item']->id)->where('location_id', $loc->id)->lockForUpdate()->value('qty');
            if ($have + $n['delta'] < -0.0005) {
                // Someone limited isn't told what a store or another department holds.
                $problems[] = $limit->has($loc->id)
                    ? "{$n['item']->name} at {$loc->name}: {$n['item']->formatQty($have)} available, {$n['item']->formatQty($n['out'])} requested"
                    : "{$n['item']->name} at {$loc->name}: there isn't enough for the {$n['item']->formatQty($n['out'])} requested";
            }
        }
        if ($problems) {
            throw StockException::shortages($problems);
        }
    }

    private function apply(InvDocument $doc, array $plan): void
    {
        $lineCost = [];
        foreach ($plan as $m) {
            /** @var InvItem $item */
            $item = InvItem::whereKey($m['item']->id)->lockForUpdate()->first();
            $balance = InvBalance::firstOrCreate(['item_id' => $item->id, 'location_id' => $m['location_id']], ['qty' => 0, 'value' => 0]);
            $balance = InvBalance::whereKey($balance->id)->lockForUpdate()->first();

            $qty = (float) $m['qty'];
            $cost = $m['cost'] ?? (float) $item->avg_cost;
            $value = round($qty * $cost, 2);

            // weighted average over the item's whole stock
            $total = (float) InvBalance::where('item_id', $item->id)->sum('qty');
            $newTotal = $total + $qty;
            if ($qty > 0 && $total <= 0) {
                $avg = $cost;
            } elseif ($newTotal > 0.0005) {
                $avg = ($total * $item->avg_cost + $qty * $cost) / $newTotal;
            } else {
                $avg = $item->avg_cost;
            }
            $item->forceFill(['avg_cost' => round(max(0, $avg), 6)]);
            if (in_array($m['kind'], ['purchase'], true)) {
                $item->last_cost = round($cost, 6);
            }
            $item->save();

            $balance->update(['qty' => round($balance->qty + $qty, 3), 'value' => round($balance->value + $value, 2)]);

            InvMovement::create([
                'item_id' => $item->id, 'location_id' => $m['location_id'], 'document_id' => $doc->id,
                'document_line_id' => $m['line_id'], 'kind' => $m['kind'], 'reason' => $m['reason'],
                'qty' => $qty, 'unit_cost' => round($cost, 6), 'value' => $value,
                'balance_after' => $balance->qty, 'moved_on' => $doc->doc_date ?? now(),
            ]);

            if ($m['line_id'] && !isset($lineCost[$m['line_id']])) {
                $lineCost[$m['line_id']] = $cost;
            }
        }

        foreach ($doc->lines()->get() as $line) {
            if (isset($lineCost[$line->id])) {
                $line->forceFill(['unit_cost' => round($lineCost[$line->id], 6), 'amount' => round($line->qty * $lineCost[$line->id], 2)])->save();
            }
        }
    }

    /**
     * Value shown for the entry: stock brought in (purchase, opening), stock moved or written off
     * (issue, wastage…), or the net variance (count, bar sheet).
     */
    private function totalValue(InvDocument $doc): float
    {
        $moves = $doc->movements()->get();
        return round(match ($doc->type) {
            'purchase', 'opening' => $moves->sum('value'),
            'issue', 'transfer' => $moves->where('qty', '>', 0)->sum('value'),
            'count', 'bar_sheet' => $moves->where('kind', 'count_variance')->sum('value'),
            default => -$moves->sum('value'),
        }, 2);
    }
}
