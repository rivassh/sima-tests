<?php

namespace App\Services\Search\Adapters;

use App\Services\Search\Contracts\ElasticsearchClientInterface;

/**
 * No-op Elasticsearch adapter for when Elasticsearch is not available.
 * 
 * All methods throw exceptions that will trigger the database fallback
 * in the SearchController.
 * 
 * @package App\Services\Search\Adapters
 */
class NoOpElasticsearchAdapter implements ElasticsearchClientInterface
{
    /** @var array<string, mixed> */
    protected array $config;

    /**
     * Constructor.
     *
     * @param array<string, mixed> $config Configuration (ignored)
     */
    public function __construct(array $config = [])
    {
        $this->config = $config;
        // No-op - don't try to connect to Elasticsearch
    }

    /**
     * Return the adapter configuration so higher-level services can resolve
     * the configured index prefix without reaching into the (non-existent)
     * underlying client.
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        return $this->config;
    }

    /**
     * Always throws exception to trigger fallback to database search.
     *
     * @param string $index Index name
     * @param string $id Document ID
     * @param array $document Document data
     * @param array $options Options
     * @return array Never returns (always throws)
     */
    public function index(string $index, string $id, array $document, array $options = []): array
    {
        throw new \RuntimeException('Elasticsearch not available - using database fallback');
    }

    /**
     * Always throws exception to trigger fallback to database search.
     *
     * @param array $operations Bulk operations
     * @return array Never returns (always throws)
     */
    public function bulk(array $operations): array
    {
        throw new \RuntimeException('Elasticsearch not available - using database fallback');
    }

    /**
     * Always throws exception to trigger fallback to database search.
     *
     * @param string|array $index Index name(s)
     * @param array $body Search body
     * @param array $options Options
     * @return array Never returns (always throws)
     */
    public function search(string|array $index, array $body, array $options = []): array
    {
        throw new \RuntimeException('Elasticsearch not available - using database fallback');
    }

    /**
     * Always throws exception to trigger fallback to database search.
     *
     * @param string $index Index name
     * @param string $id Document ID
     * @return array Never returns (always throws)
     */
    public function get(string $index, string $id): array
    {
        throw new \RuntimeException('Elasticsearch not available - using database fallback');
    }

    /**
     * Always throws exception to trigger fallback to database search.
     *
     * @param string $index Index name
     * @param string $id Document ID
     * @param array $doc Update data
     * @return array Never returns (always throws)
     */
    public function update(string $index, string $id, array $doc): array
    {
        throw new \RuntimeException('Elasticsearch not available - using database fallback');
    }

    /**
     * Always throws exception to trigger fallback to database search.
     *
     * @param string $index Index name
     * @param string $id Document ID
     * @return array Never returns (always throws)
     */
    public function delete(string $index, string $id): array
    {
        throw new \RuntimeException('Elasticsearch not available - using database fallback');
    }

    /**
     * Always returns false to trigger fallback to database search.
     *
     * @param string $index Index name
     * @return bool Always false
     */
    public function indexExists(string $index): bool
    {
        return false;
    }

    /**
     * Always throws exception to trigger fallback to database search.
     *
     * @param string $index Index name
     * @param array $body Index mapping/settings
     * @return array Never returns (always throws)
     */
    public function createIndex(string $index, array $body): array
    {
        throw new \RuntimeException('Elasticsearch not available - using database fallback');
    }

    /**
     * Always throws exception to trigger fallback to database search.
     *
     * @param string $index Index name
     * @return array Never returns (always throws)
     */
    public function deleteIndex(string $index): array
    {
        throw new \RuntimeException('Elasticsearch not available - using database fallback');
    }

    /**
     * Always throws exception to trigger fallback to database search.
     *
     * @param string|array $index Index name(s)
     * @return array Never returns (always throws)
     */
    public function refresh(string|array $index): array
    {
        throw new \RuntimeException('Elasticsearch not available - using database fallback');
    }

    /**
     * Always throws exception to trigger fallback to database search.
     *
     * @return array Never returns (always throws)
     */
    public function clusterHealth(): array
    {
        throw new \RuntimeException('Elasticsearch not available - using database fallback');
    }

    /**
     * Always returns false to trigger fallback to database search.
     *
     * @return bool Always false
     */
    public function ping(): bool
    {
        return false;
    }

    /**
     * Returns null client to trigger fallback to database search.
     *
     * @return null Always null
     */
    public function getClient(): mixed
    {
        return null;
    }

    /**
     * Resolve the index name from the configured prefix without contacting the
     * cluster, so callers can still log/report the intended index name.
     *
     * {@inheritdoc}
     */
    public function resolveIndex(string $suffix = ''): string
    {
        $prefix = rtrim((string) ($this->config['index_prefix'] ?? 'sima'), '_');

        return $suffix === '' ? $prefix : $prefix . '_' . $suffix;
    }
}