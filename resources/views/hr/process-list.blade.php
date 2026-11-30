@extends('layouts.app')

@section('title', 'ســـیــمـا — لیست فرآیندها')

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
        --warning: #d97706;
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
    .filter-select { padding: 10px 14px; border: 1px solid var(--border); border-radius: 8px; font-size: 14px; background: var(--surface); }

    .table-wrapper { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; overflow: hidden; }
    table { width: 100%; border-collapse: collapse; }
    thead { background: #f8fafc; }
    th { padding: 12px 16px; text-align: right; font-weight: 600; font-size: 12px; color: var(--muted); text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1px solid var(--border); }
    td { padding: 14px 16px; border-bottom: 1px solid var(--border); font-size: 14px; }
    tbody tr:last-child td { border-bottom: none; }
    tbody tr:hover { background: #f8fafc; }

    .status-badge { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; }
    .status-active { background: #dbeafe; color: #1e40af; }
    .status-completed { background: #d1fae5; color: #065f46; }
    .status-synced { background: #d1fae5; color: #065f46; }
    .status-failed { background: #fee2e2; color: #991b1b; }
    .status-pending { background: #fef3c7; color: #92400e; }
    .status-unknown { background: #e2e8f0; color: #475569; }

    .btn { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 8px; border: 1px solid var(--border); background: var(--surface); color: var(--text); font-size: 13px; cursor: pointer; text-decoration: none; }
    .btn:hover { border-color: var(--brand); color: var(--brand); }
    .btn-primary { background: var(--brand); color: #fff; border-color: var(--brand); }
    .btn-primary:hover { background: #4338ca; }

    .empty, .error { padding: 24px; text-align: center; color: var(--muted); }
    .error { color: var(--danger); }

    .back-link { display: inline-block; margin-bottom: 16px; color: var(--muted); text-decoration: none; font-size: 14px; }
    .back-link:hover { color: var(--brand); }

    .pagination { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-top: 16px; }

    @media (max-width: 768px) { .container { padding: 16px; } }
</style>
@endpush

@section('content')
<header class="header" role="banner">
    <div class="header-inner">
        <h1><img src="/images/brand/logo-icon.png" alt=""> <span>ســـیــمـا — لیست فرآیندها</span></h1>
        <nav class="header-nav" aria-label="HR Navigation">
            <a href="/hr/dashboard">داشبورد</a>
            <a href="/hr/departments">دپارتمان‌ها</a>
            <a href="/hr/users">کارمندان</a>
            <a href="/hr/my-requests">درخواست‌های من</a>
            <a href="/hr/inbox">صندوق ورودی</a>
            <a href="/hr/process-list" class="active">لیست فرآیندها</a>
        </nav>
    </div>
</header>

<main class="container" role="main">
    <a class="back-link" href="/hr/dashboard">→ بازگشت به داشبورد</a>

    <div class="controls">
        <div class="search-box">
            <input id="search" type="search" placeholder="جستجو بر اساس کاربر، عنوان یا درخواست…" autocomplete="off">
        </div>
        <select id="statusFilter" class="filter-select">
            <option value="">همه وضعیت‌ها</option>
            <option value="submitted">ارسال شده</option>
            <option value="reviewed">بررسی شده</option>
            <option value="approved">تأیید شده</option>
            <option value="rejected">رد شده</option>
        </select>
    </div>

    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>درخواست</th>
                    <th>کاربر</th>
                    <th>فرآیند</th>
                    <th>وظیفه</th>
                    <th>وضعیت ارسال</th>
                    <th>وضعیت PM4</th>
                    <th>هم‌کنوني</th>
                    <th>تاريخ به‌روزرساني</th>
                    <th>عملیات</th>
                </tr>
            </thead>
            <tbody id="requests-body">
                <tr><td colspan="9" class="empty">در حال بارگذاری…</td></tr>
            </tbody>
        </table>
    </div>

    <div class="pagination" id="pagination">
        <span id="pageInfo" class="muted"></span>
    </div>
</main>

@push('scripts')
<script>
(() => {
    const body = document.getElementById('requests-body');
    const pageInfo = document.getElementById('pageInfo');
    const search = document.getElementById('search');
    const statusFilter = document.getElementById('statusFilter');
    let timer = null;

    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));

    const syncLabel = (status) => ({
        synced: 'هم‌کنون شده',
        failed: 'خطا',
        pending: 'در انتظار',
        none: 'بدون',
    }[status] || status || '—');

    async function load(page = 1) {
        body.innerHTML = '<tr><td colspan="9" class="empty">در حال بارگذاری…</td></tr>';

        const params = new URLSearchParams({ page, per_page: 20 });
        if (search.value.trim()) params.set('search', search.value.trim());
        if (statusFilter.value) params.set('status', statusFilter.value);

        try {
            const resp = await fetch('/api/v1/process-list?' + params.toString(), {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            if (resp.status === 403) {
                body.innerHTML = '<tr><td colspan="9" class="error">دسترسی به این صفحه مجاز نیست.</td></tr>';
                return;
            }
            if (!resp.ok) throw new Error('خطا در دریافت لیست فرآیندها.');

            const payload = await resp.json();
            const requests = Array.isArray(payload.data) ? payload.data : [];
            const meta = payload.meta || {};

            pageInfo.textContent = `صفحه ${meta.current_page || 1} از ${meta.last_page || 1} — ${meta.total || 0} درخواست`;

            if (!requests.length) {
                body.innerHTML = '<tr><td colspan="9" class="empty">درخواستی یافت نشد.</td></tr>';
                return;
            }

            body.innerHTML = requests.map((req) => {
                const pm4Class = req.pm4_status === 'active' ? 'status-active' :
                    req.pm4_status === 'completed' ? 'status-completed' :
                    req.pm4_status === 'failed' ? 'status-failed' : 'status-unknown';
                const syncClass = req.pm4_sync_status === 'synced' ? 'status-synced' :
                    req.pm4_sync_status === 'failed' ? 'status-failed' : 'status-unknown';

                return `<tr>
                    <td>
                        <div style="font-weight: 500;">${esc(req.assignment_title || 'بدون عنوان')}</div>
                        <div class="muted" style="font-size: 12px;">#${esc(req.pm4_request_id || '-')}</div>
                    </td>
                    <td>${esc(req.user_name || '—')}</td>
                    <td dir="ltr">${esc(req.pm4_process_id || '—')}</td>
                    <td>${esc(req.task_name || '—')}</td>
                    <td>${esc(req.submission_status || '—')}</td>
                    <td><span class="status-badge ${pm4Class}">${esc(req.pm4_status || '—')}</span></td>
                    <td><span class="status-badge ${syncClass}">${syncLabel(req.pm4_sync_status)}</span></td>
                    <td dir="ltr">${req.updated_at ? new Date(req.updated_at).toLocaleString('fa-IR') : '—'}</td>
                    <td>
                        <a class="btn" href="/api/v1/my-requests/${encodeURIComponent(req.pm4_request_id)}" target="_blank">جزئیات</a>
                    </td>
                </tr>`;
            }).join('');

            const prev = meta.current_page > 1 ? `<a class="btn" onclick="load(${meta.current_page - 1})">قبلی</a>` : '';
            const next = meta.current_page < meta.last_page ? `<a class="btn" onclick="load(${meta.current_page + 1})">بعدی</a>` : '';
            document.getElementById('pagination').innerHTML = prev + next;
        } catch (error) {
            body.innerHTML = `<tr><td colspan="9" class="error">${esc(error.message)}</td></tr>`;
        }
    }

    search.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(() => load(1), 300);
    });
    statusFilter.addEventListener('change', () => load(1));

    load();
})();
</script>
@endpush
@endsection
