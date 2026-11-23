<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name', 'ســـیــمـا'))</title>
    <link rel="icon" type="image/svg+xml" href="/images/brand/mark.svg">
    <link rel="icon" type="image/png" sizes="32x32" href="/images/brand/icon-32.png">
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="apple-touch-icon" sizes="180x180" href="/images/brand/touch-icon-180.png">
    <link rel="manifest" href="/site.webmanifest">
    <meta name="theme-color" content="#312e81">

    @php
        // Laravel may be served under a sub-path (e.g. /sima) by the nginx
        // reverse proxy. Expose the prefix early so inline scripts can build
        // correct root-relative URLs before config.js loads at the end of body.
        $simaPrefix = rtrim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');
    @endphp
    <script>
        window.SIMA_PREFIX = @json($simaPrefix);
        window.SIMA_IS_HR = @json(auth()->user() ? (method_exists(auth()->user(), 'hasRole') && auth()->user()->hasRole(['admin', 'hr'])) : false);
        (function () {
            var nativeFetch = window.fetch ? window.fetch.bind(window) : null;
            var nativeEventSource = window.EventSource;

            // The Vue app and inline scripts call root-absolute /api/... URLs.
            // nginx mounts Sima under SIMA_PREFIX, so prefix them on Sima pages.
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
    </script>

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/main.js'])
        @vite(['resources/js/hr-tour.js'])
    @endif

    @stack('styles')
</head>
<body class="{{ $bodyClass ?? '' }}">
    @if (config('app.debug_widget_enabled'))
        @include('components.debug-widget')
    @endif

    @yield('content')

    @if (config('app.clarity_enabled'))
        <script src="https://www.clarity.ms/tag/{{ config('app.clarity_project_id', 'z11bd23vsf') }}" async defer></script>
    @endif

    @stack('scripts')
</body>
</html>