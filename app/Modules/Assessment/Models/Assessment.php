<?php

namespace App\Modules\Assessment\Models;

/**
 * Assessment model for candidate evaluation.
 *
 * Represents a structured assessment record with technical score,
 * cultural score, and feedback from interview notes.
 *
 * @package App\Modules\Assessment\Models
 */
class Assessment
{
    /** @var string UUID */
    public string $id;

    /** @var string Candidate ID */
    public string $candidate_id;

    /** @var float|null Technical score (0.0 - 1.0) */
    public ?float $technical_score;

    /** @var float|null Cultural score (0.0 - 1.0) */
    public ?float $cultural_score;

    /** @var string|null Feedback text */
    public ?string $feedback;

    /** @var string[] Interview notes */
    public array $interview_notes;

    /** @var \DateTimeInterface Created timestamp */
    public \DateTimeInterface $created_at;

    /** @var \DateTimeInterface Updated timestamp */
    public \DateTimeInterface $updated_at;

    /**
     * Create a new Assessment instance.
     *
     * @param array<string, mixed> $data
     */
    public function __construct(array $data = [])
    {
        $this->id = $data['id'] ?? $this->generateId();
        $this->candidate_id = $data['candidate_id'] ?? '';
        $this->technical_score = $data['technical_score'] ?? null;
        $this->cultural_score = $data['cultural_score'] ?? null;
        $this->feedback = $data['feedback'] ?? null;
        $this->interview_notes = $data['interview_notes'] ?? [];
        $this->created_at = $data['created_at'] ?? new \DateTimeImmutable();
        $this->updated_at = $data['updated_at'] ?? new \DateTimeImmutable();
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
     * Convert to array for JSON/API response.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'candidate_id' => $this->candidate_id,
            'technical_score' => $this->technical_score,
            'cultural_score' => $this->cultural_score,
            'feedback' => $this->feedback,
            'interview_notes' => $this->interview_notes,
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
        ];
    }
}