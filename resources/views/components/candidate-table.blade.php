@props(['candidates' => [], 'showActions' => false])

@php
    use App\Models\Candidate;

    $candidates = is_array($candidates) ? $candidates : [];

    $statusLabels = [
        Candidate::STATUS_APPLIED => 'درخواست داده',
        Candidate::STATUS_REVIEWED => 'بررسی شده',
        Candidate::STATUS_SHORTLISTED => 'شورت‌لیست',
        Candidate::STATUS_REJECTED => 'رد شده',
        Candidate::STATUS_HIRED => 'پذیرفته شده',
        Candidate::STATUS_ARCHIVED => 'بایگانی',
    ];

    $columns = [
        'name' => 'نام',
        'contact' => 'ایمیل / تلفن',
        'skills' => 'مهارت‌ها',
        'status' => 'وضعیت',
        'experience' => 'تجربه',
        'source' => 'منبع',
        'created' => 'ایجاد شده',
    ];

    if ($showActions) {
        $columns['actions'] = 'عملیات';
    }
@endphp

<div class="candidate-table" role="region" aria-label="جدول کاندیدها">
    <table class="candidate-table__table" role="grid" aria-label="لیست کاندیدها">
        <thead>
            <tr>
                @foreach ($columns as $key => $label)
                    <th scope="col" class="candidate-table__cell candidate-table__header" {{ $key === 'actions' ? 'style="width:70px;"' : '' }}>
                        {{ $label }}
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @if (count($candidates) === 0)
                <tr>
                    <td colspan="{{ count($columns) }}" class="candidate-table__empty" style="text-align:center; padding: 32px; color: var(--sima-muted);">
                        کاندیدی یافت نشد
                    </td>
                </tr>
            @else
                @foreach ($candidates as $candidate)
                    @php
                        $c = is_array($candidate) ? $candidate : $candidate->toArray();
                        $fullName = $c['full_name'] ?? 'بدون نام';
                        $email = $c['email'] ?? '—';
                        $phone = $c['phone'] ?? '—';
                        $skills = is_array($c['skills'] ?? []) ? $c['skills'] : [];
                        $status = $c['status'] ?? Candidate::STATUS_APPLIED;
                        $experience = $c['experience_years'] ?? null;
                        $source = $c['source'] ?? '—';
                        $createdAt = $c['created_at'] ?? null;
                        $badgeClass = 'status-' . $status;
                        $statusLabel = $statusLabels[$status] ?? $status;
                    @endphp
                    <tr class="candidate-table__row">
                        <td class="candidate-table__cell">
                            <a href="{{ isset($c['id']) ? '/hr/candidates/' . $c['id'] : '#' }}" class="candidate-table__name">
                                {{ $fullName }}
                            </a>
                            <div class="candidate-table__email">{{ $email }}</div>
                        </td>
                        <td class="candidate-table__cell">
                            @if ($phone !== '—')
                                <div class="candidate-table__phone">{{ $phone }}</div>
                            @else
                                <span class="candidate-table__placeholder">—</span>
                            @endif
                        </td>
                        <td class="candidate-table__cell">
                            <div class="candidate-table__skills">
                                @foreach (array_slice($skills, 0, 3) as $skill)
                                    <span class="skill-badge" x-text="@js($skill)">{{ $skill }}</span>
                                @endforeach
                                @if (count($skills) > 3)
                                    <span class="skill-badge skill-badge--more">+ {{ count($skills) - 3 }}</span>
                                @endif
                            </div>
                        </td>
                        <td class="candidate-table__cell">
                            <span class="status-badge {{ $badgeClass }}">{{ $statusLabel }}</span>
                        </td>
                        <td class="candidate-table__cell">
                            <span class="exp-badge">{{ $experience !== null ? $experience . ' سال' : '—' }}</span>
                        </td>
                        <td class="candidate-table__cell">{{ $source }}</td>
                        <td class="candidate-table__cell">
                            @if ($createdAt)
                                {{ \Carbon\Carbon::parse($createdAt)->locale('fa')->format('Y/m/d') }}
                            @else
                                —
                            @endif
                        </td>
                        @if ($showActions)
                            <td class="candidate-table__cell candidate-table__actions">
                                <button class="action-btn action-btn--view" title="مشاهده">
                                    مشاهده
                                </button>
                            </td>
                        @endif
                    </tr>
                @endforeach
            @endif
        </tbody>
    </table>
</div>

<style>
    .candidate-table {
        background: var(--sima-surface);
        border: 1px solid var(--sima-border);
        border-radius: var(--sima-radius, 12px);
        overflow: hidden;
    }

    .candidate-table__table {
        width: 100%;
        border-collapse: collapse;
    }

    .candidate-table__header {
        background: var(--sima-brand-soft);
        padding: 12px 16px;
        text-align: right;
        font-weight: 600;
        font-size: 12px;
        color: var(--sima-muted);
        text-transform: uppercase;
        letter-spacing: 0.5px;
        border-bottom: 1px solid var(--sima-border);
        white-space: nowrap;
    }

    .candidate-table__row {
        border-bottom: 1px solid var(--sima-border);
    }

    .candidate-table__row:last-child {
        border-bottom: none;
    }

    .candidate-table__row:nth-child(even) {
        background: color-mix(in srgb, var(--sima-brand), transparent 94%);
    }

    .candidate-table__row:hover {
        background: color-mix(in srgb, var(--sima-brand), transparent 90%);
    }

    .candidate-table__cell {
        padding: 14px 16px;
        font-size: 14px;
        vertical-align: middle;
        border-bottom: 1px solid var(--sima-border);
    }

    .candidate-table__name {
        font-weight: 500;
        color: var(--sima-text);
        text-decoration: none;
    }

    .candidate-table__name:hover {
        color: var(--sima-brand);
        text-decoration: underline;
    }

    .candidate-table__email,
    .candidate-table__phone {
        color: var(--sima-muted);
        font-size: 13px;
    }

    .candidate-table__email {
        color: var(--sima-text);
    }

    .candidate-table__placeholder {
        color: color-mix(in srgb, var(--sima-muted), transparent 40%);
    }

    .candidate-table__skills {
        display: flex;
        flex-wrap: wrap;
        gap: 4px;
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

    .status-badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 600;
        text-transform: capitalize;
    }

    .status-applied { background: color-mix(in srgb, var(--sima-brand), transparent 88%); color: var(--sima-brand); }
    .status-reviewed { background: color-mix(in srgb, var(--sima-brand), transparent 84%); color: var(--sima-brand); }
    .status-shortlisted { background: color-mix(in srgb, var(--sima-success), transparent 88%); color: var(--sima-success); }
    .status-rejected { background: color-mix(in srgb, var(--sima-error), transparent 88%); color: var(--sima-error); }
    .status-hired { background: color-mix(in srgb, var(--sima-warning), transparent 88%); color: var(--sima-warning); }
    .status-archived { background: color-mix(in srgb, var(--sima-muted), transparent 88%); color: var(--sima-muted); }

    .exp-badge {
        font-size: 12px;
        color: var(--sima-muted);
        background: color-mix(in srgb, var(--sima-surface), transparent 60%);
        padding: 2px 8px;
        border-radius: 6px;
        font-weight: 500;
    }

    .candidate-table__actions {
        text-align: left;
    }

    .action-btn {
        font-size: 12px;
        padding: 4px 10px;
        border: 1px solid var(--sima-border);
        background: var(--sima-surface);
        border-radius: 6px;
        cursor: pointer;
        color: var(--sima-text);
    }

    .action-btn:hover {
        border-color: var(--sima-brand);
        color: var(--sima-brand);
    }

    .candidate-table__empty {
        color: var(--sima-muted);
    }
</style>
