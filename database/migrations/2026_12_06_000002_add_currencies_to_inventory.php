<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Buying in the supplier's currency.
 * - exchange_rates: official daily rates, in Congolese francs (CDF) per 1 unit, as published by the
 *   Banque Centrale du Congo (source "bcc") or typed in by hand (source "manual").
 * - Suppliers have a currency (null = the hotel currency). Purchase orders, goods received and direct
 *   purchases keep the currency and the rate used to turn it into the hotel currency.
 *   Stock, movements and reports stay in the hotel currency.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $t) {
            $t->id();
            $t->date('rate_date');
            $t->char('currency', 3);
            $t->decimal('cdf_per_unit', 18, 6); // mid rate
            $t->decimal('buy', 18, 6)->nullable();
            $t->decimal('sell', 18, 6)->nullable();
            $t->string('source', 20)->default('bcc'); // bcc | manual
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['rate_date', 'currency']);
            $t->index(['currency', 'rate_date']);
        });

        Schema::table('inv_suppliers', function (Blueprint $t) {
            $t->char('currency', 3)->nullable()->after('pan_number');
        });
        Schema::table('inv_purchase_orders', function (Blueprint $t) {
            $t->char('currency', 3)->nullable()->after('location_id');
            $t->decimal('exchange_rate', 18, 8)->nullable()->after('currency'); // hotel currency per 1 unit, on the order date (estimate)
        });
        Schema::table('inv_documents', function (Blueprint $t) {
            $t->char('currency', 3)->nullable()->after('purchase_order_id');
            $t->decimal('exchange_rate', 18, 8)->nullable()->after('currency'); // hotel currency per 1 unit, on the entry date
        });
    }

    public function down(): void
    {
        Schema::table('inv_documents', fn (Blueprint $t) => $t->dropColumn(['currency', 'exchange_rate']));
        Schema::table('inv_purchase_orders', fn (Blueprint $t) => $t->dropColumn(['currency', 'exchange_rate']));
        Schema::table('inv_suppliers', fn (Blueprint $t) => $t->dropColumn('currency'));
        Schema::dropIfExists('exchange_rates');
    }
};
