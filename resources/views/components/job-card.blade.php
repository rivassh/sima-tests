@props(['job' => null, 'showApply' => false, 'applyUrl' => null])

@php
    $j = is_array($job) ? $job : ($job ? $job->toArray() : []);
    $title = $j['title'] ?? 'بدون عنوان';
    $company = $j['company'] ?? '—';
    $location = $j['location'] ?? '—';
    $description = $j['description'] ?? null;
    $skillsRaw = $j['skills'] ?? [];
    $skills = is_array($skillsRaw) ? $skillsRaw : [];
    $experience = $j['experience_years'] ?? null;
    $status = $j['status'] ?? 'active';
    $publishedAt = $j['published_at'] ?? null;

    $statusLabels = [
        'active' => 'فعال',
        'draft' => 'پیش‌نویس',
        'closed' => 'بسته',
        'archived' => 'بایگانی',
    ];
    $statusLabel = $statusLabels[$status] ?? $status;
    $statusClass = 'job-status-' . $status;
@endphp

<div class="job-card" role="article" aria-label="کارت شغل @{{ $title }}">
    <div class="job-card__body">
        <div class="job-card__header">
            <h3 class="job-card__title" x-text="@js($title)">{{ $title }}</h3>
            <span class="job-card__status {{ $statusClass }}">{{ $statusLabel }}</span>
        </div>

        <div class="job-card__company">{{ $company }}</div>

        <div class="job-card__location">
            <span class="job-card__meta-label">محل:</span> <span class="job-card__meta-value">{{ $location }}</span>
        </div>

        @if ($experience !== null)
            <div class="job-card__experience">
                <span class="job-card__meta-label">تجربه:</span> <span class="job-card__meta-value">{{ $experience }} سال</span>
            </div>
        @endif

        @if (count($skills) > 0)
            <div class="job-card__skills">
                <span class="job-card__skills-label">مهارت‌ها:</span>
                @foreach (array_slice($skills, 0, 5) as $skill)
                    <span class="skill-badge" x-text="@js($skill)">{{ $skill }}</span>
                @endforeach
                @if (count($skills) > 5)
                    <span class="skill-badge skill-badge--more">+ {{ count($skills) - 5 }}</span>
                @endif
            </div>
        @endif

        @if ($description)
            <div class="job-card__description">{{ $description }}</div>
        @endif

        @if ($publishedAt)
            <div class="job-card__published">
                منتشر شده: {{ \Carbon\Carbon::parse($publishedAt)->locale('fa')->format('Y/m/d') }}
            </div>
        @endif

        @if ($showApply && $applyUrl)
            <a href="{{ $applyUrl }}" class="job-card__apply" target="_blank" rel="noopener noreferrer">
                ارسال درخواست
            </a>
        @endif
    </div>
</div>

<style>
    .job-card {
        background: var(--sima-surface);
        border: 1px solid var(--sima-border);
        border-radius: var(--sima-radius, 12px);
        padding: 16px;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }

    .job-card__body {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .job-card__header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
    }

    .job-card__title {
        margin: 0;
        font-size: 16px;
        font-weight: 600;
        color: var(--sima-text);
        line-height: 1.4;
    }

    .job-card__status {
        font-size: 11px;
        font-weight: 600;
        padding: 3px 9px;
        border-radius: 999px;
        white-space: nowrap;
    }

    .job-status-active {
        background: color-mix(in srgb, var(--sima-success), transparent 88%);
        color: var(--sima-success);
    }
    .job-status-draft {
        background: color-mix(in srgb, var(--sima-warning), transparent 88%);
        color: var(--sima-warning);
    }
    .job-status-closed,
    .job-status-archived {
        background: color-mix(in srgb, var(--sima-muted), transparent 88%);
        color: var(--sima-muted);
    }

    .job-card__company {
        font-size: 13px;
        color: var(--sima-muted);
        font-weight: 500;
    }

    .job-card__location,
    .job-card__experience {
        font-size: 13px;
        color: var(--sima-text);
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .job-card__meta-label {
        color: var(--sima-muted);
        font-size: 12px;
    }

    .job-card__meta-value {
        color: var(--sima-text);
    }

    .job-card__skills {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 5px;
    }

    .job-card__skills-label {
        font-size: 12px;
        color: var(--sima-muted);
        font-weight: 500;
    }

    .skill-badge {
        font-size: 11px;
        padding: 2px 8px;
        background: var(--sima-brand-soft);
        color: var(--sima-brand);
        border-radius: 999px;
        font-weight: 500;
    }

    .skill-badge--more {
        background: color-mix(in srgb, var(--sima-surface), transparent 70%);
        color: var(--sima-muted);
    }

    .job-card__description {
        font-size: 13px;
        color: var(--sima-muted);
        line-height: 1.5;
        display: -webkit-box;
        overflow: hidden;
    }

    .job-card__published {
        font-size: 11px;
        color: var(--sima-muted);
        margin-top: 4px;
    }

    .job-card__apply {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        margin-top: 8px;
        padding: 8px 16px;
        background: var(--sima-brand);
        color: #ffffff;
        text-decoration: none;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 500;
        text-align: center;
    }

    .job-card__apply:hover {
        opacity: 0.9;
    }

    @media (max-width: 640px) {
        .job-card__header {
            flex-direction: column;
            align-items: flex-start;
            gap: 6px;
        }
    }
</style>
