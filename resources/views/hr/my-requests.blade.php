@extends('layouts.app')

@section('title', 'ســـیــمـا — درخواست‌های فرآیندی من')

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

    .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 16px; margin-bottom: 20px; }
    .stat-card { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; padding: 18px; }
    .stat-label { font-size: 13px; color: var(--muted); margin-bottom: 4px; }
    .stat-value { font-size: 26px; font-weight: 700; }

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

    .badge-small { font-size: 11px; padding: 2px 8px; border-radius: 999px; font-weight: 600; }

    @media (max-width: 768px) { .container { padding: 16px; } }
</style>
@endpush

@section('content')
<header class="header" role="banner">
    <div class="header-inner">
        <h1><img src="/images/brand/logo-icon.png" alt=""> <span>ســـیــمـا — درخواست‌های من</span></h1>
        <nav class="header-nav" aria-label="HR Navigation">
            <a href="/hr/dashboard">داشبورد</a>
            <a href="/hr/departments">دپارتمان‌ها</a>
            <a href="/hr/users">کارمندان</a>
            <a href="/hr/candidates">کاندیدها</a>
            <a href="/hr/kanban">کانبان</a>
            <a href="/hr/my-requests" class="active">درخواست‌های فرآیندی</a>
        </nav>
    </div>
</header>

<main class="container" role="main">
    <a class="back-link" href="/hr/dashboard">→ بازگشت به داشبورد</a>

    <div id="stats">
        <div class="stat-card">
            <div class="stat-label">درخواست‌های فعال</div>
            <div class="stat-value" id="totalRequests">۰</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">وظایف در انتظار</div>
            <div class="stat-value" id="pendingTasks">۰</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">آخرین به‌روزرسانی</div>
            <div class="stat-value" id="lastSync">—</div>
        </div>
    </div>

    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>درخواست</th>
                    <th>فرآیند</th>
                    <th>وضعیت PM4</th>
                    <th>وضعیت ارسال</th>
                    <th>وظایف فعال</th>
                    <th>عملیات</th>
                </tr>
            </thead>
            <tbody id="requests-body">
                <tr><td colspan="6" class="empty">در حال بارگذاری…</td></tr>
            </tbody>
        </table>
    </div>

    <div style="margin-top: 16px; text-align: left;">
        <button class="btn btn-primary" id="btnSync" type="button">
            ⭯ هم‌کنونی با فرآیندмекер
        </button>
        <span id="syncStatus" class="muted" style="margin-left: 8px;"></span>
    </div>
</main>

@push('scripts')
<script>
(() => {
    const body = document.getElementById('requests-body');
    const totalEl = document.getElementById('totalRequests');
    const pendingEl = document.getElementById('pendingTasks');
    const lastSyncEl = document.getElementById('lastSync');
    const btnSync = document.getElementById('btnSync');
    const syncStatus = document.getElementById('syncStatus');

    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));

    const statusLabel = (status) => ({
        active: 'فعال',
        completed: 'تکمیل شده',
        cancelled: 'لغو شده',
        suspended: 'متوقف شده',
    }[status] || status || '—');

    const syncStatusLabel = (status) => ({
        synced: 'هم‌کنون شده',
        failed: 'خطا در هم‌کنونی',
        pending: 'در انتظار',
        none: 'بدون هم‌کنونی',
    }[status] || status || '—');

    async function load() {
        body.innerHTML = '<tr><td colspan="6" class="empty">در حال بارگذاری…</td></tr>';

        try {
            const resp = await fetch('/api/v1/my-requests', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            if (!resp.ok) throw new Error('خطا در دریافت درخواست‌ها.');

            const payload = await resp.json();
            const requests = Array.isArray(payload.data) ? payload.data : [];
            const meta = payload.meta || {};

            totalEl.textContent = meta.total || requests.length;
            pendingEl.textContent = meta.pending_tasks || 0;

            if (!requests.length) {
                body.innerHTML = '<tr><td colspan="6" class="empty">درخواست فرآیندی ثبت نشده است.</td></tr>';
                return;
            }

            body.innerHTML = requests.map((req) => {
                const pm4Status = req.pm4_status || '—';
                const subStatus = req.submission_status || '—';
                const activeCount = req.active_task_count || 0;
                const taskCount = req.task_count || 0;

                let statusClass = 'status-unknown';
                if (pm4Status === 'active') statusClass = 'status-active';
                else if (pm4Status === 'completed') statusClass = 'status-completed';
                else if (pm4Status === 'failed') statusClass = 'status-failed';
                else if (pm4Status === 'pending') statusClass = 'status-pending';

                let syncClass = 'status-unknown';
                if (req.pm4_sync_status === 'synced') syncClass = 'status-synced';
                else if (req.pm4_sync_status === 'failed') syncClass = 'status-failed';
                else if (req.pm4_sync_status === 'pending') syncClass = 'status-pending';

                return `<tr>
                    <td>
                        <div>${esc(req.assignment_title || 'بدون عنوان')}</div>
                        <div class="muted" style="font-size: 12px;">#${esc(req.pm4_request_id)}</div>
                    </td>
                    <td>${esc(req.assignment_type || '—')}</td>
                    <td>
                        <span class="status-badge ${statusClass}">${statusLabel(pm4Status)}</span>
                    </td>
                    <td>
                        <span class="status-badge ${syncClass}">${syncStatusLabel(req.pm4_sync_status)}</span>
                    </td>
                    <td>${activeCount} / ${taskCount}</td>
                    <td>
                        <a class="btn" href="/api/v1/my-requests/${encodeURIComponent(req.pm4_request_id)}" target="_blank">جزئیات</a>
                    </td>
                </tr>`;
            }).join('');

            const syncedAt = payload.meta?.synced_at;
            lastSyncEl.textContent = syncedAt ? new Date(syncedAt).toLocaleString('fa-IR') : '—';
        } catch (error) {
            body.innerHTML = `<tr><td colspan="6" class="error">${esc(error.message)}</td></tr>`;
        }
    }

    btnSync.addEventListener('click', async () => {
        btnSync.disabled = true;
        btnSync.textContent = 'در حال هم‌کنونی…';
        syncStatus.textContent = '';

        try {
            const resp = await fetch('/api/v1/my-requests/sync', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            if (!resp.ok) throw new Error('خطا در هم‌کنونی.');

            const payload = await resp.json();
            syncStatus.textContent = `هم‌کنونی تمام شد — ${payload.data?.length ?? 0} درخواست.`;
            syncStatus.style.color = 'var(--success)';
            load();
        } catch (error) {
            syncStatus.textContent = esc(error.message);
            syncStatus.style.color = 'var(--danger)';
        } finally {
            btnSync.disabled = false;
            btnSync.textContent = '⭯ هم‌کنونی با فرآیندмекер';
        }
    });

    load();
})();
</script>
@endpush
@endsection
