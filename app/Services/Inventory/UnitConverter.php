<?php

namespace App\Services\Inventory;

use App\Models\InvDocument;
use App\Models\InvDocumentLine;
use App\Models\InvItem;
use App\Models\InvItemLocation;
use App\Models\InvPurchaseOrder;
use App\Models\InvPurchaseOrderLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes the base unit of an item that already has stock: g ↔ kg and ml ↔ l. Every stored quantity and per-unit
 * cost is restated, so what was bought, what is in stock and what it is worth stay the same. This is the one place
 * allowed to rewrite posted stock records (super admin only); values in money are never touched.
 */
class UnitConverter
{
    /** from => [to => how many "from" units make one "to" unit] */
    public const SCALES = ['g' => ['kg' => 1000.0], 'kg' => ['g' => 0.001], 'ml' => ['l' => 1000.0], 'l' => ['ml' => 0.001]];

    /** Names that only repeat a unit: dropped when the item moves to another one. */
    private const PLAIN_NAMES = [
        'g' => ['g', 'gm', 'gram', 'grams'], 'kg' => ['kg', 'kgs', 'kilo', 'kilogram'],
        'ml' => ['ml', 'millilitre'], 'l' => ['l', 'ltr', 'litre', 'liter'],
    ];

    private const LINE_QTY = ['qty', 'rejected_qty', 'system_qty', 'counted_qty', 'variance_qty', 'comp_qty'];

    public static function scale(InvItem $item, string $to): ?float
    {
        return $item->is_liquor ? null : (self::SCALES[$item->base_unit][$to] ?? null);
    }

    /** Must be called inside a transaction. */
    public function convert(InvItem $item, string $to): void
    {
        $f = self::scale($item, $to);
        $from = $item->base_unit;
        $stop = fn (string $why) => throw ValidationException::withMessages(['base_unit' => "{$item->name} can't be changed from {$from} to {$to}: {$why}"]);
        if (!$f) {
            $stop('there is no conversion between these units.');
        }

        // Unfinished paperwork is priced and counted in the old unit: it has to be posted or removed first.
        $open = InvDocument::whereIn('status', ['draft', 'pending_approval'])
            ->whereIn('id', InvDocumentLine::where('item_id', $item->id)->select('document_id'))->value('number')
            ?? InvPurchaseOrder::whereIn('status', ['draft', 'pending_approval', 'ordered', 'partial'])
                ->whereIn('id', InvPurchaseOrderLine::where('item_id', $item->id)->select('purchase_order_id'))->value('number');
        if ($open) {
            $stop("{$open} is still open. Finish or delete it first.");
        }

        // Going to the bigger unit, quantities keep 3 decimals: refuse rather than round anything away.
        if ($f > 1) {
            $fraction = fn (string $table, array $columns) => DB::table($table)->where('item_id', $item->id)
                ->where(function ($q) use ($columns) {
                    foreach ($columns as $c) {
                        $q->orWhereRaw("MOD({$c}, 1) <> 0");
                    }
                })->exists();
            if ($fraction('inv_movements', ['qty', 'balance_after']) || $fraction('inv_balances', ['qty'])
                || $fraction('inv_document_lines', self::LINE_QTY) || $fraction('inv_purchase_order_lines', ['qty', 'received_qty', 'rejected_qty', 'unit_factor'])
                || $fraction('inv_document_lines', ['unit_factor'])) {
                $stop("some quantities are smaller than 1 {$from} and would be rounded.");
            }
        }

        $n = sprintf('%.3F', $f); // our own constant, safe to inline
        $per = fn (string $c) => DB::raw("{$c} / {$n}");
        $price = fn (string $c) => DB::raw("{$c} * {$n}");

        DB::table('inv_movements')->where('item_id', $item->id)
            ->update(['qty' => $per('qty'), 'balance_after' => $per('balance_after'), 'unit_cost' => $price('unit_cost')]);
        DB::table('inv_balances')->where('item_id', $item->id)->update(['qty' => $per('qty')]);
        // unit_factor moves with qty, so what was typed on an entry (and its price per that unit) reads as before.
        DB::table('inv_document_lines')->where('item_id', $item->id)->update(
            collect([...self::LINE_QTY, 'unit_factor'])->mapWithKeys(fn ($c) => [$c => $per($c)])->all() + ['unit_cost' => $price('unit_cost')]);
        DB::table('inv_purchase_order_lines')->where('item_id', $item->id)->update(
            collect(['qty', 'received_qty', 'rejected_qty', 'unit_factor'])->mapWithKeys(fn ($c) => [$c => $per($c)])->all());

        $changes = ['base_unit' => $to, 'avg_cost' => round($item->avg_cost * $f, 6), 'last_cost' => round($item->last_cost * $f, 6)];
        foreach (['purchase', 'count'] as $u) {
            $factor = (float) ($item->{"{$u}_unit_factor"} ?: 1);
            $name = (string) $item->{"{$u}_unit_name"};
            $plain = $name === '' || in_array(mb_strtolower(trim($name)), self::PLAIN_NAMES[$from], true);
            // A unit that was just the base unit becomes the new base unit; a real pack keeps its size.
            $collapses = ($factor == 1.0 && $plain) || round($factor / $f, 3) <= 0;
            $changes["{$u}_unit_factor"] = $collapses ? 1 : round($factor / $f, 3);
            if ($collapses && $name !== '') {
                $changes["{$u}_unit_name"] = $to;
            }
            // Reorder and par levels are kept in count units: restate them when the count unit itself changes.
            if ($u === 'count' && $collapses) {
                $changes['reorder_level'] = round($item->reorder_level * $factor / $f, 3);
                $changes['par_level'] = round($item->par_level * $factor / $f, 3);
                foreach (InvItemLocation::where('item_id', $item->id)->get() as $level) {
                    $level->update([
                        'reorder_level' => $level->reorder_level === null ? null : round($level->reorder_level * $factor / $f, 3),
                        'par_level' => $level->par_level === null ? null : round($level->par_level * $factor / $f, 3),
                    ]);
                }
            }
        }
        $item->forceFill($changes)->save();
    }
}
