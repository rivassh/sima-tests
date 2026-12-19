@extends('layouts.app')

@section('title', 'ســـیــمـا — دپارتمان‌ها')

@push('styles')
<style>
    :root {
        --bg: var(--color-surface);
        --surface: var(--color-white);
        --border: var(--color-border);
        --text: var(--color-ink);
        --muted: var(--color-muted);
        --brand: var(--color-primary);
        --brand-soft: var(--color-primary-bg);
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

    .content { max-width: 1200px; margin: 0 auto; padding: 24px; }

    .departments-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 16px; margin-top: 24px; }

    .dept-card {
        background: var(--surface);
        border: 1px solid var(--border);
        border-radius: 12px;
        padding: 20px;
        display: flex;
        flex-direction: column;
        gap: 12px;
    }

    .dept-card h3 { margin: 0; font-size: 18px; font-weight: 600; color: var(--brand); }
    .dept-card p { margin: 0; font-size: 14px; color: var(--muted); }
    .dept-card .meta { font-size: 13px; color: var(--muted); margin-top: auto; }

    .empty { text-align: center; padding: 48px 24px; color: var(--muted); }
</style>
@endpush

@section('content')
<div class="header">
    <div class="header-inner">
        <div>
            <h1>دپارتمان‌ها</h1>
        </div>
    </div>
</div>

<div class="content">
    <div class="empty">
        <p>بدون دپارتمان ثبت‌شده.</p>
    </div>
</div>
@endsection
