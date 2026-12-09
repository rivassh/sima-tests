@extends('layouts.app')

@section('title', 'پرونده کاندید — ' . ($candidate->full_name ?: 'بدون نام'))

@php
    $statusLabels = [
        'applied' => 'درخواست داده',
        'reviewed' => 'بررسی شده',
        'shortlisted' => 'شورت‌لیست',
        'rejected' => 'رد شده',
        'hired' => 'پذیرفته شده',
        'archived' => 'بایگانی',
    ];
    $status = $candidate->status ?: 'applied';
    $statusLabel = $statusLabels[$status] ?? $status;
    // The job-board status (JobVision applicationStatus label) takes visual
    // precedence when present; the internal pipeline status still drives the
    // color class so the badge stays consistent with the kanban board.
    $boardStatus = $candidate->board_status;
    $badgeText = $boardStatus ?: $statusLabel;
    $badgeClass = 'status-' . $status;
    $rawProfile = is_array($candidate->raw_profile) ? $candidate->raw_profile : [];
    $summary = $rawProfile['raw_text'] ?? null;
    $skills = is_array($candidate->skills) ? $candidate->skills : [];
    $jobPost = $candidate->jobPost;
@endphp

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
    .header h1 { margin: 0; font-size: 20px; font-weight: 600; color: var(--sima-text); display: flex; align-items: center; gap: 10px; }
    .header h1 img { width: 36px; height: 36px; }
    .header-nav { display: flex; gap: 8px; }
    .header-nav a { padding: 8px 12px; border-radius: 6px; color: var(--sima-muted); text-decoration: none; font-size: 14px; font-weight: 500; transition: all 0.2s; }
    .header-nav a:hover, .header-nav a.active { background: var(--sima-brand-soft); color: var(--sima-brand); }

    .container { max-width: 1200px; margin: 0 auto; padding: 24px; }

    .back-link { display: inline-flex; align-items: center; gap: 6px; color: var(--sima-brand); text-decoration: none; font-size: 14px; margin-bottom: 16px; }
    .back-link:hover { text-decoration: underline; }

    .profile-head {
        background: var(--sima-surface);
        border: 1px solid var(--sima-border);
        border-radius: 14px;
        padding: 24px;
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
        margin-bottom: 20px;
    }
    .profile-head h2 { margin: 0 0 6px; font-size: 24px; color: var(--sima-text); }
    .profile-sub { color: var(--sima-muted); font-size: 14px; display: flex; flex-wrap: wrap; gap: 14px; }
    .profile-sub span { display: inline-flex; align-items: center; gap: 5px; }

    .status-badge { display: inline-flex; align-items: center; gap: 4px; padding: 5px 12px; border-radius: 999px; font-size: 13px; font-weight: 600; }
    .status-applied { background: color-mix(in srgb, var(--sima-brand), transparent 88%); color: var(--sima-brand); }
    .status-reviewed { background: color-mix(in srgb, var(--sima-brand), transparent 84%); color: var(--sima-brand); }
    .status-shortlisted { background: color-mix(in srgb, var(--sima-success), transparent 88%); color: var(--sima-success); }
    .status-rejected { background: color-mix(in srgb, var(--sima-error), transparent 88%); color: var(--sima-error); }
    .status-hired { background: color-mix(in srgb, var(--sima-warning), transparent 88%); color: var(--sima-warning); }
    .status-archived { background: color-mix(in srgb, var(--sima-muted), transparent 88%); color: var(--sima-muted); }

    .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px; }
    .card {
        background: var(--sima-surface);
        border: 1px solid var(--sima-border);
        border-radius: 14px;
        padding: 20px 22px;
    }
    .card h3 { margin: 0 0 14px; font-size: 15px; color: var(--sima-text); font-weight: 700; display: flex; align-items: center; gap: 8px; }
    .card h3 .dot { width: 8px; height: 8px; border-radius: 50%; background: var(--sima-brand); }

    .info-list { display: grid; grid-template-columns: auto 1fr; gap: 8px 16px; margin: 0; }
    .info-list dt { color: var(--sima-muted); font-size: 13px; }
    .info-list dd { margin: 0; color: var(--sima-text); font-size: 14px; word-break: break-word; }

    .skills { display: flex; flex-wrap: wrap; gap: 6px; }
    .skill-badge { font-size: 12px; padding: 3px 10px; background: var(--sima-brand-soft); color: var(--sima-brand); border-radius: 999px; font-weight: 500; }

    .summary-text { color: var(--sima-text); font-size: 14px; white-space: pre-wrap; margin: 0; }

    .job-chip { display: inline-flex; flex-direction: column; gap: 2px; background: var(--sima-brand-soft); border: 1px solid color-mix(in srgb, var(--sima-brand), transparent 40%); border-radius: 10px; padding: 8px 14px; }
    .job-chip .job-title { font-weight: 600; color: var(--sima-brand); }
    .job-chip .job-meta { color: var(--sima-muted); font-size: 12px; }
    .muted-note { color: var(--sima-muted); font-size: 13px; }

    .assessments { display: flex; flex-direction: column; gap: 12px; }
    .assessment {
        border: 1px solid var(--sima-border);
        border-radius: 10px;
        padding: 14px 16px;
        background: color-mix(in srgb, var(--sima-surface), transparent 80%);
    }
    .assessment-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-bottom: 10px; }
    .assessment-title { font-weight: 600; color: var(--sima-text); }
    .score-row { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 8px; }
    .score { font-size: 12px; color: var(--sima-muted); background: var(--sima-surface); border: 1px solid var(--sima-border); border-radius: 8px; padding: 4px 10px; }
    .score strong { color: var(--sima-text); }
    .reasoning { margin: 0; padding-right: 18px; color: var(--sima-muted); font-size: 13px; }
    .reasoning li { margin-bottom: 3px; }

    .shortlist-pill { font-size: 12px; font-weight: 600; border-radius: 999px; padding: 3px 10px; }
    .shortlist-yes { background: color-mix(in srgb, var(--sima-success), transparent 88%); color: var(--sima-success); }
    .shortlist-no { background: color-mix(in srgb, var(--sima-surface), transparent 70%); color: var(--sima-muted); }

    @media (max-width: 768px) {
        .container { padding: 16px; }
        .profile-head { padding: 18px; }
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
<header class="header" role="banner">
    <div class="header-inner">
        <h1><img src="/images/brand/logo-icon.png" alt=""> <span>ســـیــمـا — پرونده کاندید</span></h1>
        <nav class="header-nav" aria-label="HR Navigation">
            <a href="/hr/dashboard">داشبورد</a>
            <a href="/hr/departments">دپارتمان‌ها</a>
            <a href="/hr/users">کارمندان</a>
            <a href="/hr/candidates" class="active">کاندیدها</a>
            <a href="/hr/kanban">کانبان</a>
        </nav>
    </div>
</header>

<main class="container" role="main">
    <a class="back-link" href="/hr/candidates">→ بازگشت به فهرست کاندیدها</a>

    <div class="profile-head">
        <div>
            <h2>{{ $candidate->full_name ?: 'بدون نام' }}</h2>
            <div class="profile-sub">
                @if($candidate->email)<span dir="ltr">{{ $candidate->email }}</span>@endif
                @if($candidate->phone)<span dir="ltr">{{ $candidate->phone }}</span>@endif
                @if($candidate->location)<span>{{ $candidate->location }}</span>@endif
                @if($candidate->source)<span>منبع: {{ $candidate->source }}</span>@endif
            </div>
        </div>
        <span class="status-badge {{ $badgeClass }}">{{ $badgeText }}</span>
    </div>

    <div class="grid">
        <section class="card">
            <h3><span class="dot"></span>اطلاعات تماس و شغلی</h3>
            <dl class="info-list">
                <dt>ایمیل</dt>
                <dd dir="ltr">{{ $candidate->email ?: '—' }}</dd>
                <dt>تلفن</dt>
                <dd dir="ltr">{{ $candidate->phone ?: '—' }}</dd>
                <dt>موقعیت</dt>
                <dd>{{ $candidate->location ?: '—' }}</dd>
                <dt>سابقه کار</dt>
                <dd>{{ $candidate->experience_years ? $candidate->experience_years . ' سال' : '—' }}</dd>
                <dt>تحصیلات</dt>
                <dd>{{ $candidate->education_level ?: '—' }}</dd>
                <dt>نوع همکاری</dt>
                <dd>{{ $candidate->employment_type ?: '—' }}</dd>
                <dt>حقوق مورد انتظار</dt>
                <dd>{{ $candidate->expected_salary ? $candidate->expected_salary . ' ' . $candidate->currency : '—' }}</dd>
                <dt>تاریخ ایجاد</dt>
                <dd>{{ optional($candidate->created_at)->format('Y/m/d') ?: '—' }}</dd>
            </dl>
        </section>

        <section class="card">
            <h3><span class="dot"></span>مهارت‌ها</h3>
            @if(count($skills) > 0)
                <div class="skills">
                    @foreach($skills as $skill)
                        <span class="skill-badge">{{ $skill }}</span>
                    @endforeach
                </div>
            @else
                <p class="muted-note">مهارتی ثبت نشده است.</p>
            @endif
        </section>

        <section class="card">
            <h3><span class="dot"></span>فرصت شغلی مرتبط</h3>
            @if($jobPost)
                <div class="job-chip">
                    <span class="job-title">{{ $jobPost->title }}</span>
                    <span class="job-meta">
                        {{ $jobPost->company ?: '—' }}
                        @if($jobPost->location) · {{ $jobPost->location }} @endif
                        @if($jobPost->status) · {{ $jobPost->status }} @endif
                    </span>
                </div>
            @else
                <p class="muted-note">این کاندید به فرصت شغلی خاصی متصل نیست.</p>
            @endif
        </section>

        @if($summary)
        <section class="card" style="grid-column: 1 / -1;">
            <h3><span class="dot"></span>خلاصه رزومه</h3>
            <p class="summary-text">{{ $summary }}</p>
        </section>
        @endif
    </div>

    <section class="card" style="margin-top: 20px;">
        <h3><span class="dot"></span>ارزیابی‌ها (Assessments)</h3>
        @if($assessments->isEmpty())
            <p class="muted-note">ارزیابی‌ای برای این کاندید ثبت نشده است.</p>
        @else
            <div class="assessments">
                @foreach($assessments as $assessment)
                    <div class="assessment">
                        <div class="assessment-head">
                            <span class="assessment-title">{{ $assessment->job_title ?: 'بدون عنوان' }}</span>
                            <span class="shortlist-pill {{ $assessment->shortlisted ? 'shortlist-yes' : 'shortlist-no' }}">
                                {{ $assessment->shortlisted ? 'شورت‌لیست شده' : 'شورت‌لیست نشده' }}
                            </span>
                        </div>
                        <div class="score-row">
                            @if($assessment->technical_score !== null)
                                <span class="score">فنی: <strong>{{ $assessment->technical_score }}</strong></span>
                            @endif
                            @if($assessment->cultural_score !== null)
                                <span class="score">فرهنگی: <strong>{{ $assessment->cultural_score }}</strong></span>
                            @endif
                            @if($assessment->overall_score !== null)
                                <span class="score">کل: <strong>{{ $assessment->overall_score }}</strong></span>
                            @endif
                            @if($assessment->status)
                                <span class="score">وضعیت: <strong>{{ $assessment->status }}</strong></span>
                            @endif
                        </div>
                        @if(!empty($assessment->reasoning))
                            <ul class="reasoning">
                                @foreach((array) $assessment->reasoning as $reason)
                                    <li>{{ is_scalar($reason) ? $reason : json_encode($reason, JSON_UNESCAPED_UNICODE) }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</main>
@endsection