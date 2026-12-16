@props(['candidate' => null])

@php
    use App\Models\Candidate;

    $c = is_array($candidate) ? $candidate : ($candidate ? $candidate->toArray() : []);
    $fullName = $c['full_name'] ?? 'بدون نام';
    $email = $c['email'] ?? '—';
    $phone = $c['phone'] ?? '—';
    $skillsRaw = $c['skills'] ?? [];
    $skills = is_array($skillsRaw) ? $skillsRaw : [];
    $status = $c['status'] ?? Candidate::STATUS_APPLIED;
    $experience = $c['experience_years'] ?? null;
    $source = $c['source'] ?? '—';
    $createdAt = $c['created_at'] ?? null;

    $statusLabels = [
        Candidate::STATUS_APPLIED => 'درخواست داده',
        Candidate::STATUS_REVIEWED => 'بررسی شده',
        Candidate::STATUS_SHORTLISTED => 'شورت‌لیست',
        Candidate::STATUS_REJECTED => 'رد شده',
        Candidate::STATUS_HIRED => 'پذیرفته شده',
        Candidate::STATUS_ARCHIVED => 'بایگانی',
    ];
    $statusLabel = $statusLabels[$status] ?? $status;
    $badgeClass = 'status-' . $status;
@endphp

<div class="candidate-card" role="article" aria-label="کارت کاندید @{{ $fullName }}">
    <div class="candidate-card__body">
        <div class="candidate-card__header">
            <h3 class="candidate-card__name" x-text="@js($fullName)">{{ $fullName }}</h3>
            <span class="candidate-card__status status-badge {{ $badgeClass }}" x-text="@js($statusLabel)">{{ $statusLabel }}</span>
        </div>

        <div class="candidate-card__contact">
            <span class="candidate-card__email">{{ $email }}</span>
            @if ($phone !== '—')
                <span class="candidate-card__phone">{{ $phone }}</span>
            @endif
        </div>

        @if (count($skills) > 0)
            <div class="candidate-card__skills">
                @foreach (array_slice($skills, 0, 4) as $skill)
                    <span class="skill-badge" x-text="@js($skill)">{{ $skill }}</span>
                @endforeach
                @if (count($skills) > 4)
                    <span class="skill-badge skill-badge--more">
                        + {{ count($skills) - 4 }}
                    </span>
                @endif
            </div>
        @endif

        <div class="candidate-card__meta">
            @if ($experience !== null)
                <span class="meta-item"><span class="meta-label">تجربه:</span> <span class="meta-value">{{ $experience }} سال</span></span>
            @endif
            <span class="meta-item"><span class="meta-label">منبع:</span> <span class="meta-value">{{ $source }}</span></span>
            @if ($createdAt)
                <span class="meta-item"><span class="meta-label">ایجاد:</span> <span class="meta-value">{{ \Carbon\Carbon::parse($createdAt)->locale('fa')->format('Y/m/d') }}</span></span>
            @endif
        </div>
    </div>
</div>

<style>
    .candidate-card {
        background: var(--sima-surface);
        border: 1px solid var(--sima-border);
        border-radius: var(--sima-radius, 12px);
        padding: 16px;
        display: flex;
        flex-direction: column;
        gap: 12px;
    }

    .candidate-card__body {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }

    .candidate-card__header {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 8px;
    }

    .candidate-card__name {
        margin: 0;
        font-size: 15px;
        font-weight: 600;
        color: var(--sima-text);
        line-height: 1.4;
    }

    .candidate-card__status {
        font-size: 11px;
        font-weight: 600;
        padding: 3px 9px;
        border-radius: 999px;
        white-space: nowrap;
    }

    .candidate-card__contact {
        display: flex;
        flex-direction: column;
        gap: 2px;
    }

    .candidate-card__email,
    .candidate-card__phone {
        font-size: 13px;
        color: var(--sima-muted);
        text-decoration: none;
    }

    .candidate-card__email {
        color: var(--sima-text);
    }

    .candidate-card__skills {
        display: flex;
        flex-wrap: wrap;
        gap: 5px;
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

    .candidate-card__meta {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        font-size: 12px;
        color: var(--sima-muted);
    }

    .meta-item {
        display: flex;
        align-items: center;
        gap: 4px;
    }

    .meta-label {
        font-weight: 500;
    }

    .meta-value {
        color: var(--sima-text);
    }

    @media (max-width: 640px) {
        .candidate-card__header {
            flex-direction: column;
            align-items: flex-start;
            gap: 6px;
        }
        .candidate-card__meta {
            flex-direction: column;
            gap: 6px;
        }
    }
</style>
