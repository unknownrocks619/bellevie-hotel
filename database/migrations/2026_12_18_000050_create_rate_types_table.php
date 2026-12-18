<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rate types: the named discounts a proposal is offered at (Public rate, Corporate rate −15%, …). Set in Settings → Leads → Rate types.
 * `suggested_for` lists the organization types (Lead::ORGANIZATION_TYPES keys) a rate type is suggested for on a new proposal.
 * A proforma and a proposal keep a copy of the name and percentage they were made with, so renaming or deleting a type never
 * changes what was offered.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('rate_types', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->decimal('discount_percent', 5, 2)->default(0);
            $t->json('suggested_for')->nullable();
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
        });

        $now = now();
        DB::table('rate_types')->insert([
            ['name' => 'Public rate',        'discount_percent' => 0,  'suggested_for' => json_encode([]),                              'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Corporate rate',     'discount_percent' => 15, 'suggested_for' => json_encode(['corporate', 'bank']),           'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Embassy / NGO rate', 'discount_percent' => 10, 'suggested_for' => json_encode(['embassy', 'diplomatic', 'ngo', 'ingo', 'un_agency']), 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
        ]);

        // A proforma remembers the rate type it was issued at.
        Schema::table('proformas', function (Blueprint $t) {
            $t->foreignId('rate_type_id')->nullable()->after('lead_id')->constrained('rate_types')->nullOnDelete();
            $t->string('rate_type_name', 120)->nullable()->after('rate_type_id');
            $t->decimal('rate_type_percent', 5, 2)->nullable()->after('rate_type_name');
        });
    }

    public function down(): void
    {
        Schema::table('proformas', function (Blueprint $t) {
            $t->dropConstrainedForeignId('rate_type_id');
            $t->dropColumn(['rate_type_name', 'rate_type_percent']);
        });
        Schema::dropIfExists('rate_types');
    }
};
