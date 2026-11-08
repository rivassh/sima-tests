<?php

declare(strict_types=1);

namespace App\Services\Talent\Sources;

use App\Services\Talent\Contracts\CandidateSourceInterface;

/**
 * PublicProfileSource
 *
 * Parses LinkedIn/web public profile payloads into the standardized candidate
 * profile contract. Handles public profile field schema (profile_url, profile,
 * headings, experience items, education items, skills list, etc.).
 *
 * @package App\Services\Talent\Sources
 */
class PublicProfileSource implements CandidateSourceInterface
{
    /**
     * {@inheritdoc}
     */
    public function parse(array $rawPayload): array
    {
        $profile = $rawPayload['profile'] ?? $rawPayload['personal_info'] ?? [];
        $experienceItems = $rawPayload['experience'] ?? $rawPayload['work_history'] ?? [];
        $educationItems = $rawPayload['education'] ?? $rawPayload['education_history'] ?? [];
        $skills = $rawPayload['skills'] ?? [];
        $publicProfiles = $rawPayload['public_profiles'] ?? $rawPayload['social_links'] ?? [];
        $rawText = $rawPayload['raw_text'] ?? $rawPayload['profile_text'] ?? $rawPayload['resume_text'] ?? '';

        return [
            'external_id' => (string) (
                $rawPayload['external_id'] ??
                $rawPayload['profile_id'] ??
                $profile['external_id'] ??
                $this->extractExternalIdFromUrl($rawPayload['linkedin_url'] ?? $rawPayload['profile_url'] ?? '') ??
                $profile['profile_url'] ?? ''
            ),
            'full_name' => (string) (
                $profile['full_name'] ??
                $profile['name'] ??
                $rawPayload['full_name'] ??
                $rawPayload['name'] ??
                ''
            ),
            'skills' => $this->normalizeSkills($skills),
            'experience' => $this->normalizeExperience($experienceItems),
            'education' => $this->normalizeEducation($educationItems),
            'public_profiles' => $this->normalizePublicProfiles($publicProfiles, $rawPayload),
            'raw_text' => (string) $rawText,
        ];
    }

    /**
     * Extract external ID from LinkedIn profile URL as fallback.
     *
     * @param string $url
     *
     * @return string|null
     */
    private function extractExternalIdFromUrl(string $url): ?string
    {
        if ($url === '') {
            return null;
        }

        $parts = parse_url($url);
        $path = $parts['path'] ?? '';
        $segments = array_filter(explode('/', trim($path, '/')));

        foreach ($segments as $segment) {
            if ($segment !== 'in' && $segment !== 'profile') {
                return $segment;
            }
        }

        return null;
    }

    /**
     * Normalize skills array from public profile payload.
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
                    $name = $skill['name'] ?? $skill['skill'] ?? $skill['title'] ?? '';
                    if ($name !== '') {
                        $normalized[] = (string) $name;
                    }
                } elseif (is_string($skill)) {
                    $normalized[] = $skill;
                } elseif (is_object($skill)) {
                    $name = $skill->name ?? $skill->skill ?? $skill->title ?? '';
                    if ($name !== '') {
                        $normalized[] = (string) $name;
                    }
                }
            }
        }

        return array_values(array_unique(array_filter($normalized)));
    }

    /**
     * Normalize experience array from public profile payload.
     *
     * @param mixed $experienceItems
     *
     * @return array
     */
    private function normalizeExperience(mixed $experienceItems): array
    {
        $experience = [];

        if (is_array($experienceItems)) {
            foreach ($experienceItems as $entry) {
                if (is_array($entry)) {
                    $experience[] = [
                        'title' => $entry['title'] ?? $entry['job_title'] ?? $entry['position'] ?? '',
                        'company' => $entry['company'] ?? $entry['employer'] ?? $entry['organization'] ?? '',
                        'start_date' => $entry['start_date'] ?? '',
                        'end_date' => $entry['end_date'] ?? '',
                        'duration_years' => $entry['duration_years'] ?? $entry['duration'] ?? 0,
                        'description' => $entry['description'] ?? $entry['summary'] ?? '',
                    ];
                } elseif (is_object($entry)) {
                    $experience[] = [
                        'title' => $entry->title ?? $entry->job_title ?? $entry->position ?? '',
                        'company' => $entry->company ?? $entry->employer ?? $entry->organization ?? '',
                        'start_date' => $entry->start_date ?? '',
                        'end_date' => $entry->end_date ?? '',
                        'duration_years' => $entry->duration_years ?? $entry->duration ?? 0,
                        'description' => $entry->description ?? $entry->summary ?? '',
                    ];
                }
            }
        }

        return array_values($experience);
    }

    /**
     * Normalize education array from public profile payload.
     *
     * @param mixed $educationItems
     *
     * @return array
     */
    private function normalizeEducation(mixed $educationItems): array
    {
        $education = [];

        if (is_array($educationItems)) {
            foreach ($educationItems as $entry) {
                if (is_array($entry)) {
                    $education[] = [
                        'degree' => $entry['degree'] ?? $entry['qualification'] ?? '',
                        'institution' => $entry['institution'] ?? $entry['school'] ?? $entry['university'] ?? '',
                        'field_of_study' => $entry['field_of_study'] ?? $entry['field'] ?? '',
                        'start_date' => $entry['start_date'] ?? '',
                        'end_date' => $entry['end_date'] ?? '',
                        'graduation_date' => $entry['graduation_date'] ?? '',
                    ];
                } elseif (is_object($entry)) {
                    $education[] = [
                        'degree' => $entry->degree ?? $entry->qualification ?? '',
                        'institution' => $entry->institution ?? $entry->school ?? $entry->university ?? '',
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
     * Normalize public profiles array from public profile payload.
     *
     * @param mixed $publicProfiles
     * @param array $rawPayload
     *
     * @return array
     */
    private function normalizePublicProfiles(mixed $publicProfiles, array $rawPayload): array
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

        // Add LinkedIn URL from top-level payload if present
        $linkedinUrl = $rawPayload['linkedin_url'] ?? $rawPayload['profile_url'] ?? '';
        if ($linkedinUrl !== '' && !in_array($linkedinUrl, array_column($profiles, 'url'), true)) {
            $profiles[] = [
                'platform' => 'linkedin',
                'url' => $linkedinUrl,
                'username' => $this->extractExternalIdFromUrl($linkedinUrl) ?? '',
            ];
        }

        return array_values($profiles);
    }
}
