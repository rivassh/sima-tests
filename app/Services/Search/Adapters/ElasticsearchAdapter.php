<?php

namespace App\Services\Search\Adapters;

use Elasticsearch\ClientBuilder;
use App\Services\Search\Contracts\ElasticsearchClientInterface;

/**
 * Elasticsearch adapter implementing the interface contract.
 *
 * Connects to Elasticsearch 8 with support for:
 * - Hybrid search (vector + BM25/Persian Hazm)
 * - Index management and mapping
 * - Bulk indexing for ETL pipelines
 * - Vector search with cosine similarity
 * - Health monitoring and retry policies
 *
 * @package App\Services\Search\Adapters
 */
class ElasticsearchAdapter implements ElasticsearchClientInterface
{
    /** @var \Elasticsearch\Client */
    protected $client;

    /** @var string Base index prefix */
    protected string $indexPrefix;

    /** @var array Configuration */
    protected array $config;

    /**
     * Constructor.
     *
     * @param array<string, mixed> $config Configuration from config/elasticsearch.php
     */
    public function __construct(array $config = [])
    {
        $this->config = array_merge([
            'hosts' => ['http://localhost:9200'],
            'username' => null,
            'password' => null,
            'api_key' => null,
            'ca_cert' => null,
            'index_prefix' => 'sima',
            'default_index' => 'candidates',
            'timeout' => 30,
            'retries' => 3,
            'bulk_size' => 1000,
            'bulk_concurrency' => 4,
            'embeddings' => [
                'dimensions' => 768,
                'model' => 'text-embedding-3-small',
                'similarity' => 'cosine',
            ],
            'persian_analyzer' => [
                'enabled' => true,
                'dictionary_path' => null,
            ],
            'sniff_on_start' => true,
            'sniff_on_connection_fail' => true,
            'sniffer_interval' => 300,
        ], $config);

        $this->indexPrefix = $this->config['index_prefix'] ?? 'sima';

        $this->client = $this->buildClient();
    }

    /**
     * Build the Elasticsearch client instance.
     *
     * @return \Elasticsearch\Client
     */
    protected function buildClient(): \Elasticsearch\Client
    {
        $hosts = $this->config['hosts'] ?? ['http://localhost:9200'];

        $options = [
            'hosts' => $hosts,
            'timeout' => $this->config['timeout'],
            'retries' => $this->config['retries'],
            'sniff_on_start' => $this->config['sniff_on_start'],
            'sniff_on_connection_fail' => $this->config['sniff_on_connection_fail'],
            'sniffer_interval' => $this->config['sniffer_interval'],
        ];

        // Add authentication if configured
        if (!is_null($this->config['username'])) {
            $options['basic_auth_user'] = $this->config['username'];
        }
        if (!is_null($this->config['password'])) {
            $options['basic_auth_password'] = $this->config['password'];
        }
        if (!is_null($this->config['api_key'])) {
            $options['api_key'] = $this->config['api_key'];
        }
        if (!is_null($this->config['ca_cert'])) {
            $options['ca_cert'] = $this->config['ca_cert'];
        }

        return ClientBuilder::create($options)->build();
    }

    /**
     * Get the configured index name.
     *
     * @param string $suffix Optional index suffix
     * @return string
     */
    protected function getIndex(string $suffix = ''): string
    {
        return $this->indexPrefix . ($suffix ? '_' . $suffix : '');
    }

    /**
     * {@inheritdoc}
     */
    public function index(string $index, string $id, array $document, array $options = []): array
    {
        $targetIndex = is_numeric($index) ? $this->getIndex($index) : $index;

        $params = [
            'index' => $targetIndex,
            'id' => $id,
            'body' => $document,
        ];

        if (isset($options['routing'])) {
            $params['routing'] = $options['routing'];
        }

        if (isset($options['pipeline'])) {
            $params['pipeline'] = $options['pipeline'];
        }

        return $this->client->index($params);
    }

    /**
     * {@inheritdoc}
     */
    public function bulk(array $operations): array
    {
        // Group operations by index if mixed
        $indexGroups = [];
        foreach ($operations as $op) {
            $idx = $op['index'] ?? $this->getIndex();
            if (!isset($indexGroups[$idx])) {
                $indexGroups[$idx] = [];
            }
            $indexGroups[$idx][] = $op;
        }

        $results = [];
        foreach ($indexGroups as $idx => $ops) {
            $params = [
                'index' => $idx,
                'body' => $ops,
            ];

            $result = $this->client->bulk($params);
            $results[$idx] = $result;
        }

        // Merge all results into one
        $merged = ['took' => 0, 'errors' => false, 'items' => []];
        foreach ($results as $result) {
            $merged['took'] += $result['took'] ?? 0;
            $merged['errors'] = $merged['errors'] || $result['errors'] ?? false;
            if (isset($result['items'])) {
                $merged['items'] = array_merge($merged['items'] ?? [], $result['items'] ?? []);
            }
        }

        return $merged;
    }

    /**
     * {@inheritdoc}
     */
    public function search(string|array $index, array $body, array $options = []): array
    {
        $idx = is_numeric($index) ? $this->getIndex($index) : $index;
        $params = [
            'index' => $idx,
            'body' => $body,
        ];

        // Apply default pagination
        $size = $options['size'] ?? 50;
        $from = $options['from'] ?? 0;
        $params['size'] = $size;
        $params['_source'] = $options['source'] ?? ['*'];

        return $this->client->search($params);
    }

    /**
     * {@inheritdoc}
     */
    public function get(string $index, string $id): array
    {
        return $this->client->get([
            'index' => $this->getIndex($index),
            'id' => $id,
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function update(string $index, string $id, array $doc): array
    {
        return $this->client->update([
            'index' => $this->getIndex($index),
            'id' => $id,
            'doc' => $doc,
            'doc_as_upsert' => true,
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function delete(string $index, string $id): array
    {
        return $this->client->delete([
            'index' => $this->getIndex($index),
            'id' => $id,
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function indexExists(string $index): bool
    {
        return (bool)$this->client->indices()->exists([
            'index' => $this->getIndex($index),
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function createIndex(string $index, array $body): array
    {
        return $this->client->indices()->create([
            'index' => $this->getIndex($index),
            'body' => $body,
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function deleteIndex(string $index): array
    {
        return $this->client->indices()->delete([
            'index' => $this->getIndex($index),
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function refresh(string|array $index): array
    {
        return $this->client->indices()->refresh([
            'index' => is_array($index) ? $index : [$index],
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function clusterHealth(): array
    {
        return $this->client->cluster()->health([
            'level' => 'shards',
            'request_timeout' => 30,
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function ping(): bool
    {
        try {
            return (bool)$this->client->ping(['request_timeout' => 2]);
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getClient(): \Elasticsearch\Client
    {
        return $this->client;
    }
}