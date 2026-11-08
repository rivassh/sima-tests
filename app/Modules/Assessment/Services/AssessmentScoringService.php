<?php

namespace App\Modules\Assessment\Services;

use App\Models\CandidateAssessment;
use App\Modules\Assessment\Models\AssessmentTemplate;
use Illuminate\Support\Collection;

class AssessmentScoringService
{
    public function calculateWeightedScore(array $assessments, array $weights = []): array
    {
        $scoredAssessments = [];
        $totalScore = 0.0;
        $assessmentCount = 0;

        foreach ($assessments as $assessment) {
            $assessmentData = $this->calculateWeightedScoreForAssessment($assessment, $weights);
            $scoredAssessments[] = $assessmentData;

            $totalScore += $assessmentData['overall_score'];
            $assessmentCount++;
        }

        $averageScore = $assessmentCount > 0 ? ($totalScore / $assessmentCount) : 0.0;

        return [
            'assessments' => $scoredAssessments,
            'average_score' => $averageScore,
            'total_assessments' => $assessmentCount,
            'total_score' => $totalScore,
        ];
    }

    public function calculateWeightedScoreForAssessment(CandidateAssessment $assessment, array $weights = []): array
    {
        $config = $assessment->toArray();

        $technicalScore = $config['technical_score'] ?? 0.0;
        $culturalScore = $config['cultural_score'] ?? 0.0;

        $technicalWeight = $weights['technical'] ?? 0.6;
        $culturalWeight = $weights['cultural'] ?? 0.4;

        $overallScore = ($technicalScore * $technicalWeight) + ($culturalScore * $culturalWeight);

        $assessment->update(['overall_score' => $overallScore]);

        return [
            'id' => $assessment->id,
            'candidate_id' => $assessment->candidate_id,
            'technical_score' => $technicalScore,
            'cultural_score' => $culturalScore,
            'overall_score' => $overallScore,
            'job_title' => $assessment->job_title,
            'shortlist_id' => $assessment->shortlist_id,
            'assessment_template_id' => $assessment->assessment_template_id,
            'status' => $assessment->status,
        ];
    }

    public function aggregateScoresByTemplate(array $assessments): array
    {
        $templateGroups = [];

        foreach ($assessments as $assessment) {
            $templateId = $assessment->assessment_template_id;

            if (!isset($templateGroups[$templateId])) {
                $templateGroups[$templateId] = [];
            }

            $templateGroups[$templateId][] = $assessment;
        }

        $aggregatedResults = [];

        foreach ($templateGroups as $templateId => $templateAssessments) {
            $template = AssessmentTemplate::find($templateId);

            $totalScore = 0.0;
            $assessmentCount = 0;

            foreach ($templateAssessments as $assessment) {
                $totalScore += $assessment->overall_score ?? 0.0;
                $assessmentCount++;
            }

            $averageScore = $assessmentCount > 0 ? ($totalScore / $assessmentCount) : 0.0;

            $aggregatedResults[] = [
                'template_id' => $templateId,
                'template_name' => $template ? $template->name : 'Unknown',
                'template_type' => $template ? $template->type : 'unknown',
                'total_assessments' => $assessmentCount,
                'average_score' => $averageScore,
                'total_score' => $totalScore,
            ];
        }

        return $aggregatedResults;
    }

    public function getScoreHistoryForCandidate(string $candidateId): Collection
    {
        return CandidateAssessment::where('candidate_id', $candidateId)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function calculateScoreWithReasoning(array $assessments, string $reasoningType = 'detailed'): array
    {
        $scoringDetails = [];

        foreach ($assessments as $assessment) {
            $scoreData = $this->calculateScoreWithReasoningForAssessment($assessment, $reasoningType);
            $scoringDetails[] = $scoreData;
        }

        return $scoringDetails;
    }

    protected function calculateScoreWithReasoningForAssessment(CandidateAssessment $assessment, string $reasoningType): array
    {
        $technicalScore = $assessment->technical_score ?? 0.0;
        $culturalScore = $assessment->cultural_score ?? 0.0;
        $overallScore = $assessment->overall_score ?? 0.0;

        $reasoning = $this->generateReasoning($technicalScore, $culturalScore, $overallScore, $reasoningType);

        $assessment->update(['reasoning' => $reasoning]);

        return [
            'assessment_id' => $assessment->id,
            'technical_score' => $technicalScore,
            'cultural_score' => $culturalScore,
            'overall_score' => $overallScore,
            'reasoning' => $reasoning,
        ];
    }

    protected function generateReasoning(float $technicalScore, float $culturalScore, float $overallScore, string $reasoningType): array
    {
        $reasoning = [];

        switch ($reasoningType) {
            case 'detailed':
                $technicalPercent = round($technicalScore * 100, 2);
                $culturalPercent = round($culturalScore * 100, 2);
                $overallPercent = round($overallScore * 100, 2);

                $reasoning = [
                    'technical_assessment' => [
                        'score' => $technicalPercent,
                        'weight' => 60,
                        'interpretation' => $this->interpretScore($technicalScore, 'technical'),
                    ],
                    'cultural_assessment' => [
                        'score' => $culturalPercent,
                        'weight' => 40,
                        'interpretation' => $this->interpretScore($culturalScore, 'cultural'),
                    ],
                    'overall_assessment' => [
                        'score' => $overallPercent,
                        'interpretation' => $this->interpretScore($overallScore, 'overall'),
                    ],
                    'summary' => $this->generateSummary($technicalPercent, $culturalPercent, $overallPercent),
                ];
                break;

            case 'simple':
                $reasoning = [
                    'overall_score' => round($overallScore * 100, 2) . '%',
                    'technical_influence' => round(($technicalScore * 60) / max($overallScore, 0.01), 2) * 100 . '%',
                    'cultural_influence' => round(($culturalScore * 40) / max($overallScore, 0.01), 2) * 100 . '%',
                ];
                break;

            case 'technical_only':
                $reasoning = [
                    'technical_score' => round($technicalScore * 100, 2) . '%',
                    'interpretation' => $this->interpretScore($technicalScore, 'technical'),
                ];
                break;

            default:
                $reasoning = [
                    'overall_score' => round($overallScore * 100, 2) . '%',
                    'technical_score' => round($technicalScore * 100, 2) . '%',
                    'cultural_score' => round($culturalScore * 100, 2) . '%',
                ];
        }

        return $reasoning;
    }

    protected function interpretScore(float $score, string $type): string
    {
        $percentage = round($score * 100, 2);

        if ($type === 'technical') {
            if ($score >= 0.8) return 'Excellent technical proficiency';
            if ($score >= 0.6) return 'Good technical skills';
            if ($score >= 0.4) return 'Moderate technical skills';
            if ($score >= 0.2) return 'Weak technical skills';
            return 'Insufficient technical skills';
        } elseif ($type === 'cultural') {
            if ($score >= 0.8) return 'Strong cultural fit';
            if ($score >= 0.6) return 'Good cultural alignment';
            if ($score >= 0.4) return 'Acceptable cultural fit';
            if ($score >= 0.2) return 'Poor cultural fit';
            return 'Inadequate cultural fit';
        } else {
            if ($score >= 0.8) return 'Outstanding overall performance';
            if ($score >= 0.6) return 'Strong overall performance';
            if ($score >= 0.4) return 'Satisfactory overall performance';
            if ($score >= 0.2) return 'Weak overall performance';
            return 'Insufficient overall performance';
        }
    }

    protected function generateSummary(float $technicalPercent, float $culturalPercent, float $overallPercent): string
    {
        $candidate = match (true) {
            $overallPercent >= 85 => 'Exceptional candidate',
            $overallPercent >= 70 => 'Strong candidate',
            $overallPercent >= 50 => 'Competent candidate',
            $overallPercent >= 30 => 'Developing candidate',
            default => 'At-risk candidate',
        };

        $technical = match (true) {
            $technicalPercent >= 80 => 'strong technical foundation',
            $technicalPercent >= 60 => 'adequate technical skills',
            $technicalPercent >= 40 => 'moderate technical skills',
            $technicalPercent >= 20 => 'limited technical skills',
            default => 'insufficient technical skills',
        };

        $cultural = match (true) {
            $culturalPercent >= 80 => 'excellent cultural alignment',
            $culturalPercent >= 60 => 'good cultural fit',
            $culturalPercent >= 40 => 'acceptable cultural fit',
            $culturalPercent >= 20 => 'poor cultural fit',
            default => 'inadequate cultural fit',
        };

        return "Candidate {$candidate} with {$technical} and {$cultural}. Overall score: {$overallPercent}%";
    }
}