<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Stock entries" (the list and each New entry option) and "Edit units" become their own permissions.
 * Everyone keeps what they could do before.
 */
return new class extends Migration {
    public function up(): void
    {
        foreach (DB::table('users')->whereNotNull('permissions')->get(['id', 'permissions']) as $u) {
            $old = json_decode($u->permissions, true) ?: [];
            $new = self::convert($old);
            if ($new !== $old) {
                DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode($new)]);
            }
        }
    }

    public static function convert(array $perms): array
    {
        $add = [];
        if (in_array('inventory_stock.view', $perms, true)) {
            $add[] = 'inventory_entries.view';
        }
        if (in_array('inventory_items.edit', $perms, true)) {
            $add[] = 'inventory_items.edit_units';
        }
        foreach (Permissions::EXTRA_NEEDS as $permission => [$module, $action]) {
            if (in_array("$module.$action", $perms, true)) {
                $add[] = $permission;
            }
        }

        return array_values(array_unique(array_merge($perms, $add)));
    }

    public function down(): void
    {
    }
};
