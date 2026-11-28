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
    ];

    private const CRUD = ['view', 'create', 'edit', 'delete'];

    /** group => [module key => [label, actions, route prefixes / exact names]] */
    public const MODULES = [
        'Rooms' => [
            'rooms'      => ['label' => 'Rooms',             'actions' => self::CRUD, 'routes' => ['admin.rooms.']],
            'room_types' => ['label' => 'Room Types',        'actions' => self::CRUD, 'routes' => ['admin.room-types.']],
            'amenities'  => ['label' => 'Amenities',         'actions' => self::CRUD, 'routes' => ['admin.amenities.']],
            'pricing'    => ['label' => 'Pricing Optimizer', 'actions' => ['view', 'edit'], 'routes' => ['admin.pricing.']],
        ],
        'Reservations' => [
            'bookings'   => ['label' => 'Bookings & Calendar', 'actions' => self::CRUD, 'routes' => ['admin.bookings.']],
        ],
        'Analytics' => [
            'analytics'  => ['label' => 'Analytics & Reports', 'actions' => ['view'], 'routes' => ['admin.analytics.']],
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
            'settings'        => ['label' => 'Settings',        'actions' => ['view', 'edit'], 'routes' => ['admin.settings.']],
        ],
    ];

    /** Routes any logged-in staff member may use (dashboard, own profile, shared image picker, helpers). */
    public const ALWAYS_ALLOWED = [
        'admin.dashboard', 'admin.profile.', 'admin.images.index', 'admin.images.save',
        'admin.seo.remove-image', 'admin.faqs.by-category',
    ];

    /** Routes only a super admin may use. */
    public const SUPER_ADMIN_ONLY = ['admin.staff.'];

    /** Exact route-name → action overrides (where the last segment is misleading). */
    private const ACTION_OVERRIDES = [
        'admin.restaurant.edit'        => 'view',   // singleton page screen
        'admin.restaurant.update'      => 'edit',
        'admin.conference.edit'        => 'view',
        'admin.conference.update'      => 'edit',
        'admin.builder.editHome'       => 'view',
        'admin.builder.editContact'    => 'view',
        'admin.builder.editPage'       => 'view',
        'admin.leads.proformas.show'   => 'view',
        'admin.leads.proformas.store'  => 'edit',
        'admin.leads.proformas.destroy'=> 'delete',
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
                $out[$key] = $def + ['group' => $group];
            }
        }
        return $out;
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
