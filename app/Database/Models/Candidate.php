<?php

namespace App\Database\Models;

/**
 * Candidate model for the ســـیــمـا operations dashboard.
 *
 * Represents a job seeker/candidate with their profile data,
 * status in the recruitment pipeline, and relationships to
 * documents and notes.
 *
 * @package App\Database\Models
 */
class Candidate
{
    public const STATUS_APPLIED = 'applied';
    public const STATUS_REVIEWED = 'reviewed';
    public const STATUS_SHORTLISTED = 'shortlisted';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_HIRED = 'hired';
    public const STATUS_ARCHIVED = 'archived';

    /** @var string UUID */
    public string $id;

    /** @var string External ID from source crawler */
    public string $external_id;

    /** @var string Full name */
    public string $full_name;

    /** @var string First name */
    public string $first_name;

    /** @var string Last name */
    public string $last_name;

    /** @var string Email */
    public string $email;

    /** @var string Phone */
    public string $phone;

    /** @var string Location/City */
    public string $location;

    /** @var string Source (jobvision, jobinja, linkedin) */
    public string $source;

    /** @var string Current status in pipeline */
    public string $status;

    /** @var int Years of experience */
    public int $experience_years;

    /** @var string Expected salary */
    public string $expected_salary;

    /** @var string Currency */
    public string $currency;

    /** @var string[] Array of skills */
    public array $skills;

    /** @var string Employment type */
    public string $employment_type;

    /** @var string Education level */
    public string $education_level;

    /** @var string|null Source URL */
    public ?string $source_url;

    /** @var string SHA-256 hash for deduplication */
    public string $hash;

    /** @var \DateTimeInterface Created timestamp */
    public \DateTimeInterface $created_at;

    /** @var \DateTimeInterface Updated timestamp */
    public \DateTimeInterface $updated_at;

    /** @var string|null Document ID reference */
    public ?string $document_id;

    /**
     * Create a new Candidate instance.
     *
     * @param array<string, mixed> $data
     */
    public function __construct(array $data = [])
    {
        $this->id = $data['id'] ?? $this->generateId();
        $this->external_id = $data['external_id'] ?? '';
        $this->full_name = $data['full_name'] ?? '';
        $this->first_name = $data['first_name'] ?? '';
        $this->last_name = $data['last_name'] ?? '';
        $this->email = $data['email'] ?? '';
        $this->phone = $data['phone'] ?? '';
        $this->location = $data['location'] ?? '';
        $this->source = $data['source'] ?? 'unknown';
        $this->status = $data['status'] ?? self::STATUS_APPLIED;
        $this->experience_years = (int)($data['experience_years'] ?? 0);
        $this->expected_salary = $data['expected_salary'] ?? '';
        $this->currency = $data['currency'] ?? 'IRR';
        $this->skills = $data['skills'] ?? [];
        $this->employment_type = $data['employment_type'] ?? '';
        $this->education_level = $data['education_level'] ?? '';
        $this->source_url = $data['source_url'] ?? null;
        $this->hash = $data['hash'] ?? '';
        $this->created_at = $data['created_at'] ?? new \DateTimeImmutable();
        $this->updated_at = $data['updated_at'] ?? new \DateTimeImmutable();
        $this->document_id = $data['document_id'] ?? null;
    }

    /**
     * Check if candidate has a skill.
     *
     * @param string $skill Skill name to check
     * @return bool
     */
    public function hasSkill(string $skill): bool
    {
        return in_array(strtolower($skill), array_map('strtolower', $this->skills), true);
    }

    /**
     * Add a skill to the candidate.
     *
     * @param string $skill Skill name
     * @return void
     */
    public function addSkill(string $skill): void
    {
        if (!in_array($skill, $this->skills, true)) {
            $this->skills[] = $skill;
        }
    }

    /**
     * Remove a skill from the candidate.
     *
     * @param string $skill Skill name
     * @return void
     */
    public function removeSkill(string $skill): void
    {
        $this->skills = array_filter($this->skills, fn($s) => $s !== $skill);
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
     * Update candidate status.
     *
     * @param string $status New status
     * @return void
     */
    public function updateStatus(string $status): void
    {
        if (in_array($status, [
            self::STATUS_APPLIED,
            self::STATUS_REVIEWED,
            self::STATUS_SHORTLISTED,
            self::STATUS_REJECTED,
            self::STATUS_HIRED,
            self::STATUS_ARCHIVED,
        ], true)) {
            $this->status = $status;
            $this->updated_at = new \DateTimeImmutable();
        }
    }

    /**
     * Convert to array for JSON/API response.
     *
     * @return array<string, mixed>
     */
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

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'external_id' => $this->external_id,
            'full_name' => $this->full_name,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'location' => $this->location,
            'source' => $this->source,
            'status' => $this->status,
            'experience_years' => $this->experience_years,
            'expected_salary' => $this->expected_salary,
            'currency' => $this->currency,
            'skills' => $this->skills,
            'employment_type' => $this->employment_type,
            'education_level' => $this->education_level,
            'source_url' => $this->source_url,
            'hash' => $this->hash,
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
            'document_id' => $this->document_id,
        ];
    }
}