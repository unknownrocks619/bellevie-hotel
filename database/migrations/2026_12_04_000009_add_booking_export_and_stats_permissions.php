<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bookings get two separate permissions: "bookings.export" (Export CSV) and "bookings.stats" (figures at the top
 * of the list). Staff who could already see bookings keep both, so nothing changes until a super admin untick them.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) {
            $perms = json_decode($u->permissions, true) ?: [];
            if (in_array('bookings.view', $perms, true)) {
                $perms = array_values(array_unique([...$perms, 'bookings.export', 'bookings.stats']));
                DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode($perms)]);
            }
        });
    }

    public function down(): void
    {
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) {
            $perms = array_values(array_diff(json_decode($u->permissions, true) ?: [], ['bookings.export', 'bookings.stats']));
            DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode($perms)]);
        });
    }
};
