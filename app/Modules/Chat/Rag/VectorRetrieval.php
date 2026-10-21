<?php

declare(strict_types=1);

namespace App\Modules\Chat\Rag;

use App\Modules\Chat\Contracts\EmbeddingProviderInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * pgvector-backed semantic search over the `document_chunks` table.
 *
 * Returns chunks with `distance` set to the cosine distance
 * (0.0 identical / 2.0 orthogonal). Degrades gracefully on SQLite (no pgvector):
 * `available()` is false and callers fall back to keyword search.
 */
class VectorRetrieval
{
    public function __construct(protected EmbeddingProviderInterface $embedder)
    {
    }

    public function available(): bool
    {
        try {
            return Schema::hasColumn('document_chunks', 'embedding');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function search(string $collection, string $query, int $topK): array
    {
        if (! $this->available()) {
            return [];
        }

        $vector = $this->embedder->embed($query);

        if ($vector === []) {
            return [];
        }

        $literal = $this->toPgVectorLiteral($vector);

        return DB::table('document_chunks')
            ->select([
                'id', 'collection', 'source_type', 'source_id', 'chunk_index', 'content', 'metadata',
            ])
            ->selectRaw('embedding <=> ?::vector AS distance', [$literal])
            ->where('collection', $collection)
            ->orderBy('distance')
            ->limit($topK)
            ->get()
            ->map(fn (\stdClass $row): array => [
                'content' => (string) $row->content,
                'metadata' => is_array($row->metadata) ? (object) $row->metadata : null,
                'distance' => (float) $row->distance,
                'doc_type' => (string) $row->source_type,
            ])
            ->all();
    }

    /**
     * Render a float vector as a pgvector literal.
     *
     * @param array<int, float> $vector
     */
    public function toPgVectorLiteral(array $vector): string
    {
        $parts = array_map(
            fn ($value) => rtrim(rtrim(number_format((float) $value, 8, '.', ''), '0'), '.'),
            $vector
        );

        return '['.implode(',', $parts).']';
    }
}
