<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\BookingAlert;
use App\Models\Company;
use App\Models\InvoiceDisparity;
use App\Models\Lead;
use App\Models\Review;
use App\Models\User;
use App\Services\UsernameLogin;
use Illuminate\Support\Str;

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
        'Report and Analytics' => [
            ['admin.analytics.index', ['admin.analytics.index'], 'bi-bar-chart-line', 'Traffic overview', 'Website traffic', true],
            ['admin.analytics.sessions', ['admin.analytics.sessions*'], 'bi-person-lines-fill', 'Visitor sessions', 'Every visit', true],
            ['admin.analytics.leads', ['admin.analytics.leads'], 'bi-pie-chart', 'Lead report', 'Lead pipeline report', true],
            ['admin.analytics.daily-sheet', ['admin.analytics.daily-sheet'], 'bi-clipboard-data', 'Daily sheet report', 'Report on Daily Sheet guests by date, company and status', false],
            ['admin.inventory.reports.index', ['admin.inventory.reports.*'], 'bi-file-bar-graph', 'Inventory reports', 'Purchase history, price changes, use, wastage and stock value', false],
            ['admin.bulk-upload.index', ['admin.bulk-upload.*'], 'bi-cloud-upload', 'Bulk upload', 'Upload many records at once from a spreadsheet', false],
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
        'Engineering' => [
            ['admin.engineering.work.index', ['admin.engineering.work.*', 'admin.engineering.jobs.*'], 'bi-list-check', 'Work list', 'What is broken and what is due for a check', false],
            ['admin.engineering.machines.index', ['admin.engineering.machines.*'], 'bi-hdd-rack', 'Machines', 'Everything Engineering looks after, one record each', true],
            ['admin.engineering.details.index', ['admin.engineering.details.*'], 'bi-pencil-square', 'Needs details', 'New purchases waiting for make, serial number or warranty', false],
            ['admin.engineering.setup.index', ['admin.engineering.setup.*'], 'bi-sliders', 'Engineering setup', 'Kinds of problem and how early to warn', false],
            // for somebody who may only report (the front desk); everyone else has the button on the pages above
            ['admin.engineering.report.create', ['admin.engineering.report.*'], 'bi-tools', 'Report a problem', 'Send Engineering a problem', false, 'report-only'],
        ],
    ];

    /** Sidebar wording where it differs from the header bar's. */
    private const MENU_LABELS = [
        'admin.room-types.index' => 'Room Types', 'admin.reviews.index' => 'Guest Reviews', 'admin.pricing.index' => 'Pricing Optimizer',
        'admin.bookings.open' => 'All Bookings', 'admin.amount-alerts.index' => 'Amount Changes', 'admin.analytics.index' => 'Traffic Overview',
        'admin.analytics.sessions' => 'Visitor Sessions', 'admin.analytics.leads' => 'Lead Report', 'admin.analytics.daily-sheet' => 'Daily Sheet Report', 'admin.inventory.reports.index' => 'Inventory Reports', 'admin.bulk-upload.index' => 'Bulk Upload', 'admin.leads.index' => 'Leads & Enquiries',
        'admin.blog-categories.index' => 'Blog Categories', 'admin.events.index' => 'Events & Conferences', 'admin.conference.edit' => 'Conference Hall',
        'admin.builder.editHome' => 'Page Builder', 'admin.builder.editContact' => 'Contact Page', 'admin.email-templates.index' => 'Email Templates',
        'admin.email-design.index' => 'Email Design',
    ];

    /** Sidebar groups in order. */
    private const MENU_ORDER = ['Rooms', 'Reservations', 'Client Sheet', 'Report and Analytics', 'CRM', 'Content', 'Inventory', 'Engineering', 'System'];

    /** Line under each card of a section page, for the links whose tooltip says no more than their name. */
    public const ABOUT = [
        'admin.inventory.stock.index' => 'What is in each location now',
        'admin.inventory.purchase-orders.index' => 'Orders to suppliers and goods received',
        'admin.inventory.reorder.index' => 'Items at or below their reorder level',
        'admin.inventory.entries.index' => 'Purchases, issues, transfers and wastage',
        'admin.inventory.counts.index' => 'Count the shelves and settle differences',
        'admin.inventory.bar-sheet.index' => 'What each bar sold today, bottle by bottle',
        'admin.inventory.items.index' => 'What you stock, its units and reorder levels',
        'admin.inventory.suppliers.index' => 'Who you buy from',
        'admin.inventory.setup.index' => 'Locations, categories, rules and currencies',
        'admin.restaurant.edit' => 'Restaurant page and menu',
        'admin.settings.index' => 'Hotel details and how the system behaves',
    ];

    /** The sidebar group a section page's address names ("inventory", "client-sheet"), or null. */
    public static function groupFromSlug(string $slug): ?string
    {
        foreach (self::MENU_ORDER as $group) {
            if (Str::slug($group) === $slug) {
                return $group;
            }
        }

        return null;
    }

    public static function sectionUrl(string $group): string
    {
        return route('admin.section', Str::slug($group));
    }

    /** Is this one of the pages the sidebar itself links to (or another face of one)? */
    public static function isMenuPage(string $route): bool
    {
        $routes = array_merge(
            array_column(array_merge(...array_values(self::SECTIONS)), 0),
            array_column(InventoryNav::LINKS, 0),
            array_column(SheetNav::LINKS, 0),
            ['admin.bookings.index', 'admin.bookings.calendar'],
        );

        return in_array($route, $routes, true);
    }

    /**
     * The whole sidebar for one user: only links they may open, empty groups left out. Built from the same lists as the header
     * bar, so the two cannot drift.
     *
     * @return array<string, array<int, array{route: string, url: string, active: bool, icon: string, label: string, title: string, badge: ?int, badge_title: string, badge_color: string}>>
     */
    public static function menu(User $user): array
    {
        $out = [];
        $badges = self::badges($user);
        $link = fn (string $route, string $url, bool $active, string $icon, string $label, string $title, ?array $badge = null) => [
            'route' => $route, 'url' => $url, 'active' => $active, 'icon' => $icon, 'label' => $label, 'title' => $title,
            'badge' => $badge[0] ?? null, 'badge_title' => $badge[1] ?? '', 'badge_color' => $badge[2] ?? '',
        ];
        foreach (self::MENU_ORDER as $group) {
            $links = [];
            if ($group === 'Client Sheet') {
                foreach (SheetNav::linksFor($user) as $l) {
                    $links[] = $link($l['route'], $l['url'], $l['active'], $l['icon'], $l['label'], $l['title']);
                }
            } elseif ($group === 'Inventory') {
                foreach (InventoryNav::linksFor($user) as $l) {
                    $links[] = $link($l['route'], $l['url'], $l['active'], $l['icon'], $l['label'], $l['short'],
                        $l['badge'] ? [$l['badge'], $l['badge_title'], $l['badge_color']] : null);
                }
            } else {
                foreach (self::SECTIONS[$group] as $i) {
                    [$route, $active, $icon, $label, $title, $restore] = $i;
                    if (!self::allowed($user, $i[6] ?? null, $i[7] ?? $route)) {
                        continue;
                    }
                    $on = request()->routeIs(...$active) && !($route === 'admin.history.index' && request('module'));
                    $links[] = $link($route, route($route, $restore ? ['restore' => 1] : []), $on, $icon, self::MENU_LABELS[$route] ?? $label, $title, $badges[$route] ?? null);
                }
            }
            if ($links) {
                $out[$group] = $links;
            }
        }

        return $out;
    }

    private static function allowed(User $user, ?string $gate, string $route): bool
    {
        return match ($gate) {
            'super'   => $user->isSuperAdmin(),
            'history' => $user->canViewHistory(),
            'report-only' => $user->canRoute($route) && !$user->canRoute('admin.engineering.work.index'),
            default   => $user->canRoute($route),
        };
    }

    /** route => [count, what it counts, colour]; only non-zero counts of pages the user may open (the device one always, its count is refreshed live). */
    private static function badges(User $user): array
    {
        $red = '#dc3545';
        $out = [];
        $add = function (string $route, string $permission, \Closure $count, string $title, string $color) use (&$out, $user) {
            if ($user->canRoute($permission) && ($n = $count())) {
                $out[$route] = [$n, $title, $color];
            }
        };
        $add('admin.reviews.index', 'admin.reviews.index', fn () => Review::where('status', 'pending')->count(), 'Awaiting approval', '#C9A227');
        $add('admin.bookings.open', 'admin.bookings.index', fn () => Booking::where('status', 'pending')->count(), 'Pending bookings', '#ffc107');
        $add('admin.invoices.index', 'admin.invoices.index', fn () => Company::collationAlerts()->where('status.state', 'overdue')->count(), 'Collated invoices overdue', $red);
        $add('admin.leads.index', 'admin.leads.index', fn () => Lead::visibleTo($user)->needsAttention()->count(), 'Need follow-up', $red);
        if ($user->isSuperAdmin()) {
            $add('admin.amount-alerts.index', 'admin.amount-alerts.index', fn () => BookingAlert::unreviewed()->count(), 'Amount changes to review', $red);
            $add('admin.analytics.leads', 'admin.analytics.leads', fn () => InvoiceDisparity::where('status', 'open')->count(), 'Invoices that differ from their proforma', $red);
            $add('admin.staff.index', 'admin.staff.index', fn () => User::whereNotNull('blocked_at')->count(), 'Blocked usernames', '#6c757d');
            $out['admin.device-approvals.index'] = [UsernameLogin::waitingCount(), 'Waiting for approval', $red];
        }

        return $out;
    }

    /**
     * The section the current page belongs to and the links this user may open:
     * ['section' => name, 'links' => [[url, active, icon, label, title, badge, badge_title, badge_color], …]], or null when
     * the page is in no section or the user can open fewer than two of its pages.
     */
    public static function current(User $user): ?array
    {
        $history = request()->routeIs('admin.history.index');
        $module = (string) request('module');

        // Inventory reports are a page of Report and Analytics, not of the Inventory section.
        if ((request()->routeIs('admin.inventory.*') && !request()->routeIs('admin.inventory.reports.*')) || ($history && str_starts_with($module, 'inventory_'))) {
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
                    if (self::allowed($user, $gate, $canRoute)) {
                        $links[] = [route($route, $restore ? ['restore' => 1] : []), request()->routeIs(...$active), $icon, $label, $title, null, '', ''];
                    }
                }
                break;
            }
        }

        return $section && count($links) > 1 ? ['section' => $section, 'links' => $links] : null;
    }
}
