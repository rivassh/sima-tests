<?php

declare(strict_types=1);

namespace App\Services\Talent\Pipeline;

use App\Models\Candidate;

/**
 * Canonical applicant pipeline definition (task-wbs-024).
 *
 * Single source of truth for hiring stages: ordered keys (the existing
 * `candidates.status` values), Persian labels, terminal flags and
 * transition rules. Stage history rows
 * ({@see \App\Models\CandidateStageHistory}) reference these keys, and
 * the kanban board (task-wbs-025) consumes {@see self::stages()}.
 *
 * Transition rules:
 *  - any non-terminal stage may move to any other valid stage
 *    (forward progression, lateral move, rejection, archival);
 *  - terminal stages (hired, rejected, archived) cannot transition out;
 *  - same-stage moves are no-ops handled by the caller, never history.
 */
final class CandidatePipeline
{
    /**
     * Ordered stage definitions.
     *
     * @return array<int, array{key: string, label: string, order: int, is_terminal: bool}>
     */
    public static function stages(): array
    {
        return [
            ['key' => Candidate::STATUS_APPLIED, 'label' => 'درخواست داده', 'order' => 1, 'is_terminal' => false],
            ['key' => Candidate::STATUS_REVIEWED, 'label' => 'بررسی شده', 'order' => 2, 'is_terminal' => false],
            ['key' => Candidate::STATUS_SHORTLISTED, 'label' => 'شورت‌لیست', 'order' => 3, 'is_terminal' => false],
            ['key' => Candidate::STATUS_HIRED, 'label' => 'پذیرفته شده', 'order' => 4, 'is_terminal' => true],
            ['key' => Candidate::STATUS_REJECTED, 'label' => 'رد شده', 'order' => 5, 'is_terminal' => true],
            ['key' => Candidate::STATUS_ARCHIVED, 'label' => 'آرشیو شده', 'order' => 6, 'is_terminal' => true],
        ];
    }

    /**
     * Stage keys in pipeline order.
     *
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_column(self::stages(), 'key');
    }

    public static function isValid(string $stage): bool
    {
        return in_array($stage, self::keys(), true);
    }

    public static function isTerminal(string $stage): bool
    {
        foreach (self::stages() as $definition) {
            if ($definition['key'] === $stage) {
                return $definition['is_terminal'];
            }
        }

        return false;
    }

    public static function labelFor(string $stage): string
    {
        foreach (self::stages() as $definition) {
            if ($definition['key'] === $stage) {
                return $definition['label'];
            }
        }

        return $stage;
    }

    /**
     * Whether moving from $from to $to is a legal pipeline transition.
     * Same-stage moves return true here; callers treat them as no-ops
     * and must not write history rows for them.
     */
    public static function canTransition(string $from, string $to): bool
    {
        if (! self::isValid($to)) {
            return false;
        }

        if ($from === $to) {
            return true;
        }

        if (! self::isValid($from)) {
            // Legacy/unknown current values (e.g. null coerced by callers)
            // may still enter the pipeline at any stage.
            return true;
        }

        return ! self::isTerminal($from);
    }

    /**
     * Next forward stage in pipeline order, or null for terminal,
     * off-ramp (rejected/archived) and unknown stages.
     */
    public static function next(string $stage): ?string
    {
        $forward = [
            Candidate::STATUS_APPLIED => Candidate::STATUS_REVIEWED,
            Candidate::STATUS_REVIEWED => Candidate::STATUS_SHORTLISTED,
            Candidate::STATUS_SHORTLISTED => Candidate::STATUS_HIRED,
        ];

        return $forward[$stage] ?? null;
    }
}
