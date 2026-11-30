@extends('layouts.app')

@section('title', 'ســـیــمـا — پرونده پرسنلی کارمندان')

@push('styles')
<style>
    :root {
        --bg: #f8fafc;
        --surface: #ffffff;
        --border: #e2e8f0;
        --text: #0f172a;
        --muted: #64748b;
        --brand: #4f46e5;
        --brand-soft: #eef2ff;
        --success: #059669;
        --danger: #dc2626;
    }

    * { box-sizing: border-box; }

    body {
        margin: 0;
        background: var(--bg);
        color: var(--text);
        font-family: system-ui, -apple-system, "Segoe UI", Tahoma, sans-serif;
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
    .header h1 { margin: 0; font-size: 20px; font-weight: 600; display: flex; align-items: center; gap: 10px; }
    .header h1 img { width: 36px; height: 36px; }
    .header-nav { display: flex; gap: 8px; }
    .header-nav a { padding: 8px 12px; border-radius: 6px; color: var(--muted); text-decoration: none; font-size: 14px; font-weight: 500; transition: all 0.2s; }
    .header-nav a:hover, .header-nav a.active { background: var(--brand-soft); color: var(--brand); }

    .container { max-width: 1200px; margin: 0 auto; padding: 24px; }

    .controls { display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; align-items: center; background: var(--surface); border: 1px solid var(--border); border-radius: 12px; padding: 16px; }
    .search-box { flex: 1; min-width: 240px; }
    .search-box input { width: 100%; padding: 10px 14px; border: 1px solid var(--border); border-radius: 8px; font-size: 14px; outline: none; }
    .search-box input:focus { border-color: var(--brand); box-shadow: 0 0 0 3px var(--brand-soft); }

    .table-wrapper { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; overflow: hidden; }
    table { width: 100%; border-collapse: collapse; }
    thead { background: #f8fafc; }
    th { padding: 12px 16px; text-align: right; font-weight: 600; font-size: 12px; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1px solid var(--border); }
    td { padding: 14px 16px; border-bottom: 1px solid var(--border); font-size: 14px; }
    tbody tr:last-child td { border-bottom: none; }
    tbody tr:hover { background: #f8fafc; }

    .user-name { font-weight: 500; color: var(--text); text-decoration: none; }
    .user-name:hover { color: var(--brand); text-decoration: underline; }
    .muted { color: var(--muted); font-size: 13px; }

    .btn { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 8px; border: 1px solid var(--border); background: var(--surface); color: var(--text); font-size: 13px; cursor: pointer; text-decoration: none; }
    .btn:hover { border-color: var(--brand); color: var(--brand); }

    .pagination { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-top: 16px; }
    .empty, .error { padding: 24px; text-align: center; color: var(--muted); }
    .error { color: var(--danger); }

    @media (max-width: 768px) { .container { padding: 16px; } }
</style>
@endpush

@section('content')
<header class="header" role="banner">
    <div class="header-inner">
        <h1><img src="/images/brand/logo-icon.png" alt=""> <span>ســـیــمـا — کارمندان</span></h1>
        <nav class="header-nav" aria-label="HR Navigation">
            <a href="/hr/dashboard">داشبورد</a>
            <a href="/hr/departments">دپارتمان‌ها</a>
            <a href="/hr/users" class="active">کارمندان</a>
            <a href="/hr/candidates">کاندیدها</a>
            <a href="/hr/kanban">کانبان</a>
        </nav>
    </div>
</header>

<main class="container" role="main">
    <div class="controls">
        <div class="search-box">
            <input id="search" type="search" placeholder="جستجو بر اساس نام یا ایمیل…" autocomplete="off">
        </div>
    </div>

    <div class="table-wrapper">
        <table data-tour="users-table">
            <thead>
                <tr>
                    <th>کارمند</th>
                    <th>ایمیل</th>
                    <th>دپارتمان</th>
                    <th>وضعیت</th>
                    <th>پرونده</th>
                </tr>
            </thead>
            <tbody id="users-body">
                <tr><td colspan="5" class="empty">در حال بارگذاری…</td></tr>
            </tbody>
        </table>
    </div>

    <div class="pagination">
        <button class="btn" id="prev" type="button" disabled>قبلی</button>
        <span class="muted" id="page-info"></span>
        <button class="btn" id="next" type="button" disabled>بعدی</button>
    </div>
</main>

@push('scripts')
<script>
(() => {
    const state = { page: 1, lastPage: 1, search: '' };
    const body = document.getElementById('users-body');
    const pageInfo = document.getElementById('page-info');
    const prev = document.getElementById('prev');
    const next = document.getElementById('next');
    const search = document.getElementById('search');
    let timer = null;

    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));

    async function load() {
        body.innerHTML = '<tr><td colspan="5" class="empty">در حال بارگذاری…</td></tr>';
        const params = new URLSearchParams({ page: state.page, per_page: 20 });
        if (state.search) params.set('search', state.search);

        try {
            const resp = await fetch('/api/v1/hr/users?' + params.toString(), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            if (!resp.ok) throw new Error(resp.status === 403 ? 'دسترسی مجاز نیست.' : 'خطا در دریافت فهرست کارمندان.');

            const payload = await resp.json();
            const users = payload.data || [];
            const meta = payload.meta || {};
            state.lastPage = meta.last_page || 1;

            if (!users.length) {
                body.innerHTML = '<tr><td colspan="5" class="empty">کارمندی یافت نشد.</td></tr>';
            } else {
                body.innerHTML = users.map((user) => {
                    const dept = user.department?.name || '—';
                    return `<tr>
                        <td><a class="user-name" href="/hr/personnel-file/${encodeURIComponent(user.id)}">${esc(user.name)}</a></td>
                        <td dir="ltr" class="muted">${esc(user.email)}</td>
                        <td>${esc(dept)}</td>
                        <td>${esc(user.status || '—')}</td>
                        <td><a class="btn" href="/hr/personnel-file/${encodeURIComponent(user.id)}">مشاهده پرونده</a> <a class="btn" href="/hr/users/${encodeURIComponent(user.id)}/edit">ویرایش</a></td>
                    </tr>`;
                }).join('');
            }

            pageInfo.textContent = `صفحه ${meta.current_page || 1} از ${state.lastPage} — ${meta.total ?? users.length} کارمند`;
            prev.disabled = state.page <= 1;
            next.disabled = state.page >= state.lastPage;
        } catch (error) {
            body.innerHTML = `<tr><td colspan="5" class="error">${esc(error.message)}</td></tr>`;
        }
    }

    prev.addEventListener('click', () => { if (state.page > 1) { state.page--; load(); } });
    next.addEventListener('click', () => { if (state.page < state.lastPage) { state.page++; load(); } });
    search.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            state.search = search.value.trim();
            state.page = 1;
            load();
        }, 300);
    });

    load();
})();
</script>
@endpush
@endsection
