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

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/main.js'])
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