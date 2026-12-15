<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daily-sheet stays can be billed on a company's collated invoice (the same invoice the Invoices menu collates for
 * website bookings): `invoice_stay` links them, with the amount each stay had when the invoice was issued.
 * A sheet payment can be recorded against such an invoice (`cs_payments.invoice_id`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_stay', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('invoice_id')->index();
            $t->unsignedBigInteger('stay_id')->index();
            $t->decimal('amount', 14, 2)->default(0);
            $t->timestamps();
            $t->unique(['invoice_id', 'stay_id']);
        });
        Schema::table('cs_payments', function (Blueprint $t) {
            $t->unsignedBigInteger('invoice_id')->nullable()->after('company_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('cs_payments', fn (Blueprint $t) => $t->dropColumn('invoice_id'));
        Schema::dropIfExists('invoice_stay');
    }
};
