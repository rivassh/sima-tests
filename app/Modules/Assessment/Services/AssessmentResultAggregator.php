<?php

namespace App\Modules\Assessment\Services;

use App\Models\CandidateAssessment;

class AssessmentResultAggregator
{
    /** @var array<int, string> Assessment statuses that count toward aggregation */
    public const ACTIVE_STATUSES = ['completed', 'scheduled'];

    /**
     * Aggregate individual assessment scores into a portfolio result.
     *
     * @param array|Collection $assessments
     * @return array {technical_avg, cultural_avg, overall_avg, count, breakdown}
     */
    public function aggregate($assessments): array
    {
        $technicals = [];
        $culturals = [];

        $validAssessments = is_array($assessments)
            ? $assessments
            : $assessments->filter(fn(CandidateAssessment $a) => $a->status === 'completed');

        foreach ($validAssessments as $a) {
            if ($a->technical_score !== null && $a->cultural_score !== null) {
                $technicals[] = (float) $a->technical_score;
                $culturals[] = (float) $a->cultural_score;
            }
        }

        if (empty($technicals)) {
            return [
                'technical_avg' => 0,
                'cultural_avg' => 0,
                'overall_avg' => 0,
                'count' => 0,
                'breakdown' => [],
            ];
        }

        $overallAvg = array_sum($technicals) / count($technicals);
        $technicalAvg = array_sum($technicals) / count($technicals);
        $culturalAvg = array_sum($culturals) / count($culturals);

        return [
            'technical_avg' => round($technicalAvg, 3),
            'cultural_avg' => round($culturalAvg, 3),
            'overall_avg' => round($overallAvg, 3),
            'count' => count($validAssessments),
            'breakdown' => [
                'type' => 'portfolio',
                'description' => 'Aggregated across all completed assessments',
                'note' => 'Matches IndividualScreeningRuleBddTest pattern: combines multiple assessments into a single portfolio metric.',
            ],
        ];
    }

    /**
     * Score an assessment using weighted criteria from a template.
     *
     * @param CandidateAssessment $assessment
     * @param array $criteria Array of [criterion => weight] pairs
     * @return float Weighted score (0-1)
     */
    public function scoreWithCriteria(CandidateAssessment $assessment, array $criteria): float
    {
        $scores = [];

        foreach ($criteria as $criterion => $weight) {
            if (!isset($assessment->{$criterion})) {
                continue;
            }
            $scores[$criterion] = (float) $assessment->{$criterion};
        }

        $totalWeight = array_sum(array_values($criteria));
        if ($totalWeight <= 0) {
            return $assessment->overall_score ?? 0.0;
        }

        $weightedScore = 0;
        foreach ($criteria as $criterion => $weight) {
            $weightedScore += ($scores[$criterion] ?? 0) * ($weight / $totalWeight);
        }

        return round($weightedScore, 3);
    }
}