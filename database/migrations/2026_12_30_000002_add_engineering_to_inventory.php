<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inventory's side of Engineering: items that keep a record per piece, the make / model / warranty of a purchase order line,
 * and the Engineering location goods are stocked in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inv_items', function (Blueprint $t) {
            $t->boolean('keeps_record')->default(false)->after('is_key_item');
        });
        Schema::table('inv_purchase_order_lines', function (Blueprint $t) {
            $t->string('eng_make', 120)->nullable();
            $t->string('eng_model', 120)->nullable();
            $t->unsignedSmallInteger('eng_warranty_months')->nullable();
        });

        if (DB::table('inv_locations')->where('type', 'engineering')->exists()) {
            return;
        }
        // one the hotel had already named "Engineering" (there was no such type to give it) is that location, not a second one
        if (DB::table('inv_locations')->where('name', 'Engineering')->update(['type' => 'engineering', 'updated_at' => now()])) {
            return;
        }
        DB::table('inv_locations')->insert([
            'name' => 'Engineering', 'type' => 'engineering', 'allows_negative' => false, 'is_default_store' => false, 'is_active' => true,
            'sort_order' => (int) DB::table('inv_locations')->max('sort_order') + 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // the location stays: stock entries may name it
        Schema::table('inv_items', fn (Blueprint $t) => $t->dropColumn('keeps_record'));
        Schema::table('inv_purchase_order_lines', fn (Blueprint $t) => $t->dropColumn(['eng_make', 'eng_model', 'eng_warranty_months']));
    }
};
