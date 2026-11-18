<?php

namespace App\Services\Search\Repositories;

use App\Services\Search\Contracts\ElasticsearchClientInterface;
use App\Services\Search\Schema\IndexSchemaFactory;
use App\Database\Models\Document;

/**
 * Repository for synchronizing Document entities to Elasticsearch.
 *
 * Provides methods to index documents from the storage layer into
 * Elasticsearch for fast searching. Handles the ETL process:
 * document -> ES document mapping with text extraction and vector embedding.
 *
 * @package App\Services\Search\Repositories
 */
class DocumentSearchRepository
{
    /** @var ElasticsearchClientInterface */
    protected $client;

    /** @var IndexSchemaFactory */
    protected $schemaFactory;

    /** @var string Index name for candidate documents */
    protected string $index;

    /**
     * Constructor.
     *
     * @param ElasticsearchClientInterface $client
     * @param IndexSchemaFactory $schemaFactory
     */
    public function __construct(
        ElasticsearchClientInterface $client,
        IndexSchemaFactory $schemaFactory
    ) {
        $this->client = $client;
        $this->schemaFactory = $schemaFactory;
        $this->index = 'candidates'; // default index name
    }

    /**
     * Ensure the index exists with proper mapping.
     *
     * Creates the index if it doesn't exist with candidate schema.
     *
     * @return void
     */
    public function ensureIndex(): void
    {
        if (!$this->client->indexExists($this->index)) {
            $schema = $this->schemaFactory->candidate(768, true);
            $this->client->createIndex($this->index, $schema);
        }
    }

    /**
     * Index a single document into Elasticsearch.
     *
     * Extracts text content from stored document and creates
     * an ES-optimized document with embeddings.
     *
     * @param Document $document
     * @return array Indexing response
     * @throws \RuntimeException If indexing fails
     */
    public function indexDocument(Document $document): array
    {
        // Ensure index exists
        $this->ensureIndex();

        // Prepare document for Elasticsearch
        $esDocument = $this->mapToEsDocument($document);

        // Index the document
        return $this->client->index(
            $this->index,
            $document->getId(),
            $esDocument,
            ['refresh' => 'wait_for'] // Make searchable immediately
        );
    }

    /**
     * Index multiple documents in bulk.
     *
     * @param Document[] $documents
     * @return array Bulk indexing response
     */
    public function indexDocuments(array $documents): array
    {
        // Ensure index exists
        $this->ensureIndex();

        $operations = [];

        foreach ($documents as $doc) {
            $operations[] = [
                'index' => $this->index,
                'id' => $doc->getId(),
                'document' => $this->mapToEsDocument($doc),
            ];
        }

        return $this->client->bulk($operations);
    }

    /**
     * Delete a document from Elasticsearch by ID.
     *
     * @param string $documentId
     * @return array Delete response
     */
    public function deleteDocument(string $documentId): array
    {
        return $this->client->delete($this->index, $documentId);
    }

    /**
     * Map a Document entity to Elasticsearch document format.
     *
     * Extracts text for search, prepares vector placeholders,
     * and structures data for optimal querying.
     *
     * @param Document $document
     * @return array ES-optimized document
     */
    protected function mapToEsDocument(Document $document): array
    {
        $metadata = $document->getMetadata();

        $esDocument = [
            'id' => $document->getId(),
            'first_name' => $metadata['first_name'] ?? '',
            'last_name' => $metadata['last_name'] ?? '',
            'email' => $metadata['email'] ?? '',
            'phone' => $metadata['phone'] ?? '',
            'location' => $metadata['location'] ?? null,
            'location_name' => $metadata['location_name'] ?? '',
            'skills' => $metadata['skills'] ?? [],
            'experience_years' => $metadata['experience_years'] ?? 0,
            'expected_salary' => $metadata['expected_salary'] ?? 0,
            'currency' => $metadata['currency'] ?? '',
            'employment_type' => $metadata['employment_type'] ?? '',
            'education_level' => $metadata['education_level'] ?? '',
            'source' => $metadata['source'] ?? 'manual_upload',
            'source_id' => $metadata['source_id'] ?? '',
            'indexed_at' => (new \DateTimeImmutable())->format('c'),
        ];

        // Cosine similarity rejects zero-magnitude vectors, so only index a
        // vector when a real embedding exists.
        $embedding = $metadata['embedding'] ?? null;

        if (is_array($embedding) && $embedding !== []) {
            $vector = array_values(array_map(static fn ($v): float => (float) $v, $embedding));
            $magnitude = sqrt(array_sum(array_map(static fn (float $v): float => $v * $v, $vector)));

            if ($magnitude > 0.0) {
                $esDocument['embedding'] = $vector;
            }
        }

        return $esDocument;
    }

    /**
     * Delete documents by status (for cleanup).
     *
     * @param string $status
     * @return array Bulk delete response
     */
    public function deleteByStatus(string $status): array
    {
        // This would require a delete by query in production
        // For now, return empty response
        return ['deleted' => 0];
    }
}