@extends('layouts.app')

@section('title', 'ســـیــمـا — پرونده پرسنلی')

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
        font-family: 'Vazirmatn', ui-sans-serif, system-ui, sans-serif;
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

    .back-link { display: inline-block; margin-bottom: 16px; color: var(--sima-muted); text-decoration: none; font-size: 14px; }
    .back-link:hover { color: var(--sima-brand); }

    .profile-head { background: var(--sima-surface); border: 1px solid var(--sima-border); border-radius: 12px; padding: 20px; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
    .profile-head h2 { margin: 0 0 4px; font-size: 22px; }
    .profile-sub { color: var(--sima-muted); font-size: 14px; display: flex; gap: 12px; flex-wrap: wrap; }

    .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 16px; margin-bottom: 20px; }
    .stat-card { background: var(--sima-surface); border: 1px solid var(--sima-border); border-radius: 12px; padding: 18px; }
    .stat-label { font-size: 13px; color: var(--sima-muted); margin-bottom: 4px; }
    .stat-value { font-size: 26px; font-weight: 700; }

    .status-badge { display: inline-flex; align-items: center; padding: 4px 12px; border-radius: 999px; font-size: 12px; font-weight: 600; background: var(--sima-brand-soft); color: var(--sima-brand); }
    .status-approved, .status-submitted { background: color-mix(in srgb, var(--sima-success), transparent 88%); color: var(--sima-success); }
    .status-rejected { background: color-mix(in srgb, var(--sima-error), transparent 88%); color: var(--sima-error); }
    .status-draft { background: color-mix(in srgb, var(--sima-warning), transparent 88%); color: var(--sima-warning); }

    .category { background: var(--sima-surface); border: 1px solid var(--sima-border); border-radius: 12px; margin-bottom: 12px; overflow: hidden; }
    .category-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 18px; background: color-mix(in srgb, var(--sima-surface), transparent 80%); border-bottom: 1px solid var(--sima-border); }
    .category-title { font-weight: 600; display: flex; align-items: center; gap: 8px; }
    .badge { font-size: 11px; padding: 2px 8px; border-radius: 999px; font-weight: 600; }
    .badge-ok { background: color-mix(in srgb, var(--sima-success), transparent 88%); color: var(--sima-success); }
    .badge-missing { background: color-mix(in srgb, var(--sima-error), transparent 88%); color: var(--sima-error); }
    .badge-optional { background: color-mix(in srgb, var(--sima-muted), transparent 88%); color: var(--sima-muted); }

    .doc-list { list-style: none; margin: 0; padding: 0; }
    .doc-item { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 18px; border-bottom: 1px solid var(--sima-border); font-size: 14px; }
    .doc-item:last-child { border-bottom: none; }
    .doc-meta { color: var(--sima-muted); font-size: 12px; }
    .category-empty { padding: 14px 18px; color: var(--sima-muted); font-size: 13px; }

    .btn { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 8px; border: 1px solid var(--sima-border); background: var(--sima-surface); color: var(--sima-text); font-size: 13px; text-decoration: none; }
    .btn:hover { border-color: var(--sima-brand); color: var(--sima-brand); }

    .empty, .error { padding: 24px; text-align: center; color: var(--sima-muted); }
    .error { color: var(--sima-error); }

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
        <h1><img src="/images/brand/logo-icon.png" alt=""> <span>ســـیــمـا — پرونده پرسنلی</span></h1>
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
    <a class="back-link" href="/hr/users">→ بازگشت به فهرست کارمندان</a>

    <div style="margin-bottom: 16px; text-align: left;">
        <a class="btn btn-primary" href="/api/v1/my-personnel-documents/zip" download>
            ⬇ دانلود کل پرونده (ZIP)
        </a>
        <a class="btn" href="/api/v1/hr/users/{{ $userId }}/personnel-documents/zip" download>
            ⬇ دانلود پرونده کامل (ZIP)
        </a>
    </div>

    <div class="category" style="margin-top: 20px;">
        <div class="category-head">
            <div class="category-title">ارسال لینک تکمیل فرم</div>
        </div>
        <div style="padding: 18px;">
            <div style="margin-bottom: 12px; font-size: 13px; color: var(--sima-muted);">
                فرم را انتخاب کنید و لینک تکمیل را برای این کارمند ارسال کنید. لینک ایمیل در لاگ ثبت می‌رسد.
            </div>
            <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                <select id="assignmentSelect" data-tour="assignment-select" style="flex: 1; min-width: 250px; padding: 8px 12px; border: 1px solid var(--sima-border); border-radius: 8px; font-size: 13px;">
                    <option value="">انتخاب فرم...</option>
                </select>
                <button id="sendLinkBtn" data-tour="send-link-btn" class="btn btn-primary" disabled>ارسال لینک تکمیل</button>
                <div id="sendLinkResult" style="font-size: 13px; color: var(--sima-muted); margin-left: 12px;"></div>
            </div>
            <div id="sendLinkOutput" style="margin-top: 12px; padding: 12px; background: var(--sima-brand-soft); border-radius: 8px; font-size: 13px; word-break: break-all; display: none;"></div>
        </div>
    </div>

    <div id="content" data-tour="file-content">
        <div class="empty">در حال بارگذاری پرونده…</div>
    </div>
</main>

@push('scripts')
<script>
(() => {
    const userId = @json($userId);
    const content = document.getElementById('content');

    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));

    const formatSize = (bytes) => {
        if (!bytes) return '—';
        const units = ['B', 'KB', 'MB', 'GB'];
        let size = Number(bytes);
        let unit = 0;
        while (size >= 1024 && unit < units.length - 1) { size /= 1024; unit++; }
        return `${size.toFixed(size >= 10 || unit === 0 ? 0 : 1)} ${units[unit]}`;
    };

    const statusLabel = (status) => ({
        draft: 'پیش‌نویس',
        submitted: 'ارسال شده',
        reviewed: 'بررسی شده',
        approved: 'تأیید شده',
        rejected: 'رد شده',
    }[status] || status || '—');

    function renderCategory(category) {
        const badge = category.has_file
            ? '<span class="badge badge-ok">دارد</span>'
            : (category.required
                ? '<span class="badge badge-missing">نیاز به بارگذاری</span>'
                : '<span class="badge badge-optional">اختیاری</span>');

        const docs = category.documents || [];
        const list = docs.length
            ? `<ul class="doc-list">${docs.map((doc) => `
                <li class="doc-item">
                    <div>
                        <div>${esc(doc.original_filename)}</div>
                        <div class="doc-meta">
                            ${doc.subitem_key ? esc(doc.subitem_key) + ' — ' : ''}
                            نسخه ${doc.version} — ${formatSize(doc.file_size)}
                            ${doc.is_hr_only ? ' — مخصوص منابع انسانی' : ''}
                        </div>
                    </div>
                    <a class="btn" href="/api/v1/hr/users/${userId}/personnel-documents/${encodeURIComponent(doc.id)}/download">دانلود</a>
                </li>`).join('')}</ul>`
            : '<div class="category-empty">فایلی بارگذاری نشده است.</div>';

        return `<section class="category">
            <div class="category-head">
                <div class="category-title">${esc(category.label)} ${badge}</div>
            </div>
            ${list}
        </section>`;
    }

    async function load() {
        try {
            const resp = await fetch(`/api/v1/hr/users/${userId}/personnel-documents`, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            if (resp.status === 403) throw new Error('دسترسی به این پرونده مجاز نیست.');
            if (!resp.ok) throw new Error('خطا در دریافت پرونده پرسنلی.');

            const payload = await resp.json();
            const user = payload.user || {};
            const summary = payload.summary || {};
            const categories = payload.categories || [];
            const latest = payload.latest_submission;

            const latestHtml = latest
                ? `<span class="status-badge status-${esc(latest.status)}">${statusLabel(latest.status)}</span>`
                : '<span class="status-badge status-draft">بدون ارسال</span>';

            content.innerHTML = `
                <div class="profile-head">
                    <div>
                        <h2>${esc(user.name || 'بدون نام')}</h2>
                        <div class="profile-sub">
                            <span dir="ltr">${esc(user.email || '—')}</span>
                            <span dir="ltr">${esc(user.phone_number || '—')}</span>
                        </div>
                    </div>
                    <div>${latestHtml}</div>
                </div>

                <div class="stats-grid">
                    <div class="stat-card"><div class="stat-label">فایل‌های بارگذاری‌شده</div><div class="stat-value">${summary.documents_total ?? 0}</div></div>
                    <div class="stat-card"><div class="stat-label">دسته‌های تکمیل‌شده</div><div class="stat-value">${summary.categories_with_files ?? 0} / ${summary.categories_total ?? 0}</div></div>
                    <div class="stat-card"><div class="stat-label">دسته‌های الزامی ناقص</div><div class="stat-value">${(summary.required_missing || []).length}</div></div>
                </div>

                ${(summary.required_missing || []).length ? `
                    <div class="profile-head">
                        <div class="profile-sub">موارد الزامی ناقص: ${summary.required_missing.map(esc).join('، ')}</div>
                    </div>` : ''}

                ${categories.map(renderCategory).join('')}
            `;
        } catch (error) {
            content.innerHTML = `<div class="error">${esc(error.message)}</div>`;
        }

        await loadAssignments();
    }

    async function loadAssignments() {
        try {
            // Load ProcessMaker process definitions from config
            const resp = await fetch('/api/v1/hr/processes', {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            });
            if (!resp.ok) throw new Error('خطا در دریافت فرآیندها.');

            const payload = await resp.json();
            const processes = payload.data || [];
            const select = document.getElementById('assignmentSelect');

            // Keep the placeholder option
            select.innerHTML = '<option value="">انتخاب فرآیند...</option>';

            processes.forEach((p) => {
                const option = document.createElement('option');
                option.value = p.key; // 'req1' or 'req2'
                option.textContent = p.label || 'بدون عنوان';
                select.appendChild(option);
            });

            if (processes.length === 0) {
                const option = document.createElement('option');
                option.value = '';
                option.textContent = 'فرآیند فعالی یافت نشد';
                option.disabled = true;
                select.appendChild(option);
            }
        } catch (error) {
            const select = document.getElementById('assignmentSelect');
            select.innerHTML = '<option value="">خطا در بارگذاری فرآیندها</option>';
            select.disabled = true;
        }
    }

    async function sendLink() {
        const select = document.getElementById('assignmentSelect');
        const processId = select.value;
        const result = document.getElementById('sendLinkResult');
        const output = document.getElementById('sendLinkOutput');
        const btn = document.getElementById('sendLinkBtn');

        if (!processId) {
            result.textContent = 'لطفاً فرآیند را انتخاب کنید.';
            result.style.color = 'var(--danger)';
            return;
        }

        btn.disabled = true;
        btn.textContent = 'در حال ارسال…';
        result.textContent = '';
        output.style.display = 'none';

        try {
            const resp = await fetch(`/api/v1/hr/processes/${encodeURIComponent(processId)}/start`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                body: JSON.stringify({}),
            });

            if (resp.status === 403) throw new Error('دسترسی برای ارسال لینک مجاز نیست.');
            if (!resp.ok) throw new Error('خطا در ایجاد فرآیند در فرآیندمهکر.');

            const data = await resp.json();

            result.textContent = data.message ?? 'درخواست با موفقیت ایجاد شد.';
            result.style.color = 'var(--success)';

            output.style.display = 'block';
            output.innerHTML = `<strong>لینک تکمیل:</strong> <a href="${esc(data.link)}" target="_blank" style="color: var(--sima-brand); text-decoration: underline;">${esc(data.link)}</a><br><small style="color: var(--sima-muted);">لینک همچنین در لاگ ثبت شده است.</small>`;
        } catch (error) {
            result.textContent = error.message;
            result.style.color = 'var(--danger)';
        } finally {
            btn.disabled = false;
            btn.textContent = 'ارسال لینک تکمیل';
        }
    }

    document.getElementById('assignmentSelect')?.addEventListener('change', (e) => {
        const btn = document.getElementById('sendLinkBtn');
        btn.disabled = !e.target.value;
    });

    document.getElementById('sendLinkBtn')?.addEventListener('click', sendLink);

    load();
})();
</script>
@endpush
@endsection
