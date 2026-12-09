<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tax exemption belongs to companies, not people: a company can be marked exempt once its legal details and an
 * exemption certificate (a Document filed against the company) are on record. Bookings billed to it can then be
 * marked exempt (bookings.tax_exempt; tax_amount_prev keeps the tax that was removed so switching back restores it).
 * Leads that are exempt need the organization's tax number (leads.tax_number).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->boolean('tax_exempt')->default(false)->after('tax_number');
        });
        Schema::table('documents', function (Blueprint $t) {
            $t->foreignId('company_id')->nullable()->after('lead_id')->constrained('companies')->nullOnDelete();
        });
        Schema::table('bookings', function (Blueprint $t) {
            $t->boolean('tax_exempt')->default(false)->after('tax_amount');
            $t->decimal('tax_amount_prev', 12, 2)->nullable()->after('tax_exempt');
        });
        Schema::table('leads', function (Blueprint $t) {
            $t->string('tax_number', 60)->nullable()->after('tax_exempt');
        });
    }

    public function down(): void
    {
        Schema::table('leads', fn (Blueprint $t) => $t->dropColumn('tax_number'));
        Schema::table('bookings', fn (Blueprint $t) => $t->dropColumn(['tax_exempt', 'tax_amount_prev']));
        Schema::table('documents', fn (Blueprint $t) => $t->dropConstrainedForeignId('company_id'));
        Schema::table('companies', fn (Blueprint $t) => $t->dropColumn('tax_exempt'));
    }
};
