<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When the client first got in touch (a call, a visit, a trade-show chat), which is not the same as when the lead was entered
 * (`created_at`): staff often record a lead the day after the first call. Existing leads start with their creation time.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->dateTime('first_contact_at')->nullable()->after('source');
        });

        DB::table('leads')->whereNull('first_contact_at')->update(['first_contact_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('leads', fn (Blueprint $t) => $t->dropColumn('first_contact_at'));
    }
};
