<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Discount and tax per purchase order line. A line's `amount` is now after its discount and
 * before tax; `tax_amount` is added on top. The order keeps subtotal (quantity × price),
 * discount_total, tax_total and total (= subtotal − discount + tax, what will be paid).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inv_purchase_order_lines', function (Blueprint $t) {
            $t->decimal('discount_pct', 5, 2)->default(0)->after('unit_price');
            $t->decimal('tax_rate', 5, 2)->default(0)->after('discount_pct');
            $t->decimal('tax_amount', 12, 2)->default(0)->after('amount');
        });
        Schema::table('inv_purchase_orders', function (Blueprint $t) {
            $t->decimal('subtotal', 12, 2)->default(0)->after('notes');
            $t->decimal('discount_total', 12, 2)->default(0)->after('subtotal');
            $t->decimal('tax_total', 12, 2)->default(0)->after('discount_total');
        });
        DB::table('inv_purchase_orders')->update(['subtotal' => DB::raw('total')]);
    }

    public function down(): void
    {
        Schema::table('inv_purchase_orders', fn (Blueprint $t) => $t->dropColumn(['subtotal', 'discount_total', 'tax_total']));
        Schema::table('inv_purchase_order_lines', fn (Blueprint $t) => $t->dropColumn(['discount_pct', 'tax_rate', 'tax_amount']));
    }
};
