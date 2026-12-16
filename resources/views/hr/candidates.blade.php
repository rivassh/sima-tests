@extends('layouts.app')

@section('title', 'داشبورد HR - کاندیدها')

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

    .header {
        background: var(--surface);
        border-bottom: 1px solid var(--border);
        padding: 16px 24px;
        position: sticky;
        top: 0;
        z-index: 10;
    }

    .header-inner { max-width: 1200px; margin: 0 auto; display: flex; align-items: center; justify-content: space-between; gap: 16px; }
    .header h1 { margin: 0; font-size: 20px; font-weight: 600; color: var(--text); }
    .header h1 { display: flex; align-items: center; gap: 10px; }
    .header h1 img { width: 36px; height: 36px; }
    .header-nav { display: flex; gap: 8px; }
    .header-nav a { padding: 8px 12px; border-radius: 6px; color: var(--muted); text-decoration: none; font-size: 14px; font-weight: 500; transition: all 0.2s; }
    .header-nav a:hover, .header-nav a.active { background: var(--sima-brand-soft); color: var(--sima-brand); }

    .container { max-width: 1200px; margin: 0 auto; padding: 24px; }

    .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 24px; }
    .stat-card { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; padding: 20px; }
    .stat-label { font-size: 13px; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px; }
    .stat-value { font-size: 28px; font-weight: 700; color: var(--text); }

    .controls { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; align-items: center; background: var(--surface); border: 1px solid var(--border); border-radius: 12px; padding: 16px; }
    .search-box { flex: 1; min-width: 240px; position: relative; }
    .search-box input { width: 100%; padding: 10px 14px 10px 40px; border: 1px solid var(--border); border-radius: 8px; font-size: 14px; outline: none; transition: border-color 0.2s, box-shadow 0.2s; }
    .search-box input:focus { border-color: var(--sima-brand); box-shadow: 0 0 0 3px color-mix(in srgb, var(--sima-brand), transparent 80%); }
    .search-box svg { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); width: 18px; height: 18px; color: var(--sima-muted); pointer-events: none; }

    .filter-group { display: flex; gap: 8px; }
    select { padding: 10px 12px; border: 1px solid var(--sima-border); border-radius: 8px; background: var(--sima-surface); font-size: 14px; cursor: pointer; outline: none; }
    select:focus { border-color: var(--sima-brand); box-shadow: 0 0 0 3px color-mix(in srgb, var(--sima-brand), transparent 80%); }

    .table-wrapper { background: var(--sima-surface); border: 1px solid var(--sima-border); border-radius: 12px; overflow: hidden; }
    table { width: 100%; border-collapse: collapse; }
    thead { background: var(--sima-brand-soft); position: sticky; top: 0; z-index: 5; }
    th { padding: 12px 16px; text-align: right; font-weight: 600; font-size: 12px; color: var(--sima-muted); text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1px solid var(--sima-border); white-space: nowrap; }
    td { padding: 14px 16px; border-bottom: 1px solid var(--sima-border); vertical-align: middle; font-size: 14px; }
    tbody tr:last-child td { border-bottom: none; }
    tbody tr:nth-child(even) { background: color-mix(in srgb, var(--sima-brand), transparent 94%); }
    tbody tr:hover { background: color-mix(in srgb, var(--sima-brand), transparent 90%); }

    .candidate-name { font-weight: 500; color: var(--sima-text); text-decoration: none; }
    .candidate-name:hover { color: var(--sima-brand); text-decoration: underline; }
    .candidate-email { color: var(--sima-muted); font-size: 13px; margin-top: 2px; }
    .candidate-skills { display: flex; flex-wrap: wrap; gap: 4px; max-width: 280px; }
    .skill-badge { font-size: 11px; padding: 2px 8px; background: var(--sima-brand-soft); color: var(--sima-brand); border-radius: 999px; font-weight: 500; }

    .status-badge { display: inline-flex; align-items: center; gap: 4px; padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; text-transform: capitalize; }
    .status-applied { background: color-mix(in srgb, var(--sima-brand), transparent 88%); color: var(--sima-brand); }
    .status-reviewed { background: color-mix(in srgb, var(--sima-brand), transparent 84%); color: var(--sima-brand); }
    .status-shortlisted { background: color-mix(in srgb, var(--sima-success), transparent 88%); color: var(--sima-success); }
    .status-rejected { background: color-mix(in srgb, var(--sima-error), transparent 88%); color: var(--sima-error); }
    .status-hired { background: color-mix(in srgb, var(--sima-warning), transparent 88%); color: var(--sima-warning); }
    .status-archived { background: color-mix(in srgb, var(--sima-muted), transparent 88%); color: var(--sima-muted); }

    .exp-badge { font-size: 12px; color: var(--sima-muted); background: color-mix(in srgb, var(--sima-surface), transparent 60%); padding: 2px 8px; border-radius: 6px; font-weight: 500; }

    .pagination { display: flex; justify-content: center; align-items: center; gap: 8px; margin-top: 16px; padding: 16px; }
    .pagination button { padding: 8px 14px; border: 1px solid var(--sima-border); background: var(--sima-surface); border-radius: 8px; font-size: 14px; cursor: pointer; transition: all 0.2s; }
    .pagination button:hover:not(:disabled) { background: var(--sima-brand-soft); border-color: var(--sima-brand); color: var(--sima-brand); }
    .pagination button:disabled { opacity: 0.5; cursor: not-allowed; }
    .pagination .page-info { color: var(--sima-muted); font-size: 13px; }

    .empty-state { text-align: center; padding: 60px 24px; color: var(--sima-muted); }
    .empty-state svg { width: 64px; height: 64px; margin-bottom: 16px; opacity: 0.5; }
    .empty-state h3 { margin: 0 0 8px; font-size: 18px; color: var(--sima-text); }
    .empty-state p { margin: 0; font-size: 14px; }

    .loading { text-align: center; padding: 40px; color: var(--sima-muted); }

    @media (max-width: 768px) {
        .container { padding: 16px; }
        .controls { flex-direction: column; align-items: stretch; }
        .search-box { min-width: 0; }
        .filter-group { justify-content: stretch; }
        select { flex: 1; }
        th, td { padding: 10px 12px; }
        .candidate-skills { max-width: 180px; }
    }

    @media (prefers-reduced-motion: reduce) {
        * { transition-duration: 0.01ms !important; animation-duration: 0.01ms !important; }
    }

    a:focus-visible, button:focus-visible, select:focus-visible, input:focus-visible {
        outline: 3px solid color-mix(in srgb, var(--sima-brand), transparent 50%);
        outline-offset: 2px;
    }
</style>
@endpush

@section('content')
<header class="header" role="banner">
    <div class="header-inner">
        <h1><img src="/images/brand/logo-icon.png" alt=""> <span>ســـیــمـا — مدیریت کاندیدها</span></h1>
        <nav class="header-nav" aria-label="HR Navigation">
            <a href="/hr/dashboard">داشبورد</a>
            <a href="/hr/departments">دپارتمان‌ها</a>
            <a href="/hr/users">کارمندان</a>
            <a href="/hr/candidates" class="active">کاندیدها</a>
            <a href="/hr/kanban">کانبان</a>
        </nav>
    </div>
</header>

<main class="container" role="main" x-data="candidatesApp()" x-init="init()">
    <!-- Stats -->
    <div class="stats-grid" role="region" aria-label="آمار کلی">
        <div class="stat-card">
            <div class="stat-label">کل کاندیدها</div>
            <div class="stat-value" x-text="stats.total"></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">در حال بررسی</div>
            <div class="stat-value" x-text="stats.applied"></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">شورت‌لیست</div>
            <div class="stat-value" x-text="stats.shortlisted"></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">پذیرفته شده</div>
            <div class="stat-value" x-text="stats.hired"></div>
        </div>
    </div>

    <!-- Controls -->
    <div class="controls" role="search">
        <div class="search-box">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
            </svg>
            <input type="search" x-model.debounce.300ms="filters.search" placeholder="جستجوی نام، ایمیل، مهارت، شهر..." aria-label="جستجوی کاندیدها">
        </div>
        <div class="filter-group">
            <select x-model="filters.status" aria-label="فیلتر وضعیت">
                <option value="">همه وضعیت‌ها</option>
                <option value="applied">درخواست داده</option>
                <option value="reviewed">بررسی شده</option>
                <option value="shortlisted">شورت‌لیست</option>
                <option value="rejected">رد شده</option>
                <option value="hired">پذیرفته شده</option>
                <option value="archived">بایگانی</option>
            </select>
            <select x-model="filters.source" aria-label="فیلتر منبع">
                <option value="">همه منابع</option>
                <template x-for="src in filtersMeta.sources" :key="src">
                    <option :value="src" x-text="src"></option>
                </template>
            </select>
            <button @click="fetchCandidates()" class="btn-primary" style="padding: 10px 16px; border: none; background: var(--sima-brand); color: #ffffff; border-radius: 8px; cursor: pointer;">اعمال</button>
        </div>
    </div>

    <!-- Table -->
    <div class="table-wrapper" x-show="!loading" x-cloak>
        <table role="grid" aria-label="لیست کاندیدها">
            <thead>
                <tr>
                    <th scope="col">نام</th>
                    <th scope="col">ایمیل / تلفن</th>
                    <th scope="col">مهارت‌ها</th>
                    <th scope="col">موقعیت</th>
                    <th scope="col">تجربه</th>
                    <th scope="col">منبع</th>
                    <th scope="col">ایجاد شده</th>
                </tr>
            </thead>
            <tbody>
                <template x-for="c in candidates" :key="c.id">
                    <tr>
                        <td>
                            <a class="candidate-name" :href="'/hr/candidates/' + encodeURIComponent(c.id)" x-text="c.full_name || 'بدون نام'"></a>
                            <div class="candidate-email" x-text="c.email || ''"></div>
                        </td>
                        <td>
                            <div x-text="c.email || '—'"></div>
                            <div class="candidate-email" x-text="c.phone || ''"></div>
                        </td>
                        <td>
                            <div class="candidate-skills">
                                <template x-for="skill in (c.skills || []).slice(0, 4)" :key="skill">
                                    <span class="skill-badge" x-text="skill"></span>
                                </template>
                                <template x-if="(c.skills || []).length > 4">
                                    <span class="skill-badge" style="background:color-mix(in srgb, var(--sima-surface), transparent 70%);color:var(--sima-muted);" x-text="'+ ' + ((c.skills || []).length - 4)"></span>
                                </template>
                            </div>
                        </td>
                        <td>
                            <span class="status-badge" :class="'status-' + (c.status || 'applied')" x-text="statusLabel(c.status)"></span>
                        </td>
                        <td>
                            <span class="exp-badge" x-text="c.experience_years ? c.experience_years + ' سال' : '—'"></span>
                        </td>
                        <td x-text="c.source || '—'"></td>
                        <td x-text="formatDate(c.created_at)"></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <!-- Empty State -->
    <div class="empty-state" x-show="!loading && candidates.length === 0" x-cloak>
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198l.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15.659 14.25a4.002 4.002 0 0 0-3.862-3.75 3.98 3.98 0 0 0-2.52 1.13 4 4 0 0 0-1.116 5.344 3.976 3.976 0 0 0 3.7 1.58 3.98 3.98 0 0 0 1.153-5.313 4.003 4.003 0 0 0 .392-2.996" />
        </svg>
        <h3>کاندیدی یافت نشد</h3>
        <p>با تغییر فیلترها یا جستجو مجدد تلاش کنید</p>
    </div>

    <!-- Loading -->
    <div class="loading" x-show="loading" x-cloak>
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="32" height="32" style="animation:spin 1s linear infinite;color:var(--sima-brand);" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" fill="none" stroke-dasharray="31.4 31.4" stroke-linecap="round"/></svg>
        <p style="margin-top:12px;">در حال بارگذاری...</p>
    </div>

    <!-- Pagination -->
    <div class="pagination" x-show="!loading && meta.total > 0" x-cloak>
        <button @click="prevPage()" :disabled="meta.current_page <= 1" aria-label="صفحه قبلی">« قبلی</button>
        <span class="page-info" x-text="'صفحه ' + meta.current_page + ' از ' + meta.last_page + ' — کل ' + meta.total + ' کاندید'"></span>
        <button @click="nextPage()" :disabled="meta.current_page >= meta.last_page" aria-label="صفحه بعدی">بعدی »</button>
    </div>
</main>
@endsection

@push('scripts')
<script defer src="/js/vendor/alpine.min.js"></script>
<script>
    function candidatesApp() {
        return {
            candidates: [],
            meta: { current_page: 1, last_page: 1, total: 0, per_page: 20 },
            filters: { search: '', candidateId: '', status: '', source: '' },
            filtersMeta: { statuses: [], sources: [] },
            loading: false,
            stats: { total: 0, applied: 0, shortlisted: 0, hired: 0 },

            async init() {
                this.filters.candidateId = new URLSearchParams(window.location.search).get('candidate_id') || '';
                await Promise.all([this.fetchCandidates(), this.fetchFilters(), this.fetchStats()]);
            },

            async fetchCandidates() {
                this.loading = true;
                try {
                    const params = new URLSearchParams();
                    if (this.filters.candidateId) params.set('candidate_id', this.filters.candidateId);
                    if (this.filters.search) params.set('search', this.filters.search);
                    if (this.filters.status) params.set('status', this.filters.status);
                    if (this.filters.source) params.set('source', this.filters.source);
                    params.set('page', this.meta.current_page);
                    params.set('per_page', this.meta.per_page);

                    const response = await fetch(`/api/v1/hr/candidates?${params.toString()}`, {
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin'
                    });
                    const data = await response.json();
                    this.candidates = data.data || [];
                    this.meta = data.meta || this.meta;
                } catch (e) {
                    console.error('Fetch candidates error:', e);
                    this.candidates = [];
                } finally {
                    this.loading = false;
                }
            },

            async fetchFilters() {
                try {
                    const response = await fetch('/api/v1/hr/candidates/filters', {
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin'
                    });
                    const data = await response.json();
                    this.filtersMeta = data.data || { statuses: [], sources: [] };
                } catch (e) {
                    console.error('Fetch filters error:', e);
                }
            },

            async fetchStats() {
                try {
                    const response = await fetch('/api/v1/hr/candidates-stats', {
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin'
                    });
                    const data = await response.json();
                    if (data.data) {
                        this.stats = data.data;
                    }
                } catch (e) {
                    console.error('Fetch stats error:', e);
                }
            },

            prevPage() {
                if (this.meta.current_page > 1) {
                    this.meta.current_page--;
                    this.fetchCandidates();
                }
            },

            nextPage() {
                if (this.meta.current_page < this.meta.last_page) {
                    this.meta.current_page++;
                    this.fetchCandidates();
                }
            },

            statusLabel(status) {
                const labels = {
                    applied: 'درخواست داده',
                    reviewed: 'بررسی شده',
                    shortlisted: 'شورت‌لیست',
                    rejected: 'رد شده',
                    hired: 'پذیرفته شده',
                    archived: 'بایگانی'
                };
                return labels[status] || status;
            },

            formatDate(dateStr) {
                if (!dateStr) return '—';
                try {
                    return new Date(dateStr).toLocaleDateString('fa-IR', {
                        year: 'numeric', month: 'short', day: 'numeric'
                    });
                } catch {
                    return dateStr.split('T')[0];
                }
            }
        };
    }
</script>
<style>
    @keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
</style>
@endpush