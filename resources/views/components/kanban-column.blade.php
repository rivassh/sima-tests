@props(['title' => '', 'candidates' => [], 'status' => 'applied', 'count' => null])

@php
    use App\Models\Candidate;

    $candidates = is_array($candidates) ? $candidates : [];
    $resolvedCount = $count ?? count($candidates);

    $statusLabels = [
        Candidate::STATUS_APPLIED => 'درخواست داده',
        Candidate::STATUS_REVIEWED => 'بررسی شده',
        Candidate::STATUS_SHORTLISTED => 'شورت‌لیست',
        Candidate::STATUS_REJECTED => 'رد شده',
        Candidate::STATUS_HIRED => 'پذیرفته شده',
        Candidate::STATUS_ARCHIVED => 'بایگانی',
    ];
    $columnLabel = $statusLabels[$status] ?? $status;
    $columnClass = 'kanban-column--' . $status;
@endphp

<div class="kanban-column {{ $columnClass }}" role="columnheader" aria-label="{{ $columnLabel }} ({{ $resolvedCount }} کاندید)">
    <div class="kanban-column__header">
        <h3 class="kanban-column__title">{{ $columnLabel }}</h3>
        <span class="kanban-column__count">{{ $resolvedCount }}</span>
    </div>

    <div class="kanban-column__body">
        @if (count($candidates) === 0)
            <div class="kanban-column__empty">
                خالی
            </div>
        @else
            <div class="kanban-column__cards">
                @foreach ($candidates as $candidate)
                    <x-candidate-card :candidate="$candidate" />
                @endforeach
            </div>
        @endif
    </div>
</div>

<style>
    .kanban-column {
        display: flex;
        flex-direction: column;
        gap: 8px;
        min-width: 280px;
        max-width: 320px;
    }

    .kanban-column__header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 10px 12px;
        background: var(--sima-brand-soft);
        border-radius: var(--sima-radius, 12px) var(--sima-radius, 12px) 0 0;
    }

    .kanban-column__title {
        margin: 0;
        font-size: 14px;
        font-weight: 600;
        color: var(--sima-brand);
    }

    .kanban-column__count {
        font-size: 12px;
        font-weight: 600;
        color: var(--sima-text);
        background: var(--sima-surface);
        padding: 2px 8px;
        border-radius: 6px;
        border: 1px solid var(--sima-border);
    }

    .kanban-column__body {
        display: flex;
        flex-direction: column;
        gap: 8px;
        padding: 8px;
        background: var(--sima-bg);
        border-radius: 0 0 var(--sima-radius, 12px) var(--sima-radius, 12px);
        border: 1px solid var(--sima-border);
        border-top: none;
        min-height: 200px;
    }

    .kanban-column__empty {
        padding: 16px;
        text-align: center;
        font-size: 13px;
        color: var(--sima-muted);
        background: var(--sima-surface);
        border-radius: 8px;
        border: 1px dashed var(--sima-border);
    }

    .kanban-column__cards {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    @media (max-width: 640px) {
        .kanban-column {
            min-width: auto;
            max-width: none;
            width: 100%;
        }
    }
</style>
