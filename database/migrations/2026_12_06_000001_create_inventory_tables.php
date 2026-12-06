<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inventory module: master data, purchase orders, stock documents, the movement ledger
 * and cached balances. Quantities are in the item's base unit (g, ml, pcs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inv_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('group', 20)->default('food'); // food | liquor | beverage | minibar | housekeeping | other
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('inv_locations', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('type', 20)->default('store'); // store | kitchen | bar | banquet | minibar | housekeeping
            $t->boolean('allows_negative')->default(false);
            $t->boolean('is_default_store')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });

        Schema::create('inv_suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('contact_person')->nullable();
            $t->string('phone', 50)->nullable();
            $t->string('email')->nullable();
            $t->string('pan_number', 50)->nullable();
            $t->string('address')->nullable();
            $t->text('notes')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('inv_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->constrained('inv_categories');
            $t->string('name');
            $t->string('sku', 60)->nullable()->unique();
            $t->string('base_unit', 5)->default('pcs'); // g | ml | pcs
            $t->string('purchase_unit_name', 60)->nullable();
            $t->decimal('purchase_unit_factor', 14, 3)->default(1);
            $t->string('count_unit_name', 60)->nullable();
            $t->decimal('count_unit_factor', 14, 3)->default(1);
            $t->boolean('is_liquor')->default(false);
            $t->decimal('bottle_ml', 10, 2)->nullable();
            $t->decimal('peg_small_ml', 8, 2)->nullable();
            $t->decimal('peg_large_ml', 8, 2)->nullable();
            $t->decimal('spillage_pct', 5, 2)->default(0);
            $t->decimal('bottle_empty_g', 10, 2)->nullable();
            $t->decimal('bottle_full_g', 10, 2)->nullable();
            $t->decimal('sale_price_small', 12, 2)->nullable();
            $t->decimal('sale_price_large', 12, 2)->nullable();
            $t->decimal('reorder_level', 14, 3)->default(0); // in count units
            $t->decimal('par_level', 14, 3)->default(0);     // in count units
            $t->boolean('is_key_item')->default(false);
            $t->decimal('avg_cost', 14, 4)->default(0);       // per base unit
            $t->decimal('last_cost', 14, 4)->default(0);      // per base unit
            $t->foreignId('default_supplier_id')->nullable()->constrained('inv_suppliers')->nullOnDelete();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('inv_item_locations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained('inv_items')->cascadeOnDelete();
            $t->foreignId('location_id')->constrained('inv_locations')->cascadeOnDelete();
            $t->decimal('reorder_level', 14, 3)->nullable(); // count units
            $t->decimal('par_level', 14, 3)->nullable();
            $t->string('bin', 80)->nullable();
            $t->unique(['item_id', 'location_id']);
            $t->timestamps();
        });

        Schema::create('inv_purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->string('number', 30)->unique();
            $t->foreignId('supplier_id')->constrained('inv_suppliers');
            $t->foreignId('location_id')->constrained('inv_locations');
            $t->string('status', 20)->default('draft');
            $t->date('order_date');
            $t->date('expected_date')->nullable();
            $t->text('notes')->nullable();
            $t->decimal('total', 12, 2)->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->text('rejected_note')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->text('closed_note')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
            $t->index('status');
        });

        Schema::create('inv_purchase_order_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained('inv_purchase_orders')->cascadeOnDelete();
            $t->foreignId('item_id')->constrained('inv_items');
            $t->decimal('qty_entered', 14, 3);
            $t->string('unit', 10)->default('purchase'); // base | count | purchase
            $t->string('unit_name', 60)->nullable();
            $t->decimal('unit_factor', 14, 3)->default(1);
            $t->decimal('qty', 14, 3);                    // base units ordered
            $t->decimal('unit_price', 14, 4)->default(0); // per entered unit
            $t->decimal('amount', 12, 2)->default(0);
            $t->decimal('received_qty', 14, 3)->default(0); // base
            $t->decimal('rejected_qty', 14, 3)->default(0); // base
            $t->timestamps();
        });

        Schema::create('inv_documents', function (Blueprint $t) {
            $t->id();
            $t->string('type', 20);
            $t->string('number', 30)->unique();
            $t->string('status', 20)->default('draft'); // draft | pending_approval | posted | reversed
            $t->date('doc_date');
            $t->foreignId('from_location_id')->nullable()->constrained('inv_locations');
            $t->foreignId('to_location_id')->nullable()->constrained('inv_locations');
            $t->foreignId('supplier_id')->nullable()->constrained('inv_suppliers');
            $t->foreignId('purchase_order_id')->nullable()->constrained('inv_purchase_orders');
            $t->string('bill_number', 60)->nullable();
            $t->decimal('bill_amount', 12, 2)->nullable();
            $t->string('reason', 40)->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('reverses_id')->nullable()->constrained('inv_documents');
            $t->decimal('total_value', 12, 2)->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('posted_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
            $t->index(['type', 'status']);
            $t->index('doc_date');
        });

        Schema::create('inv_document_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('document_id')->constrained('inv_documents')->cascadeOnDelete();
            $t->foreignId('item_id')->constrained('inv_items');
            $t->foreignId('po_line_id')->nullable()->constrained('inv_purchase_order_lines');
            $t->decimal('qty_entered', 14, 3)->default(0);
            $t->string('unit', 10)->default('base');
            $t->string('unit_name', 60)->nullable();
            $t->decimal('unit_factor', 14, 3)->default(1);
            $t->decimal('qty', 14, 3)->default(0);            // base units moved (positive)
            $t->decimal('rejected_qty', 14, 3)->default(0);   // GRN: refused at the door (base)
            $t->decimal('unit_price', 14, 4)->nullable();     // purchase: per entered unit
            $t->decimal('unit_cost', 14, 4)->default(0);      // per base unit, set on posting
            $t->decimal('amount', 12, 2)->default(0);
            $t->string('reason', 40)->nullable();
            $t->string('note')->nullable();
            $t->date('expiry_date')->nullable();
            $t->unsignedInteger('empties_returned')->nullable();
            // counts and bar sheet
            $t->decimal('system_qty', 14, 3)->nullable();
            $t->decimal('counted_qty', 14, 3)->nullable();
            $t->decimal('variance_qty', 14, 3)->nullable();
            $t->decimal('sold_small', 10, 2)->nullable();
            $t->decimal('sold_large', 10, 2)->nullable();
            $t->decimal('comp_qty', 14, 3)->nullable();
            $t->decimal('full_bottles', 10, 2)->nullable();
            $t->decimal('open_ml', 10, 2)->nullable();
            $t->decimal('open_weight_g', 10, 2)->nullable();
            $t->timestamps();
        });

        Schema::create('inv_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained('inv_items');
            $t->foreignId('location_id')->constrained('inv_locations');
            $t->foreignId('document_id')->constrained('inv_documents');
            $t->foreignId('document_line_id')->nullable()->constrained('inv_document_lines');
            $t->string('kind', 30); // purchase, return, issue_out, issue_in, wastage, complimentary, sold, count_variance, opening, reversal…
            $t->string('reason', 40)->nullable();
            $t->decimal('qty', 14, 3);          // signed, base unit
            $t->decimal('unit_cost', 14, 4);
            $t->decimal('value', 12, 2);        // signed
            $t->decimal('balance_after', 14, 3);
            $t->date('moved_on');
            $t->timestamp('created_at')->nullable();
            $t->index(['item_id', 'location_id', 'moved_on']);
        });

        Schema::create('inv_balances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('item_id')->constrained('inv_items')->cascadeOnDelete();
            $t->foreignId('location_id')->constrained('inv_locations')->cascadeOnDelete();
            $t->decimal('qty', 14, 3)->default(0);
            $t->decimal('value', 12, 2)->default(0);
            $t->unique(['item_id', 'location_id']);
            $t->timestamps();
        });

        Schema::create('inv_outlet_sales', function (Blueprint $t) {
            $t->id();
            $t->date('month')->unique(); // first day of the month
            $t->decimal('food_sales', 12, 2)->default(0);
            $t->decimal('beverage_sales', 12, 2)->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        $now = now();
        DB::table('inv_locations')->insert([
            ['name' => 'Main Store', 'type' => 'store',   'is_default_store' => true,  'allows_negative' => false, 'sort_order' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Kitchen',    'type' => 'kitchen', 'is_default_store' => false, 'allows_negative' => false, 'sort_order' => 2, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Bar',        'type' => 'bar',     'is_default_store' => false, 'allows_negative' => false, 'sort_order' => 3, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Banquet',    'type' => 'banquet', 'is_default_store' => false, 'allows_negative' => true,  'sort_order' => 4, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Minibar',    'type' => 'minibar', 'is_default_store' => false, 'allows_negative' => false, 'sort_order' => 5, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $cats = [
            ['Meat & fish', 'food'], ['Vegetables & fruit', 'food'], ['Dairy', 'food'], ['Dry goods', 'food'], ['Bakery', 'food'],
            ['Liquor', 'liquor'], ['Beer', 'beverage'], ['Wine', 'beverage'], ['Mixers & soft drinks', 'beverage'],
            ['Minibar', 'minibar'], ['Housekeeping', 'housekeeping'],
        ];
        foreach ($cats as $i => [$name, $group]) {
            DB::table('inv_categories')->insert(['name' => $name, 'group' => $group, 'sort_order' => $i + 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        $settings = [
            'inventory_po_approval_limit' => '10000', 'inventory_wastage_approval_value' => '5000',
            'inventory_variance_alert_value' => '2000', 'inventory_price_alert_pct' => '15',
            'inventory_peg_small_ml' => '30', 'inventory_peg_large_ml' => '60', 'inventory_bar_empty_for_full' => '1',
        ];
        foreach ($settings as $key => $value) {
            if (!DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert(['key' => $key, 'value' => $value, 'group' => 'inventory', 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        foreach (['inv_outlet_sales', 'inv_balances', 'inv_movements', 'inv_document_lines', 'inv_documents',
                  'inv_purchase_order_lines', 'inv_purchase_orders', 'inv_item_locations', 'inv_items',
                  'inv_suppliers', 'inv_locations', 'inv_categories'] as $table) {
            Schema::dropIfExists($table);
        }
        DB::table('settings')->where('group', 'inventory')->where('key', 'like', 'inventory_%')->delete();
    }
};
