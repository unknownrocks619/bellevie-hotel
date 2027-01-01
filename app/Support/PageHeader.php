<?php

namespace App\Support;

use App\Http\Controllers\Admin\Inventory\ReportController;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

/**
 * What the one admin page header shows (admin/_page-header.blade.php, included by layouts/admin): breadcrumb, Back,
 * icon and a default description, all worked out from the route. A page only overrides what is its own through the
 * sections page-heading, page-sub, page-badges, page-actions, page-here and page-back.
 *
 * A new page needs nothing: its parent is its ".index", else the Dashboard. Add a line to PARENTS only when it
 * belongs under something else, and one to LABELS when other pages sit under it.
 */
class PageHeader
{
    /** Pages whose parent isn't their own ".index". */
    private const PARENTS = [
        'admin.analytics.index' => 'admin.dashboard',
        'admin.analytics.sessions' => 'admin.dashboard',
        'admin.analytics.leads' => 'admin.dashboard',
        'admin.analytics.daily-sheet' => 'admin.dashboard',
        'admin.analytics.sessions.show' => 'admin.analytics.sessions',
        'admin.docs.show' => 'admin.docs.home',
        'admin.bookings.calendar' => 'admin.dashboard',
        'admin.bookings.open' => 'admin.dashboard',
        'admin.bookings.show' => 'admin.bookings.open',
        'admin.bookings.create' => 'admin.bookings.open',
        'admin.leads.edit' => 'admin.leads.show',
        'admin.bookings.payments.edit' => 'admin.bookings.show',
        'admin.leads.payments.edit' => 'admin.leads.show',
        'admin.sheet.payments.edit' => 'admin.sheet.index',
        'admin.sheet.companies.payments.edit' => 'admin.sheet.companies.show',
        'admin.documents.emails.show' => 'admin.documents.show',
        'admin.restaurant.edit' => 'admin.dashboard',
        'admin.restaurant.categories.index' => 'admin.restaurant.edit',
        'admin.restaurant.menu-items.index' => 'admin.restaurant.edit',
        'admin.conference.edit' => 'admin.dashboard',
        'admin.conference-inquiries.index' => 'admin.conference.edit',
        'admin.profile.edit' => 'admin.dashboard',
        'admin.inventory.purchases.create' => 'admin.inventory.entries.index',
        'admin.inventory.purchases.edit' => 'admin.inventory.entries.index',
        'admin.inventory.issues.create' => 'admin.inventory.entries.index',
        'admin.inventory.issues.edit' => 'admin.inventory.entries.index',
        'admin.inventory.wastage.create' => 'admin.inventory.entries.index',
        'admin.inventory.wastage.edit' => 'admin.inventory.entries.index',
        'admin.inventory.opening.create' => 'admin.inventory.entries.index',
        'admin.inventory.opening.edit' => 'admin.inventory.entries.index',
        'admin.inventory.purchase-orders.receive' => 'admin.inventory.purchase-orders.show',
        'admin.sheet.companies.index' => 'admin.sheet.index',
        'admin.sheet.door-cards.index' => 'admin.sheet.index',
        'admin.sheet.door-cards.mockup' => 'admin.sheet.door-cards.index',
        'admin.sheet.rooms.history' => 'admin.sheet.index',
        'admin.sheet-audit.index' => 'admin.sheet.index',
        'admin.sheet-audit.insights' => 'admin.sheet-audit.index',
        'admin.sheet-shifts.index' => 'admin.sheet.index',
        'admin.sheet-setup.buildings.index' => 'admin.sheet.index',
        'admin.sheet-setup.data.index' => 'admin.sheet.index',
        'admin.sheet-setup.data.sync.index' => 'admin.sheet-setup.data.index',
        'admin.sheet-setup.statuses.index' => 'admin.settings.index',
        'admin.engineering.jobs.finish' => 'admin.engineering.work.index',
    ];

    /** Pages other pages sit under: [breadcrumb (null = the record's own name), what Back says after "Back to"]. */
    private const LABELS = [
        'admin.dashboard' => ['Dashboard', 'the Dashboard'],
        'admin.amenities.index' => ['Amenities', 'amenities'],
        'admin.analytics.sessions' => ['Visitor sessions', 'visitor sessions'],
        'admin.blog.index' => ['Blog', 'the blog'],
        'admin.blog-categories.index' => ['Blog categories', 'blog categories'],
        'admin.docs.home' => ['Help & docs', 'Help & docs'],
        'admin.bookings.open' => ['Bookings', 'the bookings list'],
        'admin.bookings.show' => [null, 'the booking'],
        'admin.companies.index' => ['Companies', 'companies'],
        'admin.conference.edit' => ['Conference hall', 'the conference hall'],
        'admin.conference-inquiries.index' => ['Inquiries', 'inquiries'],
        'admin.documents.index' => ['Documents', 'documents'],
        'admin.documents.show' => [null, 'the document'],
        'admin.email-templates.index' => ['Email templates', 'email templates'],
        'admin.engineering.work.index' => ['Work list', 'the work list'],
        'admin.engineering.machines.index' => ['Machines', 'machines'],
        'admin.engineering.details.index' => ['Needs details', 'the pieces that need details'],
        'admin.events.index' => ['Events', 'events'],
        'admin.faqs.index' => ['FAQ', 'the FAQs'],
        'admin.gallery.index' => ['Gallery', 'the gallery'],
        'admin.guests.index' => ['Guests', 'guests'],
        'admin.inventory.bar-sheet.index' => ['Bar closing sheets', 'bar closing sheets'],
        'admin.inventory.counts.index' => ['Stock counts', 'stock counts'],
        'admin.inventory.entries.index' => ['Stock entries', 'stock entries'],
        'admin.inventory.items.index' => ['Items', 'items'],
        'admin.inventory.purchase-orders.index' => ['Purchase orders', 'purchase orders'],
        'admin.inventory.purchase-orders.show' => [null, 'the purchase order'],
        'admin.inventory.suppliers.index' => ['Suppliers', 'suppliers'],
        'admin.leads.index' => ['Leads & enquiries', 'leads'],
        'admin.leads.show' => [null, 'lead'],
        'admin.menus.index' => ['Menus', 'menus'],
        'admin.pages.index' => ['Pages', 'pages'],
        'admin.restaurant.edit' => ['Restaurant', 'the restaurant page'],
        'admin.restaurant.categories.index' => ['Menu categories', 'menu categories'],
        'admin.restaurant.menu-items.index' => ['Menu items', 'menu items'],
        'admin.room-types.index' => ['Room types', 'room types'],
        'admin.rooms.index' => ['Rooms', 'rooms'],
        'admin.settings.index' => ['Settings', 'Settings'],
        'admin.sheet.index' => ['Daily Sheet', 'the Daily Sheet'],
        'admin.sheet.companies.show' => [null, 'the statement'],
        'admin.sheet.companies.index' => ['Company statements', 'company statements'],
        'admin.sheet.door-cards.index' => ['Door cards', 'Door cards'],
        'admin.sheet-audit.index' => ['Day close', 'Day close'],
        'admin.sheet-shifts.index' => ['Shift close', 'Shift close'],
        'admin.sheet-setup.buildings.index' => ['Buildings & rooms', 'buildings & rooms'],
        'admin.sheet-setup.data.index' => ['Excel data', 'Excel data'],
        'admin.staff.index' => ['Staffs', 'staff'],
        'admin.testimonials.index' => ['Testimonials', 'testimonials'],
    ];

    /** The line under the title, for pages that don't write their own. */
    private const SUBS = [
        'admin.amenities.index' => 'What rooms offer, as shown on the website.',
        'admin.amenities.create' => 'Add something rooms offer, such as Wi-Fi or a balcony.',
        'admin.amenities.edit' => 'Change the name, icon or visibility of this amenity.',
        'admin.amenities.show' => 'Details of this amenity.',
        'admin.analytics.daily-sheet' => 'Guests of the Daily Sheet by date, company and status, with what was billed, paid and is still due.',
        'admin.blog.index' => 'Articles published on the website.',
        'admin.blog.create' => 'Write a new article for the website.',
        'admin.blog.edit' => 'Change this article and how search engines show it.',
        'admin.blog.show' => 'How this article reads.',
        'admin.blog-categories.index' => 'The topics blog posts are filed under.',
        'admin.blog-categories.create' => 'Add a topic to file blog posts under.',
        'admin.blog-categories.edit' => 'Change this blog topic.',
        'admin.bookings.create' => 'Book a room for a guest who called, wrote or walked in.',
        'admin.bookings.edit' => 'Booking status is changed on the booking page.',
        'admin.conference.edit' => 'The text and pictures of the conference hall page on the website.',
        'admin.conference-inquiries.index' => 'Requests sent from the conference hall page.',
        'admin.conference-inquiries.show' => 'What was asked, and where the request stands.',
        'admin.documents.create' => 'Add a contract or agreement, then upload its PDF.',
        'admin.email-design.index' => 'The logo and footer every email from the system carries.',
        'admin.email-templates.index' => 'The texts of the emails the system sends.',
        'admin.email-templates.edit' => 'Change the subject and text of this email.',
        'admin.engineering.work.index' => 'What is broken and what is due for a check.',
        'admin.engineering.machines.index' => 'Everything Engineering looks after, one record each.',
        'admin.engineering.machines.create' => 'A machine the hotel has. The room or place can be left empty. Bought pieces come in through purchasing.',
        'admin.engineering.machines.show' => 'Its details, parts, warranty and everything done to it.',
        'admin.engineering.details.index' => 'New purchases waiting for make, serial number or warranty.',
        'admin.engineering.details.edit' => 'Make, warranty and serial number: a piece needs them before it can be used.',
        'admin.engineering.report.create' => 'Something is broken or not working: tell Engineering.',
        'admin.engineering.setup.index' => 'The kinds of problem, how early warranties and checks are warned about, and who is emailed.',
        'admin.events.index' => 'Events and conferences shown on the website.',
        'admin.events.create' => 'Add an event to the website.',
        'admin.events.edit' => 'Change what the website says about this event.',
        'admin.faqs.index' => 'Questions and answers shown on the website.',
        'admin.faqs.create' => 'Add a question and its answer.',
        'admin.faqs.edit' => 'Change this question and answer.',
        'admin.faqs.show' => 'How this question and answer read.',
        'admin.gallery.index' => 'Pictures shown in the website gallery.',
        'admin.gallery.create' => 'Upload pictures to the website gallery.',
        'admin.gallery.edit' => 'Change the title, category or order of this picture.',
        'admin.gallery.show' => 'Details of this picture.',
        'admin.guests.create' => 'Add a guest by hand.',
        'admin.guests.edit' => 'Change this guest’s details.',
        'admin.guests.show' => 'Contact details, stays and notes of this guest.',
        'admin.menus.index' => 'The links in the header and footer of the website.',
        'admin.menus.create' => 'Add a link to a website menu.',
        'admin.menus.edit' => 'Change this menu link.',
        'admin.menus.show' => 'Details of this menu link.',
        'admin.pages.index' => 'Pages of the website.',
        'admin.pages.create' => 'Add a page to the website.',
        'admin.pages.edit' => 'Change this page and how search engines show it.',
        'admin.pages.show' => 'How this page reads.',
        'admin.profile.edit' => 'Your name, sign-in details and password.',
        'admin.restaurant.edit' => 'The text and pictures of the restaurant page on the website.',
        'admin.restaurant.categories.index' => 'The sections of the restaurant menu.',
        'admin.restaurant.categories.create' => 'Add a section to the restaurant menu.',
        'admin.restaurant.categories.edit' => 'Change this menu section and its items.',
        'admin.restaurant.menu-items.index' => 'Dishes and drinks on the restaurant menu.',
        'admin.restaurant.menu-items.create' => 'Add a dish or drink to the menu.',
        'admin.restaurant.menu-items.edit' => 'Change this dish or drink.',
        'admin.room-types.index' => 'The kinds of rooms the hotel sells.',
        'admin.room-types.create' => 'Add a kind of room.',
        'admin.room-types.edit' => 'Change this kind of room.',
        'admin.room-types.show' => 'Details of this kind of room and its rooms.',
        'admin.rooms.index' => 'Rooms shown and sold on the website.',
        'admin.rooms.create' => 'Add a room. It appears on the website once saved and switched on.',
        'admin.rooms.edit' => 'Change this room, its price and how search engines show it.',
        'admin.staff.index' => 'Who can sign in, and what each person may do.',
        'admin.staff.create' => 'Create an account and choose what it may open.',
        'admin.staff.edit' => 'Change this account, its permissions and its sign-in.',
        'admin.testimonials.index' => 'What guests said, as shown on the website.',
        'admin.testimonials.create' => 'Add something a guest said.',
        'admin.testimonials.edit' => 'Change this testimonial.',
        'admin.testimonials.show' => 'How this testimonial reads.',
    ];

    public static function parentOf(string $route): ?string
    {
        if ($route === 'admin.dashboard') {
            return null;
        }
        if (isset(self::PARENTS[$route])) {
            return self::PARENTS[$route];
        }
        $index = substr($route, 0, strrpos($route, '.')) . '.index';

        return $index !== $route && Route::has($index) ? $index : 'admin.dashboard';
    }

    /**
     * @param array<string, mixed> $params route parameters of the current page
     *
     * @return array{crumbs: array<int, array{0: string, 1: ?string}>, back: ?array{url: string, label: string}, icon: ?string, sub: ?string}
     */
    public static function for(User $user, ?string $route, array $params = []): array
    {
        $route = (string) $route;
        $chain = $route === '' || $route === 'admin.dashboard' ? [] : self::chain($user, $route, $params);

        $crumbs = [];
        $section = self::section($route);
        $back = null;
        // A page of the sidebar, or one that would otherwise fall back to the Dashboard, sits under its section's grid.
        $grid = $section && (AdminNav::isMenuPage($route) || ($chain[0][0] ?? 'admin.dashboard') === 'admin.dashboard')
            ? AdminNav::sectionUrl($section) : null;
        if ($grid) {
            $chain = [];
            $back = ['url' => $grid, 'label' => $section];
        }
        foreach ($chain as [$name, $label, $noun, $url]) {
            if ($url && !$back) {
                $back = ['url' => $url, 'label' => $noun];
            }
            if ($name !== 'admin.dashboard') {
                array_unshift($crumbs, [$label, $url]);
            }
        }
        if ($route === 'admin.history.index') {
            $back = self::historyBack($user) ?? $back;
        }
        if ($route !== '' && $route !== 'admin.dashboard' && !$back) {
            $home = $user->homeUrl();
            $back = self::path($home) === request()->path() ? null : ['url' => $home, 'label' => 'your start page'];
        }
        if ($section && ($crumbs[0][0] ?? null) !== $section) {
            array_unshift($crumbs, [$section, AdminNav::sectionUrl($section)]);
        }

        $icon = self::icon($route);
        // An opened inventory report sits under the grid it was chosen from (same route, told apart by ?report).
        $report = $route === 'admin.inventory.reports.index' ? ReportController::CARDS[(string) request()->query('report')] ?? null : null;
        if ($report) {
            $grid = route($route);
            $crumbs[] = ['Inventory reports', $grid];
            $back = ['url' => $grid, 'label' => 'inventory reports'];
            $icon = $report[0];
        }

        return ['crumbs' => $crumbs, 'back' => $back, 'icon' => $icon, 'sub' => self::SUBS[$route] ?? null];
    }

    /** The pages above this one, nearest first: [route, breadcrumb, back wording, url or null when the user may not open it]. */
    private static function chain(User $user, string $route, array $params): array
    {
        $out = [];
        for ($name = self::parentOf($route); $name && count($out) < 5; $name = self::parentOf($name)) {
            [$label, $noun] = self::LABELS[$name] ?? [null, null];
            $need = Route::has($name) ? Route::getRoutes()->getByName($name)->parameterNames() : [];
            $args = array_intersect_key($params, array_flip($need));
            $label ??= self::recordName($args);
            if (count($args) !== count($need)) {
                continue;
            }
            $may = $user->canRoute($name === 'admin.bookings.open' ? 'admin.bookings.index' : $name);
            $list = str_ends_with($name, '.index') || $name === 'admin.bookings.open';
            $query = $list && $name !== 'admin.bookings.open' ? ['restore' => 1] : [];
            $out[] = [$name, $label, $noun ?? mb_strtolower($label), $may ? route($name, $args + $query) : null];
        }

        return $out;
    }

    /** A record's history goes back to the record, a section's history to the section. */
    private static function historyBack(User $user): ?array
    {
        $type = (string) request('subject_type');
        if ($type && request('subject_id') && is_subclass_of($type, Model::class)) {
            $record = $type::query()->find(request('subject_id'));
            $url = $record && method_exists($record, 'historyLink') ? $record->historyLink() : null;
            if ($url) {
                return ['url' => $url, 'label' => 'the record'];
            }
        }
        $module = (string) request('module');
        $route = $module ? \App\Http\Controllers\Admin\HistoryController::sectionRoute($module) : null;
        if ($route && Route::has($route) && $user->canRoute($route)) {
            return ['url' => route($route, str_ends_with($route, '.index') ? ['restore' => 1] : []), 'label' => mb_strtolower(\App\Models\ActivityLog::moduleLabel($module))];
        }

        return null;
    }

    private static function recordName(array $args): string
    {
        $record = end($args);
        if (!$record instanceof Model) {
            return 'Record';
        }

        return (string) ($record->getAttribute('reference') ?: $record->getAttribute('booking_reference') ?: $record->getAttribute('number')
            ?: $record->getAttribute('name') ?: $record->getAttribute('title') ?: 'Record');
    }

    private static function section(string $route): ?string
    {
        if (str_starts_with($route, 'admin.inventory.') && !str_starts_with($route, 'admin.inventory.reports.')) {
            return 'Inventory';
        }
        if (str_starts_with($route, 'admin.sheet.') || str_starts_with($route, 'admin.sheet-')) {
            return 'Client Sheet';
        }
        foreach (AdminNav::SECTIONS as $name => $items) {
            foreach ($items as $item) {
                if (\Illuminate\Support\Str::is($item[1], $route)) {
                    return $name;
                }
            }
        }

        return null;
    }

    private static function icon(string $route): ?string
    {
        if ($route === 'admin.dashboard') {
            return 'bi-speedometer2';
        }
        if ($route === 'admin.profile.edit') {
            return 'bi-person-circle';
        }
        if (str_starts_with($route, 'admin.docs.')) {
            return 'bi-book';
        }
        $links = str_starts_with($route, 'admin.inventory.') && !str_starts_with($route, 'admin.inventory.reports.') ? InventoryNav::LINKS
            : (str_starts_with($route, 'admin.sheet') ? SheetNav::LINKS : array_merge(...array_values(AdminNav::SECTIONS)));
        // The most specific entry wins (the Daily Sheet's patterns also cover its sub pages).
        foreach ($links as $item) {
            if (\Illuminate\Support\Str::is($item[1], $route)) {
                return $item[2];
            }
        }

        return null;
    }

    private static function path(string $url): string
    {
        return trim((string) parse_url($url, PHP_URL_PATH), '/') ?: '/';
    }
}
