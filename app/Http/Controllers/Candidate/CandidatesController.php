<?php

namespace App\Http\Controllers\Candidate;

use App\Database\Models\Candidate;
use App\Database\Models\CandidateNote;
use App\Database\Repositories\CandidateRepository;

/**
 * Controller for managing candidates in the operations dashboard.
 *
 * @package App\Http\Controllers\Candidate
 */
class CandidatesController
{
    /** @var CandidateRepository */
    protected $repository;

    /**
     * Constructor.
     *
     * @param CandidateRepository|null $repository Optional repository injection
     */
    public function __construct(?CandidateRepository $repository = null)
    {
        $this->repository = $repository ?? new CandidateRepository();
    }

    /**
     * Display the candidate directory.
     *
     * @param array<string, mixed> $params Pagination and filter params
     * @return array{data: array, total: int, page: int, per_page: int}
     */
    public function index(array $params = []): array
    {
        $page = (int)($params['page'] ?? 1);
        $perPage = (int)($params['per_page'] ?? 20);

        $filters = [
            'status' => $params['status'] ?? null,
            'source' => $params['source'] ?? null,
            'search' => $params['search'] ?? null,
        ];
        $filters = array_filter($filters);

        $result = $this->repository->findAll($page, $perPage, $filters);

        $data = array_map(fn($c) => $c->toArray(), $result['data']);

        return [
            'data' => $data,
            'total' => $result['total'],
            'page' => $result['page'],
            'per_page' => $result['per_page'],
        ];
    }

    /**
     * Show a single candidate detail.
     *
     * @param array<string, mixed> $params Route params (expected key: 'id')
     * @return array
     * @throws \Exception If candidate not found
     */
    public function show(array $params = []): array
    {
        $id = $params['id'] ?? '';
        $candidate = $this->repository->findById($id);
        if ($candidate === null) {
            throw new \Exception("Candidate not found: {$id}");
        }

        $notes = $this->repository->getNotes($id);
        $noteArray = array_map(fn($n) => $n->toArray(), $notes);

        return [
            'candidate' => $candidate->toArray(),
            'notes' => $noteArray,
        ];
    }

    /**
     * Create a new candidate.
     *
     * @param array<string, mixed> $params Store data
     * @return array
     */
    public function store(array $params = []): array
    {
        $data = $params;
        $candidate = new Candidate($data);
        $candidate->status = $data['status'] ?? Candidate::STATUS_APPLIED;
        $candidate->created_at = new \DateTimeImmutable();
        $candidate->updated_at = new \DateTimeImmutable();
        $candidate->hash = hash('sha256', $candidate->external_id . $candidate->source);

        $id = $this->repository->save($candidate);

        // Record the initial pipeline stage (task-wbs-024 history trail).
        $candidate->recordStageHistory(null, $candidate->status);

        return [
            'success' => true,
            'candidate_id' => $id,
            'candidate' => $candidate->toArray(),
        ];
    }

    /**
     * Update a candidate's status or data.
     *
     * @param array<string, mixed> $params Update params (expected keys: 'id', and optional update fields)
     * @return array
     * @throws \Exception If candidate not found
     */
    public function update(array $params = []): array
    {
        $id = $params['id'] ?? '';
        $candidate = $this->repository->findById($id);
        if ($candidate === null) {
            throw new \Exception("Candidate not found: {$id}");
        }

        if (isset($params['status'])) {
            $candidate->updateStatus($params['status']);
        }

        if (isset($params['full_name'])) {
            $candidate->full_name = $params['full_name'];
        }
        if (isset($params['email'])) {
            $candidate->email = $params['email'];
        }
        if (isset($params['phone'])) {
            $candidate->phone = $params['phone'];
        }
        if (isset($params['location'])) {
            $candidate->location = $params['location'];
        }
        if (isset($params['skills'])) {
            $candidate->skills = is_array($params['skills']) ? $params['skills'] : [];
        }
        if (isset($params['source'])) {
            $candidate->source = $params['source'];
        }
        if (isset($params['experience_years'])) {
            $candidate->experience_years = (int)$params['experience_years'];
        }
        if (isset($params['expected_salary'])) {
            $candidate->expected_salary = $params['expected_salary'];
        }
        if (isset($params['employment_type'])) {
            $candidate->employment_type = $params['employment_type'];
        }
        if (isset($params['education_level'])) {
            $candidate->education_level = $params['education_level'];
        }

        $candidate->updated_at = new \DateTimeImmutable();
        $this->repository->save($candidate);

        return [
            'success' => true,
            'candidate' => $candidate->toArray(),
        ];
    }

    /**
     * Delete a candidate.
     *
     * @param array<string, mixed> $params Delete params (expected key: 'id')
     * @return array
     */
    public function destroy(array $params = []): array
    {
        $id = $params['id'] ?? '';
        $deleted = $this->repository->delete($id);
        return [
            'success' => $deleted,
            'message' => $deleted ? 'Candidate deleted' : 'Candidate not found',
        ];
    }

    /**
     * Add a note to a candidate.
     *
     * @param array<string, mixed> $params Note params (expected keys: 'id', 'author', 'content')
     * @return array
     * @throws \Exception If candidate not found
     */
    public function addNote(array $params = []): array
    {
        $id = $params['id'] ?? '';
        $candidate = $this->repository->findById($id);
        if ($candidate === null) {
            throw new \Exception("Candidate not found: {$id}");
        }

        $note = new CandidateNote([
            'candidate_id' => $id,
            'author' => $params['author'] ?? 'system',
            'content' => $params['content'] ?? '',
        ]);

        $noteId = $this->repository->addNote($note);

        return [
            'success' => true,
            'note_id' => $noteId,
            'note' => $note->toArray(),
        ];
    }

    /**
     * Get all notes for a candidate.
     *
     * @param array<string, mixed> $params Note params (expected key: 'id')
     * @return array
     */
    public function notes(array $params = []): array
    {
        $id = $params['id'] ?? '';
        $notes = $this->repository->getNotes($id);
        return [
            'candidate_id' => $id,
            'notes' => array_map(fn($n) => $n->toArray(), $notes),
        ];
    }

    /**
     * Get dashboard statistics.
     *
     * @param array<string, mixed> $params Optional filter params
     * @return array Dashboard statistics
     */
    public function stats(array $params = []): array
    {
        return [
            'total_candidates' => $this->repository->count(),
            'by_status' => $this->repository->getStatusDistribution(),
            'by_source' => $this->repository->getSourceDistribution(),
        ];
    }

    /**
     * Get candidates for status pipeline view.
     *
     * @param array<string, mixed> $params Optional filter params
     * @return array Pipeline data grouped by status
     */
    public function pipeline(array $params = []): array
    {
        $statuses = [
            Candidate::STATUS_APPLIED,
            Candidate::STATUS_REVIEWED,
            Candidate::STATUS_SHORTLISTED,
            Candidate::STATUS_REJECTED,
            Candidate::STATUS_HIRED,
            Candidate::STATUS_ARCHIVED,
        ];

        $pipeline = [];
        foreach ($statuses as $status) {
            $candidates = $this->repository->findByStatus($status);
            $pipeline[$status] = array_map(fn($c) => $c->toArray(), array_values($candidates));
        }

        return [
            'pipeline' => $pipeline,
            'stats' => $this->stats(),
        ];
    }
}