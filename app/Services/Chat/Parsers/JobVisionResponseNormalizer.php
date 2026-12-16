<?php

namespace App\Services\Chat\Parsers;

/**
 * JobVisionResponseNormalizer
 *
 * Ported from cchat and extended for ســـیــمـا's `job_posts` schema: the cchat
 * version only mapped the fields its own snapshot table needed, while ســـیــمـا's
 * table also carries company, description, skills, experience and employment
 * type — all of which the RAG layer reads.
 *
 * JobVision key names vary between API versions, so every field is probed
 * against a list of known aliases.
 */
class JobVisionResponseNormalizer
{
    public function normalize(array $data): array
    {
        $normalized = [];

        $normalized['external_id'] = $this->scalarOf($this->firstOf($data, ['id', 'externalId', 'jobPostId']));
        $normalized['title'] = $this->scalarOf($this->firstOf($data, ['title', 'jobTitle', 'name']));
        $normalized['company'] = $this->scalarOf($this->firstOf($data, ['company', 'companyName', 'employerName', 'organizationTitle']));
        $normalized['city_name'] = $this->scalarOf($this->firstOf($data, ['cityName', 'city_name', 'city', 'location']));
        $normalized['description'] = $this->scalarOf($this->firstOf($data, ['description', 'jobDescription', 'descriptionText']));
        $normalized['employment_type'] = $this->scalarOf($this->firstOf($data, ['employmentType', 'employment_type', 'contractType']));
        $normalized['published_at'] = $this->scalarOf($this->firstOf($data, ['publishedAt', 'published_at', 'createdAt', 'publishDate']));

        $normalized['status'] = $this->scalarOf($this->firstOf($data, ['status', 'statusTitle', 'jobPostStatus']));

        $skills = $this->firstOf($data, ['skills', 'skillList', 'jobSkills', 'requiredSkills']);
        if (is_array($skills)) {
            $normalized['skills'] = array_values(array_filter(array_map(
                fn ($s) => is_array($s) ? ($s['name'] ?? $s['title'] ?? null) : (is_string($s) ? $s : null),
                $skills
            )));
        } elseif (is_string($skills) && $skills !== '') {
            $normalized['skills'] = array_values(array_filter(array_map('trim', explode(',', $skills))));
        }

        $experience = $this->firstOf($data, ['experienceYears', 'experience_years', 'requiredExperience', 'workExperienceYears']);
        if (is_numeric($experience)) {
            $normalized['experience_years'] = (int) $experience;
        }

        if (isset($data['applicationCount']) || isset($data['application_count'])) {
            $normalized['application_count'] = $data['applicationCount'] ?? $data['application_count'] ?? 0;
        }

        $normalized['source_key'] = $data['source_key'] ?? 'jobvision';

        $normalized = array_filter($normalized, fn ($value) => $value !== null && $value !== '' && $value !== []);

        ksort($normalized);

        return $normalized;
    }

    /**
     * Return the first non-empty value among the given alias keys.
     */
    private function firstOf(array $data, array $keys): mixed
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && $data[$key] !== '' && $data[$key] !== []) {
                return $data[$key];
            }
        }

        return null;
    }

    /**
     * Flatten a nested label object (e.g. {"title": "تهران"}) to its scalar
     * label so array values never reach scalar DB columns.
     */
    private function scalarOf(mixed $value): mixed
    {
        if (is_scalar($value) || $value === null) {
            return $value;
        }

        $candidates = is_array($value) ? $value : (array) $value;

        foreach (['title', 'titleEn', 'name', 'nameEn', 'label', 'value'] as $key) {
            if (isset($candidates[$key]) && is_scalar($candidates[$key]) && $candidates[$key] !== '') {
                return $candidates[$key];
            }
        }

        return null;
    }
}
