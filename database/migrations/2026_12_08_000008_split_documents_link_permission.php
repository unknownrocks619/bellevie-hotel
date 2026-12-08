<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Documents extra "Attach to leads" (`documents.link`) is split into `documents.attach` (add a document to a lead)
 * and `documents.detach` (remove it). Anyone who had `link` keeps both.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->swap(['documents.link'], ['documents.attach', 'documents.detach']);
    }

    public function down(): void
    {
        $this->swap(['documents.attach', 'documents.detach'], ['documents.link']);
    }

    private function swap(array $from, array $to): void
    {
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) use ($from, $to) {
            $perms = json_decode($u->permissions, true) ?: [];
            if (array_intersect($from, $perms)) {
                $perms = array_values(array_unique([...array_diff($perms, $from), ...$to]));
                DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode($perms)]);
            }
        });
    }
};
