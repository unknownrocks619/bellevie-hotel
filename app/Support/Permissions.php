<?php
namespace App\Support;

/**
 * Admin permission registry.
 *
 * Every admin route is mapped to a module + action (view / create / edit / delete).
 * Super admins bypass all checks; staff need the matching permission in users.permissions.
 *
 * When you add a new admin route, make sure its name matches one of the module
 * route prefixes below (or add it to ALWAYS_ALLOWED) — unmapped routes are denied to staff.
 */
class Permissions
{
    public const ACTIONS = [
        'view'   => 'View',
        'create' => 'Create',
        'edit'   => 'Edit',
        'delete' => 'Delete',
        'history' => 'History',
    ];

    /**
     * Extra, module-specific permissions shown under the module in the staff matrix.
     * module => [action => [label, hint]]
     */
    public const EXTRAS = [
        'bookings' => [
            'stats'  => ['label' => 'See booking figures', 'hint' => 'Arrivals, in-house, pending and revenue figures at the top of the bookings list.'],
            'export' => ['label' => 'Export CSV',          'hint' => 'Download the bookings list (with guest contact details) as a spreadsheet.'],
            'dates'          => ['label' => 'Change stay dates',     'hint' => 'Change check-in and check-out on a booking. The room must be free; the super admin is told about every change.'],
            'price'          => ['label' => 'Change room price',     'hint' => 'Change the nightly rate on a booking. The super admin is told about every change.'],
            'invoice_create' => ['label' => 'Generate invoices',    'hint' => 'Issue the invoice after check-out. The booking is then locked.'],
            'invoice_print'  => ['label' => 'Open / print invoices', 'hint' => 'Open an issued invoice, to print or save it as PDF.'],
            'invoice_delete' => ['label' => 'Delete invoices',       'hint' => 'Delete an issued invoice, which unlocks the booking for changes.'],
        ],
        'leads' => [
            'view_all' => ['label' => 'See all leads',   'hint' => 'Without this, staff only see leads assigned to them and unassigned leads.'],
            'assign'   => ['label' => 'Assign to staff', 'hint' => 'Change who a lead is assigned to. Anyone can still take an unassigned lead for themselves.'],
            'proforma_create' => ['label' => 'Generate proformas', 'hint' => 'Issue a proforma from the lead\'s requirements (this locks that requirement version).'],
            'proforma_print'  => ['label' => 'Open / print proformas', 'hint' => 'Open a proforma that was issued, to print or save it as PDF.'],
            'proforma_delete' => ['label' => 'Delete proformas', 'hint' => 'Delete an issued proforma. Deleting the last one of a requirement version unlocks it again.'],
        ],
    ];

    /** Read-only "History" permission every module gets in addition to its own actions. */
    public const HISTORY = 'history';

    private const CRUD = ['view', 'create', 'edit', 'delete'];

    /** group => [module key => [label, actions, route prefixes / exact names]] */
    public const MODULES = [
        'General' => [
            'dashboard'  => ['label' => 'Dashboard', 'hint' => 'Revenue, occupancy and booking figures', 'actions' => ['view'], 'routes' => ['admin.dashboard'], 'no_history' => true],
        ],
        'Rooms' => [
            'rooms'      => ['label' => 'Rooms',             'actions' => self::CRUD, 'routes' => ['admin.rooms.']],
            'room_types' => ['label' => 'Room Types',        'actions' => self::CRUD, 'routes' => ['admin.room-types.']],
            'amenities'  => ['label' => 'Amenities',         'actions' => self::CRUD, 'routes' => ['admin.amenities.']],
            'pricing'    => ['label' => 'Pricing Optimizer', 'actions' => ['view', 'edit'], 'routes' => ['admin.pricing.']],
            'reviews'    => ['label' => 'Guest Reviews',     'actions' => ['view', 'edit', 'delete'], 'routes' => ['admin.reviews.']],
        ],
        'Reservations' => [
            'bookings'   => ['label' => 'Bookings & Calendar', 'actions' => self::CRUD, 'routes' => ['admin.bookings.']],
        ],
        'Analytics' => [
            'analytics_traffic'  => ['label' => 'Traffic Overview', 'actions' => ['view'], 'routes' => ['admin.analytics.index']],
            'analytics_sessions' => ['label' => 'Visitor Sessions', 'actions' => ['view'], 'routes' => ['admin.analytics.sessions', 'admin.analytics.sessions.']],
            'analytics_leads'    => ['label' => 'Lead Report',      'actions' => ['view'], 'routes' => ['admin.analytics.leads']],
        ],
        'CRM' => [
            'leads'      => ['label' => 'Leads & Enquiries', 'actions' => self::CRUD, 'routes' => ['admin.leads.']],
            'guests'     => ['label' => 'Guests',            'actions' => ['view', 'edit', 'delete'], 'routes' => ['admin.guests.']],
        ],
        'Content' => [
            'blog'            => ['label' => 'Blog',            'actions' => self::CRUD, 'routes' => ['admin.blog.']],
            'blog_categories' => ['label' => 'Blog Categories', 'actions' => self::CRUD, 'routes' => ['admin.blog-categories.']],
            'pages'           => ['label' => 'Pages',           'actions' => self::CRUD, 'routes' => ['admin.pages.', 'admin.builder.editPage', 'admin.builder.savePage']],
            'gallery'         => ['label' => 'Gallery',         'actions' => self::CRUD, 'routes' => ['admin.gallery.', 'admin.images.destroy']],
            'testimonials'    => ['label' => 'Testimonials',    'actions' => self::CRUD, 'routes' => ['admin.testimonials.']],
            'faqs'            => ['label' => 'FAQ',             'actions' => self::CRUD, 'routes' => ['admin.faqs.']],
            'events'          => ['label' => 'Events & Conferences', 'actions' => self::CRUD, 'routes' => ['admin.events.']],
            'restaurant'      => ['label' => 'Restaurant',      'actions' => self::CRUD, 'routes' => ['admin.restaurant.']],
            'conference'      => ['label' => 'Conference Hall & Inquiries', 'actions' => ['view', 'edit', 'delete'], 'routes' => ['admin.conference.', 'admin.conference-inquiries.']],
            'menus'           => ['label' => 'Menus',           'actions' => self::CRUD, 'routes' => ['admin.menus.']],
        ],
        'System' => [
            'page_builder'    => ['label' => 'Page Builder (Home & Contact)', 'actions' => ['view', 'edit'], 'routes' => ['admin.builder.editHome', 'admin.builder.saveHome', 'admin.builder.editContact', 'admin.builder.saveContact']],
            'email_templates' => ['label' => 'Email Templates', 'actions' => ['view', 'edit'], 'routes' => ['admin.email-templates.']],
            'email_design'    => ['label' => 'Email Design',    'hint' => 'Logo and footer of every email, with a preview of each email', 'actions' => ['view', 'edit'], 'routes' => ['admin.email-design.']],
            'settings'        => ['label' => 'Settings',        'actions' => ['view', 'edit'], 'routes' => ['admin.settings.']],
        ],
    ];

    /** Routes any logged-in staff member may use (dashboard, own profile, shared image picker, helpers). */
    public const ALWAYS_ALLOWED = [
        'admin.profile.', 'admin.images.index', 'admin.images.save',
        'admin.seo.remove-image', 'admin.faqs.by-category',
        'admin.history.', // the controller limits it to the modules the user has History permission for
    ];

    /** Routes only a super admin may use. */
    public const SUPER_ADMIN_ONLY = ['admin.staff.', 'admin.amount-alerts.', 'admin.disparities.'];

    /** Exact route-name → action overrides (where the last segment is misleading). */
    private const ACTION_OVERRIDES = [
        'admin.restaurant.edit'        => 'view',   // singleton page screen
        'admin.restaurant.update'      => 'edit',
        'admin.conference.edit'        => 'view',
        'admin.conference.update'      => 'edit',
        'admin.builder.editHome'       => 'view',
        'admin.builder.editContact'    => 'view',
        'admin.builder.editPage'       => 'view',
        'admin.leads.proformas.show'   => 'proforma_print',  // needs "Open / print proformas"
        'admin.leads.proformas.store'  => 'proforma_create', // needs "Generate proformas"
        'admin.leads.proformas.destroy'=> 'proforma_delete', // needs "Delete proformas"
        'admin.leads.requirements.amend' => 'edit',          // start a new requirement version
        'admin.leads.emails.store'     => 'edit',   // emailing a lead = working the lead
        'admin.leads.emails.preview'   => 'edit',
        'admin.bookings.email-preview' => 'edit',   // composing a booking email
        'admin.bookings.email-composer'=> 'edit',
        'admin.bookings.open'          => 'view',   // sidebar link: list or calendar, whichever they used last
        'admin.bookings.export'        => 'export', // needs "Export CSV"
        'admin.bookings.emails.show'   => 'view',
        'admin.bookings.dates'           => 'dates',          // needs "Change stay dates"
        'admin.bookings.price'           => 'price',          // needs "Change room price"
        'admin.bookings.invoice.store'   => 'invoice_create', // needs "Generate invoices"
        'admin.bookings.invoice.show'    => 'invoice_print',  // needs "Open / print invoices"
        'admin.bookings.invoice.destroy' => 'invoice_delete', // needs "Delete invoices"
        'admin.leads.assign'           => 'assign', // change the owner (needs "Assign to staff")
        'admin.leads.claim'            => 'view',   // take an unassigned lead: anyone who can see leads
        'admin.email-design.preview'   => 'view',   // preview frames on the Email Design page
        'admin.gallery.import'         => 'create',
        'admin.gallery.cloudinaryLibrary' => 'view',
    ];

    private const SUFFIX_ACTIONS = [
        'view'   => ['index', 'show', 'calendar', 'export'],
        'create' => ['create', 'store'],
        'delete' => ['destroy', 'bulkDestroy'],
    ];

    /** Flat list: module key => definition (+ group). */
    public static function modules(): array
    {
        $out = [];
        foreach (self::MODULES as $group => $mods) {
            foreach ($mods as $key => $def) {
                if (empty($def['no_history'])) {
                    $def['actions'][] = self::HISTORY;
                }
                $def['extras'] = self::EXTRAS[$key] ?? [];
                array_push($def['actions'], ...array_keys($def['extras']));
                $out[$key] = $def + ['group' => $group];
            }
        }
        return $out;
    }

    /**
     * Pages a staff member can be sent to after signing in: route name => "Group › Label".
     * Only pages without route parameters (the section's main page).
     */
    public static function landingPages(): array
    {
        $out = [];
        foreach (self::modules() as $key => $def) {
            $route = \App\Http\Controllers\Admin\HistoryController::sectionRoute($key);
            if ($route && !isset($out[$route])) {
                $out[$route] = ($def['group'] === 'General' ? '' : $def['group'] . ' › ') . $def['label'];
            }
        }
        return $out;
    }

    /** Display name of an action, including module extras ("Assign to staff"). */
    public static function actionLabel(string $module, string $action): string
    {
        return self::EXTRAS[$module][$action]['label'] ?? self::ACTIONS[$action] ?? ucfirst($action);
    }

    /** Every valid "module.action" string. */
    public static function all(): array
    {
        $all = [];
        foreach (self::modules() as $key => $def) {
            foreach ($def['actions'] as $a) {
                $all[] = "$key.$a";
            }
        }
        return $all;
    }

    private static function matches(string $route, array $patterns): bool
    {
        foreach ($patterns as $p) {
            if ($route === $p || (str_ends_with($p, '.') && str_starts_with($route, $p))) {
                return true;
            }
        }
        return false;
    }

    public static function isAlwaysAllowed(string $route): bool
    {
        return self::matches($route, self::ALWAYS_ALLOWED);
    }

    public static function isSuperAdminOnly(string $route): bool
    {
        return self::matches($route, self::SUPER_ADMIN_ONLY);
    }

    /**
     * Resolve a route name to [module, action], or null when unmapped.
     * The longest matching prefix wins (so admin.blog-categories.* never resolves to blog).
     */
    public static function forRoute(string $route): ?array
    {
        $best = null;
        $bestLen = -1;
        foreach (self::modules() as $key => $def) {
            foreach ($def['routes'] as $p) {
                if (($route === $p || (str_ends_with($p, '.') && str_starts_with($route, $p))) && strlen($p) > $bestLen) {
                    $best = $key;
                    $bestLen = strlen($p);
                }
            }
        }
        if (!$best) {
            return null;
        }

        $action = self::ACTION_OVERRIDES[$route] ?? null;
        if (!$action) {
            $last = substr($route, strrpos($route, '.') + 1);
            $action = 'edit'; // toggles, status changes, reorder, notes, saves…
            foreach (self::SUFFIX_ACTIONS as $a => $suffixes) {
                if (in_array($last, $suffixes, true)) {
                    $action = $a;
                    break;
                }
            }
        }

        // Modules without a given action fall back to the closest one they have (e.g. guests have no create)
        $available = self::modules()[$best]['actions'];
        if (!in_array($action, $available, true)) {
            $action = in_array('edit', $available, true) && $action !== 'view' ? 'edit' : 'view';
        }

        return [$best, $action];
    }
}
