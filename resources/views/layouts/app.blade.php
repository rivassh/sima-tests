<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="rtl" data-sima-theme="light" data-sima-accent="sage">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name', 'ســـیــمـا'))</title>
    <link rel="icon" type="image/svg+xml" href="/images/brand/mark.svg">
    <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="48x48" href="/favicon-48x48.png">
    <link rel="icon" type="image/png" sizes="192x192" href="/favicon-192x192.png">
    <link rel="icon" type="image/png" sizes="512x512" href="/favicon-512x512.png">
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="{{ config('theme.brand') }}">

    @php
        $simaPrefix = rtrim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');
    @endphp
    <script>
        window.SIMA_PREFIX = @json($simaPrefix);
        window.SIMA_IS_HR = @json(auth()->user() ? (method_exists(auth()->user(), 'hasRole') && auth()->user()->hasRole(['admin', 'hr'])) : false);
        (function () {
            var nativeFetch = window.fetch ? window.fetch.bind(window) : null;
            var nativeEventSource = window.EventSource;

            function withPrefix(url) {
                var prefix = (window.SIMA_PREFIX || '').replace(/\/+$/, '');
                if (!prefix || typeof url !== 'string' || url.indexOf('/api/') !== 0) {
                    return url;
                }
                var path = window.location.pathname;
                if (path === prefix || path.indexOf(prefix + '/') === 0) {
                    return prefix + url;
                }
                return url;
            }

            if (nativeFetch) {
                window.fetch = function (input, init) {
                    return nativeFetch(withPrefix(input), init);
                };
            }

            if (nativeEventSource) {
                function PrefixedEventSource(url, config) {
                    return new nativeEventSource(withPrefix(url), config);
                }
                PrefixedEventSource.prototype = nativeEventSource.prototype;
                window.EventSource = PrefixedEventSource;
            }
        })();

        // FOUC guard: apply persisted theme/accent before first paint.
        (function () {
            var root = document.documentElement;
            try {
                var theme = localStorage.getItem('sima-theme');
                if (theme) root.setAttribute('data-sima-theme', theme);
                var accent = localStorage.getItem('sima-accent');
                if (accent) root.setAttribute('data-sima-accent', accent);
            } catch (e) {}
        })();
    </script>

    <script>
        // Toggleable frontend mock layer. Opt-in via SIMA_USE_MOCKS and forced off
        // in production (see config/app.php frontend_mocks_enabled) so fixtures are
        // never served to real users by accident.
        window.SIMA_USE_MOCKS = @json((bool) config('app.frontend_mocks_enabled'));
    </script>
    <script src="{{ rtrim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/') }}/js/mockApi.js"></script>

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/main.js'])
        @vite(['resources/js/hr-tour.js'])
    @endif

    @stack('styles')

    <style>
        /* Global: reduce motion for users who prefer it */
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
                scroll-behavior: auto !important;
            }
        }

        /* Global: focus-visible ring using brand ring token */
        a:focus-visible,
        button:focus-visible,
        input:focus-visible,
        select:focus-visible,
        textarea:focus-visible {
            outline: 3px solid var(--sima-ring-focus);
            outline-offset: 2px;
        }
    </style>
</head>
<body class="{{ $bodyClass ?? '' }}">
    @if (config('app.debug_widget_enabled'))
        @include('components.debug-widget')
    @endif

    @yield('content')

    @include('partials.theme-switcher')

    @if (config('app.clarity_enabled'))
        <script src="https://www.clarity.ms/tag/{{ config('app.clarity_project_id', 'z11bd23vsf') }}" async defer></script>
    @endif

    @stack('scripts')
</body>
</html>
