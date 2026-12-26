<?php

namespace App\Support;

use App\Models\User;

/**
 * The Client Sheet pages, in menu order. Used by the sidebar and by the header bar shown on every
 * Client Sheet page (admin/sheet/_topnav.blade.php), so the two never drift apart.
 */
class SheetNav
{
    /** [route, active patterns, icon, sidebar label, header label, tooltip] */
    public const LINKS = [
        ['admin.sheet.index', ['admin.sheet.index', 'admin.sheet.stays.*', 'admin.sheet.rooms.*'], 'bi-grid-3x3-gap', 'Daily Sheet', 'Daily sheet', 'Who is in which room, with charges and payments'],
        ['admin.sheet.companies.index', ['admin.sheet.companies.*'], 'bi-journal-check', 'Company Statements', 'Company statements', 'What each company owes, and settling it'],
        ['admin.sheet-shifts.index', ['admin.sheet-shifts.*'], 'bi-people', 'Shift Close', 'Shift close', 'Close your shift and see what each shift collected'],
        ['admin.sheet-audit.index', ['admin.sheet-audit.*'], 'bi-moon-stars', 'Day Close', 'Day close', 'Night audit: freeze each day and compare it with the day before'],
        ['admin.sheet-setup.buildings.index', ['admin.sheet-setup.buildings.*', 'admin.sheet-setup.floors.*', 'admin.sheet-setup.rooms.*'], 'bi-building', 'Buildings & Rooms', 'Buildings & rooms', 'Buildings, floors, rooms and room tags'],
        ['admin.sheet-setup.data.index', ['admin.sheet-setup.data.*'], 'bi-file-earmark-spreadsheet', 'Excel Data', 'Excel data', 'Load the client\'s Excel workbook, or remove what it loaded'],
        // "Statuses" (names and colours of the room and payment statuses) moved to Settings → Statuses.
    ];

    /** True on pages that belong to the Client Sheet (including its History page). */
    public static function isSheetPage(): bool
    {
        return request()->routeIs('admin.sheet.*', 'admin.sheet-setup.*', 'admin.sheet-audit.*', 'admin.sheet-shifts.*')
            || (request()->routeIs('admin.history.index') && str_starts_with((string) request('module'), 'sheet'));
    }

    /** The links this user may open: [route, url, active, icon, label, short, title]. */
    public static function linksFor(User $user): array
    {
        $out = [];
        foreach (self::LINKS as [$route, $active, $icon, $label, $short, $title]) {
            if (!$user->canRoute($route)) {
                continue;
            }
            $out[] = ['route' => $route, 'url' => route($route, $route === 'admin.sheet.index' ? ['restore' => 1] : []), 'active' => request()->routeIs(...$active), 'icon' => $icon, 'label' => $label, 'short' => $short, 'title' => $title];
        }

        return $out;
    }
}
