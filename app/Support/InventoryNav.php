<?php

namespace App\Support;

use App\Models\InvItem;
use App\Models\InvPurchaseOrder;
use App\Models\User;

/**
 * The inventory pages, in menu order. Used by the sidebar and by the header bar shown on every
 * inventory page (admin/inventory/_topnav.blade.php), so the two never drift apart.
 */
class InventoryNav
{
    /** [route, active patterns, icon, sidebar label, header label] */
    public const LINKS = [
        ['admin.inventory.stock.index', ['admin.inventory.stock.*'], 'bi-box-seam', 'Stock on Hand', 'Stock'],
        ['admin.inventory.purchase-orders.index', ['admin.inventory.purchase-orders.*'], 'bi-cart3', 'Purchase Orders', 'Orders'],
        ['admin.inventory.reorder.index', ['admin.inventory.reorder.*'], 'bi-arrow-repeat', 'Reorder List', 'Reorder'],
        ['admin.inventory.entries.index', ['admin.inventory.entries.*', 'admin.inventory.purchases.*', 'admin.inventory.issues.*', 'admin.inventory.wastage.*', 'admin.inventory.opening.*'], 'bi-journal-text', 'Stock Entries', 'Entries'],
        ['admin.inventory.counts.index', ['admin.inventory.counts.*'], 'bi-clipboard-check', 'Stock Counts', 'Counts'],
        ['admin.inventory.bar-sheet.index', ['admin.inventory.bar-sheet.*'], 'bi-cup-straw', 'Bar Closing Sheet', 'Bar sheet'],
        ['admin.inventory.items.index', ['admin.inventory.items.*'], 'bi-tags', 'Items', 'Items'],
        ['admin.inventory.suppliers.index', ['admin.inventory.suppliers.*'], 'bi-truck', 'Suppliers', 'Suppliers'],
        ['admin.inventory.reports.index', ['admin.inventory.reports.*'], 'bi-file-bar-graph', 'Inventory Reports', 'Reports'],
        ['admin.inventory.setup.index', ['admin.inventory.setup.*'], 'bi-sliders', 'Inventory Setup', 'Setup'],
    ];

    /** Icon of the inventory section the current page belongs to (page title chip). */
    public static function currentIcon(): string
    {
        foreach (self::LINKS as [, $active, $icon]) {
            if (request()->routeIs(...$active)) {
                return $icon;
            }
        }
        return 'bi-box-seam';
    }

    /**
     * The links this user may open: [route, url, active, icon, label, short, badge|null, badgeTitle, badgeColor].
     * Badges: items at or below reorder level, POs waiting for this user's approval.
     */
    public static function linksFor(User $user): array
    {
        $out = [];
        foreach (self::LINKS as [$route, $active, $icon, $label, $short]) {
            if (!$user->canRoute($route)) {
                continue;
            }
            $badge = null;
            $title = '';
            $color = '';
            if ($route === 'admin.inventory.reorder.index' && ($n = InvItem::belowReorderCount())) {
                [$badge, $title, $color] = [$n, 'Items at or below their reorder level', '#dc3545'];
            }
            if ($route === 'admin.inventory.purchase-orders.index' && $user->canRoute('admin.inventory.purchase-orders.approve')
                && ($n = InvPurchaseOrder::where('status', 'pending_approval')->count())) {
                [$badge, $title, $color] = [$n, 'Awaiting your approval', '#C9A227'];
            }
            $out[] = [
                'route' => $route, 'url' => route($route, ['restore' => 1]), 'active' => request()->routeIs(...$active),
                'icon' => $icon, 'label' => $label, 'short' => $short, 'badge' => $badge, 'badge_title' => $title, 'badge_color' => $color,
            ];
        }
        return $out;
    }
}
