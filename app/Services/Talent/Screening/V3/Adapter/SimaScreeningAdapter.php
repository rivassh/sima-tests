<?php

namespace App\Services\Talent\Screening\V3\Adapter;

use App\Services\Talent\Screening\V3\Contracts\VerificationEngineInterface;
use App\Services\Talent\Screening\V3\Contracts\SimaScreeningAdapterInterface;
use App\Services\Talent\Screening\V3\DTO\VerificationOutputDTO;

/**
 * Adapter wrapping v3.0 VerificationEngine for backward-compatible SIMA screening flow.
 * 
 * Input: Existing SIMA candidate dossier (from CandidateSourceFactory parse)
 * Output: Existing SIMA ScreeningResult DTO format
 */
class SimaScreeningAdapter implements SimaScreeningAdapterInterface
{
    public function __construct(
        private VerificationEngineInterface $engine
    ) {}

    /**
     * Screen a candidate using v3.0 engine and return backward-compatible result.
     * 
     * @param array $payload SIMA screening payload
     * @return array Backward-compatible screening result
     */
    public function screen(array $payload): array
    {
        $source = $payload['source'] ?? '';
        $candidatePayload = $payload['candidate_payload'] ?? $payload['candidate'] ?? [];
        $jobRequirements = $payload['job_requirements'] ?? [];
        $jobTitle = $payload['job_title'] ?? $jobRequirements['title'] ?? 'Unknown';

        // Convert SIMA dossier to v3.0 RAW_DOSSIER
        $rawDossier = $this->convertToRawDossier($candidatePayload, $jobRequirements, $source);
        $targetEntity = $candidatePayload['candidate_id'] ?? $candidatePayload['external_id'] ?? 'unknown';

        // Run v3.0 verification
        $result = $this->engine->verify($rawDossier, $targetEntity);

        // Convert v3.0 output to SIMA format
        return $this->convertToSimaResult($result, $jobTitle, $source, $candidatePayload);
    }

    /**
     * Convert SIMA candidate payload + job requirements to v3.0 RAW_DOSSIER format.
     */
    private function convertToRawDossier(array $candidatePayload, array $jobRequirements, string $source): array
    {
        $claims = [];

        // Personal info claims
        if (!empty($candidatePayload['full_name'])) {
            $claims[] = [
                'attribute' => 'full_name',
                'value' => $candidatePayload['full_name'],
                'source' => $this->sourceToUrl($source, $candidatePayload['external_id'] ?? ''),
            ];
        }

        // Skills claims
        $skills = $candidatePayload['skills'] ?? $candidatePayload['normalized_skills'] ?? [];
        if (!empty($skills)) {
            $claims[] = [
                'attribute' => 'skills',
                'value' => is_array($skills) ? implode(', ', $skills) : (string) $skills,
                'source' => $this->sourceToUrl($source, $candidatePayload['external_id'] ?? ''),
            ];
        }

        // Experience claims
        $experienceYears = $candidatePayload['experience_years'] 
            ?? $candidatePayload['experience']['total_years'] ?? 0;
        if ($experienceYears > 0) {
            $claims[] = [
                'attribute' => 'experience_years',
                'value' => (string) $experienceYears,
                'source' => $this->sourceToUrl($source, $candidatePayload['external_id'] ?? ''),
            ];
        }

        // Work history claims
        $workHistory = $candidatePayload['work_history'] ?? $candidatePayload['experience'] ?? [];
        if (!empty($workHistory)) {
            $latestJob = is_array($workHistory) ? $workHistory[0] : [];
            if (!empty($latestJob['title'])) {
                $claims[] = [
                    'attribute' => 'title',
                    'value' => $latestJob['title'],
                    'source' => $this->sourceToUrl($source, $candidatePayload['external_id'] ?? ''),
                ];
            }
            if (!empty($latestJob['company'])) {
                $claims[] = [
                    'attribute' => 'company',
                    'value' => $latestJob['company'],
                    'source' => $this->sourceToUrl($source, $candidatePayload['external_id'] ?? ''),
                ];
            }
        }

        // Education claims
        $education = $candidatePayload['education_history'] ?? $candidatePayload['education'] ?? [];
        if (!empty($education)) {
            $latestEdu = is_array($education) ? $education[0] : [];
            if (!empty($latestEdu['degree']) || !empty($latestEdu['field_of_study'])) {
                $claims[] = [
                    'attribute' => 'education_level',
                    'value' => trim(($latestEdu['degree'] ?? '') . ' ' . ($latestEdu['field_of_study'] ?? '')),
                    'source' => $this->sourceToUrl($source, $candidatePayload['external_id'] ?? ''),
                ];
            }
        }

        // Public profiles
        $publicProfiles = $candidatePayload['public_profiles'] ?? [];
        if (!empty($publicProfiles)) {
            foreach ($publicProfiles as $profile) {
                $claims[] = [
                    'attribute' => 'public_profile',
                    'value' => $profile,
                    'source' => $profile,
                ];
            }
        }

        // Job requirements as claims (for cross-validation)
        $requirementsMatrix = $jobRequirements['requirements'] ?? $jobRequirements ?? [];
        if (!empty($requirementsMatrix)) {
            foreach ($requirementsMatrix as $req) {
                $claims[] = [
                    'attribute' => 'required_skill',
                    'value' => $req['skill'] ?? json_encode($req),
                    'source' => 'job_requirements',
                ];
            }
        }

        return ['claims' => $claims];
    }

    /**
     * Convert source identifier to URL for authority classification.
     */
    private function sourceToUrl(string $source, string $externalId): string
    {
        return match ($source) {
            'jobvision' => "https://jobvision.ir/candidate/{$externalId}",
            'linkedin' => "https://linkedin.com/in/{$externalId}",
            'github' => "https://github.com/{$externalId}",
            'internal' => "https://internal.registry/candidate/{$externalId}",
            default => "https://{$source}.example/candidate/{$externalId}",
        };
    }

    /**
     * Convert v3.0 VerificationOutputDTO to SIMA screening result format.
     */
    private function convertToSimaResult(VerificationOutputDTO $result, string $jobTitle, string $source, array $candidatePayload): array
    {
        // Map trust_score (0-100) to technical_score (0.0-1.0)
        $technicalScore = $result->trust_score / 100.0;
        
        // Cultural score derived from conflicts (fewer conflicts = higher cultural fit)
        $culturalScore = max(0.0, 1.0 - ($result->audit_summary->conflicts_count * 0.15));
        
        // Overall score
        $overallScore = ($technicalScore + $culturalScore) / 2.0;

        // Build per-requirement technical verdicts
        $technicalVerdicts = [];
        foreach ($result->verified_facts as $fact) {
            $technicalVerdicts[] = [
                'skill' => $fact->attribute,
                'met' => true,
                'evidence' => "Verified from {$fact->authority_weight} authority: {$fact->value} (sources: " . implode(', ', $fact->supporting_sources) . ")",
            ];
        }
        
        // Add conflicts as missing requirements
        foreach ($result->conflicts_detected as $conflict) {
            $technicalVerdicts[] = [
                'skill' => $conflict->attribute,
                'met' => false,
                'evidence' => "Conflict: {$conflict->rationale} (rejected: {$conflict->rejected_value}, accepted: {$conflict->accepted_value})",
            ];
        }

        // Build reasoning
        $reasoning = [
            'technical' => $technicalVerdicts,
            'cultural' => [],
            'summary' => $result->curated_knowledge_snippet,
        ];

        // Shortlisted if APPROVED
        $shortlisted = $result->status === 'APPROVED';

        // Candidate data for persistence
        $candidateId = $candidatePayload['candidate_id'] ?? $candidatePayload['external_id'] ?? '';
        $externalId = $candidatePayload['external_id'] ?? $candidateId;
        $fullName = $candidatePayload['full_name'] ?? '';

        return [
            'candidate_id' => $candidateId,
            'assessment_id' => '', // Will be generated by persister
            'enriched_data' => [
                'full_name' => $fullName,
                'core_competencies' => $this->extractCompetencies($result),
                'normalized_skills' => $this->extractSkills($result),
                'experience' => $this->extractExperience($result),
                'education' => $this->extractEducation($result),
                'trust_score' => $result->trust_score,
                'verification_status' => $result->status,
                'conflicts' => $result->conflicts_detected,
                'snippet' => $result->curated_knowledge_snippet,
            ],
            'assessment_data' => [
                'technical_score' => round($technicalScore, 4),
                'cultural_score' => round($culturalScore, 4),
                'overall_score' => round($overallScore, 4),
                'reasoning' => $reasoning,
                'shortlisted' => $shortlisted,
                'job_title' => $jobTitle,
                'verification_audit' => [
                    'total_claims_found' => $result->audit_summary->total_claims_found,
                    'verified_claims_count' => $result->audit_summary->verified_claims_count,
                    'conflicts_count' => $result->audit_summary->conflicts_count,
                    'dominant_source' => $result->audit_summary->dominant_source,
                ],
            ],
        ];
    }

    private function extractCompetencies(VerificationOutputDTO $result): array
    {
        $competencies = [];
        foreach ($result->verified_facts as $fact) {
            if (in_array($fact->attribute, ['title', 'company', 'skills'])) {
                $competencies[] = $fact->value;
            }
        }
        return $competencies;
    }

    private function extractSkills(VerificationOutputDTO $result): array
    {
        foreach ($result->verified_facts as $fact) {
            if ($fact->attribute === 'skills') {
                return array_map('trim', explode(',', $fact->value));
            }
        }
        return [];
    }

    private function extractExperience(VerificationOutputDTO $result): array
    {
        foreach ($result->verified_facts as $fact) {
            if ($fact->attribute === 'experience_years') {
                return [
                    'total_years' => (int) $fact->value,
                ];
            }
        }
        return [];
    }

    private function extractEducation(VerificationOutputDTO $result): array
    {
        foreach ($result->verified_facts as $fact) {
            if ($fact->attribute === 'education_level') {
                return [
                    'degree' => $fact->value,
                ];
            }
        }
        return [];
    }
}
