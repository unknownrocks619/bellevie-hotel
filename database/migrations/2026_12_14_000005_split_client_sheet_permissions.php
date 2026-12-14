<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Client Sheet permissions are split per screen and per action:
 *  - Company Statements (`sheet_companies`), Sheet Statuses (`sheet_statuses`) and Excel Data (`sheet_data`) are modules of their own;
 *  - the Daily Sheet gets the extras status / charges / factures / payment_delete.
 * Anyone who could already do these things keeps them.
 */
return new class extends Migration {
    /** old permission => permissions that replace or accompany it (the old one is kept unless listed in DROP) */
    private const ADD = [
        'sheet.view'               => ['sheet_companies.view'],
        'sheet.history'            => ['sheet_companies.history', 'sheet_statuses.history', 'sheet_data.history'],
        'sheet.edit'               => ['sheet.status', 'sheet.charges', 'sheet.factures'],
        'sheet.payments'           => ['sheet.payment_delete', 'sheet_companies.payments', 'sheet_companies.payment_delete'],
        'sheet_setup.view'         => ['sheet_statuses.view', 'sheet_data.view'],
        'sheet_setup.create'       => ['sheet_statuses.create'],
        'sheet_setup.edit'         => ['sheet_statuses.edit'],
        'sheet_setup.delete'       => ['sheet_statuses.delete'],
        'sheet_setup.import'       => ['sheet_data.import', 'sheet_data.view'],
        'sheet_setup.remove_seeded' => ['sheet_data.remove_seeded', 'sheet_data.view'],
    ];

    private const DROP = ['sheet_setup.import', 'sheet_setup.remove_seeded'];

    public function up(): void
    {
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) {
            $perms = json_decode($u->permissions, true) ?: [];
            $new = $perms;
            foreach (self::ADD as $had => $gets) {
                if (in_array($had, $perms, true)) {
                    $new = array_merge($new, $gets);
                }
            }
            $new = array_values(array_unique(array_diff($new, self::DROP)));
            if ($new !== array_values($perms)) {
                DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode($new)]);
            }
        });
    }

    public function down(): void
    {
        // Granting more access is not undone: the old modules still exist and keep their own permissions.
    }
};
