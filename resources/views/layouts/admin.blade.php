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
            --sidebar-width: 240px;
            --topbar-h: 46px;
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
            display: flex;
            flex-direction: column;
            z-index: 999;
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
            height: var(--topbar-h);
            background-color: white;
            border-bottom: 1px solid #e0e0e0;
            display: flex;
            align-items: center;
            padding: 0 1rem;
            z-index: 500;
        }

        .main-content {
            margin-left: var(--sidebar-width);
            margin-top: var(--topbar-h);
            padding: 2rem;
            min-height: calc(100vh - var(--topbar-h));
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
        .sb-toggle { display: inline-flex; align-items: center; justify-content: center; width: 30px; height: 30px; padding: 0; border: 1px solid #e0e0e0; border-radius: 8px; background: #fff; color: #444; flex: none; }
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
        /* $bare: the page's content alone, shown inside a popup (Report a problem) */
        body.is-bare { background: #fff; }
        body.is-bare .main-content, html.sb-collapsed body.is-bare .main-content { margin: 0; padding: 14px; min-height: 0; }
    </style>
    @include('partials.swal')
    @stack('page_styles')
</head>

<body @class(['is-bare' => $bare ?? false])>
@include('partials.protect')
    @unless($bare ?? false)
    @include('admin._sidebar')

    <div class="topbar">
        <button type="button" class="sb-toggle" id="toggleSidebar" aria-label="Hide or show the menu" title="Hide / show the menu">
            <i class="bi bi-layout-sidebar-inset off"></i><i class="bi bi-layout-sidebar on"></i>
        </button>
        @include('admin._topnav')
    </div>
    @endunless

    <div class="main-content">
        @unless($bare ?? false)
        @include('admin._page-header')
        @include('admin.history._section-tabs')
        @endunless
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
        if (document.documentElement.classList.contains('sb-collapsed')) $('#toggleSidebar').attr('title', 'Show the menu');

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
<script src="{{ asset('js/ajax-lists.js') }}?v={{ @filemtime(public_path('js/ajax-lists.js')) }}"></script>
@include('partials.no-wheel-number')
</body>

</html>
