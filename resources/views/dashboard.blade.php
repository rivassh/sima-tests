<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>داشبورد هوش مصنوعی ســـیــمـا</title>
    <link rel="icon" type="image/svg+xml" href="/images/brand/mark.svg">
    <link rel="icon" type="image/png" sizes="32x32" href="/images/brand/icon-32.png">
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="apple-touch-icon" sizes="180x180" href="/images/brand/touch-icon-180.png">
    <link rel="manifest" href="/site.webmanifest">
    <meta name="theme-color" content="#312e81">
    <style>
        :root {
            --bg: #f8fafc;
            --surface: #ffffff;
            --border: #e2e8f0;
            --text: #0f172a;
            --muted: #64748b;
            --brand: #4f46e5;
            --brand-soft: #eef2ff;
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
        .conversation-item:hover { border-color: #c7d2fe; background: var(--brand-soft); }
        .conversation-item .title { font-weight: 500; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .conversation-item .meta { color: var(--muted); font-size: .8rem; white-space: nowrap; }
    </style>
</head>
<body>

    <div class="header">
        <div class="logo">
            <img src="/images/brand/mark.svg" alt="">
            <span>ســـیــمـا</span>
        </div>
        <nav class="nav">
            <a href="/">داشبورد</a>
            <a href="/chat/history">سوابق گفتگو</a>
            <a href="/hr/departments">دپارتمان ها</a>
            <a href="/hr/users">کارمندان</a>
            <a href="/api/v1/auth/logout">خروج</a>
        </nav>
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
                <div class="label">اقضی اجازه</div>
            </div>
            <div class="stat-card">
                <div class="value" id="terminatedEmployees">۰</div>
                <div class="label">قبوض شده</div>
            </div>
        </div>

        <div class="section">
            <div class="section-title">گفتگوها</div>
            <div id="conversationsList" class="mt-3">
                <div class="empty-state">بارگذاری می‌شود...</div>
            </div>
            <div style="margin-top: .75rem; text-align: left;">
                <a href="/chat/history" style="color: var(--brand); text-decoration: none; font-size: .875rem;">مشاهده همه سوابق گفتگو</a>
            </div>
        </div>

        <div class="section">
            <div class="section-title">دپارتمان ها</div>
            <div id="departmentsList" class="mt-3">
                <div class="empty-state">بارگذاری می شود...</div>
            </div>
        </div>

        <div class="section">
            <div class="section-title">کارمندان</div>
            <div id="employeesList" class="mt-3">
                <div class="empty-state">بارگذاری می شود...</div>
            </div>
        </div>
    </div>

    @vite(['resources/css/app.css', 'resources/js/main.js'])

    <script>
        const fetchStats = async () => {
            try {
                const resp = await fetch('/api/v1/hr/stats/overview');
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
                const data = await resp.json();
                const list = document.getElementById('departmentsList');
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

        const fetchEmployees = async () => {
            try {
                const resp = await fetch('/api/v1/hr/users');
                const data = await resp.json();
                const list = document.getElementById('employeesList');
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
                list.innerHTML = '<div class="empty-state">برای مشاهده گفتگوها ابتدا وارد دستیار شوید.</div>';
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
                    const title = (c.title || ('گفتگو #' + c.id)).replace(/</g, '&lt;');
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
            fetchEmployees();
            fetchConversations();
        });
    </script>
</body>
</html>