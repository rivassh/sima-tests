<?php

namespace App\Modules\ATS\Services\Screening;

use App\Models\Candidate;
use App\Modules\ATS\Models\JobPost;
use App\Modules\ATS\Models\Application;
use App\Services\AI\Agents\GenericScreeningEngine;
use App\Services\Talent\CandidateSourceFactory;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

class ScreeningOrchestrator
{
    public function __construct(
        protected GenericScreeningEngine $engine,
        protected CandidateSourceFactory $sourceFactory,
    ) {
    }

    public function extractRequirementsFromJob(JobPost $jobPost, string $rawText): array
    {
        if ($jobPost->requirements_matrix !== null) {
            return $jobPost->requirements_matrix;
        }

        $matrix = $this->engine->extractMatrixFromText($rawText);

        $jobPost->update(['requirements_matrix' => $matrix, 'raw_requirements' => $rawText]);

        return $matrix;
    }

    public function screenCandidate(Application $application, array $matrix): array
    {
        $parsedProfile = $application->parsed_profile ?? [];

        $profile = [
            'skills' => $parsedProfile['skills'] ?? [],
            'experience_years' => (int) ($parsedProfile['experience_years'] ?? ($parsedProfile['experience']['total_years'] ?? 0)),
        ];

        $scores = $this->engine->scoreCandidates($matrix, [$profile]);
        $result = $scores[0] ?? [];

        $application->update([
            'screening_result' => $result,
            'screening_score' => $result['technical_score'] ?? 0.0,
            'screened_at' => now(),
        ]);

        return $result;
    }
}
