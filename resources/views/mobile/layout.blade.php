<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#667266">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <link rel="manifest" href="/manifest.json?v=5">
    <link rel="icon" href="/favicon.png?v=5" type="image/png">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png?v=5">
    <title>@yield('title', 'InfraHub') — InfraHub</title>
    <link rel="stylesheet" href="/css/field.css?v={{ filemtime(public_path('css/field.css')) }}">
</head>
<body>
@hasSection('bare')
    @yield('bare')
@else
    <main>
        @section('top')
            <header class="top">
                <a class="sq" href="@yield('back', '/mobile')" aria-label="Back"><svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg></a>
                <h1>@yield('title')</h1>
                @yield('action')
            </header>
        @show
        <div id="outbox"></div>
        @yield('content')
    </main>
    <nav class="nav" aria-label="Main"><div>
        @foreach ([
            'home' => ['/mobile', 'Home', 'M3 11l9-8 9 8M5 9.5V21h5v-6h4v6h5V9.5'],
            'tasks' => ['/mobile/tasks', 'Tasks', 'M9 4H5v17h14V4h-4M9 2.5h6v3H9zM8.5 11l1.5 1.5 3-3M8.5 17h7'],
            'report' => ['/mobile/report', 'Report', 'M4 8h3.5L9 5.5h6L16.5 8H20v11H4zM12 16.5a3.2 3.2 0 100-6.4 3.2 3.2 0 000 6.4z'],
            'team' => ['/mobile/attendance', 'Team', 'M9 11a3.5 3.5 0 100-7 3.5 3.5 0 000 7zM2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6M16 4.3a3.5 3.5 0 010 6.4M18 14.4c2.2.9 3.5 2.9 3.5 5.6'],
            'profile' => ['/mobile/profile', 'Me', 'M12 11a4 4 0 100-8 4 4 0 000 8zM4.5 21c0-4.2 3.3-7 7.5-7s7.5 2.8 7.5 7'],
        ] as $key => [$href, $label, $path])
            <a href="{{ $href }}" @if (($active ?? '') === $key) aria-current="page" @endif><svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg>{{ $label }}</a>
        @endforeach
    </div></nav>
@endif
    <div id="toast" class="toast" role="status" hidden></div>
    <script src="/js/field.js?v={{ filemtime(public_path('js/field.js')) }}"></script>
    <script>if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {});</script>
    @stack('scripts')
</body>
</html>
