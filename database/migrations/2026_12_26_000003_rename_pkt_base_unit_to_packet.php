<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The "pkt" base unit is called "packet". */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('inv_items', fn (Blueprint $t) => $t->string('base_unit', 10)->default('pcs')->change());

        DB::table('inv_items')->where('base_unit', 'pkt')->update(['base_unit' => 'packet']);
        // Entry and order lines typed in the base unit keep its name.
        foreach (['inv_document_lines', 'inv_purchase_order_lines'] as $table) {
            DB::table($table)->where('unit', 'base')->where('unit_name', 'pkt')->update(['unit_name' => 'packet']);
        }
    }

    public function down(): void
    {
        DB::table('inv_items')->where('base_unit', 'packet')->update(['base_unit' => 'pkt']);
    }
};
