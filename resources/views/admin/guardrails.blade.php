<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>مدیریت نگه‌بان‌های چت — ســـیــمـا</title>
    <link rel="icon" type="image/svg+xml" href="/images/brand/mark.svg">
    <style>
        :root {
            --bg: #f8fafc;
            --surface: #ffffff;
            --border: #e2e8f0;
            --text: #0f172a;
            --muted: #64748b;
            --brand: #4f46e5;
            --brand-soft: #eef2ff;
            --danger: #ef4444;
            --danger-soft: #fef2f2;
            --success: #22c55e;
            --success-soft: #f0fdf4;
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

        .logo img { width: 32px; height: 32px; }

        .nav { display: flex; gap: 1rem; }

        .nav a {
            color: var(--muted);
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            font-size: 0.875rem;
        }

        .nav a:hover { background: var(--brand-soft); color: var(--brand); }

        .main {
            max-width: 1100px;
            margin: 2rem auto;
            padding: 0 1rem;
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

        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
            gap: 1rem;
        }

        .card {
            border: 1px solid var(--border);
            border-radius: 0.75rem;
            padding: 1.25rem;
            background: var(--surface);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.75rem;
        }

        .card-title {
            font-weight: 600;
            font-size: 0.95rem;
        }

        .card-desc {
            font-size: 0.85rem;
            color: var(--muted);
            margin-bottom: 0.75rem;
        }

        .toggle {
            position: relative;
            display: inline-block;
            width: 44px;
            height: 24px;
        }

        .toggle input { opacity: 0; width: 0; height: 0; }

        .slider {
            position: absolute;
            cursor: pointer;
            top: 0; left: 0; right: 0; bottom: 0;
            background-color: #cbd5e1;
            transition: 0.2s;
            border-radius: 24px;
        }

        .slider:before {
            position: absolute;
            content: "";
            height: 18px; width: 18px;
            left: 3px; bottom: 3px;
            background-color: white;
            transition: 0.2s;
            border-radius: 50%;
        }

        input:checked + .slider { background-color: var(--brand); }
        input:checked + .slider:before { transform: translateX(20px); }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            font-size: 0.85rem;
            padding: 0.2rem 0.5rem;
            border-radius: 0.5rem;
        }

        .status-enabled { background: var(--success-soft); color: var(--success); }
        .status-disabled { background: var(--danger-soft); color: var(--danger); }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.9rem;
        }

        th, td {
            text-align: right;
            padding: 0.75rem;
            border-bottom: 1px solid var(--border);
        }

        th { color: var(--muted); font-weight: 600; }

        tr:hover { background: #fafafa; }

        .empty-state {
            color: var(--muted);
            padding: 2rem;
            text-align: center;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.5rem 1rem;
            border-radius: 0.5rem;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text);
            cursor: pointer;
            font-size: 0.9rem;
        }

        .btn:hover { background: var(--brand-soft); border-color: var(--brand); }

        .btn-danger {
            background: var(--danger);
            color: white;
            border-color: var(--danger);
        }

        .btn-danger:hover { background: #dc2626; }

        .alert {
            padding: 0.75rem 1rem;
            border-radius: 0.5rem;
            margin-bottom: 1rem;
            font-size: 0.9rem;
        }

        .alert-success { background: var(--success-soft); color: var(--success); border: 1px solid var(--success); }
        .alert-error { background: var(--danger-soft); color: var(--danger); border: 1px solid var(--danger); }

        .hidden { display: none; }

        .mono {
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 0.8rem;
            color: var(--muted);
        }
    </style>
</head>
<body>

<div class="header">
    <div class="logo">
        <img src="/images/brand/logo-icon.png" alt="">
        <span>مدیریت نگه‌بان‌های چت</span>
    </div>
    <nav class="nav">
        <a href="/chat">گفتگو</a>
        <a href="/">داشبورد</a>
    </nav>
</div>

<div class="main">
    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif

    <div class="section">
        <div class="section-title">
            <span>🛡️</span> تنظیمات نگه‌بان‌های چت
        </div>
        <p class="card-desc">به‌روزرسانی حالت فعال/غیرفعال شدن فیلترهای heuristic. تغییرات فوری اعمال می‌شوند و در ثبت ثبت acudit می‌شود.</p>

        <div class="grid">
            @foreach ($settings as $setting)
                <div class="card">
                    <div class="card-header">
                        <span class="card-title">{{ $setting['label'] }}</span>
                        <span class="status-badge {{ $setting['is_enabled'] ? 'status-enabled' : 'status-disabled' }}">
                            {{ $setting['is_enabled'] ? 'فعال' : 'غیرفعال' }}
                        </span>
                    </div>
                    <div class="card-desc">{{ $setting['key'] }}</div>

                    <label class="toggle">
                        <input type="checkbox"
                               data-key="{{ $setting['key'] }}"
                               {{ $setting['is_enabled'] ? 'checked' : '' }}
                               onchange="updateGuardrail('{{ $setting['key'] }}', this.checked)">
                        <span class="slider"></span>
                    </label>

                    @if ($setting['rules_json'] && is_array($setting['rules_json']))
                        <div class="mono mt-2" style="display:block;">
                            قوانین: {{ count($setting['rules_json']) }} مورد
                        </div>
                    @endif

                    @if ($setting['updated_at'])
                        <div class="mono" style="font-size:0.75rem; color:var(--muted);">
                            آخرین به‌روزرسانی: {{ $setting['updated_at'] }}
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    <div class="section">
        <div class="section-title">
            <span>📜</span> ثبت تغییرات (Audit Log)
        </div>

        @if ($auditLogs->isEmpty())
            <div class="empty-state">هیچ ثبت تغییری ثبت نشده است.</div>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Work</th>
                        <th>کلید</th>
                        <th>کاربر</th>
                        <th>تغییرات</th>
                        <th>زمان</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($auditLogs as $log)
                        <tr>
                            <td>{{ $log['action'] }}</td>
                            <td>{{ $log['changes']['key'] ?? $log['target_id'] ?? '-' }}</td>
                            <td>{{ $log['user'] }}</td>
                            <td>
                                <span class="mono">
                                    @if ($log['changes']['previous']['is_enabled'] ?? null !== null)
                                        {!! $log['changes']['previous']['is_enabled'] ? 'فعال' : 'غیرفعال' !!}
                                        →
                                    @endif
                                    {!! $log['changes']['current']['is_enabled'] ?? null === null ? '-' : ($log['changes']['current']['is_enabled'] ? 'فعال' : 'غیرفعال') !!}
                                </span>
                            </td>
                            <td>{{ $log['created_at'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

</div>

<script>
    const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    async function updateGuardrail(key, isEnabled) {
        const btnStatus = document.querySelector(`[data-key="${key}"]`);

        try {
            const resp = await fetch((window.SIMA_PREFIX || '') + `/admin/guardrails/${encodeURIComponent(key)}`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': token,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ is_enabled: isEnabled }),
            });

            if (!resp.ok) {
                throw new Error('خطا در به‌روزرسانی');
            }

            const data = await resp.json();

            // Refresh status badge
            const badge = btnStatus.closest('.card').querySelector('.status-badge');
            badge.textContent = isEnabled ? 'فعال' : 'غیرفعال';
            badge.className = 'status-badge ' + (isEnabled ? 'status-enabled' : 'status-disabled');

            showAlert('تنظیمات با موفقیت به‌روزرسانی شد.', 'success');

            // Reload audit log after a short delay
            setTimeout(() => window.location.reload(), 800);

        } catch (e) {
            // Revert toggle on failure
            btnStatus.checked = !isEnabled;
            showAlert(e.message || 'خطا در به‌روزرسانی تنظیمات.', 'error');
        }
    }

    function showAlert(message, type) {
        const existing = document.querySelector('.alert');
        if (existing) existing.remove();

        const div = document.createElement('div');
        div.className = 'alert ' + (type === 'success' ? 'alert-success' : 'alert-error');
        div.textContent = message;
        document.querySelector('.main').insertBefore(div, document.querySelector('.main').firstChild);

        setTimeout(() => div.remove(), 4000);
    }
</script>

</body>
</html>
