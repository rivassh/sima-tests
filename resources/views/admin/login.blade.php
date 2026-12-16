<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>ورود مدیر — ســـیــمـا</title>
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
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            background: var(--bg);
            color: var(--text);
            font-family: system-ui, -apple-system, "Segoe UI", Tahoma, sans-serif;
            font-size: 15px;
            line-height: 1.7;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }

        .card {
            width: 100%;
            max-width: 420px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 0.75rem;
            padding: 1.75rem;
        }

        .header {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1.25rem;
        }

        .header img { width: 36px; height: 36px; }

        .title {
            font-size: 1.1rem;
            font-weight: 600;
            margin: 0;
        }

        .subtitle {
            margin: 0;
            color: var(--muted);
            font-size: 0.875rem;
        }

        .field { margin-bottom: 1rem; }

        label {
            display: block;
            margin-bottom: 0.35rem;
            font-size: 0.875rem;
            color: var(--text);
        }

        input[type="email"],
        input[type="password"] {
            width: 100%;
            padding: 0.65rem 0.75rem;
            border: 1px solid var(--border);
            border-radius: 0.5rem;
            font-size: 0.95rem;
            font-family: inherit;
            background: #fff;
            color: var(--text);
        }

        input:focus {
            outline: none;
            border-color: var(--brand);
            box-shadow: 0 0 0 3px var(--brand-soft);
        }

        .btn {
            width: 100%;
            margin-top: 0.5rem;
            padding: 0.7rem 1rem;
            background: var(--brand);
            color: #fff;
            border: none;
            border-radius: 0.5rem;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            font-family: inherit;
        }

        .btn:hover { opacity: 0.95; }

        .alert {
            background: var(--danger-soft);
            color: var(--danger);
            border: 1px solid #fecaca;
            border-radius: 0.5rem;
            padding: 0.75rem 1rem;
            margin-bottom: 1rem;
            font-size: 0.875rem;
        }

        .alert ul { margin: 0; padding-right: 1.25rem; }
    </style>
</head>
<body>
    <div class="card">
        <div class="header">
            <img src="/images/brand/logo-icon.png" alt="Sima">
            <div>
                <p class="title">ورود مدیر</p>
                <p class="subtitle">دسترسی به پنل مدیریت</p>
            </div>
        </div>

        @if ($errors->any())
            <div class="alert">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('admin.login.submit') }}">
            @csrf
            <div class="field">
                <label for="email">ایمیل</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email">
            </div>
            <div class="field">
                <label for="password">رمز عبور</label>
                <input id="password" name="password" type="password" required autocomplete="current-password">
            </div>
            <button type="submit" class="btn">ورود</button>
        </form>
    </div>
</body>
</html>
