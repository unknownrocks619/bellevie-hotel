<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** "analytics.view" became three permissions: Traffic Overview, Visitor Sessions and Lead Report. */
return new class extends Migration
{
    public function up(): void
    {
        $this->swap(['analytics.view'], ['analytics_traffic.view', 'analytics_sessions.view', 'analytics_leads.view']);
    }

    public function down(): void
    {
        $this->swap(['analytics_traffic.view', 'analytics_sessions.view', 'analytics_leads.view'], ['analytics.view']);
    }

    private function swap(array $from, array $to): void
    {
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->get(['id', 'permissions'])->each(function ($u) use ($from, $to) {
            $perms = json_decode($u->permissions, true) ?: [];
            if (!array_intersect($from, $perms)) {
                return;
            }
            $perms = array_values(array_unique(array_merge(array_diff($perms, $from), $to)));
            DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode($perms)]);
        });
    }
};
