@extends('layouts.app')

@section('title', 'ســـیــمـا — صندوق ورودی فرآیندی')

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
        color: var(--sima-text);
        font-family: system-ui, -apple-system, "Segoe UI", Tahoma, sans-serif;
        font-size: 15px;
        line-height: 1.7;
    }

    .header {
        background: var(--sima-surface);
        border-bottom: 1px solid var(--sima-border);
        padding: 16px 24px;
        position: sticky;
        top: 0;
        z-index: 10;
    }

    .header-inner { max-width: 1200px; margin: 0 auto; display: flex; align-items: center; justify-content: space-between; gap: 16px; }
    .header h1 { margin: 0; font-size: 20px; font-weight: 600; display: flex; align-items: center; gap: 10px; }
    .header h1 img { width: 36px; height: 36px; }
    .header-nav { display: flex; gap: 8px; }
    .header-nav a { padding: 8px 12px; border-radius: 6px; color: var(--sima-muted); text-decoration: none; font-size: 14px; font-weight: 500; transition: all 0.2s; }
    .header-nav a:hover, .header-nav a.active { background: var(--sima-brand-soft); color: var(--sima-brand); }

    .container { max-width: 1200px; margin: 0 auto; padding: 24px; }

    .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 16px; margin-bottom: 20px; }
    .stat-card { background: var(--sima-surface); border: 1px solid var(--sima-border); border-radius: 12px; padding: 18px; }
    .stat-label { font-size: 13px; color: var(--sima-muted); margin-bottom: 4px; }
    .stat-value { font-size: 26px; font-weight: 700; }

    .table-wrapper { background: var(--sima-surface); border: 1px solid var(--sima-border); border-radius: 12px; overflow: hidden; }
    table { width: 100%; border-collapse: collapse; }
    thead { background: var(--sima-brand-soft); position: sticky; top: 0; z-index: 5; }
    th { padding: 12px 16px; text-align: right; font-weight: 600; font-size: 12px; color: var(--sima-muted); text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1px solid var(--sima-border); }
    td { padding: 14px 16px; border-bottom: 1px solid var(--sima-border); vertical-align: middle; font-size: 14px; }
    tbody tr:last-child td { border-bottom: none; }
    tbody tr:nth-child(even) { background: color-mix(in srgb, var(--sima-brand), transparent 94%); }
    tbody tr:hover { background: color-mix(in srgb, var(--sima-brand), transparent 90%); }

    .status-badge { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; }
    .status-active { background: color-mix(in srgb, var(--sima-brand), transparent 88%); color: var(--sima-brand); }
    .status-completed { background: color-mix(in srgb, var(--sima-success), transparent 88%); color: var(--sima-success); }
    *{margin:0;padding:0;box-sizing:border-box}
    .status-synced { background: color-mix(in srgb, var(--sima-success), transparent 88%); color: var(--sima-success); }
    .status-failed { background: color-mix(in srgb, var(--sima-error), transparent 88%); color: var(--sima-error); }
    .status-pending { background: color-mix(in srgb, var(--sima-warning), transparent 88%); color: var(--sima-warning); }
    .status-unknown { background: color-mix(in srgb, var(--sima-muted), transparent 88%); color: var(--sima-muted); }

    .btn { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 8px; border: 1px solid var(--sima-border); background: var(--sima-surface); color: var(--sima-text); font-size: 13px; cursor: pointer; text-decoration: none; }
    .btn:hover { border-color: var(--sima-brand); color: var(--sima-brand); }
    .btn-primary { background: var(--sima-brand); color: #ffffff; border-color: var(--sima-brand); }
    .btn-primary:hover { background: color-mix(in srgb, var(--sima-brand), transparent 20%); }

    .empty, .error { padding: 24px; text-align: center; color: var(--sima-muted); }
    .error { color: var(--sima-error); }

    .back-link { display: inline-block; margin-bottom: 16px; color: var(--sima-muted); text-decoration: none; font-size: 14px; }
    .back-link:hover { color: var(--sima-brand); }

    @media (max-width: 768px) { .container { padding: 16px; } }

    @media (prefers-reduced-motion: reduce) {
        * { transition-duration: 0.01ms !important; animation-duration: 0.01ms !important; }
    }

    a:focus-visible, button:focus-visible {
        outline: 3px solid color-mix(in srgb, var(--sima-brand), transparent 50%);
        outline-offset: 2px;
    }
</style>
@endpush

@section('content')
<header class="header" role="banner">
    <div class="header-inner">
        <h1><img src="/images/brand/logo-icon.png" alt=""> <span>ســـیــمـا — صندوق ورودی</span></h1>
        <nav class="header-nav" aria-label="HR Navigation">
            <a href="/hr/dashboard">داشبورد</a>
            <a href="/hr/departments">دپارتمان‌ها</a>
            <a href="/hr/users">کارمندان</a>
            <a href="/hr/my-requests">درخواست‌های من</a>
            <a href="/hr/inbox" class="active">صندوق ورودی</a>
            <a href="/hr/process-list">لیست فرآیندها</a>
        </nav>
    </div>
</header>

<main class="container" role="main">
    <a class="back-link" href="/hr/dashboard">→ بازگشت به داشبورد</a>

    <div id="stats">
        <div class="stat-card">
            <div class="stat-label">وظایف فعال</div>
            <div class="stat-value" id="totalActive">۰</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">كل وظایف</div>
            <div class="stat-value" id="totalTasks">۰</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">وظایف غیر فعال</div>
            <div class="stat-value" id="inactiveTasks">۰</div>
        </div>
    </div>

    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>وظیفه</th>
                    <th>درخواست</th>
                    <th>فرآیند</th>
                    <th>وضعیت PM4</th>
                    <th>اولویت</th>
                    <th>تاريخ به‌روزرساني</th>
                    <th>عملیات</th>
                </tr>
            </thead>
            <tbody id="tasks-body">
                <tr><td colspan="7" class="empty">در حال بارگذاری…</td></tr>
            </tbody>
        </table>
    </div>

    <div style="margin-top: 16px; text-align: left;">
        <button class="btn btn-primary" id="btnRefresh" type="button">⭯ بازبینی</button>
        <span id="refreshStatus" class="muted" style="margin-left: 8px;"></span>
    </div>
</main>

@push('scripts')
<script>
(() => {
    const body = document.getElementById('tasks-body');
    const totalEl = document.getElementById('totalActive');
    const totalAllEl = document.getElementById('totalTasks');
    const inactiveEl = document.getElementById('inactiveTasks');
    const btnRefresh = document.getElementById('btnRefresh');
    const refreshStatus = document.getElementById('refreshStatus');

    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));

    const statusLabel = (status) => ({
        active: 'فعال',
        completed: 'تکمیل شده',
        cancelled: 'لغو شده',
        suspended: 'متوقف شده',
    }[status] || status || '—');

    async function load() {
        body.innerHTML = '<tr><td colspan="7" class="empty">در حال بارگذاری…</td></tr>';

        try {
            const resp = await fetch('/api/v1/inbox', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            if (!resp.ok) throw new Error('خطا در دریافت صندوق ورودی.');

            const payload = await resp.json();
            const tasks = Array.isArray(payload.data) ? payload.data : [];
            const meta = payload.meta || {};

            totalEl.textContent = meta.active || 0;
            totalAllEl.textContent = meta.total || tasks.length;
            inactiveEl.textContent = meta.inactive || 0;

            if (!tasks.length) {
                body.innerHTML = '<tr><td colspan="7" class="empty">وظیفه‌ای در انتظار نیست.</td></tr>';
                return;
            }

            body.innerHTML = tasks.map((task) => {
                const statusClass = task.is_active ? 'status-active' : 'status-unknown';
                const dueDate = task.due_date ? new Date(task.due_date).toLocaleDateString('fa-IR') : '—';
                const updated = task.updated_at ? new Date(task.updated_at).toLocaleString('fa-IR') : '—';

                return `<tr>
                    <td>
                        <div style="font-weight: 500;">${esc(task.task_name || 'بدون عنوان')}</div>
                        <div class="muted" style="font-size: 12px;">${esc(task.assignment_title || '—')}</div>
                    </td>
                    <td>#${esc(task.pm4_request_id || '-')}</td>
                    <td>${esc(task.assignment_type || '—')}</td>
                    <td><span class="status-badge ${statusClass}">${statusLabel(task.pm4_status)}</span></td>
                    <td>${esc(task.priority || '—')}</td>
                    <td dir="ltr">${dueDate}</td>
                    <td dir="ltr">${updated}</td>
                    <td>
                        <a class="btn" href="/api/v1/my-requests/${encodeURIComponent(task.pm4_request_id)}" target="_blank">جزئیات درخواست</a>
                    </td>
                </tr>`;
            }).join('');
        } catch (error) {
            body.innerHTML = `<tr><td colspan="7" class="error">${esc(error.message)}</td></tr>`;
        }
    }

    btnRefresh.addEventListener('click', async () => {
        btnRefresh.disabled = true;
        btnRefresh.textContent = 'در حال بازبینی…';
        refreshStatus.textContent = '';

        try {
            await load();
            refreshStatus.textContent = 'بازبینی انجام شد.';
            refreshStatus.style.color = 'var(--sima-success)';
        } catch (error) {
            refreshStatus.textContent = esc(error.message);
            refreshStatus.style.color = 'var(--sima-error)';
        } finally {
            btnRefresh.disabled = false;
            btnRefresh.textContent = '⭯ بازبینی';
        }
    });

    load();
})();
</script>
@endpush
@endsection
