<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A document added to a lead from the library is a copy of the original ("master"): its own status, signing links,
 * signature and completion. follows_master = it still uses the master's file and boxes (false once its own version was
 * uploaded or its boxes changed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $t) {
            $t->foreignId('master_id')->nullable()->after('lead_id')->constrained('documents')->nullOnDelete();
            $t->boolean('follows_master')->default(true)->after('master_id');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $t) {
            $t->dropConstrainedForeignId('master_id');
            $t->dropColumn('follows_master');
        });
    }
};
