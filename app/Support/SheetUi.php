<?php

namespace App\Support;

/** Small view helpers shared by the Client Sheet pages. */
class SheetUi
{
    /** Sortable column header: first click = the column's natural direction, a second click flips it. */
    public static function sortLink(string $key, string $label, array $f, array $natural, string $route, array $routeArgs = []): string
    {
        $on = $f['sort'] === $key;
        $dir = $on ? ($f['dir'] === 'asc' ? 'desc' : 'asc') : ($natural[$key] ?? 'asc');
        $q = array_merge(request()->except(['page', 'restore']), ['sort' => $key, 'dir' => $dir]);
        $arrow = $on ? ($f['dir'] === 'asc' ? 'bi-arrow-up-short' : 'bi-arrow-down-short') : '';

        return '<a href="' . e(route($route, $routeArgs) . '?' . http_build_query($q)) . '" class="' . ($on ? 'on' : '') . '">' . e($label) . ($arrow ? '<i class="bi ' . $arrow . '"></i>' : '') . '</a>';
    }

    /** Red when owed, blue when in credit, green when settled. */
    public static function dueColor(float $v): string
    {
        return $v > 0.004 ? '#B91C1C' : ($v < -0.004 ? '#1D4ED8' : '#15803D');
    }
}
