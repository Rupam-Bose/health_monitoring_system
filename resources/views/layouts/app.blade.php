<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Health Monitor') — IoT Health System</title>
    <meta name="description"
        content="Real-time IoT health monitoring dashboard showing vital signs, environment sensors, and medicine reminders.">

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Space+Grotesk:wght@500;600;700&display=swap"
        rel="stylesheet">

    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

    <!-- Lucide Icons -->
    <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>

    <link rel="stylesheet" href="{{ asset('css/dashboard.css') }}">

    @yield('head')
</head>

<body>
    <!-- Sidebar Navigation -->
    <nav class="sidebar">
        <div class="sidebar-brand">
            <div class="brand-icon">❤️</div>
            <span class="brand-text">HealthMonitor</span>
        </div>
        <ul class="nav-links">
            <li>
                <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">
                    <i data-lucide="layout-dashboard"></i>
                    <span>Dashboard</span>
                </a>
            </li>
            <li>
                <a href="{{ route('medicines') }}" class="{{ request()->routeIs('medicines') ? 'active' : '' }}">
                    <i data-lucide="pill"></i>
                    <span>Medicines</span>
                </a>
            </li>
        </ul>
        <div class="sidebar-footer">
            <div class="status-dot" id="connection-status" title="Connection Status"></div>
            <span id="status-text">Connecting...</span>
        </div>
    </nav>

    <!-- Main Content -->
    <main class="main-content">
        <header class="top-bar">
            <div>
                <h1 class="page-title">@yield('page-title', 'Dashboard')</h1>
                <p class="page-subtitle">@yield('page-subtitle', 'Real-time patient health monitoring')</p>
            </div>
            <div class="top-bar-right">
                <div class="last-update">
                    Last update: <span id="last-update-time">—</span>
                </div>
            </div>
        </header>

        @if(session('success'))
            <div class="alert alert-success">
                <i data-lucide="check-circle"></i>
                {{ session('success') }}
            </div>
        @endif

        @yield('content')
    </main>

    <script>
        // Initialize Lucide icons
        lucide.createIcons();

        // CSRF token for AJAX
        const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]').content;
    </script>

    <script src="{{ asset('js/dashboard.js') }}"></script>
    @yield('scripts')
</body>

</html>