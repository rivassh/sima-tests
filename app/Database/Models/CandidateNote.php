<?php

namespace App\Database\Models;

/**
 * CandidateNote model for storing notes on candidates.
 *
 * Allows recruiters and hiring managers to add notes, comments,
 * and observations about candidates during the recruitment process.
 *
 * @package App\Database\Models
 */
class CandidateNote
{
    /** @var string UUID */
    public string $id;

    /** @var string Candidate ID this note belongs to */
    public string $candidate_id;

    /** @var string Author of the note */
    public string $author;

    /** @var string Note content */
    public string $content;

    /** @var \DateTimeInterface Created timestamp */
    public \DateTimeInterface $created_at;

    /** @var \DateTimeInterface Updated timestamp */
    public \DateTimeInterface $updated_at;

    /**
     * Create a new CandidateNote instance.
     *
     * @param array<string, mixed> $data
     */
    public function __construct(array $data = [])
    {
        $this->id = $data['id'] ?? $this->generateId();
        $this->candidate_id = $data['candidate_id'] ?? '';
        $this->author = $data['author'] ?? 'system';
        $this->content = $data['content'] ?? '';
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
            'author' => $this->author,
            'content' => $this->content,
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
        ];
    }
}