<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Company statement → Print: one row per printed statement (who, when, which company, the filters used, how many stays and the totals) and the
 * statement exactly as it was printed (`snapshot`), so opening an old print shows what was on paper, not today's figures. A reprint of a saved
 * page is a row of its own (`reprint_of` points at the first print, which keeps the snapshot).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cs_statement_prints', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id')->index();            // reference to companies.id, no foreign key: the name below stays if the company is gone
            $t->string('company_name', 190);
            $t->unsignedBigInteger('user_id')->nullable();            // who printed it (users.id, no foreign key: the name below stays when the account is gone)
            $t->string('user_name', 160);
            $t->unsignedBigInteger('reprint_of')->nullable()->index(); // set when the saved page was printed again
            $t->json('filters');                                       // the filters as the page had them (status, q, building, period, from, to, date, sort, dir)
            $t->string('filters_label', 500);                          // the same in words: "Status Unpaid · Building BV2 · As of 19/12/2026"
            $t->date('as_of');                                         // the day the figures are as of (the picked day, or today when none was picked)
            $t->boolean('as_of_picked')->default(false);               // false = "As of" was empty: every guest counted to their own end
            $t->unsignedInteger('stays')->default(0);
            $t->decimal('billed', 12, 2)->default(0);
            $t->decimal('paid', 12, 2)->default(0);
            $t->decimal('due', 12, 2)->default(0);
            $t->json('snapshot')->nullable();                          // the printed page: company details, the lines, the totals (null on a reprint: see reprint_of)
            $t->timestamps();
            $t->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cs_statement_prints');
    }
};
