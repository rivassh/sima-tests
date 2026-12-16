<?php

namespace App\Services\Search\Adapters;

use Elastic\Elasticsearch\ClientBuilder;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\Response\Elasticsearch as ElasticsearchResponse;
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
    /** @var Client */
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
     * @return Client
     */
    protected function buildClient(): Client
    {
        $hosts = $this->config['hosts'] ?? ['http://localhost:9200'];
        $hosts = is_array($hosts) ? array_values($hosts) : explode(',', (string) $hosts);

        $builder = ClientBuilder::create()
            ->setHosts($hosts)
            ->setRetries((int) ($this->config['retries'] ?? 3))
            ->setHttpClientOptions([
                'timeout' => (float) ($this->config['timeout'] ?? 30),
                'connect_timeout' => (float) ($this->config['connection_timeout'] ?? 10),
            ]);

        if (!is_null($this->config['username'] ?? null) && !is_null($this->config['password'] ?? null)) {
            $builder->setBasicAuthentication(
                (string) $this->config['username'],
                (string) $this->config['password']
            );
        }

        if (!is_null($this->config['api_key'] ?? null)) {
            $builder->setApiKey((string) $this->config['api_key']);
        }

        if (!is_null($this->config['ca_cert'] ?? null)) {
            $builder->setCABundle((string) $this->config['ca_cert']);
        }

        if (array_key_exists('verify_certs', $this->config)) {
            $builder->setSSLVerification((bool) $this->config['verify_certs']);
        }

        return $builder->build();
    }

    /**
     * Normalise a v8 client response to an array.
     *
     * @param mixed $response
     * @return array<string, mixed>
     */
    protected function toArray(mixed $response): array
    {
        if ($response instanceof ElasticsearchResponse) {
            return $response->asArray();
        }

        return is_array($response) ? $response : ['raw' => $response];
    }

    /**
     * Resolve a caller-supplied index reference to a concrete index name.
     *
     * Accepts a logical suffix (`candidates` -> `sima_candidates`), an already
     * qualified name (`sima_candidates` is left untouched), or a list of names.
     *
     * @param string|array $index
     * @return string|array
     */
    protected function resolveIndexName(string|array $index): string|array
    {
        if (is_array($index)) {
            return array_map(fn (string $name): string => $this->resolveIndexName($name), $index);
        }

        if ($index === '') {
            return $this->getIndex();
        }

        if (str_starts_with($index, rtrim($this->indexPrefix, '_') . '_')) {
            return $index;
        }

        return $this->getIndex($index);
    }

    /**
     * Normalise a v8 client response to a boolean.
     *
     * @param mixed $response
     * @return bool
     */
    protected function toBool(mixed $response): bool
    {
        if ($response instanceof ElasticsearchResponse) {
            return (bool) $response->asBool();
        }

        return (bool) $response;
    }

    /**
     * Get the configured index name.
     *
     * @param string $suffix Optional index suffix
     * @return string
     */
    protected function getIndex(string $suffix = ''): string
    {
        $prefix = rtrim($this->indexPrefix, '_');

        if ($suffix === '') {
            return $prefix;
        }

        return $prefix . '_' . $suffix;
    }

    /**
     * {@inheritdoc}
     */
    public function index(string $index, string $id, array $document, array $options = []): array
    {
        $targetIndex = $this->resolveIndexName($index);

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

        return $this->toArray($this->client->index($params));
    }

    /**
     * {@inheritdoc}
     */
    public function bulk(array $operations): array
    {
        // Group operations by resolved index so mixed-index payloads work.
        $indexGroups = [];
        foreach ($operations as $op) {
            $idx = is_string($op['index'] ?? null) ? $this->resolveIndexName($op['index']) : $this->getIndex();

            if (!isset($indexGroups[$idx])) {
                $indexGroups[$idx] = [];
            }
            $indexGroups[$idx][] = $op;
        }

        // Merge all results into one
        $merged = ['took' => 0, 'errors' => false, 'items' => []];
        foreach ($indexGroups as $idx => $ops) {
            $result = $this->toArray($this->client->bulk([
                'index' => $idx,
                'body' => $ops,
            ]));

            $merged['took'] += (int) ($result['took'] ?? 0);
            $merged['errors'] = $merged['errors'] || (bool) ($result['errors'] ?? false);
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
        $params = [
            'index' => $this->resolveIndexName($index),
            'body' => $body,
        ];

        // Pagination normally lives in the request body (size/from). Only add it
        // as a query-string parameter when a caller passes it explicitly, because
        // the query-string value wins over the body and would silently cap results.
        foreach (['size', 'from'] as $key) {
            if (array_key_exists($key, $options)) {
                $params[$key] = $options[$key];
            }
        }

        if (isset($options['source'])) {
            $params['_source'] = $options['source'];
        }

        return $this->toArray($this->client->search($params));
    }

    /**
     * {@inheritdoc}
     */
    public function get(string $index, string $id): array
    {
        return $this->toArray($this->client->get([
            'index' => $this->resolveIndexName($index),
            'id' => $id,
        ]));
    }

    /**
     * {@inheritdoc}
     */
    public function update(string $index, string $id, array $doc): array
    {
        return $this->toArray($this->client->update([
            'index' => $this->resolveIndexName($index),
            'id' => $id,
            'doc' => $doc,
            'doc_as_upsert' => true,
        ]));
    }

    /**
     * {@inheritdoc}
     */
    public function delete(string $index, string $id): array
    {
        return $this->toArray($this->client->delete([
            'index' => $this->resolveIndexName($index),
            'id' => $id,
        ]));
    }

    /**
     * {@inheritdoc}
     */
    public function indexExists(string $index): bool
    {
        return $this->toBool($this->client->indices()->exists([
            'index' => $this->resolveIndexName($index),
        ]));
    }

    /**
     * {@inheritdoc}
     */
    public function createIndex(string $index, array $body): array
    {
        return $this->toArray($this->client->indices()->create([
            'index' => $this->resolveIndexName($index),
            'body' => $body,
        ]));
    }

    /**
     * {@inheritdoc}
     */
    public function deleteIndex(string $index): array
    {
        return $this->toArray($this->client->indices()->delete([
            'index' => $this->resolveIndexName($index),
        ]));
    }

/**
     * {@inheritdoc}
     */
    public function refresh(string|array $index): array
    {
        $target = $this->resolveIndexName($index);

        return $this->toArray($this->client->indices()->refresh(['index' => $target]));
    }

    /**
     * Get the raw adapter configuration.
     *
     * Exposed so higher-level services (e.g. SearchService) can resolve the
     * configured index prefix without reaching into the underlying client.
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        return $this->config;
    }

    /**
     * {@inheritdoc}
     */
    public function clusterHealth(): array
    {
        return $this->toArray($this->client->cluster()->health([
            'level' => 'shards',
            'request_timeout' => 30,
        ]));
    }

    /**
     * {@inheritdoc}
     */
    public function ping(): bool
    {
        try {
            return $this->toBool($this->client->ping(['request_timeout' => 2]));
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function getClient(): Client
    {
        return $this->client;
    }

    /**
     * {@inheritdoc}
     */
    public function resolveIndex(string $suffix = ''): string
    {
        return $this->getIndex($suffix);
    }
}