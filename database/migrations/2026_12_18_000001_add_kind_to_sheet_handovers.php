<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daily Sheet → Hand over now has two lists: Restaurant (the guests, as before) and Housekeeping (a status for every room). Every print says
 * which one it was (`kind`, existing rows are Restaurant) and for which Daily Sheet day (`for_date`; empty on the old rows, their print date is
 * the day).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cs_handovers', function (Blueprint $t) {
            $t->string('kind', 20)->default('restaurant')->after('user_name');   // restaurant | housekeeping
            $t->date('for_date')->nullable()->after('everything');                // the Daily Sheet day the list was made for
        });
    }

    public function down(): void
    {
        Schema::table('cs_handovers', function (Blueprint $t) {
            $t->dropColumn(['kind', 'for_date']);
        });
    }
};
