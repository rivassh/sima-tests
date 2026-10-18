<?php

namespace App\Services\Talent\DTO;

use App\Models\Candidate;

/**
 * DTO for candidate profile data.
 *
 * Holds parsed candidate profile information from source parsers
 * before being persisted to the database.
 */
class CandidateProfileDTO
{
    public function __construct(
        public readonly string $externalId,
        public readonly string $fullName,
        public readonly array $skills,
        public readonly array $experience,
        public readonly array $education,
        public readonly array $publicProfiles,
        public readonly string $rawText
    ) {
    }

    /**
     * Create from a standardized array.
     *
     * @param array $data Standardized candidate profile array
     * @return self
     */
    public static function fromArray(array $data): self
    {
        return new self(
            externalId: (string) ($data['external_id'] ?? ''),
            fullName: (string) ($data['full_name'] ?? ''),
            skills: is_array($data['skills'] ?? null) ? $data['skills'] : [],
            experience: is_array($data['experience'] ?? null) ? $data['experience'] : [],
            education: is_array($data['education'] ?? null) ? $data['education'] : [],
            publicProfiles: is_array($data['public_profiles'] ?? null) ? $data['public_profiles'] : [],
            rawText: (string) ($data['raw_text'] ?? '')
        );
    }

    /**
     * Convert to Eloquent Candidate model data.
     *
     * @return array<string, mixed>
     */
    public function toCandidateData(): array
    {
        return [
            'external_id' => $this->externalId,
            'full_name' => $this->fullName,
            'skills' => $this->skills,
            'raw_profile' => [
                'experience' => $this->experience,
                'education' => $this->education,
                'public_profiles' => $this->publicProfiles,
                'raw_text' => $this->rawText,
            ],
        ];
    }
}