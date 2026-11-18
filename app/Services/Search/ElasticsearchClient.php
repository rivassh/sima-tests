<?php

declare(strict_types=1);

namespace App\Services\Search;

use App\Services\Search\Concerns\NormalizesElasticsearchResponses;

use Elastic\Elasticsearch\ClientBuilder;
use Elastic\Elasticsearch\Client;

/**
 * Elasticsearch 8 client wrapper for ســـیــمـا search operations.
 *
 * Provides a typed wrapper around the official elasticsearch/elasticsearch PHP client,
 * handling connection management, health checks, and client creation with proper
 * configuration loading from environment variables.
 *
 * @package App\Services\Search
 */
class ElasticsearchClient
{
    use NormalizesElasticsearchResponses;

    /** @var Client|null The Elasticsearch client instance (lazy-loaded) */
    protected ?Client $client = null;

    /** @var array<string, mixed> Configuration options */
    protected array $config;

    /**
     * Constructor.
     *
     * @param array<string, mixed> $config Elasticsearch configuration from config/elasticsearch.php
     */
public function __construct(array $config = [])
    {
        $this->config = array_merge([
            'hosts' => config('elasticsearch.hosts'),
            'username' => config('elasticsearch.username'),
            'password' => config('elasticsearch.password'),
            'apiKey' => config('elasticsearch.api_key'),
            'caInfo' => config('elasticsearch.ca_info'),
            'verifyCerts' => config('elasticsearch.verify_certs'),
            'timeout' => config('elasticsearch.timeout'),
            'retries' => config('elasticsearch.retries'),
            'connection_timeout' => config('elasticsearch.connection_timeout'),
            'index_prefix' => config('elasticsearch.index_prefix'),
        ], $config);
    }

    /**
     * Create a new ElasticsearchClient instance from config.
     *
     * @param array<string, mixed> $config Configuration array
     * @return static New ElasticsearchClient instance
     */
    public static function create(array $config = []): static
    {
        return new static($config);
    }

    /**
     * Get or create the Elasticsearch client instance.
     *
     * @return Client The configured Elasticsearch client
     * @throws \RuntimeException If client cannot be created
     */
    public function getClient(): Client
    {
        if ($this->client !== null) {
            return $this->client;
        }

        $builder = ClientBuilder::create()
            ->setHosts($this->config['hosts']);

        if ($this->config['apiKey'] !== null) {
            $builder->setApiKey($this->config['apiKey']);
        } elseif ($this->config['username'] !== null && $this->config['password'] !== null) {
            $builder->setBasicAuthentication(
                $this->config['username'],
                $this->config['password']
            );
        }

        if ($this->config['verifyCerts'] !== true) {
            $builder->setSSLVerification(false);
        }

        if ($this->config['caInfo'] !== null) {
            $builder->setCACertInfo($this->config['caInfo']);
        }

        $this->client = $builder->build();

        return $this->client;
    }

    /**
     * Check Elasticsearch cluster health.
     *
     * @return array<string, mixed> Cluster health response
     * @throws \RuntimeException If health check fails
     */
    public function health(): array
    {
        try {
            $response = $this->getClient()->cluster()->health();

            return $this->toSearchArray($response);
        } catch (\Exception $e) {
            throw new \RuntimeException("Elasticsearch health check failed: {$e->getMessage()}", $e->getCode(), $e);
        }
    }

    /**
     * Get cluster info.
     *
     * @return array<string, mixed> Cluster info response
     * @throws \RuntimeException If request fails
     */
    public function info(): array
    {
        try {
            $response = $this->getClient()->info();

            return $this->toSearchArray($response);
        } catch (\Exception $e) {
            throw new \RuntimeException("Elasticsearch info request failed: {$e->getMessage()}", $e->getCode(), $e);
        }
    }

    /**
     * Ping the cluster to check connectivity.
     *
     * @return bool True if cluster responds
     */
    public function ping(): bool
    {
        try {
            $response = $this->getClient()->ping();

            return $response === true || $response === 'OK' || $response === 200;
        } catch (\Exception) {
            return false;
        }
    }

    /**
     * Get the index prefix used for all ســـیــمـا indices.
     *
     * @return string Index prefix
     */
    public function getIndexPrefix(): string
    {
        return $this->config['index_prefix'];
    }

    /**
     * Get the full index name with prefix.
     *
     * @param string $indexName Base index name
     * @return string Prefixed index name
     */
    public function getIndexName(string $indexName): string
    {
        return $this->config['index_prefix'] . $indexName;
    }

    /**
     * Get raw configuration.
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        return $this->config;
    }
}