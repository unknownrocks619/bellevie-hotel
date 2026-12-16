<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Late check-out: a guest who checks out after the hotel's check-out time (Settings → check-out time) is still checked out and the room
 * is freed the same way; the stay only remembers when they left and that it was late, and the Rooms status shows LATE CHECKOUT.
 * The flag is stored, so changing the check-out time later does not rewrite old stays.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('cs_stays', function (Blueprint $t) {
            $t->timestamp('checked_out_at')->nullable()->after('checked_out_on'); // the moment the check-out was recorded (null = unknown)
            $t->boolean('late_checkout')->default(false)->after('checked_out_at');
        });

        if (Schema::hasTable('cs_statuses') && !DB::table('cs_statuses')->where('kind', 'room')->where('key', 'latecheckout')->exists()) {
            $now = now();
            DB::table('cs_statuses')->insert(['kind' => 'room', 'key' => 'latecheckout', 'name' => 'LATE CHECKOUT', 'color' => '#C2410C', 'is_default' => 0, 'is_active' => 1, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        DB::table('cs_statuses')->where('kind', 'room')->where('key', 'latecheckout')->delete();
        Schema::table('cs_stays', function (Blueprint $t) {
            $t->dropColumn(['checked_out_at', 'late_checkout']);
        });
    }
};
