<?php

namespace App\Modules\Chat\Rag;

use App\Modules\Chat\Contracts\RagRetrieverInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Postgres-backed RAG retrieval implementation.
 *
 * Searches the job_posts and candidates tables using ILIKE for Persian text
 * matching. Does not require Elasticsearch, so the RAG leg works with only
 * Postgres running. Compatible with SQLite for testing.
 */
class DatabaseRetrieval implements RagRetrieverInterface
{
    /**
     * Per-collection field mapping: searchable text fields and display fields.
     */
    protected array $collectionSources = [
        'jobvision-chat' => [
            'table' => 'job_posts',
            'text' => ['title', 'description', 'skills'],
            'display' => ['title', 'description', 'skills', 'experience_years', 'location', 'employment_type'],
            'label' => 'title',
            'doc_type' => 'job_post',
        ],
        'candidates' => [
            'table' => 'candidates',
            'text' => ['full_name', 'skills', 'raw_profile'],
            'display' => ['full_name', 'skills', 'experience_years', 'location', 'employment_type'],
            'label' => 'full_name',
            'doc_type' => 'candidate',
        ],
    ];

    public function retrieve(string $collectionName, string $query, int $topK): array
    {
        $source = $this->collectionSources[$collectionName] ?? $this->collectionSources['jobvision-chat'];

        if (! $this->tableExists($source['table'])) {
            Log::warning('RAG collection table missing', [
                'collection' => $collectionName,
                'table' => $source['table'],
            ]);

            return [];
        }

        $terms = $this->tokenize($query);
        if (empty($terms)) {
            return [];
        }

        $rows = DB::table($source['table'])
            ->select(array_merge(['id'], $source['display']))
            ->where(function ($q) use ($terms, $source) {
                foreach ($terms as $term) {
                    foreach ($source['text'] as $field) {
                        // lower(...)/LIKE keeps this portable across Postgres and SQLite.
                        $q->orWhereRaw("LOWER(CAST({$field} AS TEXT)) LIKE ?", ["%".mb_strtolower($term, 'UTF-8')."%"]);
                    }
                }
            })
            ->orderBy('created_at', 'desc')
            ->limit($topK)
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();

        $results = [];
        foreach ($rows as $row) {
            $results[] = (object) [
                'content' => $this->formatChunk($row, $source),
                'metadata' => (object) [
                    'doc_id' => $row['id'] ?? null,
                    'doc_type' => $source['doc_type'],
                    'source' => $source['table'],
                    'acl_roles' => ['admin', 'recruiter'],
                    'title' => $row[$source['label']] ?? null,
                    'skills' => $this->decodeJson($row['skills'] ?? null),
                    'experience_years' => $row['experience_years'] ?? null,
                    'location' => $row['location'] ?? null,
                    'employment_type' => $row['employment_type'] ?? null,
                ],
                'distance' => 0.0,
            ];
        }

        return $results;
    }

    protected function formatChunk(array $row, array $source): string
    {
        $parts = [];

        $label = $row[$source['label']] ?? null;
        if (! empty($label)) {
            $parts[] = ($source['doc_type'] === 'job_post' ? 'Job Title: ' : 'Name: ').$label;
        }

        if (! empty($row['description'])) {
            $parts[] = "Description: {$row['description']}";
        }

        $skills = $this->decodeJson($row['skills'] ?? null);
        if (! empty($skills)) {
            $parts[] = 'Skills: '.implode(', ', $skills);
        }

        if (! empty($row['experience_years'])) {
            $parts[] = "Experience: {$row['experience_years']} years";
        }

        if (! empty($row['location'])) {
            $parts[] = "Location: {$row['location']}";
        }

        if (! empty($row['employment_type'])) {
            $parts[] = "Type: {$row['employment_type']}";
        }

        return implode("\n", $parts);
    }

    /**
     * @return array<int, string>
     */
    protected function tokenize(string $query): array
    {
        $normalized = mb_strtolower(trim($query), 'UTF-8');
        $normalized = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $normalized) ?? $normalized;

        $terms = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // Single-character Persian tokens add noise without matching value.
        return array_values(array_filter($terms, fn ($t) => mb_strlen($t, 'UTF-8') > 1));
    }

    protected function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    protected function tableExists(string $table): bool
    {
        try {
            return DB::getSchemaBuilder()->hasTable($table);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
