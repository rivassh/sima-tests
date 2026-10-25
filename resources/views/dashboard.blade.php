<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>داشبورد هوش مصنوعی SIMA</title>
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

        .empty-state {
            color: var(--muted);
            padding: 2rem;
            text-align: center;
        }
    </style>
</head>
<body>

    <div class="header">
        <div class="logo">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            SIMA
        </div>
        <nav class="nav">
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

        document.addEventListener('DOMContentLoaded', () => {
            fetchStats();
            fetchDepartments();
            fetchEmployees();
        });
    </script>
</body>
</html>