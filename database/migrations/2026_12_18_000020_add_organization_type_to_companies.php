<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A company has an organization type (the same list a lead has: Government / Ministry, NGO, Bank, Embassy …).
 * A lead linked to a company copies it when the link is made, so later changes to the company never rewrite the lead.
 *
 * Existing companies start empty, except where the leads already linked to the company all say the same type: that one is
 * taken over (a company whose leads disagree stays empty for staff to set).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            $t->string('organization_type', 30)->nullable()->after('legal_name');
        });

        $byCompany = DB::table('leads')
            ->whereNotNull('company_id')->whereNotNull('organization_type')->where('organization_type', '<>', '')
            ->distinct()->get(['company_id', 'organization_type'])
            ->groupBy('company_id');

        foreach ($byCompany as $companyId => $rows) {
            if ($rows->count() === 1) {
                DB::table('companies')->where('id', $companyId)->whereNull('organization_type')->update(['organization_type' => $rows->first()->organization_type]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('companies', fn (Blueprint $t) => $t->dropColumn('organization_type'));
    }
};
