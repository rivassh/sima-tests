<?php

namespace App\Modules\Chat\Contracts;

/**
 * Interface for RAG retrieval implementations.
 *
 * Supports different backends (PostgreSQL, Elasticsearch, OpenWebUI Chroma)
 * while presenting a consistent contract.
 */

interface RagRetrieverInterface
{
    /**
     * Retrieve relevant chunks from a collection.
     *
     * @param string $collectionName Collection identifier (e.g., 'jobvision-chat', 'candidates').
     * @param string $query User query for retrieving relevant content.
     * @param int $topK Maximum number of chunks to return.
     * @return array Array of chunk objects with 'content', 'metadata', 'distance'.
     */
    public function retrieve(string $collectionName, string $query, int $topK): array;
}