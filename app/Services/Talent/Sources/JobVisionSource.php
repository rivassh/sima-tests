<?php

declare(strict_types=1);

namespace App\Services\Talent\Sources;

use App\Services\Talent\Contracts\CandidateSourceInterface;

/**
 * JobVisionSource
 *
 * Parses JobVision resume payloads into the standardized candidate profile
 * contract. Handles JobVision's proprietary field schema (candidate_id,
 * personal_info, work_history, education_history, skills list, etc.).
 *
 * @package App\Services\Talent\Sources
 */
class JobVisionSource implements CandidateSourceInterface
{
    /**
     * {@inheritdoc}
     */
    public function parse(array $rawPayload): array
    {
        $personalInfo = $rawPayload['personal_info'] ?? [];
        $workHistory = $rawPayload['work_history'] ?? [];
        $educationHistory = $rawPayload['education_history'] ?? [];
        $skills = $rawPayload['skills'] ?? [];
        $publicProfiles = $rawPayload['public_profiles'] ?? [];
        $rawText = $rawPayload['resume_text'] ?? $rawPayload['raw_text'] ?? '';

        return [
            'external_id' => (string) ($rawPayload['candidate_id'] ?? $personalInfo['external_id'] ?? $rawPayload['external_id'] ?? ''),
            'full_name' => (string) ($personalInfo['full_name'] ?? $personalInfo['name'] ?? $rawPayload['profile']['full_name'] ?? $rawPayload['profile']['name'] ?? $rawPayload['full_name'] ?? $rawPayload['name'] ?? ''),
            'skills' => $this->normalizeSkills($skills),
            'experience' => $this->normalizeExperience($workHistory),
            'education' => $this->normalizeEducation($educationHistory),
            'public_profiles' => $this->normalizePublicProfiles($publicProfiles),
            'raw_text' => (string) $rawText,
        ];
    }

    /**
     * Normalize skills array from JobVision payload.
     *
     * @param mixed $skills
     *
     * @return array<string>
     */
    private function normalizeSkills(mixed $skills): array
    {
        $normalized = [];

        if (is_array($skills)) {
            foreach ($skills as $skill) {
                if (is_array($skill)) {
                    $name = $skill['name'] ?? $skill['skill_name'] ?? '';
                    if ($name !== '') {
                        $normalized[] = (string) $name;
                    }
                } elseif (is_string($skill)) {
                    $normalized[] = $skill;
                } elseif (is_object($skill)) {
                    $name = $skill->name ?? $skill->skill_name ?? '';
                    if ($name !== '') {
                        $normalized[] = (string) $name;
                    }
                }
            }
        }

        return array_values(array_unique(array_filter($normalized)));
    }

    /**
     * Normalize work history array from JobVision payload.
     *
     * @param mixed $workHistory
     *
     * @return array
     */
    private function normalizeExperience(mixed $workHistory): array
    {
        $experience = [];

        if (is_array($workHistory)) {
            foreach ($workHistory as $entry) {
                if (is_array($entry)) {
                    $experience[] = [
                        'title' => $entry['title'] ?? $entry['job_title'] ?? '',
                        'company' => $entry['company'] ?? $entry['employer'] ?? '',
                        'start_date' => $entry['start_date'] ?? '',
                        'end_date' => $entry['end_date'] ?? '',
                        'duration_years' => $entry['duration_years'] ?? $entry['duration'] ?? 0,
                        'description' => $entry['description'] ?? '',
                    ];
                } elseif (is_object($entry)) {
                    $experience[] = [
                        'title' => $entry->title ?? $entry->job_title ?? '',
                        'company' => $entry->company ?? $entry->employer ?? '',
                        'start_date' => $entry->start_date ?? '',
                        'end_date' => $entry->end_date ?? '',
                        'duration_years' => $entry->duration_years ?? $entry->duration ?? 0,
                        'description' => $entry->description ?? '',
                    ];
                }
            }
        }

        return array_values($experience);
    }

    /**
     * Normalize education history array from JobVision payload.
     *
     * @param mixed $educationHistory
     *
     * @return array
     */
    private function normalizeEducation(mixed $educationHistory): array
    {
        $education = [];

        if (is_array($educationHistory)) {
            foreach ($educationHistory as $entry) {
                if (is_array($entry)) {
                    $education[] = [
                        'degree' => $entry['degree'] ?? '',
                        'institution' => $entry['institution'] ?? $entry['school'] ?? '',
                        'field_of_study' => $entry['field_of_study'] ?? $entry['field'] ?? '',
                        'start_date' => $entry['start_date'] ?? '',
                        'end_date' => $entry['end_date'] ?? '',
                        'graduation_date' => $entry['graduation_date'] ?? '',
                    ];
                } elseif (is_object($entry)) {
                    $education[] = [
                        'degree' => $entry->degree ?? '',
                        'institution' => $entry->institution ?? $entry->school ?? '',
                        'field_of_study' => $entry->field_of_study ?? $entry->field ?? '',
                        'start_date' => $entry->start_date ?? '',
                        'end_date' => $entry->end_date ?? '',
                        'graduation_date' => $entry->graduation_date ?? '',
                    ];
                }
            }
        }

        return array_values($education);
    }

    /**
     * Normalize public profiles array from JobVision payload.
     *
     * @param mixed $publicProfiles
     *
     * @return array
     */
    private function normalizePublicProfiles(mixed $publicProfiles): array
    {
        $profiles = [];

        if (is_array($publicProfiles)) {
            foreach ($publicProfiles as $profile) {
                if (is_array($profile)) {
                    $profiles[] = [
                        'platform' => $profile['platform'] ?? $profile['type'] ?? '',
                        'url' => $profile['url'] ?? $profile['link'] ?? '',
                        'username' => $profile['username'] ?? $profile['handle'] ?? '',
                    ];
                } elseif (is_object($profile)) {
                    $profiles[] = [
                        'platform' => $profile->platform ?? $profile->type ?? '',
                        'url' => $profile->url ?? $profile->link ?? '',
                        'username' => $profile->username ?? $profile->handle ?? '',
                    ];
                } elseif (is_string($profile)) {
                    $profiles[] = [
                        'platform' => '',
                        'url' => $profile,
                        'username' => '',
                    ];
                }
            }
        }

        return array_values($profiles);
    }
}
