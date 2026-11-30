<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>مدیریت موضوعات چت — ســـیــمـا</title>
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

        label { display: block; font-size: 0.85rem; color: var(--muted); margin-bottom: 0.25rem; font-weight: 500; }

        input[type="text"],
        input[type="number"],
        textarea,
        select {
            width: 100%;
            padding: 0.5rem 0.75rem;
            border: 1px solid var(--border);
            border-radius: 0.5rem;
            background: var(--surface);
            color: var(--text);
            font-size: 0.9rem;
            margin-bottom: 0.75rem;
            font-family: inherit;
        }

        input[type="checkbox"] {
            width: auto;
            margin: 0 0.25rem 0 0;
            vertical-align: middle;
        }

        textarea {
            min-height: 90px;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 0.8rem;
            resize: vertical;
        }

        .field-error {
            color: var(--danger);
            font-size: 0.8rem;
            margin-top: 0.25rem;
            display: block;
        }

        input.error,
        textarea.error {
            border-color: var(--danger);
        }

        details {
            margin-bottom: 0.75rem;
            border: 1px solid var(--border);
            border-radius: 0.75rem;
            background: var(--surface);
        }

        summary {
            padding: 0.75rem 1rem;
            cursor: pointer;
            font-weight: 600;
            outline: none;
            list-style: none;
        }

        summary::-webkit-details-marker { display: none; }

        summary:hover { background: var(--brand-soft); }

        details[open] summary {
            border-bottom: 1px solid var(--border);
            border-radius: 0.75rem 0.75rem 0 0;
        }

        .enabled-row {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .enabled-row input[type="checkbox"] {
            margin: 0;
        }
    </style>
</head>
<body>

<div class="header">
    <div class="logo">
        <img src="/images/brand/logo-icon.png" alt="">
        <span>مدیریت موضوعات چت</span>
    </div>
    <nav class="nav">
        <a href="/chat">گفتگو</a>
        <a href="/">داشبورد</a>
        <a href="/admin/guardrails">نگه‌بان‌ها</a>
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
            <span>🔄</span> همگام‌سازی از پکیج‌های composers
        </div>
        <p class="card-desc">موضوعات تعریف‌شده در extra.chat-topics پکیج‌های composers را شناسایی کرده و در دیتابیس ثبت می‌کند.</p>
        <form method="POST" action="{{ route('admin.chat.topics.sync') }}">
            @csrf
            <button type="submit" class="btn">همگام‌سازی از پکیج‌های composers</button>
        </form>
    </div>

    <details class="section">
        <summary>➕ افزودن موضوع جدید</summary>
        <form method="POST" action="{{ route('admin.chat.topics.store') }}" onsubmit="return validateJsonForm(this)">
            @csrf
            <div class="grid">
                <div class="card">
                    <label>Slug <span class="mono" style="font-weight:normal;">(فقط حروف کوچک، عدد، خط‌تون، زیرخط)</span></label>
                    <input type="text" name="slug" required placeholder="recruitment" value="{{ old('slug') }}">
                    @error('slug')
                        <span class="field-error">{{ $message }}</span>
                    @enderror

                    <label>Label</label>
                    <input type="text" name="label" required placeholder="مقاله‌های استخدامی" value="{{ old('label') }}">
                    @error('label')
                        <span class="field-error">{{ $message }}</span>
                    @enderror

                    <label>Default Collection</label>
                    <input type="text" name="default_collection" placeholder="jobvision-chat" value="{{ old('default_collection') }}">
                    @error('default_collection')
                        <span class="field-error">{{ $message }}</span>
                    @enderror

                    <label>Prompt Base Slug</label>
                    <input type="text" name="prompt_base_slug" placeholder="base.persona" value="{{ old('prompt_base_slug') }}">

                    <label>Prompt Classifier Slug</label>
                    <input type="text" name="prompt_classifier_slug" placeholder="classifier.intent" value="{{ old('prompt_classifier_slug') }}">

                    <label>Sort Order</label>
                    <input type="number" name="sort_order" value="{{ old('sort_order', 0) }}">
                    @error('sort_order')
                        <span class="field-error">{{ $message }}</span>
                    @enderror

                    <div class="enabled-row" style="margin-bottom: 0.75rem;">
                        <input type="checkbox" name="enabled" id="new_enabled" checked>
                        <label for="new_enabled" style="margin:0;">فعال</label>
                    </div>
                </div>
            </div>

            <div class="section" style="margin-top:1rem;">
                <div class="section-title"><span>📄</span> تنظیمات JSON</div>
                <div class="grid">
                    <div class="card">
                        <label>Collections (JSON array)</label>
                        <textarea name="collections" class="json-field">{{ old('collections', $topics->first() ? json_encode($topics->first()->collections, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '[]') }}</textarea>
                        <span class="mono">مثال: <code>["jobs", "candidates"]</code></span>
                    </div>
                    <div class="card">
                        <label>Allowed Tools (JSON array)</label>
                        <textarea name="allowed_tools" class="json-field">{{ old('allowed_tools', $topics->first() ? json_encode($topics->first()->allowed_tools, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '[]') }}</textarea>
                        <span class="mono">مثال: <code>["retrieve_context", "vector_search"]</code></span>
                    </div>
                    <div class="card">
                        <label>Examples (JSON array)</label>
                        <textarea name="examples" class="json-field">{{ old('examples', $topics->first() ? json_encode($topics->first()->examples, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '[]') }}</textarea>
                        <span class="mono">مثال: <code>["example 1", "example 2"]</code></span>
                    </div>
                    <div class="card">
                        <label>Guardrail Config (JSON object)</label>
                        <textarea name="guardrail_config" class="json-field">{{ old('guardrail_config', $topics->first() ? json_encode($topics->first()->guardrail_config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '{}') }}</textarea>
                        <span class="mono">مثال: <code>{"pii_enabled": true}</code></span>
                    </div>
                    <div class="card">
                        <label>Guardrail Rules (JSON array)</label>
                        <textarea name="guardrail_rules" class="json-field">{{ old('guardrail_rules', $topics->first() ? json_encode($topics->first()->guardrail_rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '[]') }}</textarea>
                        <span class="mono">مثال: <code>[]</code></span>
                    </div>
                    <div class="card">
                        <label>Chat Actions Config (JSON object)</label>
                        <textarea name="chat_actions_config" class="json-field">{{ old('chat_actions_config', $topics->first() ? json_encode($topics->first()->chat_actions_config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '{}') }}</textarea>
                        <span class="mono">مثال: <code>{}</code></span>
                    </div>
                </div>
            </div>

            <div class="grid" style="margin-top:1rem;">
                <div class="card">
                    <label>Source</label>
                    <input type="text" name="source" placeholder="admin" value="{{ old('source', 'admin') }}">
                    <label>Package Name</label>
                    <input type="text" name="package_name" placeholder="vendor/package" value="{{ old('package_name') }}">
                </div>
            </div>

            <button type="submit" class="btn">ایجاد موضوع</button>
        </form>
    </details>

    <div class="section">
        <div class="section-title">
            <span>📋</span> لیست موضوعات
        </div>

        @if ($topics->isEmpty())
            <div class="empty-state">هیچ موضوعی ثبت نشده است.</div>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Slug</th>
                        <th>Label</th>
                        <th>فعال</th>
                        <th>Sort Order</th>
                        <th>Source</th>
                        <th>Package</th>
                        <th>عملیات</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($topics as $topic)
                        <tr>
                            <td class="mono">{{ $topic->slug }}</td>
                            <td>{{ $topic->label }}</td>
                            <td>
                                <span class="status-badge {{ $topic->enabled ? 'status-enabled' : 'status-disabled' }}">
                                    {{ $topic->enabled ? 'فعال' : 'غیرفعال' }}
                                </span>
                            </td>
                            <td>{{ $topic->sort_order ?? '-' }}</td>
                            <td class="mono">{{ $topic->source ?? '-' }}</td>
                            <td class="mono">{{ $topic->package_name ?? '-' }}</td>
                            <td>
                                <details style="display:inline-block; margin:0; border:none; padding:0; background:transparent;">
                                    <summary style="padding:0; background:none; font-weight:normal;">ویرایش</summary>
                                    <form method="POST" action="{{ route('admin.chat.topics.update', $topic) }}" onsubmit="return validateJsonForm(this)" style="margin:0.5rem 0;">
                                        @csrf
                                        @method('PUT')
                                        <div class="grid">
                                            <div class="card" style="padding:1rem;">
                                                <label>Label</label>
                                                <input type="text" name="label" required value="{{ old('label_' . $topic->id, $topic->label) }}">
                                                @error('label_' . $topic->id)
                                                    <span class="field-error">{{ $message }}</span>
                                                @enderror

                                                <label>Default Collection</label>
                                                <input type="text" name="default_collection" value="{{ old('default_collection_' . $topic->id, $topic->default_collection) }}">

                                                <label>Prompt Base Slug</label>
                                                <input type="text" name="prompt_base_slug" value="{{ old('prompt_base_slug_' . $topic->id, $topic->prompt_base_slug) }}">

                                                <label>Prompt Classifier Slug</label>
                                                <input type="text" name="prompt_classifier_slug" value="{{ old('prompt_classifier_slug_' . $topic->id, $topic->prompt_classifier_slug) }}">

                                                <label>Sort Order</label>
                                                <input type="number" name="sort_order" value="{{ old('sort_order_' . $topic->id, $topic->sort_order) }}">

                                                <div class="enabled-row">
                                                    <input type="checkbox" name="enabled" id="edit_enabled_{{ $topic->id }}" {{ $topic->enabled ? 'checked' : '' }}>
                                                    <label for="edit_enabled_{{ $topic->id }}" style="margin:0;">فعال</label>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="section" style="margin-top:1rem; padding:1rem;">
                                            <div class="section-title" style="font-size:0.9rem; margin-bottom:0.5rem;"><span>📄</span> تنظیمات JSON</div>
                                            <div class="grid">
                                                <div class="card" style="padding:1rem;">
                                                    <label>Collections</label>
                                                    <textarea name="collections" class="json-field">{{ old('collections_' . $topic->id, json_encode($topic->collections, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) }}</textarea>
                                                </div>
                                                <div class="card" style="padding:1rem;">
                                                    <label>Allowed Tools</label>
                                                    <textarea name="allowed_tools" class="json-field">{{ old('allowed_tools_' . $topic->id, json_encode($topic->allowed_tools, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) }}</textarea>
                                                </div>
                                                <div class="card" style="padding:1rem;">
                                                    <label>Examples</label>
                                                    <textarea name="examples" class="json-field">{{ old('examples_' . $topic->id, json_encode($topic->examples, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) }}</textarea>
                                                </div>
                                                <div class="card" style="padding:1rem;">
                                                    <label>Guardrail Config</label>
                                                    <textarea name="guardrail_config" class="json-field">{{ old('guardrail_config_' . $topic->id, json_encode($topic->guardrail_config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) }}</textarea>
                                                </div>
                                                <div class="card" style="padding:1rem;">
                                                    <label>Guardrail Rules</label>
                                                    <textarea name="guardrail_rules" class="json-field">{{ old('guardrail_rules_' . $topic->id, json_encode($topic->guardrail_rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) }}</textarea>
                                                </div>
                                                <div class="card" style="padding:1rem;">
                                                    <label>Chat Actions Config</label>
                                                    <textarea name="chat_actions_config" class="json-field">{{ old('chat_actions_config_' . $topic->id, json_encode($topic->chat_actions_config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) }}</textarea>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="grid" style="margin-top:1rem;">
                                            <div class="card" style="padding:1rem;">
                                                <label>Source</label>
                                                <input type="text" name="source" value="{{ old('source_' . $topic->id, $topic->source) }}">
                                                <label>Package Name</label>
                                                <input type="text" name="package_name" value="{{ old('package_name_' . $topic->id, $topic->package_name) }}">
                                            </div>
                                        </div>

                                        <button type="submit" class="btn" style="margin-top:0.75rem;">ذخیره تغییرات</button>
                                    </form>
                                </details>

                                <form method="POST" action="{{ route('admin.chat.topics.destroy', $topic) }}" onsubmit="return confirm('آیا مطمئن هستید که می‌خواهید این موضوع را حذف کنید؟')" style="display:inline; margin-left:0.5rem;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger" style="font-size:0.8rem; padding:0.35rem 0.6rem;">حذف</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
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
                        <th>Slug</th>
                        <th>کاربر</th>
                        <th>تغییرات</th>
                        <th>زمان</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($auditLogs as $log)
                        <tr>
                            <td>{{ $log->action }}</td>
                            <td class="mono">{{ $log->target_id }}</td>
                            <td>{{ $log->user->name ?? $log->user->email ?? '—' }}</td>
                            <td>
                                <span class="mono">
                                    @php
                                        $changes = $log->changes;
                                    @endphp
                                    @if (isset($changes['created']))
                                        ایجاد: {{ $changes['created']['slug'] ?? '-' }}
                                    @elseif (isset($changes['deleted']))
                                        حذف: {{ $changes['deleted'] }}
                                    @elseif (isset($changes['previous']) && isset($changes['current']))
                                        @if (isset($changes['previous']['label']) && isset($changes['current']['label']))
                                            {{ $changes['previous']['label'] }} → {{ $changes['current']['label'] }}
                                        @endif
                                        @if (isset($changes['previous']['enabled']) || isset($changes['current']['enabled']))
                                            (فعال: {{ $changes['previous']['enabled'] ?? '-' }} → {{ $changes['current']['enabled'] ?? '-' }})
                                        @endif
                                    @else
                                        –
                                    @endif
                                </span>
                            </td>
                            <td>{{ $log->created_at }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

</div>

<script>
    const token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    function validateJsonForm(form) {
        const textareas = form.querySelectorAll('textarea.json-field');
        for (let ta of textareas) {
            const name = ta.getAttribute('name');
            const val = ta.value.trim();
            if (val === '') continue;
            try {
                JSON.parse(val);
            } catch (e) {
                ta.classList.add('error');
                let existing = ta.parentNode.querySelector('.field-error');
                if (!existing) {
                    existing = document.createElement('span');
                    existing.className = 'field-error';
                    ta.parentNode.appendChild(existing);
                }
                existing.textContent = 'JSON نامعتبر است: ' + e.message;
                return false;
            }
        }
        return true;
    }

    document.querySelectorAll('textarea.json-field').forEach(function(ta) {
        ta.addEventListener('input', function() {
            this.classList.remove('error');
            const err = this.parentNode.querySelector('.field-error');
            if (err) err.remove();
        });
    });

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
