<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Client Sheet payments get the same method details and private proof as booking payments (BookingPayment). */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('cs_payments', function (Blueprint $t) {
            $t->string('method', 30)->change();
            $t->string('bank_name', 160)->nullable()->after('reference');
            $t->string('account_holder', 160)->nullable()->after('bank_name');
            $t->json('details')->nullable()->after('account_holder');
            $t->string('proof_public_id', 255)->nullable();
            $t->string('proof_resource_type', 20)->nullable();
            $t->string('proof_format', 20)->nullable();
            $t->string('proof_name', 255)->nullable();
            $t->unsignedInteger('proof_bytes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cs_payments', function (Blueprint $t) {
            $t->dropColumn(['bank_name', 'account_holder', 'details', 'proof_public_id', 'proof_resource_type', 'proof_format', 'proof_name', 'proof_bytes']);
        });
    }
};
