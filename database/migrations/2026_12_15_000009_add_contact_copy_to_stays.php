<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A stay keeps its own copy of the guest's contact details. Editing them on the stay never changes the guest list, and the guest list
 * never changes the stay: details are copied once, when a guest is created for the stay or an existing guest is chosen.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('cs_stays', function (Blueprint $table) {
            $table->string('guest_email', 255)->nullable()->after('guest_name');
            $table->string('guest_phone', 40)->nullable()->after('guest_email');
            $table->string('special_requests', 500)->nullable()->after('guest_phone');
        });

        // stays already linked to a guest start with that guest's details
        DB::table('cs_stays')->whereNotNull('guest_id')->orderBy('id')->each(function ($s) {
            if ($g = DB::table('guests')->where('id', $s->guest_id)->first(['email', 'phone', 'special_requests'])) {
                DB::table('cs_stays')->where('id', $s->id)->update([
                    'guest_email' => $g->email, 'guest_phone' => $g->phone ? mb_substr($g->phone, 0, 40) : null,
                    'special_requests' => $g->special_requests ? mb_substr($g->special_requests, 0, 500) : null,
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('cs_stays', function (Blueprint $table) {
            $table->dropColumn(['guest_email', 'guest_phone', 'special_requests']);
        });
    }
};
