<?php

namespace App\Modules\Assessment\Repositories;

use App\Database\Models\Assessment;

/**
 * Repository for managing Assessment entities.
 *
 * Provides CRUD operations for assessments with support for
 * technical/cultural scoring and interview notes.
 *
 * @package App\Modules\Assessment\Repositories
 */
class AssessmentRepository
{
    /** @var array<string, Assessment> In-memory storage by ID */
    protected array $assessments = [];

    /** @var array<string, Assessment> Notes by assessment ID */
    protected array $notesByAssessment = [];

    /** @var array<string, string> Index by candidate ID */
    protected array $notesByCandidate = [];

    /** @var array<string, int> Status distribution */
    protected array $statusDistribution = [];

    /** @var array<string, int> Source distribution */
    protected array $sourceDistribution = [];

    /**
     * Save a new assessment.
     *
     * @param Assessment $assessment
     * @return string Assessment ID
     */
    public function save(Assessment $assessment): string
    {
        $this->assessments[$assessment->id] = $assessment;
        $this->notesByAssessment[$assessment->id] = $assessment->interview_notes;

        return $assessment->id;
    }

    /**
     * Find an assessment by ID.
     *
     * @param string $id
     * @return Assessment|null
     */
    public function findById(string $id): ?Assessment
    {
        return $this->assessments[$id] ?? null;
    }

    /**
     * Find all assessments for a candidate.
     *
     * @param string $candidateId
     * @return array[Assessment[]]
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
     * @param array<string, mixed> $filters Optional filters
     * @return array[assessment[]]
     */
    public function findAll(int $page = 1, int $perPage = 20, array $filters = []): array
    {
        $candidates = array_values(array_filter($this->assessments, fn($a) => array_key_exists($a->candidate_id, $filters)));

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
        unset($this->notesByAssessment[$id]);
        unset($this->notesByCandidate[$id]);

        return true;
    }

    /**
     * Get status distribution statistics.
     * @return array<string, int>
     */
    public function getStatusDistribution(): array
    {
        $dist = [];
        foreach ($this->assessments as $assessment) {
            $dist[$assessment->status] = ($dist[$assessment->status] ?? 0) + 1;
        }
        return $dist;
    }

    /**
     * Get source distribution statistics.
     * @return array<string, int>
     */
    public function getSourceDistribution(): array
    {
        $dist = [];
        foreach ($this->assessments as $assessment) {
            $dist[$assessment->source] = ($dist[$assessment->source] ?? 0) + 1;
        }
        return $dist;
    }
}
