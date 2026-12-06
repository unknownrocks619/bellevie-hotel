<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Costs per base unit (gram, ml, piece) need more than 4 decimals: rice at 116 a 25 kg bag is
 * 0.00464 per gram, and 4 decimals stored 0.0046 (1% low). Per-base costs now keep 6 decimals.
 */
return new class extends Migration
{
    private const COLUMNS = [
        ['inv_items', 'avg_cost', 'NOT NULL DEFAULT 0'], ['inv_items', 'last_cost', 'NOT NULL DEFAULT 0'],
        ['inv_document_lines', 'unit_cost', 'NOT NULL DEFAULT 0'], ['inv_movements', 'unit_cost', 'NOT NULL'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as [$table, $column, $rest]) {
            DB::statement("ALTER TABLE `$table` MODIFY `$column` DECIMAL(18,6) $rest");
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as [$table, $column, $rest]) {
            DB::statement("ALTER TABLE `$table` MODIFY `$column` DECIMAL(14,4) $rest");
        }
    }
};
