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
        if (is_string($parsedProfile)) {
            $parsedProfile = json_decode($parsedProfile, true) ?? [];
        }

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

    public function screenJobPost(JobPost $jobPost, array $candidateIds = []): array
    {
        $matrix = $jobPost->requirements_matrix;
        if (empty($matrix)) {
            if (!empty($jobPost->raw_requirements)) {
                $matrix = $this->engine->extractMatrixFromText($jobPost->raw_requirements);
                $jobPost->update(['requirements_matrix' => $matrix]);
            } else {
                throw new \InvalidArgumentException("No requirements matrix found for job post {$jobPost->id}");
            }
        }

        $query = Application::where('job_post_id', $jobPost->id);
        if (empty($candidateIds)) {
            $query = $query->where('status', 'applied');
        }
        $applications = $query->get();

        $results = [];
        foreach ($applications as $application) {
            $result = $this->screenCandidate($application, $matrix);
            $results[$application->id] = [
                'screening_score' => $result['technical_score'] ?? 0.0,
                'screening_result' => $result,
                'application_id' => $application->id,
            ];
        }

        return [
            'job_post_id' => $jobPost->id,
            'requirements_matrix' => $matrix,
            'applications_screened' => count($results),
            'results' => $results,
        ];
    }
}