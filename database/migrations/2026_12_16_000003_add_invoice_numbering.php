<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Settings → Invoices (App\Support\InvoiceNumbering): every invoice keeps the year and the count behind its number, and a
 * number is unique within its year (without the year in it, INV-0001 comes back each year).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_counters', function (Blueprint $t) {
            $t->unsignedTinyInteger('id')->primary();   // one row: locked while a number is handed out
        });
        DB::table('invoice_counters')->insert(['id' => 1]);

        Schema::table('invoices', function (Blueprint $t) {
            $t->unsignedSmallInteger('number_year')->nullable()->after('number');
            $t->unsignedInteger('number_seq')->nullable()->after('number_year');
        });

        // the numbers issued so far are INV-YYYY-0001
        DB::table('invoices')->whereNotNull('number')->orderBy('id')->get(['id', 'number', 'issue_date'])->each(function ($i) {
            $parts = preg_match('/-(\d{4})-(\d+)$/', $i->number, $m) ? [(int) $m[1], (int) $m[2]] : [(int) substr((string) $i->issue_date, 0, 4), null];
            DB::table('invoices')->where('id', $i->id)->update(['number_year' => $parts[0], 'number_seq' => $parts[1]]);
        });

        Schema::table('invoices', function (Blueprint $t) {
            $t->unique(['number_year', 'number'], 'invoices_year_number_unique');
            $t->unique(['number_year', 'number_seq'], 'invoices_year_seq_unique');
            $t->dropUnique('invoices_number_unique');
            $t->index('number');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->unique('number', 'invoices_number_unique');   // fails if numbers already repeat across years
            $t->dropIndex(['number']);
            $t->dropUnique('invoices_year_number_unique');
            $t->dropUnique('invoices_year_seq_unique');
            $t->dropColumn(['number_year', 'number_seq']);
        });
        Schema::dropIfExists('invoice_counters');
    }
};
