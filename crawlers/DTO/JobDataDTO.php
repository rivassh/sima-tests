<?php

namespace App\Crawlers\DTO;

/**
 * Data Transfer Object for normalized job candidate data.
 *
 * All crawlers must normalize their raw API responses into this
 * consistent format before indexing into Elasticsearch or storing
 * in the database.
 *
 * @package App\Crawlers\DTO
 */
class JobDataDTO
{
    /** @var string Unique external ID from the source */
    public string $external_id;

    /** @var string Candidate full name */
    public string $full_name;

    /** @var string First name */
    public string $first_name;

    /** @var string Last name */
    public string $last_name;

    /** @var string Email address */
    public string $email;

    /** @var string Phone number (normalized) */
    public string $phone;

    /** @var string Location/city */
    public string $location;

    /** @var string[] Skills extracted from profile */
    public array $skills;

    /** @var int Years of experience */
    public int $experience_years;

    /** @var string Expected salary */
    public string $expected_salary;

    /** @var string Currency code (e.g., 'IRR', 'USD') */
    public string $currency;

    /** @var string Employment type */
    public string $employment_type;

    /** @var string Education level */
    public string $education_level;

    /** @var string Source identifier ('jobvision', 'jobinja', 'linkedin') */
    public string $source;

    /** @var string Raw source URL */
    public string $source_url;

    /** @var \DateTimeInterface Original fetch timestamp */
    public \DateTimeInterface $fetched_at;

    /** @var array Raw source data for audit purposes */
    public array $raw_data;

    /**
     * Constructor
     *
     * @param array<mixed, mixed> $data Normalized data array
     */
    public function __construct(array $data)
    {
        $this->external_id = $data['external_id'] ?? '';
        $this->full_name = $data['full_name'] ?? '';
        $this->first_name = $data['first_name'] ?? '';
        $this->last_name = $data['last_name'] ?? '';
        $this->email = $data['email'] ?? '';
        $this->phone = $data['phone'] ?? '';
        $this->location = $data['location'] ?? $data['city_name'] ?? '';
        $this->skills = $data['skills'] ?? [];
        $this->experience_years = (int)($data['experience_years'] ?? 0);
        $this->expected_salary = $data['expected_salary'] ?? '';
        $this->currency = $data['currency'] ?? 'IRR';
        $this->employment_type = $data['employment_type'] ?? '';
        $this->education_level = $data['education_level'] ?? '';
        $this->source = $data['source'] ?? 'unknown';
        $this->source_url = $data['source_url'] ?? '';
        $this->fetched_at = $data['fetched_at'] ?? new \DateTimeImmutable();
        $this->raw_data = $data['raw_data'] ?? [];
    }

    /**
     * Convert to array for storage/DB operations
     *
     * @return array<mixed, mixed>
     */
    public function toArray(): array
    {
        return [
            'external_id' => $this->external_id,
            'full_name' => $this->full_name,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'location' => $this->location,
            'skills' => $this->skills,
            'experience_years' => $this->experience_years,
            'expected_salary' => $this->expected_salary,
            'currency' => $this->currency,
            'employment_type' => $this->employment_type,
            'education_level' => $this->education_level,
            'source' => $this->source,
            'source_url' => $this->source_url,
            'fetched_at' => $this->fetched_at->format('c'),
            'raw_data' => $this->raw_data,
        ];
    }

    /**
     * Check if the DTO has all required fields populated.
     *
     * @return bool True if minimum data is present
     */
    public function isValid(): bool
    {
        return !empty($this->external_id)
            && !empty($this->full_name)
            && !empty($this->skills);
    }
}