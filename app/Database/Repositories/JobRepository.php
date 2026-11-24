<?php

namespace App\Database\Repositories;

use App\Database\Models\JobData;

/**
 * Repository for managing JobData entities.
 *
 * Provides CRUD operations and statistics for job postings
 * across multiple crawler sources.
 *
 * @package App\Database\Repositories
 */
class JobRepository
{
    /** @var array<string, JobData> In-memory storage by ID */
    protected array $jobs = [];

    /** @var array<string, string> Index by external_id + source */
    protected array $externalIndex = [];

    /**
     * Save a job.
     *
     * @param JobData $job
     * @return string Job ID
     */
    public function save(JobData $job): string
    {
        $this->jobs[$job->id] = $job;
        $key = $job->source . ':' . $job->external_id;
        $this->externalIndex[$key] = $job->id;
        return $job->id;
    }

    /**
     * Find a job by ID.
     *
     * @param string $id
     * @return JobData|null
     */
    public function findById(string $id): ?JobData
    {
        return $this->jobs[$id] ?? null;
    }

    /**
     * Find a job by external ID and source.
     *
     * @param string $externalId
     * @param string $source
     * @return JobData|null
     */
    public function findByExternalId(string $externalId, string $source): ?JobData
    {
        $key = $source . ':' . $externalId;
        $id = $this->externalIndex[$key] ?? null;
        return $id ? $this->jobs[$id] : null;
    }

    /**
     * Find jobs with pagination and filters.
     *
     * @param int $page Page number (1-indexed)
     * @param int $perPage Items per page
     * @param array<string, mixed> $filters Optional filters
     * @return array<JobData>
     */
    public function findAll(int $page = 1, int $perPage = 20, array $filters = []): array
    {
        $jobs = array_values($this->jobs);

        if (!empty($filters['status'])) {
            $jobs = array_filter($jobs, fn($j) => $j->status === $filters['status']);
        }
        if (!empty($filters['source'])) {
            $jobs = array_filter($jobs, fn($j) => $j->source === $filters['source']);
        }
        if (!empty($filters['search'])) {
            $search = strtolower($filters['search']);
            $jobs = array_filter($jobs, fn($j) =>
                stripos($j->title, $search) !== false ||
                stripos($j->company, $search) !== false ||
                stripos($j->description, $search) !== false
            );
        }

        usort($jobs, fn($a, $b) => $b->posted_date <=> $a->posted_date);

        $offset = ($page - 1) * $perPage;
        return array_slice($jobs, $offset, $perPage);
    }

    /**
     * Delete a job.
     *
     * @param string $id
     * @return bool
     */
    public function delete(string $id): bool
    {
        if (!isset($this->jobs[$id])) {
            return false;
        }

        $job = $this->jobs[$id];
        $key = $job->source . ':' . $job->external_id;
        unset($this->jobs[$id]);
        unset($this->externalIndex[$key]);

        return true;
    }

    /**
     * Get total count.
     *
     * @return int
     */
    public function count(): int
    {
        return count($this->jobs);
    }

    /**
     * Find jobs by skill.
     *
     * @param string $skill
     * @return JobData[]
     */
    public function findBySkill(string $skill): array
    {
        $skillLower = strtolower($skill);
        return array_filter($this->jobs, function ($j) use ($skillLower) {
            return in_array($skillLower, array_map('strtolower', $j->skills), true);
        });
    }

    /**
     * Find jobs by location.
     *
     * @param string $location
     * @return JobData[]
     */
    public function findByLocation(string $location): array
    {
        $loc = strtolower($location);
        return array_filter($this->jobs, fn($j) => stripos($j->location, $loc) !== false);
    }

    /**
     * Find jobs by company.
     *
     * @param string $company
     * @return JobData[]
     */
    public function findByCompany(string $company): array
    {
        $comp = strtolower($company);
        return array_filter($this->jobs, fn($j) => stripos($j->company, $comp) !== false);
    }

    /**
     * Get statistics.
     *
     * @return array<string, mixed>
     */
    public function getStats(): array
    {
        $bySource = [];
        $byStatus = [];

        foreach ($this->jobs as $job) {
            $bySource[$job->source] = ($bySource[$job->source] ?? 0) + 1;
            $byStatus[$job->status] = ($byStatus[$job->status] ?? 0) + 1;
        }

        return [
            'total' => count($this->jobs),
            'by_source' => $bySource,
            'by_status' => $byStatus,
            'by_employment_type' => $this->getByTypeCount('employment_type'),
        ];
    }

    /**
     * Get count grouped by a field.
     *
     * @param string $field
     * @return array<string, int>
     */
    protected function getByTypeCount(string $field): array
    {
        $counts = [];
        foreach ($this->jobs as $job) {
            $value = $job->$field ?? 'unknown';
            $counts[$value] = ($counts[$value] ?? 0) + 1;
        }
        return $counts;
    }
}