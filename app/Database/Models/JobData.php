<?php

namespace App\Database\Models;

/**
 * JobData model for representing job postings across crawler sources.
 *
 * Provides canonical data format for all crawler sources enabling
 * unified indexing and search.
 *
 * @package App\Database\Models
 */
class JobData
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_PAUSED = 'paused';

    /** @var string UUID */
    public string $id;

    /** @var string External ID from source */
    public string $external_id;

    /** @var string Job title */
    public string $title;

    /** @var string Company name */
    public string $company;

    /** @var string Location */
    public string $location;

    /** @var string Source (jobvision, jobinja, linkedin) */
    public string $source;

    /** @var string Job description */
    public string $description;

    /** @var string[] Array of skills */
    public array $skills = [];

    /** @var int Years of experience required */
    public int $experience_years;

    /** @var string Employment type */
    public string $employment_type;

    /** @var float|null Minimum salary */
    public ?float $salary_min;

    /** @var float|null Maximum salary */
    public ?float $salary_max;

    /** @var string Currency */
    public string $currency;

    /** @var string Education level */
    public string $education_level;

    /** @var string|null Source URL */
    public ?string $source_url;

    /** @var string SHA-256 hash for deduplication */
    public string $hash;

    /** @var \DateTimeInterface Posted date */
    public \DateTimeInterface $posted_date;

    /** @var \DateTimeInterface Created timestamp */
    public \DateTimeInterface $created_at;

    /** @var \DateTimeInterface Updated timestamp */
    public \DateTimeInterface $updated_at;

    /** @var string Status */
    public string $status;

    /**
     * Create a new JobData instance.
     *
     * @param array<string, mixed> $data
     */
public function __construct(array $data = [])
    {
        $this->id = $data['id'] ?? $this->generateId();
        $this->external_id = $data['external_id'] ?? '';
        $this->title = $data['title'] ?? '';
        $this->company = $data['company'] ?? '';
        $this->location = $data['location'] ?? '';
        $this->source = $data['source'] ?? '';
        $this->description = $data['description'] ?? '';
        $this->skills = $data['skills'] ?? [];
        $this->experience_years = (int)($data['experience_years'] ?? 0);
        $this->employment_type = $data['employment_type'] ?? 'full-time';
        $this->salary_min = $data['salary_min'] ?? null;
        $this->salary_max = $data['salary_max'] ?? null;
        $this->currency = $data['currency'] ?? 'IRR';
        $this->education_level = $data['education_level'] ?? '';
        $this->source_url = $data['source_url'] ?? null;
        $this->hash = $data['hash'] ?? hash('sha256', $this->external_id . $this->source);
        $this->posted_date = $data['posted_date'] ?? new \DateTimeImmutable();
        $this->created_at = $data['created_at'] ?? new \DateTimeImmutable();
        $this->updated_at = $data['updated_at'] ?? new \DateTimeImmutable();
        $this->status = $data['status'] ?? self::STATUS_ACTIVE;
    }

    /**
     * Generate a UUID ID for the model.
     *
     * @return string UUID
     */
    protected function generateId(): string
    {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0xffff)
        );
    }

    /**
     * Check if job matches a skill.
     *
     * @param string $skill Skill name to check
     * @return bool
     */
    public function hasSkill(string $skill): bool
    {
        return in_array(strtolower($skill), array_map('strtolower', $this->skills), true);
    }

    /**
     * Check if status matches one of the provided statuses.
     *
     * @param string ...$statuses
     * @return bool
     */
    public function hasStatus(string ...$statuses): bool
    {
        return in_array($this->status, $statuses, true);
    }

    /**
     * Update job status.
     *
     * @param string $status New status
     * @return void
     */
    public function updateStatus(string $status): void
    {
        if (in_array($status, [self::STATUS_ACTIVE, self::STATUS_EXPIRED, self::STATUS_PAUSED], true)) {
            $this->status = $status;
            $this->updated_at = new \DateTimeImmutable();
        }
    }

    /**
     * Convert to array for JSON/API response.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'external_id' => $this->external_id,
            'title' => $this->title,
            'company' => $this->company,
            'location' => $this->location,
            'source' => $this->source,
            'description' => $this->description,
            'skills' => $this->skills,
            'experience_years' => $this->experience_years,
            'employment_type' => $this->employment_type,
            'salary_min' => $this->salary_min,
            'salary_max' => $this->salary_max,
            'currency' => $this->currency,
            'education_level' => $this->education_level,
            'source_url' => $this->source_url,
            'hash' => $this->hash,
            'posted_date' => $this->posted_date->format('Y-m-d H:i:s'),
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
            'status' => $this->status,
        ];
    }
}