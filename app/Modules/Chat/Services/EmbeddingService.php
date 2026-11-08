<?php

declare(strict_types=1);

namespace App\Modules\Chat\Services;

use App\Modules\Chat\Contracts\EmbeddingProviderInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Thin wrapper around the embedding provider with short caching and batching.
 *
 * Caching matters because a long corpus is embedded once and re-used across
 * every retrieval query.
 */
class EmbeddingService
{
    public function __construct(protected EmbeddingProviderInterface $provider)
    {
    }

    /**
     * @return array<int, float>
     */
    public function embed(string $text): array
    {
        $key = 'embed:v1:' . md5($text);

        return Cache::remember($key, 60 * 60 * 24, fn () => $this->provider->embed($text));
    }

    /**
     * @param array<int, string> $texts
     * @return array<int, array<int, float>>
     */
    public function embedBatch(array $texts): array
    {
        $out = [];

        foreach ($texts as $text) {
            $out[] = $this->embed((string) $text);
        }

        return $out;
    }
}
