<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A refund is a handover of money, so the hotel keeps who received it and a signature: the name of the person who took the money, and the
 * signature drawn on the screen (a PNG data URL; it is small). A refund may instead carry the signed paper receipt as its proof.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('cs_refunds', function (Blueprint $t) {
            $t->string('received_by', 120)->nullable()->after('reason');
            $t->mediumText('signature')->nullable()->after('received_by');
        });
    }

    public function down(): void
    {
        Schema::table('cs_refunds', function (Blueprint $t) {
            $t->dropColumn(['received_by', 'signature']);
        });
    }
};
