<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->boolean('price_includes_vat')->default(false)->after('price_per_night');
        });
        // Snapshot on the enquiry line, so changing the room flag later doesn't silently re-price old quotes.
        Schema::table('lead_items', function (Blueprint $table) {
            $table->boolean('price_includes_vat')->default(false)->after('unit_price');
        });
        // Label printed on the proforma ("VAT" by default), kept per invoice.
        Schema::table('proformas', function (Blueprint $table) {
            $table->string('tax_label', 40)->nullable()->after('tax_rate');
        });
    }

    public function down(): void
    {
        Schema::table('rooms', fn (Blueprint $t) => $t->dropColumn('price_includes_vat'));
        Schema::table('lead_items', fn (Blueprint $t) => $t->dropColumn('price_includes_vat'));
        Schema::table('proformas', fn (Blueprint $t) => $t->dropColumn('tax_label'));
    }
};
