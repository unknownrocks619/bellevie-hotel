<?php

namespace App\Support;

use App\Models\User;

/**
 * The links of each sidebar section, shown again in the header bar of every page of that section
 * (admin/_topnav.blade.php, included by layouts/admin.blade.php), so moving between sibling pages never
 * needs the long sidebar. Inventory and Client Sheet keep their own lists (InventoryNav, SheetNav: badges,
 * extra pages) and are picked up here too. A new page in a section is added here (or in those two classes).
 */
class AdminNav
{
    /**
     * section => [ [route, active route patterns, icon, label (header), tooltip, restore saved filters?, gate|null], … ]
     * gate: 'super' = super admins only, 'history' = users who may read any History.
     */
    public const SECTIONS = [
        'Rooms' => [
            ['admin.rooms.index', ['admin.rooms.*'], 'bi-door-closed', 'Rooms', 'Rooms of the hotel', true],
            ['admin.room-types.index', ['admin.room-types.*'], 'bi-tag', 'Room types', 'Room types', true],
            ['admin.amenities.index', ['admin.amenities.*'], 'bi-stars', 'Amenities', 'Amenities', true],
            ['admin.reviews.index', ['admin.reviews.*'], 'bi-star', 'Guest reviews', 'Reviews left by guests', true],
            ['admin.pricing.index', ['admin.pricing.*'], 'bi-graph-up-arrow', 'Pricing optimizer', 'Suggested room prices', true],
        ],
        'Reservations' => [
            ['admin.bookings.open', ['admin.bookings.*'], 'bi-calendar-check', 'Bookings', 'The bookings list or calendar, whichever you used last', false, null, 'admin.bookings.index'],
            ['admin.invoices.index', ['admin.invoices.*'], 'bi-receipt', 'Invoices', 'Every invoice, Normalisée numbers and collated invoices', true],
            ['admin.transactions.index', ['admin.transactions.*'], 'bi-cash-coin', 'Transactions', 'Every payment recorded, from bookings, leads and the daily sheet', true],
            ['admin.amount-alerts.index', ['admin.amount-alerts.*'], 'bi-broadcast-pin', 'Amount changes', 'Changes to booking amounts', false, 'super'],
        ],
        'Analytics' => [
            ['admin.analytics.index', ['admin.analytics.index'], 'bi-bar-chart-line', 'Traffic overview', 'Website traffic', true],
            ['admin.analytics.sessions', ['admin.analytics.sessions*'], 'bi-person-lines-fill', 'Visitor sessions', 'Every visit', true],
            ['admin.analytics.leads', ['admin.analytics.leads'], 'bi-pie-chart', 'Lead report', 'Lead pipeline report', true],
        ],
        'CRM' => [
            ['admin.leads.index', ['admin.leads.*'], 'bi-funnel', 'Leads & enquiries', 'Enquiries moving through the sales pipeline', true],
            ['admin.guests.index', ['admin.guests.*'], 'bi-people', 'Guests', 'Guest records', true],
            ['admin.documents.index', ['admin.documents.*'], 'bi-file-earmark-text', 'Documents', 'Contracts and agreements sent for signature', true],
        ],
        'Content' => [
            ['admin.blog.index', ['admin.blog.*'], 'bi-file-text', 'Blog', 'Blog posts', true],
            ['admin.blog-categories.index', ['admin.blog-categories.*'], 'bi-tags', 'Categories', 'Blog categories', true],
            ['admin.pages.index', ['admin.pages.*'], 'bi-file-earmark', 'Pages', 'Website pages', true],
            ['admin.gallery.index', ['admin.gallery.*'], 'bi-image', 'Gallery', 'Gallery images', true],
            ['admin.testimonials.index', ['admin.testimonials.*'], 'bi-chat-quote', 'Testimonials', 'Guest testimonials', true],
            ['admin.faqs.index', ['admin.faqs.*'], 'bi-question-circle', 'FAQ', 'Frequently asked questions', true],
            ['admin.events.index', ['admin.events.*'], 'bi-calendar-event', 'Events', 'Events and conferences', true],
            ['admin.restaurant.edit', ['admin.restaurant.*'], 'bi-egg-fried', 'Restaurant', 'Restaurant page', false],
            ['admin.conference.edit', ['admin.conference.*', 'admin.conference-inquiries.*'], 'bi-easel', 'Conference hall', 'Conference hall page and inquiries', false],
            ['admin.menus.index', ['admin.menus.*'], 'bi-list', 'Menus', 'Website menus', true],
        ],
        'System' => [
            ['admin.builder.editHome', ['admin.builder.editHome'], 'bi-grid-1x2', 'Page builder', 'Build the home page', false],
            ['admin.builder.editContact', ['admin.builder.editContact'], 'bi-envelope-paper', 'Contact page', 'Contact page', false],
            ['admin.email-templates.index', ['admin.email-templates.*'], 'bi-envelope-paper', 'Email templates', 'Texts of the emails the system sends', true],
            ['admin.email-design.index', ['admin.email-design.*'], 'bi-palette', 'Email design', 'Logo and footer of every email', true],
            ['admin.companies.index', ['admin.companies.*'], 'bi-buildings', 'Companies', 'Client companies and how they are invoiced', true],
            ['admin.settings.index', ['admin.settings.*'], 'bi-gear', 'Settings', 'Settings', true],
            ['admin.history.index', ['admin.history.*'], 'bi-clock-history', 'History', 'Everything staff changed', false, 'history'],
            ['admin.staff.index', ['admin.staff.*'], 'bi-person-badge', 'Staffs', 'Staff accounts and permissions', false, 'super'],
            ['admin.device-approvals.index', ['admin.device-approvals.*'], 'bi-pc-display', 'Device approvals', 'Staff signing in from a new computer', false, 'super'],
        ],
    ];

    /**
     * The section the current page belongs to and the links this user may open:
     * ['section' => name, 'links' => [[url, active, icon, label, title, badge, badge_title, badge_color], …]], or null when
     * the page is in no section or the user can open fewer than two of its pages.
     */
    public static function current(User $user): ?array
    {
        $history = request()->routeIs('admin.history.index');
        $module = (string) request('module');

        if (request()->routeIs('admin.inventory.*') || ($history && str_starts_with($module, 'inventory_'))) {
            $section = 'Inventory';
            $links = array_map(fn ($l) => [$l['url'], $l['active'], $l['icon'], $l['short'], $l['label'], $l['badge'], $l['badge_title'], $l['badge_color']], InventoryNav::linksFor($user));
        } elseif (SheetNav::isSheetPage()) {
            $section = 'Client Sheet';
            $links = array_map(fn ($l) => [$l['url'], $l['active'], $l['icon'], $l['short'], $l['title'], null, '', ''], SheetNav::linksFor($user));
        } else {
            $section = null;
            $links = [];
            foreach (self::SECTIONS as $name => $items) {
                if (!collect($items)->contains(fn ($i) => request()->routeIs(...$i[1]))) {
                    continue;
                }
                $section = $name;
                foreach ($items as $i) {
                    [$route, $active, $icon, $label, $title, $restore] = $i;
                    $gate = $i[6] ?? null;
                    $canRoute = $i[7] ?? $route; // permission is checked on the list route when the link is a redirector
                    $ok = match ($gate) {
                        'super'   => $user->isSuperAdmin(),
                        'history' => $user->canViewHistory(),
                        default   => $user->canRoute($canRoute),
                    };
                    if ($ok) {
                        $links[] = [route($route, $restore ? ['restore' => 1] : []), request()->routeIs(...$active), $icon, $label, $title, null, '', ''];
                    }
                }
                break;
            }
        }

        return $section && count($links) > 1 ? ['section' => $section, 'links' => $links] : null;
    }
}
