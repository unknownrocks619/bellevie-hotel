<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase A of the client lifecycle: a lead knows which company it is for, and a company has a financial status.
 *
 *  - leads.company_id: nullable link to companies. `leads.organization` stays as the text it always was.
 *  - Existing leads are linked when their organization text is exactly one company's name or legal name
 *    (case and surrounding spaces ignored). Anything else, or anything that matches two companies, is left unlinked.
 *  - companies.financial_status: ok (Up to date) / delay (Minor delay) / hold (Dispute / credit hold). Staff set it.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->unsignedBigInteger('company_id')->nullable()->after('organization_type');
            $t->index('company_id');
            $t->foreign('company_id')->references('id')->on('companies')->nullOnDelete();
        });

        Schema::table('companies', function (Blueprint $t) {
            $t->string('financial_status', 20)->default('ok')->after('is_active');
        });

        // Backfill: company name / legal name (not deleted) -> company ids.
        $byName = [];
        foreach (DB::table('companies')->whereNull('deleted_at')->get(['id', 'name', 'legal_name']) as $c) {
            foreach ([$c->name, $c->legal_name] as $n) {
                $key = mb_strtolower(trim((string) $n));
                if ($key !== '') {
                    $byName[$key][$c->id] = true;
                }
            }
        }

        DB::table('leads')->whereNull('company_id')->whereNotNull('organization')->orderBy('id')->chunkById(500, function ($leads) use ($byName) {
            foreach ($leads as $lead) {
                $ids = array_keys($byName[mb_strtolower(trim((string) $lead->organization))] ?? []);
                if (count($ids) === 1) {
                    DB::table('leads')->where('id', $lead->id)->update(['company_id' => $ids[0]]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->dropForeign(['company_id']);
            $t->dropIndex(['company_id']);
            $t->dropColumn('company_id');
        });
        Schema::table('companies', fn (Blueprint $t) => $t->dropColumn('financial_status'));
    }
};
