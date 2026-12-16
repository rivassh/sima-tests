<?php

declare(strict_types=1);

namespace App\Services\Chat\Parsers\Normalizers;

use App\Services\Chat\Parsers\Normalizers\AliasChainTrait;

/**
 * LinkedInResponseNormalizer
 *
 * Maps LinkedIn SDUI profile fields to SIMA canonical person/profile shape.
 * Uses AliasChainTrait::firstOf() for alias probing across field variants.
 */
class LinkedInResponseNormalizer implements NormalizerInterface
{
    use AliasChainTrait;

    /**
     * Normalize a raw LinkedIn SDUI profile item into SIMA canonical shape.
     *
     * @param array $data Raw LinkedIn SDUI profile data
     *
     * @return array SIMA canonical person/profile shape
     */
    public function normalize(array $data): array
    {
        return [
            'external_id' => $this->normalizeExternalId($data),
            'full_name' => $this->normalizeName($data),
            'headline' => $this->normalizeHeadline($data),
            'location' => $this->normalizeLocation($data),
            'company' => $this->normalizeCompany($data),
            'experience' => $this->normalizeExperience($data),
            'skills' => $this->normalizeSkills($data),
            'profile_url' => $this->normalizeProfileUrl($data),
            'public_id' => $this->normalizePublicId($data),
            'raw_text' => $this->normalizeRawText($data),
        ];
    }

    /**
     * Extract external ID from LinkedIn URN or public ID.
     */
    private function normalizeExternalId(array $data): string
    {
        return $this->firstOf($data, ['publicId', 'urn', 'entityUrn'], '');
    }

    /**
     * Extract full name from various field aliases.
     */
    private function normalizeName(array $data): string
    {
        return $this->firstOf($data, ['name', 'displayName', 'personName'], '');
    }

    /**
     * Extract headline from various field aliases.
     */
    private function normalizeHeadline(array $data): string
    {
        return $this->firstOf($data, ['headline', 'jobTitle', 'currentTitle'], '');
    }

    /**
     * Extract location from various field aliases.
     */
    private function normalizeLocation(array $data): string
    {
        return $this->firstOf($data, ['location', 'formattedLocation', 'geography'], '');
    }

    /**
     * Extract company from various field aliases.
     */
    private function normalizeCompany(array $data): string
    {
        return $this->firstOf($data, ['company', 'employer', 'organization'], '');
    }

    /**
     * Extract experience from various field aliases.
     */
    private function normalizeExperience(array $data): array
    {
        $experience = [];

        $experienceArr = $this->firstOf($data, ['experience', 'workHistory', 'careerPath'], []);
        if (is_array($experienceArr)) {
            foreach ($experienceArr as $exp) {
                $experience[] = [
                    'title' => $this->firstOf($exp, ['title', 'jobTitle', 'position'], ''),
                    'company' => $this->firstOf($exp, ['company', 'employer'], ''),
                    'start_date' => $this->firstOf($exp, ['startDate', 'start'], ''),
                    'end_date' => $this->firstOf($exp, ['endDate', 'end'], ''),
                    'description' => $this->firstOf($exp, ['description', 'summary'], ''),
                ];
            }
        }

        return $experience;
    }

    /**
     * Extract skills from various field aliases.
     */
    private function normalizeSkills(array $data): array
    {
        $skills = [];

        $skillsArr = $this->firstOf($data, ['skills', 'skillTags', 'coreCompetencies'], []);
        if (is_array($skillsArr)) {
            foreach ($skillsArr as $skill) {
                $skills[] = $this->firstOf($skill, ['name', 'skill', 'title'], '');
            }
        }

        return $skills;
    }

    /**
     * Extract profile URL from various field aliases.
     */
    private function normalizeProfileUrl(array $data): string
    {
        return $this->firstOf($data, ['profileUrl', 'publicUrl', 'url'], '');
    }

    /**
     * Extract public ID from various field aliases.
     */
    private function normalizePublicId(array $data): string
    {
        return $this->firstOf($data, ['publicId', 'entityUrn', 'urn'], '');
    }

    /**
     * Extract raw text from various field aliases.
     */
    private function normalizeRawText(array $data): string
    {
        return $this->firstOf($data, ['rawText', 'summary', 'description'], '');
    }
}