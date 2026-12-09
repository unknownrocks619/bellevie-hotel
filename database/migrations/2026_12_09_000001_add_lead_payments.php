<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payments can also be recorded on a lead (a won conference / food / services lead that has no booking, paid against
 * its proforma): booking_payments gets a nullable lead_id and booking_id becomes nullable. A payment belongs to a
 * booking or to a lead.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_payments', function (Blueprint $t) {
            $t->dropForeign(['booking_id']);
        });
        DB::statement('ALTER TABLE booking_payments MODIFY booking_id BIGINT UNSIGNED NULL');
        Schema::table('booking_payments', function (Blueprint $t) {
            $t->foreign('booking_id')->references('id')->on('bookings')->cascadeOnDelete();
            $t->foreignId('lead_id')->nullable()->after('booking_id')->constrained('leads')->cascadeOnDelete();
            $t->index('lead_id');
        });

        // Recording a lead's payments follows "Edit leads" for existing staff.
        foreach (DB::table('users')->whereNotNull('permissions')->get(['id', 'permissions']) as $u) {
            $perms = json_decode((string) $u->permissions, true);
            if (is_array($perms) && in_array('leads.edit', $perms, true)) {
                $perms = array_values(array_unique([...$perms, 'leads.payment_record', 'leads.payment_proof']));
                DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode($perms)]);
            }
        }
    }

    public function down(): void
    {
        DB::table('booking_payments')->whereNotNull('lead_id')->delete();
        Schema::table('booking_payments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('lead_id');
            $t->dropForeign(['booking_id']);
        });
        DB::statement('ALTER TABLE booking_payments MODIFY booking_id BIGINT UNSIGNED NOT NULL');
        Schema::table('booking_payments', function (Blueprint $t) {
            $t->foreign('booking_id')->references('id')->on('bookings')->cascadeOnDelete();
        });
    }
};
