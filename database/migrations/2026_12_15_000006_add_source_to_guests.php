<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where a guest in the CRM came from: `frontend` (the public website booking form), `google_sheet` (created by the Daily Sheet
 * sync) or `staff` (added by a staff member: admin booking, a confirmed lead…). Guests from the sheet have only a name, so the
 * email is optional now (the unique index stays; several NULLs are allowed).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('guests', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('source', 20)->default('staff')->after('phone')->index();
        });

        // Existing guests: the website if their first booking came from the website form, else staff.
        DB::statement("UPDATE guests SET source = 'frontend' WHERE id IN (
            SELECT b.guest_id FROM bookings b
            WHERE b.source = 'website' AND b.guest_id IS NOT NULL
              AND b.id = (SELECT MIN(b2.id) FROM bookings b2 WHERE b2.guest_id = b.guest_id)
        )");
    }

    public function down(): void
    {
        Schema::table('guests', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropColumn('source');
        });
    }
};
