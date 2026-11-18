<?php

namespace App\Services\Search\Concerns;

use Elastic\Elasticsearch\Response\Elasticsearch as ElasticsearchResponse;

/**
 * Normalises elasticsearch-php v8 responses.
 *
 * v8 returns an {@see ElasticsearchResponse} object instead of an array. Casting
 * it with `(array)` exposes the wrapper's internal properties rather than the
 * payload, so every caller must go through {@see self::toSearchArray()}.
 *
 * @package App\Services\Search\Concerns
 */
trait NormalizesElasticsearchResponses
{
    /**
     * Convert an Elasticsearch response to a plain array.
     *
     * @param mixed $response
     * @return array<string, mixed>
     */
    protected function toSearchArray(mixed $response): array
    {
        if ($response instanceof ElasticsearchResponse) {
            return $response->asArray();
        }

        if ($response instanceof \Traversable) {
            return iterator_to_array($response);
        }

        return is_array($response) ? $response : ['raw' => $response];
    }

    /**
     * Convert an Elasticsearch response to a boolean (HEAD endpoints).
     *
     * @param mixed $response
     * @return bool
     */
    protected function toSearchBool(mixed $response): bool
    {
        if ($response instanceof ElasticsearchResponse) {
            return (bool) $response->asBool();
        }

        return (bool) $response;
    }
}