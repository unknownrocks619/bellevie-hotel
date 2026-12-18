<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Settings gets per-section permissions (App\Support\Permissions, App\Support\SettingsSections). Nothing changes for anyone who exists
 * today: each person is given the new ticks that stand for what they could already do.
 *
 *  - Settings → View used to open every section: it now opens the page, and each section is a tick of "Settings sections", so everyone
 *    with settings.view gets all eleven (General … Security; Statuses is below).
 *  - "Manage lead statuses" (settings.lead_statuses) becomes Statuses → View + Edit and the four Lead status ticks.
 *  - Sheet Statuses (sheet_statuses.view / create / edit / delete) becomes Statuses → View (+ Edit when they could change anything) and the
 *    same ticks on both Daily Sheet cards (Rooms status and Payment status). Its History tick stays: sheet_statuses is now History only.
 *
 * Super admins have no permission list. Safe to run twice.
 */
return new class extends Migration
{
    private const SECTIONS = ['general', 'appearance', 'social', 'pricing', 'payments', 'invoices', 'bookings', 'documents', 'leads', 'email', 'security'];
    private const ACTIONS = ['view', 'create', 'edit', 'delete'];
    private const CARDS = ['settings_room_statuses', 'settings_payment_statuses'];

    /** The new list for one person (null when nothing changes). */
    public static function convert(array $perms): ?array
    {
        $out = $perms;
        $has = fn (string $p) => in_array($p, $perms, true);

        if ($has('settings.view')) {
            foreach (self::SECTIONS as $s) {
                $out[] = "settings_sections.{$s}";
            }
        }

        if ($has('settings.lead_statuses')) {
            array_push($out, 'settings_statuses.view', 'settings_statuses.edit');
            foreach (self::ACTIONS as $a) {
                $out[] = "settings_lead_statuses.{$a}";
            }
        }

        foreach (self::ACTIONS as $a) {
            if (!$has("sheet_statuses.{$a}")) {
                continue;
            }
            $out[] = 'settings_statuses.view';
            if ($a !== 'view') {
                $out[] = 'settings_statuses.edit';
            }
            foreach (self::CARDS as $card) {
                $out[] = "{$card}.view";   // a card that can be changed can be seen
                $out[] = "{$card}.{$a}";
            }
        }

        $out = array_values(array_unique(array_diff($out, ['settings.lead_statuses', 'sheet_statuses.view', 'sheet_statuses.create', 'sheet_statuses.edit', 'sheet_statuses.delete'])));

        $before = $perms;
        sort($before);
        $after = $out;
        sort($after);

        return $before === $after ? null : $out;
    }

    public function up(): void
    {
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) {
            $perms = json_decode($u->permissions, true) ?: [];
            if (($new = self::convert($perms)) !== null) {
                DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode($new)]);
            }
        });
    }

    /** Best effort: back to the old ticks (a person who had any Lead status tick gets "Manage lead statuses"; the Daily Sheet ticks go back to Sheet Statuses). */
    public function down(): void
    {
        DB::table('users')->whereNotNull('permissions')->orderBy('id')->each(function ($u) {
            $perms = json_decode($u->permissions, true) ?: [];
            $out = $perms;
            if (array_intersect($perms, ['settings_lead_statuses.view', 'settings_lead_statuses.create', 'settings_lead_statuses.edit', 'settings_lead_statuses.delete'])) {
                $out[] = 'settings.lead_statuses';
            }
            foreach (self::ACTIONS as $a) {
                if (in_array("settings_room_statuses.{$a}", $perms, true) || in_array("settings_payment_statuses.{$a}", $perms, true)) {
                    $out[] = "sheet_statuses.{$a}";
                }
            }
            $strip = ['settings_statuses.view', 'settings_statuses.edit'];
            foreach (array_merge(['settings_lead_statuses'], self::CARDS) as $m) {
                foreach (self::ACTIONS as $a) {
                    $strip[] = "{$m}.{$a}";
                }
            }
            foreach (self::SECTIONS as $s) {
                $strip[] = "settings_sections.{$s}";
            }
            $out = array_values(array_unique(array_diff($out, $strip)));
            if ($out != $perms) {
                DB::table('users')->where('id', $u->id)->update(['permissions' => json_encode($out)]);
            }
        });
    }
};
