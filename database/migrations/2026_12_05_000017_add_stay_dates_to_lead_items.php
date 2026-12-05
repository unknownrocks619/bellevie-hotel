<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A room line can have its own stay; blank means the lead's check-in / check-out. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_items', function (Blueprint $table) {
            $table->date('check_in')->nullable()->after('description');
            $table->date('check_out')->nullable()->after('check_in');
        });
    }

    public function down(): void
    {
        Schema::table('lead_items', fn (Blueprint $table) => $table->dropColumn(['check_in', 'check_out']));
    }
};
