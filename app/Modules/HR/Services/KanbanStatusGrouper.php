<?php

declare(strict_types=1);

namespace App\Modules\HR\Services;

use App\Models\Candidate;

/**
 * Groups flat candidate rows into kanban status columns.
 *
 * The board renders five fixed columns (applied, reviewed, shortlisted,
 * rejected, hired) plus any additional non-archived statuses discovered in
 * the data. This keeps grouping logic in one testable place so both the API
 * layer and feature tests assert the same column contract.
 */
class KanbanStatusGrouper
{
    /**
     * Canonical ordered columns shown by the board.
     *
     * @var list<string>
     */
    public const COLUMNS = [
        'applied',
        'reviewed',
        'shortlisted',
        'rejected',
        'hired',
    ];

    /**
     * Human-readable (Persian) labels for the canonical columns.
     *
     * @var array<string, string>
     */
    public const LABELS = [
        'applied' => 'درخواست داده',
        'reviewed' => 'بررسی شده',
        'shortlisted' => 'شورت‌لیست',
        'rejected' => 'رد شده',
        'hired' => 'پذیرفته شده',
    ];

    /**
     * Group candidates by status into ordered columns.
     *
     * Candidates with a null/empty status are treated as `applied`. Unknown
     * non-archived statuses are appended as extra columns so no candidate is
     * silently dropped. Archived candidates are excluded from the board.
     *
     * @param iterable<int, array<string, mixed>|Candidate> $candidates
     * @return array<string, list<array<string, mixed>>> Ordered map of status => rows
     */
    public function group(iterable $candidates): array
    {
        $grouped = array_fill_keys(self::COLUMNS, []);

        foreach ($candidates as $candidate) {
            $row = $candidate instanceof Candidate ? $candidate->toArray() : (array) $candidate;

            $status = $row['status'] ?? null;
            $status = (is_string($status) && $status !== '') ? $status : 'applied';

            // Archived candidates never appear on the active kanban board.
            if ($status === 'archived') {
                continue;
            }

            if (!isset($grouped[$status])) {
                $grouped[$status] = [];
            }

            $grouped[$status][] = $row;
        }

        return $grouped;
    }
}