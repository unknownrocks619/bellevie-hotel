<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('page-title', 'Dashboard') - Bellevie Hotel Admin</title>

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Playfair+Display:wght@400;700&display=swap"
        rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">

    <script>try { if (localStorage.getItem('adminSidebar') === 'hidden') document.documentElement.classList.add('sb-collapsed'); } catch (e) {}</script>
    <style>
        :root {
            --admin-gold: {{ \App\Models\Setting::get('primary_color', '#C9A227') }};
            --admin-dark: #0D1B2A;
            --sidebar-width: 260px;
        }

        * {
            font-family: 'Inter', sans-serif;
        }

        h1,
        h2,
        h3,
        h4,
        h5,
        h6 {
            font-family: 'Playfair Display', serif;
        }

        body {
            background-color: #f5f5f5;
        }

        .sidebar {
            width: var(--sidebar-width);
            background-color: var(--admin-dark);
            color: white;
            position: fixed;
            left: 0;
            top: 0;
            height: 100vh;
            overflow-y: auto;
            padding: 2rem 1.5rem;
            z-index: 999;
        }

        .sidebar-brand {
            font-family: 'Playfair Display', serif;
            font-size: 1.5rem;
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .sidebar-brand span {
            color: var(--admin-gold);
        }

        .sidebar-subtitle {
            font-size: 0.75rem;
            color: #999;
            margin-bottom: 2rem;
        }

        .nav-section-title {
            font-size: 0.75rem;
            text-transform: uppercase;
            color: #666;
            margin-top: 1.5rem;
            margin-bottom: 0.5rem;
            font-weight: 600;
        }

        .nav-link {
            color: #ccc;
            text-decoration: none;
            padding: 0.6rem 0;
            display: flex;
            align-items: center;
            border-left: 3px solid transparent;
            padding-left: 0.75rem;
            transition: all 0.3s ease;
        }

        .nav-link:hover {
            color: white;
            border-left-color: var(--admin-gold);
        }

        .nav-link.active {
            color: var(--admin-gold);
            border-left-color: var(--admin-gold);
        }

        .nav-link i {
            margin-right: 0.75rem;
            width: 1.2rem;
        }

        .badge-pending {
            background-color: #ffc107;
            color: black;
        }

        .topbar {
            position: fixed;
            top: 0;
            left: var(--sidebar-width);
            right: 0;
            height: 64px;
            background-color: white;
            border-bottom: 1px solid #e0e0e0;
            display: flex;
            align-items: center;
            padding: 0 2rem;
            z-index: 500;
        }

        .main-content {
            margin-left: var(--sidebar-width);
            margin-top: 64px;
            padding: 2rem;
            min-height: calc(100vh - 64px);
        }

        .card {
            border: none;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            margin-bottom: 1.5rem;
        }

        .card-header {
            background-color: transparent;
            border-bottom: 1px solid #e0e0e0;
            padding: 1.5rem;
            font-weight: 600;
        }

        .btn-primary {
            background-color: var(--admin-gold);
            border-color: var(--admin-gold);
        }

        .btn-primary:hover {
            background-color: #b8911d;
            border-color: #b8911d;
        }

        .table thead th {
            background-color: #f8f8f8;
            border-bottom: 1px solid #ddd;
            color: #333;
            font-weight: 600;
        }

        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 8px;
            text-align: center;
        }

        .stat-card h3 {
            font-size: 2rem;
            color: var(--admin-gold);
            margin: 0;
        }

        .stat-card p {
            color: #666;
            margin: 0.5rem 0 0 0;
        }

        /* Hide / show the menu (desktop). The choice is remembered per browser (localStorage 'adminSidebar'). */
        .sidebar { transition: transform .2s ease; }
        .topbar { transition: left .2s ease; }
        .main-content { transition: margin-left .2s ease; }
        html.sb-collapsed .sidebar { transform: translateX(-100%); box-shadow: none; }
        html.sb-collapsed .topbar { left: 0; }
        html.sb-collapsed .main-content { margin-left: 0; }
        .sb-toggle { display: inline-flex; align-items: center; justify-content: center; width: 36px; height: 36px; padding: 0; border: 1px solid #e0e0e0; border-radius: 8px; background: #fff; color: #444; flex: none; }
        .sb-toggle:hover { background: #f5f5f5; color: #000; }
        .sb-toggle .on { display: none; } html.sb-collapsed .sb-toggle .off { display: none; } html.sb-collapsed .sb-toggle .on { display: inline; }

        @media (max-width: 768px) {
            .sidebar {
                width: 0;
                overflow: hidden;
                transition: width 0.3s ease;
            }

            .sidebar.show {
                width: var(--sidebar-width);
            }

            .main-content {
                margin-left: 0;
            }

            .topbar {
                left: 0;
            }
        }
    </style>
    @include('partials.swal')
    @stack('page_styles')
</head>

<body>
@include('partials.protect')
    <div class="sidebar" id="sidebar">
        <div class="sidebar-brand">Bellevie<span>.</span></div>
        <div class="sidebar-subtitle">Hotel Management System</div>

        @php
            $__navUser = Auth::user();
            $__navShow = [];
            foreach (['Main' => ['admin.dashboard'], 'Rooms' => ['admin.rooms.index', 'admin.room-types.index', 'admin.amenities.index', 'admin.reviews.index', 'admin.pricing.index'], 'Reservations' => ['admin.bookings.index', 'admin.invoices.index', 'admin.transactions.index'], 'Client Sheet' => ['admin.sheet.index', 'admin.sheet.companies.index', 'admin.sheet-audit.index', 'admin.sheet-setup.buildings.index'], 'Analytics' => ['admin.analytics.index', 'admin.analytics.sessions', 'admin.analytics.leads'], 'CRM' => ['admin.leads.index', 'admin.guests.index', 'admin.documents.index'], 'Content' => ['admin.blog.index', 'admin.blog-categories.index', 'admin.pages.index', 'admin.gallery.index', 'admin.testimonials.index', 'admin.faqs.index', 'admin.events.index', 'admin.restaurant.edit', 'admin.conference.edit', 'admin.menus.index'], 'Inventory' => ['admin.inventory.stock.index', 'admin.inventory.items.index', 'admin.inventory.purchase-orders.index', 'admin.inventory.entries.index', 'admin.inventory.counts.index', 'admin.inventory.bar-sheet.index', 'admin.inventory.reports.index', 'admin.inventory.setup.index'], 'System' => ['admin.builder.editHome', 'admin.builder.editContact', 'admin.email-templates.index', 'admin.email-design.index', 'admin.settings.index', 'admin.companies.index']] as $__sec => $__routes) {
                $__navShow[$__sec] = collect($__routes)->contains(fn ($r) => $__navUser->canRoute($r));
            }
            $__navShow['System'] = $__navShow['System'] || $__navUser->isSuperAdmin() || $__navUser->canViewHistory();
        @endphp
        @if(!empty($__navShow['Main']))<div class="nav-section-title">Main</div>@endif
        @if($__navUser->canRoute('admin.dashboard'))
        <a href="{{ route('admin.dashboard') }}"
            class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
        @endif

        @if(!empty($__navShow['Rooms']))<div class="nav-section-title">Rooms</div>@endif
        @if($__navUser->canRoute('admin.rooms.index'))
        <a href="{{ route('admin.rooms.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.rooms.*') ? 'active' : '' }}">
            <i class="bi bi-door-closed"></i> Rooms
        </a>
        @endif
        @if($__navUser->canRoute('admin.room-types.index'))
        <a href="{{ route('admin.room-types.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.room-types.*') ? 'active' : '' }}">
            <i class="bi bi-tag"></i> Room Types
        </a>
        @endif
        @if($__navUser->canRoute('admin.amenities.index'))
        <a href="{{ route('admin.amenities.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.amenities.*') ? 'active' : '' }}">
            <i class="bi bi-stars"></i> Amenities
        </a>
        @endif
        @if($__navUser->canRoute('admin.reviews.index'))
        <a href="{{ route('admin.reviews.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.reviews.*') ? 'active' : '' }}">
            <i class="bi bi-star"></i> Guest Reviews
            @if($__pendingReviews = \App\Models\Review::where('status', 'pending')->count())
                <span class="badge rounded-pill ms-auto" style="background:#C9A227;" title="Awaiting approval">{{ $__pendingReviews }}</span>
            @endif
        </a>
        @endif
        @if($__navUser->canRoute('admin.pricing.index'))
        <a href="{{ route('admin.pricing.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.pricing.*') ? 'active' : '' }}">
            <i class="bi bi-graph-up-arrow"></i> Pricing Optimizer
        </a>
        @endif

        @if(!empty($__navShow['Reservations']))<div class="nav-section-title">Reservations</div>@endif
        @if($__navUser->canRoute('admin.bookings.index'))
        <a href="{{ route('admin.bookings.open') }}"
            class="nav-link {{ request()->routeIs('admin.bookings.*') ? 'active' : '' }}" title="Opens the list or the calendar, whichever you used last">
            <i class="bi bi-calendar-check"></i> All Bookings
            @php
                $pendingCount = \App\Models\Booking::where('status', 'pending')->count();
            @endphp
            @if ($pendingCount > 0)
                <span class="badge badge-pending ms-auto">{{ $pendingCount }}</span>
            @endif
        </a>
        @endif
        @if($__navUser->canRoute('admin.invoices.index'))
        <a href="{{ route('admin.invoices.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.invoices.*') ? 'active' : '' }}" title="Every invoice, Normalisée numbers and collated invoices">
            <i class="bi bi-receipt"></i> Invoices
            @php $__collateDue = \App\Models\Company::collationAlerts()->where('status.state', 'overdue')->count(); @endphp
            @if($__collateDue > 0)<span class="badge bg-danger ms-auto" title="Collated invoices overdue">{{ $__collateDue }}</span>@endif
        </a>
        @endif
        @if($__navUser->canRoute('admin.transactions.index'))
        <a href="{{ route('admin.transactions.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.transactions.*') ? 'active' : '' }}" title="Every payment recorded, from bookings, leads and the daily sheet">
            <i class="bi bi-cash-coin"></i> Transactions
        </a>
        @endif
        @if($__navUser->isSuperAdmin())
        <a href="{{ route('admin.amount-alerts.index') }}"
            class="nav-link {{ request()->routeIs('admin.amount-alerts.*') ? 'active' : '' }}">
            <i class="bi bi-broadcast-pin"></i> Amount Changes
            @php $alertCount = \App\Models\BookingAlert::unreviewed()->count(); @endphp
            @if($alertCount > 0)<span class="badge bg-danger ms-auto">{{ $alertCount }}</span>@endif
        </a>
        @endif

        @if(!empty($__navShow['Client Sheet']))<div class="nav-section-title">Client Sheet</div>@endif
        @foreach(App\Support\SheetNav::linksFor($__navUser) as $__l)
        <a href="{{ $__l['url'] }}" class="nav-link {{ $__l['active'] ? 'active' : '' }}" title="{{ $__l['title'] }}">
            <i class="bi {{ $__l['icon'] }}"></i> {{ $__l['label'] }}
        </a>
        @endforeach

        @if(!empty($__navShow['Analytics']))<div class="nav-section-title">Analytics</div>@endif
        @if($__navUser->canRoute('admin.analytics.index'))
        <a href="{{ route('admin.analytics.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.analytics.index') ? 'active' : '' }}">
            <i class="bi bi-bar-chart-line"></i> Traffic Overview
        </a>
        @endif
        @if($__navUser->canRoute('admin.analytics.sessions'))
        <a href="{{ route('admin.analytics.sessions', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.analytics.sessions*') ? 'active' : '' }}">
            <i class="bi bi-person-lines-fill"></i> Visitor Sessions
        </a>
        @endif
        @if($__navUser->canRoute('admin.analytics.leads'))
        <a href="{{ route('admin.analytics.leads', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.analytics.leads') ? 'active' : '' }}">
            <i class="bi bi-pie-chart"></i> Lead Report
            @if($__navUser->isSuperAdmin() && ($diffCount = \App\Models\InvoiceDisparity::where('status', 'open')->count()))<span class="badge bg-danger ms-auto" title="Invoices that differ from their proforma">{{ $diffCount }}</span>@endif
        </a>
        @endif

        @if(!empty($__navShow['CRM']))<div class="nav-section-title">CRM</div>@endif
        @if($__navUser->canRoute('admin.leads.index'))
        <a href="{{ route('admin.leads.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.leads.*') ? 'active' : '' }}">
            <i class="bi bi-funnel"></i> Leads &amp; Enquiries
            @php
                $leadAttention = \App\Models\Lead::visibleTo(auth()->user())->needsAttention()->count();
            @endphp
            @if ($leadAttention > 0)
                <span class="badge bg-danger ms-auto" title="Need follow-up">{{ $leadAttention }}</span>
            @endif
        </a>
        @endif
        @if($__navUser->canRoute('admin.guests.index'))
        <a href="{{ route('admin.guests.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.guests.*') ? 'active' : '' }}">
            <i class="bi bi-people"></i> Guests
        </a>
        @endif
        @if($__navUser->canRoute('admin.documents.index'))
        <a href="{{ route('admin.documents.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.documents.*') ? 'active' : '' }}">
            <i class="bi bi-file-earmark-text"></i> Documents
        </a>
        @endif

        @if(!empty($__navShow['Content']))<div class="nav-section-title">Content</div>@endif
        @if($__navUser->canRoute('admin.blog.index'))
        <a href="{{ route('admin.blog.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.blog.*') ? 'active' : '' }}">
            <i class="bi bi-file-text"></i> Blog
        </a>
        @endif
        @if($__navUser->canRoute('admin.blog-categories.index'))
        <a href="{{ route('admin.blog-categories.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.blog-categories.*') ? 'active' : '' }}">
            <i class="bi bi-tags"></i> Blog Categories
        </a>
        @endif
        @if($__navUser->canRoute('admin.pages.index'))
        <a href="{{ route('admin.pages.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.pages.*') ? 'active' : '' }}">
            <i class="bi bi-file-earmark"></i> Pages
        </a>
        @endif
        @if($__navUser->canRoute('admin.gallery.index'))
        <a href="{{ route('admin.gallery.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.gallery.*') ? 'active' : '' }}">
            <i class="bi bi-image"></i> Gallery
        </a>
        @endif
        @if($__navUser->canRoute('admin.testimonials.index'))
        <a href="{{ route('admin.testimonials.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.testimonials.*') ? 'active' : '' }}">
            <i class="bi bi-chat-quote"></i> Testimonials
        </a>
        @endif
        @if($__navUser->canRoute('admin.faqs.index'))
        <a href="{{ route('admin.faqs.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.faqs.*') ? 'active' : '' }}">
            <i class="bi bi-question-circle"></i> FAQ
        </a>
        @endif
        @if($__navUser->canRoute('admin.events.index'))
        <a href="{{ route('admin.events.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.events.*') ? 'active' : '' }}">
            <i class="bi bi-calendar-event"></i> Events &amp; Conferences
        </a>
        @endif
        @if($__navUser->canRoute('admin.restaurant.edit'))
        <a href="{{ route('admin.restaurant.edit') }}"
            class="nav-link {{ request()->routeIs('admin.restaurant.*') ? 'active' : '' }}">
            <i class="bi bi-egg-fried"></i> Restaurant
        </a>
        @endif
        @if($__navUser->canRoute('admin.conference.edit'))
        <a href="{{ route('admin.conference.edit') }}"
            class="nav-link {{ request()->routeIs('admin.conference.*') || request()->routeIs('admin.conference-inquiries.*') ? 'active' : '' }}">
            <i class="bi bi-easel"></i> Conference Hall
        </a>
        @endif
        @if($__navUser->canRoute('admin.menus.index'))
        <a href="{{ route('admin.menus.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.menus.*') ? 'active' : '' }}">
            <i class="bi bi-list"></i> Menus
        </a>
        @endif

        @if(!empty($__navShow['Inventory']))<div class="nav-section-title">Inventory</div>@endif
        @foreach (\App\Support\InventoryNav::linksFor($__navUser) as $__l)
            <a href="{{ $__l['url'] }}" class="nav-link {{ $__l['active'] ? 'active' : '' }}">
                <i class="bi {{ $__l['icon'] }}"></i> {{ $__l['label'] }}
                @if($__l['badge'])<span class="badge ms-auto" style="background:{{ $__l['badge_color'] }};" title="{{ $__l['badge_title'] }}">{{ $__l['badge'] }}</span>@endif
            </a>
        @endforeach

        @if(!empty($__navShow['System']))<div class="nav-section-title">System</div>@endif
        @if($__navUser->canRoute('admin.builder.editHome'))
        <a href="{{ route('admin.builder.editHome') }}"
            class="nav-link {{ request()->is('admin/home/builder') ? 'active' : '' }}">
            <i class="bi bi-grid-1x2"></i> Page Builder
        </a>
        @endif
        @if($__navUser->canRoute('admin.builder.editContact'))
        <a href="{{ route('admin.builder.editContact') }}"
            class="nav-link {{ request()->is('admin/contact/builder') ? 'active' : '' }}">
            <i class="bi bi-envelope-paper"></i> Contact Page
        </a>
        @endif
        @if($__navUser->canRoute('admin.email-templates.index'))
        <a href="{{ route('admin.email-templates.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.email-templates.*') ? 'active' : '' }}">
            <i class="bi bi-envelope-paper"></i> Email Templates
        </a>
        @endif
        @if($__navUser->canRoute('admin.email-design.index'))
        <a href="{{ route('admin.email-design.index') }}"
            class="nav-link {{ request()->routeIs('admin.email-design.*') ? 'active' : '' }}">
            <i class="bi bi-palette"></i> Email Design
        </a>
        @endif
        @if($__navUser->canRoute('admin.companies.index'))
        <a href="{{ route('admin.companies.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.companies.*') ? 'active' : '' }}">
            <i class="bi bi-buildings"></i> Companies
        </a>
        @endif
        @if($__navUser->canRoute('admin.settings.index'))
        <a href="{{ route('admin.settings.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.settings.*') ? 'active' : '' }}">
            <i class="bi bi-gear"></i> Settings
        </a>
        @endif
        @if($__navUser->canViewHistory())
        <a href="{{ route('admin.history.index') }}"
            class="nav-link {{ request()->routeIs('admin.history.*') && !request('module') ? 'active' : '' }}">
            <i class="bi bi-clock-history"></i> History
        </a>
        @endif
        @if($__navUser->isSuperAdmin())
        <a href="{{ route('admin.staff.index', ['restore' => 1]) }}"
            class="nav-link {{ request()->routeIs('admin.staff.*') ? 'active' : '' }}">
            <i class="bi bi-person-badge"></i> Staffs
            @if($__navUser->isSuperAdmin() && ($__blockedStaff = \App\Models\User::whereNotNull('blocked_at')->count()))<span class="badge bg-secondary ms-auto" title="Blocked usernames">{{ $__blockedStaff }}</span>@endif
        </a>
        <a href="{{ route('admin.device-approvals.index') }}"
            class="nav-link {{ request()->routeIs('admin.device-approvals.*') ? 'active' : '' }}" title="Staff signing in from a new computer">
            <i class="bi bi-pc-display"></i> Device approvals
            @php $__daCount = \App\Services\UsernameLogin::waitingCount(); @endphp
            <span class="badge bg-danger ms-auto" data-da-badge @if(!$__daCount) hidden @endif>{{ $__daCount }}</span>
        </a>
        @endif

        <a href="{{ route('home') }}" class="nav-link" target="_blank">
            <i class="bi bi-globe"></i> View Website
        </a>

        <hr style="margin-top: 2rem; border-color: #333;">

        <div style="margin-top: 2rem; padding-top: 2rem; border-top: 1px solid #333;">
            <p style="font-size: 0.85rem; color: #999; margin: 0 0 0.5rem 0;">Logged in as</p>
            <p style="color: white; margin: 0 0 0.25rem 0; font-weight: 600;">{{ Auth::user()->name }}</p>
            <p style="font-size: 0.75rem; color: #C9A227; margin: 0 0 0.75rem 0;">{{ Auth::user()->role_label }}</p>
            <a href="{{ route('admin.profile.edit') }}" class="btn btn-sm btn-outline-light w-100 mb-2 {{ request()->routeIs('admin.profile.*') ? 'active' : '' }}">
                <i class="bi bi-person-gear me-1"></i> My Account
            </a>
            <form action="{{ route('admin.logout') }}" method="POST" style="margin: 0;">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-danger w-100">Logout</button>
            </form>
        </div>
    </div>

    <div class="topbar">
        <button type="button" class="sb-toggle" id="toggleSidebar" aria-label="Hide or show the menu" title="Hide / show the menu">
            <i class="bi bi-layout-sidebar-inset off"></i><i class="bi bi-layout-sidebar on"></i>
        </button>
        <h5 class="ms-3 mb-0 text-nowrap">@yield('page-title', 'Dashboard')</h5>
        @include('admin._topnav')
    </div>

    <div class="main-content">
        @include('admin.history._section-tabs')
        @yield('content')
    </div>

    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <script>
        // Phones: the menu slides in over the page. Larger screens: it is hidden to give the content the full width, and the choice is remembered.
        $('#toggleSidebar').click(function() {
            if (window.matchMedia('(max-width: 768px)').matches) {
                $('#sidebar').toggleClass('show');
                return;
            }
            var hidden = document.documentElement.classList.toggle('sb-collapsed');
            try { localStorage.setItem('adminSidebar', hidden ? 'hidden' : 'shown'); } catch (e) {}
            this.title = hidden ? 'Show the menu' : 'Hide the menu';
            setTimeout(function() { window.dispatchEvent(new Event('resize')); }, 260);   // tables and charts re-measure
        });
        if (document.documentElement.classList.contains('sb-collapsed')) document.getElementById('toggleSidebar').title = 'Show the menu';

        flatpickr(".datepicker", {
            dateFormat: "Y-m-d"
        });

        $(document).ready(function() {
            $('.datatable').DataTable({
                responsive: true,
                pageLength: 15
            });
        });
    </script>

    {{-- Notices: success as a toast, problems as a pop-up the user has to close --}}
    <script>
        (function () {
            if (!window.Swal) return;
            var errors = @json($errors->all()), error = @json(\App\Support\Contact::text(session('error'))), success = @json(\App\Support\Contact::text(session('success')));
            if (error) errors = errors.concat(error);
            if (errors.length) {
                var list = document.createElement('ul');
                list.className = 'text-start mb-0';
                errors.forEach(function (m) { var li = document.createElement('li'); li.textContent = m; list.appendChild(li); });
                if (errors.length === 1) appPopup({ icon: 'error', title: 'Please check', text: errors[0] });
                else appPopup({ icon: 'error', title: 'Please check', html: list });
            } else if (success) {
                appToast(success);
            }
        })();
    </script>

    {{-- Image picker modal and shared JS — always rendered at body level --}}
    @stack('modals')
    @if(auth()->check() && auth()->user()->isSuperAdmin())
    <script>
    // Waiting device approvals (username accounts): keep the sidebar count fresh.
    (function () {
        const badges = document.querySelectorAll('[data-da-badge]');
        if (!badges.length) return;
        setInterval(async () => {
            if (document.hidden) return;
            try {
                const r = await fetch(@json(route('admin.device-approvals.count')), {headers: {'Accept': 'application/json'}, credentials: 'same-origin'});
                const d = await r.json();
                badges.forEach(b => { b.textContent = d.count; b.hidden = !d.count; });
            } catch (e) {}
        }, 30000);
    })();
    </script>
    @endif
    @stack('page_script')
@include('partials.no-wheel-number')
</body>

</html>
