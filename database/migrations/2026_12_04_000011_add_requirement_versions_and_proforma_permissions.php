<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lead requirements become versioned: a proforma locks the version it was made from; amendments start
 * a new version (copied from the last one). Existing leads and proformas are version 1.
 *
 * Proformas get their own permissions (leads.proforma_create / proforma_print / proforma_delete).
 * Staff keep what they could already do: create ← leads.edit, print ← leads.view, delete ← leads.delete.
 */
return new class extends Migration
{
    private const MAP = ['leads.edit' => 'leads.proforma_create', 'leads.view' => 'leads.proforma_print', 'leads.delete' => 'leads.proforma_delete'];

    public function up(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->unsignedInteger('requirement_version')->default(1)->after('estimated_value');
        });
        Schema::table('proformas', function (Blueprint $t) {
            $t->unsignedInteger('requirement_version')->default(1)->after('lead_id');
        });

        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) {
            $perms = json_decode($u->permissions, true) ?: [];
            $add = [];
            foreach (self::MAP as $from => $to) {
                if (in_array($from, $perms, true)) {
                    $add[] = $to;
                }
            }
            if ($add) {
                DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode(array_values(array_unique([...$perms, ...$add])))]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('proformas', fn (Blueprint $t) => $t->dropColumn('requirement_version'));
        Schema::table('leads', fn (Blueprint $t) => $t->dropColumn('requirement_version'));
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) {
            $perms = array_values(array_diff(json_decode($u->permissions, true) ?: [], array_values(self::MAP)));
            DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode($perms)]);
        });
    }
};
