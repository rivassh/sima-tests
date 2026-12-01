@extends('layouts.app')

@section('title', 'داشبورد HR - منابع لینکدین و بیرونی')

@push('styles')
<style>
    :root {
        --bg: var(--sima-bg, #F7F9F6);
        --surface: var(--sima-surface, #FFFFFF);
        --border: var(--sima-border, #DFE5D9);
        --text: var(--sima-text, #293E34);
        --muted: var(--sima-muted, #62705C);
        --brand: var(--sima-brand, {{ config('theme.brand') }});
        --brand-soft: var(--sima-brand-soft, #EAF1E3);
        --success: var(--sima-success, #2E7D5C);
        --warning: var(--sima-warning, #C08A3C);
        --danger: var(--sima-error, #B91C1C);
    }

    * { box-sizing: border-box; }

    body {
        margin: 0;
        background: var(--bg);
        color: var(--text);
        font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
        font-size: 15px;
        line-height: 1.7;
    }

    .header { background: var(--surface); border-bottom: 1px solid var(--border); padding: 16px 24px; position: sticky; top: 0; z-index: 10; }
    .header-inner { max-width: 1200px; margin: 0 auto; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
    .header h1 { margin: 0; font-size: 20px; font-weight: 600; color: var(--text); display: flex; align-items: center; gap: 10px; }
    .header h1 img { width: 36px; height: 36px; }
    .header-nav { display: flex; gap: 8px; flex-wrap: wrap; }
    .header-nav a { padding: 8px 12px; border-radius: 6px; color: var(--muted); text-decoration: none; font-size: 14px; font-weight: 500; transition: all 0.2s; }
    .header-nav a:hover, .header-nav a.active { background: var(--brand-soft); color: var(--brand); }

    .container { max-width: 1200px; margin: 0 auto; padding: 24px; }

    .section { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; padding: 20px; margin-bottom: 20px; }
    .section-title { font-size: 16px; font-weight: 600; color: var(--text); margin: 0 0 14px; display: flex; align-items: center; gap: 8px; }

    .source-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; }
    .source-card { border: 1px solid var(--border); border-radius: 10px; padding: 16px; }
    .source-card .name { font-weight: 600; margin-bottom: 6px; }
    .source-card .meta { font-size: 13px; color: var(--muted); margin-bottom: 2px; }
    .status-badge { display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; }
    .status-connected { background: color-mix(in srgb, var(--success), transparent 88%); color: var(--success); }
    .status-idle { background: color-mix(in srgb, var(--muted), transparent 88%); color: var(--muted); }

    .log-list { list-style: none; margin: 0; padding: 0; }
    .log-list li { display: flex; gap: 10px; padding: 8px 0; border-bottom: 1px solid var(--border); font-size: 13px; }
    .log-list li:last-child { border-bottom: none; }
    .log-time { color: var(--muted); white-space: nowrap; font-size: 12px; }
    .log-info { color: var(--success); }
    .log-warn { color: var(--warning); }

    .table-wrapper { overflow: hidden; border: 1px solid var(--border); border-radius: 10px; }
    table { width: 100%; border-collapse: collapse; }
    th { padding: 10px 14px; text-align: right; font-weight: 600; font-size: 12px; color: var(--muted); background: var(--brand-soft); border-bottom: 1px solid var(--border); white-space: nowrap; }
    td { padding: 12px 14px; border-bottom: 1px solid var(--border); font-size: 14px; }
    tbody tr:last-child td { border-bottom: none; }
    tbody tr:hover { background: color-mix(in srgb, var(--brand), transparent 94%); }
    .match-yes { color: var(--success); font-weight: 600; }
    .match-no { color: var(--muted); }

    .empty-state { text-align: center; padding: 40px 24px; color: var(--muted); }
    .loading { text-align: center; padding: 30px; color: var(--muted); }

    @media (max-width: 768px) { .container { padding: 16px; } th, td { padding: 10px 12px; } }
    @media (prefers-reduced-motion: reduce) { * { transition-duration: 0.01ms !important; animation-duration: 0.01ms !important; } }
    a:focus-visible, button:focus-visible { outline: 3px solid color-mix(in srgb, var(--sima-brand), transparent 50%); outline-offset: 2px; }
</style>
@endpush

@section('content')
<header class="header" role="banner">
    <div class="header-inner">
        <h1><img src="/images/brand/logo-icon.png" alt=""> <span>ســـیــمـا — منابع لینکدین و بیرونی</span></h1>
        <nav class="header-nav" aria-label="HR Navigation">
            <a href="/hr/dashboard">داشبورد</a>
            <a href="/hr/candidates">کاندیدها</a>
            <a href="/hr/kanban">کانبان</a>
            <a href="/hr/linkedin-sources" class="active">منابع بیرونی</a>
        </nav>
    </div>
</header>

<main class="container" role="main">
    <section class="section">
        <h2 class="section-title">وضعیت منابع</h2>
        <div id="sourcesGrid" class="source-grid">
            <div class="loading">در حال بارگذاری…</div>
        </div>
    </section>

    <section class="section">
        <h2 class="section-title">گزارش همگام‌سازی</h2>
        <ul id="syncLogs" class="log-list">
            <li class="loading">در حال بارگذاری…</li>
        </ul>
    </section>

    <section class="section">
        <h2 class="section-title">پروفایل‌های استخراج‌شده</h2>
        <div class="table-wrapper">
            <table role="grid" aria-label="پروفایل‌های استخراج‌شده">
                <thead>
                    <tr>
                        <th scope="col">نام</th>
                        <th scope="col">عنوان</th>
                        <th scope="col">موقعیت</th>
                        <th scope="col">منبع</th>
                        <th scope="col">تطبیق</th>
                    </tr>
                </thead>
                <tbody id="profilesBody">
                    <tr><td colspan="5" class="loading">در حال بارگذاری…</td></tr>
                </tbody>
            </table>
        </div>
    </section>
</main>
@endsection

@push('scripts')
<script>
    function fmtDate(v) {
        if (!v) return '—';
        try {
            return new Date(v).toLocaleString('fa-IR', { dateStyle: 'short', timeStyle: 'short' });
        } catch (e) {
            return String(v).slice(0, 16).replace('T', ' ');
        }
    }

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
        });
    }

    async function loadSources() {
        const grid = document.getElementById('sourcesGrid');
        try {
            const resp = await fetch('/api/v1/linkedin/sources', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
            const payload = await resp.json();
            const sources = Array.isArray(payload.sources) ? payload.sources : [];
            if (!sources.length) {
                grid.innerHTML = '<div class="empty-state">منبعی ثبت نشده است.</div>';
                return;
            }
            grid.innerHTML = sources.map(function (s) {
                const cls = s.status === 'connected' ? 'status-connected' : 'status-idle';
                const label = s.status === 'connected' ? 'متصل' : 'غیرفعال';
                return '<div class="source-card">'
                    + '<div class="name">' + esc(s.name) + '</div>'
                    + '<div class="meta"><span class="status-badge ' + cls + '">' + label + '</span></div>'
                    + '<div class="meta">آخرین همگام‌سازی: ' + esc(fmtDate(s.last_sync)) + '</div>'
                    + '<div class="meta">پروفایل‌های استخراج‌شده: ' + esc(s.profiles_crawled || 0) + '</div>'
                    + '</div>';
            }).join('');
        } catch (e) {
            console.error('Sources load error:', e);
            grid.innerHTML = '<div class="empty-state">خطا در بارگذاری منابع</div>';
        }
    }

    async function loadLogs() {
        const list = document.getElementById('syncLogs');
        try {
            const resp = await fetch('/api/v1/linkedin/sources', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
            const payload = await resp.json();
            const logs = Array.isArray(payload.sync_logs) ? payload.sync_logs : [];
            if (!logs.length) {
                list.innerHTML = '<li class="empty-state">گزارشی ثبت نشده است.</li>';
                return;
            }
            list.innerHTML = logs.map(function (l) {
                const cls = l.level === 'warn' ? 'log-warn' : 'log-info';
                return '<li><span class="log-time">' + esc(fmtDate(l.time)) + '</span>'
                    + '<span class="' + cls + '">' + esc(l.message) + '</span></li>';
            }).join('');
        } catch (e) {
            console.error('Logs load error:', e);
            list.innerHTML = '<li class="empty-state">خطا در بارگذاری گزارش</li>';
        }
    }

    async function loadProfiles() {
        const body = document.getElementById('profilesBody');
        try {
            const resp = await fetch('/api/v1/linkedin/sources', { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' });
            const payload = await resp.json();
            const rows = Array.isArray(payload.crawled_profiles) ? payload.crawled_profiles : [];
            if (!rows.length) {
                body.innerHTML = '<tr><td colspan="5" class="empty-state">پروفایلی یافت نشد.</td></tr>';
                return;
            }
            body.innerHTML = rows.map(function (p) {
                const match = p.matched
                    ? '<span class="match-yes">بله</span>'
                    : '<span class="match-no">خیر</span>';
                return '<tr>'
                    + '<td>' + esc(p.full_name) + '</td>'
                    + '<td>' + esc(p.headline) + '</td>'
                    + '<td>' + esc(p.location) + '</td>'
                    + '<td>' + esc(p.source) + '</td>'
                    + '<td>' + match + '</td>'
                    + '</tr>';
            }).join('');
        } catch (e) {
            console.error('Profiles load error:', e);
            body.innerHTML = '<tr><td colspan="5" class="empty-state">خطا در بارگذاری پروفایل‌ها</td></tr>';
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        loadSources();
        loadLogs();
        loadProfiles();
    });
</script>
@endpush