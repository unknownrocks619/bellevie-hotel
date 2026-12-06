<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a purchase order's prices already include VAT. Set from the setting
 * inventory_prices_include_vat when the order is created (and changeable on the order),
 * so changing the setting later never changes the meaning of existing orders.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inv_purchase_orders', function (Blueprint $t) {
            $t->boolean('prices_include_tax')->default(false)->after('exchange_rate');
        });
    }

    public function down(): void
    {
        Schema::table('inv_purchase_orders', fn (Blueprint $t) => $t->dropColumn('prices_include_tax'));
    }
};
