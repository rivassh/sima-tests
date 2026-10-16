<?php

namespace App\Database\Repositories;

use App\Database\Models\Candidate;
use App\Database\Models\CandidateNote;

/**
 * Repository for managing Candidate entities.
 *
 * Provides a clean abstraction for CRUD operations on Candidate entities.
 * Uses in-memory storage for now; in production would connect to database.
 *
 * @package App\Database\Repositories
 */
class CandidateRepository
{
    /** @var array<string, Candidate> In-memory storage by ID */
    protected array $candidates = [];

    /** @var array<string, CandidateNote> Notes by ID */
    protected array $notes = [];

    /** @var array<string, array<string, CandidateNote>> Notes by candidate ID */
    protected array $notesByCandidate = [];

    /** @var array<string, string> Index by external_id + source for deduplication */
    protected array $externalIndex = [];

    /**
     * Save a candidate.
     *
     * @param Candidate $candidate
     * @return string Candidate ID
     */
    public function save(Candidate $candidate): string
    {
        $this->candidates[$candidate->id] = $candidate;
        $key = $candidate->source . ':' . $candidate->external_id;
        $this->externalIndex[$key] = $candidate->id;
        return $candidate->id;
    }

    /**
     * Find a candidate by ID.
     *
     * @param string $id
     * @return Candidate|null
     */
    public function findById(string $id): ?Candidate
    {
        return $this->candidates[$id] ?? null;
    }

    /**
     * Find a candidate by external ID and source.
     *
     * @param string $externalId
     * @param string $source
     * @return Candidate|null
     */
    public function findByExternalId(string $externalId, string $source): ?Candidate
    {
        $key = $source . ':' . $externalId;
        $id = $this->externalIndex[$key] ?? null;
        return $id ? $this->candidates[$id] : null;
    }

    /**
     * Find candidates by status.
     *
     * @param string $status
     * @return Candidate[]
     */
    public function findByStatus(string $status): array
    {
        return array_filter($this->candidates, fn($c) => $c->status === $status);
    }

    /**
     * Find all candidates with pagination.
     *
     * @param int $page Page number (1-indexed)
     * @param int $perPage Items per page
     * @param array<string, mixed> $filters Optional filters
     * @return array{data: Candidate[], total: int, page: int, per_page: int}
     */
    public function findAll(int $page = 1, int $perPage = 20, array $filters = []): array
    {
        $candidates = array_values($this->candidates);

        // Apply filters
        if (!empty($filters['status'])) {
            $candidates = array_filter($candidates, fn($c) => $c->status === $filters['status']);
        }
        if (!empty($filters['source'])) {
            $candidates = array_filter($candidates, fn($c) => $c->source === $filters['source']);
        }
        if (!empty($filters['search'])) {
            $search = strtolower($filters['search']);
            $candidates = array_filter($candidates, fn($c) =>
                stripos($c->full_name, $search) !== false ||
                stripos($c->email, $search) !== false ||
                stripos($c->location, $search) !== false
            );
        }

        // Sort by created_at descending
        usort($candidates, fn($a, $b) => $b->created_at <=> $a->created_at);

        $total = count($candidates);
        $offset = ($page - 1) * $perPage;
        $data = array_slice($candidates, $offset, $perPage);

        return [
            'data' => $data,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * Delete a candidate.
     *
     * @param string $id
     * @return bool
     */
    public function delete(string $id): bool
    {
        if (!isset($this->candidates[$id])) {
            return false;
        }

        $candidate = $this->candidates[$id];
        $key = $candidate->source . ':' . $candidate->external_id;
        unset($this->candidates[$id]);
        unset($this->externalIndex[$key]);
        unset($this->notesByCandidate[$id]);

        return true;
    }

    /**
     * Get total count of candidates.
     *
     * @param string|null $status Optional status filter
     * @return int
     */
    public function count(?string $status = null): int
    {
        if ($status === null) {
            return count($this->candidates);
        }
        return count($this->findByStatus($status));
    }

    // Notes management

    /**
     * Add a note to a candidate.
     *
     * @param CandidateNote $note
     * @return string Note ID
     */
    public function addNote(CandidateNote $note): string
    {
        $this->notes[$note->id] = $note;

        if (!isset($this->notesByCandidate[$note->candidate_id])) {
            $this->notesByCandidate[$note->candidate_id] = [];
        }
        $this->notesByCandidate[$note->candidate_id][$note->id] = $note;

        return $note->id;
    }

    /**
     * Get notes for a candidate.
     *
     * @param string $candidateId
     * @return CandidateNote[]
     */
    public function getNotes(string $candidateId): array
    {
        $notes = $this->notesByCandidate[$candidateId] ?? [];
        return array_values($notes);
    }

    /**
     * Delete a note.
     *
     * @param string $noteId
     * @return bool
     */
    public function deleteNote(string $noteId): bool
    {
        if (!isset($this->notes[$noteId])) {
            return false;
        }

        $note = $this->notes[$noteId];
        unset($this->notes[$noteId]);
        unset($this->notesByCandidate[$note->candidate_id][$noteId]);

        return true;
    }

    /**
     * Search candidates by skill.
     *
     * @param string $skill
     * @return Candidate[]
     */
    public function findBySkill(string $skill): array
    {
        $skillLower = strtolower($skill);
        return array_filter($this->candidates, function ($c) use ($skillLower) {
            return in_array($skillLower, array_map('strtolower', $c->skills), true);
        });
    }

    /**
     * Get status distribution statistics.
     *
     * @return array<string, int>
     */
    public function getStatusDistribution(): array
    {
        $dist = [];
        foreach ($this->candidates as $candidate) {
            $dist[$candidate->status] = ($dist[$candidate->status] ?? 0) + 1;
        }
        return $dist;
    }

    /**
     * Get source distribution statistics.
     *
     * @return array<string, int>
     */
    public function getSourceDistribution(): array
    {
        $dist = [];
        foreach ($this->candidates as $candidate) {
            $dist[$candidate->source] = ($dist[$candidate->source] ?? 0) + 1;
        }
        return $dist;
    }
}