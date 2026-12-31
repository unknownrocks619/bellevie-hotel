<?php

namespace App\Services\Inventory;

use App\Models\InvDocument;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Two records of one supplier become one: orders, entries and items move to the kept one. */
class SupplierMerge
{
    /** @return array{orders:int, entries:int, items:int} */
    public function merge(InvSupplier $from, InvSupplier $into): array
    {
        $stop = fn (string $why) => throw ValidationException::withMessages(['merge' => $why]);
        if ($from->is($into)) {
            $stop('Choose two different suppliers.');
        }
        if ($from->merged_into_id || $into->merged_into_id) {
            $stop('One of these suppliers was already merged.');
        }
        $home = app(ExchangeRates::class)->home();
        if (strtoupper($from->currency ?: $home) !== strtoupper($into->currency ?: $home)) {
            // Unfinished paperwork would be re-priced in the other currency.
            $open = InvDocument::where('supplier_id', $from->id)->whereIn('status', ['draft', 'pending_approval'])->value('number')
                ?? InvPurchaseOrder::where('supplier_id', $from->id)->whereIn('status', ['draft', ...InvPurchaseOrder::OPEN])->value('number');
            if ($open) {
                $stop("{$from->name} and {$into->name} pay in different currencies, and {$open} is still open. Finish or delete it first.");
            }
        }

        return DB::transaction(function () use ($from, $into) {
            // Query updates on purpose: posted entries are locked in the model, and only the supplier they name changes.
            $moved = [
                'orders' => DB::table('inv_purchase_orders')->where('supplier_id', $from->id)->update(['supplier_id' => $into->id]),
                'entries' => DB::table('inv_documents')->where('supplier_id', $from->id)->update(['supplier_id' => $into->id]),
                'items' => DB::table('inv_items')->where('default_supplier_id', $from->id)->update(['default_supplier_id' => $into->id]),
            ];
            DB::table('eng_assets')->where('supplier_id', $from->id)->update(['supplier_id' => $into->id]);   // machines and parts bought from it
            // Details the kept one is missing are taken over.
            foreach (['contact_person', 'phone', 'email', 'pan_number', 'address', 'notes'] as $field) {
                if (!$into->{$field} && $from->{$field}) {
                    $into->{$field} = $from->{$field};
                }
            }
            $into->is_active = $into->is_active || $from->is_active;
            $into->save();
            InvSupplier::where('merged_into_id', $from->id)->update(['merged_into_id' => $into->id]);
            $from->forceFill(['merged_into_id' => $into->id, 'is_active' => false])->save();

            return $moved;
        });
    }
}
