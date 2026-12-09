@extends('layouts.app')

@section('title', 'داشبورد هوش مصنوعی ســـیــمـا')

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
        padding: 1rem 1.5rem;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }

    .logo {
        font-weight: 600;
        font-size: 1.25rem;
        color: var(--text);
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .logo img {
        width: 32px;
        height: 32px;
    }

    .nav {
        display: flex;
        gap: 1rem;
    }

    .nav a {
        color: var(--muted);
        text-decoration: none;
        padding: 0.5rem 1rem;
        border-radius: 0.5rem;
        font-size: 0.875rem;
    }

    .nav a:hover {
        background: var(--brand-soft);
        color: var(--brand);
    }

    .main {
        max-width: 960px;
        margin: 2rem auto;
        padding: 0 1rem;
    }

    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 1rem;
        margin-bottom: 2rem;
    }

    .stat-card {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 0.75rem;
        padding: 1.25rem;
        text-align: center;
    }

    .stat-card .value {
        font-size: 2rem;
        font-weight: 600;
        color: var(--text);
        margin-bottom: 0.25rem;
    }

    .stat-card .label {
        color: var(--muted);
        font-size: 0.875rem;
    }

    .section {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 0.75rem;
        padding: 1.5rem;
        margin-bottom: 1.5rem;
    }

    .section-title {
        font-size: 1rem;
        font-weight: 600;
        color: var(--text);
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }

    .conversation-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: .75rem;
        padding: .65rem .75rem;
        border: 1px solid var(--border);
        border-radius: .5rem;
        margin-bottom: .5rem;
        text-decoration: none;
        color: inherit;
    }
    .conversation-item:hover { border-color: color-mix(in srgb, var(--sima-brand), transparent 60%); background: var(--sima-brand-soft); }
    .conversation-item:focus-visible { outline: 3px solid color-mix(in srgb, var(--sima-brand), transparent 50%); outline-offset: 2px; }
    .conversation-item .title { font-weight: 500; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 40ch; }
    .conversation-item .meta { color: var(--sima-muted); font-size: .8rem; white-space: nowrap; }

    .empty-state {
        padding: 1rem;
        color: var(--sima-muted);
        text-align: center;
    }

    .skeleton {
        background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
        background-size: 200% 100%;
        animation: skeleton 1.5s infinite;
        border-radius: 0.5rem;
        height: 1rem;
    }
    .skeleton-line {
        width: 100%;
        margin-bottom: 0.5rem;
    }
    .skeleton-line.short { width: 60%; }
    .skeleton-block { height: 3rem; width: 100%; }
    @keyframes skeleton {
        0% { background-position: 200% 0; }
        100% { background-position: -200% 0; }
    }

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
<div class="header">
    <div class="logo">
        <img src="/images/brand/logo-icon.png" alt="">
        <span>ســـیــمـا</span>
    </div>
    @include('partials.top-menu')
</div>

<div class="main">
    <div class="stats-grid">
        <div class="stat-card">
            <div class="value" id="totalEmployees">۰</div>
            <div class="label">کل موظفان</div>
        </div>
        <div class="stat-card">
            <div class="value" id="activeEmployees">۰</div>
            <div class="label">فعال</div>
        </div>
        <div class="stat-card">
            <div class="value" id="onLeaveEmployees">۰</div>
            <div class="label">اقصی اجازه</div>
        </div>
        <div class="stat-card">
            <div class="value" id="terminatedEmployees">۰</div>
            <div class="label">قبوض شده</div>
        </div>
    </div>

    <div class="section">
        <div class="section-title">پرونده پرسنلی من</div>
        <div id="myPersonnelFile" class="mt-3">
            <div class="skeleton skeleton-block"></div>
            <div class="skeleton skeleton-line short"></div>
        </div>
        <div style="margin-top: .75rem; text-align: start;">
            <a href="/hr/users" id="myPersonnelFileLink" data-tour="dashboard-personnel-link" style="color: var(--brand); text-decoration: none; font-size: .875rem;">مشاهده پرونده پرسنلی</a>
        </div>
    </div>

    <div class="section">
        <div class="section-title">درخواست‌های فرآیندی من</div>
        <div id="myPm4Requests" class="mt-3">
            <div class="skeleton skeleton-block"></div>
            <div class="skeleton skeleton-line short"></div>
        </div>
        <div style="margin-top: .75rem; text-align: start;">
            <a href="/hr/my-requests" id="myPm4RequestsLink" style="color: var(--brand); text-decoration: none; font-size: .875rem;">مشاهده همه درخواست‌ها</a>
        </div>
    </div>

    <div class="section">
        <div class="section-title">گفتگوها</div>
        <div id="conversationsList" class="mt-3">
            <div class="skeleton skeleton-block"></div>
            <div class="skeleton skeleton-line short"></div>
        </div>
        <div style="margin-top: .75rem; text-align: start;">
            <a href="/chat/history" style="color: var(--brand); text-decoration: none; font-size: .875rem;">مشاهده همه سوابق گفتگو</a>
        </div>
    </div>

    <div class="section">
        <div class="section-title">دپارتمان ها</div>
        <div id="departmentsList" class="mt-3">
            <div class="skeleton skeleton-line"></div>
            <div class="skeleton skeleton-line short"></div>
        </div>
    </div>

    <div class="section">
        <div class="section-title">کارمندان</div>
        <div id="employeesList" class="mt-3">
            <div class="skeleton skeleton-line"></div>
            <div class="skeleton skeleton-line short"></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const fetchStats = async () => {
        try {
            const resp = await fetch('/api/v1/hr/stats/overview');
            if (!resp.ok) {
                ['totalEmployees', 'activeEmployees', 'onLeaveEmployees', 'terminatedEmployees'].forEach(id => {
                    document.getElementById(id).textContent = '۰';
                });
                return;
            }
            const data = await resp.json();
            document.getElementById('totalEmployees').textContent = data.total || 0;
            document.getElementById('activeEmployees').textContent = data.active || 0;
            document.getElementById('onLeaveEmployees').textContent = data.on_leave || 0;
            document.getElementById('terminatedEmployees').textContent = data.terminated || 0;
        } catch (e) {
            console.error('Stats fetch error:', e);
        }
    };

    const fetchDepartments = async () => {
        try {
            const resp = await fetch('/api/v1/hr/departments/tree');
            const list = document.getElementById('departmentsList');
            if (!resp.ok) {
                list.innerHTML = '<div class="empty-state">' + (resp.status === 401 ? 'برای مشاهده دپارتمان‌ها وارد حساب شوید.' : 'خطا در بارگذاری دپارتمان‌ها') + '</div>';
                return;
            }
            const data = await resp.json();
            if (!data || data.length === 0) {
                list.innerHTML = '<div class="empty-state">دپارتمان ثبت نشده</div>';
                return;
            }
            let html = '';
            data.forEach(d => {
                html += '<div style="margin-bottom: 0.75rem;">' + d.name + '</div>';
            });
            list.innerHTML = html;
        } catch (e) {
            console.error('Departments fetch error:', e);
            document.getElementById('departmentsList').innerHTML = '<div class="empty-state">خطا در بارگذاری</div>';
        }
    };

    const fetchMyPersonnelFile = async () => {
        const container = document.getElementById('myPersonnelFile');
        try {
            const resp = await fetch('/api/v1/my-personnel-documents', {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            if (!resp.ok) {
                container.innerHTML = '<div class="empty-state">' + (resp.status === 401 ? 'برای مشاهده پرونده وارد حساب شوید.' : 'خطا در بارگذاری پرونده') + '</div>';
                return;
            }
            const payload = await resp.json();
            const summary = payload.summary || {};
            const missing = Array.isArray(summary.required_missing) ? summary.required_missing : [];
            const total = summary.categories_total || 0;
            const done = summary.categories_with_files || 0;
            const pct = total ? Math.round((done / total) * 100) : 0;

            let html = '<div style="display:flex;gap:1rem;flex-wrap:wrap;margin-bottom:.75rem;">'
                + '<div><strong>' + (summary.documents_total || 0) + '</strong> فایل بارگذاری‌شده</div>'
                + '<div><strong>' + done + ' / ' + total + '</strong> دسته تکمیل‌شده</div>'
                + '<div><strong>' + missing.length + '</strong> مورد الزامی ناقص</div>'
                + '</div>'
                + '<div style="height:8px;background:#e2e8f0;border-radius:999px;overflow:hidden;">'
                + '<div style="height:100%;width:' + pct + '%;background:var(--brand);"></div>'
                + '</div>';

            if (missing.length) {
                html += '<div style="margin-top:.5rem;font-size:.8rem;color:#b45309;">موارد الزامی ناقص: ' + missing.join('، ') + '</div>';
            }

            container.innerHTML = html;

            const link = document.getElementById('myPersonnelFileLink');
            if (payload.user && payload.user.id) {
                link.href = (window.SIMA_PREFIX || '') + '/hr/personnel-file/' + payload.user.id;
            }
        } catch (e) {
            console.error('Personnel file fetch error:', e);
            container.innerHTML = '<div class="empty-state">خطا در بارگذاری پرونده</div>';
        }
    };

    const fetchMyPm4Requests = async () => {
        const container = document.getElementById('myPm4Requests');
        try {
            const resp = await fetch('/api/v1/my-requests', {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            if (!resp.ok) {
                container.innerHTML = '<div class="empty-state">' + (resp.status === 401 ? 'برای مشاهده درخواست‌ها وارد حساب شوید.' : 'خطا در بارگذاری درخواست‌ها') + '</div>';
                return;
            }
            const payload = await resp.json();
            const requests = Array.isArray(payload.data) ? payload.data : [];
            const meta = payload.meta || {};

            let html = '<div style="display:flex;gap:1rem;flex-wrap:wrap;margin-bottom:.75rem;">'
                + '<div><strong>' + requests.length + '</strong> درخواست فعال</div>'
                + '<div><strong>' + (meta.pending_tasks || 0) + '</strong> وظیفت در انتظار</div>'
                + '</div>';

            if (!requests.length) {
                html += '<div class="empty-state">درخواست فرآیندی ثبت نشده است.</div>';
            } else {
                html += '<ul style="list-style:none;margin:0;padding:0;">';
                requests.slice(0, 5).forEach(r => {
                    const title = (r.assignment_title || 'بدون عنوان').replace(/</g, '<');
                    const status = (r.pm4_status || '—').replace(/</g, '<');
                    html += '<li style="margin-bottom: 0.5rem; font-size: 0.875rem;">'
                        + '<span style="font-weight: 500;">' + title + '</span>'
                        + ' <span style="font-size: 0.75rem; color: var(--muted);">(#' + (r.pm4_request_id || '-') + ')</span>'
                        + ' <span style="float: start; color: var(--sima-brand); font-size: 0.75rem;">' + status + '</span>'
                        + '</li>';
                });
                if (requests.length > 5) {
                    html += '<li style="margin-top: 0.5rem; font-size: 0.8rem; color: var(--muted);">و ' + (requests.length - 5) + ' درخواست دیگر…</li>';
                }
                html += '</ul>';
            }

            container.innerHTML = html;
        } catch (e) {
            console.error('PM4 requests fetch error:', e);
            container.innerHTML = '<div class="empty-state">خطا در بارگذاری درخواست‌ها</div>';
        }
    };

    const fetchEmployees = async () => {
        try {
            const resp = await fetch('/api/v1/hr/users');
            const list = document.getElementById('employeesList');
            if (!resp.ok) {
                list.innerHTML = '<div class="empty-state">' + (resp.status === 401 ? 'برای مشاهده کارمندان وارد حساب شوید.' : 'خطا در بارگذاری کارمندان') + '</div>';
                return;
            }
            const payload = await resp.json();
            const data = Array.isArray(payload) ? payload : (payload.data || []);
            if (!data || data.length === 0) {
                list.innerHTML = '<div class="empty-state">کارمند ثبت نشده</div>';
                return;
            }
            let html = '';
            data.forEach(e => {
                html += '<div style="margin-bottom: 0.75rem;">' + e.name + ' (' + (e.email || '') + ') ' + (e.employment_type || '') + '</div>';
            });
            list.innerHTML = html;
        } catch (e) {
            console.error('Employees fetch error:', e);
            document.getElementById('employeesList').innerHTML = '<div class="empty-state">خطا در بارگذاری</div>';
        }
    };

    const fetchConversations = async () => {
        const list = document.getElementById('conversationsList');
        const token = localStorage.getItem('sima_chat_token');
        if (!token) {
            list.innerHTML = '<div class="empty-state">برای مشاهده گفتگوها ابتدا <a href="/chat?auth=1" style="color:var(--brand)">وارد دستیار</a> شوید.</div>';
            return;
        }
        try {
            const resp = await fetch('/api/v1/chat/conversations', {
                headers: { 'Accept': 'application/json', 'Authorization': 'Bearer ' + token }
            });
            if (!resp.ok) {
                list.innerHTML = '<div class="empty-state">' + (resp.status === 401 ? 'برای مشاهده گفتگوها وارد حساب شوید.' : 'خطا در بارگذاری گفتگوها') + '</div>';
                return;
            }
            const payload = await resp.json().catch(() => null);
            const items = Array.isArray(payload?.data) ? payload.data : [];
            if (items.length === 0) {
                list.innerHTML = '<div class="empty-state">گفتگویی ثبت نشده است.</div>';
                return;
            }
            const fmt = (v) => {
                if (!v) return '';
                const d = new Date(v);
                return Number.isNaN(d.getTime()) ? '' : new Intl.DateTimeFormat('fa-IR', { dateStyle: 'short', timeStyle: 'short' }).format(d);
            };
            let html = '';
            items.slice(0, 10).forEach(c => {
                const title = (c.title || ('گفتگو #' + c.id)).replace(/</g, '<');
                const date = fmt(c.last_message_at || c.created_at);
                const count = new Intl.NumberFormat('fa-IR').format(Number(c.message_count) || 0);
                html += '<a class="conversation-item" href="/chat/history">'
                    + '<span class="title">' + title + '</span>'
                    + '<span class="meta">' + date + ' · ' + count + ' پیام</span>'
                    + '</a>';
            });
            list.innerHTML = html;
        } catch (e) {
            console.error('Conversations fetch error:', e);
            list.innerHTML = '<div class="empty-state">خطا در بارگذاری گفتگوها</div>';
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        fetchStats();
        fetchDepartments();
        fetchMyPersonnelFile();
        fetchMyPm4Requests();
        fetchEmployees();
        fetchConversations();
    });
</script>
@endpush