<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each person on a booking is checked in and out on their own (or all at once). The booking's status follows them:
 * checked in once anyone is in, checked out only when everyone is out. Existing checked-in / checked-out bookings
 * get their people stamped from the booking (time = last update, or completion for the check-out).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_people', function (Blueprint $t) {
            $t->timestamp('checked_in_at')->nullable()->after('children');
            $t->foreignId('checked_in_by')->nullable()->after('checked_in_at')->constrained('users')->nullOnDelete();
            $t->timestamp('checked_out_at')->nullable()->after('checked_in_by');
            $t->foreignId('checked_out_by')->nullable()->after('checked_out_at')->constrained('users')->nullOnDelete();
        });

        DB::statement("UPDATE booking_people p JOIN bookings b ON b.id = p.booking_id
            SET p.checked_in_at = b.updated_at WHERE b.status IN ('checked_in', 'checked_out')");
        DB::statement("UPDATE booking_people p JOIN bookings b ON b.id = p.booking_id
            SET p.checked_out_at = COALESCE(b.completed_at, b.updated_at) WHERE b.status = 'checked_out'");
    }

    public function down(): void
    {
        Schema::table('booking_people', function (Blueprint $t) {
            $t->dropConstrainedForeignId('checked_in_by');
            $t->dropConstrainedForeignId('checked_out_by');
            $t->dropColumn(['checked_in_at', 'checked_out_at']);
        });
    }
};
