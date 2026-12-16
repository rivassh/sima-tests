<?php

declare(strict_types=1);

namespace App\Modules\Chat\Repositories;

use App\Modules\Chat\Contracts\EmbeddingProviderInterface;
use App\Modules\Chat\Rag\VectorRetrieval;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Stores and reads the chunked, embedded corpus used for vector search.
 */
class DocumentChunkRepository
{
    public function __construct(
        protected EmbeddingProviderInterface $embedder,
        protected VectorRetrieval $vector
    ) {
    }

    /**
     * Replace every chunk of a collection with the given chunks.
     *
     * @param array<int, array{content: string, metadata?: array<string,mixed>}> $chunks
     */
    public function replaceCollection(string $collection, array $chunks): int
    {
        DB::table('document_chunks')->where('collection', $collection)->delete();

        if ($chunks === []) {
            return 0;
        }

        $hasEmbedding = $this->embeddingColumnExists();
        $now = now();
        $rows = [];

        foreach ($chunks as $index => $chunk) {
            $metadata = $chunk['metadata'] ?? [];

            $row = [
                'collection' => $collection,
                'source_type' => (string) ($metadata['source_type'] ?? 'document'),
                'source_id' => (string) ($metadata['source_id'] ?? (string) $index),
                'chunk_index' => (int) ($metadata['chunk_index'] ?? 0),
                'content' => (string) $chunk['content'],
                'metadata' => json_encode($metadata, JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if ($hasEmbedding) {
                $row['embedding'] = $this->vector->toPgVectorLiteral(
                    $this->embedder->embed((string) $chunk['content'])
                );
            }

            $rows[] = $row;
        }

        foreach (array_chunk($rows, 100) as $batch) {
            DB::table('document_chunks')->insert($batch);
        }

        return count($rows);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function allForCollection(string $collection): array
    {
        return DB::table('document_chunks')
            ->where('collection', $collection)
            ->orderBy('source_id')
            ->orderBy('chunk_index')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    public function countForCollection(string $collection): int
    {
        return DB::table('document_chunks')->where('collection', $collection)->count();
    }

    public function deleteCollection(string $collection): void
    {
        DB::table('document_chunks')->where('collection', $collection)->delete();
    }

    protected function embeddingColumnExists(): bool
    {
        try {
            return Schema::hasColumn('document_chunks', 'embedding');
        } catch (\Throwable $e) {
            return false;
        }
    }
}
