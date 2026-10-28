<?php

namespace App\Modules\Assessment\Repositories;

use App\Models\CandidateAssessment;

/**
 * Repository for managing CandidateAssessment entities.
 *
 * Provides CRUD operations for candidate assessments with support
 * for technical/cultural scoring and shortlist integration.
 *
 * @package App\Modules\Assessment\Repositories
 */
class AssessmentRepository
{
    /** @var array<string, CandidateAssessment> In-memory storage by ID */
    protected array $assessments = [];

    /**
     * Save a new assessment.
     *
     * @param CandidateAssessment $assessment
     * @return string Assessment ID
     */
    public function save(CandidateAssessment $assessment): string
    {
        $this->assessments[$assessment->id] = $assessment;

        return $assessment->id;
    }

    /**
     * Find an assessment by ID.
     *
     * @param string $id
     * @return CandidateAssessment|null
     */
    public function findById(string $id): ?CandidateAssessment
    {
        return $this->assessments[$id] ?? null;
    }

    /**
     * Find all assessments for a candidate.
     *
     * @param string $candidateId
     * @return array[CandidateAssessment[]]
     */
    public function findByCandidate(string $candidateId): array
    {
        return array_values(array_filter($this->assessments, fn($a) => $a->candidate_id === $candidateId));
    }

    /**
     * Find all assessments with pagination.
     *
     * @param int $page Page number (1-indexed)
     * @param int $perPage Items per page
     * @return array{data: array[CandidateAssessment[]], int page, int per_page, int total}
     */
    public function findAll(int $page = 1, int $perPage = 20): array
    {
        $candidates = array_values($this->assessments);

        // Apply sorting by created_at descending
        usort($candidates, fn($a, $b) => $b->created_at <=> $a->created_at);

        $offset = ($page - 1) * $perPage;
        $data = array_slice($candidates, $offset, $perPage);

        return [
            'data' => $data,
            'total' => count($candidates),
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * Delete an assessment.
     *
     * @param string $id
     * @return bool
     */
    public function delete(string $id): bool
    {
        if (!isset($this->assessments[$id])) {
            return false;
        }

        unset($this->assessments[$id]);

        return true;
    }
}