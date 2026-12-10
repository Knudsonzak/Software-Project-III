<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SmartHR | @yield('title')</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
    @vite('resources/css/app.css')
</head>
<body class="{{ auth()->check() ? 'employee-portal' : '' }}">
    @auth
        <div class="employee-shell">
            @include('partials.employee-sidebar')
            <main class="employee-main">
                <div class="employee-content">
                    @if (session('success'))
                        <div class="notice notice-success" role="status">{{ session('success') }}</div>
                    @endif
                    @if (session('error'))
                        <div class="notice notice-error" role="alert">{{ session('error') }}</div>
                    @endif
                    @yield('content')
                </div>
                <footer class="site-footer">SmartHR <span aria-hidden="true">&middot;</span> People first, always.</footer>
            </main>
        </div>
    @else
        @yield('content')
    @endauth
    @yield('scripts')
</body>
</html>