<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who confirmed, when issuing an invoice for a tax-exempt multi-person booking, that payment is made through company billing. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->foreignId('exempt_consent_by')->nullable()->after('tax_exempt')->constrained('users')->nullOnDelete();
            $t->timestamp('exempt_consent_at')->nullable()->after('exempt_consent_by');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropConstrainedForeignId('exempt_consent_by');
            $t->dropColumn('exempt_consent_at');
        });
    }
};
