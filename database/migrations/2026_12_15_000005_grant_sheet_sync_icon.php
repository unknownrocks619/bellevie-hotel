<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The Daily Sheet Sync icon is its own permission (sheet.sync). Staff who could already sync (sheet_data.sync) keep the icon. */
return new class extends Migration {
    public function up(): void
    {
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) {
            $perms = json_decode($u->permissions, true) ?: [];
            if (in_array('sheet_data.sync', $perms, true) && !in_array('sheet.sync', $perms, true)) {
                $perms[] = 'sheet.sync';
                DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode(array_values($perms))]);
            }
        });
    }

    public function down(): void
    {
    }
};
