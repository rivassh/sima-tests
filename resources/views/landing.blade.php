<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <meta name="theme-color" content="{{ config('theme.brand') }}">
    <meta name="description" content="ســـیــمـا؛ دستیار هوشمند منابع انسانی، تحلیل داده و اتوماسیون سازمانی.">
    <title>ســـیــمـا — دستیار هوشمند منابع انسانی و تحلیل داده</title>
    <link rel="icon" type="image/svg+xml" href="{{ url('/images/brand/mark.svg') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ url('/favicon-16x16.png') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ url('/favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="48x48" href="{{ url('/favicon-48x48.png') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ url('/favicon-192x192.png') }}">
    <link rel="icon" type="image/png" sizes="512x512" href="{{ url('/favicon-512x512.png') }}">
    <link rel="icon" href="{{ url('/favicon.ico') }}" sizes="any">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ url('/apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ url('/manifest.webmanifest') }}">
    <style>
        :root {
            --brand: var(--sima-brand, {{ config('theme.brand') }});
            --brand-strong: color-mix(in srgb, var(--sima-brand), #2E7D5C 50%);
            --brand-soft: var(--sima-brand-soft, #EAF1E3);
            --bg: var(--sima-bg, #F7F9F6);
            --surface: var(--sima-surface, #FFFFFF);
            --text: var(--sima-text, #293E34);
            --muted: var(--sima-muted, #62705C);
            --border: var(--sima-border, #DFE5D9);
            --ring: color-mix(in srgb, var(--sima-brand), transparent 40%);
            --grad-1: var(--sima-brand);
            --grad-2: #4A9E7D;
            --grad-3: #8A9E7D;
            --shadow-sm: 0 1px 3px color-mix(in srgb, var(--sima-text), transparent 94%);
            --shadow-md: 0 18px 50px color-mix(in srgb, var(--sima-text), transparent 88%);
            --radius: 18px;
        }

        *,
        *::before,
        *::after {
            box-sizing: border-box;
        }

        html {
            -webkit-text-size-adjust: 100%;
        }

        body {
            margin: 0;
            min-height: 100vh;
            min-height: 100svh;
            overflow-x: hidden;
            background: var(--sima-bg);
            color: var(--sima-text);
            font-family: Vazirmatn, "Segoe UI", Tahoma, "Iranian Sans", system-ui, sans-serif;
            font-size: 16px;
            line-height: 1.75;
        }

        a {
            color: inherit;
        }

        img,
        svg {
            max-width: 100%;
        }

        .container {
            width: min(1200px, 100%);
            margin-inline: auto;
            padding-inline: clamp(1rem, 4vw, 2rem);
        }

        .landing-bg {
            position: fixed;
            inset: 0;
            z-index: 0;
            overflow: hidden;
            pointer-events: none;
            background:
                radial-gradient(circle at 15% 10%, color-mix(in srgb, var(--sima-brand), transparent 82%), transparent 35%),
                radial-gradient(circle at 85% 20%, color-mix(in srgb, var(--grad-2), transparent 84%), transparent 32%),
                radial-gradient(circle at 50% 90%, color-mix(in srgb, var(--grad-3), transparent 82%), transparent 38%),
                linear-gradient(180deg, var(--sima-bg) 0%, var(--sima-brand-soft) 55%, var(--sima-bg) 100%);
        }

        .landing-video {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            opacity: .28;
            filter: saturate(.9);
        }

        .landing-bg::after {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(180deg, rgba(248, 250, 252, .35), rgba(15, 23, 42, .25));
        }

        .blob {
            position: absolute;
            border-radius: 50%;
            filter: blur(80px);
            opacity: .55;
            will-change: transform;
        }

            .blob-1 {
                width: 420px;
                height: 420px;
                inset-inline-start: -120px;
                top: -80px;
                background: var(--sima-brand);
                animation: drift-1 18s ease-in-out infinite alternate;
            }

            .blob-2 {
                width: 360px;
                height: 360px;
                inset-inline-end: -80px;
                top: 18%;
                background: var(--grad-2);
                animation: drift-2 22s ease-in-out infinite alternate;
            }

            .blob-3 {
                width: 460px;
                height: 460px;
                inset-inline-start: 35%;
                bottom: -180px;
                background: var(--grad-3);
                animation: drift-3 26s ease-in-out infinite alternate;
            }

        .site-header {
            position: sticky;
            top: 0;
            z-index: 50;
            background: rgba(255, 255, 255, .72);
            border-bottom: 1px solid rgba(226, 232, 240, .8);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
        }

        .header-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            min-height: 72px;
            gap: 1rem;
            padding-block: .75rem;
        }

        .brand {
            display: inline-flex;
            align-items: center;
            gap: .65rem;
            text-decoration: none;
            color: var(--sima-text);
        }

        .brand img {
            display: block;
            width: 38px;
            height: 38px;
            border-radius: 12px;
        }

        .brand-word {
            color: var(--sima-brand);
            font-size: 1.2rem;
            font-weight: 800;
            letter-spacing: .5px;
        }

        .nav {
            display: flex;
            align-items: center;
            gap: .25rem;
            flex-wrap: wrap;
        }

        .nav a {
            padding: .5rem .75rem;
            border-radius: 10px;
            color: var(--sima-muted);
            font-size: .9rem;
            text-decoration: none;
            transition: background-color .2s ease, color .2s ease;
        }

        .nav a:hover {
            background: var(--sima-brand-soft);
            color: var(--sima-brand);
        }

        .nav .nav-login {
            padding: .55rem .95rem;
            background: var(--sima-brand);
            color: #ffffff;
            font-weight: 700;
        }

        .nav .nav-login:hover {
            background: var(--brand-strong);
            color: #ffffff;
        }

        main {
            position: relative;
            z-index: 1;
        }

        .hero {
            padding-block: clamp(4rem, 10vw, 8rem) clamp(3rem, 8vw, 6rem);
            text-align: center;
        }

        .eyebrow {
            display: inline-flex;
            align-items: center;
            gap: .5rem;
            margin: 0;
            padding: .4rem .8rem;
            border: 1px solid color-mix(in srgb, var(--sima-brand), transparent 40%);
            border-radius: 999px;
            background: color-mix(in srgb, var(--sima-surface), transparent 10%);
            color: var(--brand-strong);
            font-size: .85rem;
            font-weight: 700;
        }

        .hero-title {
            margin: 1rem 0 .75rem;
            color: var(--sima-brand);
            font-size: clamp(3rem, 10vw, 6.5rem);
            line-height: 1.05;
            letter-spacing: -1px;
            font-weight: 900;
        }

        .hero-lede {
            max-width: 680px;
            margin-inline: auto;
            color: var(--sima-muted);
            font-size: clamp(1rem, 2vw, 1.2rem);
        }

        .hero-actions {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: .75rem;
            margin-top: 2rem;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 48px;
            padding: .7rem 1.2rem;
            border: 1px solid transparent;
            border-radius: 14px;
            font: inherit;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: transform .2s ease, box-shadow .2s ease, background-color .2s ease, border-color .2s ease;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--sima-brand), var(--brand-strong));
            color: #ffffff;
            box-shadow: 0 12px 30px color-mix(in srgb, var(--sima-text), transparent 72%);
        }

        .btn-secondary {
            background: rgba(255, 255, 255, .82);
            border-color: var(--sima-border);
            color: var(--sima-text);
            box-shadow: var(--shadow-sm);
        }

        .section {
            padding-block: clamp(2.5rem, 6vw, 5rem);
            scroll-margin-top: 5rem;
        }

        .section-head {
            max-width: 720px;
            margin-bottom: 2rem;
        }

        .section-title {
            margin: 0 0 .5rem;
            font-size: clamp(1.5rem, 3vw, 2.25rem);
            line-height: 1.25;
        }

        .section-sub {
            margin: 0;
            color: var(--sima-muted);
        }

        .persona-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(240px, 100%), 1fr));
            gap: 1rem;
        }

        .persona-card {
            position: relative;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            padding: 1.25rem;
            border: 1px solid color-mix(in srgb, var(--sima-border), transparent 10%);
            border-radius: var(--radius);
            background: color-mix(in srgb, var(--sima-surface), transparent 22%);
            box-shadow: var(--shadow-sm);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            transition: transform .25s ease, box-shadow .25s ease, border-color .25s ease;
            animation: fade-up .6s ease both;
            animation-delay: calc(var(--i) * 80ms);
        }

        .persona-card::before {
            content: "";
            position: absolute;
            inset-block-start: 0;
            inset-inline: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--grad-1), var(--grad-2), var(--grad-3));
            opacity: .8;
        }

        .persona-link {
            display: flex;
            flex-direction: column;
            height: 100%;
            text-decoration: none;
            color: inherit;
        }

        .persona-card.is-disabled {
            opacity: .62;
            filter: saturate(.6);
            box-shadow: none;
        }

        .persona-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .5rem;
            margin-bottom: .9rem;
        }

        .persona-icon {
            display: grid;
            place-items: center;
            width: 44px;
            height: 44px;
            border-radius: 14px;
            background: var(--sima-brand-soft);
            color: var(--sima-brand);
        }

        .persona-icon svg {
            width: 24px;
            height: 24px;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            padding: .2rem .55rem;
            border-radius: 999px;
            font-size: .72rem;
            font-weight: 700;
            white-space: nowrap;
        }

        .badge-soon {
            border: 1px solid #fde68a;
            background: #fef3c7;
            color: #92400e;
        }

        .badge-external {
            border: 1px solid #a5f3fc;
            background: #ecfeff;
            color: #155e75;
        }

        .persona-title {
            margin: 0 0 .35rem;
            font-size: 1.05rem;
            line-height: 1.4;
        }

        .persona-desc {
            flex: 1;
            margin: 0 0 1rem;
            color: var(--sima-muted);
            font-size: .9rem;
        }

        .persona-cta {
            display: inline-flex;
            align-items: center;
            gap: .35rem;
            margin-top: auto;
            color: var(--sima-brand);
            font-weight: 700;
            font-size: .9rem;
        }

        .persona-cta.is-muted {
            color: var(--sima-muted);
        }

        .feature-list {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(220px, 100%), 1fr));
            gap: 1rem;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .feature-panel {
            padding: clamp(1rem, 3vw, 1.5rem);
            border: 1px solid rgba(255, 255, 255, .14);
            border-radius: 22px;
            background: rgba(15, 23, 42, .55);
            box-shadow: var(--shadow-md);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
        }

        .feature-panel .feature-item {
            border-color: rgba(255, 255, 255, .12);
            background: rgba(255, 255, 255, .08);
        }

        .feature-panel .feature-icon {
            background: rgba(99, 102, 241, .28);
            color: #c7d2fe;
        }

        .feature-panel strong {
            color: #ffffff;
        }

        .feature-item {
            display: flex;
            align-items: flex-start;
            gap: .75rem;
            padding: 1rem;
            border: 1px solid color-mix(in srgb, var(--sima-border), transparent 12%);
            border-radius: 14px;
            background: color-mix(in srgb, var(--sima-surface), transparent 30%);
        }

        .feature-icon {
            display: grid;
            place-items: center;
            flex: 0 0 38px;
            width: 38px;
            height: 38px;
            border-radius: 12px;
            background: var(--sima-brand-soft);
            color: var(--sima-brand);
        }

        .feature-icon svg {
            width: 20px;
            height: 20px;
        }

        .feature-item strong {
            display: block;
            font-size: .95rem;
        }

        .feature-copy span {
            display: block;
            color: var(--sima-muted);
            font-size: .82rem;
        }

        .feature-panel .feature-copy span {
            color: #cbd5e1;
        }

        .site-footer {
            position: relative;
            z-index: 1;
            margin-top: 3rem;
            padding-block: 2.5rem;
            scroll-margin-top: 5rem;
            background: rgba(15, 23, 42, .96);
            color: #e2e8f0;
        }

        .footer-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1.5rem;
            flex-wrap: wrap;
        }

        .footer-brand {
            display: inline-flex;
            align-items: center;
            gap: .6rem;
            color: #ffffff;
            font-weight: 800;
            text-decoration: none;
        }

        .footer-brand img {
            width: 34px;
            height: 34px;
            border-radius: 10px;
        }

        .footer-brand .brand-word {
            color: color-mix(in srgb, var(--sima-text), transparent 30%);
        }

        .footer-links {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .footer-links a {
            color: color-mix(in srgb, var(--sima-text), transparent 25%);
            font-size: .9rem;
            text-decoration: none;
        }

        .footer-links a:hover {
            color: color-mix(in srgb, var(--sima-text), transparent 10%);
        }

        .copyright {
            margin: 0;
            color: var(--sima-muted);
            font-size: .85rem;
        }

        .skip-link {
            position: fixed;
            inset-block-start: -100px;
            inset-inline-start: 1rem;
            z-index: 100;
            padding: .7rem 1rem;
            border-radius: 10px;
            background: var(--sima-brand);
            color: #ffffff;
            text-decoration: none;
            transition: inset-block-start .2s ease;
        }

        .skip-link:focus {
            inset-block-start: 1rem;
        }

        a:focus-visible,
        button:focus-visible {
            outline: 3px solid var(--sima-brand);
            outline-offset: 3px;
        }

        @supports (background-clip: text) or (-webkit-background-clip: text) {
            .hero-title {
                background: linear-gradient(120deg, var(--sima-brand) 0%, var(--grad-2) 55%, var(--grad-3) 100%);
                -webkit-background-clip: text;
                background-clip: text;
                color: transparent;
            }
        }

        @supports not ((backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px))) {
            .site-header {
                background: rgba(255, 255, 255, .96);
            }

            .persona-card {
                background: #ffffff;
            }

            .feature-panel {
                background: rgba(15, 23, 42, .92);
            }
        }

        @media (hover: hover) {
            .persona-card:hover {
                border-color: color-mix(in srgb, var(--sima-brand), transparent 40%);
                box-shadow: var(--shadow-md);
                transform: perspective(900px) translateY(-6px) rotateX(2deg);
            }

            .persona-card.is-disabled:hover {
                border-color: rgba(226, 232, 240, .9);
                box-shadow: none;
                transform: none;
            }

            .btn-primary:hover {
                box-shadow: 0 18px 38px rgba(79, 70, 229, .34);
                transform: translateY(-2px);
            }

            .btn-secondary:hover {
                border-color: color-mix(in srgb, var(--sima-brand), transparent 40%);
                background: #ffffff;
            }
        }

        @media (max-width: 640px) {
            .header-inner {
                min-height: 64px;
            }

            .nav a:not(.nav-login) {
                display: none;
            }

            .footer-inner {
                align-items: flex-start;
                flex-direction: column;
            }
        }

        @media (prefers-reduced-motion: no-preference) {
            html {
                scroll-behavior: smooth;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            *,
            *::before,
            *::after {
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: .01ms !important;
                scroll-behavior: auto !important;
            }

            .landing-video {
                display: none;
            }

            .persona-card {
                opacity: 1;
                transform: none;
            }
        }

        @keyframes fade-up {
            from {
                opacity: 0;
                transform: translateY(18px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes drift-1 {
            from {
                transform: translate3d(0, 0, 0) scale(1);
            }

            to {
                transform: translate3d(40px, 30px, 0) scale(1.08);
            }
        }

        @keyframes drift-2 {
            from {
                transform: translate3d(0, 0, 0) scale(1);
            }

            to {
                transform: translate3d(-50px, 40px, 0) scale(1.12);
            }
        }

        @keyframes drift-3 {
            from {
                transform: translate3d(0, 0, 0) scale(1);
            }

            to {
                transform: translate3d(30px, -40px, 0) scale(1.06);
            }
        }
    </style>
</head>
<body class="landing-body">
    <a class="skip-link" href="#main">پرش به محتوا</a>

    <div class="landing-bg" aria-hidden="true">
        <video class="landing-video" autoplay muted loop playsinline preload="metadata">
            <source src="{{ url('/videos/landing.mp4') }}" type="video/mp4">
        </video>
        <span class="blob blob-1"></span>
        <span class="blob blob-2"></span>
        <span class="blob blob-3"></span>
    </div>

    <header class="site-header">
        <div class="container header-inner">
            <a class="brand" href="{{ url('/') }}" aria-label="ســـیــمـا، صفحه اصلی">
                <img src="{{ url('/images/brand/logo-icon.png') }}" alt="" width="38" height="38">
                <span class="brand-word">ســـیــمـا</span>
            </a>

            <nav class="nav" aria-label="ناوبری اصلی">
                <a href="#about">درباره</a>
                <a class="nav-login" href="{{ url('/chat') }}">ورود</a>
                <a href="#contact">تماس</a>
            </nav>
        </div>
    </header>

    <main id="main">
        <section class="hero container" aria-labelledby="hero-title">
            <p class="eyebrow">دستیار هوشمند سازمان شما</p>
            <h1 class="hero-title" id="hero-title">ســـیــمـا</h1>
            <p class="hero-lede">
                ســـیــمـا کمک می‌کند سریع‌تر استخدام کنید، بهتر تصمیم بگیرید
                و کارهای تکراری را کنار بگذارید.
            </p>
            <div class="hero-actions">
                <a class="btn btn-primary" href="{{ url('/chat') }}">شروع گفتگو</a>
                <a class="btn btn-secondary" href="{{ url('/hr/dashboard') }}">داشبورد</a>
            </div>
        </section>

        <section class="section container" id="personas" aria-labelledby="personas-title">
            <div class="section-head">
                <h2 class="section-title" id="personas-title">برای هر کار، یک مسیر</h2>
                <p class="section-sub">کافی است مسیر خودتان را انتخاب کنید.</p>
            </div>

            @php
                $taskDashboardUrl = config('landing.task_dashboard_url');
                $taskDashboardUrl = is_string($taskDashboardUrl) && preg_match('#^https?://#i', $taskDashboardUrl)
                    ? $taskDashboardUrl
                    : null;

                $personas = [
                    [
                        'title' => 'دستیار هوش مصنوعی',
                        'desc' => 'همان پاسخی که لازم دارید، از منابع خودتان.',
                        'href' => url('/chat'),
                        'state' => 'real',
                        'external' => false,
                        'icon' => 'chat',
                    ],
                    [
                        'title' => 'داشبورد منابع انسانی',
                        'desc' => 'همه چیز درباره استخدام و تیم، در یک نگاه.',
                        'href' => url('/hr/dashboard'),
                        'state' => 'real',
                        'external' => false,
                        'icon' => 'users',
                    ],
                    [
                        'title' => 'تحلیل داده و ETL',
                        'desc' => 'داده‌هایتان را جمع کنید و به تصمیم تبدیل کنید.',
                        'href' => '#',
                        'state' => 'soon',
                        'external' => false,
                        'icon' => 'chart',
                    ],
                    [
                        'title' => 'داشبورد تسک/سوارم',
                        'desc' => 'کارهای فنی و عامل‌ها را از یک جا ببینید.',
                        'href' => $taskDashboardUrl ?: '#',
                        'state' => filled($taskDashboardUrl) ? 'real' : 'soon',
                        'external' => true,
                        'icon' => 'workflow',
                    ],
                    [
                        'title' => 'پروژه OMR',
                        'desc' => 'فضای اختصاصی پروژه OMR.',
                        'href' => '#',
                        'state' => 'soon',
                        'external' => false,
                        'icon' => 'cube',
                    ],
                ];
            @endphp

            <div class="persona-grid">
                @foreach ($personas as $persona)
                    @if ($persona['state'] === 'real')
                        <article class="persona-card" style="--i: {{ $loop->index }}">
                            <a class="persona-link" href="{{ $persona['href'] }}" @if ($persona['external']) target="_blank" rel="noopener noreferrer" @endif>
                                <div class="persona-top">
                                    <span class="persona-icon" aria-hidden="true">
                                        @switch($persona['icon'])
                                            @case('chat')
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                                                    <path d="M21 12a8 8 0 0 1-8 8H7l-4 3v-7a8 8 0 1 1 18-4Z"></path>
                                                </svg>
                                                @break

                                            @case('users')
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                                                    <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path>
                                                    <circle cx="9" cy="7" r="4"></circle>
                                                    <path d="M22 21v-2a4 4 0 0 0-3-3.87"></path>
                                                    <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                                                </svg>
                                                @break

                                            @case('workflow')
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                                                    <rect x="3" y="3" width="6" height="6" rx="1"></rect>
                                                    <rect x="15" y="15" width="6" height="6" rx="1"></rect>
                                                    <path d="M9 6h6a3 3 0 0 1 3 3v6"></path>
                                                </svg>
                                                @break
                                        @endswitch
                                    </span>

                                    @if ($persona['external'])
                                        <span class="badge badge-external">خارجی</span>
                                    @endif
                                </div>

                                <h3 class="persona-title">{{ $persona['title'] }}</h3>
                                <p class="persona-desc">{{ $persona['desc'] }}</p>
                                <span class="persona-cta">باز کردن ←</span>
                            </a>
                        </article>
                    @else
                        <article class="persona-card is-disabled" style="--i: {{ $loop->index }}" aria-disabled="true">
                            <div class="persona-link">
                                <div class="persona-top">
                                    <span class="persona-icon" aria-hidden="true">
                                        @switch($persona['icon'])
                                            @case('chart')
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                                                    <path d="M3 3v18h18"></path>
                                                    <path d="M7 16v-3"></path>
                                                    <path d="M12 16V8"></path>
                                                    <path d="M17 16v-5"></path>
                                                </svg>
                                                @break

                                            @case('workflow')
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                                                    <rect x="3" y="3" width="6" height="6" rx="1"></rect>
                                                    <rect x="15" y="15" width="6" height="6" rx="1"></rect>
                                                    <path d="M9 6h6a3 3 0 0 1 3 3v6"></path>
                                                </svg>
                                                @break

                                            @case('cube')
                                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                                                    <path d="m12 2 9 5v10l-9 5-9-5V7l9-5Z"></path>
                                                    <path d="m3 7 9 5 9-5"></path>
                                                    <path d="M12 12v10"></path>
                                                </svg>
                                                @break
                                        @endswitch
                                    </span>

                                    <span class="badge badge-soon">به‌زودی</span>
                                </div>

                                <h3 class="persona-title">{{ $persona['title'] }}</h3>
                                <p class="persona-desc">{{ $persona['desc'] }}</p>
                                <span class="persona-cta is-muted">در دست توسعه</span>
                            </div>
                        </article>
                    @endif
                @endforeach
            </div>
        </section>

        <section class="section container" id="about" aria-labelledby="about-title">
            <div class="section-head">
                <h2 class="section-title" id="about-title">ســـیــمـا چه کاری برای شما انجام می‌دهد؟</h2>
                <p class="section-sub">سریع، دقیق و قابل پیگیری.</p>
            </div>

            <ul class="feature-list feature-panel">
                <li class="feature-item">
                    <span class="feature-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                            <path d="M4 19.5V5a2 2 0 0 1 2-2h13v18H6.5A2.5 2.5 0 0 1 4 19.5Z"></path>
                            <path d="M8 7h7"></path>
                            <path d="M8 11h7"></path>
                        </svg>
                    </span>
                    <div class="feature-copy">
                        <strong>پاسخ‌های مطمئن</strong>
                        <span>از منابع و اسناد خودتان</span>
                    </div>
                </li>

                <li class="feature-item">
                    <span class="feature-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                            <circle cx="11" cy="11" r="7"></circle>
                            <path d="m20 20-3.5-3.5"></path>
                        </svg>
                    </span>
                    <div class="feature-copy">
                        <strong>جستجوی سریع</strong>
                        <span>در همه منابع سازمان</span>
                    </div>
                </li>

                <li class="feature-item">
                    <span class="feature-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                            <path d="M3 12h4l2-5 3 10 2-5h7"></path>
                        </svg>
                    </span>
                    <div class="feature-copy">
                        <strong>پیگیری پاسخ‌ها</strong>
                        <span>هر پاسخ، قابل ردیابی</span>
                    </div>
                </li>

                <li class="feature-item">
                    <span class="feature-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                            <rect x="3" y="3" width="7" height="7" rx="1"></rect>
                            <rect x="14" y="3" width="7" height="7" rx="1"></rect>
                            <rect x="3" y="14" width="7" height="7" rx="1"></rect>
                            <rect x="14" y="14" width="7" height="7" rx="1"></rect>
                        </svg>
                    </span>
                    <div class="feature-copy">
                        <strong>منابع جدا</strong>
                        <span>برای هر پروژه، دسترسی جدا</span>
                    </div>
                </li>
            </ul>
        </section>
    </main>

    <footer class="site-footer" id="contact">
        <div class="container footer-inner">
            <a class="footer-brand" href="{{ url('/') }}" aria-label="ســـیــمـا، صفحه اصلی">
                <img src="{{ url('/images/brand/logo-icon.png') }}" alt="" width="34" height="34">
                <span class="brand-word">ســـیــمـا</span>
            </a>

            <nav class="footer-links" aria-label="پیوندهای پایین صفحه">
                <a href="#about">درباره</a>
                <a href="{{ url('/chat') }}">ورود</a>
                <a href="{{ url('/hr/dashboard') }}">داشبورد</a>
            </nav>

            <p class="copyright">© {{ date('Y') }} ســـیــمـا. تمام حقوق محفوظ است.</p>
        </div>
    </footer>
</body>
</html>