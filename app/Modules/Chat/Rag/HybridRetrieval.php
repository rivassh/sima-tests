<?php

declare(strict_types=1);

namespace App\Modules\Chat\Rag;

use App\Modules\Chat\Contracts\RagRetrieverInterface;

/**
 * Merges the vector (pgvector) results with the keyword (ILIKE) results.
 *
 * Vector search alone misses exact identifiers (a candidate id, a job title
 * copied verbatim) and keyword search alone misses paraphrases. The union is
 * scored with reciprocal rank fusion so both signals contribute without
 * needing their score scales to be comparable.
 *
 * The keyword leg is always run, so the chat path keeps working on SQLite
 * (no pgvector) and while the vector index is still being built.
 */
class HybridRetrieval implements RagRetrieverInterface
{
    /**
     * RRF smoothing constant.
     */
    protected int $rrfK = 60;

    public function __construct(
        protected RagRetrieverInterface $keyword,
        protected VectorRetrieval $vector
    ) {
    }

    public function retrieve(string $collectionName, string $query, int $topK): array
    {
        $keywordResults = $this->keyword->retrieve($collectionName, $query, $topK);
        $vectorResults = $this->vector->available()
            ? $this->vector->search($collectionName, $query, $topK)
            : [];

        if ($vectorResults === []) {
            return $keywordResults;
        }

        if ($keywordResults === []) {
            return $this->fromVector($vectorResults);
        }

        return $this->fuse($keywordResults, $vectorResults, $topK);
    }

    /**
     * @param array<int, mixed> $keywordResults
     * @param array<int, array<string, mixed>> $vectorResults
     * @return array<int, mixed>
     */
    protected function fuse(array $keywordResults, array $vectorResults, int $topK): array
    {
        $fused = [];

        foreach ($keywordResults as $rank => $result) {
            $key = $this->key($result);
            $fused[$key] = [
                'result' => $result,
                'score' => 1 / ($this->rrfK + $rank + 1),
                'distance' => $this->distance($result),
            ];
        }

        foreach ($vectorResults as $rank => $result) {
            $key = $this->key($result);
            $contribution = 1 / ($this->rrfK + $rank + 1);

            if (isset($fused[$key])) {
                $fused[$key]['score'] += $contribution;
            } else {
                $fused[$key] = [
                    'result' => $this->fromVector([$result])[0],
                    'score' => $contribution,
                    'distance' => (float) ($result['distance'] ?? 1.0),
                ];
            }
        }

        uasort($fused, fn ($a, $b) => $b['score'] <=> $a['score']);

        $out = [];
        foreach (array_slice($fused, 0, $topK, true) as $entry) {
            $result = $entry['result'];
            $result->distance = $entry['distance'];
            $out[] = $result;
        }

        return $out;
    }

    /**
     * @param array<int, array<string, mixed>> $vectorResults
     * @return array<int, mixed>
     */
    protected function fromVector(array $vectorResults): array
    {
        $out = [];

        foreach ($vectorResults as $result) {
            $metadata = $result['metadata'] ?? null;

            $out[] = (object) [
                'content' => (string) ($result['content'] ?? ''),
                'metadata' => $metadata,
                'distance' => (float) ($result['distance'] ?? 1.0),
            ];
        }

        return $out;
    }

    protected function key(mixed $result): string
    {
        $content = is_array($result) ? ($result['content'] ?? '') : ($result->content ?? '');

        return md5((string) $content);
    }

    protected function distance(mixed $result): float
    {
        $distance = is_array($result) ? ($result['distance'] ?? null) : ($result->distance ?? null);

        return is_numeric($distance) ? (float) $distance : 0.0;
    }
}
