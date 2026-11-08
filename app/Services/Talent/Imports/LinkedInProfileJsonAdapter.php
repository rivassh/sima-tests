<?php

declare(strict_types=1);

namespace App\Services\Talent\Imports;

use InvalidArgumentException;

/**
 * Builds a non-persistent preview from operator-provided LinkedIn profile JSON.
 */
class LinkedInProfileJsonAdapter
{
    private const MAX_TEXT_LENGTH = 500;
    private const MAX_SKILLS = 50;
    private const MAX_EXPERIENCE = 30;
    private const MAX_EDUCATION = 20;

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function preview(array $input): array
    {
        $profile = is_array($input['profile'] ?? null) ? $input['profile'] : $input;
        if (!$this->hasSupportedFields($profile)) {
            throw new InvalidArgumentException('No supported LinkedIn profile fields were found.');
        }

        [$fullName, $nameSource] = $this->pick($profile, ['fullName', 'full_name', 'name']);
        if ($fullName === null) {
            [$firstName, $firstNameSource] = $this->pick($profile, ['localizedFirstName', 'firstName', 'first_name']);
            [$lastName, $lastNameSource] = $this->pick($profile, ['localizedLastName', 'lastName', 'last_name']);
            $fullName = trim($this->text($firstName) . ' ' . $this->text($lastName));
            if ($fullName !== '') {
                $nameSource = trim($firstNameSource . ' ' . $lastNameSource);
            }
        } else {
            $fullName = $this->text($fullName);
        }

        [$headline, $headlineSource] = $this->pick($profile, ['headline', 'occupation', 'title']);
        [$location, $locationSource] = $this->pick(
            $profile,
            ['location', 'locationName', 'geoLocationName', 'geographicLocationName']
        );
        [$profileUrl, $profileUrlSource] = $this->pick(
            $profile,
            ['profileUrl', 'profile_url', 'linkedin_url', 'publicProfileUrl']
        );
        [$identifier, $identifierSource] = $this->pick(
            $profile,
            ['publicIdentifier', 'public_identifier', 'profile_id', 'external_id']
        );

        $profileUrl = $this->linkedinProfileUrl($this->coerceScalar($profileUrl));
        $identifier = $this->text($identifier);
        if ($identifier === '' && $profileUrl !== null) {
            $identifier = $this->identifierFromUrl($profileUrl);
            $identifierSource = $profileUrlSource;
        }
        if (preg_match('/^[A-Za-z0-9._%-]{1,150}$/', $identifier) !== 1) {
            $identifier = '';
        }

        $skillsSource = $this->firstPresentKey($profile, ['skills', 'skillList']);
        $experienceSource = $this->firstPresentKey($profile, ['experience', 'work_history', 'positions']);
        $educationSource = $this->firstPresentKey($profile, ['education', 'education_history']);

        $normalized = [
            'full_name' => $fullName,
            'headline' => $this->text($headline),
            'location' => $this->text($location),
            'skills' => $this->normalizeList($profile[$skillsSource] ?? [], ['name', 'skill', 'title'], self::MAX_SKILLS),
            'experience' => $this->normalizeRecords(
                $profile[$experienceSource] ?? [],
                [
                    'title' => ['title', 'job_title', 'position', 'role'],
                    'company' => ['company', 'companyName', 'company_name', 'employer', 'employerName', 'organization', 'organizationName', 'organization_name'],
                    'start_date' => ['start_date', 'startDate', 'startDateText'],
                    'end_date' => ['end_date', 'endDate', 'endDateText'],
                    'description' => ['description', 'summary', 'profileDescription'],
                ],
                self::MAX_EXPERIENCE
            ),
            'education' => $this->normalizeRecords(
                $profile[$educationSource] ?? [],
                [
                    'degree' => ['degree', 'qualification', 'educationLevel'],
                    'institution' => ['institution', 'school', 'schoolName', 'school_name', 'university', 'universityName'],
                    'field_of_study' => ['field_of_study', 'fieldOfStudy', 'field', 'major', 'majorName'],
                    'start_date' => ['start_date', 'startDate', 'startDateText'],
                    'end_date' => ['end_date', 'endDate', 'endDateText'],
                ],
                self::MAX_EDUCATION
            ),
        ];

        $provenance = ['input_format' => 'linkedin_profile_json'];
        foreach ([
            'profile.full_name' => $nameSource,
            'profile.headline' => $headline === null ? '' : $headlineSource,
            'profile.location' => $location === null ? '' : $locationSource,
            'profile.profile_url' => $profileUrl === null ? '' : $profileUrlSource,
            'profile.identifier' => $identifier === '' ? '' : $identifierSource,
            'profile.skills' => $skillsSource,
            'profile.experience' => $experienceSource,
            'profile.education' => $educationSource,
        ] as $field => $sourcePath) {
            if ($sourcePath !== '') {
                $provenance[$field] = $sourcePath;
            }
        }

        return [
            'source' => 'linkedin',
            'source_record_key' => $identifier === '' ? null : 'linkedin:' . $identifier,
            'profile_url' => $profileUrl,
            'profile' => $normalized,
            'provenance' => $provenance,
            'requires_human_approval' => true,
        ];
    }

    /**
     * @param array<string, mixed> $profile
     */
    private function hasSupportedFields(array $profile): bool
    {
        foreach ([
            'fullName', 'full_name', 'name', 'localizedFirstName', 'firstName', 'first_name',
            'headline', 'occupation', 'title', 'location', 'locationName', 'geoLocationName', 'geographicLocationName',
            'publicIdentifier', 'publicId', 'public_identifier', 'profileUrl', 'publicProfileUrl', 'profile_url', 'linkedin_url',
            'skills', 'skillList', 'experience', 'work_history', 'positions', 'education', 'education_history',
            'companyName', 'company_name', 'schoolName', 'school_name', 'fieldOfStudy', 'field_of_study',
        ] as $field) {
            if (array_key_exists($field, $profile)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $input
     * @param list<string> $aliases
     * @return array{mixed, string}
     */
    private function pick(array $input, array $aliases): array
    {
        foreach ($aliases as $alias) {
            if (array_key_exists($alias, $input) && (is_scalar($input[$alias]) || is_array($input[$alias]) || is_object($input[$alias]))) {
                return [$input[$alias], $alias];
            }
        }

        return [null, ''];
    }

    /**
     * @param array<string, mixed> $input
     * @param list<string> $aliases
     */
    private function firstPresentKey(array $input, array $aliases): string
    {
        foreach ($aliases as $alias) {
            if (array_key_exists($alias, $input)) {
                return $alias;
            }
        }

        return '';
    }

    private function text(mixed $value): string
    {
        $value = $this->coerceScalar($value);
        if (!is_scalar($value)) {
            return '';
        }

        $text = strip_tags((string) $value);
        $text = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/iu', '[redacted]', $text) ?? '';
        $text = preg_replace('/(?<!\d)(?:\+?\d[\s().-]*){9,15}(?!\d)/u', '[redacted]', $text) ?? '';
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';

        return mb_substr(trim($text), 0, self::MAX_TEXT_LENGTH);
    }

    private function linkedinProfileUrl(mixed $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        try {
            $parts = parse_url($value);
        } catch (\ValueError) {
            return null;
        }
        if (!is_array($parts)) {
            return null;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        if (
            !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            || ($host !== 'linkedin.com' && !str_ends_with($host, '.linkedin.com'))
            || preg_match('~^/(?:in|pub)/[A-Za-z0-9_%.-]{1,150}/?$~', $path) !== 1
        ) {
            return null;
        }

        return 'https://www.linkedin.com' . rtrim($path, '/');
    }

    private function identifierFromUrl(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $segments = array_values(array_filter(explode('/', trim($path, '/'))));

        return count($segments) === 2 ? rawurldecode($segments[1]) : '';
    }

    /**
     * @param mixed $values
     * @param list<string> $aliases
     * @return list<string>
     */
    private function normalizeList(mixed $values, array $aliases, int $limit): array
    {
        if (!is_array($values)) {
            return [];
        }

        $result = [];
        foreach (array_slice($values, 0, $limit) as $value) {
            if (is_array($value) || is_object($value)) {
                $value = $this->firstScalar(is_array($value) ? $value : get_object_vars($value), $aliases);
            }
            $value = $this->text($value);
            if ($value !== '') {
                $result[] = $value;
            }
        }

        return array_values(array_unique($result));
    }

    /**
     * @param array<string, mixed> $record
     * @param list<string> $aliases
     */
    private function firstScalar(array $record, array $aliases): mixed
    {
        foreach ($aliases as $alias) {
            if (array_key_exists($alias, $record)) {
                $value = $this->coerceScalar($record[$alias]);
                if ($value !== null && $value !== '') {
                    return $value;
                }
            }
        }

        return null;
    }

    private function coerceScalar(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if (is_scalar($value)) {
            return $value;
        }

        if (is_array($value)) {
            $candidateKeys = ['text', 'name', 'title', 'value', 'label', 'company', 'institution', 'school', 'organization', 'field'];
            foreach ($candidateKeys as $key) {
                if (array_key_exists($key, $value)) {
                    $candidate = $this->coerceScalar($value[$key]);
                    if ($candidate !== null && $candidate !== '') {
                        return $candidate;
                    }
                }
            }

            foreach ($value as $inner) {
                $candidate = $this->coerceScalar($inner);
                if ($candidate !== null && $candidate !== '') {
                    return $candidate;
                }
            }

            return null;
        }

        if (is_object($value)) {
            $candidateKeys = ['text', 'name', 'title', 'value', 'label', 'company', 'institution', 'school', 'organization', 'field'];
            foreach ($candidateKeys as $key) {
                if (property_exists($value, $key)) {
                    $candidate = $this->coerceScalar($value->$key);
                    if ($candidate !== null && $candidate !== '') {
                        return $candidate;
                    }
                }
            }

            foreach (get_object_vars($value) as $inner) {
                $candidate = $this->coerceScalar($inner);
                if ($candidate !== null && $candidate !== '') {
                    return $candidate;
                }
            }
        }

        return null;
    }

    /**
     * @param mixed $items
     * @param array<string, list<string>> $fields
     * @return list<array<string, string>>
     */
    private function normalizeRecords(mixed $items, array $fields, int $limit): array
    {
        if (!is_array($items)) {
            return [];
        }

        $records = [];
        foreach (array_slice($items, 0, $limit) as $item) {
            $itemArray = is_array($item) ? $item : (is_object($item) ? get_object_vars($item) : null);
            if (!is_array($itemArray)) {
                continue;
            }

            $record = [];
            foreach ($fields as $field => $aliases) {
                $value = $this->text($this->firstScalar($itemArray, $aliases));
                if ($value !== '') {
                    $record[$field] = $value;
                }
            }
            if ($record !== []) {
                $records[] = $record;
            }
        }

        return $records;
    }
}
